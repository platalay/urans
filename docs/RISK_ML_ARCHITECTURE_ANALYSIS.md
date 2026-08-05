# RISK_ML_ARCHITECTURE_ANALYSIS

## 1. Executive Summary

The current codebase does **not** implement a direct Compliance Records -> Rule-based Risk escalation path yet. Compliance Records exist as a separate operational module, and the live risk engine in `public/inspector/notification/risk_result.php` still bases its rule decisions on Notification, DQF, CC, Species, Preliminary Weight, Port data, and a separate historical-feature service. Compliance data is present in the product and is already linked to vessel detail pages, but it is not consumed by the active rule engine.

The ML page at `public/admin/models/train.php` is a **prototype UI shell with partial read-only backing data**, not a full operational ML pipeline. It reads the current active model from `ml_models`, shows dataset and feature configuration, and uses browser-side JavaScript to simulate training output. There is no backend train endpoint, no Python pipeline in the repository, no persisted job history flow, and no prediction endpoint wired to that page.

`default_score` in `ref_compliance_record_types` is currently a reference attribute. It is displayed in the compliance record-type UI and fetched in record detail queries, but it is not used by the live risk engine or by any ML pipeline in the inspected code.

Overall conclusion: the safest and most accurate current sequence is **Compliance -> Rule-based Risk -> Dashboard -> Documentation**, but only after the rule engine actually gains a dedicated compliance ingestion layer. Today, the system is still one step earlier than that for compliance-to-risk integration.

## 2. Current Architecture

### Live modules observed

- Compliance module:
  - `public/compliance_records/*`
  - `public/compliance_record_types/*`
  - `private/classes/ComplianceRecordService.php`
  - `private/classes/CompliancePermissionService.php`
- Risk module:
  - `public/inspector/notification/risk_result.php`
  - `public/admin/risk_dashboard/index.php`
  - `private/classes/HistoricalVesselFeatureService.php`
- ML module:
  - `public/admin/models/index.php`
  - `public/admin/models/train.php`
- Vessel detail integration:
  - `public/vessel/view.php`

### Current data flow

```mermaid
flowchart LR
    N[notifications] --> R[risk_result.php]
    DQF[vessel_dqf_flag] --> R
    CC[notification_cc] --> R
    S[notification_species] --> R
    PW[notification_preliminary_weight] --> R
    P[notification_port] --> R
    H[HistoricalVesselFeatureService] --> R
    R --> F[Rule-based risk level + prototype ML result]
    F --> UI[Risk Result page / dashboard]

    VM[vessel_master] --> V[vessel/view.php]
    VCR[vessel_compliance_records] --> V
    VCRT[ref_compliance_record_types] --> V

    VCR -. not yet consumed by .-> R
    VCR -. not yet consumed by .-> H
    VCR -. not yet consumed by .-> ML[admin/models/train.php]
```

### Important structural observation

The live risk engine is not implemented as a reusable service class that other modules call. The main decision logic is concentrated in `public/inspector/notification/risk_result.php`. The only clear service abstraction involved in risk-adjacent logic is `HistoricalVesselFeatureService`, which supplies historical vessel behavior features for the risk result page.

## 3. Risk Engine Findings

### Risk page path

- Main risk result page: `public/inspector/notification/risk_result.php`
- Risk dashboard: `public/admin/risk_dashboard/index.php`
- Related historical feature service: `private/classes/HistoricalVesselFeatureService.php`

### Rule code pattern in the live engine

The live rule set is explicitly coded as:

- `RB-DQF`
- `RB-001`
- `RB-002`
- `RB-003`
- `RB-004`
- `RB-005`
- `RB-006`
- `RB-007`
- `RB-008`

The rule messages are stored as plain messages in the page logic and mapped from `private/lang/en/risk.php` and `private/lang/th/risk.php`.

### Escalation behavior

The engine uses monotonic escalation only:

- Start at `LOW`
- Any qualifying medium rule can raise the level to `MEDIUM` if it is not already `HIGH`
- High-severity conditions can raise the level to `HIGH`
- `HIGH` is never downgraded by later rules

This is visible in the order and structure of the checks in `risk_result.php`.

### Actual inputs used by the rule engine

The live rule engine uses these inputs:

- `notifications.vessel_master_id`
- Vessel DQF flags from `vessel_dqf_flag`
- `notification_cc` count
- `notification_species` count
- `notification_preliminary_weight.excess_percent`
- `notification_port` count
- `activity_type`

### Feature abstraction

There is a partial abstraction for historical features via `HistoricalVesselFeatureService`, but there is **no shared compliance-risk feature abstraction** and no reusable risk-engine service layer for compliance records.

### Risk score vs override

The current engine is **rule override driven**. There is no persisted scalar risk score in the inspected risk path. The page computes:

- `risk_level`
- `ml_score` as a prototype value
- `ml_risk_level`
- `final_decision`
- `recommended_action`

But those are page-level derived values, not a persistent engine score written to storage.

### Historical behaviour and supply chain behaviour

The current live risk page already includes a historical-feature tab through `HistoricalVesselFeatureService`. That service works with historical PPS/importer/port relationships and port/weight mismatch summaries. However, those historical features are displayed as supporting analysis and are **not currently part of the rule-based escalation checks**.

### Evidence from `RISK.md`

`RISK.md` matches the implementation in `risk_result.php` and confirms that the page is a three-layer stack:

- rule-based engine
- prototype ML layer
- hybrid final decision

That note is consistent with code, but it still does not introduce Compliance Records into the live risk path.

## 4. ML Module Findings

### ML page path

- ML configuration / training page: `public/admin/models/train.php`
- ML model list page: `public/admin/models/index.php`
- Related dashboard reference: `public/admin/risk_dashboard/index.php`

### Backend endpoint reality

No backend training endpoint was found for the ML page in the inspected code.

### Dataset builder reality

The page computes dataset summary numbers directly from existing tables, mainly `notifications`, `notification_preliminary_weight`, and `notification_port`. There is no standalone dataset-builder service or job pipeline in the repository.

### Feature definitions reality

The page displays a fixed feature list, but this is only a UI representation. There is no confirmed backend feature registry, no training job output, and no persisted feature-selection execution flow.

### Python training pipeline reality

No Python training scripts were found in the repository tree during inspection. The `private/python/` path was not present in the workspace structure, and no training script was located by search.

### Model file and job history reality

The page reads `ml_models` for the active model and shows fields such as model code, algorithm, version, status, accuracy, F1 score, model file, and trained timestamp. However:

- no insert/update path to `ml_models` was found in the inspected code
- no training job history table was found in the repository search
- no backend persistence for the train button was found
- the train button is handled entirely by client-side JavaScript

### Train button behavior

The `Train Model` button on `public/admin/models/train.php` triggers a browser-side animation and random metric generation. The `Deploy Model` button opens a SweetAlert confirmation and then shows a success modal. Neither button performs real server-side training or deployment.

### Operational state classification

This page is best classified as:

- **prototype UI shell with partial read-only data**
- not a production ML pipeline
- not a full mockup, because it does read from `ml_models` and notification data
- not an operational training system, because it has no backend execution path

## 5. Compliance Module Findings

### Compliance module paths

- Record list / CRUD: `public/compliance_records/*`
- Record type management: `public/compliance_record_types/*`
- Service layer: `private/classes/ComplianceRecordService.php`
- Vessel detail history integration: `public/vessel/view.php`

### Risk-evidence-ready fields present in the data model

The compliance record structure already contains several fields that could later support risk analysis:

- `vessel_master_id`
- `record_group`
- `record_type_id`
- `record_date`
- `detected_date`
- `title`
- `source_agency`
- `source_reference_no`
- `legal_reference`
- `case_reference_no`
- `case_status`
- `fine_amount`
- `fine_currency`
- the 10 compliance flag fields
- `calculated_severity`
- `severity_score`
- `verification_status`
- `record_status`
- `created_at`
- `updated_at`

### Actual live use of `default_score`

`default_score` is currently used only as a reference value on record-type management pages and fetched in `ComplianceRecordService::fetchRecordDetailById()`. It is **not** used in the live risk engine and is **not** used by the ML page.

### Verification status effect

`verification_status` is stored and filtered in compliance list pages, but the inspected risk engine does not consume it yet.

### Record status handling

`record_status` is already meaningful in compliance pages and vessel history pages:

- `ACTIVE`
- `CANCELLED`
- `DELETED`

The vessel detail page default summary uses `ACTIVE` only, and the status filter lets authorized roles view `CANCELLED`, `DELETED`, or `ALL`.

### Evidence date

For risk purposes, the correct evidence date in the current schema is `record_date`, because it represents when the incident or action occurred. `created_at` and `updated_at` are operational metadata and are not safe as primary risk evidence dates.

### CANCELLED / DELETED handling

The live vessel-detail implementation already excludes `CANCELLED` and `DELETED` from the summary totals, latest record, and fine totals. They remain viewable only through explicit filtering on the history table.

### Compliance integration state

Compliance Records are now visible from vessel detail pages and can prefill the add form via `vessel_master_id`, but the records are still not fed into the rule-based risk engine.

## 6. Documentation Consistency Review

### What matches implementation

The compliance design document correctly states that:

- a compliance record is not the same as vessel risk
- risk should remain the responsibility of the risk engine
- `vessel_master_id` is mandatory
- `default_score` belongs to record types as a configured reference value
- `record_status` and `verification_status` matter for lifecycle control

### What is stronger in the document than in code

The design document states that only `VERIFIED` and `ACTIVE` records may force rule-based risk escalation. That policy is **not implemented** in the inspected live risk engine yet.

The document also states that compliance records should be provided to the risk engine. The current code does not yet do this.

### Missing risk-engine document

The requested `docs/URANS_RISK_ENGINE.md` file was not present in the workspace. The closest current repository note is `RISK.md`, which is implementation-aligned and describes the current risk result page.

### Evidence from the live code

The live code supports these facts:

- risk logic is concentrated in `public/inspector/notification/risk_result.php`
- historical behaviour is already a separate service path
- compliance history is visible in `public/vessel/view.php`
- no compliance-to-risk binding exists yet

## 7. Architecture Consistency Analysis

### 1. Compliance Records should connect directly into rule-based risk now?

**Answer: No, not in the current implementation.**

Reason:

- the rule engine does not currently read `vessel_compliance_records`
- the compliance module is structurally ready as a history store, but not yet wired into risk evaluation
- the current risk page already has multiple live inputs, and adding compliance without a dedicated evidence policy would create duplication and leakage risk

### 2. The ML page is shell/prototype or real pipeline?

**Answer: It is a prototype UI shell with partial read-only backing data.**

Reason:

- it reads `ml_models`
- it reads notification-based counts to estimate dataset readiness
- train/deploy actions are client-side only
- there is no backend train job, Python pipeline, or persisted job history found in the codebase

### 3. Compliance Records should be ML features now?

**Answer: Not yet.**

Reason:

- the current ML page is not an operational feature pipeline
- there is no feature extraction layer for compliance history in the ML module
- using compliance records as ML features before the dataset and leakage policy exist would be premature

### 4. How should `default_score` be used?

**Answer: It should not be used yet as a live threshold or ML feature in the current release.**

Reason:

- the code treats it as a configurable reference value on record types
- it is not consumed by risk_result or the ML page
- no runtime rule path currently depends on it

### 5. Would RB-COMP-001 to RB-COMP-005 be redundant or conflicting?

**Answer: They would not directly conflict with the current rule engine, but they would overlap with the future history/feature direction and could create double counting if introduced without separation rules.**

Reason:

- the current engine has no compliance-based rules yet
- the current historical feature service already occupies the broader behavior-analysis space
- if compliance-based rules are added before a formal evidence-date and status policy, they can duplicate later historical or ML features

### 6. Impact of connecting Compliance into Risk now

Current risks by area:

- Current risk rules: minimal direct impact if compliance is added as a new input layer, but the rule set would need a formal policy for `ACTIVE` / `VERIFIED` / `record_date`
- Historical Behaviour: potential overlap with existing historical feature analysis if compliance history is mixed into the same concept space
- Supply Chain Behaviour: no direct alignment; compliance history is vessel-enforcement history, not supply-chain behavior
- ML Configuration page: no real impact yet, because the page is not an active pipeline
- Dataset preparation: major impact, because compliance records add new label and cutoff requirements
- Data leakage prevention: major risk, because `created_at`, `updated_at`, `verification_status`, and post-notification edits can leak future information if not frozen by cutoff date

### 7. Best development sequence from the current code state

**Recommended sequence: A. Compliance -> Rule-based Risk -> Dashboard -> Documentation**

Reason:

- Compliance already exists as a separate factual module
- the rule engine is live and has a clear insertion point
- the dashboard already reads risk outputs
- documentation should follow implementation so it reflects actual behavior

Option B is not the best fit yet because the ML module is still a prototype shell and does not have the backend pipeline needed for meaningful compliance-derived features.

### 8. Mermaid summary of current vs future state

```mermaid
flowchart TB
    subgraph Current_Live_State
        N[Notifications and DQF] --> R[Rule-based risk_result.php]
        H[HistoricalVesselFeatureService] --> R
        R --> D[Risk dashboard / result page]
        C[Vessel compliance records] --> V[Vessel detail page only]
        M[ML models page] --> MU[UI shell + read-only model list]
    end

    subgraph Intended_Next_State
        C2[Vessel compliance records] --> E[Compliance evidence layer]
        E --> R2[Rule-based risk engine]
        E --> M2[Future ML dataset builder]
        R2 --> D2[Dashboard]
    end
```

## 8. Recommended Development Sequence

1. Keep Compliance Records as the authoritative vessel-history store.
2. Add a dedicated compliance-evidence layer into the rule engine before any ML use.
3. Extend the dashboard only after rule consumption is stable.
4. Document the actual behavior after implementation.

## 9. Files Inspected

### Docs

- `docs/URANS_VESSEL_COMPLIANCE_RECORDS_DESIGN_v2.0.md`
- `RISK.md`

### Risk and historical feature code

- `public/inspector/notification/risk_result.php`
- `private/classes/HistoricalVesselFeatureService.php`
- `public/admin/risk_dashboard/index.php`
- `private/dashboard/services/overview_service.php`

### ML code

- `public/admin/models/index.php`
- `public/admin/models/train.php`

### Compliance code

- `public/vessel/view.php`
- `private/classes/ComplianceRecordService.php`
- `public/compliance_records/add.php`
- `public/compliance_records/index.php`
- `public/compliance_record_types/index.php`
- `public/compliance_record_types/add.php`
- `public/compliance_record_types/edit.php`

### Language files checked

- `private/lang/en/compliance.php`
- `private/lang/th/compliance.php`
- `private/lang/en/risk.php`
- `private/lang/th/risk.php`
- `private/lang/en/admin.php`
- `private/lang/th/admin.php`

## 10. Outstanding Unknowns

- The exact live DDL for `ml_models` was not found in the repository.
- The requested `docs/URANS_RISK_ENGINE.md` file was not present in the workspace.
- No Python training scripts were found, so a real training pipeline could not be verified from source control.
- The live database itself was not interrogated directly from this workspace, so model-table schema details are inferred from query usage and page rendering rather than from a DDL dump.

## 11. Final Recommendation

Do **not** wire Compliance Records directly into the current rule engine as a scoring shortcut or ML feature source yet.

The codebase is at the stage where Compliance can be treated as a clean evidence store, while the risk engine remains notification-centric and the ML page remains prototype-only. The next sensible step is to formalize a compliance-evidence layer for rule-based risk, then extend dashboard/reporting behavior, and only after that decide whether the compliance history belongs in an ML dataset.
