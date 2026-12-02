# รายงาน Admin: Port Entry Records แบบอ่านอย่างเดียว

## ขอบเขตและพฤติกรรม

ดำเนินการบน Development เท่านั้น โดยใช้ฐานข้อมูล Clone
`urans_test_v2_c01d57a4e621` สำหรับการทดสอบผ่าน Browser และ Backend
ไม่ดำเนินการบน Server ไม่เปลี่ยน Schema, Primary Key, ข้อมูลเดิม หรือ Configuration ของระบบ
และยังไม่ Commit/Push

เพิ่มกลุ่ม **ข้อมูลการเข้าเทียบท่า / Port Entry Records** ใน Sidebar ของ Admin:

1. ใบแจ้งเข้าเทียบท่า / Port Entry Notification
2. น้ำหนักเบื้องต้น / Preliminary Weight
3. ท่าขึ้นสัตว์น้ำ / Landing Port
4. การควบคุมการขนถ่ายสัตว์น้ำ / Transhipment Control
5. การประเมินความเสี่ยง / Risk Assessment

ใช้หน้า List, DataTables endpoint และ Query เดิมเป็นหลัก หน้า List ของ Admin
แสดงเฉพาะ View ในคอลัมน์จัดการ สถานะงานไม่เชื่อมไปยังหน้าเพิ่มหรือประเมินใหม่
หน้า View ไม่มีฟอร์มบันทึก ช่องกรอกที่แก้ไขได้ หรือปุ่มเปลี่ยนแปลงข้อมูล
เพิ่ม Landing Port View เนื่องจากเดิมไม่มีหน้าแสดงรายละเอียดแยก
โดยอ่านท่าและผู้นำเข้าด้วยความสัมพันธ์เดียวกับฟอร์มเดิม

### การบังคับ Read-only ที่ Backend

- Notification และ Preliminary Weight ยังใช้ Inspector-only สำหรับคำสั่งเขียนเดิม
- Transhipment Control ยังคง Inspector-only สำหรับคำสั่งเขียนเดิม
- Landing Port และช่องทางเลือก Notification ปฏิเสธ Admin ก่อนเข้ากระบวนการบันทึก
  โดยคงสิทธิ์ Inspector และ Superuser ตามเดิม
- หน้า List/View ปฏิเสธคำขอเขียนของ Admin ด้วย HTTP 403
- อนุญาต POST สำหรับ DataTables ที่อ่านข้อมูลเท่านั้น ไม่ใช่การอนุญาตบันทึกข้อมูล
- การปฏิเสธผ่าน `require_role()` เดิมยังคง Redirect ตามเดิม ส่วน Read-only guard ใหม่ใช้ HTTP 403
- หน้า Landing Port View และ Risk View ใหม่ตอบ HTTP 404 พร้อมข้อความ TH/EN
  เมื่อ ID ไม่ถูกต้องหรือไม่พบรายการ ไม่แสดง SQL ดิบ
- ไม่เปลี่ยนสิทธิ์ Admin ในงาน Master Data หรือการตั้งค่าที่อยู่นอกห้าเมนูนี้

### Risk Assessment: อ่านผลที่บันทึกไว้เท่านั้น

ตามที่ยืนยันเพิ่มเติม หน้า Admin แยกออกก่อนเข้าเส้นทาง Legacy Risk Result
ซึ่งเดิมคำนวณ Rule-Based และ ML Prototype ทุกครั้งที่เปิดหน้า

- อ่านผล Vessel Risk ผ่าน `VesselRiskAssessmentService::current()` ซึ่งใช้ SELECT
- ใช้ Panel เดียวกับ Inspector แต่ไม่แสดงฟอร์ม Reassess
- แสดงสถานะและเวลาประเมิน Legacy ตามที่บันทึกไว้ แยกจากผล Vessel Risk
- แจ้งชัดเจนว่าไม่มี Snapshot รายละเอียด Rule-Based/ML Prototype
  จึงไม่แสดงและไม่คำนวณรายละเอียดเหล่านั้นใหม่
- กรณีไม่มีผล Vessel Risk จะแสดงสถานะตามข้อมูลจริง ไม่สร้างผลทดแทน
- ไม่แก้ไข Service/Evaluator ของความเสี่ยง และคง `VesselRiskFeature::LIVE_ENABLED = false`

## สภาพแวดล้อม SQL ที่ทดสอบจริง

GLOBAL ของเครื่อง Development ก่อนและหลังทดสอบเหมือนกัน:

```text
NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION
```

SESSION แบบ Strict เฉพาะเว็บทดสอบ Clone:

```text
ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION
```

SESSION สำหรับเปรียบเทียบ Non-Strict เฉพาะเว็บทดสอบ Clone:

```text
NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION
```

ไม่ใช้ `SET GLOBAL` และไม่ผ่อนปรน SQL Mode ใน Application
การตรวจครั้งนี้ไม่เชื่อมต่อ Production จึงไม่ยืนยัน SESSION ปัจจุบันของ Production
แต่ยืนยันการทำงานจริงบน MariaDB Development ภายใต้ Strict Mode รวม `ONLY_FULL_GROUP_BY`

เพื่อไม่ให้การทดสอบป้องกันการเขียนผ่านเพราะฐานข้อมูลบังคับ Read-only
เว็บทดสอบใช้ `@@SESSION.tx_read_only = 0` บน Clone:
ผลปฏิเสธจึงมาจากสิทธิ์ของ Application ไม่ใช่ Transaction Read-only ของฐานข้อมูล

## ผลการทดสอบ

| รายการ | ผล | หลักฐาน / ขอบเขต |
|---|---|---|
| Admin ทั้งห้าเมนู: List, TH/EN, Strict/Non-Strict | PASS | 20 กรณี หน้าโหลดสำเร็จและตารางมีข้อมูล แต่ละแถวมี View เพียงรายการเดียว ไม่มี Add/Edit/Delete |
| Admin View: TH/EN, Strict/Non-Strict | PASS | 24 กรณี รวมผลที่บันทึกไว้และกรณียังไม่ประเมิน ไม่มีฟอร์ม ช่องกรอกที่แก้ไขได้ หรือทางเข้าคำสั่งเขียน |
| กด Sidebar ไปยัง List แล้วกด View จริง | PASS | 10 เส้นทาง ห้าเมนูคูณ TH/EN; URL ของ View ตรงกับแถวที่เลือก |
| เปรียบเทียบข้อมูล List กับ Inspector | PASS | 100 แถวแรกต่อ endpoint จำนวน 16 การเปรียบเทียบ ครอบคลุมสี่แหล่งข้อมูล คูณ TH/EN และสอง SQL Modes |
| Snapshot V1 จริงตรงกับ Inspector | PASS | Notification 11622: HTML ของ Panel ตรงกันทั้ง TH/EN หลังตัดฟอร์ม Reassess ของ Inspector ออก; Admin มีฟอร์ม 0 ส่วน Inspector ยังคงมี 1 |
| Snapshot ที่มีอยู่และกรณีไม่มีผล | PASS | ทดสอบ V1 ที่ 11622, Snapshot ทดสอบ V2 ที่มีอยู่เดิมใน Clone ที่ 11760 และกรณียังไม่ประเมินที่ 11797; ไม่เปิด V2 Live |
| Admin Direct URL / Backend / วิธี GET, POST, PUT, DELETE | PASS | 304 คำขอถูกปฏิเสธด้วย HTTP 403 หรือ Redirect ตาม guard เดิม ครอบคลุม 15 เส้นทางเขียนและคำขอที่ไม่ใช่การอ่านบน List/View/Data endpoint |
| คำขอ Reassess ที่มี CSRF ถูกต้อง | PASS | เพิ่มอีก 4 คำขอ โดยส่ง `action=retry_vessel_risk` จริง ทั้ง TH/EN และสอง SQL Modes ได้ HTTP 403 |
| ID ผิดรูปแบบ / ไม่มีรายการ ใน View ใหม่ | PASS | 20 คำขอ ได้ HTTP 404 และข้อความตรงภาษาที่เลือก |
| เปิดหน้า Admin แล้วไม่เข้าเส้นทางคำนวณ Legacy | PASS | ไม่โหลด `HistoricalVesselFeatureService` ในคำขอของ Admin; เส้นทาง Inspector Risk Result เดิมยังโหลดตามปกติ 4 ครั้ง |
| Inspector regression เฉพาะส่วนที่เกี่ยวข้อง | PASS | 32 กรณี Browser: สี่ List, สาม View เดิม และ Legacy Risk Result คูณ TH/EN และสอง SQL Modes; สิทธิ์ Add/Edit และการแสดงผลเดิมยังอยู่ |
| ตาราง Transhipment ใน Notification View | PASS | Admin มี 7 คอลัมน์ ไม่มีลิงก์แก้ไข; Inspector คง 8 คอลัมน์และลิงก์แก้ไขสองรายการ; จำนวนช่องข้อมูลตรงหัวตาราง |
| Operational/Audit/Risk data ก่อนและหลัง | PASS | จำนวนแถวและ SHA-256 ของข้อมูลครบทุกคอลัมน์ตรงกันทั้ง 22 ตาราง |
| PHP/SQL error ในคำขอเว็บทดสอบ | PASS | 642 คำขอที่บันทึกไว้ ไม่มี PHP diagnostics หรือ SQL error ที่ทำให้หน้าทดสอบล้มเหลว |
| PHP lint / diff whitespace | PASS | ไฟล์ PHP ที่เปลี่ยนผ่าน lint และ `git diff --check` |
| Regression tests เดิมที่เกี่ยวข้อง | PASS | ผ่านห้าชุด: Task Entry 168 assertions, Topbar 76 assertions, V2/V1 rendering 63 assertions รวมทั้ง Port Access และ Form Validation |

การเปรียบเทียบ List ไม่เปรียบเทียบ HTML ของปุ่มจัดการที่ตั้งใจให้ต่างกัน
และไม่เทียบปุ่ม Assess ของ Inspector กับสถานะอ่านอย่างเดียวของ Admin
ส่วนข้อมูลเรือ วันเวลา น้ำหนัก ท่า ผู้นำเข้า ผู้ประเมิน และสถานะงานอื่นตรงกัน

ยอดรายการใน Clone ที่ DataTables รายงานตรงกันระหว่าง Admin/Inspector:

| แหล่งข้อมูล | จำนวน |
|---|---:|
| Notification / รายการสำหรับ Risk Assessment | 11,795 |
| Preliminary Weight | 10,951 |
| Landing Port | 10,942 |
| Transhipment Control | 256 |

ตัวอย่างรายการรายละเอียดที่ใช้ตรวจสอบ: Notification 11793,
Preliminary Weight 11112, Landing Port 10971 และ Transhipment Control 256
ตัวเลขเหล่านี้เป็นข้อมูล Clone ไม่ใช่การรับรองยอดข้อมูลฐานหลักหรือ Production

### หลักฐานฐานข้อมูลและ Source

เปรียบเทียบทุกแถวและทุกคอลัมน์ เรียงข้อมูลอย่างคงที่ใน 22 ตาราง
ครอบคลุม Notification และตารางลูก, Transhipment Control และตารางลูก,
Vessel Risk และ Audit Logs โดยจำนวนแถวและ SHA-256 รายตารางไม่เปลี่ยน

SHA-256 รวมของผลตรวจรายตารางก่อนและหลังตรงกัน:

```text
19a04b4bfb359bca626aede98d5a6056b9a076ac40c4c31473ca2d4188120744
```

เก็บหลักฐานใน Session workspace: `admin-readonly-before.json`,
`admin-readonly-after.json`, `admin-readonly-requests.ndjson`,
`admin-readonly-source-hashes.json` และ `admin-final-*.log`
ตรวจ Hash ของ Source ใน Repository ตรงกับเว็บสำเนาที่ทดสอบผ่าน Browser
การทดสอบไม่ได้ใช้ Trigger หรือแก้ Schema เพื่อบังคับผล

## ไฟล์ที่เปลี่ยนในงานนี้

รวม 28 ไฟล์: Application/Locale 24 ไฟล์, Tests 3 ไฟล์ และรายงานนี้ 1 ไฟล์

- [functions.php](../private/helpers/functions.php)
- [datatable EN](../private/lang/en/datatable.php), [datatable TH](../private/lang/th/datatable.php)
- [operational_records EN](../private/lang/en/operational_records.php), [operational_records TH](../private/lang/th/operational_records.php) — ใหม่
- [sidebar_admin.php](../private/shared/sidebars/sidebar_admin.php)
- [vessel_risk_panel.php](../private/shared/vessel_risk_panel.php)
- [operational_risk_read_only.php](../private/shared/operational_risk_read_only.php) — ใหม่
- Notification: [index.php](../public/inspector/notification/index.php), [data.php](../public/inspector/notification/data.php), [view.php](../public/inspector/notification/view.php), [risk_result.php](../public/inspector/notification/risk_result.php), [select_task.php](../public/inspector/notification/select_task.php)
- Preliminary Weight: [index.php](../public/inspector/preliminary_weight/index.php), [data.php](../public/inspector/preliminary_weight/data.php), [view.php](../public/inspector/preliminary_weight/view.php)
- Landing Port: [index.php](../public/inspector/notification_port/index.php), [data.php](../public/inspector/notification_port/data.php), [add.php](../public/inspector/notification_port/add.php), [edit.php](../public/inspector/notification_port/edit.php), [delete.php](../public/inspector/notification_port/delete.php), [view.php](../public/inspector/notification_port/view.php) — View เป็นไฟล์ใหม่
- Transhipment Control: [index.php](../public/transhipment_controls/index.php), [view.php](../public/transhipment_controls/view.php)
- Tests: [notification_task_entry_validation.php](../tests/notification_task_entry_validation.php), [port_access_validation.php](../tests/port_access_validation.php), [vessel_risk_v2_validation.php](../tests/vessel_risk_v2_validation.php)
- [รายงานนี้](./ADMIN_OPERATIONAL_RECORDS_READ_ONLY.md)

เพิ่มคำแปล DataTables ที่ขาดสำหรับข้อความจำนวนข้อมูลหลังกรอง
และใช้คำแปลเลขทะเบียน/สถานะบนหน้าที่ใช้ร่วมกัน ไม่แปลหรือแก้ไขชื่อและข้อมูลต้นทางในแถว
ปรับ test fixture ให้เก็บผล HTTP 403 ที่จบด้วย `exit` ได้ครบถ้วน

## ข้อจำกัดและสิ่งที่ไม่เปลี่ยน

- ไม่มี Snapshot รายละเอียด Legacy Rule-Based/ML Prototype ให้แสดงย้อนหลัง
  จึงแจ้งข้อจำกัดแทนการคำนวณใหม่ ตามทางเลือกที่ได้รับการยืนยัน
- Browser regression ของ Inspector ในรอบนี้ทดสอบการอ่าน การเข้าถึง และปุ่มตามสิทธิ์
  ไม่ได้บันทึกข้อมูลจริงของ Inspector ลง Clone เพิ่มเติม
  ส่วนการบันทึก Landing Port ทดสอบด้วย fixture SQLite เดิม และ Validation ผ่านชุด unit tests เดิม
- พบ static asset 404 เดิม เช่น SweetAlert CSS บนหน้ารายการ Landing Port/Transhipment
  ไม่ใช่ข้อผิดพลาดที่เกิดจากงานนี้และไม่ได้ขยายขอบเขตไปแก้
- ไม่ยืนยันการทำงานบน Production/IIS หรือ SQL SESSION ปัจจุบันของ Server
- ไม่แก้ไขสองไฟล์คำแปล Notification ที่มี diff ค้างอยู่ก่อนเริ่มงาน
  และไม่แตะรายงาน/Excel/PPS upload ที่ค้างใน Worktree อยู่ก่อน
- ไม่มีการ Commit, Push หรือดำเนินการบน Server
