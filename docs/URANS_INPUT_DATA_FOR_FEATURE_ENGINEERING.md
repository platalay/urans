# URANS Input Data for Feature Engineering

## 1. Purpose

This document describes the real source data that URANS currently uses or is positioned to use for feature engineering of a notification-level training dataset.

The scope is limited to the current codebase state:

- source code that exists in the repository
- database tables that are referenced by the code
- the current rule-based risk label source
- the current compliance module
- the current ML configuration / prototype pages
- the architecture notes in `ML_FEATURE_BUILDER_ANALYSIS.md`, `RISK_ML_ARCHITECTURE_ANALYSIS.md`, `RISK.md`, and `docs/URANS_VESSEL_COMPLIANCE_RECORDS_DESIGN_v2.0.md`

This document does not claim that a full ML training pipeline is already operational. It only describes the input data foundation that exists for a future Notification-level Feature Builder.

## 2. Dataset Grain

The intended training dataset grain is:

- **1 row = 1 `notification_id`**

Notification is the center of the dataset because the current risk label is produced per notification, and most input sources are already attached to a notification through explicit joins or through `notifications.vessel_master_id`.

This grain is consistent with the current risk page and the current historical feature helper.

## 3. Assessment Time and Data Cutoff Principle

The correct cutoff principle for feature engineering is:

- `feature_time <= notification_assessment_time`

For the current URANS codebase, the safest assessment anchor is the notification timestamp, using:

- `notifications.notification_date`
- `notifications.notification_time`

When a combined timestamp is needed, the current codebase already uses the pattern:

- `TIMESTAMP(notification_date, COALESCE(NULLIF(notification_time, ''), '00:00:00'))`

The cutoff rule is important because the system must avoid data leakage.

For training features, do not use data that was created, updated, verified, or corrected after the notification assessment moment.

## 4. Input Data Architecture

```mermaid
flowchart LR
    N[Notification]
    I[Input Sources]
    F[Feature Builder]
    D[Dataset Row\n1 row = 1 notification_id]
    L[Risk Level Label\nRISK_LEVEL]

    N --> I
    I --> F
    F --> D
    D --> L
```

The current codebase already has the input sources, but the central Notification-level Feature Builder is still missing as a formal reusable service.

## 5. Input Data Sources

### 5.1 Notification

**Purpose**

Notification is the anchor record for the training row and the assessment event.

**Source tables**

- `notifications`
- `notification_cc`
- `notification_species`
- `notification_preliminary_weight`
- `notification_port`

**Join key**

- `notifications.id`
- `notifications.vessel_master_id`
- child tables use `notification_id`

**Relevant date field**

- `notifications.notification_date`
- `notifications.notification_time`

**Available data**

The codebase already reads notification data for:

- notification date and time
- vessel link
- activity type
- registry number
- CC rows
- species rows
- preliminary weight rows
- port rows

**Possible feature outputs**

- CC count
- species count
- port count
- activity type encoding
- notification timing features
- vessel linkage flag

**Data leakage considerations**

Use only notification data that exists at assessment time. Do not use later edits.

**Current readiness**

- **READY**

---

### 5.2 Vessel Master

**Purpose**

Vessel Master provides the stable identity layer for a notification row.

**Source tables**

- `vessel_master`
- `vessel_licenses`

**Join key**

- `notifications.vessel_master_id -> vessel_master.id`
- `vessel_licenses.vessel_id -> vessel_master.id`

**Relevant date field**

- `vessel_master.created_at`
- `vessel_master.updated_at`

For feature engineering, these timestamps should be treated carefully and are usually not the primary cutoff anchor.

**Available data**

The code reads vessel name, registry, flag, owner, vessel type, dimensions, gross tonnage, status, and licenses.

**Possible feature outputs**

- vessel identity presence
- registry consistency features
- vessel type features
- flag-country features
- vessel size bucket features
- active/inactive vessel flags

**Data leakage considerations**

Identity fields are usually safe. Mutable metadata such as `updated_at` should not be used as future evidence.

**Current readiness**

- **READY**

---

### 5.3 DQF

**Purpose**

DQF flags are one of the current rule-based risk inputs and can also be used as training features.

**Source tables**

- `vessel_dqf_flag`

**Join key**

- `vessel_dqf_flag.vessel_id = notifications.vessel_master_id`

**Relevant date field**

The inspected risk code reads current active DQF rows and sorts by severity. No dedicated assessment cutoff field was found in the inspected DQF query path.

**Available data**

- DQF code
- severity
- score
- evidence JSON
- detected date/time fields in the table query path
- detected by

**Possible feature outputs**

- count of HIGH DQF flags
- count of WARN DQF flags
- highest DQF severity
- DQF score aggregation

**Data leakage considerations**

If DQF rows can be updated after the notification date, the feature builder must use a point-in-time snapshot or a strict timestamp cutoff.

**Current readiness**

- **PARTIAL**

---

### 5.4 CC

**Purpose**

CC is already a direct current risk input and can be used for dataset features.

**Source tables**

- `notification_cc`

**Join key**

- `notification_cc.notification_id = notifications.id`

**Relevant date field**

- `notifications.notification_date`
- `notifications.notification_time`

CC rows themselves do not expose a separate assessment timestamp in the inspected code.

**Available data**

- CC number rows

**Possible feature outputs**

- CC count
- CC presence flag
- CC multiplicity flag

**Data leakage considerations**

Use only CC rows attached to the notification at assessment time.

**Current readiness**

- **READY**

---

### 5.5 Species

**Purpose**

Species count is already a current risk input and can be used for feature engineering.

**Source tables**

- `notification_species`
- `ref_species`

**Join key**

- `notification_species.notification_id = notifications.id`
- `notification_species.species_id = ref_species.id`

**Relevant date field**

- `notifications.notification_date`
- `notifications.notification_time`

**Available data**

- species rows
- species names

**Possible feature outputs**

- species count
- species diversity flag
- repeated species pattern features

**Data leakage considerations**

Use species data only as it exists before or at the notification assessment time.

**Current readiness**

- **READY**

---

### 5.6 Preliminary Weight

**Purpose**

Preliminary Weight is already a current risk input and a strong candidate feature source.

**Source tables**

- `notification_preliminary_weight`
- `notification_preliminary_weight_importers`
- `ref_person`

**Join key**

- `notification_preliminary_weight.notification_id = notifications.id`
- `notification_preliminary_weight_importers.notification_preliminary_weight_id = notification_preliminary_weight.id`
- `notification_preliminary_weight_importers.person_id = ref_person.id`

**Relevant date field**

- `notification_preliminary_weight.assessment_date`
- notification timestamp cutoff for the training row

**Available data**

- `excess_percent`
- importer names
- assessor names
- CC weight
- estimated weight
- remarks
- bridge rows to importers and assessors

**Possible feature outputs**

- weight excess bucket
- weight difference percentage
- weight anomaly flag
- importer count linked to the weight assessment
- assessor count

**Data leakage considerations**

This source is sensitive because later corrections or re-assessments can leak future information. The feature builder should use only the snapshot valid at the notification cutoff.

**Current readiness**

- **READY**

---

### 5.7 Port

**Purpose**

Port data is already a current risk input and supports activity traceability features.

**Source tables**

- `notification_port`
- `ref_port`

**Join key**

- `notification_port.notification_id = notifications.id`
- `notification_port.port_id = ref_port.id`

**Relevant date field**

- `notifications.notification_date`
- `notifications.notification_time`

**Available data**

- port rows
- port names
- port order
- port snapshot fields in the notification flow

**Possible feature outputs**

- port count
- port diversity flag
- landing-port pattern features
- port concentration features

**Data leakage considerations**

Use only port rows that belong to the notification and were available before or at assessment time.

**Current readiness**

- **READY**

---

### 5.8 Importer

**Purpose**

Importer data contributes to relationship and supply-chain style features.

**Source tables**

- `notification_preliminary_weight_importers`
- `notification_importer`
- `ref_person`

**Join key**

- `notification_preliminary_weight_importers.notification_preliminary_weight_id`
- `notification_importer.notification_id`
- `ref_person.id`

**Relevant date field**

- `notifications.notification_date`
- `notifications.notification_time`

**Available data**

- importer names
- importer order
- importer remarks
- importer bridge rows

**Possible feature outputs**

- importer count
- primary importer share
- importer repetition flag
- importer concentration features
- importer-port pair features

**Data leakage considerations**

Importer relationships can change after the fact. The builder must take the historical snapshot as of the notification cutoff.

**Current readiness**

- **PARTIAL**

---

### 5.9 Transhipment Control

**Purpose**

Transhipment Control is another direct operational source that can enrich features and historical behavior.

**Source tables**

- `transhipment_controls`
- `transhipment_control_importers`
- `transhipment_control_inspectors`
- `ref_person`
- `users`

**Join key**

- `transhipment_controls.notification_id`
- bridge tables use `transhipment_control_id`

**Relevant date field**

- `transhipment_controls.control_date`
- `transhipment_controls.updated_at` should not be used as the main cutoff field

**Available data**

- control date
- control status
- actual weight
- port data
- importer and inspector assignments

**Possible feature outputs**

- control count
- control status flag
- control timing features
- importer/inspector presence flags
- port entry denial style features

**Data leakage considerations**

Controls that occurred after the notification assessment must not be included. `updated_at` is a leakage risk.

**Current readiness**

- **READY**

---

### 5.10 Historical Behaviour

**Purpose**

Historical Behaviour already exists as a feature-supporting concept in the current risk page.

**Source tables**

- `HistoricalVesselFeatureService`
- `notifications`
- `pps_port_calls`
- `pps_vessel_mapping`
- `notification_preliminary_weight`
- `notification_preliminary_weight_importers`
- `notification_port`
- `transhipment_controls`
- `ref_person`
- `ref_port`

**Join key**

- `notifications.vessel_master_id`
- history is resolved against vessel-level timeline before the notification cutoff

**Relevant date field**

- `notifications.notification_date`
- combined `notification_datetime`

**Available data**

The current service already calculates:

- previous entry count
- 7 day / 30 day / 90 day entry counts
- days since previous entry
- historical port mismatch rate
- historical weight mismatch rate
- importer and port concentration style features

**Possible feature outputs**

- previous entry count
- days since previous entry
- historical port mismatch count
- historical port mismatch rate
- historical weight mismatch rate
- importer concentration
- port concentration

**Data leakage considerations**

This source is usable only if it stays strictly before the cutoff datetime. The current service already uses cutoff logic for historical events.

**Current readiness**

- **PARTIAL**

---

### 5.11 Supply Chain Behaviour

**Purpose**

Supply Chain Behaviour is partially represented through importer-port relationship history.

**Source tables**

- `HistoricalVesselFeatureService`
- `notification_preliminary_weight_importers`
- `notification_port`
- `notifications`

**Join key**

- `notifications.vessel_master_id`
- importer and port bridges via notification history

**Relevant date field**

- `notification_datetime`

**Available data**

The current historical service already exposes relationship features such as:

- historical importer count
- historical port count
- historical importer-port pair count
- primary importer share
- primary port share
- pair concentration status

**Possible feature outputs**

- importer repetition rate
- port repetition rate
- importer-port pair concentration
- new importer flag
- new port flag
- same pair streak

**Data leakage considerations**

Only events before the cutoff may be used. Future importer/port combinations must not be folded into the current row.

**Current readiness**

- **PARTIAL**

---

### 5.12 Compliance Records

**Purpose**

Compliance Records are a valid input source for future features and are now visible in the vessel module.

**Source tables**

- `vessel_compliance_records`
- `ref_compliance_record_types`

**Join key**

- `vessel_compliance_records.vessel_master_id = vessel_master.id`
- `vessel_compliance_records.record_type_id = ref_compliance_record_types.id`

**Relevant date field**

- `vessel_compliance_records.record_date`

**Available data**

The schema and service layer provide:

- record group
- record type
- record date
- detected date
- title
- source agency
- legal reference
- case reference number
- case status
- fine amount
- fine currency
- compliance flags
- calculated severity fields
- verification status
- record status
- timestamps

**Possible feature outputs**

- compliance counts before notification
- counts by group
- counts by specific compliance flag
- days since last compliance
- compliance severity aggregates
- default score aggregates from record types

**Data leakage considerations**

This source is sensitive. The builder must not use records with `record_date` after the notification assessment time, and should not rely on `created_at` or `updated_at` as the main evidence date.

**Current readiness**

- **PARTIAL**

## 6. Label Source

### Label code

- `RISK_LEVEL`

### Allowed values

- `LOW`
- `MEDIUM`
- `HIGH`

### Current source

The current label comes from the live rule-based `risk_level` computed in `public/inspector/notification/risk_result.php`.

### Label type

- Proxy Label

### Important rule

The first label version should use the current rule-based `risk_level` only.

### What not to use as label

Do not use these as the primary training label:

- `final_decision`
- prototype `ml_risk_level`

### Why

- `final_decision` is a hybrid view result
- prototype `ml_risk_level` is a simulation layer, not a production label source
- `risk_level` is the stable rule-based output already present in the code

### Current readiness

- **READY as Proxy Label Source**

## 7. Input Readiness Matrix

| Input Source | Tables | Join Key | Cutoff Field | Feature Readiness | Leakage Risk |
|---|---|---|---|---|---|
| Notification | `notifications`, `notification_cc`, `notification_species`, `notification_preliminary_weight`, `notification_port` | `notification_id`, `vessel_master_id` | `notification_date` + `notification_time` | READY | LOW |
| Vessel Master | `vessel_master`, `vessel_licenses` | `vessel_master_id` | `created_at` / `updated_at` only as metadata | READY | LOW |
| DQF | `vessel_dqf_flag` | `vessel_master_id` | not explicitly versioned in inspected query path | PARTIAL | LOW to MEDIUM |
| CC | `notification_cc` | `notification_id` | notification assessment time | READY | LOW |
| Species | `notification_species`, `ref_species` | `notification_id` | notification assessment time | READY | LOW |
| Preliminary Weight | `notification_preliminary_weight`, `notification_preliminary_weight_importers`, `ref_person` | `notification_id` | `assessment_date` plus notification cutoff | READY | MEDIUM |
| Port | `notification_port`, `ref_port` | `notification_id` | notification assessment time | READY | LOW |
| Importer | `notification_preliminary_weight_importers`, `notification_importer`, `ref_person` | `notification_id` | notification assessment time | PARTIAL | MEDIUM |
| Transhipment Control | `transhipment_controls`, `transhipment_control_importers`, `transhipment_control_inspectors` | `notification_id` | `control_date` | READY | MEDIUM |
| Historical Behaviour | `HistoricalVesselFeatureService`, `pps_port_calls`, `pps_vessel_mapping`, `notifications` | `vessel_master_id` | `notification_datetime` cutoff | PARTIAL | LOW if cutoff is strict |
| Supply Chain Behaviour | `HistoricalVesselFeatureService`, `notification_preliminary_weight_importers`, `notification_port` | `vessel_master_id` | `notification_datetime` cutoff | PARTIAL | LOW if cutoff is strict |
| Compliance Records | `vessel_compliance_records`, `ref_compliance_record_types` | `vessel_master_id` | `record_date` | PARTIAL | MEDIUM to HIGH if mutable timestamps are used |

## 8. Compliance Input

The following compliance-derived feature candidates are reasonable from the current schema, but they must still obey the cutoff rule and should be computed only from historical rows before the notification assessment time.

| Feature Candidate | Feasible Now | Notes |
|---|---|---|
| `compliance_total_before_notification` | FEASIBLE | Count all compliance rows before the cutoff |
| `legal_violation_count_12m` | FEASIBLE | Use `record_group = 'LEGAL_VIOLATION'` within 12 months before cutoff |
| `legal_violation_count_24m` | FEASIBLE | Same logic over 24 months |
| `administrative_action_count_12m` | FEASIBLE | Use `record_group = 'ADMINISTRATIVE_ACTION'` |
| `abnormal_event_count_6m` | FEASIBLE | Use `record_group = 'ABNORMAL_EVENT'` |
| `port_entry_denied_count_24m` | FEASIBLE | Use the record type or flag fields tied to port entry denied evidence |
| `inspection_refused_count_12m` | FEASIBLE | Use the record type or inspection refused flag fields |
| `license_revoked_count_24m` | FEASIBLE | Use the license revoked flag or record type evidence |
| `vessel_detained_count_24m` | FEASIBLE | Use the vessel detained flag or record type evidence |
| `days_since_last_compliance` | FEASIBLE | Compute from latest prior `record_date` |
| `max_compliance_default_score` | FEASIBLE with policy | Requires point-in-time handling of `ref_compliance_record_types.default_score` |

### Important constraint

Do not define compliance features that depend on timestamps or states that can change after the notification cutoff unless a frozen snapshot policy exists.

### Current readiness

- **PARTIAL**

## 9. Data Leakage Prevention

The main rule is:

- `feature_time <= notification_assessment_time`

### Do not use these as feature evidence anchors

- `updated_at` after the assessment time
- `created_at` after the assessment time
- compliance records created after the assessment time
- transhipment controls created after the assessment time
- prototype ML output from the current risk page
- the risk label itself as an input feature

### Do not feed back target values into features

Do not use:

- `risk_level`
- `final_decision`
- prototype `ml_risk_level`

as training features.

### Safe pattern already visible in code

The historical feature helper already applies cutoff-based filtering against notification datetime. That style should be reused for notification-level feature engineering.

## 10. Adding New Features

If the dataset already contains 10,000 rows and a new feature is added:

- The existing label can be reused if the label logic does not change.
- The dataset must be rebuilt to populate the new feature column.
- The model must be retrained if the feature set changes.
- The dataset version should change.
- The model version should change.
- The current codebase still needs calculation code for the new feature because the feature registry is not complete.

This is the current implementation reality. It is not a recommendation beyond what the codebase can already support.

## 11. Final Summary

URANS already has the correct input data foundation for a Notification-level Feature Builder.

What exists now is:

- notification-centric source data
- vessel identity data
- DQF, CC, species, preliminary weight, port, importer, transhipment control data
- historical behaviour helper logic
- compliance records as a new input source
- a proxy label source from the live rule-based risk engine

What does not yet exist is:

- a central feature registry
- a label registry
- a dataset builder
- a dataset preview backend
- a training dataset storage layer
- a real model training backend
- a prediction pipeline

So the correct statement is:

- URANS has the input data needed to build a Notification-level feature dataset
- URANS does **not** yet have a fully implemented ML training pipeline
