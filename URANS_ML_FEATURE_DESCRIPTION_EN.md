# Machine Learning Workflow Features — English

This is a source-code review; no live data, browser run, or new training was used. The 55 rows below follow the current `train.php` group and feature order. The English and Thai text in each row is a **proposed screen description**, not text already deployed.

## Counts and qualifications

- The catalog defines **55 features in 10 groups**; the builder supports all 55, and the page renders all supported catalog entries ([catalog](private/config/ml_feature_groups.php#L3), [builder](private/classes/NotificationFeatureBuilder.php#L23), [page](public/admin/models/train.php#L60)).
- All 55 are selectable in the present code. The checkbox renderer checks `unavailable_reason`, but the page does not include that field in its JavaScript feature objects and the current catalog does not specify it. Without a saved localStorage selection the page selects all; otherwise it restores the saved selection ([page](public/admin/models/train.php#L70), [checkbox](public/admin/models/train.php#L877), [restore](public/admin/models/train.php#L1082)). The actual selection depends on the user and localStorage.
- Dataset creation validates the selected features and removes `excess_weight_kg`, `excess_percent`, `weight_excess_over_5_flag`, and `weight_excess_over_10_flag` as label leakage, with warnings. Selecting all 55 therefore leaves 51 dataset features; other selections yield other counts, and a selection reduced to zero is rejected ([builder](private/classes/NotificationFeatureBuilder.php#L33), [package](private/classes/MLDatasetPackageService.php#L1511), [warning](private/classes/MLDatasetPackageService.php#L133)).
- The Decision Tree and Random Forest scripts choose raw training columns from the CSV after excluding label, metadata and additional leakage fields. pandas dtype determines numeric versus categorical handling, not the catalog type: numeric values use median imputation, categorical values use `UNKNOWN` and one-hot encoding ([Decision Tree](private/python/decision_tree_training.py#L227), [Random Forest](private/python/random_forest_training.py#L245), [preprocessing](private/python/decision_tree_training.py#L334)). **The actual count for any particular run, and the encoded column count, are not verified**: no run artifacts were examined and no training was performed. For example, a port ID catalogued as categorical may be inferred as numeric.
- The screen renders `t('admin', label_key)` and falls back to the key itself when translation is missing ([page](public/admin/models/train.php#L78), [fallback](private/helpers/language.php#L7)). In each table `feature_<code>` is the actual untranslated display key in both languages; translated labels are shown as English / Thai. Existing catalog help is Thai and the current description is a generic type hint, not the proposed description.

## Conventions applying to every row

- Backticks identify the source feature code, which is also displayed under the label. Each bilingual description states the meaning, purpose and computation; the group introduction and row identify database tables/fields and source line references.
- **Risk relevance for every feature:** contextual input that may be selected to learn LOW/MEDIUM/HIGH risk labels; the four leakage fields above are excluded from the current dataset. No causal effect or direction of risk is established by this review ([training](private/python/decision_tree_training.py#L254)).
- Catalog types: `count` is an integer; `flag` is integer 0/1; `amount` is numeric weight; `percentage` is numeric with units specified per row; `days` is a day count; `categorical` is a category. Catalog type does not guarantee pandas dtype.
- `NULL` below means missing before policy. If the notification is absent, the builder produces no feature values and emits a warning ([builder](private/classes/NotificationFeatureBuilder.php#L89)). In the package, `KEEP_NULL` retains NULL and `ZERO_FOR_COUNT_FLAG` replaces NULL only for count/flag. `DROP_INCOMPLETE_ROW` leaves NULL at value preparation; actual row exclusion checks required fields, completeness and label rather than unconditionally dropping every row with any NULL ([policy](private/classes/MLDatasetPackageService.php#L2297), [exclusion](private/classes/MLDatasetPackageService.php#L830)). Remaining missing values are handled by Python according to dtype; a zero from no matching records is not NULL.

## 1. Port Entry Notification Context — บริบทใบแจ้งเข้าเทียบท่า

Source: primary database `notifications.activity_type`, `notification_date`, `notification_time`, `vessel_master_id`. The assessment timestamp uses midnight for empty time, but the hour feature reads the original time ([query](private/classes/NotificationFeatureBuilder.php#L191), [formulas](private/classes/NotificationFeatureBuilder.php#L228), [date/time parsing](private/classes/NotificationFeatureBuilder.php#L713)). All seven are marked required and participate in completeness ([catalog](private/config/ml_feature_groups.php#L8)).

| # / code | Screen label EN / TH | Proposed description EN / TH; computation | Type / values | Missing before policy |
|---|---|---|---|---|
| 1 `activity_type` | Activity Type / ประเภทกิจกรรม | Activity type recorded on the notification. / ประเภทกิจกรรมที่บันทึกในใบแจ้ง | categorical; text e.g. TRANSSHIPMENT, LANDING, ICE_SUPPLY | Empty text → NULL |
| 2 `notification_month` | `feature_notification_month` | Month of the notification date. / เดือนของวันที่ใบแจ้ง | count; 1–12, month | Blank/unparseable date → NULL |
| 3 `day_of_year` | Day of Year / วันลำดับที่ของปี | Day number within the year from the notification date. / ลำดับวันในปีจากวันที่ใบแจ้ง | count; 1–365/366, days | Blank/unparseable date → NULL |
| 4 `day_of_month` | Day of Month / วันของเดือน | Day of the month from the notification date. / วันที่ในเดือนจากวันที่ใบแจ้ง | count; 1–31, day | Blank/unparseable date → NULL |
| 5 `notification_day_of_week` | `feature_notification_day_of_week` | Day of the week of the notification date. / วันในสัปดาห์ของวันที่ใบแจ้ง | count; 1 Monday/จันทร์–7 Sunday/อาทิตย์ | Blank/unparseable date → NULL |
| 6 `notification_hour` | `feature_notification_hour` | Hour from the notification time. / ชั่วโมงจากเวลาใบแจ้ง | count; 0–23, hour | Blank/unparseable time → NULL |
| 7 `has_vessel_master` | `feature_has_vessel_master` | Whether the notification has a nonempty vessel master ID. / ใบแจ้งมีรหัสเรือหลักที่ไม่ว่างหรือไม่ | flag; 1 yes/มี, 0 no/ไม่มี | Empty ID → 0; does not verify vessel row exists |

## 2. DQF

Source: primary database `vessel_dqf_flag.vessel_id`, `is_active`, `severity` linked by `notifications.vessel_master_id`. Only currently active flags are counted; no historical date cutoff is applied ([query and formulas](private/classes/NotificationFeatureBuilder.php#L331)).

| # / code | Screen label EN / TH | Proposed description EN / TH; computation | Type / values | Missing before policy |
|---|---|---|---|---|
| 8 `dqf_high_count` | `feature_dqf_high_count` | Count of active HIGH vessel data-quality flags. / จำนวนธงคุณภาพข้อมูลเรือที่ยังใช้งานระดับ HIGH | count; flags | No vessel ID → NULL; no HIGH flags → 0 |
| 9 `dqf_warn_count` | `feature_dqf_warn_count` | Count of active WARN vessel data-quality flags. / จำนวนธงคุณภาพข้อมูลเรือที่ยังใช้งานระดับ WARN | count; flags | No vessel ID → NULL; no WARN flags → 0 |
| 10 `dqf_total_count` | `feature_dqf_total_count` | Sum of active HIGH and WARN flags, excluding other severities. / ผลรวมธง HIGH และ WARN ที่ยังใช้งาน ไม่รวมระดับอื่น | count; flags | No vessel ID → NULL; neither severity → 0 |
| 11 `dqf_high_flag` | `feature_dqf_high_flag` | Whether there is at least one active HIGH flag. / มีธง HIGH ที่ยังใช้งานอย่างน้อยหนึ่งรายการหรือไม่ | flag; 1 yes/มี, 0 no/ไม่มี | No vessel ID → NULL |
| 12 `dqf_warn_flag` | `feature_dqf_warn_flag` | Whether there is at least one active WARN flag. / มีธง WARN ที่ยังใช้งานอย่างน้อยหนึ่งรายการหรือไม่ | flag; 1 yes/มี, 0 no/ไม่มี | No vessel ID → NULL |

## 3. CC

Source: primary database `notification_cc.notification_id`; `COUNT(*)` counts rows, not distinct entities ([formula](private/classes/NotificationFeatureBuilder.php#L258), [query](private/classes/NotificationFeatureBuilder.php#L673)). The builder does not establish what CC stands for; the catalog's group description conflicts with the CC-weight context, so the abbreviation is not expanded here.

| # / code | Screen label EN / TH | Proposed description EN / TH; computation | Type / values | Missing before policy |
|---|---|---|---|---|
| 13 `cc_count` | CC Count / จำนวน CC | Number of CC rows linked to the notification. / จำนวนแถว CC ที่เชื่อมกับใบแจ้ง | count; rows | No rows → 0 |
| 14 `cc_multiple_flag` | `feature_cc_multiple_flag` | Whether at least two CC rows are linked to the notification. / มีแถว CC อย่างน้อย 2 แถวหรือไม่ | flag; 1 yes/มี, 0 no/ไม่มี | No rows → 0 |

## 4. Species — ชนิดสัตว์น้ำ

Source: primary database `notification_species.notification_id`; `COUNT(*)` counts rows rather than distinct `species_id` values ([formula](private/classes/NotificationFeatureBuilder.php#L264), [query](private/classes/NotificationFeatureBuilder.php#L673)).

| # / code | Screen label EN / TH | Proposed description EN / TH; computation | Type / values | Missing before policy |
|---|---|---|---|---|
| 15 `species_count` | Species Count / จำนวนชนิดสัตว์น้ำ | Number of species rows linked to the notification. / จำนวนแถวชนิดสัตว์น้ำที่เชื่อมกับใบแจ้ง | count; rows | No rows → 0 |
| 16 `species_multiple_flag` | `feature_species_multiple_flag` | Whether there are at least three species rows. / มีแถวชนิดสัตว์น้ำอย่างน้อย 3 แถวหรือไม่ | flag; 1 yes/มี, 0 no/ไม่มี | No rows → 0; existing help says more than one, code requires at least three |
| 17 `species_missing_flag` | `feature_species_missing_flag` | Whether the notification has no species rows. / ไม่มีแถวชนิดสัตว์น้ำในใบแจ้งหรือไม่ | flag; 1 no rows/ไม่มี, 0 has rows/มี | No rows → 1 |

## 5. Preliminary Weight — น้ำหนักเบื้องต้น

Source: primary database `notification_preliminary_weight.notification_id`, `assessment_date`, `estimated_weight_kg`, `excess_weight_kg`, `excess_percent`. The latest date then highest ID is selected where `assessment_date 23:59:59 <= assessment_datetime`; same-day data generally cannot qualify before the end of day ([query](private/classes/NotificationFeatureBuilder.php#L641), [formulas](private/classes/NotificationFeatureBuilder.php#L381)). The entry form calculates excess = estimated − CC and percent = excess / estimated × 100 if estimated > 0, otherwise 0; the builder reads stored values without recomputing them ([entry source](public/inspector/preliminary_weight/add.php#L287)).

| # / code | Screen label EN / TH | Proposed description EN / TH; computation | Type / values | Missing before policy |
|---|---|---|---|---|
| 18 `has_preliminary_weight` | `feature_has_preliminary_weight` | Whether an eligible preliminary-weight row exists. / มีแถวน้ำหนักเบื้องต้นที่ผ่านเงื่อนไขเวลาหรือไม่ | flag; 1 yes/มี, 0 no/ไม่มี | No eligible row → 0 |
| 19 `estimated_weight_kg` | `feature_estimated_weight_kg` | Estimated weight stored in the latest eligible row. / น้ำหนักประเมินที่บันทึกในแถวที่ผ่านเงื่อนไขล่าสุด | amount; kg/กิโลกรัม | Missing row or field → NULL |
| 20 `excess_weight_kg` | `feature_excess_weight_kg` | Stored weight difference in the latest eligible row: estimated weight minus CC weight. / ผลต่างน้ำหนักที่เก็บไว้ในแถวล่าสุด: น้ำหนักประเมินลบน้ำหนัก CC | amount; kg/กิโลกรัม; may be negative | Missing row or field → NULL; excluded from dataset |
| 21 `excess_percent` | `feature_excess_percent` | Stored weight difference as a percentage of estimated weight. / ร้อยละผลต่างที่เก็บไว้เทียบกับน้ำหนักประเมิน | percentage; percentage points/จุดร้อยละ; may be negative | Missing row or field → NULL; excluded |
| 22 `weight_excess_over_5_flag` | `feature_weight_excess_over_5_flag` | Whether stored excess percentage is strictly greater than 5. / ร้อยละผลต่างที่เก็บไว้มากกว่า 5 อย่างเคร่งครัดหรือไม่ | flag; 1 yes/ใช่, 0 no/ไม่ใช่ | No row → NULL; row exists but percent NULL → 0; excluded |
| 23 `weight_excess_over_10_flag` | `feature_weight_excess_over_10_flag` | Whether stored excess percentage is strictly greater than 10. / ร้อยละผลต่างที่เก็บไว้มากกว่า 10 อย่างเคร่งครัดหรือไม่ | flag; 1 yes/ใช่, 0 no/ไม่ใช่ | No row → NULL; row exists but percent NULL → 0; excluded |

## 6. Port — ท่าเรือ

Source: primary database `notification_port.notification_id`; `COUNT(*)` counts rows, not distinct ports ([formula](private/classes/NotificationFeatureBuilder.php#L282), [query](private/classes/NotificationFeatureBuilder.php#L673)).

| # / code | Screen label EN / TH | Proposed description EN / TH; computation | Type / values | Missing before policy |
|---|---|---|---|---|
| 24 `declared_port_count` | `feature_declared_port_count` | Number of declared port rows on the notification. / จำนวนแถวท่าเรือที่ประกาศในใบแจ้ง | count; rows | No rows → 0 |
| 25 `multiple_port_flag` | `feature_multiple_port_flag` | Whether there are at least two declared port rows. / มีแถวท่าเรือที่ประกาศอย่างน้อย 2 แถวหรือไม่ | flag; 1 yes/มี, 0 no/ไม่มี | No rows → 0 |

## 7. Importer — ผู้นำเข้า

Source: primary database `notification_preliminary_weight.notification_id`, `notification_preliminary_weight_importers.notification_preliminary_weight_id`, `person_id`. Distinct person IDs across all weight rows linked to the notification are counted, without the preliminary-weight cutoff above ([query](private/classes/NotificationFeatureBuilder.php#L689), [formulas](private/classes/NotificationFeatureBuilder.php#L288)).

| # / code | Screen label EN / TH | Proposed description EN / TH; computation | Type / values | Missing before policy |
|---|---|---|---|---|
| 26 `importer_count` | `feature_importer_count` | Number of distinct importer IDs linked to the notification's weight rows. / จำนวนรหัสผู้นำเข้าที่ไม่ซ้ำซึ่งเชื่อมกับน้ำหนักของใบแจ้ง | count; IDs/ราย | No linked data → 0 |
| 27 `multiple_importer_flag` | `feature_multiple_importer_flag` | Whether at least two distinct importer IDs are linked. / มีรหัสผู้นำเข้าที่ไม่ซ้ำอย่างน้อย 2 รายหรือไม่ | flag; 1 yes/มี, 0 no/ไม่มี | No linked data → 0 |

## 8. Historical Behaviour — พฤติกรรมย้อนหลัง

For 28–33, primary database PPS sources are `pps_vessel_mapping.vessel_id`, `source_vessel_name`, `source_registration_no`, `confidence_score`, `match_method` joined to `pps_port_calls.vessel_name`, `vessel_registration_no`. The event date is the first non-NULL of `arep_date`, `berth_date`, `unloading_start_date`, `unloading_end_date`; each `pps_port_calls.id` is counted before the notification date, excluding that date. Mapping must have confidence 100 and method other than `UNMATCHED` (NULL allowed) ([service](private/classes/HistoricalVesselFeatureService.php#L101), [mapping](private/classes/HistoricalVesselFeatureService.php#L284), [query](private/classes/HistoricalVesselFeatureService.php#L316)).

For 34–38, primary database `notifications.vessel_master_id`, `notification_date`, `notification_time` identifies prior vessel notifications; the current notification is excluded and blank times default to midnight. Other fields are listed per row ([derived](private/classes/NotificationFeatureBuilder.php#L461), [history](private/classes/HistoricalVesselFeatureService.php#L250)). Missing vessel/date or unavailable service yields NULL; no-history cases are specified below.

| # / code | Screen label EN / TH | Proposed description EN / TH; computation | Type / values | Missing before policy |
|---|---|---|---|---|
| 28 `is_first_entry` | First Entry Flag / ตัวบ่งชี้การเข้าเทียบท่าครั้งแรก | Whether the strictly mapped vessel has no PPS port call before the notification date. / ไม่มี PPS port call ก่อนวันใบแจ้งสำหรับเรือที่จับคู่แบบ strict หรือไม่ | flag; 1 no prior call/ไม่มี, 0 has prior call/มี | No strict mapping → NULL; no history → 1; not proof of first entry outside PPS |
| 29 `previous_entry_count` | `feature_previous_entry_count` | Number of PPS port calls before the notification date. / จำนวน PPS port call ก่อนวันใบแจ้ง | count; calls | No strict mapping → NULL; no history → 0 |
| 30 `entry_count_7d` | `feature_entry_count_7d` | Number of PPS port calls in the seven days before the notification date. / จำนวน PPS port call ในช่วง 7 วันก่อนวันใบแจ้ง | count; calls; start included, notification date excluded | No strict mapping → NULL; no history → 0 |
| 31 `entry_count_30d` | `feature_entry_count_30d` | Number of PPS port calls in the 30 days before the notification date. / จำนวน PPS port call ในช่วง 30 วันก่อนวันใบแจ้ง | count; calls; start included, notification date excluded | No strict mapping → NULL; no history → 0 |
| 32 `entry_count_90d` | `feature_entry_count_90d` | Number of PPS port calls in the 90 days before the notification date. / จำนวน PPS port call ในช่วง 90 วันก่อนวันใบแจ้ง | count; calls; start included, notification date excluded | No strict mapping → NULL; no history → 0 |
| 33 `days_since_previous_entry` | `feature_days_since_previous_entry` | Days from the latest PPS port call before the notification date to that date. / จำนวนวันจาก PPS port call ล่าสุดก่อนวันใบแจ้งถึงวันใบแจ้ง | days; `DATEDIFF` | No strict mapping or prior event date → NULL |
| 34 `last_port_of_entry` | Last Port of Entry / ท่าเรือล่าสุดก่อนหน้า | Port ID of the latest previous notification, preferring control over declared port and then the highest row ID. / รหัสท่าของใบแจ้งก่อนหน้าล่าสุด โดยเลือก control ก่อนท่าที่แจ้งและ ID แถวมากสุด | categorical; port ID/รหัสท่า; `transhipment_controls.port_id`, `notification_port.port_id` | No prior notification or no port in it → NULL; older notifications are not searched |
| 35 `annual_species_diversity` | Annual Species Diversity / ความหลากหลายชนิดสัตว์น้ำรายปี | Number of distinct species IDs in the vessel's notifications during the 12 months before the current notification date. / จำนวน species ID ไม่ซ้ำของเรือในใบแจ้ง 12 เดือนก่อนวันใบแจ้งปัจจุบัน | count; IDs/ชนิด; `notification_species.species_id`; start included, notification date excluded | Missing vessel/date → NULL; no matching species → 0 |
| 36 `historical_port_mismatch_count` | `feature_historical_port_mismatch_count` | Count of previous notifications with ports on both sides whose declared and control port counts or ID sets differ. / จำนวนใบแจ้งก่อนหน้าที่ท่าแจ้งและท่า control มีทั้งสองด้านแต่จำนวนหรือชุด ID ไม่ตรงกัน | count; notifications; distinct `notification_port.port_id`, `transhipment_controls.port_id` | Missing vessel/date → NULL; no comparable notifications → 0 ([formula](private/classes/HistoricalVesselFeatureService.php#L389)) |
| 37 `historical_port_mismatch_rate` | `feature_historical_port_mismatch_rate` | Port-mismatch notification count divided by notifications with ports on both sides. / จำนวนใบแจ้งท่าไม่ตรงหารด้วยจำนวนใบแจ้งที่มีท่าทั้งสองด้าน | catalog percentage, actual fraction 0–1, not multiplied by 100 | No comparable notifications → NULL ([formula](private/classes/HistoricalVesselFeatureService.php#L69)) |
| 38 `historical_weight_mismatch_rate` | `feature_historical_weight_mismatch_rate` | Fraction of prior notifications with actual weight and stored percent whose absolute percent exceeds 5. / สัดส่วนใบแจ้งก่อนหน้าที่มี actual weight และ percent และมีค่าสัมบูรณ์ percent มากกว่า 5 | catalog percentage, actual fraction 0–1; `notification_preliminary_weight.excess_percent` from highest ID and `transhipment_controls.actual_weight_kg` | No comparable notifications → NULL; does not recompute the difference from actual weight ([formula](private/classes/HistoricalVesselFeatureService.php#L446)) |

## 9. Supply Chain Behaviour — พฤติกรรมห่วงโซ่อุปทาน

Primary database sources: previous `notifications` of the same vessel before the current timestamp; importer IDs from `notification_preliminary_weight` joined to `notification_preliminary_weight_importers.person_id`, port IDs from `notification_port.port_id`, both distinct. Pairs are all importer–port combinations within a notification, not necessarily independently recorded pair relationships ([history](private/classes/HistoricalVesselFeatureService.php#L250), [aggregates](private/classes/HistoricalVesselFeatureService.php#L847), [pairs](private/classes/HistoricalVesselFeatureService.php#L1189), [metrics](private/classes/HistoricalVesselFeatureService.php#L927)). Missing vessel/date or unavailable service yields NULL; strict PPS mapping is not required.

| # / code | Screen label EN / TH | Proposed description EN / TH; computation | Type / values | Missing before policy |
|---|---|---|---|---|
| 39 `historical_importer_count` | `feature_historical_importer_count` | Number of distinct importer IDs in previous notifications. / จำนวนรหัสผู้นำเข้าไม่ซ้ำในใบแจ้งก่อนหน้า | count; IDs/ราย | No previous notification with importer → NULL, not 0 |
| 40 `historical_port_count` | `feature_historical_port_count` | Number of distinct port IDs in previous notifications. / จำนวนรหัสท่าไม่ซ้ำในใบแจ้งก่อนหน้า | count; IDs/ท่า | No previous notification with port → NULL, not 0 |
| 41 `historical_importer_port_pair_count` | `feature_historical_importer_port_pair_count` | Number of distinct importer–port combinations formed from previous notifications. / จำนวนคู่ผู้นำเข้า–ท่าไม่ซ้ำที่สร้างจากใบแจ้งก่อนหน้า | count; pairs/คู่ | No previous notification with both sides → NULL |
| 42 `primary_importer_share` | `feature_primary_importer_share` | Notifications containing the most frequent importer divided by notifications with an importer. / จำนวนใบแจ้งที่มีผู้นำเข้าที่ปรากฏบ่อยที่สุดหารด้วยจำนวนใบแจ้งที่มีผู้นำเข้า | catalog percentage, actual fraction 0–1; a notification may have several importers | No history or tied leaders → NULL |
| 43 `primary_port_share` | `feature_primary_port_share` | Notifications containing the most frequent port divided by notifications with a port. / จำนวนใบแจ้งที่มีท่าที่ปรากฏบ่อยที่สุดหารด้วยจำนวนใบแจ้งที่มีท่า | catalog percentage, actual fraction 0–1; a notification may have several ports | No history or tied leaders → NULL |

## 10. Compliance — การปฏิบัติตามข้อกำหนด

Source: primary database `vessel_compliance_records.vessel_master_id`, `record_status`, `record_date`, `record_group`, `verification_status`, and the flags named in each row. Only the same vessel's `record_status='ACTIVE'` and `record_date < notification date` are included. Month windows start at `DATE_SUB(notification date, INTERVAL N MONTH)`, inclusive; notification date is excluded. Rows are counted, not necessarily independently proven events ([query and formulas](private/classes/NotificationFeatureBuilder.php#L567)). Missing vessel ID or cutoff yields NULL; with vessel/date but no matching records, counts are 0 and days is NULL.

| # / code | Screen label EN / TH | Proposed description EN / TH; computation | Type / values | Missing before policy |
|---|---|---|---|---|
| 44 `compliance_total_before_notification` | `feature_compliance_total_before_notification` | Number of active compliance records of all groups before the notification date. / จำนวนบันทึก compliance ที่ active ก่อนวันใบแจ้งทุกประเภท | count; rows | No vessel/date → NULL; no rows → 0 |
| 45 `legal_violation_count_12m` | `feature_legal_violation_count_12m` | Number of LEGAL_VIOLATION records in the 12 months before the notification date. / จำนวนบันทึกกลุ่ม LEGAL_VIOLATION ใน 12 เดือนก่อนวันใบแจ้ง | count; rows | No vessel/date → NULL; no rows → 0 |
| 46 `legal_violation_count_24m` | `feature_legal_violation_count_24m` | Number of LEGAL_VIOLATION records in the 24 months before the notification date. / จำนวนบันทึกกลุ่ม LEGAL_VIOLATION ใน 24 เดือนก่อนวันใบแจ้ง | count; rows | No vessel/date → NULL; no rows → 0 |
| 47 `administrative_action_count_12m` | `feature_administrative_action_count_12m` | Number of ADMINISTRATIVE_ACTION records in the 12 months before the notification date. / จำนวนบันทึกกลุ่ม ADMINISTRATIVE_ACTION ใน 12 เดือนก่อนวันใบแจ้ง | count; rows | No vessel/date → NULL; no rows → 0 |
| 48 `abnormal_event_count_6m` | `feature_abnormal_event_count_6m` | Number of ABNORMAL_EVENT records in the six months before the notification date. / จำนวนบันทึกกลุ่ม ABNORMAL_EVENT ใน 6 เดือนก่อนวันใบแจ้ง | count; rows | No vessel/date → NULL; no rows → 0 |
| 49 `abnormal_event_count_12m` | `feature_abnormal_event_count_12m` | Number of ABNORMAL_EVENT records in the 12 months before the notification date. / จำนวนบันทึกกลุ่ม ABNORMAL_EVENT ใน 12 เดือนก่อนวันใบแจ้ง | count; rows | No vessel/date → NULL; no rows → 0 |
| 50 `rejected_count_12m` | Rejected Count (12M) / จำนวนรายการถูกปฏิเสธ (12 เดือน) | Number of records with verification_status REJECTED in the 12 months before the notification date. / จำนวนบันทึกที่ verification_status เป็น REJECTED ใน 12 เดือนก่อนวันใบแจ้ง | count; rows | No vessel/date → NULL; no rows → 0; not restricted to any record_group |
| 51 `port_entry_denied_count_24m` | `feature_port_entry_denied_count_24m` | Number of records with port_entry_denied_flag equal to 1 in the 24 months before the notification date. / จำนวนบันทึกที่ port_entry_denied_flag เป็น 1 ใน 24 เดือนก่อนวันใบแจ้ง | count; rows | No vessel/date → NULL; no rows → 0 |
| 52 `inspection_refused_count_12m` | `feature_inspection_refused_count_12m` | Number of records with inspection_refused_flag equal to 1 in the 12 months before the notification date. / จำนวนบันทึกที่ inspection_refused_flag เป็น 1 ใน 12 เดือนก่อนวันใบแจ้ง | count; rows | No vessel/date → NULL; no rows → 0 |
| 53 `license_revoked_count_24m` | `feature_license_revoked_count_24m` | Number of records with license_revoked_flag equal to 1 in the 24 months before the notification date. / จำนวนบันทึกที่ license_revoked_flag เป็น 1 ใน 24 เดือนก่อนวันใบแจ้ง | count; rows | No vessel/date → NULL; no rows → 0 |
| 54 `vessel_detained_count_24m` | `feature_vessel_detained_count_24m` | Number of records with vessel_detained_flag equal to 1 in the 24 months before the notification date. / จำนวนบันทึกที่ vessel_detained_flag เป็น 1 ใน 24 เดือนก่อนวันใบแจ้ง | count; rows | No vessel/date → NULL; no rows → 0 |
| 55 `days_since_last_compliance` | `feature_days_since_last_compliance` | Days from the latest compliance record date before the notification to the notification date. / จำนวนวันจากวันที่บันทึก compliance ล่าสุดก่อนใบแจ้งถึงวันใบแจ้ง | days; `DATEDIFF` of `MAX(record_date)` | Missing vessel/date or no earlier record → NULL |
