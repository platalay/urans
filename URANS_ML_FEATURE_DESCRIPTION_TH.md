# คุณลักษณะ Machine Learning Workflow — ภาษาไทย

เอกสารนี้ตรวจจาก Source Code ไม่ได้ตรวจข้อมูลจริง รันหน้าเว็บ หรือฝึกโมเดลใหม่ ทุกแถวด้านล่างเรียงตามทะเบียนและหน้า `train.php` โดยข้อความไทยและอังกฤษในคอลัมน์คำอธิบายเป็น **ข้อเสนอสำหรับหน้าจอ** ไม่ใช่ข้อความที่ติดตั้งแล้ว

## จำนวนและข้อจำกัด

- ทะเบียนมี **55 รายการ 10 กลุ่ม**; builder รองรับทั้ง 55 และหน้าสร้างรายการจากทะเบียนที่รองรับ จึงแสดงทั้งหมด 55 ตามโค้ด ([ทะเบียน](private/config/ml_feature_groups.php#L3), [builder](private/classes/NotificationFeatureBuilder.php#L23), [หน้า](public/admin/models/train.php#L60)).
- ทั้ง 55 เลือกได้ตามโค้ดปัจจุบัน: UI ปิด checkbox เมื่อมี `unavailable_reason` แต่ข้อมูลที่หน้าเตรียมส่งให้ JavaScript ไม่ส่งฟิลด์นั้น และทะเบียนปัจจุบันไม่มีฟิลด์ดังกล่าว; ค่าเริ่มต้นเลือกทั้งหมดเมื่อไม่มีรายการที่บันทึกใน localStorage มิฉะนั้นคืนค่าที่บันทึกไว้ ([หน้า](public/admin/models/train.php#L70), [checkbox](public/admin/models/train.php#L877), [ค่าเริ่มต้น](public/admin/models/train.php#L1082)). จำนวนเลือกจริงจึงขึ้นกับผู้ใช้และ localStorage
- เมื่อสร้าง dataset ระบบตรวจรายการที่เลือกแล้ว **ตัด 4 รายการ** `excess_weight_kg`, `excess_percent`, `weight_excess_over_5_flag`, `weight_excess_over_10_flag` เนื่องจาก label leakage และแจ้ง warning ดังนั้นเลือกครบ 55 จะเหลือ 51 รายการใน dataset; หากเลือกบางรายการ จำนวนย่อมต่างไป และถ้าเหลือศูนย์จะเกิดข้อผิดพลาด ไม่ใช่ 51 เสมอ ([builder](private/classes/NotificationFeatureBuilder.php#L33), [package](private/classes/MLDatasetPackageService.php#L1511), [warning](private/classes/MLDatasetPackageService.php#L133)).
- Python ทั้ง Decision Tree และ Random Forest กำหนด raw features จากคอลัมน์ CSV หลังตัด label, metadata และ leakage เพิ่มเติม; เลือกชนิดตาม dtype ใน pandas ไม่ใช่ชนิดในทะเบียน โดยเติม median สำหรับ numeric และ `UNKNOWN` แล้ว one-hot สำหรับ categorical จำนวนคอลัมน์หลังแปลงขึ้นกับข้อมูลและชนิดที่อ่านได้ ([Decision Tree](private/python/decision_tree_training.py#L227), [Random Forest](private/python/random_forest_training.py#L245), [preprocessing](private/python/decision_tree_training.py#L334)). **จำนวนที่ใช้จริงใน run ใดและจำนวนหลังแปลงยังไม่ยืนยัน** เพราะไม่ได้ตรวจ artifact ของ run หรือฝึกใหม่ ชนิด `categorical` ในทะเบียนจึงไม่ได้รับประกันว่าจะเข้า one-hot เช่น ID ท่าอาจถูกอ่านเป็นตัวเลข
- ชื่อบนหน้าจอแสดง `t('admin', label_key)`; ถ้าไม่มีคำแปลจะแสดง key ตรง ๆ ([หน้า](public/admin/models/train.php#L78), [fallback](private/helpers/language.php#L7)). ในตาราง `feature_<code>` หมายถึง key ที่ปรากฏจริงทั้งสองภาษา ไม่ใช่ชื่อแปล; แถวที่มีคำแปลระบุไทย / อังกฤษ ข้อความ help เดิมเป็นภาษาไทยจากทะเบียนและ description ปัจจุบันเป็นข้อความทั่วไปตามชนิด ไม่ใช่คำอธิบายที่เสนอ

## วิธีอ่านร่วมทุกแถว

- ชื่อใน backtick คือชื่อ Feature ใน Source Code; หน้าจอยังแสดง code ใต้ชื่อด้วย ลำดับและกลุ่มตามหน้า
- ข้อความ TH / EN ของแต่ละแถวระบุความหมาย วัตถุประสงค์ และเงื่อนไขการคำนวณ เป็นคำอธิบายเสนอที่มีความหมายสอดคล้องกัน; แหล่งตาราง/ฟิลด์และบรรทัดอยู่ในหัวข้อกลุ่มและแถว
- ความเกี่ยวข้องกับความเสี่ยง **ทุกแถว**: เป็นข้อมูลบริบทที่อาจเลือกเป็นอินพุตสำหรับเรียนรู้ label ความเสี่ยง LOW/MEDIUM/HIGH; 4 รายการ leakage ข้างต้นถูกตัด ไม่เข้า dataset ปัจจุบัน ไม่มีหลักฐานในเอกสารนี้ว่าค่าใดทำให้ความเสี่ยงเพิ่มหรือลด หรือเป็นเหตุของความเสี่ยง ([training](private/python/decision_tree_training.py#L254)).
- `count` = จำนวนเต็ม, `flag` = จำนวนเต็ม 0/1, `amount` = ตัวเลขน้ำหนัก, `percentage` = ตัวเลข โดยหน่วยระบุในแถว, `days` = จำนวนวัน, `categorical` = ค่าหมวดหมู่; ชนิดเหล่านี้คือชนิดในทะเบียน ไม่รับประกัน dtype ที่ Python อนุมาน
- `NULL` หมายถึงไม่มีค่าก่อน policy; เมื่อไม่พบใบแจ้ง builder ไม่สร้างค่าของทุก feature และบันทึก warning ([builder](private/classes/NotificationFeatureBuilder.php#L89)). ใน package `KEEP_NULL` คง NULL; `ZERO_FOR_COUNT_FLAG` แทน NULL เฉพาะ count/flag ด้วย 0; `DROP_INCOMPLETE_ROW` คืน NULL ในการแทนค่า โดยการตัดแถวจริงพิจารณา required/completeness/label ไม่ได้มีเงื่อนไขตัดทุกแถวที่มี NULL โดยตรง ([policy](private/classes/MLDatasetPackageService.php#L2297), [exclusion](private/classes/MLDatasetPackageService.php#L830)). ค่า NULL ที่เหลือใน Python ถูกจัดการตาม dtype ข้างต้น; ค่า 0 จากการไม่พบรายการไม่เหมือน NULL

## 1. บริบทใบแจ้งเข้าเทียบท่า — Port Entry Notification Context

แหล่ง: ฐานข้อมูลหลัก `notifications.activity_type`, `notification_date`, `notification_time`, `vessel_master_id`; เวลา assessment ใช้วันที่และเวลา โดยเวลาเปล่าแทน `00:00:00` เฉพาะ timestamp แต่ feature ชั่วโมงอ่านเวลาเดิมโดยตรง ([query](private/classes/NotificationFeatureBuilder.php#L191), [สูตร](private/classes/NotificationFeatureBuilder.php#L228), [แปลงวันเวลา](private/classes/NotificationFeatureBuilder.php#L713)). ทุก feature ในกลุ่มถูกกำหนด required/completeness ([ทะเบียน](private/config/ml_feature_groups.php#L8)).

| # / code | ชื่อหน้าจอ TH / EN | คำอธิบายเสนอ TH / EN และสูตร | ชนิด / ค่า | ไม่มีข้อมูลก่อน policy |
|---|---|---|---|---|
| 1 `activity_type` | ประเภทกิจกรรม / Activity Type | ประเภทกิจกรรมที่บันทึกในใบแจ้ง / Activity type recorded on the notification. | categorical; ข้อความ เช่น TRANSSHIPMENT, LANDING, ICE_SUPPLY | ข้อความว่างเป็น NULL |
| 2 `notification_month` | `feature_notification_month` | เดือนของวันที่ใบแจ้ง / Month of the notification date. | count; 1–12, เดือน | วันที่ว่างหรือแปลงไม่ได้เป็น NULL |
| 3 `day_of_year` | วันลำดับที่ของปี / Day of Year | ลำดับวันในปีจากวันที่ใบแจ้ง / Day number within the year from the notification date. | count; 1–365/366, วัน | วันที่ว่างหรือแปลงไม่ได้เป็น NULL |
| 4 `day_of_month` | วันของเดือน / Day of Month | วันที่ในเดือนจากวันที่ใบแจ้ง / Day of the month from the notification date. | count; 1–31, วัน | วันที่ว่างหรือแปลงไม่ได้เป็น NULL |
| 5 `notification_day_of_week` | `feature_notification_day_of_week` | วันในสัปดาห์ของวันที่ใบแจ้ง / Day of the week of the notification date. | count; 1 จันทร์/Monday–7 อาทิตย์/Sunday | วันที่ว่างหรือแปลงไม่ได้เป็น NULL |
| 6 `notification_hour` | `feature_notification_hour` | ชั่วโมงจากเวลาใบแจ้ง / Hour from the notification time. | count; 0–23, ชั่วโมง | เวลาว่างหรือแปลงไม่ได้เป็น NULL |
| 7 `has_vessel_master` | `feature_has_vessel_master` | ใบแจ้งมีรหัสเรือหลักที่ไม่ว่างหรือไม่ / Whether the notification has a nonempty vessel master ID. | flag; 1 มี/has, 0 ไม่มี/no | ID ว่างเป็น 0; ไม่ตรวจว่าแถวเรือมีอยู่จริง |

## 2. DQF

แหล่ง: ฐานข้อมูลหลัก `vessel_dqf_flag.vessel_id`, `is_active`, `severity` เชื่อมด้วย `notifications.vessel_master_id`; นับเฉพาะ `is_active=1` ณ เวลาดึงข้อมูล ไม่พบตัวกรองวันที่ย้อนหลัง ([สูตรและ query](private/classes/NotificationFeatureBuilder.php#L331)).

| # / code | ชื่อหน้าจอ TH / EN | คำอธิบายเสนอ TH / EN และสูตร | ชนิด / ค่า | ไม่มีข้อมูลก่อน policy |
|---|---|---|---|---|
| 8 `dqf_high_count` | `feature_dqf_high_count` | จำนวนธงคุณภาพข้อมูลเรือที่ยังใช้งานระดับ HIGH / Count of active HIGH vessel data-quality flags. | count; รายการ | ไม่มี vessel ID เป็น NULL; ไม่มีธงระดับนี้เป็น 0 |
| 9 `dqf_warn_count` | `feature_dqf_warn_count` | จำนวนธงคุณภาพข้อมูลเรือที่ยังใช้งานระดับ WARN / Count of active WARN vessel data-quality flags. | count; รายการ | ไม่มี vessel ID เป็น NULL; ไม่มีธงระดับนี้เป็น 0 |
| 10 `dqf_total_count` | `feature_dqf_total_count` | ผลรวมธง HIGH และ WARN ที่ยังใช้งาน ไม่รวมระดับอื่น / Sum of active HIGH and WARN flags, excluding other severities. | count; รายการ | ไม่มี vessel ID เป็น NULL; ไม่มีสองระดับนี้เป็น 0 |
| 11 `dqf_high_flag` | `feature_dqf_high_flag` | มีธง HIGH ที่ยังใช้งานอย่างน้อยหนึ่งรายการหรือไม่ / Whether there is at least one active HIGH flag. | flag; 1 มี/yes, 0 ไม่มี/no | ไม่มี vessel ID เป็น NULL |
| 12 `dqf_warn_flag` | `feature_dqf_warn_flag` | มีธง WARN ที่ยังใช้งานอย่างน้อยหนึ่งรายการหรือไม่ / Whether there is at least one active WARN flag. | flag; 1 มี/yes, 0 ไม่มี/no | ไม่มี vessel ID เป็น NULL |

## 3. CC

แหล่ง: ฐานข้อมูลหลัก `notification_cc.notification_id`; `COUNT(*)` นับแถว ไม่ใช่ distinct ([สูตร](private/classes/NotificationFeatureBuilder.php#L258), [query](private/classes/NotificationFeatureBuilder.php#L673)). ความหมายของตัวย่อ CC ไม่สามารถยืนยันได้จาก builder; คำบรรยายกลุ่มในทะเบียนขัดกับบริบทน้ำหนัก CC จึงไม่ขยายความโดยคาดเดา

| # / code | ชื่อหน้าจอ TH / EN | คำอธิบายเสนอ TH / EN และสูตร | ชนิด / ค่า | ไม่มีข้อมูลก่อน policy |
|---|---|---|---|---|
| 13 `cc_count` | จำนวน CC / CC Count | จำนวนแถว CC ที่เชื่อมกับใบแจ้ง / Number of CC rows linked to the notification. | count; แถว | ไม่มีแถวเป็น 0 |
| 14 `cc_multiple_flag` | `feature_cc_multiple_flag` | มีแถว CC อย่างน้อย 2 แถวหรือไม่ / Whether at least two CC rows are linked to the notification. | flag; 1 มี/yes, 0 ไม่มี/no | ไม่มีแถวเป็น 0 |

## 4. ชนิดสัตว์น้ำ — Species

แหล่ง: ฐานข้อมูลหลัก `notification_species.notification_id`; นับ `COUNT(*)` ไม่ใช่จำนวน `species_id` ที่ไม่ซ้ำ ([สูตร](private/classes/NotificationFeatureBuilder.php#L264), [query](private/classes/NotificationFeatureBuilder.php#L673)).

| # / code | ชื่อหน้าจอ TH / EN | คำอธิบายเสนอ TH / EN และสูตร | ชนิด / ค่า | ไม่มีข้อมูลก่อน policy |
|---|---|---|---|---|
| 15 `species_count` | จำนวนชนิดสัตว์น้ำ / Species Count | จำนวนแถวชนิดสัตว์น้ำที่เชื่อมกับใบแจ้ง / Number of species rows linked to the notification. | count; แถว | ไม่มีแถวเป็น 0 |
| 16 `species_multiple_flag` | `feature_species_multiple_flag` | มีแถวชนิดสัตว์น้ำอย่างน้อย 3 แถวหรือไม่ / Whether there are at least three species rows. | flag; 1 มี/yes, 0 ไม่มี/no | ไม่มีแถวเป็น 0; help เดิมบอกมากกว่า 1 แต่โค้ดใช้ตั้งแต่ 3 |
| 17 `species_missing_flag` | `feature_species_missing_flag` | ไม่มีแถวชนิดสัตว์น้ำในใบแจ้งหรือไม่ / Whether the notification has no species rows. | flag; 1 ไม่มี/no rows, 0 มี/has rows | ไม่มีแถวเป็น 1 |

## 5. น้ำหนักเบื้องต้น — Preliminary Weight

แหล่ง: ฐานข้อมูลหลัก `notification_preliminary_weight.notification_id`, `assessment_date`, `estimated_weight_kg`, `excess_weight_kg`, `excess_percent` เลือกวันที่ล่าสุดและ ID สูงสุดที่ `assessment_date 23:59:59 <= assessment_datetime` ดังนั้นข้อมูลวันเดียวกันโดยทั่วไปยังไม่ผ่านก่อนสิ้นวัน ([query](private/classes/NotificationFeatureBuilder.php#L641), [สูตร](private/classes/NotificationFeatureBuilder.php#L381)). หน้าบันทึกคำนวณ excess = estimated − CC และ excess percent = excess / estimated × 100 หาก estimated > 0 มิฉะนั้น 0; builder อ่านค่าที่เก็บ ไม่คำนวณซ้ำ ([แหล่งบันทึก](public/inspector/preliminary_weight/add.php#L287)).

| # / code | ชื่อหน้าจอ TH / EN | คำอธิบายเสนอ TH / EN และสูตร | ชนิด / ค่า | ไม่มีข้อมูลก่อน policy |
|---|---|---|---|---|
| 18 `has_preliminary_weight` | `feature_has_preliminary_weight` | มีแถวน้ำหนักเบื้องต้นที่ผ่านเงื่อนไขเวลาหรือไม่ / Whether an eligible preliminary-weight row exists. | flag; 1 มี/yes, 0 ไม่มี/no | ไม่มีแถวที่ผ่านเงื่อนไขเป็น 0 |
| 19 `estimated_weight_kg` | `feature_estimated_weight_kg` | น้ำหนักประเมินที่บันทึกในแถวที่ผ่านเงื่อนไขล่าสุด / Estimated weight stored in the latest eligible row. | amount; กิโลกรัม/kg | ไม่มีแถวหรือฟิลด์เป็น NULL |
| 20 `excess_weight_kg` | `feature_excess_weight_kg` | ผลต่างน้ำหนักที่เก็บไว้ในแถวล่าสุด: น้ำหนักประเมินลบน้ำหนัก CC / Stored weight difference in the latest eligible row: estimated weight minus CC weight. | amount; กิโลกรัม/kg; อาจติดลบ | ไม่มีแถวหรือฟิลด์เป็น NULL; ถูกตัดจาก dataset |
| 21 `excess_percent` | `feature_excess_percent` | ร้อยละผลต่างที่เก็บไว้เทียบกับน้ำหนักประเมิน / Stored weight difference as a percentage of estimated weight. | percentage; จุดร้อยละ/percentage points; อาจติดลบ | ไม่มีแถวหรือฟิลด์เป็น NULL; ถูกตัดจาก dataset |
| 22 `weight_excess_over_5_flag` | `feature_weight_excess_over_5_flag` | ร้อยละผลต่างที่เก็บไว้มากกว่า 5 อย่างเคร่งครัดหรือไม่ / Whether stored excess percentage is strictly greater than 5. | flag; 1 ใช่/yes, 0 ไม่ใช่/no | ไม่มีแถวเป็น NULL; มีแถวแต่ percent NULL เป็น 0; ถูกตัด |
| 23 `weight_excess_over_10_flag` | `feature_weight_excess_over_10_flag` | ร้อยละผลต่างที่เก็บไว้มากกว่า 10 อย่างเคร่งครัดหรือไม่ / Whether stored excess percentage is strictly greater than 10. | flag; 1 ใช่/yes, 0 ไม่ใช่/no | ไม่มีแถวเป็น NULL; มีแถวแต่ percent NULL เป็น 0; ถูกตัด |

## 6. ท่าเรือ — Port

แหล่ง: ฐานข้อมูลหลัก `notification_port.notification_id`; `COUNT(*)` นับแถว ไม่ใช่ท่าไม่ซ้ำ ([สูตร](private/classes/NotificationFeatureBuilder.php#L282), [query](private/classes/NotificationFeatureBuilder.php#L673)).

| # / code | ชื่อหน้าจอ TH / EN | คำอธิบายเสนอ TH / EN และสูตร | ชนิด / ค่า | ไม่มีข้อมูลก่อน policy |
|---|---|---|---|---|
| 24 `declared_port_count` | `feature_declared_port_count` | จำนวนแถวท่าเรือที่ประกาศในใบแจ้ง / Number of declared port rows on the notification. | count; แถว | ไม่มีแถวเป็น 0 |
| 25 `multiple_port_flag` | `feature_multiple_port_flag` | มีแถวท่าเรือที่ประกาศอย่างน้อย 2 แถวหรือไม่ / Whether there are at least two declared port rows. | flag; 1 มี/yes, 0 ไม่มี/no | ไม่มีแถวเป็น 0 |

## 7. ผู้นำเข้า — Importer

แหล่ง: ฐานข้อมูลหลัก `notification_preliminary_weight.notification_id`, `notification_preliminary_weight_importers.notification_preliminary_weight_id`, `person_id`; นับ person ID ไม่ซ้ำจากทุกแถวน้ำหนักที่เชื่อมใบแจ้ง ไม่ใช้ cutoff ของแถวน้ำหนักข้างต้น ([query](private/classes/NotificationFeatureBuilder.php#L689), [สูตร](private/classes/NotificationFeatureBuilder.php#L288)).

| # / code | ชื่อหน้าจอ TH / EN | คำอธิบายเสนอ TH / EN และสูตร | ชนิด / ค่า | ไม่มีข้อมูลก่อน policy |
|---|---|---|---|---|
| 26 `importer_count` | `feature_importer_count` | จำนวนรหัสผู้นำเข้าที่ไม่ซ้ำซึ่งเชื่อมกับน้ำหนักของใบแจ้ง / Number of distinct importer IDs linked to the notification's weight rows. | count; ราย/IDs | ไม่มีข้อมูลเชื่อมเป็น 0 |
| 27 `multiple_importer_flag` | `feature_multiple_importer_flag` | มีรหัสผู้นำเข้าที่ไม่ซ้ำอย่างน้อย 2 รายหรือไม่ / Whether at least two distinct importer IDs are linked. | flag; 1 มี/yes, 0 ไม่มี/no | ไม่มีข้อมูลเชื่อมเป็น 0 |

## 8. พฤติกรรมย้อนหลัง — Historical Behaviour

แหล่ง PPS สำหรับรายการ 28–33: ฐานข้อมูลหลัก `pps_vessel_mapping.vessel_id`, `source_vessel_name`, `source_registration_no`, `confidence_score`, `match_method`; เชื่อม `pps_port_calls.vessel_name`, `vessel_registration_no` และเลือกวันแรกที่ไม่ NULL ตามลำดับ `arep_date`, `berth_date`, `unloading_start_date`, `unloading_end_date` นับแต่ละ `pps_port_calls.id` ก่อนวันใบแจ้ง ไม่รวมวันเดียวกัน; ต้อง mapping confidence 100 และ method ไม่ใช่ `UNMATCHED` (NULL ยอมรับ) ([service](private/classes/HistoricalVesselFeatureService.php#L101), [mapping](private/classes/HistoricalVesselFeatureService.php#L284), [query](private/classes/HistoricalVesselFeatureService.php#L316)).

รายการ 34–38 ใช้ฐานข้อมูลหลัก `notifications.vessel_master_id`, `notification_date`, `notification_time`; ประวัติก่อนเวลาปัจจุบัน ไม่รวมใบแจ้งปัจจุบัน เวลาว่างใช้เที่ยงคืน รายละเอียดฟิลด์เฉพาะอยู่แต่ละแถว ([derived](private/classes/NotificationFeatureBuilder.php#L461), [history](private/classes/HistoricalVesselFeatureService.php#L250)). ขาดเรือ/วันหรือ service ใช้งานไม่ได้ให้ NULL; กรณีไม่มีประวัติระบุในแต่ละแถว

| # / code | ชื่อหน้าจอ TH / EN | คำอธิบายเสนอ TH / EN และสูตร | ชนิด / ค่า | ไม่มีข้อมูลก่อน policy |
|---|---|---|---|---|
| 28 `is_first_entry` | ตัวบ่งชี้การเข้าเทียบท่าครั้งแรก / First Entry Flag | ไม่มี PPS port call ก่อนวันใบแจ้งสำหรับเรือที่จับคู่แบบ strict หรือไม่ / Whether the strictly mapped vessel has no PPS port call before the notification date. | flag; 1 ไม่มี/no prior call, 0 มี/has prior call | ไม่มี strict mapping เป็น NULL; ไม่มีประวัติเป็น 1 ไม่ยืนยันว่าเป็นครั้งแรกจริงนอก PPS |
| 29 `previous_entry_count` | `feature_previous_entry_count` | จำนวน PPS port call ก่อนวันใบแจ้ง / Number of PPS port calls before the notification date. | count; ครั้ง | ไม่มี strict mapping เป็น NULL; ไม่มีประวัติเป็น 0 |
| 30 `entry_count_7d` | `feature_entry_count_7d` | จำนวน PPS port call ในช่วง 7 วันก่อนวันใบแจ้ง / Number of PPS port calls in the seven days before the notification date. | count; ครั้ง; รวมวันเริ่ม ไม่รวมวันใบแจ้ง | ไม่มี strict mapping เป็น NULL; ไม่มีประวัติเป็น 0 |
| 31 `entry_count_30d` | `feature_entry_count_30d` | จำนวน PPS port call ในช่วง 30 วันก่อนวันใบแจ้ง / Number of PPS port calls in the 30 days before the notification date. | count; ครั้ง; รวมวันเริ่ม ไม่รวมวันใบแจ้ง | ไม่มี strict mapping เป็น NULL; ไม่มีประวัติเป็น 0 |
| 32 `entry_count_90d` | `feature_entry_count_90d` | จำนวน PPS port call ในช่วง 90 วันก่อนวันใบแจ้ง / Number of PPS port calls in the 90 days before the notification date. | count; ครั้ง; รวมวันเริ่ม ไม่รวมวันใบแจ้ง | ไม่มี strict mapping เป็น NULL; ไม่มีประวัติเป็น 0 |
| 33 `days_since_previous_entry` | `feature_days_since_previous_entry` | จำนวนวันจาก PPS port call ล่าสุดก่อนวันใบแจ้งถึงวันใบแจ้ง / Days from the latest PPS port call before the notification date to that date. | days; วัน, `DATEDIFF` | ไม่มี strict mapping หรือไม่มีวันที่เหตุการณ์ก่อนหน้าเป็น NULL |
| 34 `last_port_of_entry` | ท่าเรือล่าสุดก่อนหน้า / Last Port of Entry | รหัสท่าของใบแจ้งก่อนหน้าล่าสุด โดยเลือก control ก่อนท่าที่แจ้งและ ID แถวมากสุด / Port ID of the latest previous notification, preferring control over declared port and then the highest row ID. | categorical; รหัสท่า/port ID; `transhipment_controls.port_id`, `notification_port.port_id` | ไม่มีใบแจ้งก่อนหน้าหรือไม่มีท่าในใบแจ้งนั้นเป็น NULL; ไม่ค้นใบแจ้งเก่ากว่านั้น |
| 35 `annual_species_diversity` | ความหลากหลายชนิดสัตว์น้ำรายปี / Annual Species Diversity | จำนวน species ID ไม่ซ้ำของเรือในใบแจ้ง 12 เดือนก่อนวันใบแจ้งปัจจุบัน / Number of distinct species IDs in the vessel's notifications during the 12 months before the current notification date. | count; ชนิด/IDs; `notification_species.species_id`; รวมวันเริ่ม ไม่รวมวันใบแจ้ง | ไม่มีเรือ/วันเป็น NULL; ไม่มีชนิดที่ตรงเงื่อนไขเป็น 0 |
| 36 `historical_port_mismatch_count` | `feature_historical_port_mismatch_count` | จำนวนใบแจ้งก่อนหน้าที่ท่าแจ้งและท่า control มีทั้งสองด้านแต่จำนวนหรือชุด ID ไม่ตรงกัน / Count of previous notifications with ports on both sides whose declared and control port counts or ID sets differ. | count; ใบแจ้ง; `notification_port.port_id`, `transhipment_controls.port_id` แบบ distinct | ไม่มีเรือ/วันเป็น NULL; ไม่มีคู่เปรียบเทียบเป็น 0 ([สูตร](private/classes/HistoricalVesselFeatureService.php#L389)) |
| 37 `historical_port_mismatch_rate` | `feature_historical_port_mismatch_rate` | จำนวนใบแจ้งท่าไม่ตรงหารด้วยจำนวนใบแจ้งที่มีท่าทั้งสองด้าน / Port-mismatch notification count divided by notifications with ports on both sides. | percentage ในทะเบียน แต่ค่าจริงเป็นสัดส่วน 0–1 ไม่คูณ 100 | ไม่มีใบแจ้งที่เปรียบเทียบได้เป็น NULL ([สูตร](private/classes/HistoricalVesselFeatureService.php#L69)) |
| 38 `historical_weight_mismatch_rate` | `feature_historical_weight_mismatch_rate` | สัดส่วนใบแจ้งก่อนหน้าที่มี actual weight และ percent และมีค่าสัมบูรณ์ percent มากกว่า 5 / Fraction of prior notifications with actual weight and stored percent whose absolute percent exceeds 5. | percentage ในทะเบียน แต่ค่าจริงเป็นสัดส่วน 0–1; `notification_preliminary_weight.excess_percent` จาก ID สูงสุด และ `transhipment_controls.actual_weight_kg` | ไม่มีรายการเปรียบเทียบได้เป็น NULL; ไม่ได้คำนวณผลต่างจาก actual weight ใหม่ ([สูตร](private/classes/HistoricalVesselFeatureService.php#L446)) |

## 9. พฤติกรรมห่วงโซ่อุปทาน — Supply Chain Behaviour

แหล่งฐานข้อมูลหลัก: ประวัติ `notifications` ของเรือเดียวกันก่อน timestamp ปัจจุบัน; ผู้นำเข้าจาก `notification_preliminary_weight` เชื่อม `notification_preliminary_weight_importers.person_id`, ท่าจาก `notification_port.port_id` แบบ distinct. คู่หมายถึงทุก combination ของผู้นำเข้าและท่าภายในใบแจ้งเดียวกัน ไม่จำเป็นต้องมีความสัมพันธ์รายคู่ที่บันทึกจริง ([history](private/classes/HistoricalVesselFeatureService.php#L250), [aggregate](private/classes/HistoricalVesselFeatureService.php#L847), [pair](private/classes/HistoricalVesselFeatureService.php#L1189), [metrics](private/classes/HistoricalVesselFeatureService.php#L927)). ไม่มีเรือ/วันหรือ service ใช้งานไม่ได้เป็น NULL; ไม่ต้องมี strict PPS mapping

| # / code | ชื่อหน้าจอ TH / EN | คำอธิบายเสนอ TH / EN และสูตร | ชนิด / ค่า | ไม่มีข้อมูลก่อน policy |
|---|---|---|---|---|
| 39 `historical_importer_count` | `feature_historical_importer_count` | จำนวนรหัสผู้นำเข้าไม่ซ้ำในใบแจ้งก่อนหน้า / Number of distinct importer IDs in previous notifications. | count; ราย/IDs | ไม่มีใบแจ้งก่อนหน้าที่มีผู้นำเข้าเป็น NULL ไม่ใช่ 0 |
| 40 `historical_port_count` | `feature_historical_port_count` | จำนวนรหัสท่าไม่ซ้ำในใบแจ้งก่อนหน้า / Number of distinct port IDs in previous notifications. | count; ท่า/IDs | ไม่มีใบแจ้งก่อนหน้าที่มีท่าเป็น NULL ไม่ใช่ 0 |
| 41 `historical_importer_port_pair_count` | `feature_historical_importer_port_pair_count` | จำนวนคู่ผู้นำเข้า–ท่าไม่ซ้ำที่สร้างจากใบแจ้งก่อนหน้า / Number of distinct importer–port combinations formed from previous notifications. | count; คู่/pairs | ไม่มีใบแจ้งก่อนหน้าที่มีทั้งสองด้านเป็น NULL |
| 42 `primary_importer_share` | `feature_primary_importer_share` | จำนวนใบแจ้งที่มีผู้นำเข้าที่ปรากฏบ่อยที่สุดหารด้วยจำนวนใบแจ้งที่มีผู้นำเข้า / Notifications containing the most frequent importer divided by notifications with an importer. | percentage ในทะเบียน แต่ค่าจริงเป็นสัดส่วน 0–1; หนึ่งใบแจ้งมีหลายรายได้ | ไม่มีประวัติหรือมีผู้ปรากฏบ่อยที่สุดเท่ากันเป็น NULL |
| 43 `primary_port_share` | `feature_primary_port_share` | จำนวนใบแจ้งที่มีท่าที่ปรากฏบ่อยที่สุดหารด้วยจำนวนใบแจ้งที่มีท่า / Notifications containing the most frequent port divided by notifications with a port. | percentage ในทะเบียน แต่ค่าจริงเป็นสัดส่วน 0–1; หนึ่งใบแจ้งมีหลายท่าได้ | ไม่มีประวัติหรือมีท่าที่ปรากฏบ่อยที่สุดเท่ากันเป็น NULL |

## 10. การปฏิบัติตามข้อกำหนด — Compliance

แหล่งฐานข้อมูลหลัก `vessel_compliance_records.vessel_master_id`, `record_status`, `record_date`, `record_group`, `verification_status` และ flag ตามแต่ละแถว เฉพาะเรือเดียวกัน `record_status='ACTIVE'` และ `record_date < วันใบแจ้ง`; ช่วงเดือนเริ่มที่ `DATE_SUB(วันใบแจ้ง, INTERVAL N MONTH)` รวมวันเริ่มและไม่รวมวันใบแจ้ง นับแถวไม่ใช่เหตุการณ์ที่พิสูจน์แล้ว ([query และสูตร](private/classes/NotificationFeatureBuilder.php#L567)). ไม่มี vessel ID หรือ cutoff เป็น NULL; มีเรือและวันแต่ไม่มีแถวที่ตรงเงื่อนไข count เป็น 0 ส่วน days เป็น NULL

| # / code | ชื่อหน้าจอ TH / EN | คำอธิบายเสนอ TH / EN และสูตร | ชนิด / ค่า | ไม่มีข้อมูลก่อน policy |
|---|---|---|---|---|
| 44 `compliance_total_before_notification` | `feature_compliance_total_before_notification` | จำนวนบันทึก compliance ที่ active ก่อนวันใบแจ้งทุกประเภท / Number of active compliance records of all groups before the notification date. | count; แถว | ไม่มีเรือ/วัน NULL; ไม่มีแถว 0 |
| 45 `legal_violation_count_12m` | `feature_legal_violation_count_12m` | จำนวนบันทึกกลุ่ม LEGAL_VIOLATION ใน 12 เดือนก่อนวันใบแจ้ง / Number of LEGAL_VIOLATION records in the 12 months before the notification date. | count; แถว | ไม่มีเรือ/วัน NULL; ไม่มีแถว 0 |
| 46 `legal_violation_count_24m` | `feature_legal_violation_count_24m` | จำนวนบันทึกกลุ่ม LEGAL_VIOLATION ใน 24 เดือนก่อนวันใบแจ้ง / Number of LEGAL_VIOLATION records in the 24 months before the notification date. | count; แถว | ไม่มีเรือ/วัน NULL; ไม่มีแถว 0 |
| 47 `administrative_action_count_12m` | `feature_administrative_action_count_12m` | จำนวนบันทึกกลุ่ม ADMINISTRATIVE_ACTION ใน 12 เดือนก่อนวันใบแจ้ง / Number of ADMINISTRATIVE_ACTION records in the 12 months before the notification date. | count; แถว | ไม่มีเรือ/วัน NULL; ไม่มีแถว 0 |
| 48 `abnormal_event_count_6m` | `feature_abnormal_event_count_6m` | จำนวนบันทึกกลุ่ม ABNORMAL_EVENT ใน 6 เดือนก่อนวันใบแจ้ง / Number of ABNORMAL_EVENT records in the six months before the notification date. | count; แถว | ไม่มีเรือ/วัน NULL; ไม่มีแถว 0 |
| 49 `abnormal_event_count_12m` | `feature_abnormal_event_count_12m` | จำนวนบันทึกกลุ่ม ABNORMAL_EVENT ใน 12 เดือนก่อนวันใบแจ้ง / Number of ABNORMAL_EVENT records in the 12 months before the notification date. | count; แถว | ไม่มีเรือ/วัน NULL; ไม่มีแถว 0 |
| 50 `rejected_count_12m` | จำนวนรายการถูกปฏิเสธ (12 เดือน) / Rejected Count (12M) | จำนวนบันทึกที่ verification_status เป็น REJECTED ใน 12 เดือนก่อนวันใบแจ้ง / Number of records with verification_status REJECTED in the 12 months before the notification date. | count; แถว | ไม่มีเรือ/วัน NULL; ไม่มีแถว 0; ไม่จำกัด record_group |
| 51 `port_entry_denied_count_24m` | `feature_port_entry_denied_count_24m` | จำนวนบันทึกที่ port_entry_denied_flag เป็น 1 ใน 24 เดือนก่อนวันใบแจ้ง / Number of records with port_entry_denied_flag equal to 1 in the 24 months before the notification date. | count; แถว | ไม่มีเรือ/วัน NULL; ไม่มีแถว 0 |
| 52 `inspection_refused_count_12m` | `feature_inspection_refused_count_12m` | จำนวนบันทึกที่ inspection_refused_flag เป็น 1 ใน 12 เดือนก่อนวันใบแจ้ง / Number of records with inspection_refused_flag equal to 1 in the 12 months before the notification date. | count; แถว | ไม่มีเรือ/วัน NULL; ไม่มีแถว 0 |
| 53 `license_revoked_count_24m` | `feature_license_revoked_count_24m` | จำนวนบันทึกที่ license_revoked_flag เป็น 1 ใน 24 เดือนก่อนวันใบแจ้ง / Number of records with license_revoked_flag equal to 1 in the 24 months before the notification date. | count; แถว | ไม่มีเรือ/วัน NULL; ไม่มีแถว 0 |
| 54 `vessel_detained_count_24m` | `feature_vessel_detained_count_24m` | จำนวนบันทึกที่ vessel_detained_flag เป็น 1 ใน 24 เดือนก่อนวันใบแจ้ง / Number of records with vessel_detained_flag equal to 1 in the 24 months before the notification date. | count; แถว | ไม่มีเรือ/วัน NULL; ไม่มีแถว 0 |
| 55 `days_since_last_compliance` | `feature_days_since_last_compliance` | จำนวนวันจากวันที่บันทึก compliance ล่าสุดก่อนใบแจ้งถึงวันใบแจ้ง / Days from the latest compliance record date before the notification to the notification date. | days; วัน, `DATEDIFF` ของ `MAX(record_date)` | ไม่มีเรือ/วันหรือไม่มีบันทึกก่อนหน้าเป็น NULL |
