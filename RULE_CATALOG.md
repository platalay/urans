# URANS ML Label Rule Catalog — Specification v1.0 Proposal

- generated_at: 2026-09-09
- status: PROPOSAL / DESIGN ONLY
- baseline evidence: FEATURE_LABEL.md, LABEL_VALIDATION.md, RISK.md
- implementation evidence: private/config/ml_label_rules.php, RuleBasedRiskLabelBuilder, NotificationFeatureBuilder, risk_result.php, latest dataset artifacts
- no source code, database schema, threshold, rule status, dataset, or model behavior is changed by this document

## 1. Scope And Governance Terms

This catalog separates concepts that are currently combined in implementation:

- Operational Risk Rule: rule evaluated by the production `risk_result.php` page.
- ML Label Rule: rule allowed to affect the ML ground-truth label.
- Feature Evidence: data available to the model or audit, not necessarily allowed to define ground truth.
- Candidate Rule: domain-risk signal with evidence in the system, but not yet activated for labels.
- Held Rule: a rule that exists but is currently disabled for ML labels because validation, data quality, or point-in-time safety is unresolved.

Governance statuses:

- VALIDATED: evidence confirms it is the current production/ML behavior.
- ACTIVE: currently enabled in the relevant execution context.
- DISABLED: implemented/configured but explicitly not enabled for ML labels.
- HOLD: a potential rule exists, but activation is blocked by validation, data quality, or temporal caveats.
- CANDIDATE: proposed from available evidence or domain concept but not yet validated or approved.
- INFORMATIVE: context-only; never changes severity.
- REJECTED: reviewed and judged not suitable for activation as an ML label rule under the current architecture/evidence unless redesigned or new evidence emerges.
- UNKNOWN / NEEDS REVIEW: evidence does not establish a safe state.

`parameterizable` means a rule definition could carry named, versioned parameters. It does **not** mean Prepare Dataset should allow ad-hoc threshold input.

## 2. Current ML Label Rule Execution

Confirmed from `private/config/ml_label_rules.php` and latest `label.json` for `DS-20260902-001923-5DAB`:

- Current enabled ML label rules: `BASE`, `RB-006_MEDIUM`, `RB-006_HIGH`
- Disabled ML label rules: `DQF_HIGH`, `DQF_WARN`, `RB-001`, `RB-002`, `RB-003`, `RB-005`, `RB-007`, `RB-008`
- `RB-004_CONTEXT_ONLY` is not selectable and never changes severity.
- `missing_weight_policy=EXCLUDE_FROM_LABELLED_DATASET`
- `ambiguous_weight_policy=EXCLUDE_FROM_LABELLED_DATASET`
- Configured ML label path evaluates all applicable enabled rules and escalates only upward: LOW < MEDIUM < HIGH.
- `matched_rule` identifies the highest-severity winning rule; all applicable enabled rules are retained in `rule_reasons`.
- `label_audit.csv` now persists per-labelled-row audit evidence for new runs.

## 3. Current Operational Risk Rule Context

Confirmed from `RISK.md` and `public/inspector/notification/risk_result.php`:

- Operational risk supports DQF, vessel-master linkage, CC count, species count, preliminary-weight excess, port count, and ICE_SUPPLY context.
- Operational final decision also contains a prototype feature-weighted ML layer; this is not the ML dataset label builder.
- Operational rule behavior is monotonic: HIGH is not downgraded by MEDIUM.

This catalog does not propose changing that operational screen.

## 4. ML Label Rule Catalog

### 4.1 BASE

| Field | Value |
|---|---|
| rule_code | BASE |
| rule_name | Predictive label baseline |
| purpose | Initialize an eligible label row at LOW before escalation |
| source/evidence | RuleBasedRiskLabelBuilder configured ML path, ml_label_rules.php |
| input fields | preliminary weight exists and is structurally valid |
| source tables | notifications, notification_preliminary_weight |
| current condition | eligible single preliminary-weight source with non-null `excess_percent` initializes LOW |
| output severity | LOW |
| precedence behavior | initial severity; cannot override missing/ambiguous source policy |
| ML label status | ACTIVE |
| operational status | conceptual counterpart to default LOW state |
| parameterizable | NO |
| current parameter values | none |
| proposed parameter names | none |
| proposed rule version | BASE v1.0 |
| proposed governance status | VALIDATED |
| remarks / caveats | BASE must not convert missing or ambiguous weight evidence into LOW; source-policy checks run first |

### 4.2 DQF_HIGH

| Field | Value |
|---|---|
| rule_code | DQF_HIGH |
| rule_name | HIGH vessel data-quality flag |
| purpose | Escalate when a point-in-time eligible HIGH DQF flag exists |
| source/evidence | operational risk_result.php, ml_label_rules.php, NotificationFeatureBuilder |
| input fields | `dqf_high_count`, `dqf_high_flag`, `dqf_total_count` |
| source tables | vessel_dqf_flag, notifications, vessel_master |
| current condition | active HIGH DQF count > 0 in configured ML path when enabled; operational risk uses current active flag |
| output severity | HIGH |
| precedence behavior | HIGH candidate; cannot be downgraded |
| ML label status | DISABLED |
| operational status | ACTIVE |
| parameterizable | NO |
| current parameter values | severity = HIGH; active flag = true |
| proposed parameter names | severity_filter |
| proposed rule version | DQF_HIGH v1.0 |
| proposed governance status | HOLD |
| remarks / caveats | current `is_active` DQF state is not historical point-in-time safe; requires temporal eligibility design before ML activation |

### 4.3 DQF_WARN

| Field | Value |
|---|---|
| rule_code | DQF_WARN |
| rule_name | WARN vessel data-quality flag |
| purpose | Escalate when a point-in-time eligible WARN DQF flag exists |
| source/evidence | operational risk_result.php, ml_label_rules.php, NotificationFeatureBuilder |
| input fields | `dqf_warn_count`, `dqf_warn_flag`, `dqf_total_count` |
| source tables | vessel_dqf_flag, notifications, vessel_master |
| current condition | active WARN DQF count > 0 in configured ML path when enabled; operational risk uses current active flag |
| output severity | MEDIUM |
| precedence behavior | MEDIUM candidate; cannot block HIGH candidates |
| ML label status | DISABLED |
| operational status | ACTIVE |
| parameterizable | NO |
| current parameter values | severity = WARN; active flag = true |
| proposed parameter names | severity_filter |
| proposed rule version | DQF_WARN v1.0 |
| proposed governance status | HOLD |
| remarks / caveats | current DQF state is not historical point-in-time safe |

### 4.4 RB-001

| Field | Value |
|---|---|
| rule_code | RB-001 |
| rule_name | Missing vessel-master linkage |
| purpose | Escalate when the notification is not linked to a vessel master |
| source/evidence | operational risk_result.php, ml_label_rules.php |
| input fields | `has_vessel_master`, `vessel_master_id` |
| source tables | notifications |
| current condition | `has_vessel_master = 0` |
| output severity | MEDIUM |
| precedence behavior | MEDIUM candidate; cannot downgrade HIGH |
| ML label status | DISABLED |
| operational status | ACTIVE |
| parameterizable | NO |
| current parameter values | none |
| proposed parameter names | none |
| proposed rule version | RB-001 v1.0 |
| proposed governance status | HOLD |
| remarks / caveats | pending predictive-label approval |

### 4.5 RB-002

| Field | Value |
|---|---|
| rule_code | RB-002 |
| rule_name | Multiple CC records / carrier entries |
| purpose | Escalate when multiple CC records are associated with the notification |
| source/evidence | operational risk_result.php, ml_label_rules.php, NotificationFeatureBuilder |
| input fields | `cc_count`, `cc_multiple_flag` |
| source tables | notification_cc, notifications |
| current condition | `cc_count >= 2` |
| output severity | MEDIUM |
| precedence behavior | MEDIUM candidate; cannot downgrade HIGH |
| ML label status | DISABLED |
| operational status | ACTIVE |
| parameterizable | YES |
| current parameter values | count >= 2 |
| proposed parameter names | minimum_cc_count |
| proposed rule version | RB-002 v1.0 |
| proposed governance status | HOLD |
| remarks / caveats | current implementation evaluates `cc_count >= 2`; this is not `>=2 distinct validated carrier identities`; historical CC rows contain confirmed backfill/duplicate issues; this is the main reason RB-002 remains HOLD |

### 4.6 RB-003

| Field | Value |
|---|---|
| rule_code | RB-003 |
| rule_name | Multiple declared species |
| purpose | Escalate when three or more declared species exist |
| source/evidence | operational risk_result.php, ml_label_rules.php |
| input fields | `species_count`, `species_multiple_flag` |
| source tables | notification_species, notifications |
| current condition | `species_count >= 3` |
| output severity | MEDIUM |
| precedence behavior | MEDIUM candidate; cannot downgrade HIGH |
| ML label status | DISABLED |
| operational status | ACTIVE |
| parameterizable | YES |
| current parameter values | count >= 3 |
| proposed parameter names | minimum_species_count |
| proposed rule version | RB-003 v1.0 |
| proposed governance status | HOLD |
| remarks / caveats | pending business validation and species restoration |

### 4.7 RB-004_CONTEXT_ONLY

| Field | Value |
|---|---|
| rule_code | RB-004_CONTEXT_ONLY |
| rule_name | ICE_SUPPLY activity context |
| purpose | Record ICE_SUPPLY context without changing severity |
| source/evidence | operational risk_result.php, ml_label_rules.php |
| input fields | `activity_type` |
| source tables | notifications |
| current condition | `activity_type = ICE_SUPPLY` |
| output severity | informative |
| precedence behavior | no severity change |
| ML label status | DISABLED / NOT SELECTABLE |
| operational status | INFORMATIVE |
| parameterizable | NO |
| current parameter values | activity_type = ICE_SUPPLY |
| proposed parameter names | none |
| proposed rule version | RB-004 v1.0 |
| proposed governance status | INFORMATIVE |
| remarks / caveats | must never affect label severity |

### 4.8 RB-005

| Field | Value |
|---|---|
| rule_code | RB-005 |
| rule_name | Missing species for non-ICE notification |
| purpose | Escalate when species data is absent outside ICE_SUPPLY |
| source/evidence | operational risk_result.php, ml_label_rules.php |
| input fields | `species_count`, `species_missing_flag`, `activity_type` |
| source tables | notification_species, notifications |
| current condition | `activity_type <> ICE_SUPPLY AND species_count = 0` |
| output severity | MEDIUM |
| precedence behavior | MEDIUM candidate; cannot downgrade HIGH |
| ML label status | DISABLED |
| operational status | ACTIVE |
| parameterizable | NO |
| current parameter values | none |
| proposed parameter names | exempt_activity_types |
| proposed rule version | RB-005 v1.0 |
| proposed governance status | HOLD |
| remarks / caveats | historical species data is incomplete; absence may represent workflow/data quality rather than risk |

### 4.9 RB-006

| Field | Value |
|---|---|
| rule_code | RB-006 |
| rule_name | Preliminary-weight excess percentage |
| purpose | Escalate based on confirmed preliminary-weight excess |
| source/evidence | RuleBasedRiskLabelBuilder, risk_result.php, preliminary-weight add/edit workflow, latest label audit artifacts |
| input fields | `excess_percent`; persisted evidence includes `cc_weight_kg`, `estimated_weight_kg`, `excess_weight_kg` |
| source tables | notification_preliminary_weight, notifications |
| current condition | `excess_percent > 5 AND excess_percent <= 10` -> MEDIUM; `excess_percent > 10` -> HIGH |
| output severity | MEDIUM / HIGH |
| precedence behavior | HIGH candidate wins over MEDIUM; MEDIUM does not downgrade HIGH |
| ML label status | ACTIVE |
| operational status | ACTIVE |
| parameterizable | YES |
| current parameter values | medium_threshold_percent = 5; high_threshold_percent = 10 |
| proposed parameter names | medium_threshold_percent, high_threshold_percent |
| proposed rule version | RB-006 v1.0 |
| proposed governance status | VALIDATED |
| remarks / caveats | percentage-point semantics are validated; 0.8 means 0.8%, not 80%; target-source fields remain leakage-unsafe predictive features |

RB-006 implementation evidence: source workflow computes `excess_weight_kg = estimated_weight_kg - cc_weight_kg` and `excess_percent = (excess_weight_kg / estimated_weight_kg) * 100`; configured ML path uses the persisted `excess_percent` value directly.

Proposed RB-006 v1.0 baseline is documentation only:

- MEDIUM > 5%
- HIGH > 10%

This does not modify the current implementation.

### 4.10 RB-007

| Field | Value |
|---|---|
| rule_code | RB-007 |
| rule_name | Multiple declared port records |
| purpose | Escalate when three or more declared port records exist |
| source/evidence | operational risk_result.php, ml_label_rules.php |
| input fields | `declared_port_count`, `multiple_port_flag` |
| source tables | notification_port, notifications |
| current condition | `declared_port_count >= 3` |
| output severity | MEDIUM |
| precedence behavior | MEDIUM candidate; cannot downgrade HIGH |
| ML label status | DISABLED |
| operational status | ACTIVE |
| parameterizable | YES |
| current parameter values | count >= 3 |
| proposed parameter names | minimum_port_count |
| proposed rule version | RB-007 v1.0 |
| proposed governance status | HOLD |
| remarks / caveats | pending traceability-threshold approval; current feature count is a raw `COUNT(*)` of `notification_port` records, not a distinct/validated port count |

### 4.11 RB-008

| Field | Value |
|---|---|
| rule_code | RB-008 |
| rule_name | Missing landing-port information |
| purpose | Escalate when no landing-port information is available |
| source/evidence | operational risk_result.php, ml_label_rules.php |
| input fields | `declared_port_count` |
| source tables | notification_port, notifications |
| current condition | `declared_port_count = 0` |
| output severity | MEDIUM |
| precedence behavior | MEDIUM candidate; cannot downgrade HIGH |
| ML label status | DISABLED |
| operational status | ACTIVE |
| parameterizable | NO |
| current parameter values | count = 0 |
| proposed parameter names | exempt_activity_types |
| proposed rule version | RB-008 v1.0 |
| proposed governance status | HOLD |
| remarks / caveats | zero ports currently represents incomplete workflow data |

## 5. Historical And Compliance Rule Candidates

These are evidence-backed features, not activated label rules. They should remain out of ML label production until governance, temporal availability, and rule semantics are approved.

### 5.1 Historical Port Mismatch Candidate

| Field | Value |
|---|---|
| rule_code | CANDIDATE_HISTORICAL_PORT_MISMATCH |
| rule_name | Repeated historical port discrepancy |
| purpose | Detect vessels with repeated declared-vs-actual port inconsistency before the current event |
| source/evidence | HistoricalVesselFeatureService, NotificationFeatureBuilder, feature contract |
| input fields | `historical_port_mismatch_count`, `historical_port_mismatch_rate` |
| source tables | notifications, notification_port, transhipment_controls |
| condition/logic | concept only: mismatch count or rate exceeds approved threshold with adequate comparable history |
| proposed severity | MEDIUM |
| parameterizable | YES |
| proposed parameter names | minimum_comparable_count, minimum_mismatch_count, minimum_mismatch_rate |
| proposed rule version | CANDIDATE / no version yet |
| proposed governance status | HOLD |
| caveats | prior edits/backfills not excluded; rate null rate was 62.57% in the latest dataset manifest; threshold policy absent |

### 5.2 Historical Weight Mismatch Candidate

| Field | Value |
|---|---|
| rule_code | CANDIDATE_HISTORICAL_WEIGHT_MISMATCH |
| rule_name | Historical weight discrepancy rate |
| purpose | Detect prior preliminary-vs-actual weight discrepancy |
| source/evidence | HistoricalVesselFeatureService, NotificationFeatureBuilder |
| input fields | `historical_weight_mismatch_rate` |
| source tables | notifications, notification_preliminary_weight, transhipment_controls |
| condition/logic | concept only: historical excess_percent > 5 with actual-weight evidence exceeds approved rate |
| proposed severity | MEDIUM |
| parameterizable | YES |
| proposed parameter names | minimum_comparable_count, minimum_mismatch_rate |
| proposed rule version | CANDIDATE / no version yet |
| proposed governance status | REJECTED |
| caveats | derived from label source `excess_percent`, latest-row selection, and post-event weight data; latest dataset null rate was 63.03% |

### 5.3 Legal Violation Candidate

| Field | Value |
|---|---|
| rule_code | CANDIDATE_LEGAL_VIOLATION_HISTORY |
| rule_name | Prior legal-violation history |
| purpose | Escalate when verified prior legal-violation records exist before the event |
| source/evidence | NotificationFeatureBuilder, vessel_compliance_records extraction |
| input fields | `legal_violation_count_12m`, `legal_violation_count_24m` |
| source tables | vessel_compliance_records |
| condition/logic | concept only: verified count exceeds approved threshold within configured lookback |
| proposed severity | MEDIUM / HIGH — NEEDS REVIEW |
| parameterizable | YES |
| proposed parameter names | lookback_months, minimum_count |
| proposed rule version | CANDIDATE / no version yet |
| proposed governance status | HOLD |
| caveats | system-time availability and later backfill/edits are not governed |

### 5.4 Administrative Action Candidate

| Field | Value |
|---|---|
| rule_code | CANDIDATE_ADMINISTRATIVE_ACTION_HISTORY |
| rule_name | Prior administrative actions |
| purpose | Detect repeated prior administrative enforcement |
| source/evidence | NotificationFeatureBuilder compliance extractor |
| input fields | `administrative_action_count_12m` |
| source tables | vessel_compliance_records |
| condition/logic | concept only: verified action count exceeds approved threshold |
| proposed severity | MEDIUM |
| parameterizable | YES |
| proposed parameter names | lookback_months, minimum_count |
| proposed rule version | CANDIDATE / no version yet |
| proposed governance status | HOLD |
| caveats | administrative history may represent workflow handling rather than risk; temporal governance unresolved |

### 5.5 Abnormal Event Candidate

| Field | Value |
|---|---|
| rule_code | CANDIDATE_ABNORMAL_EVENT_HISTORY |
| rule_name | Prior abnormal-event history |
| purpose | Detect recent or sustained abnormal events |
| source/evidence | NotificationFeatureBuilder compliance extractor |
| input fields | `abnormal_event_count_6m`, `abnormal_event_count_12m` |
| source tables | vessel_compliance_records |
| condition/logic | concept only: verified abnormal-event count exceeds approved threshold |
| proposed severity | MEDIUM |
| parameterizable | YES |
| proposed parameter names | lookback_months, minimum_count |
| proposed rule version | CANDIDATE / no version yet |
| proposed governance status | HOLD |
| caveats | requires definition of event severity and temporal governance |

### 5.6 Rejected Outcome Candidate

| Field | Value |
|---|---|
| rule_code | CANDIDATE_REJECTED_OUTCOME_HISTORY |
| rule_name | Prior rejected compliance outcome |
| purpose | Detect repeated rejected outcomes in compliance history |
| source/evidence | NotificationFeatureBuilder compliance extractor |
| input fields | `rejected_count_12m` |
| source tables | vessel_compliance_records |
| condition/logic | concept only: verified rejected count exceeds approved threshold |
| proposed severity | MEDIUM |
| parameterizable | YES |
| proposed parameter names | lookback_months, minimum_count |
| proposed rule version | CANDIDATE / no version yet |
| proposed governance status | HOLD |
| caveats | rejection semantics and data quality need business validation |

### 5.7 Port Entry Denied Candidate

| Field | Value |
|---|---|
| rule_code | CANDIDATE_PORT_ENTRY_DENIED_HISTORY |
| rule_name | Prior port-entry denial |
| purpose | Escalate vessels with prior denied port entry evidence |
| source/evidence | NotificationFeatureBuilder compliance extractor |
| input fields | `port_entry_denied_count_24m` |
| source tables | vessel_compliance_records |
| condition/logic | concept only: verified denial count exceeds approved threshold |
| proposed severity | HIGH / MEDIUM — NEEDS REVIEW |
| parameterizable | YES |
| proposed parameter names | lookback_months, minimum_count |
| proposed rule version | CANDIDATE / no version yet |
| proposed governance status | HOLD |
| caveats | strong domain signal but prior-event status; approval and temporal evidence governance required |

### 5.8 Inspection Refused Candidate

| Field | Value |
|---|---|
| rule_code | CANDIDATE_INSPECTION_REFUSED_HISTORY |
| rule_name | Prior inspection refusal |
| purpose | Escalate vessels with verified prior refusal to inspection |
| source/evidence | NotificationFeatureBuilder compliance extractor |
| input fields | `inspection_refused_count_12m` |
| source tables | vessel_compliance_records |
| condition/logic | concept only: verified refusal count exceeds approved threshold |
| proposed severity | HIGH / MEDIUM — NEEDS REVIEW |
| parameterizable | YES |
| proposed parameter names | lookback_months, minimum_count |
| proposed rule version | CANDIDATE / no version yet |
| proposed governance status | HOLD |
| caveats | strong domain signal but requires approval and point-in-time evidence governance |

### 5.9 License Revoked Candidate

| Field | Value |
|---|---|
| rule_code | CANDIDATE_LICENSE_REVOKED_HISTORY |
| rule_name | Prior licence revocation |
| purpose | Escalate vessels with verified licence-revocation history |
| source/evidence | NotificationFeatureBuilder compliance extractor |
| input fields | `license_revoked_count_24m` |
| source tables | vessel_compliance_records |
| condition/logic | concept only: verified revocation count exceeds approved threshold |
| proposed severity | HIGH / MEDIUM — NEEDS REVIEW |
| parameterizable | YES |
| proposed parameter names | lookback_months, minimum_count |
| proposed rule version | CANDIDATE / no version yet |
| proposed governance status | HOLD |
| caveats | status recency, reversal, and closure semantics are not represented |

### 5.10 Vessel Detained Candidate

| Field | Value |
|---|---|
| rule_code | CANDIDATE_VESSEL_DETAINED_HISTORY |
| rule_name | Prior vessel detention |
| purpose | Escalate vessels with verified detention history |
| source/evidence | NotificationFeatureBuilder compliance extractor |
| input fields | `vessel_detained_count_24m` |
| source tables | vessel_compliance_records |
| condition/logic | concept only: verified detention count exceeds approved threshold |
| proposed severity | HIGH / MEDIUM — NEEDS REVIEW |
| parameterizable | YES |
| proposed parameter names | lookback_months, minimum_count |
| proposed rule version | CANDIDATE / no version yet |
| proposed governance status | HOLD |
| caveats | detention closure and recency semantics require governance |

## 6. Leakage-Unsafe Target-Source Signals

These fields are evidence for audit but are not eligible as predictive-safe label-rule candidates:

| Field | Status | Reason |
|---|---|---|
| `excess_percent` | EXISTING_LABEL_RULE / LEAKAGE-UNSAFE FEATURE | RB-006 target source |
| `excess_weight_kg` | LEAKAGE-UNSAFE FEATURE | Target-derived calculation |
| `weight_excess_over_5_flag` | LEAKAGE-UNSAFE FEATURE | Direct RB-006_MEDIUM proxy |
| `weight_excess_over_10_flag` | LEAKAGE-UNSAFE FEATURE | Direct RB-006_HIGH proxy |
| `has_preliminary_weight` | NOT ELIGIBLE | Encodes label eligibility/inclusion policy |
| `estimated_weight_kg` | NOT ELIGIBLE at present | Same target-assessment context; temporal availability unproven; 100% null in latest run |

## 7. Current vs Target Architecture

| Area | Current Evidence | Implementation Status |
|---|---|---|
| Operational rule catalog | RISK.md documents operational rules | EXISTS |
| ML rule configuration catalog | `ml_label_rules.php` exists | EXISTS |
| Explicit rule precedence | configured ML path uses escalation-only candidates | EXISTS |
| Per-rule version field | not persisted as independent rule version | MISSING |
| Rule parameter snapshots | thresholds exist in label metadata, not as full parameter snapshot | PARTIAL |
| Label definition code/version | `label_version = RULE_BASED_V1` exists | PARTIAL |
| Label definition governance | no approval/effective-date workflow | MISSING |
| Dataset rule snapshot | `label.json` stores enabled rule map and policies | PARTIAL |
| Per-row rule evidence | `label_audit.csv` exists for new runs | EXISTS |
| Dataset reconstructability | new audit rows improve evidence; historical runs not rewritten | PARTIAL |
| Immutable definition registry | absent | MISSING |

## 8. Known Gaps

1. Rule definitions are config metadata, not versioned approved records.
2. Label definition is represented by `label_version` but lacks a formal registry with `effective_from`, approval, and supersession.
3. Historical/compliance signals have event-date cutoff logic but do not prove system-time availability against backfill or later edits.
4. DQF rules are held because current-state flags are not historical point-in-time safe.
5. RB-002, RB-003, RB-005, RB-007, and RB-008 remain held by data-quality or business-validation evidence.
6. RB-006 is the only validated non-baseline escalation currently enabled for ML labels.
7. Existing dataset artifacts should not be rewritten; forward compatibility is required.

## 9. Review Outcome Required Before Implementation

Recommended status for Rule Catalog v1.0 proposal: `COMPLETE_WITH_HELD_CANDIDATES`.

This reflects that:

- current operational and ML rules are cataloged;
- current enabled ML label behavior is confirmed;
- historical/compliance candidates are identified but not eligible for activation;
- no implementation change has been made.
