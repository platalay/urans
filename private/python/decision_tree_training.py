#!/usr/bin/env python3
import argparse
import csv
import hashlib
import json
import os
import platform
import sys
from datetime import datetime, timezone

import joblib
import numpy as np
import pandas as pd
from sklearn import __version__ as sklearn_version
from sklearn.compose import ColumnTransformer
from sklearn.impute import SimpleImputer
from sklearn.metrics import (
    accuracy_score,
    balanced_accuracy_score,
    classification_report,
    confusion_matrix,
    precision_recall_fscore_support,
)
from sklearn.model_selection import train_test_split
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder
from sklearn.tree import DecisionTreeClassifier, export_text, plot_tree

import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt


def now_iso() -> str:
    return datetime.now(timezone.utc).replace(microsecond=0).isoformat()


def read_json(path: str):
    with open(path, "r", encoding="utf-8") as f:
        return json.load(f)


def write_json(path: str, payload):
    with open(path, "w", encoding="utf-8") as f:
        json.dump(payload, f, ensure_ascii=False, indent=2)
        f.write("\n")


def file_sha256(path: str) -> str:
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(1024 * 1024), b""):
            h.update(chunk)
    return h.hexdigest()


def update_progress(progress_path: str, model_run_id: str, status: str, stage: str, percent: int, message: str):
    payload = {
        "model_run_id": model_run_id,
        "status": status,
        "stage": stage,
        "stage_percent": max(0, min(100, int(percent))),
        "message": message,
        "updated_at": now_iso(),
    }
    write_json(progress_path, payload)


def safe_float(val, fallback=None):
    try:
        if val is None:
            return fallback
        return float(val)
    except Exception:
        return fallback


def ensure_dataset_contract(train_input, warnings):
    dataset_csv = train_input["dataset_csv_path"]
    manifest_path = train_input["dataset_manifest_path"]

    if not os.path.isfile(dataset_csv):
        return False, "DATASET_FILE_NOT_FOUND"
    if not os.path.isfile(manifest_path):
        return False, "DATASET_MANIFEST_FILE_NOT_FOUND"

    dataset_checksum = train_input.get("dataset_checksum") or ""
    if dataset_checksum:
        current_checksum = file_sha256(dataset_csv)
        if current_checksum != dataset_checksum:
            return False, "DATASET_MANIFEST_MISMATCH"

    manifest = read_json(manifest_path)
    if str(manifest.get("status", "")) != "READY":
        return False, "DATASET_NOT_READY"

    rows_built = int(manifest.get("rows_built", 0) or 0)
    if rows_built <= 0:
        return False, "DATASET_ZERO_ROWS"

    can_train = bool(manifest.get("can_train_model", False))
    if not can_train:
        return False, "DATASET_UNTRAINABLE"

    trained_classes = manifest.get("trained_classes") or []
    if len(trained_classes) < 2:
        label_distribution = manifest.get("label_distribution") or {}
        trained_classes = []
        for label in ["LOW", "MEDIUM", "HIGH"]:
            if int(label_distribution.get(label, 0) or 0) > 0:
                trained_classes.append(label)

    if len(trained_classes) < 2:
        return False, "CLASS_COUNT_LT_2"

    return True, "OK"


def normalize_matrix(cm):
    cm = np.array(cm, dtype=float)
    row_sums = cm.sum(axis=1, keepdims=True)
    with np.errstate(divide="ignore", invalid="ignore"):
        normalized = np.divide(cm, row_sums, where=row_sums != 0)
    normalized[np.isnan(normalized)] = 0.0
    return normalized


def build_result_error(model_run_id: str, status: str, message: str, warnings=None):
    return {
        "model_run_id": model_run_id,
        "status": status,
        "error_message": message,
        "warnings": warnings or [],
        "metrics": {},
        "trained_classes": [],
        "missing_classes": ["LOW", "MEDIUM", "HIGH"],
        "model_scope": "no_labeled_classes",
        "artifacts": {},
    }


def feature_metadata_by_code(feature_definitions):
    metadata = {}
    for row in feature_definitions or []:
        if not isinstance(row, dict):
            continue
        code = str(row.get("code", "")).strip()
        if code:
            metadata[code] = row
    return metadata


def encoded_base_feature(encoded_name: str, numeric_features, categorical_features):
    if encoded_name.startswith("num__"):
        return encoded_name.split("__", 1)[1]
    if encoded_name.startswith("cat__"):
        tail = encoded_name.split("__", 1)[1]
        for feature in sorted(categorical_features, key=len, reverse=True):
            prefix = f"{feature}_"
            if tail == feature or tail.startswith(prefix):
                return feature
        return tail.split("_", 1)[0]
    return encoded_name


def build_feature_importance_rows(actual_trained_features, encoded_feature_names, importances, numeric_features, categorical_features, feature_definitions, warnings):
    if len(encoded_feature_names) != len(importances):
        warnings.append(f"FEATURE_IMPORTANCE_LENGTH_MISMATCH:encoded={len(encoded_feature_names)}:importance={len(importances)}")

    metadata = feature_metadata_by_code(feature_definitions)
    raw_importances = {feature: 0.0 for feature in actual_trained_features}
    for encoded_name, importance in zip(encoded_feature_names, importances):
        base = encoded_base_feature(str(encoded_name), numeric_features, categorical_features)
        if base in raw_importances:
            raw_importances[base] += float(importance)

    total = float(sum(raw_importances.values()))
    ranked_features = sorted(enumerate(actual_trained_features), key=lambda item: (-raw_importances[item[1]], item[0]))
    ranks = {feature: rank for rank, (_, feature) in enumerate(ranked_features, start=1)}

    rows = []
    for order, feature in enumerate(actual_trained_features, start=1):
        info = metadata.get(feature, {})
        raw = float(raw_importances[feature])
        rows.append({
            "rank": int(ranks[feature]),
            "training_feature_order": int(order),
            "feature_code": feature,
            "feature_display_name": str(info.get("display_name") or info.get("label") or info.get("label_key") or feature),
            "feature_group": str(info.get("group") or ""),
            "raw_importance": raw,
            "normalized_percent": float((raw / total) * 100.0) if total > 0 else 0.0,
        })

    if len(rows) != len(actual_trained_features):
        warnings.append(f"FEATURE_IMPORTANCE_RAW_LENGTH_MISMATCH:features={len(actual_trained_features)}:rows={len(rows)}")

    rows.sort(key=lambda row: (row["rank"], row["training_feature_order"]))
    return rows


def train_mode(input_path: str, result_path: str, progress_path: str):
    train_input = read_json(input_path)
    model_run_id = str(train_input.get("model_run_id", ""))
    artifact_dir = str(train_input.get("artifact_dir", ""))
    os.makedirs(artifact_dir, exist_ok=True)

    warnings = []

    try:
        update_progress(progress_path, model_run_id, "RUNNING", "LOADING_DATA", 15, "Loading dataset files")

        ok, contract_message = ensure_dataset_contract(train_input, warnings)
        if not ok:
            status = "INVALID_DATASET"
            if contract_message == "CLASS_COUNT_LT_2":
                status = "INVALID_LABEL_DISTRIBUTION"
            result = build_result_error(model_run_id, status, contract_message, warnings)
            write_json(result_path, result)
            return 0

        dataset_csv_path = train_input["dataset_csv_path"]
        label_col = str(train_input.get("label_column", "RISK_LEVEL"))
        metadata_fields = list(train_input.get("metadata_fields") or ["notification_id", "vessel_master_id", "assessment_datetime", "completeness_percent"])
        if "completeness_percent" not in metadata_fields:
            metadata_fields.append("completeness_percent")
        leakage_features = list(train_input.get("leakage_features") or [])
        label_source_like_features = list(train_input.get("label_source_like_features") or [])
        raw_selected_features = list(train_input.get("raw_selected_features") or [])
        feature_definitions = list(train_input.get("feature_definitions") or [])

        df = pd.read_csv(dataset_csv_path)
        if label_col not in df.columns:
            result = build_result_error(model_run_id, "INVALID_DATASET", "LABEL_COLUMN_MISSING", warnings)
            write_json(result_path, result)
            return 0

        if len(df) == 0:
            result = build_result_error(model_run_id, "INVALID_DATASET", "DATASET_EMPTY", warnings)
            write_json(result_path, result)
            return 0

        excluded_metadata_fields = []
        for c in metadata_fields:
            if c in df.columns:
                excluded_metadata_fields.append(c)

        excluded_leakage_fields = []
        for c in leakage_features + label_source_like_features:
            if c in df.columns and c not in excluded_leakage_fields:
                excluded_leakage_fields.append(c)
                warnings.append(f"DATA_LEAKAGE_EXCLUDED:{c}")

        excluded_training_fields = set(excluded_metadata_fields + excluded_leakage_fields + [label_col])
        actual_trained_features = [c for c in df.columns if c not in excluded_training_fields]

        if not actual_trained_features:
            result = build_result_error(model_run_id, "INVALID_DATASET", "NO_TRAINING_FEATURES", warnings)
            write_json(result_path, result)
            return 0

        X = df[actual_trained_features].copy()
        y = df[label_col].astype(str).str.strip().str.upper()

        unique_classes = sorted([c for c in y.unique().tolist() if c])
        if len(unique_classes) < 2:
            result = build_result_error(model_run_id, "INVALID_LABEL_DISTRIBUTION", "CLASS_COUNT_LT_2", warnings)
            write_json(result_path, result)
            return 0

        expected_classes = ["LOW", "MEDIUM", "HIGH"]
        trained_classes = [c for c in expected_classes if c in unique_classes]
        if not trained_classes:
            trained_classes = unique_classes
        missing_classes = [c for c in expected_classes if c not in trained_classes]

        model_scope = "no_labeled_classes"
        if len(trained_classes) >= 3:
            model_scope = "full_three_class_classification"
        elif len(trained_classes) == 2:
            model_scope = "binary_effective_classification_not_full_three_class"
        elif len(trained_classes) == 1:
            model_scope = "single_class_only_not_trainable"

        if len(missing_classes) > 0:
            for mc in missing_classes:
                warn = f"MISSING_EXPECTED_CLASS:{mc}"
                if warn not in warnings:
                    warnings.append(warn)

        params = train_input.get("parameters") or {}
        criterion = str(params.get("criterion", "gini")).strip().lower()
        if criterion not in ["gini", "entropy", "log_loss"]:
            result = build_result_error(model_run_id, "FAILED", "INVALID_CRITERION", warnings)
            write_json(result_path, result)
            return 0

        max_depth = params.get("max_depth", 5)
        if max_depth is None or str(max_depth).lower() == "null" or max_depth == "":
            max_depth = None
        else:
            max_depth = int(max_depth)
            if max_depth < 1:
                result = build_result_error(model_run_id, "FAILED", "INVALID_MAX_DEPTH", warnings)
                write_json(result_path, result)
                return 0

        min_samples_split = int(params.get("min_samples_split", 2))
        min_samples_leaf = int(params.get("min_samples_leaf", 1))
        if min_samples_split < 2:
            result = build_result_error(model_run_id, "FAILED", "INVALID_MIN_SAMPLES_SPLIT", warnings)
            write_json(result_path, result)
            return 0
        if min_samples_leaf < 1:
            result = build_result_error(model_run_id, "FAILED", "INVALID_MIN_SAMPLES_LEAF", warnings)
            write_json(result_path, result)
            return 0

        test_size = float(params.get("test_size", 0.2))
        if test_size < 0.10 or test_size > 0.40:
            result = build_result_error(model_run_id, "FAILED", "INVALID_TEST_SIZE", warnings)
            write_json(result_path, result)
            return 0

        class_weight_raw = str(params.get("class_weight", "none")).strip().lower()
        if class_weight_raw not in ["none", "balanced"]:
            result = build_result_error(model_run_id, "FAILED", "INVALID_CLASS_WEIGHT", warnings)
            write_json(result_path, result)
            return 0
        class_weight = None if class_weight_raw == "none" else "balanced"

        random_state = int(params.get("random_state", 42))

        update_progress(progress_path, model_run_id, "RUNNING", "PREPROCESSING", 30, "Preparing features and imputers")

        numeric_features = []
        categorical_features = []
        for c in actual_trained_features:
            if pd.api.types.is_numeric_dtype(X[c]):
                numeric_features.append(c)
            else:
                categorical_features.append(c)

        numeric_transformer = Pipeline(
            steps=[
                ("imputer", SimpleImputer(strategy="median")),
            ]
        )

        categorical_transformer = Pipeline(
            steps=[
                ("imputer", SimpleImputer(strategy="constant", fill_value="UNKNOWN")),
                ("onehot", OneHotEncoder(handle_unknown="ignore")),
            ]
        )

        preprocessor = ColumnTransformer(
            transformers=[
                ("num", numeric_transformer, numeric_features),
                ("cat", categorical_transformer, categorical_features),
            ],
            remainder="drop",
        )

        update_progress(progress_path, model_run_id, "RUNNING", "SPLITTING", 45, "Splitting train and test sets")

        class_counts = y.value_counts()
        can_stratify = True
        for cls, cnt in class_counts.items():
            if int(cnt) < 2:
                can_stratify = False
            if int(cnt) * test_size < 1.0:
                can_stratify = False
            if int(cnt) * (1.0 - test_size) < 1.0:
                can_stratify = False

        stratify_arg = y if can_stratify else None
        if not can_stratify:
            warnings.append("STRATIFY_NOT_APPLIED")

        X_train, X_test, y_train, y_test = train_test_split(
            X,
            y,
            test_size=test_size,
            random_state=random_state,
            stratify=stratify_arg,
        )

        train_class_dist = y_train.value_counts().to_dict()
        test_class_dist = y_test.value_counts().to_dict()

        if len(set(y_train.tolist())) < 2:
            result = build_result_error(model_run_id, "INVALID_LABEL_DISTRIBUTION", "TRAIN_SPLIT_SINGLE_CLASS", warnings)
            write_json(result_path, result)
            return 0

        for cls in trained_classes:
            if cls not in train_class_dist:
                warnings.append(f"MISSING_CLASS_IN_TRAIN:{cls}")
            if cls not in test_class_dist:
                warnings.append(f"MISSING_CLASS_IN_TEST:{cls}")

        update_progress(progress_path, model_run_id, "RUNNING", "TRAINING", 60, "Training Decision Tree model")

        classifier = DecisionTreeClassifier(
            criterion=criterion,
            random_state=random_state,
            class_weight=class_weight,
            max_depth=max_depth,
            min_samples_split=min_samples_split,
            min_samples_leaf=min_samples_leaf,
            splitter="best",
        )

        pipeline = Pipeline(
            steps=[
                ("preprocessor", preprocessor),
                ("classifier", classifier),
            ]
        )

        pipeline.fit(X_train, y_train)

        y_pred_train = pipeline.predict(X_train)
        y_pred_test = pipeline.predict(X_test)

        train_score = float(accuracy_score(y_train, y_pred_train))
        test_score = float(accuracy_score(y_test, y_pred_test))

        update_progress(progress_path, model_run_id, "RUNNING", "EVALUATING", 75, "Evaluating metrics and confusion matrix")

        accuracy = float(accuracy_score(y_test, y_pred_test))
        try:
            balanced_acc = float(balanced_accuracy_score(y_test, y_pred_test))
        except Exception:
            balanced_acc = None
            warnings.append("BALANCED_ACCURACY_NOT_AVAILABLE")

        pr, rc, f1, sup = precision_recall_fscore_support(
            y_test,
            y_pred_test,
            labels=trained_classes,
            zero_division=0,
        )

        classification = classification_report(
            y_test,
            y_pred_test,
            labels=trained_classes,
            output_dict=True,
            zero_division=0,
        )

        macro_precision = safe_float(classification.get("macro avg", {}).get("precision"), 0.0)
        macro_recall = safe_float(classification.get("macro avg", {}).get("recall"), 0.0)
        macro_f1 = safe_float(classification.get("macro avg", {}).get("f1-score"), 0.0)
        weighted_precision = safe_float(classification.get("weighted avg", {}).get("precision"), 0.0)
        weighted_recall = safe_float(classification.get("weighted avg", {}).get("recall"), 0.0)
        weighted_f1 = safe_float(classification.get("weighted avg", {}).get("f1-score"), 0.0)

        majority_label = y_train.value_counts().idxmax()
        baseline_pred = np.array([majority_label] * len(y_test))
        baseline_accuracy = float(accuracy_score(y_test, baseline_pred))

        overfitting_gap = float(train_score - test_score)
        if overfitting_gap > 0.15:
            warnings.append("OVERFITTING_GAP_HIGH")

        cm = confusion_matrix(y_test, y_pred_test, labels=trained_classes)
        cm_norm = normalize_matrix(cm)

        update_progress(progress_path, model_run_id, "RUNNING", "EXPORTING_ARTIFACTS", 88, "Exporting artifacts and explainability outputs")

        preprocessor_fitted = pipeline.named_steps["preprocessor"]
        classifier_fitted = pipeline.named_steps["classifier"]
        encoded_feature_names = preprocessor_fitted.get_feature_names_out().tolist()
        importances = classifier_fitted.feature_importances_.tolist()
        raw_feature_importance_rows = build_feature_importance_rows(actual_trained_features, encoded_feature_names, importances, numeric_features, categorical_features, feature_definitions, warnings)

        encoded_fi_rows = []
        for i, feature_name in enumerate(encoded_feature_names):
            encoded_fi_rows.append(
                {
                    "feature": feature_name,
                    "importance": float(importances[i]) if i < len(importances) else 0.0,
                }
            )
        encoded_fi_rows.sort(key=lambda x: x["importance"], reverse=True)

        model_path = os.path.join(artifact_dir, "model.joblib")
        metadata_path = os.path.join(artifact_dir, "model_metadata.json")
        metrics_path = os.path.join(artifact_dir, "metrics.json")
        report_path = os.path.join(artifact_dir, "classification_report.json")
        cm_path = os.path.join(artifact_dir, "confusion_matrix.json")
        cmn_path = os.path.join(artifact_dir, "confusion_matrix_normalized.json")
        fi_json_path = os.path.join(artifact_dir, "feature_importance.json")
        fi_csv_path = os.path.join(artifact_dir, "feature_importance.csv")
        fi_encoded_json_path = os.path.join(artifact_dir, "feature_importance_encoded.json")
        rules_path = os.path.join(artifact_dir, "decision_tree_rules.txt")
        tree_png_path = os.path.join(artifact_dir, "decision_tree.png")
        tree_simple_png_path = os.path.join(artifact_dir, "decision_tree_simplified.png")
        train_log_path = os.path.join(artifact_dir, "training_log.txt")
        version_path = os.path.join(artifact_dir, "requirements_versions.json")
        checksums_path = os.path.join(artifact_dir, "checksums.json")

        model_payload = {
            "pipeline": pipeline,
            "trained_classes": trained_classes,
            "missing_classes": missing_classes,
            "model_scope": model_scope,
            "raw_selected_features": raw_selected_features,
            "actual_trained_features": actual_trained_features,
            "encoded_feature_names": encoded_feature_names,
            "numeric_features": numeric_features,
            "categorical_features": categorical_features,
            "warnings": warnings,
            "label_column": label_col,
        }
        joblib.dump(model_payload, model_path)

        with open(fi_csv_path, "w", encoding="utf-8", newline="") as f:
            writer = csv.writer(f)
            writer.writerow(["rank", "training_feature_order", "feature_code", "feature_display_name", "feature_group", "raw_importance", "normalized_percent"])
            for row in raw_feature_importance_rows:
                writer.writerow([row["rank"], row["training_feature_order"], row["feature_code"], row["feature_display_name"], row["feature_group"], row["raw_importance"], row["normalized_percent"]])

        write_json(fi_json_path, raw_feature_importance_rows)
        write_json(fi_encoded_json_path, encoded_fi_rows)

        rules_text = export_text(classifier_fitted, feature_names=encoded_feature_names)
        with open(rules_path, "w", encoding="utf-8") as f:
            f.write(rules_text)

        fig_width = min(80, max(24, int(max(10, len(encoded_feature_names)) * 0.6)))
        fig_height = 18
        plt.figure(figsize=(fig_width, fig_height))
        plot_tree(
            classifier_fitted,
            feature_names=encoded_feature_names,
            class_names=trained_classes,
            filled=True,
            rounded=True,
            fontsize=7,
        )
        plt.tight_layout()
        plt.savefig(tree_png_path, dpi=200)
        plt.savefig(os.path.join(artifact_dir, "decision_tree.svg"), format="svg")
        plt.close()

        plt.figure(figsize=(20, 12))
        plot_tree(
            classifier_fitted,
            feature_names=encoded_feature_names,
            class_names=trained_classes,
            filled=True,
            rounded=True,
            fontsize=8,
            max_depth=3,
        )
        plt.tight_layout()
        plt.savefig(tree_simple_png_path, dpi=200)
        plt.close()

        per_class = {}
        for idx, cls in enumerate(trained_classes):
            per_class[cls] = {
                "precision": float(pr[idx]),
                "recall": float(rc[idx]),
                "f1_score": float(f1[idx]),
                "support": int(sup[idx]),
            }

        metrics = {
            "accuracy": accuracy,
            "balanced_accuracy": balanced_acc,
            "macro_precision": macro_precision,
            "macro_recall": macro_recall,
            "macro_f1": macro_f1,
            "weighted_precision": weighted_precision,
            "weighted_recall": weighted_recall,
            "weighted_f1": weighted_f1,
            "train_score": train_score,
            "test_score": test_score,
            "overfitting_gap": overfitting_gap,
            "baseline_accuracy": baseline_accuracy,
            "majority_class_label": str(majority_label),
            "per_class": per_class,
            "support_total": int(sum(int(v["support"]) for v in per_class.values())),
            "train_rows": int(len(X_train)),
            "test_rows": int(len(X_test)),
            "total_rows": int(len(df)),
            "tree_depth": int(classifier_fitted.get_depth()),
            "leaf_count": int(classifier_fitted.get_n_leaves()),
        }

        write_json(metrics_path, metrics)
        write_json(report_path, classification)
        write_json(
            cm_path,
            {
                "labels": trained_classes,
                "matrix": cm.tolist(),
                "shape": [int(cm.shape[0]), int(cm.shape[1])],
            },
        )
        write_json(
            cmn_path,
            {
                "labels": trained_classes,
                "matrix": cm_norm.tolist(),
                "shape": [int(cm_norm.shape[0]), int(cm_norm.shape[1])],
            },
        )

        versions = {
            "python": sys.version,
            "platform": platform.platform(),
            "scikit_learn": sklearn_version,
            "pandas": pd.__version__,
            "numpy": np.__version__,
            "joblib": joblib.__version__,
            "matplotlib": matplotlib.__version__,
        }
        write_json(version_path, versions)

        metadata = {
            "model_run_id": model_run_id,
            "dataset_run_id": str(train_input.get("dataset_run_id", "")),
            "algorithm": "DecisionTreeClassifier",
            "algorithm_code": "DECISION_TREE",
            "algorithm_version": sklearn_version,
            "created_at": now_iso(),
            "created_by": train_input.get("created_by"),
            "parameters": {
                "criterion": criterion,
                "max_depth": max_depth,
                "min_samples_split": min_samples_split,
                "min_samples_leaf": min_samples_leaf,
                "splitter": "best",
                "class_weight": class_weight_raw,
                "test_size": test_size,
                "random_state": random_state,
            },
            "raw_feature_list": raw_selected_features,
            "trained_feature_list": actual_trained_features,
            "excluded_metadata_fields": excluded_metadata_fields,
            "excluded_leakage_fields": excluded_leakage_fields,
            "numeric_features": numeric_features,
            "categorical_features": categorical_features,
            "encoded_feature_names": encoded_feature_names,
            "encoded_feature_count": len(encoded_feature_names),
            "feature_importance_count": len(raw_feature_importance_rows),
            "label_code": label_col,
            "expected_classes": expected_classes,
            "trained_classes": trained_classes,
            "missing_classes": missing_classes,
            "model_scope": model_scope,
            "train_rows": int(len(X_train)),
            "test_rows": int(len(X_test)),
            "total_rows": int(len(df)),
            "train_class_distribution": {k: int(v) for k, v in train_class_dist.items()},
            "test_class_distribution": {k: int(v) for k, v in test_class_dist.items()},
            "warnings": sorted(list(set(warnings))),
            "metrics_summary": {
                "accuracy": accuracy,
                "balanced_accuracy": balanced_acc,
                "macro_f1": macro_f1,
                "weighted_f1": weighted_f1,
                "baseline_accuracy": baseline_accuracy,
                "train_score": train_score,
                "test_score": test_score,
                "overfitting_gap": overfitting_gap,
                "tree_depth": int(classifier_fitted.get_depth()),
                "leaf_count": int(classifier_fitted.get_n_leaves()),
            },
            "dataset_checksum": file_sha256(dataset_csv_path),
            "model_checksum": file_sha256(model_path),
            "python_version": sys.version,
            "scikit_learn_version": sklearn_version,
        }
        write_json(metadata_path, metadata)

        with open(train_log_path, "w", encoding="utf-8") as f:
            f.write(f"[{now_iso()}] Decision Tree training completed\n")
            f.write(f"model_run_id={model_run_id}\n")
            f.write(f"dataset_run_id={train_input.get('dataset_run_id', '')}\n")
            f.write(f"trained_classes={trained_classes}\n")
            f.write(f"missing_classes={missing_classes}\n")
            f.write(f"model_scope={model_scope}\n")
            f.write(f"train_rows={len(X_train)}\n")
            f.write(f"test_rows={len(X_test)}\n")
            f.write(f"accuracy={accuracy}\n")
            f.write(f"balanced_accuracy={balanced_acc}\n")
            f.write(f"macro_f1={macro_f1}\n")
            f.write(f"weighted_f1={weighted_f1}\n")
            f.write(f"baseline_accuracy={baseline_accuracy}\n")
            f.write(f"train_score={train_score}\n")
            f.write(f"test_score={test_score}\n")
            f.write(f"overfitting_gap={overfitting_gap}\n")
            if warnings:
                f.write("warnings=\n")
                for w in sorted(set(warnings)):
                    f.write(f"- {w}\n")

        checksums = {}
        for file_name in [
            "model.joblib",
            "model_metadata.json",
            "metrics.json",
            "classification_report.json",
            "confusion_matrix.json",
            "confusion_matrix_normalized.json",
            "feature_importance.json",
            "feature_importance.csv",
                "feature_importance_encoded.json",
            "decision_tree_rules.txt",
            "decision_tree.png",
            "decision_tree.svg",
            "decision_tree_simplified.png",
            "training_log.txt",
            "requirements_versions.json",
        ]:
            full_path = os.path.join(artifact_dir, file_name)
            if os.path.isfile(full_path):
                checksums[file_name] = file_sha256(full_path)
        write_json(checksums_path, checksums)

        update_progress(progress_path, model_run_id, "RUNNING", "FINALIZING", 96, "Finalizing model metadata and checksums")

        status = "READY_WITH_WARNING" if (len(warnings) > 0 or len(missing_classes) > 0) else "READY"
        result = {
            "model_run_id": model_run_id,
            "status": status,
            "error_message": "",
            "warnings": sorted(list(set(warnings))),
            "metrics": metrics,
            "trained_classes": trained_classes,
            "missing_classes": missing_classes,
            "model_scope": model_scope,
            "artifacts": {
                "model": "model.joblib",
                "model_metadata": "model_metadata.json",
                "metrics": "metrics.json",
                "classification_report": "classification_report.json",
                "confusion_matrix": "confusion_matrix.json",
                "confusion_matrix_normalized": "confusion_matrix_normalized.json",
                "feature_importance_json": "feature_importance.json",
                "feature_importance_csv": "feature_importance.csv",
                "feature_importance_encoded_json": "feature_importance_encoded.json",
                "decision_tree_rules": "decision_tree_rules.txt",
                "decision_tree_image": "decision_tree.png",
                "decision_tree_image_svg": "decision_tree.svg",
                "decision_tree_image_simplified": "decision_tree_simplified.png",
                "training_log": "training_log.txt",
                "requirements_versions": "requirements_versions.json",
                "checksums": "checksums.json",
            },
            "class_distribution": {
                "train": {k: int(v) for k, v in train_class_dist.items()},
                "test": {k: int(v) for k, v in test_class_dist.items()},
                "full": {k: int(v) for k, v in y.value_counts().to_dict().items()},
            },
            "top_feature_importance": raw_feature_importance_rows[:20],
            "tree_depth": int(classifier_fitted.get_depth()),
            "leaf_count": int(classifier_fitted.get_n_leaves()),
        }

        write_json(result_path, result)
        update_progress(progress_path, model_run_id, status, "COMPLETE", 100, "Training complete")

        return 0
    except Exception as exc:
        result = build_result_error(model_run_id, "FAILED", str(exc), warnings)
        write_json(result_path, result)
        update_progress(progress_path, model_run_id, "FAILED", "COMPLETE", 100, f"Training failed: {exc}")
        return 0


def explain_mode(input_path: str, result_path: str):
    payload = read_json(input_path)
    model_path = str(payload.get("model_path", ""))
    metadata_path = str(payload.get("metadata_path", ""))
    row = payload.get("row") or {}

    if not os.path.isfile(model_path):
        write_json(result_path, {"success": False, "error": "MODEL_FILE_NOT_FOUND"})
        return 0
    if not os.path.isfile(metadata_path):
        write_json(result_path, {"success": False, "error": "MODEL_METADATA_NOT_FOUND"})
        return 0

    model_payload = joblib.load(model_path)
    metadata = read_json(metadata_path)

    pipeline = model_payload["pipeline"]
    trained_classes = list(model_payload.get("trained_classes") or [])
    missing_classes = list(model_payload.get("missing_classes") or [])
    actual_trained_features = list(model_payload.get("actual_trained_features") or [])
    encoded_feature_names = list(model_payload.get("encoded_feature_names") or [])
    numeric_features = set(model_payload.get("numeric_features") or [])

    row_data = {}
    for feature in actual_trained_features:
        value = row.get(feature)
        if feature in numeric_features:
            if value in [None, "", "NULL", "null", "None"]:
                row_data[feature] = np.nan
            else:
                row_data[feature] = pd.to_numeric(value, errors="coerce")
        else:
            row_data[feature] = value

    df_row = pd.DataFrame([row_data], columns=actual_trained_features)

    pred = pipeline.predict(df_row)[0]
    prob_map = {}
    if hasattr(pipeline, "predict_proba"):
        probs = pipeline.predict_proba(df_row)[0]
        classes = pipeline.named_steps["classifier"].classes_.tolist()
        for i, cls in enumerate(classes):
            prob_map[str(cls)] = float(probs[i])

    X_trans = pipeline.named_steps["preprocessor"].transform(df_row)
    if hasattr(X_trans, "toarray"):
        X_trans_dense = X_trans.toarray()[0]
    else:
        X_trans_dense = np.asarray(X_trans)[0]

    clf = pipeline.named_steps["classifier"]
    node_indicator = clf.decision_path(X_trans)
    leaf_id = int(clf.apply(X_trans)[0])
    node_index = node_indicator.indices[node_indicator.indptr[0]:node_indicator.indptr[1]]

    feature = clf.tree_.feature
    threshold = clf.tree_.threshold

    def decode_feature_name(name: str):
        if "__" not in name:
            return {"display_name": name, "base_feature": name, "category": None}

        prefix, tail = name.split("__", 1)

        if prefix == "num":
            return {"display_name": tail, "base_feature": tail, "category": None}

        if "_" not in tail:
            return {"display_name": tail, "base_feature": tail, "category": None}

        first, rest = tail.split("_", 1)
        if first and rest:
            return {
                "display_name": f"{first} = {rest}",
                "base_feature": first,
                "category": rest,
            }

        return {"display_name": tail, "base_feature": tail, "category": None}

    path_nodes = []
    for node_id in node_index:
        node_id_int = int(node_id)
        node_payload = {
            "node_id": node_id_int,
            "is_leaf": bool(feature[node_id_int] == -2),
        }
        if feature[node_id_int] != -2:
            feat_idx = int(feature[node_id_int])
            feat_name = encoded_feature_names[feat_idx] if feat_idx < len(encoded_feature_names) else f"encoded_feature_{feat_idx}"
            feat_human = decode_feature_name(feat_name)
            feat_value = float(X_trans_dense[feat_idx]) if feat_idx < len(X_trans_dense) else None
            th = float(threshold[node_id_int])
            direction = "left" if (feat_value is not None and feat_value <= th) else "right"
            operator = "<=" if direction == "left" else ">"
            node_payload.update(
                {
                    "feature_index": feat_idx,
                    "feature_name": feat_name,
                    "feature_name_human": feat_human["display_name"],
                    "base_feature": feat_human["base_feature"],
                    "category": feat_human["category"],
                    "feature_value": feat_value,
                    "threshold": th,
                    "operator": operator,
                    "direction": direction,
                    "condition": f"{feat_name} {operator} {th}",
                    "condition_human": f"{feat_human['display_name']} {operator} {th}",
                }
            )
        path_nodes.append(node_payload)

    leaf_distribution = {}
    leaf_probabilities = {}
    class_labels = clf.classes_.tolist()
    leaf_samples = 0
    if leaf_id >= 0:
        leaf_values = clf.tree_.value[leaf_id][0]
        leaf_total = float(np.sum(leaf_values))
        for idx, cls in enumerate(class_labels):
            count_val = float(leaf_values[idx]) if idx < len(leaf_values) else 0.0
            leaf_distribution[str(cls)] = count_val
            leaf_probabilities[str(cls)] = (count_val / leaf_total) if leaf_total > 0 else 0.0
        leaf_samples = int(clf.tree_.n_node_samples[leaf_id])

    explain = {
        "success": True,
        "model_run_id": payload.get("model_run_id"),
        "predicted_label": str(pred),
        "class_probabilities": prob_map,
        "decision_path": path_nodes,
        "node_conditions": [n.get("condition") for n in path_nodes if n.get("condition")],
        "node_conditions_human": [n.get("condition_human") for n in path_nodes if n.get("condition_human")],
        "final_leaf": leaf_id,
        "leaf_samples": leaf_samples,
        "leaf_class_distribution": leaf_distribution,
        "leaf_class_probabilities": leaf_probabilities,
        "training_classes": trained_classes,
        "missing_classes": missing_classes,
        "model_scope": metadata.get("model_scope"),
        "warnings": metadata.get("warnings", []),
    }

    write_json(result_path, explain)
    return 0


def main():
    parser = argparse.ArgumentParser(description="URANS Decision Tree trainer")
    parser.add_argument("--mode", choices=["train", "explain"], required=True)
    parser.add_argument("--input", required=True)
    parser.add_argument("--result", required=True)
    parser.add_argument("--progress", required=False)
    args = parser.parse_args()

    if args.mode == "train":
        if not args.progress:
            raise RuntimeError("--progress is required for train mode")
        return train_mode(args.input, args.result, args.progress)

    return explain_mode(args.input, args.result)


if __name__ == "__main__":
    sys.exit(main())
