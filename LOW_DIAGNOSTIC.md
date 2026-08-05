# LOW_DIAGNOSTIC

- generated_at: 2026-08-05
- scope_dataset_run_id: DS-20260803-092643-864F
- scope_window: 2026-01-01 to 2026-01-15
- candidate_scope: notifications.activity_type = TRANSSHIPMENT (419 rows)
- constraints: read-only only (`SET`, `SELECT`, `SHOW`, `DESCRIBE`, `EXPLAIN`), no code/data/schema changes

## 1) Rule Evaluation Flow (Actual Precedence from RuleBasedRiskLabelBuilder)

```mermaid
flowchart TD
  A[Candidate Notification] --> B[Compute Signals in 30-day/assessment window]
  B --> C{severe_count > 0?}
  C -- yes --> H1[HIGH: CONFIRMED_SEVERE_OUTCOME]
  C -- no --> D{normalized_excess_percent > 10?}
  D -- yes --> H2[HIGH: WEIGHT_EXCESS_GT_10_PERCENT]
  D -- no --> E{normalized_excess_percent > 5?}
  E -- yes --> M1[MEDIUM: WEIGHT_EXCESS_GT_5_TO_10_PERCENT]
  E -- no --> F{administrative_action_count > 0 OR warning_like_count > 0?}
  F -- yes --> M2[MEDIUM: CONFIRMED_WARNING_OR_ADMIN_ACTION]
  F -- no --> G{control_completed_count > 0 AND excess <= 5 AND no severe/admin/warn?}
  G -- yes --> L[LOW: CONTROL_COMPLETED_WEIGHT_LE_5_PERCENT]
  G -- no --> N[NULL: LABEL_RULE_UNMATCHED or LABEL_SOURCE_MISSING]
```

Source rule file: private/classes/RuleBasedRiskLabelBuilder.php

## 2) Rule Failure Breakdown (For the 209 `LABEL_RULE_UNMATCHED` rows)

Method used:
- Extract exact 209 IDs from `storage/ml/datasets/DS-20260803-092643-864F/exclusion_report.csv` where `exclusion_reason=LABEL_RULE_UNMATCHED`
- Run SQL read-only on MariaDB/XAMPP for those IDs and compute actual signal flags under the same precedence logic

### Breakdown Table

| Failure Reason | Count | Percent of 209 |
| --- | ---: | ---: |
| Control not completed | 209 | 100.00 |
| Excess weight > 5% | 0 | 0.00 |
| Excess weight > 10% | 0 | 0.00 |
| Severe compliance | 0 | 0.00 |
| Administrative action | 0 | 0.00 |
| Warning / Pending verification | 0 | 0.00 |
| Missing preliminary weight | 0 | 0.00 |
| Missing control result | 209 | 100.00 |
| Multiple rule failures | 0 | 0.00 |
| Other | 0 | 0.00 |

Interpretation:
- `Control not completed = 209` and `Missing control result = 209` means all 209 rows have no control rows in the rule window (`control_total_count=0`), therefore completed control is impossible.
- No unmatched row has `excess > 5`, `severe`, `admin`, or `warning`.

## 3) SQL Used for Failure Reason Counting (Executed Read-Only)

### 3.1 Extract the exact 209 IDs from artifact (PowerShell read-only)

```powershell
$rows = Import-Csv 'storage/ml/datasets/DS-20260803-092643-864F/exclusion_report.csv' |
  Where-Object { $_.exclusion_reason -eq 'LABEL_RULE_UNMATCHED' }
$ids = ($rows | Select-Object -ExpandProperty notification_id) -join ','
```

### 3.2 MariaDB SQL (executed via mysql client, read-only)

```sql
WITH base AS (
  SELECT n.id AS notification_id,
         n.notification_date,
         TIMESTAMP(n.notification_date, COALESCE(NULLIF(n.notification_time,''),'00:00:00')) AS assessment_datetime
  FROM notifications n
  WHERE n.id IN (/* 209 IDs from artifact */)
), sig AS (
  SELECT b.notification_id,
    (
      SELECT CASE
        WHEN npw.excess_percent IS NULL THEN NULL
        WHEN ABS(npw.excess_percent) <= 1 THEN npw.excess_percent * 100
        ELSE npw.excess_percent
      END
      FROM notification_preliminary_weight npw
      WHERE npw.notification_id = b.notification_id
        AND npw.assessment_date >= b.notification_date
        AND npw.assessment_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
        AND npw.excess_percent IS NOT NULL
      ORDER BY ABS(npw.excess_percent) DESC, npw.assessment_date DESC, npw.id DESC
      LIMIT 1
    ) AS normalized_excess_percent,
    (
      SELECT COUNT(*)
      FROM transhipment_controls tc
      WHERE tc.notification_id = b.notification_id
        AND tc.control_date >= b.notification_date
        AND tc.control_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
    ) AS control_total_count,
    (
      SELECT COALESCE(SUM(UPPER(COALESCE(tc.control_status,'')) IN ('COMPLETED','COMPLIANT','CLOSED')),0)
      FROM transhipment_controls tc
      WHERE tc.notification_id = b.notification_id
        AND tc.control_date >= b.notification_date
        AND tc.control_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
    ) AS control_completed_count,
    (
      SELECT COALESCE(SUM(vcr.record_group='LEGAL_VIOLATION'),0)
           + COALESCE(SUM(vcr.record_group='ABNORMAL_EVENT'),0)
           + COALESCE(SUM(vcr.inspection_refused_flag=1),0)
           + COALESCE(SUM(vcr.license_revoked_flag=1),0)
           + COALESCE(SUM(vcr.vessel_detained_flag=1),0)
      FROM vessel_compliance_records vcr
      LEFT JOIN transhipment_controls tc2 ON tc2.id = vcr.transhipment_control_id
      WHERE vcr.record_status='ACTIVE'
        AND (vcr.notification_id = b.notification_id OR (tc2.notification_id = b.notification_id AND vcr.transhipment_control_id IS NOT NULL))
        AND vcr.record_date >= b.notification_date
        AND vcr.record_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
    ) AS severe_count,
    (
      SELECT COALESCE(SUM(vcr.record_group='ADMINISTRATIVE_ACTION'),0)
      FROM vessel_compliance_records vcr
      LEFT JOIN transhipment_controls tc2 ON tc2.id = vcr.transhipment_control_id
      WHERE vcr.record_status='ACTIVE'
        AND (vcr.notification_id = b.notification_id OR (tc2.notification_id = b.notification_id AND vcr.transhipment_control_id IS NOT NULL))
        AND vcr.record_date >= b.notification_date
        AND vcr.record_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
    ) AS admin_count,
    (
      SELECT COALESCE(SUM(UPPER(COALESCE(vcr.case_status,'')) IN ('WARNING','PARTIAL','PENDING_VERIFICATION')),0)
      FROM vessel_compliance_records vcr
      LEFT JOIN transhipment_controls tc2 ON tc2.id = vcr.transhipment_control_id
      WHERE vcr.record_status='ACTIVE'
        AND (vcr.notification_id = b.notification_id OR (tc2.notification_id = b.notification_id AND vcr.transhipment_control_id IS NOT NULL))
        AND vcr.record_date >= b.notification_date
        AND vcr.record_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
    ) AS warning_count
  FROM base b
), flags AS (
  SELECT *,
    ((control_completed_count=0)
    + (normalized_excess_percent IS NULL)
    + (normalized_excess_percent>5)
    + (severe_count>0)
    + (admin_count>0)
    + (warning_count>0)) AS fail_score
  FROM sig
)
SELECT 'TOTAL_UNMATCHED' AS reason, COUNT(*) AS cnt FROM flags
UNION ALL SELECT 'CONTROL_NOT_COMPLETED', SUM(control_completed_count=0) FROM flags
UNION ALL SELECT 'EXCESS_WEIGHT_GT_5', SUM(normalized_excess_percent>5) FROM flags
UNION ALL SELECT 'EXCESS_WEIGHT_GT_10', SUM(normalized_excess_percent>10) FROM flags
UNION ALL SELECT 'SEVERE_COMPLIANCE', SUM(severe_count>0) FROM flags
UNION ALL SELECT 'ADMINISTRATIVE_ACTION', SUM(admin_count>0) FROM flags
UNION ALL SELECT 'WARNING_OR_PENDING', SUM(warning_count>0) FROM flags
UNION ALL SELECT 'MISSING_PRELIMINARY_WEIGHT', SUM(normalized_excess_percent IS NULL) FROM flags
UNION ALL SELECT 'MISSING_CONTROL_RESULT', SUM(control_total_count=0) FROM flags
UNION ALL SELECT 'MULTIPLE_RULE_FAILURES', SUM(fail_score>=2) FROM flags
UNION ALL SELECT 'OTHER', SUM(fail_score=0) FROM flags;
```

## 4) Cross Matrix

| Completed Control | Excess <= 5 | Severe | Admin/Warning | Result | Count |
| --- | --- | --- | --- | --- | ---: |
| N | Y | N | N | NULL | 209 |

Most dominant drop point:
- `Completed Control = N` with all other LOW conditions already favorable.

## 5) Notification Samples (>=20 per active failure reason)

### 5.1 Failure Reason: `MISSING_CONTROL_RESULT` (20 samples)

| notification_id | excess_percent | control_status | severe_count | admin_warning_count | generated_label | failed_rule_reason |
| ---: | ---: | --- | ---: | ---: | --- | --- |
| 8534 | 1.9608 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8537 | 0.0000 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8538 | 4.0967 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8541 | 0.0000 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8542 | 1.3725 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8543 | 4.1579 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8544 | 0.0000 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8545 | 1.1302 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8546 | 2.7778 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8549 | 0.0000 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8556 | -4.1667 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8561 | 2.7778 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8563 | 2.5070 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8565 | -912.7842 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8566 | 2.6667 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8568 | 2.4390 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8569 | 4.9088 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8571 | 2.2180 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8572 | 1.1789 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |
| 8573 | 4.2697 | NULL | 0 | 0 | NULL | MISSING_CONTROL_RESULT |

### 5.2 Failure Reason: `CONTROL_NOT_COMPLETED` (20 samples)

Note: all rows above also satisfy this reason because `control_completed_count=0` for all 209.

| notification_id | excess_percent | control_status | severe_count | admin_warning_count | generated_label | failed_rule_reason |
| ---: | ---: | --- | ---: | ---: | --- | --- |
| 8534 | 1.9608 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8537 | 0.0000 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8538 | 4.0967 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8541 | 0.0000 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8542 | 1.3725 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8543 | 4.1579 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8544 | 0.0000 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8545 | 1.1302 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8546 | 2.7778 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8549 | 0.0000 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8556 | -4.1667 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8561 | 2.7778 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8563 | 2.5070 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8565 | -912.7842 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8566 | 2.6667 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8568 | 2.4390 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8569 | 4.9088 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8571 | 2.2180 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8572 | 1.1789 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |
| 8573 | 4.2697 | NULL | 0 | 0 | NULL | CONTROL_NOT_COMPLETED |

## 6) LOW Candidates (Per requested definition)

Definition used:
- excess <= 5
- severe = 0
- no administrative/warning
- but not LOW

Observed from executed SQL breakdown:
- `EXCESS_WEIGHT_GT_5 = 0`
- `SEVERE_COMPLIANCE = 0`
- `ADMINISTRATIVE_ACTION = 0`
- `WARNING_OR_PENDING = 0`
- all 209 are still NULL because `control_completed_count=0` and `control_total_count=0`

Therefore:
- LOW Candidates = 209
- blocked reason = missing/absent control result in window (thus no completed control possible)

## 7) Human-Logic LOW vs Current Rule Outcome

Notifications that look LOW by human logic (low/zero excess and no severe/admin/warn) but are not LOW under current rule:
- Example IDs: 8537, 8541, 8544, 8549, 8593, 8595, 8596, 8597, 8600, 8602
- Current output: NULL
- Technical blocker: LOW rule requires `control_completed_count > 0`; these rows have no control rows in window.

No evidence found of notifications that should be LOW by current strict rule but incorrectly become MEDIUM/HIGH in this scope.

## 8) Root Cause Classification

### Data vs Rule vs Builder-condition

- Data reality: dominant issue (observed)
  - control outcome rows are absent in the evaluation window for the 209 unmatched rows
- Rule design: contributory
  - LOW is gated by mandatory completed control condition
- Label builder condition implementation: consistent with code
  - precedence executes correctly; no contradictory match paths observed in this scope

## 9) Ranked Root Causes

| Rank | Root Cause | Count | Percent |
| ---: | --- | ---: | ---: |
| 1 | No control result in evaluation window (`control_total_count=0`) | 209 | 100.00 |
| 2 | Completed-control gate unmet (`control_completed_count=0`) | 209 | 100.00 |
| 3 | Other causes (>5%, severe, admin/warn, missing weight, multi-fail) | 0 | 0.00 |

## 10) Final Diagnostic Conclusion

For the target run, `LOW = 0` is primarily caused by one hard gate:
- all 209 `LABEL_RULE_UNMATCHED` rows have no control record in the rule window,
- therefore completed control cannot be satisfied,
- while other LOW-side conditions (excess <= 5, no severe, no admin/warn) are already mostly satisfied.

This confirms the absence of LOW is driven by observed data path under current rule precedence, not by post-filtering after label generation.
