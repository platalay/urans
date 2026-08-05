# ML_FEATURE_BUILDER_ANALYSIS

## 1. Executive Summary

URANS currently has **notification-centric risk logic**, a **prototype ML configuration page**, and a **compliance history module**, but it does **not** yet have a real, reusable ML feature registry or dataset pipeline.

The closest code to a feature builder is `private/classes/HistoricalVesselFeatureService.php`, but it is a **risk-result helper**, not a general training feature builder. It produces historical vessel features for one notification at a time and is tightly coupled to the current risk-result page.

The ML page at `public/admin/models/train.php` is a **partial UI shell**: it reads live counts from notification tables and reads the active model from `ml_models`, but the train/deploy actions are browser-side simulation only. There is no backend training job, no dataset snapshot storage, no feature/label registry tables, and no prediction pipeline discovered in the code.

The current best next implementation step is **B. Notification-level Feature Builder**. That is the first missing layer needed to turn the existing input sources into one dataset row per notification before a label builder or training pipeline can be made real.

## 1.1 Canonical 51-Feature Coverage (Active Runtime Set)

This section is the canonical list of the **51 active features** used by the current ML dataset runtime.

Source of truth used:
- `storage/ml/datasets/DS-20260803-092643-864F/manifest.json` (`selected_feature_codes`, `selected_feature_types`, `selected_feature_requirements`)
- `private/config/ml_feature_groups.php` (group mapping)

Verification:
- `selected_feature_codes.count = 51`

### Group: notification (7)

| Feature Code | Type | Required for Training | Completeness | Nullable |
|---|---|---:|---:|---:|
| activity_type | categorical | 1 | 1 | 0 |
| notification_month | count | 1 | 1 | 0 |
| day_of_year | count | 1 | 1 | 0 |
| day_of_month | count | 1 | 1 | 0 |
| notification_day_of_week | count | 1 | 1 | 0 |
| notification_hour | count | 1 | 1 | 0 |
| has_vessel_master | flag | 1 | 1 | 0 |

### Group: dqf (5)

| Feature Code | Type | Required for Training | Completeness | Nullable |
|---|---|---:|---:|---:|
| dqf_high_count | count | 0 | 0 | 1 |
| dqf_warn_count | count | 0 | 0 | 1 |
| dqf_total_count | count | 0 | 0 | 1 |
| dqf_high_flag | flag | 0 | 0 | 1 |
| dqf_warn_flag | flag | 0 | 0 | 1 |

### Group: cc (2)

| Feature Code | Type | Required for Training | Completeness | Nullable |
|---|---|---:|---:|---:|
| cc_count | count | 0 | 0 | 1 |
| cc_multiple_flag | flag | 0 | 0 | 1 |

### Group: species (3)

| Feature Code | Type | Required for Training | Completeness | Nullable |
|---|---|---:|---:|---:|
| species_count | count | 0 | 0 | 1 |
| species_multiple_flag | flag | 0 | 0 | 1 |
| species_missing_flag | flag | 0 | 0 | 1 |

### Group: preliminary_weight (2)

| Feature Code | Type | Required for Training | Completeness | Nullable |
|---|---|---:|---:|---:|
| has_preliminary_weight | flag | 0 | 0 | 1 |
| estimated_weight_kg | amount | 0 | 0 | 1 |

### Group: port (2)

| Feature Code | Type | Required for Training | Completeness | Nullable |
|---|---|---:|---:|---:|
| declared_port_count | count | 0 | 0 | 1 |
| multiple_port_flag | flag | 0 | 0 | 1 |

### Group: importer (2)

| Feature Code | Type | Required for Training | Completeness | Nullable |
|---|---|---:|---:|---:|
| importer_count | count | 0 | 0 | 1 |
| multiple_importer_flag | flag | 0 | 0 | 1 |

### Group: historical_behaviour (11)

| Feature Code | Type | Required for Training | Completeness | Nullable |
|---|---|---:|---:|---:|
| is_first_entry | flag | 0 | 0 | 1 |
| previous_entry_count | count | 0 | 0 | 1 |
| entry_count_7d | count | 0 | 0 | 1 |
| entry_count_30d | count | 0 | 0 | 1 |
| entry_count_90d | count | 0 | 0 | 1 |
| days_since_previous_entry | days | 0 | 0 | 1 |
| last_port_of_entry | categorical | 0 | 0 | 1 |
| annual_species_diversity | count | 0 | 0 | 1 |
| historical_port_mismatch_count | count | 0 | 0 | 1 |
| historical_port_mismatch_rate | percentage | 0 | 0 | 1 |
| historical_weight_mismatch_rate | percentage | 0 | 0 | 1 |

### Group: supply_chain_behaviour (5)

| Feature Code | Type | Required for Training | Completeness | Nullable |
|---|---|---:|---:|---:|
| historical_importer_count | count | 0 | 0 | 1 |
| historical_port_count | count | 0 | 0 | 1 |
| historical_importer_port_pair_count | count | 0 | 0 | 1 |
| primary_importer_share | percentage | 0 | 0 | 1 |
| primary_port_share | percentage | 0 | 0 | 1 |

### Group: compliance (12)

| Feature Code | Type | Required for Training | Completeness | Nullable |
|---|---|---:|---:|---:|
| compliance_total_before_notification | count | 0 | 0 | 1 |
| legal_violation_count_12m | count | 0 | 0 | 1 |
| legal_violation_count_24m | count | 0 | 0 | 1 |
| administrative_action_count_12m | count | 0 | 0 | 1 |
| abnormal_event_count_6m | count | 0 | 0 | 1 |
| abnormal_event_count_12m | count | 0 | 0 | 1 |
| rejected_count_12m | count | 0 | 0 | 1 |
| port_entry_denied_count_24m | count | 0 | 0 | 1 |
| inspection_refused_count_12m | count | 0 | 0 | 1 |
| license_revoked_count_24m | count | 0 | 0 | 1 |
| vessel_detained_count_24m | count | 0 | 0 | 1 |
| days_since_last_compliance | days | 0 | 0 | 1 |

### Coverage summary

| Group | Feature Count |
|---|---:|
| notification | 7 |
| dqf | 5 |
| cc | 2 |
| species | 3 |
| preliminary_weight | 2 |
| port | 2 |
| importer | 2 |
| historical_behaviour | 11 |
| supply_chain_behaviour | 5 |
| compliance | 12 |
| **Total** | **51** |

## 2. Current ML Architecture

### What exists now

- Risk label source lives in `public/inspector/notification/risk_result.php`
- Prototype ML UI lives in `public/admin/models/train.php`
- Model listing UI lives in `public/admin/models/index.php`
- Historical feature helper lives in `private/classes/HistoricalVesselFeatureService.php`
- Compliance history is available in `public/vessel/view.php` and `private/classes/ComplianceRecordService.php`

### What does not exist as a real pipeline

- No `FeatureBuilder` service class found
- No `LabelBuilder` service class found
- No `DatasetBuilder` service class found
- No dataset snapshot or dataset version table found
- No backend train endpoint found
- No Python training scripts found in the repository tree
- No prediction API or model-serving endpoint found
- No feature registry table found
- No label registry table found

### Current architecture classification

- Feature Definitions: **NOT IMPLEMENTED**
- Label Definitions: **NOT IMPLEMENTED**
- Feature Builder: **PARTIAL** via historical risk helper only
- Label Builder: **NOT IMPLEMENTED**
- Dataset Builder: **NOT IMPLEMENTED**
- Dataset Preview: **UI SHELL / PARTIAL**
- Training Dataset Storage: **NOT IMPLEMENTED**
- Model Training Backend: **UI SHELL / PARTIAL**
- Prediction Pipeline: **NOT IMPLEMENTED**

## 3. Feature Definitions Findings

### Table existence

No table named `ml_feature_definitions` was found in the inspected repository code or SQL artifacts.

### UI / page existence

No dedicated feature-definition management page was found.

### What is present instead

The current feature list is hardcoded in `public/admin/models/train.php` as a PHP array used only for display and checkbox rendering.

### Field reality

Because no feature-definition table exists in the repository, the requested fields are not present as database-backed metadata:

- `feature_code`: not found as a registry field
- `feature_name_th`: not found as a registry field
- `feature_name_en`: not found as a registry field
- `feature_group`: not found as a registry field
- `data_type`: not found as a registry field
- `source_module`: not found as a registry field
- `calculation_method`: not found as a registry field
- `is_active`: not found as a registry field
- `sort_order`: not found as a registry field

### Add/Edit/Enable/Disable

No database-backed feature-definition CRUD was found. There is no Add/Edit/Enable/Disable workflow for feature definitions.

### Feature registry / service layer

No central feature registry service was found. The codebase still requires code-level feature extraction where features are computed.

### Feature list that exists in UI only

The training page exposes a hardcoded list of feature labels for presentation. That list is not backed by a feature-definition table or a runtime registry.

### Conclusion

Feature Definitions are currently a **prototype UI concept only**, not an implemented registry layer.

## 4. Label Definitions Findings

### Table existence

No table named `ml_label_definitions` was found in the inspected repository code or SQL artifacts.

### UI / page existence

No dedicated label-definition management page was found.

### What is present instead

The train page offers a single target selector with `risk_level` as the only option. That is hardcoded in `public/admin/models/train.php`.

### Field reality

Because no label-definition table exists in the repository, the requested fields are not present as database-backed metadata:

- `label_code`: not found as a registry field
- `label_name_th`: not found as a registry field
- `label_name_en`: not found as a registry field
- `label_type`: not found as a registry field
- `source`: not found as a registry field
- `allowed_values`: not found as a registry field
- `calculation_method`: not found as a registry field
- `is_active`: not found as a registry field

### Label RISK_LEVEL

A label target named `risk_level` exists only as a UI target option in `public/admin/models/train.php`. There is no label registry backing it.

### Label service layer

No reusable label-calculation service was found. The label source must still be derived from existing risk logic.

### Conclusion

Label Definitions are **not implemented** as a registry. The only concrete label target exposed in the UI is `risk_level`.

## 5. Current Feature Builder Findings

### Closest existing component

The closest thing to a feature builder is `private/classes/HistoricalVesselFeatureService.php`.

### What it does

It computes historical vessel features for a single notification using:

- `notifications`
- `pps_port_calls`
- `pps_vessel_mapping`
- `notification_preliminary_weight`
- `notification_preliminary_weight_importers`
- `notification_port`
- `transhipment_controls`
- `ref_person`
- `ref_port`

### Input grain

- The grain is effectively `notification_id`, with vessel-level history resolved through `notifications.vessel_master_id`.

### Output

The service returns a structured array with:

- `status`
- `vessel_id`
- `mapping_basis`
- `cutoff_date`
- `cutoff_datetime`
- `mapping`
- `features`
- `supporting`
- `warnings`

### Important limitation

It is **not** a general feature builder for ML training. It is a notification-scoped historical helper used by the risk-result page.

### Feature-to-code mapping

There is no feature registry mapping `feature_code -> calculation method` in the codebase. Features are still created in code, not resolved from database metadata.

### Can a new feature be added through DB only?

No. Based on the inspected code, a new feature still requires code changes because no runtime feature registry or calculation dispatcher exists.

### Conclusion

There is **no true central Feature Builder** yet. There is only a **partial service-level feature extractor** for historical risk context.

## 6. Dataset Builder and Preview Findings

### Dataset Preview page

No dedicated dataset preview page was found.

### Path reality

The closest page is `public/admin/models/train.php`, but it is a prototype training console rather than a real dataset preview endpoint.

### Backend endpoint reality

No backend endpoint for dataset construction or dataset preview was found.

### Query reality

The page uses real counts from `notifications`, `notification_preliminary_weight`, and `notification_port`, but the training action itself is client-side simulation.

### Selection of feature/label

- A hardcoded feature checklist exists in the page UI
- A hardcoded `risk_level` target exists in the page UI
- Neither is tied to a persisted feature registry or label registry

### Pagination

No dataset preview table with pagination was found.

### Export CSV/JSON

No dataset export flow was found.

### Dataset storage

No dataset snapshot table, dataset version table, or dataset batch table was found.

### Train/test split

The train page shows train/test split controls, but they are not connected to a backend builder.

### Feature completeness calculation

The page calculates summary counts such as total, completed, ready, missing, training records, and testing records, but this is still a prototype console summary rather than a persisted dataset-quality engine.

### Data range / country / activity filters

The page displays source and range controls, but those controls are not wired to a real dataset-building backend.

### Classification

- Dataset Preview: **UI SHELL / PARTIAL**
- Dataset Builder: **NOT IMPLEMENTED**
- Dataset Storage: **NOT IMPLEMENTED**
- Dataset Versioning: **NOT IMPLEMENTED**

## 7. Current Risk Label Findings

### Where `risk_level` is computed

`risk_level` is computed directly inside `public/inspector/notification/risk_result.php`.

### Persistence

No persistence of the computed `risk_level` was found in the inspected risk-result path. The page computes the label in memory for the view.

### Reusable service

No reusable risk service was found for the rule-based label. The rule logic sits in the page itself.

### HIGH / MEDIUM / LOW logic

The live code starts at `LOW` and escalates using rule checks:

- DQF HIGH can force `HIGH`
- DQF WARN can force `MEDIUM`
- RB-001 through RB-008 can raise the level
- `HIGH` is never downgraded by later checks

### `final_decision` vs `risk_level`

They are not the same:

- `risk_level` is the rule-based result
- `final_decision` is a hybrid output that can incorporate the prototype ML layer

### `ml_risk_level`

The current `ml_risk_level` in the risk-result page is **prototype-only**, not an operational training label.

### Label source for the first ML dataset

The cleanest proxy label from the current system is the rule-based `risk_level` from `risk_result.php`, not `final_decision`.

Reason:

- `final_decision` mixes in prototype ML behavior
- `risk_level` is the stable rule-based output already present in the code
- using `risk_level` avoids duplicating the prototype ML layer into the label itself

### Conclusion

The current risk label exists only as page logic and should be treated as a **proxy label** from the rule engine, not as persisted ground truth.

## 8. Input Source Readiness Matrix

| Input Source | Tables / Services | Key Linkage | Date Field for Cutoff | Readiness | Leakage Risk | Feature Candidates Already Visible in Code |
|---|---|---|---|---|---|---|
| Notification | `notifications`, `notification_cc`, `notification_species`, `notification_preliminary_weight`, `notification_port` | `notifications.id`, `notifications.vessel_master_id` | `notification_date` + `notification_time` | READY | LOW if cutoff is enforced | DQF/CC/species/ports/weight inputs already used in risk logic |
| Vessel Master | `vessel_master` | `notifications.vessel_master_id -> vessel_master.id` | assessment cutoff datetime | READY | LOW | identity, registry, vessel characteristics |
| DQF | `vessel_dqf_flag` | `vessel_id = notifications.vessel_master_id` | same notification assessment time | PARTIAL | LOW | DQF HIGH / WARN counts |
| CC | `notification_cc` | `notification_id` | same notification assessment time | READY | LOW | CC count |
| Species | `notification_species`, `ref_species` | `notification_id` | same notification assessment time | READY | LOW | species count |
| Preliminary Weight | `notification_preliminary_weight`, `notification_preliminary_weight_importers` | `notification_id` | `assessment_date` in the preliminary-weight flow | READY | MEDIUM if post-assessment edits are included | `excess_percent`, importer bridge data |
| Port | `notification_port`, `ref_port` | `notification_id` | notification assessment time | READY | LOW | port count / port pattern |
| Importer | `notification_preliminary_weight_importers`, `notification_importer`, `ref_person` | `notification_id` | notification assessment time | PARTIAL | MEDIUM | importer names and importer-port relationships |
| Transhipment Control | `transhipment_controls`, `transhipment_control_importers`, `transhipment_control_inspectors` | `notification_id` | `control_date` | READY | MEDIUM | actual control date, control status, importer/inspector sets |
| Historical Behaviour | `HistoricalVesselFeatureService`, `pps_port_calls`, `pps_vessel_mapping`, `notifications` | `notifications.vessel_master_id` | `notification_datetime` cutoff | PARTIAL / OPERATIONAL in risk page | LOW if `< cutoff` is enforced | previous entry count, port mismatch, weight mismatch, importer/port concentration |
| Supply Chain Behaviour | `HistoricalVesselFeatureService`, `notification_preliminary_weight_importers`, `notification_port` | `notification_id` history under same vessel | `notification_datetime` cutoff | PARTIAL / OPERATIONAL in risk page | LOW if `< cutoff` is enforced | importer-port pair history, concentration patterns |
| Compliance Records | `vessel_compliance_records`, `ref_compliance_record_types` | `vessel_master_id` | `record_date` should be primary cutoff field | PARTIAL as data source, not yet used by risk | HIGH if `created_at` / `updated_at` / post-event edits are used | record group, record type, flags, fine amount, severity fields |

## 9. Compliance Feature Feasibility Matrix

| Feature | Status | Source Tables | Recommended Cutoff | Grain | Null / Default Behavior | Leakage Risk | Code / Service Owner Today | Feature Definition Exists? |
|---|---|---|---|---|---|---|---|---|
| `compliance_total_before_notification` | FEASIBLE | `vessel_compliance_records` | `record_date < notification_datetime` | notification_id | `0` when none | MEDIUM if `created_at` is used | new feature builder service | No |
| `legal_violation_count_12m` | FEASIBLE | `vessel_compliance_records` | `record_date` within 12 months before cutoff | notification_id | `0` | LOW if cutoff is strict | new feature builder service | No |
| `legal_violation_count_24m` | FEASIBLE | `vessel_compliance_records` | `record_date` within 24 months before cutoff | notification_id | `0` | LOW | new feature builder service | No |
| `administrative_action_count_12m` | FEASIBLE | `vessel_compliance_records` | `record_date` within 12 months before cutoff | notification_id | `0` | LOW | new feature builder service | No |
| `abnormal_event_count_6m` | FEASIBLE | `vessel_compliance_records` | `record_date` within 6 months before cutoff | notification_id | `0` | LOW | new feature builder service | No |
| `abnormal_event_count_12m` | FEASIBLE | `vessel_compliance_records` | `record_date` within 12 months before cutoff | notification_id | `0` | LOW | new feature builder service | No |
| `port_entry_denied_count_24m` | FEASIBLE | `vessel_compliance_records` | `record_date` within 24 months before cutoff | notification_id | `0` | LOW if record date is used | new feature builder service | No |
| `inspection_refused_count_12m` | FEASIBLE | `vessel_compliance_records` | `record_date` within 12 months before cutoff | notification_id | `0` | LOW if record date is used | new feature builder service | No |
| `license_revoked_count_24m` | FEASIBLE | `vessel_compliance_records` | `record_date` within 24 months before cutoff | notification_id | `0` | LOW if record date is used | new feature builder service | No |
| `vessel_detained_count_24m` | FEASIBLE | `vessel_compliance_records` | `record_date` within 24 months before cutoff | notification_id | `0` | LOW if record date is used | new feature builder service | No |
| `max_compliance_default_score` | NEEDS DECISION | `vessel_compliance_records`, `ref_compliance_record_types` | point-in-time join on record type | notification_id | null or `0` if no records | MEDIUM because `ref_compliance_record_types` is mutable unless versioned | new feature builder service | No |
| `days_since_last_compliance` | FEASIBLE | `vessel_compliance_records` | max `record_date < cutoff` | notification_id | null if no prior record | LOW | new feature builder service | No |
| `repeat_compliance_flag` | NEEDS DECISION | `vessel_compliance_records` | `record_date < cutoff` | notification_id | `0` if no prior record | LOW | new feature builder service | No |

### Notes on the matrix

- The matrix uses `record_date` as the primary evidence cutoff because that is the incident date in the compliance schema.
- `created_at` and `updated_at` should not be used as primary evidence timestamps for training.
- `max_compliance_default_score` is technically feasible, but the current code does not snapshot historical `default_score`, so a point-in-time policy is required.
- `repeat_compliance_flag` is feasible, but the business rule must be explicit because the codebase does not define what “repeat” means yet.

## 10. Data Leakage Review

### Cutoff rule to enforce

`feature_time <= notification_assessment_time`

### Inputs with leakage risk

| Input | Risk Level | Why |
|---|---|---|
| `compliance_records.created_at` | HIGH | record may be created or corrected after the event |
| `compliance_records.updated_at` | HIGH | can reflect later edits |
| `compliance_records.verification_status` | HIGH | may be changed after the incident and after notification |
| `compliance_records.record_status` | MEDIUM | `CANCELLED` / `DELETED` may happen later and must not leak into the label snapshot |
| `compliance_records.detected_date` | MEDIUM | useful only if it is before cutoff and the business rule allows it |
| `preliminary_weight` after assessment edits | MEDIUM | must only use the state present before the notification cutoff |
| `transhipment_controls.updated_at` | HIGH | later corrections may leak future knowledge |
| `pps` historical tables without cutoff filter | HIGH | would include future events if not timestamp-filtered |
| `risk_result` output from the same notification | HIGH if used as a feature | would leak the target into features |

### Inputs that are safe if cutoff is enforced

- `notifications.notification_date` / `notification_time`
- `notification_cc`
- `notification_species`
- `notification_port`
- `vessel_master` stable identity fields
- `vessel_dqf_flag` rows for the current notification
- `notification_preliminary_weight.assessment_date` when frozen at assessment time
- historical tables filtered strictly to timestamps before the cutoff
- compliance records filtered strictly to `record_date < cutoff`

### Features that should be excluded from the first training dataset if no point-in-time freeze exists

- Any feature depending on `created_at` or `updated_at` from mutable tables
- Any compliance feature derived from verification state unless the state is frozen at the time of the label
- Any label derived from `final_decision` because it mixes in prototype ML behavior

### Existing implementation pattern that can be reused

`HistoricalVesselFeatureService` already applies a cutoff-based approach for historical events using `notification_datetime < :cutoff_date`. That is the correct style to mirror for the first notification-level feature builder.

## 11. Dataset Grain and Join Map

### Grain confirmation

The best training grain from the current system is:

**1 row = 1 `notification_id`**

This matches the current notification-centric risk workflow and avoids duplicate rows from CC/species/importer/port bridge tables.

### Mermaid join map

```mermaid
flowchart LR
    N[notifications]
    VM[vessel_master]
    DQF[vessel_dqf_flag]
    CC[notification_cc]
    S[notification_species]
    PW[notification_preliminary_weight]
    P[notification_port]
    IMP[notification_preliminary_weight_importers]
    TC[transhipment_controls]
    H[HistoricalVesselFeatureService]
    CB[Historical importer/port behavior]
    CR[vessel_compliance_records]
    RT[ref_compliance_record_types]
    L[RISK_LEVEL label from risk_result.php]

    N --> VM
    N --> DQF
    N --> CC
    N --> S
    N --> PW
    PW --> IMP
    N --> P
    N --> TC
    N --> H
    H --> CB
    VM --> CR
    CR --> RT
    N --> L
```

### Join discipline

- `notifications.vessel_master_id` anchors the training row
- compliance features join through `vessel_compliance_records.vessel_master_id`
- historical behaviour joins through `notifications.notification_date` / `notification_time` with cutoff filtering
- bridge tables must be aggregated before joining to avoid row multiplication

## 12. Adding New Features to Existing Data

### If there are 10,000 existing notification rows

- A new feature does **not** require a new label if the label source stays the same
- A new feature does require rebuilding the feature dataset to populate the new column
- A new feature should usually trigger retraining of the model because the feature space changed
- A new feature definition cannot be added by DB change alone because there is no runtime registry yet
- A new feature will likely require code changes in the feature builder and then a dataset rebuild
- Dataset version should change when the feature set changes
- Model version should change after retraining

### Concrete answers from the current architecture

- Do we need to relabel all 10,000 rows? **No**, if the label source remains the same proxy label from `risk_result.php`
- Can we reuse the old label? **Yes**, if the label logic stays unchanged
- Must the dataset be rebuilt? **Yes**, to add the new column across all rows
- Must the model be retrained? **Yes**, if the feature set changes
- Can a feature be added through DB alone? **No**, not with the current codebase
- Does the dataset version need to change? **Yes**, if the feature set changes
- Does the model version need to change? **Yes**, after retraining

## 13. Recommended Next Implementation Step

### Recommended step: B. Notification-level Feature Builder

### Why this is the next step

- The system already has the inputs needed to build notification-grain features
- There is no central feature builder yet
- The dataset grain is already known: one row per notification
- The label can later be reused from the current rule-based risk output
- Compliance records can be added as one more input source only after the feature builder exists

### Dependencies

- `notifications`
- `vessel_master`
- `vessel_dqf_flag`
- `notification_cc`
- `notification_species`
- `notification_preliminary_weight`
- `notification_port`
- `notification_preliminary_weight_importers`
- `transhipment_controls`
- `HistoricalVesselFeatureService`
- `vessel_compliance_records`
- `ref_compliance_record_types`

### Files that would likely need to be created or extended if implemented later

- A new service under `private/classes/` for notification-grain feature extraction
- A small dataset preview endpoint or admin page that consumes the service
- Optional helper methods in existing services if shared queries are reused

### Schema change required?

- **Not required for the first feature-builder step**
- A schema change may become necessary later for dataset snapshots or versioning, but not for a read-only feature builder

### Acceptance criteria for that first step

- One row is produced per `notification_id`
- Features are computed only from data available before the notification cutoff
- Compliance is not yet used as a label source or model-serving input
- Output can be inspected or exported for the first dataset build

### What must not be done in the first step

- No risk engine rewrite
- No Compliance CRUD rewrite
- No Dashboard rewrite
- No schema migration for feature storage unless it becomes unavoidable
- No ML training backend yet

## 14. Files Inspected

### Docs

- `docs/URANS_VESSEL_COMPLIANCE_RECORDS_DESIGN_v2.0.md`
- `RISK.md`
- `docs/RISK_ML_ARCHITECTURE_ANALYSIS.md`

### Risk / historical feature code

- `public/inspector/notification/risk_result.php`
- `private/classes/HistoricalVesselFeatureService.php`
- `public/admin/risk_dashboard/index.php`
- `private/dashboard/services/overview_service.php`
- `private/dashboard/services/overview/inspector.php`

### ML / admin model code

- `public/admin/models/index.php`
- `public/admin/models/train.php`

### Compliance / vessel code

- `public/vessel/view.php`
- `private/classes/ComplianceRecordService.php`
- `private/classes/CompliancePermissionService.php`
- `public/compliance_records/add.php`
- `public/compliance_records/index.php`
- `public/compliance_records/view.php`
- `public/compliance_records/data.php`
- `public/compliance_record_types/index.php`
- `public/compliance_record_types/add.php`
- `public/compliance_record_types/edit.php`

### Input-source pages inspected for linkage

- `public/inspector/notification/add.php`
- `public/inspector/notification/view.php`
- `public/inspector/preliminary_weight/add.php`
- `public/inspector/preliminary_weight/edit.php`
- `public/inspector/preliminary_weight/view.php`
- `public/transhipment_controls/create.php`
- `public/transhipment_controls/edit.php`
- `public/transhipment_controls/view.php`
- `public/transhipment_controls/store.php`
- `public/transhipment_controls/update.php`

### Language files inspected

- `private/lang/en/admin.php`
- `private/lang/th/admin.php`
- `private/lang/en/risk.php`
- `private/lang/th/risk.php`
- `private/lang/en/compliance.php`
- `private/lang/th/compliance.php`

## 15. Database Tables Inspected

### Tables directly referenced in code or clearly required by the inspected code

- `notifications`
- `vessel_master`
- `vessel_dqf_flag`
- `notification_cc`
- `notification_species`
- `notification_preliminary_weight`
- `notification_preliminary_weight_importers`
- `notification_port`
- `transhipment_controls`
- `transhipment_control_importers`
- `transhipment_control_inspectors`
- `pps_port_calls`
- `pps_vessel_mapping`
- `ref_person`
- `ref_port`
- `vessel_compliance_records`
- `ref_compliance_record_types`
- `ml_models`

### Tables searched but not found as feature/label registry tables

- `ml_feature_definitions`
- `ml_label_definitions`
- dataset snapshot or dataset version tables with ML naming were not found

## 16. Outstanding Unknowns

- Exact DDL for `ml_models` was not found in repository artifacts.
- No schema file for `ml_feature_definitions` exists because no such table was found.
- No schema file for `ml_label_definitions` exists because no such table was found.
- No backend dataset storage or dataset versioning table was found.
- No Python training scripts were found in the repository tree.
- No prediction-serving endpoint was found.
- No dataset preview endpoint was found.
- No reusable label-builder service was found.

## 17. Final Recommendation

Implement **B. Notification-level Feature Builder** next.

That is the smallest missing layer that matches the current system state:

- it fits the existing notification-grain architecture
- it can reuse current input tables without changing schema
- it prepares the ground for later label generation from `risk_result.php`
- it avoids forcing a premature ML pipeline before the dataset foundation exists

The current repository is not ready for a true ML training backend yet. It is ready for the feature extraction layer that will feed one row per notification into a future dataset builder.
