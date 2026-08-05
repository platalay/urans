# FEATURE_LABEL.md

เอกสารนี้อ้างอิงจากโค้ดและโครงสร้างฐานข้อมูลจริงของ URANS เวอร์ชันปัจจุบัน (read-only verification) โดย dataset run ที่ใช้เป็นตัวอย่างจริงคือ `DS-20260803-092643-864F`.

ข้อเท็จจริงสำคัญที่ตรวจพบจริง
- ตาราง `ml_feature_definitions` และ `ml_label_definitions` ไม่มีอยู่ในฐานข้อมูลปัจจุบัน
- ตาราง ML ในฐานข้อมูลปัจจุบันมีเฉพาะ `ml_model_runs`, `ml_models`
- Dataset rows/feature rows ไม่ได้เก็บใน DB table แต่ถูก build เป็นไฟล์ CSV/JSON ต่อ run ภายใต้ `storage/ml/datasets/{dataset_run_id}`
- Feature contract จริงมาจาก `private/config/ml_feature_groups.php` และ ordered feature list ต่อ run มาจาก `features.json`/`manifest.json`
- Label จริงมาจาก `RuleBasedRiskLabelBuilder` (RISK_LEVEL: LOW/MEDIUM/HIGH)

---

## 1) วิธีเลือก Dataset Run

```sql
SET @dataset_run_id := 'DS-20260803-092643-864F';
```

ตรวจสอบว่ามีตารางนิยามแบบ DB-based หรือไม่

```sql
SHOW TABLES LIKE 'ml_feature_definitions';
SHOW TABLES LIKE 'ml_label_definitions';
SHOW TABLES LIKE 'ml\_%';
```

กำหนดพารามิเตอร์ run criteria (จาก manifest ของ run จริง)

```sql
SET @date_from := '2026-01-01';
SET @date_to := '2026-01-15';
SET @minimum_completeness := 90;
```

> หมายเหตุ: run นี้ใช้ country_ids = (1,2) และ activity_types = ('TRANSSHIPMENT','LANDING')

---

## 2) Query ตรวจสอบสถานะ run

สถานะ training/model ที่ผูกกับ dataset_run_id (จาก DB จริง)

```sql
SELECT
    mr.model_run_id,
    mr.dataset_run_id,
    mr.algorithm,
    mr.status,
    mr.created_at,
    mr.completed_at
FROM ml_model_runs mr
WHERE mr.dataset_run_id = @dataset_run_id
ORDER BY mr.created_at DESC;
```

ตรวจสอบ model registry ที่อ้างถึง dataset_run_id

```sql
SELECT
    m.id,
    m.model_run_id,
    m.dataset_run_id,
    m.algorithm,
    m.model_status,
    m.training_status,
    m.is_active,
    m.created_at,
    m.activated_at
FROM ml_models m
WHERE m.dataset_run_id = @dataset_run_id
ORDER BY m.created_at DESC;
```

---

## 3) Query นับจำนวน feature

รายชื่อ feature contract จริงของ run นี้มี 51 features (ordered)

```sql
SELECT COUNT(*) AS feature_count
FROM (
    SELECT 1 AS ord, 'activity_type' AS feature_code
    UNION ALL SELECT 2, 'notification_month'
    UNION ALL SELECT 3, 'day_of_year'
    UNION ALL SELECT 4, 'day_of_month'
    UNION ALL SELECT 5, 'notification_day_of_week'
    UNION ALL SELECT 6, 'notification_hour'
    UNION ALL SELECT 7, 'has_vessel_master'
    UNION ALL SELECT 8, 'dqf_high_count'
    UNION ALL SELECT 9, 'dqf_warn_count'
    UNION ALL SELECT 10, 'dqf_total_count'
    UNION ALL SELECT 11, 'dqf_high_flag'
    UNION ALL SELECT 12, 'dqf_warn_flag'
    UNION ALL SELECT 13, 'cc_count'
    UNION ALL SELECT 14, 'cc_multiple_flag'
    UNION ALL SELECT 15, 'species_count'
    UNION ALL SELECT 16, 'species_multiple_flag'
    UNION ALL SELECT 17, 'species_missing_flag'
    UNION ALL SELECT 18, 'has_preliminary_weight'
    UNION ALL SELECT 19, 'estimated_weight_kg'
    UNION ALL SELECT 20, 'declared_port_count'
    UNION ALL SELECT 21, 'multiple_port_flag'
    UNION ALL SELECT 22, 'importer_count'
    UNION ALL SELECT 23, 'multiple_importer_flag'
    UNION ALL SELECT 24, 'is_first_entry'
    UNION ALL SELECT 25, 'previous_entry_count'
    UNION ALL SELECT 26, 'entry_count_7d'
    UNION ALL SELECT 27, 'entry_count_30d'
    UNION ALL SELECT 28, 'entry_count_90d'
    UNION ALL SELECT 29, 'days_since_previous_entry'
    UNION ALL SELECT 30, 'last_port_of_entry'
    UNION ALL SELECT 31, 'annual_species_diversity'
    UNION ALL SELECT 32, 'historical_port_mismatch_count'
    UNION ALL SELECT 33, 'historical_port_mismatch_rate'
    UNION ALL SELECT 34, 'historical_weight_mismatch_rate'
    UNION ALL SELECT 35, 'historical_importer_count'
    UNION ALL SELECT 36, 'historical_port_count'
    UNION ALL SELECT 37, 'historical_importer_port_pair_count'
    UNION ALL SELECT 38, 'primary_importer_share'
    UNION ALL SELECT 39, 'primary_port_share'
    UNION ALL SELECT 40, 'compliance_total_before_notification'
    UNION ALL SELECT 41, 'legal_violation_count_12m'
    UNION ALL SELECT 42, 'legal_violation_count_24m'
    UNION ALL SELECT 43, 'administrative_action_count_12m'
    UNION ALL SELECT 44, 'abnormal_event_count_6m'
    UNION ALL SELECT 45, 'abnormal_event_count_12m'
    UNION ALL SELECT 46, 'rejected_count_12m'
    UNION ALL SELECT 47, 'port_entry_denied_count_24m'
    UNION ALL SELECT 48, 'inspection_refused_count_12m'
    UNION ALL SELECT 49, 'license_revoked_count_24m'
    UNION ALL SELECT 50, 'vessel_detained_count_24m'
    UNION ALL SELECT 51, 'days_since_last_compliance'
) f;
```

---

## 4) Query แสดงรายชื่อ feature ตามลำดับจริง

```sql
SELECT f.ord, f.feature_code
FROM (
    SELECT 1 AS ord, 'activity_type' AS feature_code
    UNION ALL SELECT 2, 'notification_month'
    UNION ALL SELECT 3, 'day_of_year'
    UNION ALL SELECT 4, 'day_of_month'
    UNION ALL SELECT 5, 'notification_day_of_week'
    UNION ALL SELECT 6, 'notification_hour'
    UNION ALL SELECT 7, 'has_vessel_master'
    UNION ALL SELECT 8, 'dqf_high_count'
    UNION ALL SELECT 9, 'dqf_warn_count'
    UNION ALL SELECT 10, 'dqf_total_count'
    UNION ALL SELECT 11, 'dqf_high_flag'
    UNION ALL SELECT 12, 'dqf_warn_flag'
    UNION ALL SELECT 13, 'cc_count'
    UNION ALL SELECT 14, 'cc_multiple_flag'
    UNION ALL SELECT 15, 'species_count'
    UNION ALL SELECT 16, 'species_multiple_flag'
    UNION ALL SELECT 17, 'species_missing_flag'
    UNION ALL SELECT 18, 'has_preliminary_weight'
    UNION ALL SELECT 19, 'estimated_weight_kg'
    UNION ALL SELECT 20, 'declared_port_count'
    UNION ALL SELECT 21, 'multiple_port_flag'
    UNION ALL SELECT 22, 'importer_count'
    UNION ALL SELECT 23, 'multiple_importer_flag'
    UNION ALL SELECT 24, 'is_first_entry'
    UNION ALL SELECT 25, 'previous_entry_count'
    UNION ALL SELECT 26, 'entry_count_7d'
    UNION ALL SELECT 27, 'entry_count_30d'
    UNION ALL SELECT 28, 'entry_count_90d'
    UNION ALL SELECT 29, 'days_since_previous_entry'
    UNION ALL SELECT 30, 'last_port_of_entry'
    UNION ALL SELECT 31, 'annual_species_diversity'
    UNION ALL SELECT 32, 'historical_port_mismatch_count'
    UNION ALL SELECT 33, 'historical_port_mismatch_rate'
    UNION ALL SELECT 34, 'historical_weight_mismatch_rate'
    UNION ALL SELECT 35, 'historical_importer_count'
    UNION ALL SELECT 36, 'historical_port_count'
    UNION ALL SELECT 37, 'historical_importer_port_pair_count'
    UNION ALL SELECT 38, 'primary_importer_share'
    UNION ALL SELECT 39, 'primary_port_share'
    UNION ALL SELECT 40, 'compliance_total_before_notification'
    UNION ALL SELECT 41, 'legal_violation_count_12m'
    UNION ALL SELECT 42, 'legal_violation_count_24m'
    UNION ALL SELECT 43, 'administrative_action_count_12m'
    UNION ALL SELECT 44, 'abnormal_event_count_6m'
    UNION ALL SELECT 45, 'abnormal_event_count_12m'
    UNION ALL SELECT 46, 'rejected_count_12m'
    UNION ALL SELECT 47, 'port_entry_denied_count_24m'
    UNION ALL SELECT 48, 'inspection_refused_count_12m'
    UNION ALL SELECT 49, 'license_revoked_count_24m'
    UNION ALL SELECT 50, 'vessel_detained_count_24m'
    UNION ALL SELECT 51, 'days_since_last_compliance'
) f
ORDER BY f.ord;
```

---

## 5) Query นับจำนวน dataset rows

> ใช้ query หลักในหัวข้อ 7 เป็น subquery แล้วนับจำนวนแถว

```sql
SELECT COUNT(*) AS dataset_rows
FROM (
    /* วาง Query หลักจากหัวข้อ 7 โดยตัด ORDER BY ออก */
    SELECT 1 AS dummy
) q;
```

---

## 6) Query สรุปการกระจายของ label

> ใช้ query หลักในหัวข้อ 7 เป็น subquery แล้ว group by label

```sql
SELECT q.RISK_LEVEL, COUNT(*) AS row_count
FROM (
    /* วาง Query หลักจากหัวข้อ 7 โดยตัด ORDER BY ออก */
    SELECT 'MEDIUM' AS RISK_LEVEL
) q
GROUP BY q.RISK_LEVEL
ORDER BY row_count DESC;
```

---

## 7) Query หลักสำหรับ export feature ทั้งหมดพร้อม label

Query นี้สร้าง dataset 1 แถวต่อ 1 assessment event (notification) ตาม feature contract จริงของ run และคำนวณ label ตาม RuleBasedRiskLabelBuilder

```sql
WITH base_notifications AS (
    SELECT
        n.id AS notification_id,
        n.vessel_master_id,
        n.activity_type,
        n.notification_date,
        n.notification_time,
        TIMESTAMP(n.notification_date, COALESCE(NULLIF(n.notification_time, ''), '00:00:00')) AS assessment_datetime,
        vm.flag_state_id,
        vm.flag_country
    FROM notifications n
    LEFT JOIN vessel_master vm ON vm.id = n.vessel_master_id
    WHERE n.notification_date BETWEEN @date_from AND @date_to
      AND n.activity_type IN ('TRANSSHIPMENT', 'LANDING')
      AND (
            vm.flag_state_id IN (1, 2)
            OR UPPER(COALESCE(NULLIF(vm.flag_country, ''), '')) IN (
                SELECT UPPER(rc.country_name_en) FROM ref_countries rc WHERE rc.id IN (1, 2)
            )
          )
),
feature_label_export AS (
    SELECT
        @dataset_run_id AS dataset_run_id,
        @dataset_run_id AS run_id,
        b.notification_id,
        b.vessel_master_id,
        b.assessment_datetime,

        b.activity_type AS activity_type,
        MONTH(b.notification_date) AS notification_month,
        DAYOFYEAR(b.notification_date) AS day_of_year,
        DAYOFMONTH(b.notification_date) AS day_of_month,
        WEEKDAY(b.notification_date) + 1 AS notification_day_of_week,
        HOUR(COALESCE(NULLIF(b.notification_time, ''), '00:00:00')) AS notification_hour,
        CASE WHEN b.vessel_master_id IS NOT NULL THEN 1 ELSE 0 END AS has_vessel_master,

        (SELECT COUNT(*)
         FROM vessel_dqf_flag vdf
         WHERE vdf.vessel_id = b.vessel_master_id
           AND vdf.is_active = 1
           AND vdf.severity = 'HIGH') AS dqf_high_count,

        (SELECT COUNT(*)
         FROM vessel_dqf_flag vdf
         WHERE vdf.vessel_id = b.vessel_master_id
           AND vdf.is_active = 1
           AND vdf.severity = 'WARN') AS dqf_warn_count,

        (SELECT COUNT(*)
         FROM vessel_dqf_flag vdf
         WHERE vdf.vessel_id = b.vessel_master_id
           AND vdf.is_active = 1
           AND vdf.severity IN ('HIGH', 'WARN')) AS dqf_total_count,

        CASE WHEN (
            SELECT COUNT(*)
            FROM vessel_dqf_flag vdf
            WHERE vdf.vessel_id = b.vessel_master_id
              AND vdf.is_active = 1
              AND vdf.severity = 'HIGH'
        ) > 0 THEN 1 ELSE 0 END AS dqf_high_flag,

        CASE WHEN (
            SELECT COUNT(*)
            FROM vessel_dqf_flag vdf
            WHERE vdf.vessel_id = b.vessel_master_id
              AND vdf.is_active = 1
              AND vdf.severity = 'WARN'
        ) > 0 THEN 1 ELSE 0 END AS dqf_warn_flag,

        (SELECT COUNT(*) FROM notification_cc cc WHERE cc.notification_id = b.notification_id) AS cc_count,
        CASE WHEN (SELECT COUNT(*) FROM notification_cc cc WHERE cc.notification_id = b.notification_id) >= 2 THEN 1 ELSE 0 END AS cc_multiple_flag,

        (SELECT COUNT(*) FROM notification_species ns WHERE ns.notification_id = b.notification_id) AS species_count,
        CASE WHEN (SELECT COUNT(*) FROM notification_species ns WHERE ns.notification_id = b.notification_id) >= 3 THEN 1 ELSE 0 END AS species_multiple_flag,
        CASE WHEN (SELECT COUNT(*) FROM notification_species ns WHERE ns.notification_id = b.notification_id) = 0 THEN 1 ELSE 0 END AS species_missing_flag,

        CASE WHEN (
            SELECT COUNT(*)
            FROM notification_preliminary_weight npw
            WHERE npw.notification_id = b.notification_id
              AND TIMESTAMP(npw.assessment_date, '23:59:59') <= b.assessment_datetime
        ) > 0 THEN 1 ELSE 0 END AS has_preliminary_weight,

        (
            SELECT npw.estimated_weight_kg
            FROM notification_preliminary_weight npw
            WHERE npw.notification_id = b.notification_id
              AND TIMESTAMP(npw.assessment_date, '23:59:59') <= b.assessment_datetime
            ORDER BY npw.assessment_date DESC, npw.id DESC
            LIMIT 1
        ) AS estimated_weight_kg,

        (SELECT COUNT(*) FROM notification_port np WHERE np.notification_id = b.notification_id) AS declared_port_count,
        CASE WHEN (SELECT COUNT(*) FROM notification_port np WHERE np.notification_id = b.notification_id) >= 2 THEN 1 ELSE 0 END AS multiple_port_flag,

        (
            SELECT COUNT(DISTINCT npwi.person_id)
            FROM notification_preliminary_weight npw
            INNER JOIN notification_preliminary_weight_importers npwi
                ON npwi.notification_preliminary_weight_id = npw.id
            WHERE npw.notification_id = b.notification_id
        ) AS importer_count,

        CASE WHEN (
            SELECT COUNT(DISTINCT npwi.person_id)
            FROM notification_preliminary_weight npw
            INNER JOIN notification_preliminary_weight_importers npwi
                ON npwi.notification_preliminary_weight_id = npw.id
            WHERE npw.notification_id = b.notification_id
        ) >= 2 THEN 1 ELSE 0 END AS multiple_importer_flag,

        CASE WHEN (
            SELECT COUNT(*)
            FROM pps_port_calls pc
            INNER JOIN pps_vessel_mapping m
                ON m.source_vessel_name = pc.vessel_name
               AND COALESCE(m.source_registration_no, '') = COALESCE(pc.vessel_registration_no, '')
            WHERE m.vessel_id = b.vessel_master_id
              AND m.confidence_score = 100
              AND m.vessel_id IS NOT NULL
              AND (m.match_method IS NULL OR m.match_method <> 'UNMATCHED')
              AND COALESCE(pc.arep_date, pc.berth_date, pc.unloading_start_date, pc.unloading_end_date) < b.notification_date
        ) = 0 THEN 1 ELSE 0 END AS is_first_entry,

        (
            SELECT COUNT(*)
            FROM pps_port_calls pc
            INNER JOIN pps_vessel_mapping m
                ON m.source_vessel_name = pc.vessel_name
               AND COALESCE(m.source_registration_no, '') = COALESCE(pc.vessel_registration_no, '')
            WHERE m.vessel_id = b.vessel_master_id
              AND m.confidence_score = 100
              AND m.vessel_id IS NOT NULL
              AND (m.match_method IS NULL OR m.match_method <> 'UNMATCHED')
              AND COALESCE(pc.arep_date, pc.berth_date, pc.unloading_start_date, pc.unloading_end_date) < b.notification_date
        ) AS previous_entry_count,

        (
            SELECT COUNT(*)
            FROM pps_port_calls pc
            INNER JOIN pps_vessel_mapping m
                ON m.source_vessel_name = pc.vessel_name
               AND COALESCE(m.source_registration_no, '') = COALESCE(pc.vessel_registration_no, '')
            WHERE m.vessel_id = b.vessel_master_id
              AND m.confidence_score = 100
              AND m.vessel_id IS NOT NULL
              AND (m.match_method IS NULL OR m.match_method <> 'UNMATCHED')
              AND COALESCE(pc.arep_date, pc.berth_date, pc.unloading_start_date, pc.unloading_end_date) < b.notification_date
              AND COALESCE(pc.arep_date, pc.berth_date, pc.unloading_start_date, pc.unloading_end_date) >= DATE_SUB(b.notification_date, INTERVAL 7 DAY)
        ) AS entry_count_7d,

        (
            SELECT COUNT(*)
            FROM pps_port_calls pc
            INNER JOIN pps_vessel_mapping m
                ON m.source_vessel_name = pc.vessel_name
               AND COALESCE(m.source_registration_no, '') = COALESCE(pc.vessel_registration_no, '')
            WHERE m.vessel_id = b.vessel_master_id
              AND m.confidence_score = 100
              AND m.vessel_id IS NOT NULL
              AND (m.match_method IS NULL OR m.match_method <> 'UNMATCHED')
              AND COALESCE(pc.arep_date, pc.berth_date, pc.unloading_start_date, pc.unloading_end_date) < b.notification_date
              AND COALESCE(pc.arep_date, pc.berth_date, pc.unloading_start_date, pc.unloading_end_date) >= DATE_SUB(b.notification_date, INTERVAL 30 DAY)
        ) AS entry_count_30d,

        (
            SELECT COUNT(*)
            FROM pps_port_calls pc
            INNER JOIN pps_vessel_mapping m
                ON m.source_vessel_name = pc.vessel_name
               AND COALESCE(m.source_registration_no, '') = COALESCE(pc.vessel_registration_no, '')
            WHERE m.vessel_id = b.vessel_master_id
              AND m.confidence_score = 100
              AND m.vessel_id IS NOT NULL
              AND (m.match_method IS NULL OR m.match_method <> 'UNMATCHED')
              AND COALESCE(pc.arep_date, pc.berth_date, pc.unloading_start_date, pc.unloading_end_date) < b.notification_date
              AND COALESCE(pc.arep_date, pc.berth_date, pc.unloading_start_date, pc.unloading_end_date) >= DATE_SUB(b.notification_date, INTERVAL 90 DAY)
        ) AS entry_count_90d,

        (
            SELECT DATEDIFF(
                b.notification_date,
                MAX(COALESCE(pc.arep_date, pc.berth_date, pc.unloading_start_date, pc.unloading_end_date))
            )
            FROM pps_port_calls pc
            INNER JOIN pps_vessel_mapping m
                ON m.source_vessel_name = pc.vessel_name
               AND COALESCE(m.source_registration_no, '') = COALESCE(pc.vessel_registration_no, '')
            WHERE m.vessel_id = b.vessel_master_id
              AND m.confidence_score = 100
              AND m.vessel_id IS NOT NULL
              AND (m.match_method IS NULL OR m.match_method <> 'UNMATCHED')
              AND COALESCE(pc.arep_date, pc.berth_date, pc.unloading_start_date, pc.unloading_end_date) < b.notification_date
        ) AS days_since_previous_entry,

                (
                        COALESCE(
                                (
                                        SELECT tc.port_id
                                        FROM transhipment_controls tc
                                        WHERE tc.notification_id = (
                                                SELECT hn.id
                                                FROM notifications hn
                                                WHERE hn.vessel_master_id = b.vessel_master_id
                                                    AND hn.id <> b.notification_id
                                                    AND TIMESTAMP(hn.notification_date, COALESCE(NULLIF(hn.notification_time, ''), '00:00:00')) < b.assessment_datetime
                                                ORDER BY TIMESTAMP(hn.notification_date, COALESCE(NULLIF(hn.notification_time, ''), '00:00:00')) DESC, hn.id DESC
                                                LIMIT 1
                                        )
                                            AND tc.port_id IS NOT NULL
                                        ORDER BY tc.id DESC
                                        LIMIT 1
                                ),
                                (
                                        SELECT np.port_id
                                        FROM notification_port np
                                        WHERE np.notification_id = (
                                                SELECT hn.id
                                                FROM notifications hn
                                                WHERE hn.vessel_master_id = b.vessel_master_id
                                                    AND hn.id <> b.notification_id
                                                    AND TIMESTAMP(hn.notification_date, COALESCE(NULLIF(hn.notification_time, ''), '00:00:00')) < b.assessment_datetime
                                                ORDER BY TIMESTAMP(hn.notification_date, COALESCE(NULLIF(hn.notification_time, ''), '00:00:00')) DESC, hn.id DESC
                                                LIMIT 1
                                        )
                                            AND np.port_id IS NOT NULL
                                        ORDER BY np.id DESC
                                        LIMIT 1
                                )
                        )
                ) AS last_port_of_entry,

        (
            SELECT COUNT(DISTINCT ns.species_id)
            FROM notifications hn
            INNER JOIN notification_species ns ON ns.notification_id = hn.id
            WHERE hn.vessel_master_id = b.vessel_master_id
              AND hn.id <> b.notification_id
              AND hn.notification_date < DATE(b.assessment_datetime)
              AND hn.notification_date >= DATE_SUB(DATE(b.assessment_datetime), INTERVAL 12 MONTH)
              AND ns.species_id IS NOT NULL
        ) AS annual_species_diversity,

        (
            SELECT SUM(
                CASE
                    WHEN
                        (SELECT COUNT(DISTINCT np.port_id) FROM notification_port np WHERE np.notification_id = hn.id AND np.port_id IS NOT NULL) > 0
                        AND (SELECT COUNT(DISTINCT tc.port_id) FROM transhipment_controls tc WHERE tc.notification_id = hn.id AND tc.port_id IS NOT NULL) > 0
                        AND (
                            (SELECT COUNT(DISTINCT np.port_id) FROM notification_port np WHERE np.notification_id = hn.id AND np.port_id IS NOT NULL)
                            <> (SELECT COUNT(DISTINCT tc.port_id) FROM transhipment_controls tc WHERE tc.notification_id = hn.id AND tc.port_id IS NOT NULL)
                            OR
                            (SELECT COUNT(DISTINCT np2.port_id)
                             FROM notification_port np2
                             INNER JOIN transhipment_controls tc2
                                ON tc2.notification_id = np2.notification_id
                               AND tc2.port_id = np2.port_id
                             WHERE np2.notification_id = hn.id
                               AND np2.port_id IS NOT NULL)
                            <> (SELECT COUNT(DISTINCT np.port_id) FROM notification_port np WHERE np.notification_id = hn.id AND np.port_id IS NOT NULL)
                            OR
                            (SELECT COUNT(DISTINCT np2.port_id)
                             FROM notification_port np2
                             INNER JOIN transhipment_controls tc2
                                ON tc2.notification_id = np2.notification_id
                               AND tc2.port_id = np2.port_id
                             WHERE np2.notification_id = hn.id
                               AND np2.port_id IS NOT NULL)
                            <> (SELECT COUNT(DISTINCT tc.port_id) FROM transhipment_controls tc WHERE tc.notification_id = hn.id AND tc.port_id IS NOT NULL)
                        )
                    THEN 1 ELSE 0
                END
            )
            FROM notifications hn
            WHERE hn.vessel_master_id = b.vessel_master_id
              AND hn.id <> b.notification_id
              AND TIMESTAMP(hn.notification_date, COALESCE(NULLIF(hn.notification_time, ''), '00:00:00')) < b.assessment_datetime
        ) AS historical_port_mismatch_count,

        (
            SELECT
                CASE
                    WHEN SUM(
                        CASE
                            WHEN
                                (SELECT COUNT(DISTINCT np.port_id) FROM notification_port np WHERE np.notification_id = hn.id AND np.port_id IS NOT NULL) > 0
                                AND (SELECT COUNT(DISTINCT tc.port_id) FROM transhipment_controls tc WHERE tc.notification_id = hn.id AND tc.port_id IS NOT NULL) > 0
                            THEN 1 ELSE 0
                        END
                    ) > 0
                    THEN
                        SUM(
                            CASE
                                WHEN
                                    (SELECT COUNT(DISTINCT np.port_id) FROM notification_port np WHERE np.notification_id = hn.id AND np.port_id IS NOT NULL) > 0
                                    AND (SELECT COUNT(DISTINCT tc.port_id) FROM transhipment_controls tc WHERE tc.notification_id = hn.id AND tc.port_id IS NOT NULL) > 0
                                    AND (
                                        (SELECT COUNT(DISTINCT np.port_id) FROM notification_port np WHERE np.notification_id = hn.id AND np.port_id IS NOT NULL)
                                        <> (SELECT COUNT(DISTINCT tc.port_id) FROM transhipment_controls tc WHERE tc.notification_id = hn.id AND tc.port_id IS NOT NULL)
                                        OR
                                        (SELECT COUNT(DISTINCT np2.port_id)
                                         FROM notification_port np2
                                         INNER JOIN transhipment_controls tc2
                                            ON tc2.notification_id = np2.notification_id
                                           AND tc2.port_id = np2.port_id
                                         WHERE np2.notification_id = hn.id
                                           AND np2.port_id IS NOT NULL)
                                        <> (SELECT COUNT(DISTINCT np.port_id) FROM notification_port np WHERE np.notification_id = hn.id AND np.port_id IS NOT NULL)
                                        OR
                                        (SELECT COUNT(DISTINCT np2.port_id)
                                         FROM notification_port np2
                                         INNER JOIN transhipment_controls tc2
                                            ON tc2.notification_id = np2.notification_id
                                           AND tc2.port_id = np2.port_id
                                         WHERE np2.notification_id = hn.id
                                           AND np2.port_id IS NOT NULL)
                                        <> (SELECT COUNT(DISTINCT tc.port_id) FROM transhipment_controls tc WHERE tc.notification_id = hn.id AND tc.port_id IS NOT NULL)
                                    )
                                THEN 1 ELSE 0
                            END
                        )
                        /
                        SUM(
                            CASE
                                WHEN
                                    (SELECT COUNT(DISTINCT np.port_id) FROM notification_port np WHERE np.notification_id = hn.id AND np.port_id IS NOT NULL) > 0
                                    AND (SELECT COUNT(DISTINCT tc.port_id) FROM transhipment_controls tc WHERE tc.notification_id = hn.id AND tc.port_id IS NOT NULL) > 0
                                THEN 1 ELSE 0
                            END
                        )
                    ELSE NULL
                END
            FROM notifications hn
            WHERE hn.vessel_master_id = b.vessel_master_id
              AND hn.id <> b.notification_id
              AND TIMESTAMP(hn.notification_date, COALESCE(NULLIF(hn.notification_time, ''), '00:00:00')) < b.assessment_datetime
        ) AS historical_port_mismatch_rate,

        (
            SELECT
                CASE
                    WHEN SUM(
                        CASE
                            WHEN
                                (SELECT npw.excess_percent
                                 FROM notification_preliminary_weight npw
                                 WHERE npw.notification_id = hn.id
                                 ORDER BY npw.id DESC
                                 LIMIT 1) IS NOT NULL
                                AND (SELECT SUM(tc.actual_weight_kg IS NOT NULL)
                                     FROM transhipment_controls tc
                                     WHERE tc.notification_id = hn.id) > 0
                            THEN 1 ELSE 0
                        END
                    ) > 0
                    THEN
                        SUM(
                            CASE
                                WHEN
                                    (SELECT npw.excess_percent
                                     FROM notification_preliminary_weight npw
                                     WHERE npw.notification_id = hn.id
                                     ORDER BY npw.id DESC
                                     LIMIT 1) IS NOT NULL
                                    AND (SELECT SUM(tc.actual_weight_kg IS NOT NULL)
                                         FROM transhipment_controls tc
                                         WHERE tc.notification_id = hn.id) > 0
                                    AND ABS(
                                        (SELECT npw.excess_percent
                                         FROM notification_preliminary_weight npw
                                         WHERE npw.notification_id = hn.id
                                         ORDER BY npw.id DESC
                                         LIMIT 1)
                                    ) > 5
                                THEN 1 ELSE 0
                            END
                        )
                        /
                        SUM(
                            CASE
                                WHEN
                                    (SELECT npw.excess_percent
                                     FROM notification_preliminary_weight npw
                                     WHERE npw.notification_id = hn.id
                                     ORDER BY npw.id DESC
                                     LIMIT 1) IS NOT NULL
                                    AND (SELECT SUM(tc.actual_weight_kg IS NOT NULL)
                                         FROM transhipment_controls tc
                                         WHERE tc.notification_id = hn.id) > 0
                                THEN 1 ELSE 0
                            END
                        )
                    ELSE NULL
                END
            FROM notifications hn
            WHERE hn.vessel_master_id = b.vessel_master_id
              AND hn.id <> b.notification_id
              AND TIMESTAMP(hn.notification_date, COALESCE(NULLIF(hn.notification_time, ''), '00:00:00')) < b.assessment_datetime
        ) AS historical_weight_mismatch_rate,

        (
            SELECT COUNT(DISTINCT npwi.person_id)
            FROM notifications hn
            INNER JOIN notification_preliminary_weight npw ON npw.notification_id = hn.id
            INNER JOIN notification_preliminary_weight_importers npwi ON npwi.notification_preliminary_weight_id = npw.id
            WHERE hn.vessel_master_id = b.vessel_master_id
              AND hn.id <> b.notification_id
              AND TIMESTAMP(hn.notification_date, COALESCE(NULLIF(hn.notification_time, ''), '00:00:00')) < b.assessment_datetime
        ) AS historical_importer_count,

        (
            SELECT COUNT(DISTINCT np.port_id)
            FROM notifications hn
            INNER JOIN notification_port np ON np.notification_id = hn.id
            WHERE hn.vessel_master_id = b.vessel_master_id
              AND hn.id <> b.notification_id
              AND TIMESTAMP(hn.notification_date, COALESCE(NULLIF(hn.notification_time, ''), '00:00:00')) < b.assessment_datetime
              AND np.port_id IS NOT NULL
        ) AS historical_port_count,

        (
            SELECT COUNT(DISTINCT CONCAT(npwi.person_id, '#', np.port_id))
            FROM notifications hn
            INNER JOIN notification_preliminary_weight npw ON npw.notification_id = hn.id
            INNER JOIN notification_preliminary_weight_importers npwi ON npwi.notification_preliminary_weight_id = npw.id
            INNER JOIN notification_port np ON np.notification_id = hn.id
            WHERE hn.vessel_master_id = b.vessel_master_id
              AND hn.id <> b.notification_id
              AND TIMESTAMP(hn.notification_date, COALESCE(NULLIF(hn.notification_time, ''), '00:00:00')) < b.assessment_datetime
              AND npwi.person_id IS NOT NULL
              AND np.port_id IS NOT NULL
        ) AS historical_importer_port_pair_count,

        (
            CASE
                WHEN (
                    SELECT COUNT(DISTINCT h0.id)
                    FROM notifications h0
                    WHERE h0.vessel_master_id = b.vessel_master_id
                      AND h0.id <> b.notification_id
                      AND TIMESTAMP(h0.notification_date, COALESCE(NULLIF(h0.notification_time, ''), '00:00:00')) < b.assessment_datetime
                      AND EXISTS (
                          SELECT 1
                          FROM notification_preliminary_weight npw0
                          INNER JOIN notification_preliminary_weight_importers npwi0 ON npwi0.notification_preliminary_weight_id = npw0.id
                          WHERE npw0.notification_id = h0.id
                      )
                ) = 0 THEN NULL
                WHEN (
                    SELECT COALESCE(COUNT(DISTINCT h1.id), 0)
                    FROM notifications h1
                    INNER JOIN notification_preliminary_weight npw1 ON npw1.notification_id = h1.id
                    INNER JOIN notification_preliminary_weight_importers npwi1 ON npwi1.notification_preliminary_weight_id = npw1.id
                    WHERE h1.vessel_master_id = b.vessel_master_id
                      AND h1.id <> b.notification_id
                      AND TIMESTAMP(h1.notification_date, COALESCE(NULLIF(h1.notification_time, ''), '00:00:00')) < b.assessment_datetime
                    GROUP BY npwi1.person_id
                    ORDER BY COUNT(DISTINCT h1.id) DESC
                    LIMIT 1
                ) > COALESCE((
                    SELECT COALESCE(COUNT(DISTINCT h2.id), 0)
                    FROM notifications h2
                    INNER JOIN notification_preliminary_weight npw2 ON npw2.notification_id = h2.id
                    INNER JOIN notification_preliminary_weight_importers npwi2 ON npwi2.notification_preliminary_weight_id = npw2.id
                    WHERE h2.vessel_master_id = b.vessel_master_id
                      AND h2.id <> b.notification_id
                      AND TIMESTAMP(h2.notification_date, COALESCE(NULLIF(h2.notification_time, ''), '00:00:00')) < b.assessment_datetime
                    GROUP BY npwi2.person_id
                    ORDER BY COUNT(DISTINCT h2.id) DESC
                    LIMIT 1 OFFSET 1
                ), 0)
                THEN (
                    (
                        SELECT COALESCE(COUNT(DISTINCT h1.id), 0)
                        FROM notifications h1
                        INNER JOIN notification_preliminary_weight npw1 ON npw1.notification_id = h1.id
                        INNER JOIN notification_preliminary_weight_importers npwi1 ON npwi1.notification_preliminary_weight_id = npw1.id
                        WHERE h1.vessel_master_id = b.vessel_master_id
                          AND h1.id <> b.notification_id
                          AND TIMESTAMP(h1.notification_date, COALESCE(NULLIF(h1.notification_time, ''), '00:00:00')) < b.assessment_datetime
                        GROUP BY npwi1.person_id
                        ORDER BY COUNT(DISTINCT h1.id) DESC
                        LIMIT 1
                    )
                    /
                    (
                        SELECT COUNT(DISTINCT h0.id)
                        FROM notifications h0
                        WHERE h0.vessel_master_id = b.vessel_master_id
                          AND h0.id <> b.notification_id
                          AND TIMESTAMP(h0.notification_date, COALESCE(NULLIF(h0.notification_time, ''), '00:00:00')) < b.assessment_datetime
                          AND EXISTS (
                              SELECT 1
                              FROM notification_preliminary_weight npw0
                              INNER JOIN notification_preliminary_weight_importers npwi0 ON npwi0.notification_preliminary_weight_id = npw0.id
                              WHERE npw0.notification_id = h0.id
                          )
                    )
                )
                ELSE NULL
            END
        ) AS primary_importer_share,

                (
                        CASE
                                WHEN (
                                        SELECT COUNT(DISTINCT h0.id)
                                        FROM notifications h0
                                        WHERE h0.vessel_master_id = b.vessel_master_id
                                            AND h0.id <> b.notification_id
                                            AND TIMESTAMP(h0.notification_date, COALESCE(NULLIF(h0.notification_time, ''), '00:00:00')) < b.assessment_datetime
                                            AND EXISTS (
                                                    SELECT 1
                                                    FROM notification_port np0
                                                    WHERE np0.notification_id = h0.id
                                                        AND np0.port_id IS NOT NULL
                                            )
                                ) = 0 THEN NULL
                                WHEN (
                                        SELECT COALESCE(COUNT(DISTINCT h1.id), 0)
                                        FROM notifications h1
                                        INNER JOIN notification_port np1 ON np1.notification_id = h1.id
                                        WHERE h1.vessel_master_id = b.vessel_master_id
                                            AND h1.id <> b.notification_id
                                            AND TIMESTAMP(h1.notification_date, COALESCE(NULLIF(h1.notification_time, ''), '00:00:00')) < b.assessment_datetime
                                            AND np1.port_id IS NOT NULL
                                        GROUP BY np1.port_id
                                        ORDER BY COUNT(DISTINCT h1.id) DESC
                                        LIMIT 1
                                ) > COALESCE((
                                        SELECT COALESCE(COUNT(DISTINCT h2.id), 0)
                                        FROM notifications h2
                                        INNER JOIN notification_port np2 ON np2.notification_id = h2.id
                                        WHERE h2.vessel_master_id = b.vessel_master_id
                                            AND h2.id <> b.notification_id
                                            AND TIMESTAMP(h2.notification_date, COALESCE(NULLIF(h2.notification_time, ''), '00:00:00')) < b.assessment_datetime
                                            AND np2.port_id IS NOT NULL
                                        GROUP BY np2.port_id
                                        ORDER BY COUNT(DISTINCT h2.id) DESC
                                        LIMIT 1 OFFSET 1
                                ), 0)
                                THEN (
                                        (
                                                SELECT COALESCE(COUNT(DISTINCT h1.id), 0)
                                                FROM notifications h1
                                                INNER JOIN notification_port np1 ON np1.notification_id = h1.id
                                                WHERE h1.vessel_master_id = b.vessel_master_id
                                                    AND h1.id <> b.notification_id
                                                    AND TIMESTAMP(h1.notification_date, COALESCE(NULLIF(h1.notification_time, ''), '00:00:00')) < b.assessment_datetime
                                                    AND np1.port_id IS NOT NULL
                                                GROUP BY np1.port_id
                                                ORDER BY COUNT(DISTINCT h1.id) DESC
                                                LIMIT 1
                                        )
                                        /
                                        (
                                                SELECT COUNT(DISTINCT h0.id)
                                                FROM notifications h0
                                                WHERE h0.vessel_master_id = b.vessel_master_id
                                                    AND h0.id <> b.notification_id
                                                    AND TIMESTAMP(h0.notification_date, COALESCE(NULLIF(h0.notification_time, ''), '00:00:00')) < b.assessment_datetime
                                                    AND EXISTS (
                                                            SELECT 1
                                                            FROM notification_port np0
                                                            WHERE np0.notification_id = h0.id
                                                                AND np0.port_id IS NOT NULL
                                                    )
                                        )
                                )
                                ELSE NULL
                        END
                ) AS primary_port_share,

        (
            SELECT COUNT(*)
            FROM vessel_compliance_records vcr
            WHERE vcr.vessel_master_id = b.vessel_master_id
              AND vcr.record_status = 'ACTIVE'
              AND vcr.record_date < DATE(b.assessment_datetime)
        ) AS compliance_total_before_notification,

        (
            SELECT SUM(vcr.record_group = 'LEGAL_VIOLATION' AND vcr.record_date >= DATE_SUB(DATE(b.assessment_datetime), INTERVAL 12 MONTH))
            FROM vessel_compliance_records vcr
            WHERE vcr.vessel_master_id = b.vessel_master_id
              AND vcr.record_status = 'ACTIVE'
              AND vcr.record_date < DATE(b.assessment_datetime)
        ) AS legal_violation_count_12m,

        (
            SELECT SUM(vcr.record_group = 'LEGAL_VIOLATION' AND vcr.record_date >= DATE_SUB(DATE(b.assessment_datetime), INTERVAL 24 MONTH))
            FROM vessel_compliance_records vcr
            WHERE vcr.vessel_master_id = b.vessel_master_id
              AND vcr.record_status = 'ACTIVE'
              AND vcr.record_date < DATE(b.assessment_datetime)
        ) AS legal_violation_count_24m,

        (
            SELECT SUM(vcr.record_group = 'ADMINISTRATIVE_ACTION' AND vcr.record_date >= DATE_SUB(DATE(b.assessment_datetime), INTERVAL 12 MONTH))
            FROM vessel_compliance_records vcr
            WHERE vcr.vessel_master_id = b.vessel_master_id
              AND vcr.record_status = 'ACTIVE'
              AND vcr.record_date < DATE(b.assessment_datetime)
        ) AS administrative_action_count_12m,

        (
            SELECT SUM(vcr.record_group = 'ABNORMAL_EVENT' AND vcr.record_date >= DATE_SUB(DATE(b.assessment_datetime), INTERVAL 6 MONTH))
            FROM vessel_compliance_records vcr
            WHERE vcr.vessel_master_id = b.vessel_master_id
              AND vcr.record_status = 'ACTIVE'
              AND vcr.record_date < DATE(b.assessment_datetime)
        ) AS abnormal_event_count_6m,

        (
            SELECT SUM(vcr.record_group = 'ABNORMAL_EVENT' AND vcr.record_date >= DATE_SUB(DATE(b.assessment_datetime), INTERVAL 12 MONTH))
            FROM vessel_compliance_records vcr
            WHERE vcr.vessel_master_id = b.vessel_master_id
              AND vcr.record_status = 'ACTIVE'
              AND vcr.record_date < DATE(b.assessment_datetime)
        ) AS abnormal_event_count_12m,

        (
            SELECT SUM(vcr.verification_status = 'REJECTED' AND vcr.record_date >= DATE_SUB(DATE(b.assessment_datetime), INTERVAL 12 MONTH))
            FROM vessel_compliance_records vcr
            WHERE vcr.vessel_master_id = b.vessel_master_id
              AND vcr.record_status = 'ACTIVE'
              AND vcr.record_date < DATE(b.assessment_datetime)
        ) AS rejected_count_12m,

        (
            SELECT SUM(vcr.port_entry_denied_flag = 1 AND vcr.record_date >= DATE_SUB(DATE(b.assessment_datetime), INTERVAL 24 MONTH))
            FROM vessel_compliance_records vcr
            WHERE vcr.vessel_master_id = b.vessel_master_id
              AND vcr.record_status = 'ACTIVE'
              AND vcr.record_date < DATE(b.assessment_datetime)
        ) AS port_entry_denied_count_24m,

        (
            SELECT SUM(vcr.inspection_refused_flag = 1 AND vcr.record_date >= DATE_SUB(DATE(b.assessment_datetime), INTERVAL 12 MONTH))
            FROM vessel_compliance_records vcr
            WHERE vcr.vessel_master_id = b.vessel_master_id
              AND vcr.record_status = 'ACTIVE'
              AND vcr.record_date < DATE(b.assessment_datetime)
        ) AS inspection_refused_count_12m,

        (
            SELECT SUM(vcr.license_revoked_flag = 1 AND vcr.record_date >= DATE_SUB(DATE(b.assessment_datetime), INTERVAL 24 MONTH))
            FROM vessel_compliance_records vcr
            WHERE vcr.vessel_master_id = b.vessel_master_id
              AND vcr.record_status = 'ACTIVE'
              AND vcr.record_date < DATE(b.assessment_datetime)
        ) AS license_revoked_count_24m,

        (
            SELECT SUM(vcr.vessel_detained_flag = 1 AND vcr.record_date >= DATE_SUB(DATE(b.assessment_datetime), INTERVAL 24 MONTH))
            FROM vessel_compliance_records vcr
            WHERE vcr.vessel_master_id = b.vessel_master_id
              AND vcr.record_status = 'ACTIVE'
              AND vcr.record_date < DATE(b.assessment_datetime)
        ) AS vessel_detained_count_24m,

        (
            SELECT DATEDIFF(DATE(b.assessment_datetime), MAX(vcr.record_date))
            FROM vessel_compliance_records vcr
            WHERE vcr.vessel_master_id = b.vessel_master_id
              AND vcr.record_status = 'ACTIVE'
              AND vcr.record_date < DATE(b.assessment_datetime)
        ) AS days_since_last_compliance,

        (
            (
                CASE WHEN b.activity_type IS NOT NULL AND b.activity_type <> '' THEN 1 ELSE 0 END
                + CASE WHEN MONTH(b.notification_date) IS NOT NULL THEN 1 ELSE 0 END
                + CASE WHEN DAYOFYEAR(b.notification_date) IS NOT NULL THEN 1 ELSE 0 END
                + CASE WHEN DAYOFMONTH(b.notification_date) IS NOT NULL THEN 1 ELSE 0 END
                + CASE WHEN (WEEKDAY(b.notification_date) + 1) IS NOT NULL THEN 1 ELSE 0 END
                + CASE WHEN HOUR(COALESCE(NULLIF(b.notification_time, ''), '00:00:00')) IS NOT NULL THEN 1 ELSE 0 END
                + CASE WHEN b.vessel_master_id IS NOT NULL THEN 1 ELSE 0 END
            ) / 7.0 * 100.0
        ) AS completeness_percent,

        CASE
            WHEN (
                SELECT COUNT(*)
                FROM vessel_compliance_records vcr
                LEFT JOIN transhipment_controls tc
                    ON tc.id = vcr.transhipment_control_id
                WHERE vcr.record_status = 'ACTIVE'
                  AND (
                      vcr.notification_id = b.notification_id
                      OR (tc.notification_id = b.notification_id AND vcr.transhipment_control_id IS NOT NULL)
                  )
                  AND vcr.record_date >= b.notification_date
                  AND vcr.record_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
                  AND (
                      vcr.record_group = 'LEGAL_VIOLATION'
                      OR vcr.record_group = 'ABNORMAL_EVENT'
                      OR vcr.inspection_refused_flag = 1
                      OR vcr.license_revoked_flag = 1
                      OR vcr.vessel_detained_flag = 1
                  )
            ) > 0 THEN 'HIGH'

            WHEN (
                SELECT CASE
                           WHEN ABS(npw.excess_percent) <= 1 THEN ABS(npw.excess_percent) * 100
                           ELSE ABS(npw.excess_percent)
                       END
                FROM notification_preliminary_weight npw
                WHERE npw.notification_id = b.notification_id
                  AND npw.assessment_date >= b.notification_date
                  AND npw.assessment_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
                  AND npw.excess_percent IS NOT NULL
                ORDER BY ABS(npw.excess_percent) DESC, npw.assessment_date DESC, npw.id DESC
                LIMIT 1
            ) > 10 THEN 'HIGH'

            WHEN (
                SELECT CASE
                           WHEN ABS(npw.excess_percent) <= 1 THEN ABS(npw.excess_percent) * 100
                           ELSE ABS(npw.excess_percent)
                       END
                FROM notification_preliminary_weight npw
                WHERE npw.notification_id = b.notification_id
                  AND npw.assessment_date >= b.notification_date
                  AND npw.assessment_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
                  AND npw.excess_percent IS NOT NULL
                ORDER BY ABS(npw.excess_percent) DESC, npw.assessment_date DESC, npw.id DESC
                LIMIT 1
            ) > 5 THEN 'MEDIUM'

            WHEN (
                SELECT COUNT(*)
                FROM vessel_compliance_records vcr
                LEFT JOIN transhipment_controls tc
                    ON tc.id = vcr.transhipment_control_id
                WHERE vcr.record_status = 'ACTIVE'
                  AND (
                      vcr.notification_id = b.notification_id
                      OR (tc.notification_id = b.notification_id AND vcr.transhipment_control_id IS NOT NULL)
                  )
                  AND vcr.record_date >= b.notification_date
                  AND vcr.record_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
                  AND (
                      vcr.record_group = 'ADMINISTRATIVE_ACTION'
                      OR UPPER(COALESCE(vcr.case_status, '')) IN ('WARNING', 'PARTIAL', 'PENDING_VERIFICATION')
                  )
            ) > 0 THEN 'MEDIUM'

            WHEN (
                (
                    SELECT COUNT(*)
                    FROM transhipment_controls tc
                    WHERE tc.notification_id = b.notification_id
                      AND tc.control_date >= b.notification_date
                      AND tc.control_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
                      AND UPPER(COALESCE(tc.control_status, '')) IN ('COMPLETED', 'COMPLIANT', 'CLOSED')
                ) > 0
                AND COALESCE((
                    SELECT CASE
                               WHEN ABS(npw.excess_percent) <= 1 THEN ABS(npw.excess_percent) * 100
                               ELSE ABS(npw.excess_percent)
                           END
                    FROM notification_preliminary_weight npw
                    WHERE npw.notification_id = b.notification_id
                      AND npw.assessment_date >= b.notification_date
                      AND npw.assessment_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
                      AND npw.excess_percent IS NOT NULL
                    ORDER BY ABS(npw.excess_percent) DESC, npw.assessment_date DESC, npw.id DESC
                    LIMIT 1
                ), 999999) <= 5
                AND (
                    SELECT COUNT(*)
                    FROM vessel_compliance_records vcr
                    LEFT JOIN transhipment_controls tc
                        ON tc.id = vcr.transhipment_control_id
                    WHERE vcr.record_status = 'ACTIVE'
                      AND (
                          vcr.notification_id = b.notification_id
                          OR (tc.notification_id = b.notification_id AND vcr.transhipment_control_id IS NOT NULL)
                      )
                      AND vcr.record_date >= b.notification_date
                      AND vcr.record_date <= LEAST(DATE_ADD(b.notification_date, INTERVAL 30 DAY), DATE(b.assessment_datetime))
                      AND (
                          vcr.record_group = 'LEGAL_VIOLATION'
                          OR vcr.record_group = 'ABNORMAL_EVENT'
                          OR vcr.inspection_refused_flag = 1
                          OR vcr.license_revoked_flag = 1
                          OR vcr.vessel_detained_flag = 1
                          OR vcr.record_group = 'ADMINISTRATIVE_ACTION'
                          OR UPPER(COALESCE(vcr.case_status, '')) IN ('WARNING', 'PARTIAL', 'PENDING_VERIFICATION')
                      )
                ) = 0
            ) THEN 'LOW'

            ELSE NULL
        END AS RISK_LEVEL

    FROM base_notifications b
)
SELECT *
FROM feature_label_export e
WHERE e.completeness_percent >= @minimum_completeness
  AND e.RISK_LEVEL IN ('LOW', 'MEDIUM', 'HIGH')
ORDER BY e.assessment_datetime, e.notification_id;
```

---

## 8) รายชื่อ metadata columns

Metadata columns ที่ต้องเก็บต่อแถว
- dataset_run_id
- run_id
- notification_id
- vessel_master_id
- assessment_datetime

เพิ่มเติมที่มีใน output
- completeness_percent
- RISK_LEVEL

---

## 9) รายชื่อ feature ที่ถูกตัดออก

### 9.1 ถูกตัดออกเพราะ data leakage (ตาม MLDatasetPackageService::labelLeakageFeatureCodes)
- excess_percent
- excess_weight_kg
- weight_excess_over_5_flag
- weight_excess_over_10_flag

### 9.2 มีใน service support แต่ไม่อยู่ใน feature contract ปัจจุบัน (จึงไม่ถูก export)
- previous_control_issue_count
- primary_importer_id
- is_new_importer_for_vessel
- same_importer_streak
- importer_change_count_90d
- importer_concentration_hhi
- primary_port_id
- is_new_port_for_vessel
- same_port_streak
- port_change_count_90d
- port_concentration_hhi
- primary_importer_port_pair
- primary_importer_port_pair_share
- is_new_importer_port_pair
- same_importer_port_pair_streak
- importer_port_concentration_status

---

## 10) ลำดับการรัน Query ใน phpMyAdmin

1. รันหัวข้อ 1 เพื่อกำหนด `@dataset_run_id`, `@date_from`, `@date_to`, `@minimum_completeness`
2. รันหัวข้อ 2 เพื่อตรวจสอบสถานะ run ที่ผูกกับ model tables
3. รันหัวข้อ 3 เพื่อนับจำนวน feature
4. รันหัวข้อ 4 เพื่อตรวจสอบลำดับ feature
5. รันหัวข้อ 7 เพื่อ preview/export dataset 1 แถวต่อ 1 assessment event
6. คัดลอกหัวข้อ 7 (ตัด ORDER BY) ไปใส่ในหัวข้อ 5 เพื่อหาจำนวน rows
7. คัดลอกหัวข้อ 7 (ตัด ORDER BY) ไปใส่ในหัวข้อ 6 เพื่อสรุป distribution ของ label

---

## หมายเหตุความเข้ากันได้

- SQL ทั้งหมดในเอกสารนี้เป็น read-only (`SET`, `SELECT`, `SHOW`)
- ไม่มี `ALTER`, `CREATE`, `INSERT`, `UPDATE`, `DELETE`, `DROP`, `TRUNCATE`
- ไม่ใช้ temporary table / view / procedure
- รองรับการรันบน phpMyAdmin (MariaDB/MySQL)
- ระบบนี้ไม่เก็บ feature row/label row ในตารางแบบ JSON/KV; จึงไม่ต้องใช้ `JSON_EXTRACT` หรือ conditional aggregation เพื่อ pivot จาก JSON/KV ในขั้น export หลัก
