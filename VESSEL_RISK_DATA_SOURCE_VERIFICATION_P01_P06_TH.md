# รายงานตรวจสอบแหล่งข้อมูล Vessel Risk V2: P01–P06

วันที่ 1 ธันวาคม 2026  
สถานะ: **P01–P06 ยัง BLOCKED; ยังใช้แหล่งข้อมูลจริงให้ LOW โดยอัตโนมัติไม่ได้; V2 Live OFF**

## 1. ขอบเขตและข้อสรุป

ตรวจ schema, source code, business logic และข้อมูลรวมในฐานข้อมูล local `urans` แบบ read-only เฉพาะ P01–P06 เพื่อประเมินความพร้อมของแหล่งข้อมูล ไม่ใช่การทดสอบ System Verification หรืออนุมัติใช้งานจริง ไม่มีการแก้ source code หรือข้อมูลฐานข้อมูล ไม่มี migration, Commit หรือ Push และไม่ได้ดำเนินการ P07–P09, ML, Label Pipeline หรือ Transshipment Risk ค่า `LIVE_ENABLED` ใน [VesselRiskFeature.php](private/classes/VesselRiskFeature.php) ยังคงเป็น `false`

ผลสำคัญ:

1. พบ compliance 6 รายการของเรือ 2 ลำ ทั้งหมด `UNVERIFIED` และไม่มีรายการที่สถานะปัจจุบัน `ACTIVE` จึงไม่มีแถวที่ผ่านตัวกรอง **ทดลองสำรวจ** `ACTIVE AND VERIFIED` ขณะตรวจ ทั้งนี้ตัวกรองยังไม่ใช่ source contract ที่อนุมัติ และจำนวนศูนย์ไม่พิสูจน์ว่าไม่มีประวัติที่เกี่ยวข้องจริงหรือไม่มีประวัติ ณ T ในอดีต
2. ข้อมูลปัจจุบันพบ P02 group ซ้อน P03 type 1 แถว และ type P03 กับ flag ขัดกัน 1 แถว แถวดังกล่าวเป็น `CANCELLED/UNVERIFIED` จึงเป็นหลักฐานความเสี่ยงของ mapping ไม่ใช่เหตุที่ผ่านตัวกรองทดลอง ส่วนการซ้ำของเหตุจริงที่ถูกบันทึกต่างแถวยังสรุปไม่ได้
3. พบโครงสร้างเก็บ verification/case status history และ audit before/after แต่ยังไม่มีหลักฐานว่าเก็บการยืนยันและ revision ทุกทางอย่างครบถ้วนตามเวลาประเมิน (T) รวมถึงไม่มีสถานะกัก/ปล่อยและเพิกถอน/ใบอนุญาตใหม่ที่พิสูจน์ได้ ณ T
4. [Source Adapter](private/classes/VesselRiskSourceAdapter.php) คืน `BLOCKED` สำหรับ P01–P06 โดยยังไม่ได้สืบค้น compliance; [strict freeze gate](private/classes/VesselRiskAssessmentV2Service.php) รับเฉพาะ payload `BLOCKED` จึงยังไม่มีเส้นทางนำผล `READY` จาก source จริงเข้าสู่การประเมิน

Cold Start ที่อนุมัติยังคงเดิม: เมื่อตรวจประวัติที่บันทึกไว้ครบตาม contract ได้สำเร็จและไม่พบ ให้ LOW โดยไม่รอสะสม 12 เดือนและไม่ให้เจ้าหน้าที่รับรองการไม่มีประวัติรายลำ; ต้องรวมประวัติก่อน Baseline ที่ตรวจสอบยืนยันได้ด้วย หากเข้าถึงไม่ได้ ระบุเรือไม่ได้ หรือข้อมูลจำเป็น/contract/PIT ไม่ยืนยัน ให้ N/A พร้อมเหตุผล ไม่แปลงความไม่แน่นอนเป็น LOW. LOW ไม่ใช่การยกเว้นการตรวจเรือ ดู [รายงาน Cold Start](VESSEL_RISK_COLD_START_IMPLEMENTATION_REPORT_TH.md) และ [Design](VESSEL_RISK_IMPLEMENTATION_DESIGN_TH.md)

## 2. วิธีตรวจและขอบเขตของตัวเลข

- ใช้ PDO ต่อ MariaDB 10.4.32 ในฐาน `urans` ด้วย `REPEATABLE READ` และ `SET TRANSACTION READ ONLY`; อ่าน `information_schema` และผลรวมแบบไม่เปิดเผยข้อมูลรายบุคคล หลาย transaction อิสระ เริ่มเวลา 12:59 และมีการตรวจเวลาอีกครั้ง 13:01 วันที่ 1 ธันวาคม 2026 เวลา DB `SYSTEM` ซึ่งตรวจพบ `Asia/Bangkok` (UTC+07:00) แต่ละ transaction มี snapshot ของตน จึงไม่อ้างว่าเป็น snapshot เดียวตลอดช่วง
- อ่าน source code และ metadata เท่านั้น ไม่เรียก `VesselLicenseStatusService::hasActiveLicenseWithValidExpiry()` ซึ่งมีการ sync และอาจเขียนข้อมูล; ไม่เรียก route ที่เปลี่ยนข้อมูล
- ตัวเลขเป็นสถานะปัจจุบันในช่วงตรวจ ไม่ใช่การรับรองความครบของแหล่งข้อมูล ความถูกต้องของทุกแถว หรือสภาพของฐานข้อมูลในอดีต ณ T. `ACTIVE + VERIFIED` ใช้เปรียบเทียบเชิงสำรวจเท่านั้น; ไม่ตัดสินสถานะของเรือรายลำจากตัวเลขรวม
- Query overlap ตรวจทั้ง 6 แถว รวมสถานะที่ไม่ eligible; การพบ overlap เป็นข้อเท็จจริงของข้อมูลที่ตรวจ ไม่ใช่การยืนยันการนับซ้ำในผลประเมินจริง ขณะที่ผล overlap ในชุด `ACTIVE + VERIFIED` เป็นศูนย์เพราะชุดนั้นว่าง ไม่ใช่หลักฐานว่า mapping ถูกต้อง

ตัวอย่าง query read-only สำหรับตรวจซ้ำจำนวนสถานะและ type/flag โดยผลอาจเปลี่ยนเมื่อข้อมูลเปลี่ยน:

```sql
SELECT r.record_group, r.record_status, r.verification_status,
       t.record_code, r.port_entry_denied_flag,
       r.vessel_detained_flag, r.license_revoked_flag, COUNT(*) AS n
FROM vessel_compliance_records r
LEFT JOIN ref_compliance_record_types t ON t.id = r.record_type_id
GROUP BY r.record_group, r.record_status, r.verification_status,
         t.record_code, r.port_entry_denied_flag,
         r.vessel_detained_flag, r.license_revoked_flag;

SELECT COUNT(*) AS records, COUNT(DISTINCT vessel_master_id) AS vessels
FROM vessel_compliance_records
WHERE record_status = 'ACTIVE' AND verification_status = 'VERIFIED';
```

## 3. โครงสร้างและกลไกที่ตรวจ

| แหล่งข้อมูล | หลักฐานและข้อจำกัด |
| --- | --- |
| `vessel_master` | 423 ลำ ไม่ถูก soft-delete ทั้งหมดเป็น `flag_country=MYANMAR`; 14 แถว `is_active=1`. ใช้ `id` เชื่อม record; identity ต้องยืนยันได้ ณ T ไม่ใช้ชื่อเรืออย่างเดียว |
| `vessel_compliance_records` | `id`, `vessel_master_id`, `record_type_id`, `record_group`, `record_date` เป็น DATE, `detected_date` เป็น DATE nullable, `record_status`, `verification_status`, `case_status`, flags, `created_at`, `updated_at` และ source/case reference. ทั้ง 6 แถวเป็น `source_type=MANUAL`; `record_date` ทุกแถวคือ 2026-08-02; `detected_date` เป็น NULL ทั้ง 6; ทุกแถวมี `updated_at`. `created_at` อยู่ระหว่าง 16:20:08–16:49:14 วันที่เดียวกัน |
| `ref_compliance_record_types` | เชื่อมด้วย `record_type_id=id`; มี `record_group`, `record_code`, `is_active`. `PORT_ENTRY_DENIED`, `VESSEL_DETAINED`, `LICENSE_REVOKED` ทั้งสามอยู่กลุ่ม `ADMINISTRATIVE_ACTION` และ active. สถานะ active ของ type ปัจจุบันเป็นการตั้งค่าประเภท ไม่พิสูจน์สถานะหรือความถูกต้องย้อนหลังของเหตุ; `default_score` ไม่ใช่คะแนน Vessel Risk V2 |
| `vessel_licenses` | เชื่อม `vessel_id=vessel_master.id`; 470 แถวของ 422 ลำ, 442 แถวไม่มี `expiry_date`, `is_active=1` 14 แถว และ `manual_deactivated=1` 1 แถว. 14 ลำมีแถว active, ไม่ manual-deactivated และ expiry ไม่ก่อนวันปัจจุบันตาม DB; 1 ใน 423 ลำไม่มี license row และ 43 ลำมีหลายแถว. จำนวนนี้ไม่พิสูจน์ valid replacement ณ T |
| `vessel_compliance_status_history` | มี `compliance_record_id`, old/new `verification_status`, old/new `case_status`, `changed_at` และผู้เปลี่ยน แต่พบ 0 แถว และค้นไม่พบ writer ใน repository ที่ตรวจหรือ trigger ของตาราง compliance ที่ตรวจ. ไม่มี field old/new `record_status` หรือ full event revision ในตารางนี้ การมี schema ไม่พิสูจน์ workflow ที่ใช้งานหรือ known-at |
| `vessel_compliance_attachments` | มี `compliance_record_id`, ประเภทเอกสาร, `is_active`, `uploaded_at` แต่พบ 0 แถว; การมีไฟล์แนบไม่ใช่หลักฐานยืนยันเหตุหรือเวลาที่เหตุได้รับการยืนยันโดยอัตโนมัติ |
| `audit_logs` | สำหรับ `target_table=vessel_compliance_records` พบ CREATE 6, UPDATE 3, CANCEL 5, DELETE 1; ทั้ง 15 description มี before/after ที่ตรวจแยกแล้วเป็น JSON ถูกต้องตามรูปแบบปัจจุบัน แต่ยังไม่ได้พิสูจน์ว่า audit ครอบคลุมทุกช่องทาง/การแก้ไข หรือเรียงและ reconstruct ณ T ได้ครบ. `record_id` เป็น INT ขณะที่ compliance ID เป็น BIGINT UNSIGNED จึงต้องตรวจความสามารถอ้างอิงในช่วง ID จริงก่อนพึ่งเป็น contract |
| `vessel_snapshot`, `vessel_version_log` | snapshot import 547 แถว เชื่อม vessel 493 และมีวันหมดอายุ 29; version log 0 แถว. Snapshot มีข้อมูลใบอนุญาตจาก import แต่การมี row/expiry อย่างเดียวไม่พิสูจน์ issued-valid-from, revocation หรือ valid replacement ที่ยืนยันก่อน T |

Metadata ที่ตรวจไม่พบ foreign key แบบประกาศบน `vessel_compliance_records`, `vessel_compliance_status_history`, `vessel_compliance_attachments` และ `vessel_licenses`; ความเชื่อมโยงข้างต้นจึงเป็น logical reference. ใน snapshot ที่ตรวจ ไม่พบ compliance หรือ license ที่ชี้ master หาย/ถูก soft-delete และไม่พบ compliance ที่ชี้ type หายหรือ group ไม่ตรง type แต่ตัวอย่างนี้ไม่รับรองข้อมูลในอนาคตหรือ identity ณ T. Compliance และ type มีเฉพาะ PRIMARY index; license มี index `(vessel_id,is_active,expiry_date)` นอกเหนือจาก PRIMARY. ไม่เปลี่ยน PK หรือ index ในรอบนี้

[ComplianceRecordService](private/classes/ComplianceRecordService.php) ตรวจ vessel/type/group, สร้าง record ด้วย `UNVERIFIED` และ `ACTIVE`, แก้ field สำคัญและสถานะในแถวเดิมได้. หน้า [add](public/compliance_records/add.php), [edit](public/compliance_records/edit.php), [cancel](public/compliance_records/cancel.php) และ [delete](public/compliance_records/delete.php) บันทึก audit before/after ใน transaction ของ workflow ที่ตรวจ. มี `canVerify` ใน [permission service](private/classes/CompliancePermissionService.php) แต่การมี permission ไม่ใช่หลักฐานว่ามี workflow ยืนยัน: ไม่พบ writer ที่เปลี่ยน `verification_status` เป็น `VERIFIED` ใน PHP และ trigger ที่ตรวจ; ไม่ตัดความเป็นไปได้ของช่องทางภายนอก repository ที่ยังไม่ได้ตรวจ

## 4. สรุปราย Parameter

ในตาราง จำนวนทุกสถานะเป็นการนับชนิด/กลุ่มตามที่ระบุ ไม่ใช่จำนวนเหตุที่ผ่านเกณฑ์ ส่วน `ACTIVE+VERIFIED` นับสถานะปัจจุบันตามตัวกรองทดลอง ซึ่งเป็น 0 ทุกกรณี. ความพร้อมของ source **แต่ละ P เป็น BLOCKED** ไม่ใช่ผล LOW ของเรือ

| P | แหล่ง candidate และการเชื่อมเรือ | จำนวนทุกสถานะ / `ACTIVE+VERIFIED` | ประเภท/สถานะที่ประเมินได้และข้อขัดข้อง | เงื่อนไขขั้นต่ำก่อน READY |
| --- | --- | --- | --- | --- |
| **P01 Legal Violation** | compliance `record_group=LEGAL_VIOLATION`, type ผ่าน `record_type_id`, เชื่อม `vessel_master_id` | 1 / 0; ชนิด `ILLEGAL_FISHING`, `CANCELLED/UNVERIFIED`, `case_status=REPORTED` | ตัวกรองสำรวจไม่ทำให้ `REPORTED` หรือ `VERIFIED` เท่ากับคำวินิจฉัยว่ากระทำผิด ต้องยืนยันชนิดและสถานะคดีที่นับจากเจ้าของงานกฎหมาย รวมทั้งเวลาและ revision | อนุมัติ contract กฎหมาย/สถานะและขอบเขต source; พิสูจน์ event, verification, identity, revisions และการสืบค้น ณ T ตามข้อ 5–7 |
| **P02 Administrative Action** | compliance `record_group=ADMINISTRATIVE_ACTION`, type และ flags; เชื่อม `vessel_master_id` | 1 / 0; เป็น `PORT_ENTRY_DENIED`, `CANCELLED/UNVERIFIED`, `UNDER_INVESTIGATION` | กลุ่มรวม P03–P05; ตามคำสั่งป้องกันนับซ้ำต้องไม่นำเหตุเดียวกันที่เข้า P03–P05 มานับ P02 ด้วย. [Evaluator](private/classes/VesselRiskEvaluatorV2.php) จำลองตัดตาม `event_types` แต่ source จริงยังไม่ได้สร้าง mapping นี้ | นอกจากข้อร่วม ต้องยืนยัน normalisation ของ type/flags และ identity ของเหตุ รวมวิธีจัดการเหตุเดียวกันต่างแถว; ชุดชนิด/สถานะ P02 อื่นต้องยืนยัน ไม่แก้น้ำหนักหรือ threshold |
| **P03 Port Entry Denial** | type `PORT_ENTRY_DENIED` และ `port_entry_denied_flag` ใน compliance | type 1, flag 1 จำนวน 0 / 0; type=1 แต่ flag=0 1 แถว | แถว type ตรงแต่ flag ขัดกันและถูกยกเลิก/ยังไม่ยืนยัน จึงยังใช้ตัดสินว่า flag หรือ type ต้องชนะไม่ได้ | ยืนยันความหมายของ type/flag และหลักฐานการปฏิเสธ; กรณีขัดกันหรือเชื่อมเหตุไม่ได้ให้ BLOCKED/N/A จนแก้ที่มาได้; ต้องป้องกันซ้ำกับ P02 |
| **P04 Vessel Detention** | type `VESSEL_DETAINED` และ `vessel_detained_flag` ใน compliance | type 0, flag 1 จำนวน 0 / 0 | ไม่พบแถวกักใน snapshot; flag ประวัติหรือ `case_status=CLOSED` ไม่ยืนยันสถานะกัก/ปล่อย ณ T และการไม่พบแถวไม่พิสูจน์ว่าไม่ได้ถูกกัก | ต้องพิสูจน์เหตุและสถานะกัก/ปล่อยที่มีผล ณ T และทราบก่อน T พร้อมหลักฐานและช่วงเวลา; เมื่อยืนยันกำลังกัก คง mandatory override HIGH; หากมีเหตุเก่าต้องยืนยันสถานะหลังเหตุ |
| **P05 License Revocation** | type `LICENSE_REVOKED`, `license_revoked_flag` ใน compliance และ `vessel_licenses.vessel_id` | type 0, flag 1 จำนวน 0 / 0 | ไม่มีแถวเพิกถอนใน snapshot; `is_active`, `expiry_date`, `manual_deactivated` เป็นสถานะปัจจุบัน ไม่พิสูจน์คำสั่งเพิกถอนหรือใบอนุญาตใหม่ที่มีผล ณ T. ไม่พบ license row ไม่เท่ากับถูกเพิกถอน | ต้องพิสูจน์คำสั่งเพิกถอนและสถานะใบอนุญาตใหม่ที่ใช้ได้กับเรือลำเดียวกัน ณ T; เมื่อยืนยันเพิกถอนและไม่มี valid replacement คง mandatory override HIGH |
| **P06 Confirmed Abnormal Event** | compliance `record_group=ABNORMAL_EVENT`, type และ `verification_status`; เชื่อม `vessel_master_id` | 4 / 0: `INSPECTION_REFUSED` 2, `DOCUMENT_DISCREPANCY` 1, inactive type `RUNTIME_TEST_EVENT` 1; ทั้งหมด `UNVERIFIED`, 3 CANCELLED / 1 DELETED | `ABNORMAL_EVENT` หรือ flag อย่างเดียวไม่ใช่ confirmed event. ยังไม่มีหลักฐาน workflow/เวลายืนยันที่นำมาใช้ ณ T; active ปัจจุบันของ type ไม่ตัดสินเหตุย้อนหลัง | เจ้าของข้อมูลยืนยันรายการชนิดที่เป็น abnormal event, หลักฐาน/สถานะยืนยันและเวลาที่ทราบ; บันทึก revision และสืบค้น ณ T ได้ตามข้อร่วม ห้ามนำ anomaly ที่ยังไม่ยืนยันมาแทน confirmed event |

P01/P02/P06 แยก group ในแถวเดียวกัน แต่ไม่พิสูจน์ว่าเหตุเดียวกันไม่ถูกบันทึกซ้ำข้ามหลายแถวหรือหลาย group. ไม่พบ duplicate ตามเกณฑ์สำรวจ `ACTIVE + vessel + record_date + type` เพราะไม่มี ACTIVE row; ไม่อ้างว่าข้อมูลทั้งหมดปราศจากเหตุซ้ำ. Reference ที่มีอยู่เป็นข้อมูลช่วยตรวจ ไม่ใช่ canonical event ID ที่พิสูจน์ความเป็นเหตุเดียวกัน

## 5. เวลาเหตุ เวลารับรู้ และ Point-in-Time

- `record_date` เป็นวันที่เกิดเหตุระดับวัน ไม่ใช่ timestamp; `detected_date` เป็นวันที่ตรวจพบที่เลือกใส่ได้และปัจจุบัน NULL ทั้ง 6 ไม่ใช่เวลายืนยัน. `created_at` คือเวลาบันทึกแถว ไม่ใช่เวลาที่เหตุเกิดหรือเวลายืนยัน; `updated_at` ล่าสุดไม่ใช่ immutable revision. สถานะ `VERIFIED` ปัจจุบันเพียงอย่างเดียวไม่พิสูจน์ว่ายืนยันก่อน T
- ต้องแยก `event_at < T`, เวลาที่ระบบรับรู้/ยืนยันก่อน T, สถานะและ revision ที่ใช้ได้ ณ T. การแก้ไขหรือยกเลิกภายหลัง T ต้องไม่เปลี่ยนผลประเมินที่ freeze ไปแล้ว และไม่ใช้ข้อมูลที่ทราบหลัง T ย้อนเป็นข้อเท็จจริงก่อน T
- Design มีข้อเสนอ conservative ไม่ใช้เหตุที่มีเพียง DATE ของวันเดียวกับ T จนกว่านโยบายความละเอียดวันจะได้รับอนุมัติ. หากการตัดดังกล่าวทำให้ไม่อาจพิสูจน์ latestness หรือไม่มีประวัติ ให้ N/A ไม่ถือว่า query ว่างแล้ว LOW. ต้องตัดสินใจ date precision/timezone และขอบเขตเหตุที่เกิดหรือยืนยันใกล้ T อย่างชัดเจน
- Audit before/after และ status-history เป็นจุดเริ่มนำกลไกเดิมกลับมาใช้ แต่ต้องพิสูจน์ทุก writer, การไม่ขาด revision, ความเป็น atomic, ลำดับในเวลาละเอียดเท่ากัน, transaction visibility/commit และการอ้าง ID ก่อนสรุปว่าใช้ reconstruct ณ T ได้. Timestamp ที่บันทึกก่อน commit หรือ hash ของค่าปัจจุบันอย่างเดียวไม่พิสูจน์ว่า revision มองเห็นได้ก่อน T; หลักฐานย้อนหลังที่ไม่ครบไม่ควรถูกแต่งเติมหรืออนุมาน
- [Import ใบอนุญาต](public/vessel/import/process.php) ปรับ `license_no`, `expiry_date`, `last_seen_at`, `updated_at` ในแถวเดิม; `first_seen_at` คือเวลาที่เห็นข้อมูล ไม่ใช่วันออก/เริ่มมีผลโดยอัตโนมัติ. [License status helper](private/classes/VesselLicenseStatusService.php) ใช้สถานะและวันปัจจุบัน จำกัด flow บางส่วนที่ MYANMAR และเรียก sync ที่อาจเขียนข้อมูล จึงไม่ใช่ read-only PIT contract สำหรับ P05

## 6. แยกตรวจสำเร็จแต่ไม่พบ ออกจากตรวจไม่สำเร็จ

ปัจจุบัน source adapter ไม่ได้ query P01–P06 จึง **ยังแยกสองกรณีนี้จาก source จริงไม่ได้**; ผล `BLOCKED` ไม่ใช่การตรวจพบศูนย์. Evaluator รองรับ `history_check.completed=true`, `scope=ALL_RECORDED_HISTORY`, `reference_at=T` และ `events=[]` ใน input ที่ contract ยืนยันแล้ว แต่ผลที่ผ่านการทดสอบก่อนหน้าเป็น synthetic ไม่ใช่หลักฐาน production source

แนวทางเสนอเมื่อ contract ได้รับอนุมัติและพิสูจน์ PIT แล้ว:

1. ระบุเรือและขอบเขตแหล่งข้อมูลที่ตรวจได้แน่นอน สืบค้นทุกประวัติที่บันทึกไว้ตาม contract รวมก่อน Baseline ด้วย consistent view ที่สัมพันธ์กับ T; การรับรอง completeness เป็นข้อตกลงและหลักฐานระดับ source ไม่ใช่การให้เจ้าหน้าที่รับรองไม่มีประวัติรายลำ
2. Query สำเร็จและครบจริง ส่ง `READY`, ข้อมูลยืนยัน contract/check และ `events=[]` เมื่อไม่พบเหตุที่เข้าเกณฑ์; P04/P05 ต้องตรวจสถานะที่จำเป็นด้วย ตาม [Evaluator](private/classes/VesselRiskEvaluatorV2.php). จึงให้ LOW พร้อมข้อความ “ไม่พบประวัติที่บันทึกไว้ในระบบ” ไม่กล่าวว่า “ไม่เคยกระทำผิด”
3. Query error, สิทธิ์/การเชื่อมต่อล้มเหลว, identity กำกวม, record/verification/lifecycle หรือ revision ที่จำเป็นยืนยันไม่ได้ ให้ `BLOCKED` พร้อม reason หรือ N/A ตาม flow ไม่ใช้ catch แล้วคืน array ว่าง. หากฐานข้อมูลสำหรับบันทึกผลล้มเหลว ต้องแจ้ง failure ตาม flow ไม่อ้างว่าได้บันทึก N/A สำเร็จ
4. ในงานอนาคตต้องปรับ producer และ strict freeze ให้รับเฉพาะ `READY` ที่ผ่าน contract/PIT validation พร้อม evidence แล้ว freeze snapshot อย่างปลอดภัย โดยไม่เปิดทางให้ input ที่ไม่ยืนยันผ่าน gate; คงพฤติกรรม fail-closed และไม่แก้ P07–P09 ในรอบนี้

## 7. ข้อเสนอขั้นต่ำเพื่อปลด BLOCKED — ยังไม่ดำเนินการ

1. **ยืนยัน source contract ร่วม** โดยเจ้าของข้อมูล: ขอบเขตแหล่งข้อมูล/ระยะเวลาประวัติที่บันทึก, identity และการแก้ alias, type/flags, admissibility/case status, verification และรายการที่ถูกยกเลิกหรือแก้ไข ณ T. การยืนยันความครบระดับ source ต้องไม่เปลี่ยนเป็นการรับรองไม่มีประวัติรายลำ และ Baseline ไม่ใช่จุดตัดลบประวัติ
2. **ใช้กลไกเดิมก่อนเพิ่มโครงสร้าง**: ตรวจว่าการต่อยอด workflow เดิมให้บันทึก verified/known-at และก่อน–หลังการเปลี่ยนทุกช่องทางใน transaction เดียว โดยใช้ status history และ/หรือ audit เดิม สามารถให้ evidence แบบมี revision ที่ reconstruct ได้จริงหรือไม่. หากพิสูจน์ไม่ได้ให้เสนอเก็บข้อมูลขั้นต่ำเพิ่มเติมเฉพาะส่วนที่ขาด โดยขออนุมัติแยก ไม่เปลี่ยน PK; ห้ามอ้างว่าทราบอดีตที่ไม่มีหลักฐาน
3. **P02–P03**: ออกแบบ normalized event type จากข้อมูลและหลักฐานที่ยืนยันได้ แล้วตัดเหตุ P03–P05 ออกจาก P02 ตามคำสั่ง; ตรวจ type/flag ขัดกันและเหตุเดียวกันต่างแถวโดยไม่เดาจากข้อความหรือ ID อย่างเดียว. หากจัดกลุ่มเหตุไม่ได้ให้คง BLOCKED/N/A แทนการนับซ้ำหรือข้ามโดยไร้หลักฐาน
4. **P04**: นำบันทึกคำสั่งกักและปล่อยที่ตรวจสอบได้มาเชื่อม event กับสถานะ current ที่มี valid-from/valid-to และ known-at; ก่อนเพิ่ม field หรือ workflow ให้ตรวจว่าหลักฐาน/กลไกเดิมครอบคลุมจริงหรือไม่. แค่ compliance flag, `CLOSED` หรือไม่พบ record ไม่เพียงพอ
5. **P05**: ใช้หลักฐานคำสั่งเพิกถอนและหลักฐานใบอนุญาตใหม่ที่มีผลจริงหลังการเพิกถอนกับเรือลำเดียวกัน รวม issued/effective validity, การสิ้นสุดและ known-at. ใช้ `vessel_licenses`/import snapshot เป็นข้อมูลประกอบได้เมื่อพิสูจน์ contract แต่ไม่ใช้ current expiry/active หรือการไม่พบ license เป็นข้อสรุป ณ T
6. **P06**: ยืนยันความหมายของชนิดเหตุและจัดให้มีหลักฐานการตรวจยืนยันรายเหตุพร้อมเวลาที่ระบบทราบและ revision; ไม่เทียบการสร้าง record, การแนบเอกสาร หรือการมีสิทธิ์ verify กับการยืนยันสำเร็จ
7. หลังมีหลักฐานและได้รับอนุญาตให้พัฒนา ให้ทดสอบบน Clone เฉพาะ P01–P06: ตรวจสำเร็จแต่ไม่มีเหตุ, query/identity failure, ประวัติก่อน Baseline, type/flag ขัดกัน, เหตุซ้ำต่างแถว, event/known/cancellation/แก้ไขก่อนและหลัง T รวม transaction concurrent และ same-day ambiguity, P04 กัก/ปล่อย, P05 เพิกถอน/valid replacement, P06 ยังไม่ยืนยัน/ยืนยัน, frozen snapshot และ mandatory override. ไม่ใช้ synthetic PASS เป็นหลักฐานว่า source จริง READY

### ประเด็นขอการตัดสินใจจากเจ้าของงานก่อน implementation

- P01: ชนิดการกระทำและสถานะคดี/หลักฐานใดนับเป็นประวัติทางกฎหมาย รวมขอบเขต `REPORTED`, `UNDER_INVESTIGATION`, `CONVICTED`, `DISMISSED`, `CLOSED` โดยไม่ถือ `VERIFIED=CONVICTED` เอง
- P02–P06: ชุดประเภทและหลักฐานที่นับได้ รวมวิธี resolve type/flag ขัดกันและจับคู่เหตุเดียวกันต่างแถว; ยึดเป้าหมาย **ไม่นับเหตุ P03–P05 ซ้ำใน P02** ตามคำสั่ง ไม่เสนอเปลี่ยนน้ำหนักหรือเกณฑ์
- ผู้รับผิดชอบ source ต้องยืนยันขอบเขตประวัติที่ระบบบันทึกและความเชื่อถือของ source รวมการจัดการ record ที่ยังไม่ยืนยัน/ยกเลิก ณ T โดยไม่เพิ่มการรับรองไม่มีประวัติรายลำ
- แหล่งหลักฐานและผู้มีอำนาจยืนยันการกัก/ปล่อย, การเพิกถอน/ใบอนุญาตใหม่ที่ valid และการยืนยันเหตุผิดปกติ รวมเวลาที่มีผล/เวลาทราบและกรณีไม่มีหลักฐาน
- นโยบายสำหรับ DATE ระดับวันและเวลาเดียวกันเมื่อพิสูจน์ลำดับกับ T ไม่ได้ รวมการเข้าถึงและเก็บหลักฐานที่จำเป็นอย่างเหมาะสม; หากไม่อาจพิสูจน์ให้ N/A

การตัดสินใจเหล่านี้ไม่ใช่การอนุมัติแก้หลักเกณฑ์ น้ำหนัก คะแนน Threshold หรือ Cold Start Policy และไม่ใช่คำสั่งเปิด Live. P01–P06 คง **BLOCKED** จนพิสูจน์ contract, lifecycle ที่เกี่ยวข้อง, identity, PIT และการ freeze ได้จริง แล้วจึงเสนอพิจารณาแยก
