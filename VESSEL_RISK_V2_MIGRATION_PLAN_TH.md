# แผน SQL Migration สำหรับ Vessel Risk V2 (ฐานข้อมูล `urans`)

วันที่จัดทำ: 1 ธันวาคม 2026
สถานะ: **เอกสารเพื่อตรวจสอบก่อนรัน — ยังไม่มีการรัน Migration ใดๆ บน `urans` หรือ `urans_test`**
เซิร์ฟเวอร์เป้าหมาย: MariaDB 10.4.x (ตรวจบนเครื่อง Development แล้ว: `10.4.32-MariaDB`)

## 1. สถานะปัจจุบันของ `urans` (ตรวจเมื่อ 1 ธ.ค. 2026 บนเครื่อง Development)

| รายการ | สถานะใน `urans` |
| --- | --- |
| ตาราง `vessel_risk_assessments` (โครงฐาน 9 คอลัมน์) | **มีแล้ว** (ใช้โดยเอนจิน V1, มีข้อมูล 1 แถว `VESSEL_PERCENTILE_V1`) |
| ตาราง `vessel_risk_status` (โครงฐาน 5 คอลัมน์) | **มีแล้ว** (1 แถว) |
| `notifications.vessel_risk_revision` | **มีแล้ว** |
| `notifications.vessel_risk_reference_at` | ยังไม่มี |
| `vessel_risk_status.failure_code` และคอลัมน์ V2 อื่นๆ | ยังไม่มี |
| คอลัมน์ V2 ใน `vessel_risk_assessments` (8 คอลัมน์) | ยังไม่มี |
| ตาราง V2 ใหม่ 8 ตาราง (configurations ฯลฯ) | ยังไม่มี |
| ดัชนี `idx_vrc_vessel_pit` บน `vessel_compliance_records` | ยังไม่มี |
| Triggers `vr_v2_*` | ยังไม่มี |

ความเข้ากันได้ของชนิดคอลัมน์ FK ตรวจแล้วตรงทั้งหมด: `audit_logs.id = int(11)`, `vessel_master.id = bigint unsigned`, `notifications.id = int(11)`

ขนาดตารางที่จะถูก ALTER (บนเครื่อง Development): `notifications` ~11,308 แถว / 1.5 MB, `vessel_compliance_records` 6 แถว, `vessel_risk_assessments`/`vessel_risk_status` ว่างเชิง V2 → การ ALTER/สร้างดัชนีใช้เวลาระดับวินาที บน `urans_test` ให้ตรวจขนาดจริงก่อนด้วยคำสั่งในข้อ 6.1

## 2. รายการ Migration ที่ต้องรัน (ตามลำดับ)

ไฟล์ทั้งหมดอยู่ที่ `private/database/migrations/` — ทุกไฟล์ **รันซ้ำได้ปลอดภัย (idempotent)**, **ไม่เปลี่ยน Primary Key**, **ไม่ลบ/แก้ข้อมูลเดิม** (เพิ่มเฉพาะตาราง/คอลัมน์ NULL/ดัชนี/trigger)

| ลำดับ | ไฟล์ | สถานะบน `urans` (Dev) | สิ่งที่ทำ |
| --- | --- | --- | --- |
| 1 | `20261130_vessel_risk_assessments.sql` | รันแล้ว (รันซ้ำไม่มีผล) | สร้างตาราง `vessel_risk_assessments` + ดัชนี `idx_vessel_risk_notification` |
| 2 | `20261130_vessel_risk_status.sql` | รันแล้ว (รันซ้ำไม่มีผล) | เพิ่ม `notifications.vessel_risk_revision` (CHAR(32) NULL) + สร้างตาราง `vessel_risk_status` |
| 3 | `20261201_vessel_risk_reference_marker.sql` | **ยังไม่รัน** | เพิ่ม `notifications.vessel_risk_reference_at` (DATETIME(6) NULL) |
| 4 | `20261201_vessel_risk_failure_code.sql` | **ยังไม่รัน** | เพิ่ม `vessel_risk_status.failure_code` (VARCHAR(64) NULL) |
| 5 | `20261201_vessel_weighted_v2.sql` | **ยังไม่รัน** | ตาราง V2 7 ตาราง + คอลัมน์เพิ่ม 13 คอลัมน์ + ดัชนี 2 + triggers 17 (รายละเอียดข้อ 3) |
| 6 | `20261201_vessel_risk_assessment_audit_refs.sql` | **ยังไม่รัน** | สร้างตาราง `vessel_risk_assessment_audit_refs` (FK → `audit_logs`, `vessel_risk_assessments`) |
| 7 | `20261201_vessel_risk_compliance_pit_index.sql` | **ยังไม่รัน** | เพิ่มดัชนี `idx_vrc_vessel_pit (vessel_master_id, id)` บน `vessel_compliance_records` |

เหตุผลของลำดับ: (5) ต้องมาหลัง (1)(2) เพราะเพิ่มคอลัมน์ลงสองตารางนั้น; (6) ต้องมาหลัง (1) เพราะมี FK ไปยัง `vessel_risk_assessments`; (3)(4) ไม่ขึ้นกับไฟล์อื่นแต่ให้คงลำดับตามตารางเพื่อความสม่ำเสมอ; (7) อิสระ แต่**จำเป็นต่อการทำงานของ P01–P06** (โค้ด capture ใช้ `FORCE INDEX (idx_vrc_vessel_pit)` — ถ้าไม่มีดัชนี ระบบจะ fail-safe เป็น `SOURCE_SCHEMA_UNAVAILABLE` ไม่ใช่คำนวณผิด)

## 3. รายละเอียดสิ่งที่เพิ่ม (ไฟล์ที่ 5: `20261201_vessel_weighted_v2.sql`)

### 3.1 ตารางใหม่ (CREATE TABLE IF NOT EXISTS ทั้งหมด)

| ตาราง | หน้าที่ | FK |
| --- | --- | --- |
| `vessel_risk_configurations` | master ของชุดการตั้งค่า | — |
| `vessel_risk_config_versions` | รุ่นการตั้งค่า (DRAFT/PUBLISHED/ARCHIVED) | → configurations |
| `vessel_risk_parameter_configs` | ค่าตัวแปร 9 ตัวต่อรุ่น (weight_bp, threshold ฯลฯ) | → config_versions |
| `vessel_risk_preview_runs` | ผล percentile preview / simulation | → config_versions |
| `vessel_risk_assessment_parameters` | ผลรายตัวแปร 9 แถวต่อการประเมิน | → assessments |
| `vessel_risk_config_audit_details` | audit รายฟิลด์ของการตั้งค่า | → audit_logs, config_versions |
| `vessel_risk_evidence` | หลักฐาน lifecycle/coverage (append-only) | → vessel_master, ตัวเอง (supersedes) |

(ตารางที่ 8 คือ `vessel_risk_assessment_audit_refs` อยู่ในไฟล์ที่ 6)

### 3.2 คอลัมน์ที่เพิ่มในตารางเดิม (ทั้งหมด NULL — ไม่กระทบแถว/แอปเดิม)

| ตาราง | คอลัมน์ |
| --- | --- |
| `vessel_risk_assessments` | `configuration_version_id`, `assessment_reference_at`, `request_token`, `weighted_coverage`, `available_parameters`, `na_parameters`, `input_manifest_sha256`, `result_schema_version` |
| `vessel_risk_status` | `assessment_reference_at`, `configuration_version_id`, `engine_version`, `request_snapshot_json`, `request_hash` (+ `failure_code` จากไฟล์ที่ 4) |
| `notifications` | `vessel_risk_reference_at` (ไฟล์ที่ 3; ส่วน `vessel_risk_revision` มีแล้วจากไฟล์ที่ 2) |

### 3.3 ดัชนีที่เพิ่ม

| ตาราง | ดัชนี | คอลัมน์ |
| --- | --- | --- |
| `vessel_risk_assessments` | `idx_vra_request` | `notification_id, request_token` |
| `vessel_risk_assessments` | `idx_vra_config_time` | `configuration_version_id, assessment_reference_at` |
| `vessel_compliance_records` | `idx_vrc_vessel_pit` (ไฟล์ที่ 7) | `vessel_master_id, id` |

### 3.4 Triggers 17 ตัว (`vr_v2_*`)

- บังคับ immutability ของรุ่นการตั้งค่า, append-only ของผลประเมิน V2 / audit / evidence, lifecycle DRAFT→PUBLISHED→ARCHIVED, ผลรวมน้ำหนัก = 100%
- **ขอบเขตจำกัด V2 เท่านั้น**: trigger บน `vessel_risk_assessments` ตรวจเฉพาะแถว `assessment_version='VESSEL_WEIGHTED_V2'` → **แถว V1 (`VESSEL_PERCENTILE_V1`) ที่มีอยู่ไม่ถูกจำกัด**; trigger บน `audit_logs` ตรวจเฉพาะ action ขึ้นต้น `VR_` / `VESSEL_RISK_V2_` → การเขียน audit ของ ML/Label/Transshipment/ระบบเดิมไม่กระทบ
- ใช้รูปแบบ `DROP TRIGGER IF EXISTS` ก่อน `CREATE` → รันซ้ำได้

## 4. การยืนยันความปลอดภัย

1. **รันซ้ำได้**: ทุกตารางใช้ `IF NOT EXISTS`; ทุกคอลัมน์/ดัชนีเพิ่มผ่าน guard ตรวจ `information_schema` ก่อน; triggers ใช้ DROP-แล้ว-CREATE — พิสูจน์แล้วโดยชุดทดสอบ `tests/vessel_risk_mig01_verification.php` / `mig01_rollback_*` (รันสองรอบ + rollback บน Clone, PK ก่อน/หลังตรงกัน) และดัชนีข้อ 7 เคย "รันสองครั้ง" บน Clone โดยไม่มีผลข้างเคียง
2. **ไม่เปลี่ยน Primary Key**: ไม่มีคำสั่ง `DROP PRIMARY KEY` / `MODIFY` / `CHANGE` ใดๆ ในทั้ง 7 ไฟล์ — มีแต่ `CREATE TABLE IF NOT EXISTS`, `ADD COLUMN (NULL)`, `ADD INDEX`, `CREATE TRIGGER`
3. **ไม่ลบ/แก้ข้อมูลเดิม**: ไม่มี `DELETE`/`UPDATE`/`TRUNCATE`/`DROP TABLE`; ไม่มีการ seed ข้อมูล configuration ใดๆ (ระบบจะยังไม่มีรุ่นการตั้งค่าจนกว่า superuser สร้างและ publish เอง และ V2 Live ยังคง OFF ในโค้ด)
4. **ไม่กระทบ ML / Label Pipeline / Transshipment Risk**: ไม่แตะตารางของระบบเหล่านั้น; จุดสัมผัสตารางร่วมมีเพียง (ก) คอลัมน์ NULL ใหม่ใน `notifications` (ข) ดัชนีเพิ่มใน `vessel_compliance_records` (ค) trigger แบบมีเงื่อนไขบน `audit_logs` ตามข้อ 3.4 — ทั้งหมด additive
5. **FK ใช้ `ON DELETE RESTRICT` ทั้งหมด**: ไม่มี CASCADE ที่จะลบข้อมูลต่อเนื่อง

## 5. รายการที่ **ยังไม่ได้รับอนุมัติ — ห้ามรวมในรอบนี้**

| # | รายการ | เหตุที่ต้องอนุมัติก่อน | ร่าง SQL (เพื่อพิจารณาเท่านั้น) |
| --- | --- | --- | --- |
| U1 | ดัชนี PPS: `pps_vessel_mapping(vessel_id)` | เปิดทางให้ P08/P09 สืบค้น PPS แบบจำกัดขอบเขต (ปัจจุบัน N/A ด้วย `PPS_INDEX_UNAVAILABLE`); ต้องอนุมัติพร้อมนโยบาย date precision/coverage ของ P08/P09 | `ALTER TABLE pps_vessel_mapping ADD INDEX idx_pps_mapping_vessel (vessel_id);` |
| U2 | ดัชนี PPS: `pps_port_calls(vessel_name)` | เช่นเดียวกับ U1 | `ALTER TABLE pps_port_calls ADD INDEX idx_pps_port_calls_name (vessel_name);` |
| U3 | การ seed / เตรียมข้อมูล configuration รุ่นแรกบนฐานจริง | หลักเกณฑ์ต้อง publish ผ่าน UI โดยผู้มีอำนาจ ไม่ seed ผ่าน SQL | — ไม่มี SQL (ตั้งใจ) |
| U4 | การเปิด V2 Live (`VesselRiskFeature::LIVE_ENABLED=true`) | เป็นการแก้โค้ด ไม่ใช่ SQL; ต้องผ่านการตรวจรับตามรายงานทดสอบฉบับสุดท้าย | — |
| U5 | Least-privilege grants สำหรับบัญชีแอป | นโยบายสิทธิ์ DB เป็นเรื่อง deployment ของเซิร์ฟเวอร์ | — |

หมายเหตุ U1/U2: แม้รันไปก็ยังไม่ทำให้ P08/P09 ได้คะแนน (ยังติด `DATE_PRECISION_UNCONFIRMED`/coverage ตามหลักเกณฑ์) แต่เปลี่ยน reason code ที่แสดง จึงควรอนุมัติพร้อมกันทั้งชุด P07–P09

## 6. ขั้นตอนการรันที่เสนอ (เมื่อได้รับอนุมัติ)

> ข้อควรระวัง: ไฟล์ที่ 5 และ 7 ใช้คำสั่ง `DELIMITER` ซึ่งเป็นคำสั่งของ mysql CLI — **ต้องรันผ่าน mysql client เท่านั้น** (`mysql ... < file.sql` หรือ `source`) ห้ามรันผ่าน PDO/phpMyAdmin แบบวางทีละคำสั่ง และผู้รันต้องมีสิทธิ์ `TRIGGER`/`CREATE ROUTINE`

### 6.1 ตรวจก่อนรัน (ทั้ง Dev และ urans_test)

```sql
-- สำรองก่อนเสมอ: mysqldump --single-transaction urans > backup_urans_YYYYMMDD.sql
SELECT VERSION();
SELECT TABLE_NAME, TABLE_ROWS FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN
 ('notifications','audit_logs','vessel_master','vessel_compliance_records',
  'vessel_risk_assessments','vessel_risk_status');
-- เก็บ PK เดิมไว้เทียบหลังรัน
SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
 WHERE TABLE_SCHEMA=DATABASE() AND CONSTRAINT_NAME='PRIMARY'
 AND TABLE_NAME LIKE 'vessel_risk%' OR (TABLE_SCHEMA=DATABASE() AND CONSTRAINT_NAME='PRIMARY' AND TABLE_NAME IN ('notifications','vessel_compliance_records','audit_logs'));
SELECT COUNT(*) FROM vessel_risk_assessments; SELECT COUNT(*) FROM vessel_risk_status;
```

### 6.2 คำสั่งรัน (ตามลำดับ)

```bat
cd C:\xampp\htdocs\urans\private\database\migrations
mysql -u root -p urans < 20261130_vessel_risk_assessments.sql
mysql -u root -p urans < 20261130_vessel_risk_status.sql
mysql -u root -p urans < 20261201_vessel_risk_reference_marker.sql
mysql -u root -p urans < 20261201_vessel_risk_failure_code.sql
mysql -u root -p urans < 20261201_vessel_weighted_v2.sql
mysql -u root -p urans < 20261201_vessel_risk_assessment_audit_refs.sql
mysql -u root -p urans < 20261201_vessel_risk_compliance_pit_index.sql
```

(บนเซิร์ฟเวอร์ `urans_test` ใช้ชุดเดียวกัน เปลี่ยนชื่อฐานข้อมูล/บัญชีตามจริง)

### 6.3 ตรวจหลังรัน

```sql
-- ต้องได้ 10 ตาราง vessel_risk*
SELECT TABLE_NAME FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'vessel_risk%' ORDER BY TABLE_NAME;
-- ต้องได้ 17 triggers
SELECT COUNT(*) FROM information_schema.TRIGGERS
 WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME LIKE 'vr_v2_%';
-- คอลัมน์/ดัชนีสำคัญ
SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME='vessel_risk_status' AND COLUMN_NAME IN
 ('failure_code','request_snapshot_json','request_hash','engine_version',
  'assessment_reference_at','configuration_version_id');
SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME='vessel_compliance_records' AND INDEX_NAME='idx_vrc_vessel_pit';
SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME='notifications' AND COLUMN_NAME LIKE 'vessel_risk%';
-- ข้อมูลเดิมต้องครบเท่าก่อนรัน และ PK ต้องตรงกับที่เก็บไว้ในข้อ 6.1
SELECT COUNT(*) FROM vessel_risk_assessments; SELECT COUNT(*) FROM vessel_risk_status;
-- รันซ้ำทั้ง 7 ไฟล์อีกรอบได้โดยผลตรวจทั้งหมดข้างบนต้องไม่เปลี่ยน (พิสูจน์ idempotency บนเครื่องจริง)
```

### 6.4 แผนถอยกลับ (Rollback — ใช้เมื่อจำเป็นเท่านั้น)

ตามที่ทดสอบใน `tests/vessel_risk_mig01_rollback_flow.php`: ลบ triggers `vr_v2_*`, ลบตาราง V2 ใหม่ 8 ตาราง (ที่ยังว่าง), คงคอลัมน์ NULL ที่เพิ่มไว้ได้โดยไม่กระทบระบบเดิม (ไม่บังคับลบ — การลบคอลัมน์เป็นคำสั่งทำลายข้อมูล ต้องอนุมัติแยก) และกู้คืนจาก backup เป็นทางเลือกสุดท้าย

## 7. สรุป

- ชุดที่เสนอให้รัน: **7 ไฟล์** (2 ไฟล์แรกรันแล้วบน Dev — รันซ้ำเพื่อยืนยัน idempotent ได้), ส่วนที่ต้องรันจริงคือไฟล์ 3–7
- ทั้งหมด additive, idempotent, ไม่แตะ PK, ไม่ลบข้อมูล, ไม่แตะ ML/Label/Transshipment
- รายการรออนุมัติ (U1–U5) แยกชัดเจน ห้ามรวมในรอบนี้
- หลังรันและตรวจตามข้อ 6.3 แล้ว ระบบยังคงปิด V2 Live จนกว่าจะได้รับอนุมัติเปิดใช้งาน
