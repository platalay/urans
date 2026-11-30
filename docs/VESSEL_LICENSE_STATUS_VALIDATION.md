# รายงานการปรับปรุงสถานะเรือและใบอนุญาต Vessel Master

วันที่ดำเนินการ: 30 พฤศจิกายน 2026  
ขอบเขต: เครื่องพัฒนา Local เท่านั้น ยังไม่ Commit หรือ Push

## 1. ผลการดำเนินการ

ดำเนินการแก้ไข Source Code, ทดสอบฐานข้อมูลแยกภายใต้ Strict Mode, สำรองและ Migration ฐานข้อมูล Local `urans` จริงแล้ว รวมถึงตรวจสอบหน้าเว็บจริงด้วย Browser และ HTTP ที่ผ่าน Login/CSRF

**ไม่ใช่ผลทดสอบผ่านทั้งหมดโดยไม่มีข้อจำกัด:** เอกสารแนบเดิมบน Local มี Metadata 4 รายการ แต่ไม่พบไฟล์จริงทั้ง 4 ไฟล์ การเปิดไฟล์เหล่านั้นจึงยัง FAIL เป็นปัญหานอกขอบเขต ไม่ได้แก้ไขหรือลบข้อมูลดังกล่าว ส่วนเอกสาร PDF ที่จัดเตรียมอย่างถูกต้องในฐานข้อมูลทดสอบสามารถเปิดได้ แม้เรือและใบอนุญาตไม่ใช้งาน

ไม่ได้ดำเนินการบน Windows Server/IIS, Production หรือ Test Server ไม่ได้เปลี่ยน SQL Mode ของฐานข้อมูลจริง ไม่ได้สร้างระบบตั้งเวลา และไม่ได้แก้ไข ML/Risk/Feature/Label Pipeline หรือปัญหา GT ว่าง

## 2. กลไกที่ปรับปรุง

- ใช้ `VesselLicenseStatusService` เดิมเป็นกลไกกลาง ไม่สร้าง Service หรือ Scheduler เพิ่ม
- ใบอนุญาตใช้งานได้เมื่อ `manual_deactivated = 0`, มีวันหมดอายุ และวันหมดอายุไม่น้อยกว่าวันปัจจุบันใน `Asia/Bangkok`
- วันหมดอายุตรงกับวันนี้ยังใช้ได้จนสิ้นวัน ส่วน NULL ถือว่าไม่ใช้งาน
- `is_active` เป็นสถานะใช้งานจริง ส่วน `manual_deactivated` เป็นการระงับโดยผู้ใช้
- การต่ออายุทำให้กลับมาใช้งานได้เมื่อไม่ถูกระงับ การยกเลิกระงับยังต้องผ่านเงื่อนไขวันหมดอายุ
- เรือใช้งานเมื่อมีใบอนุญาตที่ใช้ได้อย่างน้อยหนึ่งใบ และเรือไม่ถูกระงับโดยผู้ใช้
- ระงับเรือไม่เปลี่ยนสถานะหรือประวัติการระงับของใบอนุญาตแต่ละใบ
- คงขอบเขต Service เดิม: เรือธง MYANMAR ที่ไม่ถูกลบแบบ Soft Delete; เรือ Local ในขอบเขตมี 423 ลำ
- ล็อกข้อมูลและปรับสถานะใบอนุญาตก่อนสถานะเรือใน Transaction เดียวกัน ใช้ Bulk UPDATE เฉพาะแถวที่เปลี่ยน
- Audit ใช้กลไกเดิมแยกรายการที่เปลี่ยนจริง ไม่บันทึกซ้ำเมื่อสถานะไม่เปลี่ยน หาก Audit ล้มเหลวต้อง Rollback
- ถ้าผู้เรียกเปิด Transaction อยู่แล้ว ผู้เรียกเป็นผู้ Commit/Rollback; Service ไม่ Commit Transaction ของผู้เรียก
- List ตรวจทุกลำก่อน SELECT ส่วน View/Edit/Import/Statistics/Dashboard/Compliance/PPS/Notification ตรวจผ่าน Service ก่อนใช้สถานะตามจุดที่เกี่ยวข้อง
- PPS/Notification ยังเปิดประวัติได้ แต่การเลือกหรือเปลี่ยนเรือสำหรับรายการใหม่ต้องใช้เรือที่มีสิทธิ์ใช้งานปัจจุบัน การบันทึก Notification โดยคงเรือประวัติเดิมไม่ถูกบังคับเปลี่ยนเป็นเรืออื่น

**การหมดอายุตามเวลา:** เป็นการตรวจเมื่อมี Request ที่เกี่ยวข้อง ไม่จำเป็นต้อง Import ใหม่ และไม่ต้องเปิดหน้า List ก่อน Stored flag จะไม่เปลี่ยนเองระหว่างที่ไม่มี Request ใด ๆ แต่จะถูกตรวจปรับก่อนนำไปใช้ในกระบวนการที่ปรับปรุง ไม่ได้สร้าง Cron, Task Scheduler หรือ Database Event

## 3. ไฟล์ที่แก้ไขและเพิ่ม

เส้นทางในตารางเป็นเส้นทางจาก Project Root

| ไฟล์ | การเปลี่ยนแปลง |
|---|---|
| `.gitignore` | อนุญาตให้ติดตาม Migration ใหม่ตามรูปแบบเดิม |
| `private/classes/VesselLicenseStatusService.php` | สถานะจริง/Manual hold, เวลาไทย, Bulk update, Transaction และ Audit |
| `private/classes/PpsVesselMappingService.php` | ตรวจสถานะปัจจุบันก่อนเปลี่ยน Mapping |
| `private/dashboard/services/overview_service.php` | ตรวจสถานะก่อนสรุปเรือใช้งานของ Admin/Liaison |
| `private/lang/th/vessel.php` | คำสั่งระงับ/ยกเลิกระงับและคำอธิบายสถานะ |
| `private/lang/en/vessel.php` | คำอธิบายและคำสั่งให้ตรงกับภาษาไทย |
| `public/vessel/license_status.php` | ใช้ Service ในการระงับ/ยกเลิกระงับใบอนุญาต |
| `public/vessel/view.php` | แสดงสถานะจริงแยกจาก Manual hold |
| `public/vessel/edit.php` | ตรวจสถานะก่อนโหลดรายการใบอนุญาต |
| `public/vessel/statistics/index.php` | ตรวจสถานะก่อนคำนวณสถิติ |
| `public/pps_vessel_mapping/edit.php` | ตรวจสถานะก่อนค้นหา/เลือกเรือใหม่ |
| `public/inspector/notification/add.php` | ตัวเลือกปัจจุบันและตรวจซ้ำใน Transaction ก่อนบันทึก |
| `public/inspector/notification/edit.php` | แยกการคงประวัติเดิมจากการเปลี่ยนเรือใหม่ |
| `public/inspector/notification/vessel_lookup.php` | คืนเฉพาะเรือ/ใบอนุญาตที่ใช้ได้สำหรับการเลือกปัจจุบัน |
| `private/database/migrations/20261130_vessel_license_manual_deactivation.sql` | เพิ่ม Manual hold แบบรันซ้ำได้และรักษาสถานะระงับเดิม |
| `tests/vessel_license_expiry_validation.php` | ปรับ Regression เดิมให้รองรับสถานะจริงและ Manual hold |
| `tests/vessel_status_strict_validation.php` | ทดสอบ MariaDB จริงในฐานข้อมูลแยกและ Session Strict Mode |
| `tests/vessel_status_web_fixture.php` | สร้างสำเนาเว็บแยกและทดสอบ HTTP จริงโดยไม่ใช้ข้อมูลทดสอบใน Local จริง |
| `docs/VESSEL_LICENSE_STATUS_VALIDATION.md` | รายงานและขั้นตอนนำไปใช้งานฉบับนี้ |

List, Import และ Compliance มีจุดเรียก Service เดิมอยู่แล้ว จึงรับพฤติกรรมใหม่โดยไม่จำเป็นต้องแก้ไฟล์เหล่านั้น ไม่ได้แก้ Attachment Service หรือสิทธิ์การเปิดเอกสารเดิม

## 4. สำรองข้อมูลและผล Migration Local จริง

โฟลเดอร์สำรองอยู่นอก Project/Web Root จำกัด ACL ไว้สำหรับผู้ใช้ปัจจุบันและ SYSTEM:

```text
C:\xampp\backups\urans\20261130_170009_license_status
```

### สำรองก่อนเริ่มงาน

```text
urans_before_license_status.sql
44,855,992 bytes
SHA256: 86bec199b4a2b38cc80ad6272ca826e56c664d9619953b43497d411b0fa8917a
```

Restore เต็มรูปแบบเข้า DB ทดสอบสำเร็จ ตรวจจำนวนแถวทุกตารางเทียบ `baseline.json` ครบ 47 ตาราง

### สำรองอีกครั้งทันทีก่อน Apply Local

```text
urans_before_apply_20261130_172817.sql
44,856,646 bytes
SHA256: c9bc1a56a8b9952267cdadd6f0479b3c73c81029368e8ed1b6affb1029ced9a2
```

ตรวจ Exit code, Completion footer และ Hash แล้ว **Restore สำเนานี้เข้า DB แยกสำเร็จด้วย** จากนั้นเปรียบเทียบข้อมูลที่ต้องคงเดิมและ Primary Key กับ Local หลัง Migration ครบ 47 ตารางตรงกัน และลบเฉพาะ DB Restore ที่สร้างสำหรับการตรวจครั้งนั้นแล้ว

หลักฐานสรุปอยู่ในโฟลเดอร์สำรองเดียวกัน:

- `baseline.json`: รายการคอลัมน์ จำนวนแถว Fingerprint/Primary Key และสถานะก่อนทำ
- `migration_result.json`: ผล Apply และระยะเวลาปรับสถานะครั้งแรก
- `final_verification.json`: ผล Restore สำรองล่าสุด การเปรียบเทียบข้อมูล และตรวจจาก Connection ใหม่

ไฟล์สำรองมีข้อมูลจริง ห้ามนำเข้า Git หรือวางใน Web Root

### ผล Apply

- เพิ่ม `vessel_licenses.manual_deactivated` ใน Local `urans` จริงแล้ว ไม่ใช่เฉพาะ DB ทดสอบ
- ตรวจคอลัมน์และข้อมูลจาก Connection ใหม่แล้ว
- ใบอนุญาตเดิมที่ถูกปิดใช้งานมี 1 ใบ (ID 446) ตรวจพบ Audit เดิมเปลี่ยน `is_active` จาก 1 เป็น 0 จึงรักษาเป็น `manual_deactivated = 1`
- หลักการ Migration คือรักษาใบอนุญาตเดิมที่ `is_active = 0` เป็น Manual hold เฉพาะครั้งที่เพิ่มคอลัมน์ ไม่อาศัยว่าต้องมี Audit ครบทุกใบ
- รัน Migration ซ้ำทั้งใน DB ทดสอบและ Local จริงแล้ว ไม่เปลี่ยนสถานะ/เวลาแก้ไข/Manual hold และไม่เพิ่ม Status Audit
- ตรวจตามวันประเทศไทยล่าสุด: License mismatch = 0, Vessel mismatch = 0
- ไม่พบเรือหรือผู้ใช้ Synthetic จากชุดทดสอบใน Local จริง

### จำนวนก่อนและหลัง

| รายการ | ก่อน | หลัง |
|---|---:|---:|
| เรือทั้งหมดในขอบเขต | 423 | 423 |
| เรือใช้งาน | 409 | 14 |
| เรือไม่ใช้งาน | 14 | 409 |
| เรือถูกระงับโดยผู้ใช้ | 0 | 0 |
| ใบอนุญาตทั้งหมด | 470 | 470 |
| ใบอนุญาตใช้งาน | 469 | 14 |
| ใบอนุญาตไม่ใช้งาน | 1 | 456 |
| ใบอนุญาตไม่ใช้งานแบบไม่ถูกระงับ | ยังแยกไม่ได้ด้วย Schema เดิม | 455 |
| ใบอนุญาตถูกระงับโดยผู้ใช้ | เดิมปิดอยู่ 1 ใบ | 1 |

ก่อนทำ ใบอนุญาตที่เปิดใช้งาน 469 ใบ แบ่งเป็นยังไม่หมดอายุ 14, หมดอายุ 14 และ NULL 441 ใบ ส่วนใบที่ปิดอยู่เดิม 1 ใบมีวันหมดอายุ NULL ไม่เติมหรือแก้ไขวันหมดอายุใด ๆ

ปรับใบอนุญาตจริง 455 รายการ และเรือ 395 รายการ เพิ่ม Audit อัตโนมัติ 455 + 395 = **850 รายการ** การตรวจซ้ำที่ไม่เปลี่ยนสถานะไม่เพิ่ม Audit เหล่านี้ การ Login/Logout ระหว่างตรวจเว็บอาจมี Audit ปกติของระบบเพิ่มแยกต่างหาก

Session และ Global SQL Mode ของ Local จริงยังคงเดิม:

```text
NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION
```

## 5. Migration สำหรับนำไปใช้บน Server ภายหลัง

ยังไม่ได้รันบน Server ใด ๆ ให้ผู้ดูแลสำรองฐานข้อมูลและหยุดรับการเขียน/เข้าเว็บชั่วคราวก่อน Deploy ตรวจ Schema และ Audit เดิมของ Server แยกต่างหาก ห้ามสรุปว่าข้อมูลเดิมของ Server เหมือน Local

ลำดับไฟล์จาก Project Root:

1. `private\database\migrations\20261022_vessel_license_expiry.sql`
   - `vessel_licenses.expiry_date`
   - `vessel_snapshot.license_expiry_date`
2. `private\database\migrations\20261022_vessel_manual_deactivation.sql`
   - `vessel_master.manual_deactivated`
3. `private\database\migrations\20261130_vessel_license_manual_deactivation.sql`
   - `vessel_licenses.manual_deactivated` และรักษาการระงับเดิม

สองไฟล์แรกเคย Apply บน Local แล้ว งานนี้เพิ่ม/ทดสอบ/Apply ไฟล์ที่สาม ให้ตรวจคอลัมน์ก่อนใช้งานตามเงื่อนไขใน Migration เดิม ไม่สร้าง Migration ใหม่ซ้ำ

**ห้ามใช้ `20261022_server_vessel_test_update.sql`** เพราะมีการกำหนดวันหมดอายุสำหรับทดสอบ ซึ่งไม่ใช่ขั้นตอน Deploy นี้

ตัวอย่าง SQL ตรวจ Schema ก่อน/หลังใน phpMyAdmin หลังเลือกฐานข้อมูลเป้าหมาย:

```sql
SELECT DATABASE(), @@SESSION.sql_mode, @@GLOBAL.sql_mode;

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND (
       (TABLE_NAME = 'vessel_licenses' AND COLUMN_NAME IN ('expiry_date', 'manual_deactivated'))
    OR (TABLE_NAME = 'vessel_snapshot' AND COLUMN_NAME = 'license_expiry_date')
    OR (TABLE_NAME = 'vessel_master' AND COLUMN_NAME = 'manual_deactivated')
  )
ORDER BY TABLE_NAME, COLUMN_NAME;

SELECT is_active, COUNT(*) AS total
FROM vessel_licenses
GROUP BY is_active;

SELECT is_active, manual_deactivated, COUNT(*) AS total
FROM vessel_master
WHERE deleted_at IS NULL AND flag_country = 'MYANMAR'
GROUP BY is_active, manual_deactivated;
```

Import SQL ตามลำดับข้างต้น **ก่อนเปิดใช้งาน Source Code ใหม่** แล้วเปิด Vessel Master List ด้วยบัญชีเดิมที่มีสิทธิ์ เพื่อให้ Service ตรวจปรับสถานะครั้งแรก จากนั้นตรวจจำนวนและ Audit เทียบข้อมูลก่อนทำ

DDL ของ MariaDB/MySQL มี Implicit Commit จึงไม่ควรอาศัย Transaction ปกติเพื่อ Rollback การเพิ่มคอลัมน์ หากขั้นตอนเพิ่มคอลัมน์ขัดข้องหรือถูกหยุดกลางทาง ให้หยุดการ Deploy และตรวจ Column/Audit/ข้อมูลสำรองก่อนทำต่อ อย่าเปิดเว็บด้วย Code ใหม่ขณะ Schema ยังไม่ครบ

## 6. ผลทดสอบ Source Code และ Database

ฐานทดสอบสร้างชื่อสุ่ม `urans_test_status_<12 hex>` บน Local เท่านั้น ใช้ Session `STRICT_TRANS_TABLES` และเวลา `+07:00` ไม่เปลี่ยน Global Mode

| # | กรณีตามข้อกำหนด | ผล | หลักฐาน |
|---|---|---|---|
| 1 | หมดอายุเมื่อวาน | PASS | MariaDB แยก: ใบอนุญาตและเรือไม่ใช้งาน |
| 2 | หมดอายุวันนี้ | PASS | ยังใช้งาน และจำลองข้ามเที่ยงคืนไทยโดยวันที่ UTC ยังเดิม |
| 3 | หมดอายุอนาคต | PASS | ใช้งานเมื่อไม่ถูกระงับ |
| 4 | ไม่มีวันหมดอายุ | PASS | NULL ไม่ใช้งาน ไม่สร้างวันสมมติ |
| 5 | เรือมีหลายใบต่างสถานะ | PASS | มีใบที่ใช้ได้อย่างน้อยหนึ่งใบทำให้เรือใช้งาน |
| 6 | ไม่มีใบที่ใช้ได้ | PASS | รวมกรณีไม่มี License record |
| 7 | ระงับ/ยกเลิกระงับใบอนุญาต | PASS | ตรวจ Manual flag และ Effective status รวมวันหมดอายุ/NULL |
| 8 | ระงับ/ยกเลิกระงับเรือ | PASS | ไม่เปลี่ยนใบอนุญาต และไม่เปิดเรือที่ยังถูกระงับอัตโนมัติ |
| 9 | ต่ออายุใบที่หมดอายุ | PASS | กลับมาใช้งานเมื่อไม่ถูกระงับ |
| 10 | ต่ออายุใบที่ถูกระงับ | PASS | ยังคงระงับ รวม Import จริงบนเว็บทดสอบ |
| 11 | หมดอายุตามเวลาโดยไม่ Import | PASS | จำลองวันที่ผ่านไปและเรียก Service โดยไม่ Import; ไม่ได้รอเวลาจริง 24 ชั่วโมง |
| 12 | เปิด/ตรวจซ้ำโดยสถานะไม่เปลี่ยน | PASS | เรียกซ้ำ 5 ครั้งและเปิด List ซ้ำ ไม่เพิ่ม Status Audit |
| 13 | Audit Log | PASS | ตรวจ Entity, เหตุผล, old/new, Idempotency และ 850 รายการบน Local |
| 14a | ข้อมูลย้อนหลังและเอกสารที่มีไฟล์จริง | PASS | Historical Notification View/Edit/POST, PPS source history, Import history และ PDF byte hash บนเว็บทดสอบ |
| 14b | ไฟล์เอกสารแนบเดิม 4 รายการบน Local | FAIL | มี Metadata แต่ไฟล์บน Storage หายทั้งหมด; นอกขอบเขต ไม่แก้ไข |
| 15 | Dashboard/Statistics | PASS | Browser Local แสดงเรือใช้งาน 14/ใบอนุญาตใช้งาน 14 ตรง DB |
| 16 | Compliance/PPS/Notification | PASS | HTTP ที่ Login จริงปฏิเสธเรือไม่มีสิทธิ์ รับเรือที่ใช้ได้ และคงประวัติ |
| 17 | ประสิทธิภาพ | PASS | Local ตรวจซ้ำประมาณ 18-23 ms; DB แยกขนาด 1,000 ลำ 42.58 ms ต่ำกว่าเกณฑ์ทดสอบ 1,000 ms |
| 18 | รัน Migration ซ้ำ | PASS | DB แยกและ Local จริง ไม่มี Manual hold/Audit เพิ่มผิดพลาด |
| 19 | Transaction/Rollback | PASS | สร้าง Trigger ให้ Audit ล้มเหลวเฉพาะ DB ทดสอบ ตรวจ License/Vessel/Audit Rollback และ Caller transaction |

การทดสอบจำลองข้ามเที่ยงคืนตรวจเงื่อนไขเวลาไทยโดยใช้วันหมดอายุเดิม ส่วนการทดสอบไม่ Import ตรวจผ่าน Service/ฐานข้อมูลจริงใน DB แยก ไม่ได้เปลี่ยนนาฬิการะบบ

ชุดทดสอบเดิมที่รันเพิ่ม:

- `tests/vessel_license_expiry_validation.php`: PASS
- `tests/vessel_status_display_validation.php`: PASS
- `tests/vessel_data_validation.php`: PASS
- PHP Lint ทุกไฟล์ PHP ที่แก้/เพิ่ม: PASS
- `git diff --check`: PASS

## 7. ผลผ่านหน้าเว็บจริง

URL Local จริงคือ `http://localhost/URANS/` ใช้ Session ผู้ใช้เดิม ไม่เปลี่ยน Role/Permission

| รายการ | ผล | รายละเอียด |
|---|---|---|
| Vessel Master List | PASS | Browser อ่านครบ 423 ลำ: ใช้งาน 14/ไม่ใช้งาน 409 เปิดซ้ำได้ |
| เทียบ List กับ DB | PASS | แผนที่ ID:status ทุกลำให้ SHA256 ตรงกัน `ec3a84396c8e916dfaf8e76abe237ed74509e8241956dcdc17254fb4f524bfe5` |
| View | PASS | เรือ 937 แสดงใบอนุญาตทั้ง 3 ใบไม่ใช้งาน พร้อมรักษา Manual hold ใบ 446 |
| Edit | PASS | เรือ 522 แสดง `TMKC-023`; เรือ 937 ไม่มีใบใช้งานจึงแสดงขีด ไม่ใช่ License เก่าที่หมดสิทธิ์ |
| Import ผ่านเว็บทดสอบ | PASS | XLSX 3 แถว: เพิ่มเรือ/ใบอนุญาตใช้ได้, เพิ่มแบบหมดอายุ และต่ออายุใบที่ถูกระงับ; Batch SUCCESS, errors=0 |
| Import เข้าข้อมูล Local จริง | NOT VERIFIED | ไม่ POST Import เข้า DB จริงโดยไม่จำเป็น ทดสอบการเขียนบน DB แยก Strict Mode แทน |
| Dashboard/Statistics | PASS | ค่าปัจจุบันตรงฐานข้อมูล |
| ดูประวัติ | PASS | เรือไม่ใช้งานและ Batch เดิมยังเปิดได้ รวม Notification/PPS ในเว็บแยก |
| Notification Lookup | PASS | Browser/HTTP ได้เฉพาะเรือที่ใช้ได้ และใบที่ใช้ได้ในเรือหลายใบ |
| Compliance | PASS | เรือไม่มีสิทธิ์ 422/ok=false; เรือมีสิทธิ์ 200/ok=true |
| PPS Mapping | PASS | Browser เปิดหน้าได้; HTTP ปฏิเสธ inactive POST รับ active POST และคง source identity |
| PDF ของเรือ/ใบอนุญาตไม่ใช้งานใน DB แยก | PASS | Browser ได้ 200/application/pdf และ SHA256 ตรงไฟล์ต้นฉบับ |
| เอกสารแนบเดิมบน Local | FAIL | 404/503 จากไฟล์จริงหาย 4 ไฟล์ ไม่ใช่กฎสถานะที่ปิดสิทธิ์ |
| Error หลัง Migration ในส่วนที่แก้ | PASS | ไม่พบ Runtime PHP/SQL/JavaScript error ใหม่จากส่วนสถานะในการตรวจครั้งสุดท้าย แยก Resource error ของเอกสารหายออกต่างหาก |
| การหยุดใช้สถานะเมื่อ Reconcile ล้มเหลว | PASS | Inject Audit failure ใน DB แยก: List/Compliance หยุดที่ Error ไม่คืนสถานะสำเร็จ; Lookup คืน 500 และ DB Rollback |
| IIS/Windows Server | NOT VERIFIED | ไม่ดำเนินการบน Server ตามข้อกำหนด |

ข้อสังเกตการ Inject error: ใน Development fixture หน้า List/Compliance ที่หยุดด้วย Exception มี HTTP 200 จากกลไกจัดการข้อผิดพลาดเดิม แต่ไม่มีผลลัพธ์สถานะสำเร็จหรือข้อมูลสถานะเก่าถูกนำไปใช้ ส่วน Lookup คืน 500 ไม่ได้แก้ระบบ Global error handling นอกขอบเขต

## 8. ระยะเวลา

วัดเฉพาะเวลาการตรวจ/ปรับสถานะ ไม่ใช่ Page load time ทั้งหน้า:

- Local จริงครั้งแรก: **701.76 ms** สำหรับ 455 License changes + 395 Vessel changes และ Audit 850 รายการ
- Local จริงเมื่อไม่เปลี่ยน: **19.37, 18.77, 18.28, 23.25, 20.14 ms**
- Strict DB แยกที่ Restore เต็มในการรันล่าสุด: ครั้งแรก **984.03 ms**, ตรวจซ้ำ min/mean/max **19.45/20.39/22.63 ms**
- Strict DB แยกขยายเป็น 1,000 ลำ ตรวจแบบไม่เปลี่ยน: **42.58 ms**

เป็นค่าบนเครื่องพัฒนา ไม่รับรองเวลา IIS/Server ที่ยังไม่ได้ทดสอบ การปรับครั้งแรกมีต้นทุน Audit สูงกว่าการตรวจซ้ำ

## 9. ผลกระทบ ข้อผิดพลาด และข้อจำกัด

### ข้อมูลเดิม

- ไม่เปลี่ยน Primary Key, ไม่ Hard Delete, ไม่แก้ `data_status`, ไม่เปลี่ยนวันหมดอายุหรือข้อมูลประวัติเดิม
- เปลี่ยนเฉพาะสถานะจริง, Manual hold ที่เพิ่มเพื่อรักษาการระงับเดิม, `updated_at` ของรายการที่เปลี่ยน และ Audit ที่เกี่ยวข้อง
- เปรียบเทียบคอลัมน์ที่ต้องคงเดิมทุกตารางกับสำรองก่อน Apply ครบ 47 ตาราง รวมประวัติ Audit เดิมและ Primary Key ตรงกัน
- การเข้าหน้าเว็บสร้าง Login/Logout Audit ตามพฤติกรรมเดิม ไม่ลบหรือย้อน Audit เหล่านี้

### ปัญหาภายในขอบเขตที่แก้และทดสอบซ้ำ

- ปุ่มเดิมอิง `is_active` จนแยกการหมดอายุกับการระงับไม่ได้: เปลี่ยนมาใช้ Manual hold สำหรับคำสั่ง และ Effective status สำหรับป้าย
- การเปิดใช้ใบอนุญาตที่หมดอายุ/NULL: ตรวจวันหมดอายุเสมอ
- ผู้ใช้ส่วนอื่นเห็นสถานะเก่าโดยไม่เปิด List: เพิ่มจุดเรียก Service และตรวจใน Transaction ของรายการใหม่
- ระหว่างทดสอบพบ Parameter binding ของ Notification Edit ไม่ตรง Query: แก้แล้ว HTTP ประวัติและการบันทึกซ้ำผ่าน
- ระหว่างพัฒนามี Request จากผู้ใช้อื่นก่อนเพิ่มคอลัมน์ใหม่ ทำให้เกิด missing `manual_deactivated` ใน Log ช่วงก่อน Migration; หลัง Apply และตรวจ Connection ใหม่ไม่เกิดซ้ำ จึงต้อง Deploy Schema ก่อน Code และใช้ Maintenance window บน Server
- การตั้งค่า Route/Working directory ของเว็บทดสอบ: แก้เฉพาะ Fixture ให้ตรงพฤติกรรมเว็บจริง แล้วทดสอบซ้ำ

### นอกขอบเขตและยังไม่ยืนยัน

- เอกสารแนบเก่า 4 ไฟล์หายจาก Storage: ไม่กู้คืน ไม่แก้ Metadata/Configuration และไม่รายงาน PASS
- ปัญหา GT ว่างของ Import ไม่แก้ไขตามข้อกำหนด
- ข้อความแจ้งเตือนเก่ายังคงมี SQL Error จาก Import ก่อนเพิ่มคอลัมน์ในงานก่อนหน้า เป็นประวัติเดิม ไม่ลบหรือแก้ให้ดูเหมือนไม่เคยผิดพลาด
- ไม่ทดสอบการรอเวลาจริงครบหนึ่งวัน ใช้การจำลองวัน/ขอบเขตเที่ยงคืนและ Request โดยไม่ Import แทน
- ไม่ Load test ผู้ใช้พร้อมกันจำนวนมาก และไม่รับรองประสิทธิภาพ Server จากตัวเลข Local
- ไม่ทดสอบ Production/IIS หรือกรณี Import ที่ไม่เกี่ยวข้องทั้งหมด ไม่มีการขยายขอบเขตไปแก้ระบบอื่น

## 10. คำสั่งทดสอบซ้ำบนเครื่องพัฒนา

```powershell
Set-Location 'C:\xampp\htdocs\urans'
$php = 'C:\xampp\php\php.exe'

& $php tests\vessel_license_expiry_validation.php
& $php tests\vessel_status_display_validation.php
& $php tests\vessel_data_validation.php

& $php tests\vessel_status_strict_validation.php --backup `
  'C:\xampp\backups\urans\20261130_170009_license_status\urans_before_license_status.sql'
```

ชุด Strict สร้าง DB แยกชื่อสุ่มและลบเฉพาะ DB ของรอบนั้นใน `finally` ไม่เปลี่ยน SQL Mode จริง ต้องใช้สำรองพร้อม `baseline.json` ที่เป็นคู่กัน

สำหรับเว็บทดสอบ ให้รัน Strict test พร้อม `--keep` ก่อน แล้วใช้ชื่อ DB ที่ชุดทดสอบแสดง:

```powershell
# ตัวอย่างรูปแบบ ไม่ใช่ชื่อ DB เดิมที่ยังเปิดใช้งานอยู่
& $php tests\vessel_status_strict_validation.php --backup `
  'C:\xampp\backups\urans\20261130_170009_license_status\urans_before_license_status.sql' --keep

# แทนค่าชื่อด้วย TEST_DATABASE ที่ได้จากคำสั่งก่อนหน้า
$testDb = 'urans_test_status_<12 hex>'
& $php tests\vessel_status_web_fixture.php --prepare $testDb
$fixture = Join-Path $env:TEMP $testDb

# เปิดอีก PowerShell เพื่อรัน Server ชั่วคราว และหยุดด้วย Ctrl+C หลังทดสอบ
& $php tests\vessel_status_web_fixture.php --serve $fixture

# รันใน PowerShell อีกหน้าต่าง
& $php tests\vessel_status_web_fixture.php --check $fixture
```

Fixture สำเนา PHP และใช้ DB แยก ไม่สำเนา `.env`; บัญชี Synthetic อยู่เฉพาะ DB ทดสอบ Source Code ที่แก้หลัง `--prepare` จะไม่ปรากฏในสำเนาโดยอัตโนมัติ จึงต้องสร้าง Fixture ใหม่เมื่อต้องทดสอบ Code รุ่นใหม่

หลังทดสอบต้องหยุด Server, ตรวจและลบเฉพาะ DB ชื่อสุ่มกับโฟลเดอร์ Fixture ที่สร้างในรอบนั้น ห้ามใช้ Wildcard ลบฐานข้อมูลหรือโฟลเดอร์ โฟลเดอร์สำรองและหลักฐานผลตรวจต้องเก็บไว้

รอบส่งมอบนี้หยุด HTTP Fixture แล้ว ตรวจว่า Port ไม่รับการเชื่อมต่อ และลบเฉพาะ DB/โฟลเดอร์ชั่วคราวที่สร้างสำหรับทดสอบเรียบร้อย โดยเก็บไฟล์สำรองและผลตรวจไว้

## 11. สถานะส่งมอบ

แก้ไขและ Apply Local จริงแล้ว ผลทดสอบสถานะหลักผ่านตามรายการข้างต้น โดยมี FAIL/NOT VERIFIED ที่เปิดเผยไว้ ไม่รวมไฟล์ Excel ของผู้ใช้ ไม่รวมข้อมูลสำรอง Dataset/Model หรือ Cache ในการเปลี่ยนแปลง Source Code นี้

ยังไม่ Commit และไม่ Push รอผู้ใช้อนุมัติขั้นตอนถัดไป
