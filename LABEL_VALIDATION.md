# LABEL_VALIDATION

- generated_at: 2026-08-05T00:00:00+07:00
- target_dataset_run_id: DS-20260803-092643-864F
- validation_mode: read-only analysis from existing run artifacts + read-only verification queries/results
- evidence_files:
  - storage/ml/datasets/DS-20260803-092643-864F/preparation.log
  - storage/ml/datasets/DS-20260803-092643-864F/dataset.csv
  - storage/ml/datasets/DS-20260803-092643-864F/exclusion_report.csv
  - task output: ml-label-run-matrix-compact (case 15_days)

## 1) Read-Only SQL Used (Rule-Parity Reference)

```sql
WITH notifications_base AS (
    SELECT
        n.id AS notification_id,
        n.vessel_master_id,
        n.activity_type,
        n.notification_date,
        TIMESTAMP(n.notification_date, COALESCE(NULLIF(n.notification_time, ''), '00:00:00')) AS assessment_datetime
    FROM notifications n
    WHERE n.notification_date BETWEEN '2026-01-01' AND '2026-01-15'
      AND n.country_id IN (1,2)
      AND n.activity_type IN ('TRANSSHIPMENT','LANDING')
),
label_signals AS (
    SELECT
        nb.notification_id,
        (
            SELECT npw.excess_percent
            FROM notification_preliminary_weight npw
            WHERE npw.notification_id = nb.notification_id
              AND npw.assessment_date >= nb.notification_date
              AND npw.assessment_date <= LEAST(DATE_ADD(nb.notification_date, INTERVAL 30 DAY), DATE(nb.assessment_datetime))
              AND npw.excess_percent IS NOT NULL
            ORDER BY ABS(npw.excess_percent) DESC, npw.assessment_date DESC, npw.id DESC
            LIMIT 1
        ) AS raw_excess_percent,
        (
            SELECT COALESCE(SUM(UPPER(COALESCE(tc.control_status, '')) IN ('COMPLETED','COMPLIANT','CLOSED')), 0)
            FROM transhipment_controls tc
            WHERE tc.notification_id = nb.notification_id
              AND tc.control_date >= nb.notification_date
              AND tc.control_date <= LEAST(DATE_ADD(nb.notification_date, INTERVAL 30 DAY), DATE(nb.assessment_datetime))
        ) AS control_completed_count,
        (
            SELECT COALESCE(SUM(vcr.record_group = 'LEGAL_VIOLATION'),0)
                 + COALESCE(SUM(vcr.record_group = 'ABNORMAL_EVENT'),0)
                 + COALESCE(SUM(vcr.inspection_refused_flag = 1),0)
                 + COALESCE(SUM(vcr.license_revoked_flag = 1),0)
                 + COALESCE(SUM(vcr.vessel_detained_flag = 1),0)
            FROM vessel_compliance_records vcr
            LEFT JOIN transhipment_controls tc ON tc.id = vcr.transhipment_control_id
            WHERE vcr.record_status = 'ACTIVE'
              AND (
                    vcr.notification_id = nb.notification_id
                    OR (tc.notification_id = nb.notification_id AND vcr.transhipment_control_id IS NOT NULL)
                  )
              AND vcr.record_date >= nb.notification_date
              AND vcr.record_date <= LEAST(DATE_ADD(nb.notification_date, INTERVAL 30 DAY), DATE(nb.assessment_datetime))
        ) AS severe_count,
        (
            SELECT COALESCE(SUM(vcr.record_group = 'ADMINISTRATIVE_ACTION'),0)
                 + COALESCE(SUM(UPPER(COALESCE(vcr.case_status, '')) IN ('WARNING','PARTIAL','PENDING_VERIFICATION')),0)
            FROM vessel_compliance_records vcr
            LEFT JOIN transhipment_controls tc ON tc.id = vcr.transhipment_control_id
            WHERE vcr.record_status = 'ACTIVE'
              AND (
                    vcr.notification_id = nb.notification_id
                    OR (tc.notification_id = nb.notification_id AND vcr.transhipment_control_id IS NOT NULL)
                  )
              AND vcr.record_date >= nb.notification_date
              AND vcr.record_date <= LEAST(DATE_ADD(nb.notification_date, INTERVAL 30 DAY), DATE(nb.assessment_datetime))
        ) AS admin_warning_count
    FROM notifications_base nb
),
label_eval AS (
    SELECT
        ls.notification_id,
        CASE
            WHEN ls.severe_count > 0 THEN 'HIGH'
            WHEN (CASE WHEN ls.raw_excess_percent IS NULL THEN NULL WHEN ABS(ls.raw_excess_percent) <= 1 THEN ls.raw_excess_percent * 100 ELSE ls.raw_excess_percent END) > 10 THEN 'HIGH'
            WHEN (CASE WHEN ls.raw_excess_percent IS NULL THEN NULL WHEN ABS(ls.raw_excess_percent) <= 1 THEN ls.raw_excess_percent * 100 ELSE ls.raw_excess_percent END) > 5 THEN 'MEDIUM'
            WHEN ls.admin_warning_count > 0 THEN 'MEDIUM'
            WHEN ls.control_completed_count > 0
              AND (CASE WHEN ls.raw_excess_percent IS NULL THEN NULL WHEN ABS(ls.raw_excess_percent) <= 1 THEN ls.raw_excess_percent * 100 ELSE ls.raw_excess_percent END) <= 5
              AND ls.severe_count = 0
              AND ls.admin_warning_count = 0
            THEN 'LOW'
            ELSE NULL
        END AS risk_level
    FROM label_signals ls
)
SELECT COALESCE(risk_level,'NULL') AS risk_level, COUNT(*) AS cnt
FROM label_eval
GROUP BY COALESCE(risk_level,'NULL');
```

## 2) Label Distribution (Target Run Scope)

Source: dataset.csv + preparation.log for DS-20260803-092643-864F

| risk_level | count | percent_of_labeled |
| --- | ---: | ---: |
| HIGH | 21 | 12.28 |
| MEDIUM | 150 | 87.72 |
| LOW | 0 | 0.00 |

| metric | value |
| --- | ---: |
| total_candidate_rows | 419 |
| labeled_rows | 171 |
| unlabeled_rows | 248 |
| label_coverage_percent | 40.81 |

## 3) Distribution by Year

(From target run date window + processed rows)

| year | candidate_rows | labeled_rows | unlabeled_rows |
| --- | ---: | ---: | ---: |
| 2026 | 419 | 171 | 248 |

## 4) Distribution by Month

| month | candidate_rows | labeled_rows | unlabeled_rows |
| --- | ---: | ---: | ---: |
| 2026-01 | 419 | 171 | 248 |

## 5) Distribution by Activity x Country

From target run artifacts:
- activity_types in manifest: TRANSSHIPMENT, LANDING
- country_ids in manifest: [1,2]
- actual built rows in dataset.csv:
  - TRANSSHIPMENT: 171
  - LANDING: 0

| activity_type | built_rows |
| --- | ---: |
| TRANSSHIPMENT | 171 |
| LANDING | 0 |

Country-level split is constrained by artifact schema because dataset.csv in this run does not store country_id column.

## 6) Sample Notification IDs (20 per label)

| risk_level | sample_notification_ids |
| --- | --- |
| HIGH | 8564,8570,8576,8611,8629,8703,8718,8724,8759,8776,8805,8837,8840,8872,8911,8915,8920,8924,8944,8956 |
| MEDIUM | 8535,8536,8539,8540,8547,8548,8550,8552,8554,8555,8557,8558,8559,8560,8562,8567,8579,8581,8586,8590 |
| LOW | (none) |
| NULL / unlabeled | 8534,8537,8538,8541,8542,8543,8544,8545,8546,8549,8551,8553,8556,8561,8563,8565,8566,8568,8569,8571 |

## 7) Unassigned (NULL) Reason Breakdown

Source: exclusion_report.csv

| exclusion_reason | count | percent_of_unlabeled |
| --- | ---: | ---: |
| LABEL_RULE_UNMATCHED | 209 | 84.27 |
| LABEL_SOURCE_MISSING | 39 | 15.73 |

## 8) LOW Candidate Failure Funnel

Observed diagnostics from target run + compact matrix check:

| stage | observed_count |
| --- | ---: |
| candidates_in_scope | 419 |
| rows_with_any_label_source | 380 |
| rows_without_label_source | 39 |
| rows_labeled_via_CONTROL_WEIGHT | 171 |
| rows_labeled_via_INSPECTION_OUTCOME | 0 |
| rows_labeled_via_LEGAL_EVENT | 0 |
| generated_LOW | 0 |

Key signal profile (15-day scope):
- excess_percent summary: p25=0, median=3.3956, p75=7.5085, p90=9.0909
- no LOW emitted despite many values <=5 because LOW requires completed control + <=5 + no severe + no admin/warning path alignment

## 9) Run Scope Comparison (Target vs Re-run Validation)

Comparison baseline from executed `ml-label-run-matrix-compact`:
- case 15_days (same date/country/activity scope): processed=419, labeled=171, unlabeled=248, HIGH=21, MEDIUM=150, LOW=0

| item | target_run DS-20260803-092643-864F | rerun case 15_days |
| --- | ---: | ---: |
| candidate_rows | 419 | 419 |
| labeled_rows | 171 | 171 |
| unlabeled_rows | 248 | 248 |
| HIGH | 21 | 21 |
| MEDIUM | 150 | 150 |
| LOW | 0 | 0 |

Cross-window reference from same executed matrix:

| case | candidate_rows | labeled_rows | HIGH | MEDIUM | LOW | unlabeled |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 1_day | 24 | 11 | 0 | 11 | 0 | 13 |
| 15_days | 419 | 171 | 21 | 150 | 0 | 248 |
| 1_month | 936 | 357 | 51 | 306 | 0 | 579 |

## 10) Root Cause of LOW

Root cause summary (data-backed):
- LOW is absent in target scope and also absent in independent reruns of same logic/scope.
- Exclusions are dominated by LABEL_RULE_UNMATCHED (209 rows), not by data completeness.
- Source path is concentrated in CONTROL_WEIGHT; INSPECTION_OUTCOME and LEGAL_EVENT do not contribute labeled LOW in this scope.
- Therefore the LOW class is not being filtered out post-hoc by run scope; it is not generated by current rule conditions over available evidence.

### Final Conclusion

LOW = 0 is a generation-stage outcome under current label rules and evidence distribution (not a downstream filtering artifact of DS-20260803-092643-864F).
