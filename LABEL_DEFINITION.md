# URANS ML Label Definition — Specification v1.0 Proposal

- generated_at: 2026-09-09
- status: PROPOSAL / DESIGN ONLY
- baseline evidence: FEATURE_LABEL.md, LABEL_VALIDATION.md, RISK.md
- implementation evidence: RuleBasedRiskLabelBuilder, private/config/ml_label_rules.php, dataset preparation services, and latest dataset artifacts
- no source code, database schema, threshold, rule status, dataset, or model behavior is changed by this document

## 1. Purpose

A Label Definition is the versioned, approved contract that controls ML ground-truth generation for a named label.

This proposal targets the current label:

- label code: `RISK_LEVEL`
- allowed values: `LOW`, `MEDIUM`, `HIGH`
- current label source: rule-based evidence
- current persisted label version: `RULE_BASED_V1`

The purpose is to make every future Dataset Run reconstructable, auditable, and reproducible without rewriting historical runs.

## 2. Confirmed Current Baseline

Evidence from latest dataset artifact `DS-20260902-001923-5DAB` and `private/config/ml_label_rules.php`:

- `label_version = RULE_BASED_V1`
- Enabled ML label rules:
  - `BASE`
  - `RB-006_MEDIUM`
  - `RB-006_HIGH`
- Disabled ML label rules:
  - `DQF_HIGH`
  - `DQF_WARN`
  - `RB-001`
  - `RB-002`
  - `RB-003`
  - `RB-005`
  - `RB-007`
  - `RB-008`
- `RB-004_CONTEXT_ONLY` is context-only and never selectable as a label-changing rule.
- `missing_weight_policy = EXCLUDE_FROM_LABELLED_DATASET`
- `ambiguous_weight_policy = EXCLUDE_FROM_LABELLED_DATASET`
- `label_definition_hash = 98eecc21e98c966a753b02f26e25d22563011e49d95fcc94398a7b78be7ee758`

Confirmed RB-006 semantics:

- MEDIUM: `excess_percent > 5 AND excess_percent <= 10`
- HIGH: `excess_percent > 10`
- values are percentage points; `0.8` means 0.8%, not 80%.

These values are documented as the proposed RB-006 v1.0 baseline only. No threshold is changed.

## 3. Version Concepts

### 3.1 Rule Definition Version

A Rule Definition Version describes one rule's logic, input fields, source tables, parameters, severity output, and caveats.

Example:

- Rule: `RB-006`
- Rule version: `RB-006 v1.0`
- Parameters:
  - `medium_threshold_percent = 5`
  - `high_threshold_percent = 10`
  - `value_semantics = percentage_points`

Changing any production parameter creates a new rule version.

### 3.2 Label Definition Version

A Label Definition Version describes the approved ordered set of rule versions and policies that can affect one label.

A label definition may change when:

- a rule is added;
- a rule is removed;
- a rule version changes;
- rule ordering/escalation semantics change;
- missing or ambiguous source policies change;
- output mappings change.

Any such change creates a new label definition version.

### 3.3 Dataset Run Snapshot

A Dataset Run Snapshot is an immutable artifact-bound record of the exact definition used for that run.

It must include:

- label definition code and version;
- definition hash;
- ordered rule snapshot;
- rule parameter snapshot;
- source policies;
- run criteria and selected feature contract.

A Dataset Run Snapshot must not be rewritten when the current approved definition changes later.

## 4. Proposed Baseline Label Definition

### LD-RISK-001 v1.0

| Field | Proposed Value |
|---|---|
| label_definition_code | LD-RISK-001 |
| version | v1.0 |
| status | CURRENT_BEHAVIOR_BASELINE / PROPOSAL |
| description | Proposed formal representation of the current confirmed ML label behavior; not a persisted approved registry record; may become APPROVED / ACTIVE only after implementation, parity validation, and governance approval pass |
| rules[] | BASE v1.0; RB-006 v1.0 |
| rule_version | BASE v1.0; RB-006 v1.0 |
| rule_parameters snapshot | RB-006 medium_threshold_percent=5, high_threshold_percent=10, value_semantics=percentage_points |
| created_at | proposed registry field |
| effective_from | proposed registry field |
| approved_by | nullable proposed field |
| approved_at | nullable proposed field |
| supersedes | null |
| definition_hash | deterministic canonical hash |
| hash_algorithm_version | proposed field to version the canonicalization/hash algorithm |
| notes | Baseline parity target is current configured ML label behavior |

This is a proposed representation of confirmed current behavior, not an already-implemented registry record.

## 5. Proposed Label Definition Fields

At minimum, a persisted Label Definition should contain:

```text
label_definition_code
version
status
description
label_code
allowed_values
rules[]
rule_versions
rule_parameters_snapshot
source_policies
output_mapping
created_at
effective_from
approved_by
approved_at
supersedes
definition_hash
hash_algorithm_version
notes
```

Proposed status lifecycle:

- `DRAFT`
- `REVIEW`
- `APPROVED`
- `ACTIVE`
- `SUPERSEDED`
- `RETIRED`
- `EXPERIMENTAL`

Experimental definitions must be separate from approved/production definitions.

## 6. Deterministic Canonicalization And Hash

`label_definition_hash` should be generated from a canonical, semantic representation, not from file formatting.

Minimum canonical content:

1. `label_definition_code`
2. `version`
3. `label_code`
4. ordered rule list
5. rule versions
6. normalized parameter values
7. source policies
8. output mappings
9. escalation semantics
10. missing/ambiguous source policy values

Proposed canonicalization rules:

- sort object keys lexicographically;
- preserve explicit ordered rule list order;
- normalize numbers to stable decimal representation;
- use UTF-8 JSON with no whitespace;
- exclude comments, whitespace, formatting, timestamps, and audit-only fields from the hash unless they alter label semantics;
- include optional fields with explicit `null` values only when they are semantically part of the contract.

The existing artifact hash remains evidence of the current run. A future canonical hash algorithm should document whether it is backward-compatible or a new hash version.

## 7. Dataset Run Persistence Proposal

Future Dataset Run manifests should persist at least:

```text
label_definition_code
label_definition_version
label_definition_hash
label_definition_status_at_run
rule_snapshot
rule_parameter_snapshot
source_policy_snapshot
output_mapping_snapshot
label_builder_implementation_version
hash_algorithm_version
created_from_definition_id (if registry-backed)
```

Current artifacts already persist related but incomplete evidence:

- `label_version`
- `label_definition_hash`
- enabled `label_rules`
- `missing_weight_policy`
- `ambiguous_weight_policy`
- `label_audit.csv` for new runs
- thresholds in `label.json`

This proposal does not change current manifest generation.

## 8. Versioning Rules

Mandatory versioning rules:

1. A rule version used to create a dataset must never be edited in place.
2. A threshold change creates a new rule version.
3. Adding or removing a rule creates a new label definition version.
4. Changing source policies creates a new label definition version.
5. A historical dataset must remain linked to its original definition forever.
6. `CURRENT`/`ACTIVE` pointers may move to a new approved version, but old datasets retain their snapshot.
7. Prepare Dataset should select an approved definition/version; it must not allow arbitrary threshold entry.
8. Experimental definitions must not silently become production baselines.
9. Rollback should point to a prior approved definition version rather than mutating it.
10. Registry data must preserve supersession history.

Example:

- `RB-006 v1.0`: MEDIUM > 5%, HIGH > 10%
- proposed experimental `RB-006 v2.0`: MEDIUM > 5%, HIGH > 15%

A dataset created with `RB-006 v1.0` must continue to reference v1.0 permanently.

## 9. Storage Options

### 9.1 Config File Only

Advantages:

- follows current file-based manifest/artifact architecture;
- reviewable in Git;
- no migration required.

Disadvantages:

- weak approval/effective-date workflow;
- harder audit querying;
- no enforced governance states.

### 9.2 Database Registry Only

Advantages:

- supports approval lifecycle, effective dates, supersession, and UI selection;
- relational integrity and queryability;
- central governance.

Disadvantages:

- requires schema/migration work;
- needs strict versioning and immutability constraints;
- operational outages or schema drift can affect dataset generation.

### 9.3 Hybrid — Recommended

Store approved rule/label definitions in a database registry, and persist immutable resolved snapshots into dataset artifacts/manifests.

Advantages:

- governance in database;
- dataset reproducibility through artifacts;
- runtime can generate from immutable snapshots without relying on mutable registry state;
- old manifests remain readable.

Disadvantages:

- requires registry-to-snapshot contract validation;
- requires hash consistency checks.

Recommendation: hybrid registry plus immutable artifact snapshot.

## 10. Current vs Target Architecture

| Capability | Current Evidence | Status |
|---|---|---|
| Rule catalog | `ml_label_rules.php` and operational documentation | PARTIAL |
| Rule precedence | escalation-only configured ML path | EXISTS |
| Rule version records | no independent version registry | MISSING |
| Rule parameter snapshot | thresholds exist in metadata but not a full immutable parameter contract | PARTIAL |
| Label definition code/version | `label_version = RULE_BASED_V1` | PARTIAL |
| Label definition hash | current artifact hash exists | PARTIAL |
| Dataset run snapshot | manifest/label metadata exists | PARTIAL |
| Per-row rule audit | `label_audit.csv` for new runs | EXISTS |
| Historical manifest rewrite | not performed and should not be | PROPOSED |
| Governance workflow | approval/effective dates absent | MISSING |
| Prepare Dataset definition selection | absent | MISSING |
| Parity validation framework | contract/unit tests exist; full old-vs-new builder parity not implemented | PARTIAL |

## 11. Implementation Plan — Proposal Only

### Phase 1: Rule Definition Structure

- Define immutable rule definition payloads for BASE and RB-006 v1.0.
- Keep existing behavior unchanged.
- Store rule code, version, source fields, parameters, severity, and caveats.
- Storage recommendation: registry-ready config schema first, database registry in a later migration.

### Phase 2: Label Definition Registry

- Introduce Label Definition records with status, approval, effective dates, supersession, and canonical hash.
- Register `LD-RISK-001 v1.0` as baseline after parity validation.
- Keep old datasets linked only to their original snapshots.

### Phase 3: Builder Resolution

- Have the ML label path resolve an immutable definition snapshot instead of mutable current config for dataset generation.
- Preserve current missing/ambiguous source policy checks before BASE.
- Do not alter operational `risk_result.php`.

### Phase 4: Manifest Snapshot

- Persist resolved definition code/version/hash, ordered rules, parameter snapshot, policies, and output mapping into run artifacts.
- Keep backward compatibility for existing manifests without rewriting them.

### Phase 5: Prepare Dataset UI Selection

- Allow selection only among approved label definition versions.
- Do not expose arbitrary threshold input.
- Show definition hash and status to reviewers.

### Phase 6: Parity Validation

Before any activation:

- run old vs new builder notification-by-notification;
- compare rule triggers, evidence, exclusion reasons, and final labels;
- compare label distributions;
- verify definition hash stability;
- validate historical dataset reproducibility;
- require 100% parity for baseline inputs.

## 12. Parity Requirement

A future implementation of baseline `LD-RISK-001 v1.0` must produce identical current behavior for the same input:

- same generated `LOW/MEDIUM/HIGH` per notification;
- same source-policy exclusions;
- same winning rules and rule-trigger sets;
- same label distribution;
- hash parity is required only when the same canonicalization and hash algorithm version are used;
- if canonicalization or algorithm changes, create a new `hash_algorithm_version` and treat the new hash as independent of historical artifact hashes;
- historical artifact hashes must never be rewritten;
- no silent behavior change through formatting or storage refactor.

Any difference must be treated as a failed refactor unless explicitly approved as a new definition version.

## 13. Confirmed / Proposed / Unresolved

### Confirmed

- Current enabled ML label rules are BASE and RB-006 MEDIUM/HIGH.
- RB-006 thresholds are >5% for MEDIUM and >10% for HIGH.
- Percentage-point semantics are used.
- Missing and ambiguous preliminary-weight rows are excluded under current policy.
- Latest artifacts contain `label_version`, enabled rule map, policies, and a hash.
- New-run `label_audit.csv` preserves per-record evidence.

### Proposed

- Introduce formal Rule Definition Versions.
- Introduce `LD-RISK-001 v1.0`.
- Use hybrid database governance plus immutable artifact snapshots.
- Require Prepare Dataset to select approved definitions rather than edit thresholds.
- Introduce explicit definition lifecycle states.

### Unresolved

- Ownership and approval workflow for definition changes.
- Database schema and migration design.
- Whether existing hash remains the canonical hash format or becomes hash algorithm v1.
- Temporal governance for historical/compliance candidate rules.
- Whether current `label_definition_hash` should be treated as compatible with the future canonical hash contract.

## 14. Stop Point

This document is a specification proposal only. No implementation, migration, training, dataset rebuild, or label behavior change has been performed.
