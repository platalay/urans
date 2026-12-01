# รายงานการพัฒนา Cold Start Policy — Vessel Risk V2

วันที่ 1 ธันวาคม 2026  
สถานะ: **ทดสอบนโยบายด้วยข้อมูลจำลองบน Clone; Source P01–P06 ยัง BLOCKED; V2 Live OFF / NOT READY**

## ขอบเขตและผลสรุป

พัฒนาตามข้อกำหนดที่อนุมัติสำหรับ Baseline Date และ P01–P06 โดยไม่เปลี่ยนน้ำหนัก คะแนน threshold, P07–P09, ML, Label Pipeline หรือ Transshipment Risk; ไม่รัน migration หรือแก้ข้อมูลบนฐานข้อมูลต้นทาง ไม่ Commit/Push. Baseline Date หลังวันที่ Effective ถูกปฏิเสธเมื่อ Publish ตามคำตอบเพิ่มเติมที่ผู้ใช้อนุมัติ; ใช้วันตาม Asia/Bangkok

ผล Cold Start ที่เป็น LOW ในรายงานนี้ใช้ **input จำลองที่ระบุว่าตรวจ source สำเร็จและ contract พร้อม** เท่านั้น ไม่ใช่หลักฐานว่า source จริงพร้อมหรือไม่มีประวัติจริง ไม่มีการเปิด V2 Live

## ตรวจ Source Adapter และแหล่งข้อมูลก่อนพัฒนา

ตรวจ [Source Adapter](private/classes/VesselRiskSourceAdapter.php), [การรับ frozen input](private/classes/VesselRiskAssessmentV2Service.php) และ schema ของ `vessel_compliance_records`, `ref_compliance_record_types`, `vessel_licenses`, `vessel_master` ด้วย `information_schema` ภายใน read-only transaction บนฐานข้อมูลต้นทางก่อนแก้ implementation; ไม่เรียก helper ที่ sync หรือแก้ข้อมูล

| Parameter | แหล่งที่ตรวจ | ช่องว่างและผล |
| --- | --- | --- |
| P01 | Compliance `record_group=LEGAL_VIOLATION`, record date/status/type/vessel | ความหมายเหตุที่นับ ความครบ และเวลา verification ที่ยืนยันก่อน T ยังไม่มี contract ที่พิสูจน์ครบ — BLOCKED |
| P02 | Compliance `ADMINISTRATIVE_ACTION`, record type/flags | ขอบเขตและ type/flag overlap กับ P03–P05 และ revision ณ T ยังไม่พิสูจน์ — BLOCKED |
| P03 | Compliance type/`port_entry_denied_flag` | ความสอดคล้องของ type/flag, admissibility และ revision ณ T ยังไม่พิสูจน์ — BLOCKED |
| P04 | Compliance type/`vessel_detained_flag` | flag เป็นประวัติ ไม่พิสูจน์คำสั่งกัก/ปล่อยที่มีผลและทราบก่อน T — BLOCKED |
| P05 | Compliance type/`license_revoked_flag`, `vessel_licenses` | ไม่พิสูจน์ revocation และ valid replacement ณ T ด้วยการไม่พบ row หรือสถานะปัจจุบันเพียงอย่างเดียว — BLOCKED |
| P06 | Compliance `ABNORMAL_EVENT` / `verification_status` | การยืนยันเหตุและเวลา known-before-T รวม revision ยังไม่พิสูจน์ — BLOCKED |

`record_date` เป็น DATE; แถว compliance มี `created_at`/`updated_at` และ verification/status ที่เปลี่ยนได้ ([การแก้ไข record](private/classes/ComplianceRecordService.php)) แต่การมี timestamp ปัจจุบันไม่ได้พิสูจน์ immutable history หรือ completeness ณ T. Baseline Date ไม่ใช่หลักฐาน source completeness. Source Adapter จริงยังคืน BLOCKED และ strict freeze ยังไม่ยอมรับ READY ที่ไม่มี contract/PIT ที่พิสูจน์แล้ว; การพัฒนารอบนี้ไม่เปลี่ยน source readiness

## การเปลี่ยนแปลง

- [Configuration](private/classes/VesselRiskConfiguration.php), [service](private/classes/VesselRiskConfigurationService.php) และ [หน้า Superuser](public/superuser/vessel_risk/index.php): บันทึก Baseline ใน canonical payload/hash ของ version เดียวร่วม P01–P06, ตรวจวันปฏิทินและเกณฑ์ 6/12 เดือน, บันทึก audit structured old/new พร้อม actor/reason; Publish ต้องมี Baseline และไม่หลังวัน Effective. Draft ว่างสร้างได้แต่ Publish ไม่ได้; ไม่มี seed หรือ Publish อัตโนมัติ
- [Evaluator](private/classes/VesselRiskEvaluatorV2.php): version ที่มี Baseline ใช้ผลตรวจสำเร็จตาม contract ซึ่งครอบคลุมประวัติที่บันทึกทั้งหมด ไม่ตัดเหตุที่ยืนยันได้ก่อน Baseline, ไม่รอ 12 เดือนและไม่ให้เจ้าหน้าที่รับรองไม่มีประวัติรายลำ. แยก `NO_RECORDED_HISTORY` จาก reason ของ source/identity/การตรวจไม่สำเร็จ; P04/P05 คง confirmed current-state override และไม่ใช้ประวัติ revocation เก่าแทนสถานะที่ยืนยันไม่ได้
- [Assessment service](private/classes/VesselRiskAssessmentV2Service.php): สำหรับ version ที่มี Baseline หากระบุตัวเรือไม่ได้ สร้าง frozen bundle ที่ BLOCKED ทุก parameter โดยไม่สร้าง ID ปลอม แล้วบันทึกผล N/A/INSUFFICIENT_DATA เมื่อฐานข้อมูลบันทึกได้; ไม่เปิดรับ READY input ที่ยังไม่ผ่าน strict gate
- [Result panel](private/shared/vessel_risk_v2_panel.php) และภาษา [ไทย](private/lang/th/vessel_risk_configuration.php)/[อังกฤษ](private/lang/en/vessel_risk_configuration.php): แสดง Baseline จาก snapshot และเหตุผล รวม “ไม่พบประวัติที่บันทึกไว้ในระบบ” และคำเตือนว่า LOW ไม่ยกเว้นการตรวจ
- [Requirements](VESSEL_RISK_REQUIREMENTS.md), [Design](VESSEL_RISK_IMPLEMENTATION_DESIGN_TH.md) และ [System Verification/Test Matrix](VESSEL_RISK_SYSTEM_VERIFICATION_REPORT_TH.md) อัปเดตตามนโยบายและหลักฐาน

Baseline เก็บใน `canonical_json` เดิมซึ่งมี hash/immutable guard อยู่แล้ว จึง **ไม่มี migration ใหม่** และไม่เปลี่ยน Primary Key. Version/snapshot เดิมที่ไม่มี field นี้ยังตรวจ hash และใช้ semantics เดิม; การเปลี่ยนวันใน Draft ใหม่ไม่ย้อนแก้ผลที่บันทึกไว้

## ผลทดสอบ

Matrix CS-01–CS-10 และขอบเขตของแต่ละ PASS อยู่ใน [รายงาน System Verification ข้อ 6.5](VESSEL_RISK_SYSTEM_VERIFICATION_REPORT_TH.md). สรุปหลักฐาน:

1. [Cold Start vectors](tests/vessel_risk_cold_start_vectors.php): ไม่มีประวัติ P01–P06, เหตุที่ยืนยันได้ก่อน Baseline, ขอบเขต 6/12 เดือน, เปลี่ยน Baseline, source/identity/check ไม่ยืนยัน, P04/P05 override และ valid replacement ผ่านด้วยข้อมูลจำลอง
2. [Clone lifecycle](tests/vessel_risk_cold_start_clone.php): Draft/hash/audit, effective schedule และ boundary Bangkok/UTC, การปฏิเสธ Baseline ที่ขาดหรือหลัง Effective, persisted synthetic results, old snapshot และ frozen retry, unidentified vessel และ source BLOCKED ผ่าน. Configuration, model และ assessment mutations ของชุดนี้อยู่ใน **temporary clone tables**
3. [Clone HTTP](tests/vessel_risk_cold_start_http.php): Superuser date field และ validation TH/EN, บันทึก Baseline ย้อนหลังพร้อม audit และปฏิเสธ Publish เมื่อ Baseline หลัง Effective ผ่าน; เหลือ Draft ทดสอบ 15–16 บน clone ไม่มีการ Publish version จริง
4. ทดสอบ renderer ของผลจำลอง TH/EN จาก snapshot รวม Baseline/no-record reason/LOW warning; targeted UI regression TH/EN และ W-08 HTTP ผ่าน
5. Pure V2 regression 59 assertions, targeted AUD-01 lifecycle และ validation ของการ Publish configuration ไม่ถูกต้องผ่าน; ไม่รัน System Verification ทั้งหมดซ้ำ
6. Independence: ทดสอบผลที่บันทึกด้วยสถานะ active model สองรายการและไม่มี active model ใน temporary `ml_models` ผลเท่ากัน; รอบนี้ไม่ได้เรียก Prepare Dataset, Train Model หรือ Publish Model จริง และไม่ได้เปลี่ยน ML/ฝึกซ้ำ
7. PHP lint ไฟล์ PHP ที่แก้/เพิ่มผ่าน; ภาษา TH/EN มี 250 keys ตรงกัน; matrix เดิมครบ 81 IDs และ Cold Start เพิ่ม 10 IDs ตรง Design; ปิด fixture server แล้ว ไม่มี listener ที่ port 18764. ตรวจแล้ว Live OFF และ hash ของ Published version #8 ตรง snapshot เก่า

## ข้อจำกัดและสิ่งที่ยังต้องดำเนินการ

- Source contract, source completeness/identity, revision/known-at และ Point-in-Time safety ของ P01–P06 ยังไม่พิสูจน์; จึงยังไม่เปิดใช้ผล LOW จาก source จริง. ต้องมี contract ที่อนุมัติและ producer/freeze ที่พิสูจน์ได้ก่อนเปลี่ยน readiness ไม่อนุมานจาก COUNT=0 หรือ Baseline
- P04/P05 ต้องมีแหล่งสถานะกัก/ปล่อย และเพิกถอน/valid replacement ที่พิสูจน์ ณ T ได้; การทดสอบ override ใช้สถานะจำลอง
- การตรวจไม่พบตัวเรือให้ N/A เมื่อสามารถบันทึก snapshot ได้; หากฐานข้อมูลสำหรับบันทึกผลล้มเหลว ระบบต้องแจ้ง failure ตาม flow เดิม ไม่สามารถรับประกันการบันทึกผล N/A
- การสลับ active model ในรอบนี้เป็นการจำลองสถานะใน temporary tables ไม่ใช่การทดสอบระบบ ML ทั้งหมด; ผลก่อนหน้าของ REG-02 ใช้ registry service บน restored clone ตามรายงาน System Verification
- UI-01 และ MIG-01 เดิมยัง NOT VERIFIED; SIM-03, PIT-03, DQ-01, DQ-02 คงสถานะเดิม และ 11 กรณีเดิมยัง BLOCKED. ไม่มีข้อสรุป production readiness จากผลจำลอง
- ก่อน deployment ต้องทดสอบ compatibility และ readiness ของสภาพแวดล้อมจริง พร้อมการอนุมัติแยก; ไม่ backfill snapshot, ไม่ Publish Configuration หรือเปิด Live โดยอัตโนมัติ
