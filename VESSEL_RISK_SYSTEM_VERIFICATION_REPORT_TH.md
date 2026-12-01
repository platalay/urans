# รายงานความคืบหน้า System Verification — Vessel Risk V2

วันที่ 1 ธันวาคม 2026  
สถานะ: **ยังไม่เสร็จ / NOT READY / ห้ามเปิด V2 Live**

## 1. Executive Summary

ดำเนินการต่อจากหลักฐานเดิมโดยไม่รัน System Verification ทั้งหมดซ้ำ แก้ SV-02 แล้ว และแก้ flow SV-01 ให้เริ่ม V2 หลัง Notification Commit ตามนิยาม T ที่อนุมัติใหม่ พร้อมทดสอบ failure isolation และ HTTP เฉพาะส่วนบน clone ผ่าน แต่ source contracts ของทั้ง 9 Parameters ยัง BLOCKED จึงยังไม่มี operational assessment ที่ใช้ข้อมูลจริง รายงานนี้เป็น **รายงานความคืบหน้า ไม่ใช่การรับรอง System Verification** และไม่ใช่ Operational Validation

| แผนเดิม 81 กรณี | Baseline | ผลปัจจุบัน |
| --- | ---: | ---: |
| PASS | 34 | 64 |
| FAIL | 0 | 0 |
| BLOCKED | 11 | 11 |
| NOT VERIFIED | 36 | 6 |

การเปลี่ยนสถานะเป็น PASS ใช้เฉพาะกรณีที่มีหลักฐานตาม design และผลทดสอบใหม่ ส่วนผลเดิมนำมาจาก [Implementation Report](VESSEL_RISK_IMPLEMENTATION_REPORT_TH.md) ไม่ใช่การรันซ้ำ หลักฐานจำลองไม่ยืนยันความพร้อมของข้อมูลจริง

## 2. Verification Scope

ขอบเขตตามคำสั่งเดิม ได้แก่ 36 กรณีที่ค้าง, Notification failure isolation, concurrency, audit, security, UI, private storage, regression และ migration/restore ทั้งหมด **ยังตรวจไม่ครบ** รอบล่าสุดทดสอบ UI-01, REG-02, REG-04 และ MIG-01 เท่านั้น โดยสลับ active ML model ชั่วคราวในฐานข้อมูลสำเนาแยกแล้วคืนค่าเดิม ไม่แก้กลไก ML หรือ retrain; ไม่เปลี่ยน Approved Configuration, source semantics, Transshipment, label หรือ Live Switch

## 3. Baseline Test Results

รายงาน Implementation บันทึก PASS 34, FAIL 0, BLOCKED 11, NOT VERIFIED 36 จาก 81 กรณี รวมทั้งหลักฐาน Pure V2 56 assertions, integration 36, HTTP 29, preview failure 9 และ final checks 103 assertions ชุดเหล่านี้ไม่ได้รันซ้ำ และจำนวน assertions ไม่ใช่จำนวน acceptance cases

Baseline ใช้ clone `urans_test_v2_5d060dc98446` และ Notification fixture ID 11588; รอบ SV-01 ต่อมาเพิ่ม fixtures แยกบน clone เดิมตามข้อ 7 และ 16 โดยไม่ลบ guard หรือ evidence เดิม

## 4. Outstanding 36 Test Cases Results

| ผล | Case IDs | หลักฐาน / สิ่งที่เหลือ |
| --- | --- | --- |
| PASS | REC-06 | Leap cutoff 29 ก.พ. MEDIUM และ 1 มี.ค. HIGH |
| PASS | P7-03, P7-04, P7-07 | Lower thresholds, 9/10 histories และ zero reference mean |
| PASS | P8-01, P8-02, P8-03, P8-04, P8-05, P8-07 | Arithmetic boundaries, integer counts, 19/20 entries, endpoints และ zero blocks ที่มี coverage |
| PASS | P9-04, P9-05 | Contained pairs และ future entry ไม่เป็น target |
| PASS | P9-02 | ทดสอบต่ำกว่า/เท่ากับ/สูงกว่า 55% และ 95% ทั้งด้านเพิ่มและลด หลังแก้ SV-02 |
| PASS | REC-07, SP-02, PIT-04 | Event-status, กรณีสถานะกักไม่ยืนยัน และ timestamp/clock บน clone ผ่านตามข้อ 6.2 |
| NOT VERIFIED | PIT-03 | Concurrent lower ID ทดสอบแล้วกับ strict snapshot ที่ BLOCKED ทั้งหมด แต่ยังไม่มี source manifest ที่พร้อมใช้งานจริงตามข้อ 6.2 |
| NOT VERIFIED | DQ-01, DQ-02 | Duplicate voyage และ zero mean ผ่านบางส่วน; ambiguous mapping/alias และ sample SD ยังไม่ครบตามข้อ 6.2 |
| PASS | W-01, W-03, W-04 | Weighted vectors และ client/HTTP/publish validation ผ่านบน clone ตามข้อ 6.1 |
| PASS | CFG-05, CFG-06, CFG-07, CFG-09 | Concurrent publish, effective windows, frozen retry และ archived reference ผ่านบน clone ตามข้อ 6.1 |
| PASS | W-08, PRE-03, PERM-03, AUD-01, AUD-03 | ผลเฉพาะ Acceptance Criteria บน clone ตามข้อ 6.3 |
| NOT VERIFIED | SIM-03 | Failed job และการเทียบ V2 ด้วย input เดียวกันผ่าน แต่ยังไม่มีการเปรียบ legacy คนละ input ให้ตรวจการติดป้ายตามข้อ 6.3 |
| PASS | REG-02, REG-04 | ML model switch/no active model และ Notification lifecycle กับ V2 failure ผ่านตามขอบเขตและข้อจำกัดในข้อ 6.4 |
| NOT VERIFIED | UI-01, MIG-01 | UI TH/EN ตรวจได้บางสถานะ; migration/restore และบางส่วนของ rollback ซ้อมแล้วแต่ยังไม่ครบตามข้อ 6.4 และ 14 |

หลักฐาน: [boundary vectors](tests/vessel_risk_system_verification_vectors.php), [frequency vectors](tests/vessel_risk_system_verification_frequency.php), [interval vectors](tests/vessel_risk_system_verification_interval.php) โดย interval vectors ทดสอบซ้ำผ่านหลังแก้ SV-02

## 5. Updated 81-case Test Matrix

รหัสทุกกรณีในแผนเดิมจัดกลุ่มตามสถานะปัจจุบัน:

| สถานะ | IDs |
| --- | --- |
| PASS | REC-01, REC-02, REC-03, REC-04, REC-05, REC-06, REC-07; SP-01, SP-02, SP-03; P7-01, P7-02, P7-03, P7-04, P7-05, P7-07; P8-01, P8-02, P8-03, P8-04, P8-05, P8-06, P8-07; P9-01, P9-02, P9-03, P9-04, P9-05; PIT-04; W-01, W-02, W-03, W-04, W-05, W-06, W-07, W-08; CFG-01, CFG-02, CFG-03, CFG-04, CFG-05, CFG-06, CFG-07, CFG-08, CFG-09, CFG-10; PRE-01, PRE-02, PRE-03, PRE-04; SIM-01, SIM-02; PERM-01, PERM-02, PERM-03; AUD-01, AUD-02, AUD-03; UI-02; REG-01, REG-02, REG-03, REG-04 |
| FAIL | ไม่มี |
| BLOCKED | REC-08, SP-04, SP-05, SP-06, P7-06, P8-08, P9-06, PIT-01, PIT-02, PIT-05, DQ-03 |
| NOT VERIFIED | PIT-03, DQ-01, DQ-02, SIM-03, UI-01, MIG-01 |

คำอธิบายสถานะ baseline และข้อจำกัดรายกรณีที่ยังไม่เปลี่ยนอยู่ใน Implementation Report ข้อ 11.2

## 6. Additional Test Cases

- Process timezone UTC, America/New_York และ Asia/Bangkok: parse naive Bangkok time และ timestamps ที่ระบุ Z/+09:00 เป็น instant เดียวกัน ผ่าน 9 vectors; ไม่แทน full PIT integration
- W-03: pure validation ปฏิเสธ total 99.99/100.01; W-04: ปฏิเสธ score 101 และคะแนนเท่ากัน แต่ยังไม่ใช่ HTTP/publish matrix
- P09: mean 16 วันและ target 24.8 วัน (55%), 31.2 วัน (95%) และ 32 วัน (100%): ก่อนแก้ **FAIL, PASS, PASS**; หลังแก้ผ่านทั้งสาม รวมถึงค่าห่างขอบเขตหนึ่งวินาทีทั้งด้านเพิ่มและลด และ threshold แบบทศนิยมที่ใช้เฉพาะ fixture
- เปรียบเทียบตัวจำแนก P09 กับ BCMath ซึ่งใช้เป็น test oracle เท่านั้น จำนวน 2,000 กรณี ผ่าน; production evaluator ไม่ต้องพึ่ง BCMath
- Pure V2 regression 56 assertions ผ่าน พร้อม P07 boundary vectors และ P08 frequency vectors ผ่าน ไม่มี DB access
- ทดสอบทั้งหมดโดยไม่มี DB หรือ HTTP write; fixture READY/coverage เป็นข้อมูลจำลองเท่านั้น

### 6.1 Weighted Risk และ Configuration — รอบ 8 กรณี

ทดสอบเฉพาะ clone `urans_test_v2_5d060dc98446`; ข้อมูล READY ใน weighted vectors เป็นข้อมูลจำลอง ไม่ใช่การรับรอง source:

| Case | ผล | หลักฐาน |
| --- | --- | --- |
| W-01 | PASS | เก้า parameters คะแนน 50 ได้ score 50, coverage 100; P01=100/P02=50 ได้ score 80, coverage 25 และ `INSUFFICIENT_DATA` ตามเกณฑ์ coverage |
| W-03 | PASS | weight -1, total 99.99/100.01 ถูกบล็อก client และ HTTP 422; publish ปฏิเสธ payload ที่ไม่ถูกต้อง |
| W-04 | PASS | score -1/101, LOW=MEDIUM และ descending ถูกบล็อก client, HTTP 422 และ publish |
| CFG-05 | PASS | สอง connections รอ master lock พร้อมกัน ก่อน serialize; มี published winner เดียว อีกฝ่ายถูกปฏิเสธ duplicate effective start และช่วงเวลาไม่ overlap |
| CFG-06 | PASS | ตรวจ boundary แบบ `[start,end)`, future version, ไม่มี eligible version และ overlap ที่จำลองใน temporary table ซึ่งถูกปฏิเสธ |
| CFG-07 | PASS | freeze T/version/input แล้วจำลอง assessment audit failure; publish version ใหม่และรอให้มีผลก่อน retry ซึ่งใช้ snapshot เดิมและสร้าง assessment เดียว |
| CFG-09 | PASS | archive version ที่ assessment อ้างอิง แล้วยังอ่าน version, hash และผลย้อนหลังได้; database guard ปฏิเสธ hard delete |
| W-08 | PASS | หลังอนุมัติ vector ใหม่ ทดสอบ calculation, snapshot และ HTTP ตรง `49.999999`/`50.00`/`MEDIUM` ตามข้อ 6.3 |

รอบก่อน fixture `74.999999`/`75.00` ผ่านบางส่วนแต่ไม่ตรง vector เดิมใน Design จึงยังไม่ปิด; รอบปัจจุบันใช้ vector ใหม่ที่ได้รับอนุมัติตามข้อ 6.3 โดยไม่เปลี่ยนเกณฑ์จริง

หลักฐาน: [weighted vectors](tests/vessel_risk_verification_weighted.php), [configuration tests](tests/vessel_risk_verification_configuration.php), [publish validation](tests/vessel_risk_verification_publish_validation.php), [HTTP validation](tests/vessel_risk_verification_http.php) และ browser validation บนสำเนาแอป clone; ผลก่อนเครื่องดับกู้จาก session log หลัง MySQL กลับมาทดสอบซ้ำเฉพาะ W-01/W-08 vectors และ W-08 HTTP ที่ค้าง ไม่รันกรณีที่ผ่านแล้วทั้งหมดซ้ำ

### 6.2 REC, SP, PIT, DQ และข้อเสนอ W-08

| Case | ผล | หลักฐานและข้อจำกัด |
| --- | --- | --- |
| REC-07 | PASS | ข้อมูลจำลอง CANCELLED/DELETED/REJECTED ไม่แทน eligible event เดิม; active unverified เป็น N/A, known หลัง T ไม่ถูกใช้ และ coverage ไม่ยืนยันไม่กลายเป็น LOW |
| SP-02 | PASS | ประวัติการกักโดยไม่มีหลักฐานปล่อย หรือ case CLOSED แม้ verified เป็น N/A `DETENTION_STATE_UNCONFIRMED`; confirmed release ที่มีช่วงเวลาและหลักฐานถูกต้องจึงใช้ recency ได้ ส่วน release ที่เริ่มก่อนเหตุล่าสุดไม่เพียงพอ ทั้งหมดเป็น normalized test evidence ไม่ใช่การรับรอง source |
| PIT-03 | NOT VERIFIED | สอง transactions บนตารางจำลองใน clone: ID 1 ยังไม่ commit ขณะ ID 2 และ MAX=2 มองเห็นได้; frozen strict snapshot มีแต่ BLOCKED และไม่เปลี่ยนหลัง commit ID 1 แต่ยังไม่มี READY source manifest ให้พิสูจน์ committed revision IDs ตาม Design |
| PIT-04 | PASS | parsing ข้ามวันและ offsets บน PHP timezone UTC/New York/Bangkok ผ่าน; assessment จริงบน clone ใช้ DB session +00/+09/+07 และ PHP timezone ต่างกัน โดย T, configuration ณ T, frozen input และ assessed time ตรง instant จริงหลังแก้ SV-06 ไม่ใช่การรับรอง source timestamps จริง |
| DQ-01 | NOT VERIFIED | duplicate voyage จำลองให้ N/A พร้อม `DUPLICATE_SOURCE_EVENT` ไม่คูณปริมาณ; ambiguous mapping และ NAME alias ยังไม่มี approved READY source contract ให้ทดสอบครบ โดยไม่เข้าสู่ Data Source Verification |
| DQ-02 | NOT VERIFIED | P07 reference mean=0 ให้ N/A; ไม่มี voyage และ percentile samples ว่างไม่สร้างผลสำเร็จรูป แต่ sample SD หนึ่งรายการยังไม่มี output SD ใน preview ให้ตรวจตาม Design และไม่อ้างว่าทดสอบครบทุก parameter |
| W-08 | PASS | ข้อเสนอด้านล่างได้รับอนุมัติและทดสอบครบตามข้อ 6.3; Approved Configuration ไม่เปลี่ยน |

**ข้อเสนอ W-08 ก่อนแก้ Design:** weights รองรับ basis points หรือ 2 ตำแหน่ง, parameter scores 2 ตำแหน่ง และ final cutpoints 8 ตำแหน่ง; ที่ coverage 100 และ cutoff จำนวนเต็ม ความต่างของคะแนนถ่วงน้ำหนักจาก cutoff ใกล้สุดที่สร้างได้คือ 0.000001 จาก numerator หน่วย 0.0001 หารด้วย 100 ไม่ใช่ 0.000000001

เสนอใช้ **raw `49.999999`, display `50.00`, cutoff `50`, score level และ final level `MEDIUM`** พร้อมบันทึก numerator `4999.9999` และ denominator `100` ใน snapshot เพื่อยืนยันว่าใช้ค่าดิบจำแนก ไม่ใช่ค่าที่ปัด ตัวอย่างนี้ใช้ configuration จำลองที่ valid: P01 weight 0.01/LOW 49.99, P02 weight 19.99, P03–P06 weight 20, P07–P09 weight 0 และ LOW ของตัวอื่น 50; รอบใหม่บันทึกเป็น Draft เฉพาะ clone เพื่อทดสอบ snapshot โดยไม่ publish

Published clone configuration ที่ตรง approved baseline ใช้ weights 15/10/15/15/15/10/10/5/5, scores 0/50/100 และ high cutoff 50; exhaustive arithmetic ของการมี/ไม่มีผลและทั้งสาม scores ที่ coverage ตั้งแต่ 80% ให้ค่าต่ำกว่า 50 ที่ใกล้ที่สุด **47.5** จึงไม่สามารถสร้าง vector ที่ปัดเป็น 50.00 จาก configuration ที่เผยแพร่นี้ การตรวจนี้ไม่อ้างว่าทุกชุด scores สร้างได้จากข้อมูลจริง และไม่เสนอเปลี่ยน configuration จริง ตัวอย่างเดิมที่ cutoff 75 ในข้อ 6.1 ก็เป็น fixture จำลองเช่นกัน

หลักฐาน: [REC/SP/DQ/PIT parsing](tests/vessel_risk_verification_evidence.php), [PIT-03 concurrency](tests/vessel_risk_pit03_concurrency_validation.php), [PIT-04 clock](tests/vessel_risk_pit04_clock_validation.php), [W-08 precision](tests/vessel_risk_w08_precision_validation.php) และ [weighted regression](tests/vessel_risk_verification_weighted.php)

### 6.3 W-08, Preview, Simulation, Permission และ Audit — รอบล่าสุด

| Case | ผล | หลักฐานและข้อจำกัด |
| --- | --- | --- |
| W-08 | PASS | Design อนุมัติ vector `49.999999`/`50.00`/cutoff `50`; evaluator จำแนก MEDIUM จากค่าดิบ, assessment snapshot ใน clone เก็บ numerator `4999.9999`, denominator `100`, cutoff, MEDIUM และ `final_rule_reason=SCORE_LEVEL`; HTTP แสดงค่าปัดและค่าดิบพร้อม MEDIUM ใช้ Draft จำลอง #14 และ Notification 11639 ไม่ publish |
| PRE-03 | PASS | synthetic P75=P95=200 แสดงค่าโดยไม่ cap, แจ้ง collapsed และไม่แสดง Apply; ไม่มี eligible samples ให้ thresholds NULL พร้อมคำเตือนและไม่มี Apply; ค่า P75/P95 ที่ต่างกันและมากกว่า 100 นำไปใส่ test Draft #12 ผ่าน HTTP ได้โดยไม่แก้ Published และมี audit |
| SIM-03 | NOT VERIFIED | จำลอง job exception ได้ durable FAILED, ไม่ค้างหรือแสดง Apply; ทดสอบ simulation V2 Draft/Published ด้วย frozen input และ hash เดียวกัน 423 ลำ ไม่สร้าง operational assessments แต่ระบบยังไม่มีเส้นทางเทียบ stored legacy คนละ input จึงยังไม่พิสูจน์การติดป้ายแยกตามกรณีนี้ |
| PERM-03 | PASS | Clone HTTP ตรวจ missing/invalid CSRF, GET action ไม่ mutate, SQL-like field ถูก allowlist ปฏิเสธ 422, XSS reason ถูก escape; admin/inspector direct GET/POST ถูกปฏิเสธและไม่สร้าง config ไม่ใช่การรับรอง security ทุก role/module |
| AUD-01 | PASS | ตรวจ create/update/apply/publish/archive/withdraw พร้อม actor/name, version, parameter/field, old/new, reason, timestamp และ hashes; lifecycle publish/archive/withdraw ทดสอบใน temporary clone tables ไม่เปลี่ยน schedule จริง; Apply จริงผ่าน HTTP ทำเฉพาะ test Draft |
| AUD-03 | PASS | assessment ID `2147483648` ผ่าน service บน temporary clone tables: `record_id=NULL` และ typed `BIGINT UNSIGNED` audit reference ตรง ID; บังคับ reference insert ล้มเหลวแล้ว assessment/details/audit rollback; assessment จริงใน clone มี audit header และ typed FK reference ตรงกัน |

PIT-03, DQ-01 และ DQ-02 พักไว้ตามคำสั่ง คง NOT VERIFIED และข้อจำกัดเดิมตามข้อ 6.2 ไม่มี Data Source Verification

หลักฐาน: [W-08 calculation/snapshot](tests/vessel_risk_w08_precision_validation.php), [W-08 HTTP](tests/vessel_risk_verification_http.php), [preview edge cases](tests/vessel_risk_preview_edge_verification.php), [preview/permission HTTP](tests/vessel_risk_preview_http_verification.php), [simulation](tests/vessel_risk_sim03_verification.php), [audit lifecycle](tests/vessel_risk_aud01_verification.php), [BIGINT audit](tests/vessel_risk_aud03_bigint_verification.php), [audit integration](tests/vessel_risk_audit_reference_integration.php)

### 6.4 UI, Regression และ Migration — รอบสี่กรณีสุดท้าย

| Case | ผล | หลักฐานและข้อจำกัด |
| --- | --- | --- |
| UI-01 | NOT VERIFIED | ทดสอบ HTTP TH/EN เฉพาะ reasons ของ strict adapter 6 กรณี, validation, publish error, preview ว่าง/ล้มเหลว, exclusions, LOW warning, insufficient/provisional และ threshold labels; ตรวจ browser ภาษาไทยสำหรับผล Notification 11638 รวม reason ของ P01 แต่ยังไม่ครบทุก label/error/reason/empty/state/result และยังมี structured technical JSON บางส่วน จึงไม่อ้าง PASS |
| REG-02 | PASS | ใน restored clone `urans_test_mig01_restore_df3274070bb3` สลับ `MR-20260803-092832-1212` เป็น `MR-20260910-013239-5FB9` ผ่าน ML registry service แล้วจำลองไม่มี active model; ทั้งสามสถานะประเมินและบันทึก V2 โดยใช้ frozen input READY จำลองและ Published config #8 ได้ score 0/LOW เท่ากัน; snapshot 11639 เดิมไม่เปลี่ยน และคืน active model เดิม ไม่มี retrain หรือเขียน artifact. การสร้าง READY ข้าม source readiness โดยตั้งใจ ไม่รับรองข้อมูลจริง; CLI ไม่มี global audit function จึงไม่อ้างทดสอบ ML activation audit |
| REG-04 | PASS | HTTP สร้าง Notification 11642/11643 อย่างละหนึ่ง, edit 11642, จากนั้นฉีด audit failure ใน V2 attempt หลัง freeze ได้ FAILED พร้อม snapshot แล้ว HTTP cancel/complete สำเร็จ และ terminal edit ถูกปฏิเสธโดยไม่สร้าง Notification ซ้ำ; trigger ทดสอบถูกลบ. รอบนี้ Live OFF จึงสร้าง revision marker ใน clone และเรียก V2 service แยกหลัง HTTP commit ไม่ใช่ HTTP V2 branch จริง; ประกอบกับหลักฐาน HTTP Add/Edit V2 branch/failure ในข้อ 7 ซึ่งเปิด flag เฉพาะสำเนาแอปทดสอบก่อนหน้านี้ |
| MIG-01 | NOT VERIFIED | ซ้อม migrations สองรอบบน V1 schema จำลองและ backup/restore แยก รวม frozen retry และ future withdrawal บางส่วนตามข้อ 14 แต่ยังไม่พิสูจน์ rollback ปฏิบัติการครบตาม Design §18 และไม่รับรอง production readiness |

พัก SIM-03, PIT-03, DQ-01 และ DQ-02 ตามคำสั่ง คง NOT VERIFIED และข้อจำกัดเดิม; ไม่เข้าสู่ Data Source Verification

หลักฐาน: [UI HTTP](tests/vessel_risk_ui01_reason_verification.php), [ML independence](tests/vessel_risk_reg02_verification.php), [Notification lifecycle](tests/vessel_risk_reg04_lifecycle_verification.php), [migration/backup](tests/vessel_risk_mig01_verification.php), [isolated restore](tests/vessel_risk_mig01_rollback_verification.php), [retry/schedule](tests/vessel_risk_mig01_rollback_flow.php)

### 6.5 Cold Start Test Matrix — เพิ่มเติมจาก 81 กรณีเดิม

| Case | ผล | หลักฐาน / ข้อจำกัด |
| --- | --- | --- |
| CS-01 | PASS เฉพาะ clone | ตั้ง/เปลี่ยน Baseline ย้อนหลังใน Draft ผ่าน HTTP และ temporary tables; canonical hash และ audit old/new/actor ตรง |
| CS-02 | PASS เฉพาะ clone | Publish ใน temporary tables เลือก version ตาม effective time; ไม่มี Baseline หรือหลัง Effective ถูกปฏิเสธ รวม UTC/Bangkok ข้ามวัน; ไม่มีการ Publish version จริงบน clone |
| CS-03 | PASS จำลอง | P01–P06 ตรวจสำเร็จและไม่มีรายการให้ LOW แม้ Baseline ผ่านมาไม่ถึง 12 เดือน ไม่ใช้ใบรับรองไม่มีประวัติรายลำ; ไม่ยืนยัน source จริง |
| CS-04 | PASS จำลอง | ประวัติที่ยืนยันได้ก่อน Baseline ยังถูกนับ และทดสอบขอบเขต 6/12 เดือนพร้อมเปลี่ยน Baseline |
| CS-05 | PASS เฉพาะที่ทดสอบ | source BLOCKED/ไม่ยืนยันหรือสืบค้นไม่สำเร็จให้ N/A; ไม่มีตัวเรือให้ snapshot INSUFFICIENT_DATA และ reason โดยไม่สร้าง ID; หาก DB ที่ใช้บันทึกผลล้มเหลว ไม่อ้างว่าสามารถบันทึก N/A ได้ |
| CS-06 | PASS จำลอง | confirmed detention/revocation บังคับ HIGH; current state ไม่ยืนยันเป็น N/A และ revocation เก่าต้องมี valid replacement หรือ override ที่ยืนยัน |
| CS-07 | PASS เฉพาะ clone | Snapshot เดิม 11639 คง byte-for-byte; frozen retry คง input/hash/config/ผลเดิมหลังทดลอง Publish ใน temporary tables |
| CS-08 | PASS จำลอง | สลับสถานะ active model สองรายการและไม่มี model ใน temporary `ml_models`; ผล Cold Start ที่บันทึกใน temporary tables เท่ากัน ไม่ได้ Train หรือทดสอบ ML Publish จริงในรอบนี้ |
| CS-09 | PASS เฉพาะที่ทดสอบ | HTTP Configuration แสดง date/validation TH/EN; renderer แสดง baseline ที่บันทึก, “ไม่พบประวัติที่บันทึกไว้ในระบบ” และ LOW warning ทั้งสองภาษา; ไม่ปิด UI-01 โดยรวม |
| CS-10 | PASS สำหรับ fail-closed / BLOCKED สำหรับ source readiness | adapter จริงยังคืน BLOCKED P01–P06 และ strict freeze ยังไม่รับ READY ที่ไม่มีหลักฐาน; ยังไม่พิสูจน์ completeness, source contract หรือ PIT ของแหล่งจริง |

หลักฐาน: [cold-start vectors](tests/vessel_risk_cold_start_vectors.php), [clone lifecycle/snapshot](tests/vessel_risk_cold_start_clone.php), [superuser HTTP](tests/vessel_risk_cold_start_http.php), [รายงาน Cold Start](VESSEL_RISK_COLD_START_IMPLEMENTATION_REPORT_TH.md). สถานะ 81 กรณีเดิมในข้อ 5 ไม่เปลี่ยนและไม่ถือว่าทดสอบซ้ำทั้งหมด

## 7. Notification Failure Isolation

**ผลทดสอบ isolation ตามขอบเขต SV-01 ผ่านบน clone; REG-04 ใช้หลักฐานเพิ่มเติมในข้อ 6.4 และไม่รับรอง operational readiness**: [add](public/inspector/notification/add.php) และ [edit](public/inspector/notification/edit.php) commit Notification ก่อนเรียก [startAfterCommit](private/classes/VesselRiskAssessmentV2Service.php) นอก transaction เดิม ส่วน V1 คง flow เดิม `notifications.vessel_risk_reference_at` เป็น revision marker ก่อน commit ไม่ใช่ T หรือ commit timestamp

V2 บันทึก claim ก่อน แล้ว lock configuration master ใน transaction แยกก่อนจับ T จาก `UTC_TIMESTAMP(6)` และแปลงเป็น Asia/Bangkok เลือก Published Configuration ที่มีผล ณ T; freeze configuration และ input พร้อม hash ก่อน attempt เมื่อ freeze สำเร็จ retry ใช้ T/config/input เดิม เมื่อ freeze ไม่สำเร็จไม่สร้าง snapshot ย้อนหลัง การบันทึกสถานะล้มเหลวอาจเหลือ marker โดยไม่มี status หรือ PENDING โดยไม่มี snapshot: list/detail แสดงว่าไม่มีผลปัจจุบันและไม่เสนอ retry เมื่อ DB กลับมา ส่วน log บันทึกสาเหตุ

ผลเฉพาะรอบนิยาม T ใหม่บน clone `urans_test_v2_5d060dc98446`:

- [Assessment-time tests](tests/vessel_risk_sv01_assessment_time_validation.php): T หลัง marker, configuration และ snapshot/hash ตรงกัน; duplicate start, no published config, source failure, audit failure/retry, lock timeout และ connection loss ผ่าน Retry รักษา T/config/input และไม่สร้าง Notification หรือผลซ้ำ
- [Deadlock test](tests/vessel_risk_sv01_deadlock_validation.php): InnoDB deadlock จริงโดย V2 เป็น victim; Notification ที่ commit แล้วยังคงอยู่และสถานะ FAILED โดยไม่มี snapshot; ไม่ใช่เพียงการ inject SQLSTATE
- [Status failure tests](tests/vessel_risk_sv01_status_failure_validation.php): INSERT และ UPDATE status ล้มเหลว รวมการบันทึก failure status ล้มเหลว; Notification ยังอยู่และตรวจพบรายการไม่มีผลได้ ตรวจ HTTP list/detail ของทั้งสองกรณีบน clone แล้วว่าแสดง unavailable และ detail ไม่เสนอ retry
- [Source safety tests](tests/vessel_risk_sv01_source_safety_validation.php): bundle ที่ BLOCKED ผ่าน; payload ที่มี future event หรือข้อมูลเที่ยวปัจจุบันที่ยังยืนยันไม่ได้ถูกปฏิเสธโดยไม่ freeze
- HTTP Add/Edit V2 branch ข้อมูลถูกต้องและไม่ถูกต้อง, audit failure/retry และ idempotence ผ่านบนสำเนาแอปที่เปิด flag เฉพาะ fixture และบังคับเชื่อม clone; HTTP Add/Edit และ retry V1 regression เฉพาะส่วนผ่าน โดยไม่สร้าง Notification ซ้ำ ระบบจริงยังไม่เปิด V2
- Inject exception ที่หลุดออกจากการเริ่ม V2 ในสำเนาแอปทดสอบ: HTTP Add/Edit ยัง redirect และ commit สำเร็จ, detail แสดง `REQUEST_NOT_RECORDED`; บันทึก error log และคืนไฟล์ทดสอบเดิมหลังตรวจ

ข้อจำกัดสำคัญ: STRICT_PIT ปัจจุบันให้ P01–P09 เป็น BLOCKED ทั้งหมด และ gate ปฏิเสธ READY ทุก parameter ที่ยังไม่มี contract/หลักฐาน PIT ที่อนุมัติ ผลที่บันทึกสำเร็จทางเทคนิคจึงเป็น `INSUFFICIENT_DATA`, `operational_eligible=false`, ไม่มีคะแนน ไม่ใช่ผลพร้อมใช้งานจริง ไม่มีวิธีกู้ input ที่ไม่เคย freeze หรือสร้างย้อนหลังอย่างปลอดภัย; ต้องตรวจสอบ source contracts และพัฒนาการพิสูจน์ PIT ก่อนใช้ข้อมูลจริง สคริปต์ pre-commit/postcommit รุ่นเก่าที่เรียก API เดิมเป็นหลักฐาน flow เดิมและมี guard ระบุว่า superseded

## 8. Concurrency Verification

**NOT VERIFIED โดยรวม**: มีการทดสอบ deadlock จริงเฉพาะ V2 ตามข้อ 7 แต่ยังไม่ครบ simultaneous tests สำหรับ draft, publish, assessment, simulation, retry, revision, uncommitted source และ preview storage

## 9. Audit Log Verification

AUD-01 และ AUD-03 ผ่านเฉพาะกรณีในข้อ 6.3; structured assessment failure, validation/permission denial, retry และ conflict ยังไม่ครบ ไม่รับรอง transaction consistency นอกกรณีที่มีหลักฐาน

## 10. Security and Permission Verification

Baseline ทดสอบ anonymous/admin/inspector และ superuser บางเส้นทาง ไม่ครอบคลุมทั้ง 7 roles หรือ attack matrix ล่าสุด รอบ SV-03 ตรวจ Preview Storage และ Apache เฉพาะเครื่อง/clone ตามข้อ 12; ไม่ใช่การรับรอง security ทั้งระบบ

## 11. Superuser UI Verification

ผล UI-01 และข้อจำกัดอยู่ในข้อ 6.4; แก้ reason/validation/threshold keys และ warning ข้อมูลไม่พอที่พบจริงตาม SV-11/SV-12 แต่ยังตรวจไม่ครบทุก control, boundary, empty state และ error/reason โดยเฉพาะ structured technical JSON บางส่วน ไม่เปลี่ยน Published Configuration

## 12. Preview Storage Verification

### SV-03 — ผลเฉพาะ Preview Storage

| การตรวจ | ผล | หลักฐาน / ข้อจำกัด |
| --- | --- | --- |
| ตำแหน่งและ HTTP/HTTPS ของ fixture | PASS เฉพาะ fixture | Frozen file ใน session fixture อยู่นอก Apache DocumentRoot `C:\xampp\htdocs`; ทดสอบ 12 URL ผ่าน localhost HTTP/HTTPS รวม aliases `/URANS`, `/urans`, traversal และ encoded traversal ได้ 400/404 ไม่ส่งไฟล์ |
| Apache mapping และ junction | PASS เฉพาะสภาพที่ตรวจ | ตรวจ config และ `httpd -t -D DUMP_VHOSTS/DUMP_RUN_CFG`: DocumentRoot HTTP/HTTPS เป็น `C:\xampp\htdocs`; aliases ที่พบไม่มี target ไปยัง fixture storage; root ใช้ `FollowSymLinks` และไม่พบ reparse point ภายใต้ `htdocs` ในการสำรวจครั้งนี้. ทดสอบ junction จำลองทั้ง alias-root และ storage-path ใน fixture: canonical path ถูกปฏิเสธเมื่อ root ที่เกี่ยวข้องอยู่ในรายการ |
| Symbolic link | NOT VERIFIED | การสร้าง symlink จำลองถูก Windows ปฏิเสธเพราะไม่มี privilege; ไม่ขอเพิ่มสิทธิ์หรือเปลี่ยน system policy. ไม่พบ reparse point ใต้ `htdocs` ในรอบตรวจ |
| สิทธิ์อ่าน/เขียน | PASS เฉพาะ fixture / NOT VERIFIED สำหรับ deployment | เขียนและอ่านพร้อม hash ผ่าน; ACL ของ fixture directory และไฟล์ให้ SYSTEM, Administrators และบัญชี ACER; Apache ที่ตรวจทำงานเป็น ACER เช่นกัน. ไม่ได้ทดสอบ impersonation บัญชีอื่น และ Windows `mkdir(0700)` ไม่รับรอง ACL แบบ Unix; บุคคล/process ที่ใช้บัญชีเดียวกันยังเข้าถึงได้ |
| ไม่กำหนด/กำหนด web roots ผิด | PASS หลังแก้ | CLI ที่ไม่มีรายการ, รายการ relative, storage ภายใน configured root และ request DocumentRoot ถูกปฏิเสธ; HTTP Preview บน clone ที่กำหนด roots ถูกต้องสร้างและอ่าน run 17 ได้ โดย V2 Live ปิด |
| ไฟล์หาย, hash ไม่ตรง และ traversal | PASS | [storage tests](tests/vessel_risk_sv03_storage_validation.php) และ [integrity retest](tests/vessel_risk_sv03_encoding_validation.php) ตรวจไฟล์หาย, hash ไฟล์/manifest ไม่ตรง และ path traversal ใน manifest; ไม่สร้าง input ใหม่แทน |
| gzip/NDJSON เสีย | FAIL ก่อนแก้ / PASS หลังแก้ | เดิมไฟล์ gzip เสียที่ hash และ manifest ตรงกันผ่าน `getRun()`; หลังแก้ปฏิเสธ gzip และ NDJSON ที่เสีย แม้ hash ตรง และไฟล์เดิมยังอ่านได้ |
| การเขียนล้มเหลว | PASS เฉพาะ fault ที่จำลอง | กำหนด storage path เป็นไฟล์แทน directory ทำให้สร้าง directory ล้มเหลว; บันทึก run FAILED และ `inputs_complete=false`; ไม่จำลอง disk full หรือแก้ ACL ระดับระบบ |

แก้ [Preview Service](private/classes/VesselRiskPreviewService.php) ให้ต้องมี `VESSEL_RISK_PREVIEW_WEB_ROOTS` ซึ่งระบุ absolute web-exposed filesystem roots ที่มีอยู่จริงทั้งหมด คั่นด้วย platform path separator และตรวจ request DocumentRoot เพิ่ม; ไม่กำหนดหรือยืนยันไม่ได้จะ fail-closed สำหรับ Preview ใหม่. เพิ่มการตรวจ encoding/เนื้อหา NDJSON และ content-addressed manifest ก่อนอ่าน; ไม่เปลี่ยนเกณฑ์ความเสี่ยง

**ข้อจำกัด deployment:** ค่าจริงใน environment ของ Apache ที่กำลังทำงานและ storage/ACL สำหรับ deployment ไม่สามารถยืนยันได้จากการทดสอบ clone นี้; environment CLI ที่ตรวจไม่มี `VESSEL_RISK_PREVIEW_STORAGE`. รายการ roots ต้องครอบคลุมทุก DocumentRoot และ Alias target รวม mapping ผ่าน links ของทุก web server และต้องตรวจซ้ำเมื่อมีการเปลี่ยนแปลง โค้ดไม่สามารถค้นพบ alias/junction ที่ไม่ได้ระบุหรือ ACL ที่ไม่ปลอดภัยโดยอัตโนมัติ จึงยังไม่รับรองว่า storage จริงปลอดภัยจากทุก URL. ไม่แก้ Apache config, system ACL หรือทดลอง disk full; concurrency, budget และ 500-vessel limit ไม่ได้รันซ้ำ

## 13. Regression Verification

REG-02 และ REG-04 ผ่านตามหลักฐานและข้อจำกัดในข้อ 6.4; ผล V1, Live OFF, ML/Transshipment และ renderer อื่นใช้หลักฐาน Implementation ไม่ใช่ full regression หลัง System Verification ไม่แก้กลไก ML หรือ Transshipment Risk

## 14. Migration, Backup and Restore Verification

MIG-01 ยัง **NOT VERIFIED โดยรวม** แม้มีผลเฉพาะส่วนดังนี้:

- [Migration test](tests/vessel_risk_mig01_verification.php) รัน SQL ทั้งหกสองรอบบนฐานข้อมูล V1 จำลอง `urans_test_mig01_base_227e555a8f36`; PK ของห้าตารางที่มีอยู่, legacy fields, NULL V2 fields และชนิด FK assessment/audit ที่ตรวจคงถูกต้อง รวม constraint ที่สร้าง; อีกครั้งบน restored clone ไม่เปลี่ยน table data. หลักฐานเปรียบเทียบ PK ของ 49 ตารางเดิมอยู่ในรายงาน Implementation; synthetic baseline ไม่ใช่การพิสูจน์ครบทุก schema production หรือ interruption กลาง DDL
- สำรอง clone หลัก 57 ตารางเป็น `mig01_clone_227e555a8f36.sql` ใน session evidence directory; SHA-256 `c0a294e18f278e6306d33af26d915f7a07353501e62eb0d1a519581c42ed7d1a`. Restore `urans_test_mig01_restore_227e555a8f36` เทียบ row counts/checksums ทั้ง 57 ตารางและจำนวน triggers ตรง ณ เวลาสำรอง
- จำลอง DROP เฉพาะ `vessel_risk_preview_runs` ใน restored DB แยกดังกล่าว แล้ว restore ใหม่ไป `urans_test_mig01_recovery_227e555a8f36`; counts/checksums กลับตรง fingerprint ณ เวลาสำรอง และ preview run 22 คืน manifest ตรง พร้อมสำรอง/คืน private frozen input หนึ่งไฟล์ hash `e70724ee554867c8671f0eac632686c79ce1666eec5851d3f8a28e0e7444455f`. ไม่ทดสอบ destructive กับ clone หลักหรือ source และไม่ได้พิสูจน์ consistency ของ private storage ทุกไฟล์
- บน recovery DB ทดสอบ frozen retry ขณะ Live OFF คง engine/T/config/input/hash และผลเดิม; ทดลอง publish/withdraw future schedule และ audit บน temporary tables เท่านั้น ไม่เปลี่ยน Approved Configuration
- ไม่ได้ซ้อม full operational code rollback, compatibility reader กับ binary เดิม, maintenance จริง, การหยุด intake/preview mutations และ drain/mark concurrent in-flight workers; ไม่อ้าง atomic rollback หรือ readiness จากการ restore ฐานข้อมูล

### รายการ Migration และลำดับ Deployment ที่ต้องใช้

ลำดับ SQL ตาม dependencies (แต่ละรายการต้องตรวจ preconditions/ผลก่อนดำเนินการถัดไป):

1. [20261130_vessel_risk_assessments.sql](private/database/migrations/20261130_vessel_risk_assessments.sql)
2. [20261130_vessel_risk_status.sql](private/database/migrations/20261130_vessel_risk_status.sql)
3. [20261201_vessel_risk_failure_code.sql](private/database/migrations/20261201_vessel_risk_failure_code.sql)
4. [20261201_vessel_risk_reference_marker.sql](private/database/migrations/20261201_vessel_risk_reference_marker.sql)
5. [20261201_vessel_weighted_v2.sql](private/database/migrations/20261201_vessel_weighted_v2.sql)
6. [20261201_vessel_risk_assessment_audit_refs.sql](private/database/migrations/20261201_vessel_risk_assessment_audit_refs.sql)

แผนสำหรับการอนุมัติในอนาคต **ไม่ใช่คำสั่งให้ deploy**: สำรองและพิสูจน์การกู้ DB พร้อม private frozen storage; ตรวจ PK/FK types, integrity และสภาพแวดล้อม; รัน migrations ตามลำดับก่อน deploy code โดยวาง maintenance และตรวจแต่ละขั้น เพราะ MariaDB/MySQL DDL auto-commit และ weighted migration สร้าง triggers ใหม่; deploy code แบบ dormant โดย Live OFF แล้วตรวจ V1 reader, private storage/ACL และ compatibility. ห้าม seed/publish configuration หรือเปิด Live โดยไม่มีการอนุมัติแยก; typed audit references ไม่ backfill audit เก่า. แผน rollback ต้องคง additive schema และปฏิบัติตาม Design §18 ไม่ DROP production schema

## 15. Defects Found and Resolved

| ID | กรณี | ระดับ | สาเหตุ / ผลกระทบ | สถานะ |
| --- | --- | --- | --- | --- |
| SV-01 | Failure isolation / REG-04 | Critical เมื่อเปิด V2 | `freeze()` ภายใน Notification transaction ทำให้ failure บางชนิดยกเลิก Notification ที่ถูกต้องได้ | แยกหลัง commit และ targeted isolation tests ผ่านตามข้อ 7; REG-04 ผ่านตามข้อ 6.4 แต่ข้อมูลจริงยัง BLOCKED |
| SV-02 | P9-02 | High | [evaluator](private/classes/VesselRiskEvaluatorV2.php) เดิมใช้ binary floating-point: 24.8/16 ควรเป็น deviation 55% แต่ได้ `55.00000000000000711` จึงจัด MEDIUM แทน LOW | แก้โดยเปรียบเทียบอัตราส่วนวินาทีกับ threshold ทศนิยมแบบ integer ที่แม่นยำโดยไม่ปัด deviation; boundary retest และ P07/P08 regression ผ่าน |
| SV-03 | Private storage | Medium สำหรับช่องว่างการตรวจ root | CLI/request อื่นอาจไม่รู้ DocumentRoot จริง; gzip เสียที่ hash ตรงเดิมถูกยอมรับ | แก้และ targeted tests ผ่านตามข้อ 12; deployment mapping/ACL และ symbolic link ยังไม่ยืนยัน ไม่อ้างว่าพบ exploit จริง |
| SV-04 | W-03/W-04 และ W-08 UI | UI validation/display | Client เดิมไม่บล็อกบาง configuration ที่ไม่ถูกต้อง และหน้า V2 แสดงเฉพาะคะแนนดิบแทนค่าปัด | เพิ่ม client validation และแสดงคะแนนปัดพร้อมค่าดิบ; targeted browser/HTTP บน clone ผ่าน โดยไม่ใช้ค่าปัดตัดสินระดับ |
| SV-05 | SP-02 | High เมื่อรับ source READY | ประวัติกักเก่าอาจถูกจัด LOW แม้ไม่ยืนยันสถานะปล่อย | กรณี detention event หรือ state ที่ระบุแต่ไม่ยืนยัน release ให้ N/A; confirmed `RELEASED` ต้องมีหลักฐานและช่วงเวลา และเริ่มหลังเหตุล่าสุด; ทดสอบข้อมูลจำลองผ่าน |
| SV-06 | PIT-04 | High | `NOW(6)` ตาม timezone ของ DB session ถูกตีความเป็น Bangkok ทำให้ T เลื่อนและอาจเลือก configuration ไม่ได้ | อ่าน UTC จาก DB แล้วแปลง Bangkok สำหรับ T และ assessed time; ทดสอบ +00/+09/+07 กับ PHP timezone ต่างกันบน clone ผ่าน |
| SV-07 | PRE-03 | UI | หน้าแสดง Apply แม้ cutpoints ยุบหรือไม่มี eligible thresholds โดย backend ปฏิเสธ | แสดงคำเตือนและซ่อน Apply สำหรับทั้งสองกรณี; HTTP และ backend tests ผ่าน |
| SV-08 | AUD-01 | Audit | Apply preview ใช้ action `VR_DRAFT_UPDATED` จึงแยกจากการแก้ Draft ปกติไม่ได้ | บันทึก `VR_THRESHOLDS_APPLIED_TO_DRAFT` พร้อม field diffs ใน transaction เดิม; temporary lifecycle และ HTTP ผ่าน |
| SV-09 | AUD-03 | Audit | assessment ID เกิน INT ไม่ overflow แต่ audit header มีเพียง JSON string ไม่มี typed audit reference | เพิ่ม typed BIGINT sidecar พร้อม FK และ transaction; ทดสอบ BIGINT และ rollback ผ่าน |
| SV-10 | W-08 | Snapshot | มีค่าดิบและ thresholds แต่ไม่มี final-rule reason ระบุชัดใน snapshot ตาม Design | เพิ่ม `final_rule_reason` โดยไม่เปลี่ยนการจำแนก; W-08 snapshot/HTTP และ pure tests รวม 59 assertions ผ่าน |
| SV-11 | UI-01 | UI localization | reason/validation codes และ threshold field keys แสดงดิบในสถานการณ์ที่ทดสอบ | แปลข้อความ TH/EN และ log เมื่อไม่รู้จัก code; targeted HTTP ผ่าน แต่ UI-01 ยังไม่ครบทุกกรณี |
| SV-12 | UI-01 | UI clarity | ผลที่ข้อมูลไม่พอและไม่มีคะแนนแสดง warning ว่าเป็นคะแนนชั่วคราว | แยก warning ข้อมูลไม่เพียงพอจาก provisional score; targeted HTTP TH/EN ผ่าน |

การแก้ SV-02 ไม่เปลี่ยน thresholds หรือปัด deviation ก่อนจำแนก; observed/mean/deviation ที่ส่งออกยังใช้รูปแบบเดิม จึงอาจมีความคลาดเคลื่อนแบบ floating-point ในตัวเลขที่ส่งออก แม้ระดับใช้การเปรียบเทียบที่แม่นยำ

## 16. Files Created and Modified

รอบ verification ก่อนหน้าเพิ่มรายงานฉบับนี้และไฟล์ทดสอบ 3 ไฟล์ในข้อ 4; รอบแก้ SV-02 แก้ [VesselRiskEvaluatorV2.php](private/classes/VesselRiskEvaluatorV2.php), [interval vectors](tests/vessel_risk_system_verification_interval.php) และรายงานฉบับนี้เท่านั้น ไม่แก้ migration หรือ fixture ในฐานข้อมูล งานที่ค้างใน worktree ก่อนหน้ายังคงอยู่

รอบ SV-01 แก้ [VesselRiskAssessmentV2Service.php](private/classes/VesselRiskAssessmentV2Service.php), [VesselRiskAssessmentService.php](private/classes/VesselRiskAssessmentService.php), [vessel_risk_panel.php](private/shared/vessel_risk_panel.php), ภาษา [ไทย](private/lang/th/notification.php), [อังกฤษ](private/lang/en/notification.php) และ [.gitignore](.gitignore) เพื่อไม่ละเลย migration; เพิ่ม [migration failure code](private/database/migrations/20261201_vessel_risk_failure_code.sql) และ [SV-01 test](tests/vessel_risk_sv01_validation.php) พร้อมอัปเดตรายงานนี้ ไม่แก้ evaluator, Notification validation, Primary Key, ML หรือ Transshipment Risk

Migration ใช้เฉพาะ clone และทดสอบรันซ้ำได้ ไม่รันบน source; clone มี Notification fixture ใหม่ 10 รายการจากการทดสอบสองรอบ เก็บเป็นหลักฐานและมี guard ป้องกันรันซ้ำ รวมทั้งลบเฉพาะ trigger จำลองที่สร้างเพื่อ fault injection แล้ว การเปลี่ยนแปลง schema ต้อง deploy อย่างชัดเจนก่อนใช้โค้ด V2 แต่ **ไม่ได้อนุมัติหรือเปิด V2 Live**

รอบแยกหลัง commit แก้เพิ่มเติม [add.php](public/inspector/notification/add.php), [edit.php](public/inspector/notification/edit.php), [data.php](public/inspector/notification/data.php), services/panel/ภาษาในรายการข้างต้น และ [.gitignore](.gitignore); เพิ่ม [migration marker](private/database/migrations/20261201_vessel_risk_reference_marker.sql) และ [postcommit tests](tests/vessel_risk_sv01_postcommit_validation.php) Migration รันสองครั้งเฉพาะ clone; เพิ่ม fixture postcommit 4 รายการและ HTTP 1 รายการ ลบ trigger ทดสอบแล้วและหยุด HTTP server ไม่รัน migration บน source

รอบ T ใหม่แก้ [VesselRiskAssessmentV2Service.php](private/classes/VesselRiskAssessmentV2Service.php), [VesselRiskConfigurationService.php](private/classes/VesselRiskConfigurationService.php), [VesselRiskAssessmentService.php](private/classes/VesselRiskAssessmentService.php), [add.php](public/inspector/notification/add.php), [edit.php](public/inspector/notification/edit.php), [data.php](public/inspector/notification/data.php), [panel](private/shared/vessel_risk_panel.php), ภาษา [ไทย](private/lang/th/notification.php) และ [อังกฤษ](private/lang/en/notification.php); เพิ่มชุดทดสอบ assessment-time, deadlock, source safety และ status failure ที่ลิงก์ในข้อ 7 และเพิ่ม guard ให้ [integration เดิม](tests/vessel_risk_v2_integration_validation.php), [SV-01 เดิม](tests/vessel_risk_sv01_validation.php), [postcommit เดิม](tests/vessel_risk_sv01_postcommit_validation.php). อัปเดต [requirements](VESSEL_RISK_REQUIREMENTS.md), [design](VESSEL_RISK_IMPLEMENTATION_DESIGN_TH.md) และรายงานนี้ ไม่เปลี่ยน evaluator, เกณฑ์, Primary Key, ML หรือ Transshipment Risk ในรอบนี้

เพิ่ม fixture บน clone สำหรับ assessment-time 11604–11609, deadlock ที่ผ่าน 11616–11617, source safety 11619–11621, status failure 11624–11625 และ HTTP รวม outer exception 11626; fixture จากการทดลอง deadlock ก่อนหน้าคงไว้เป็นหลักฐาน ไม่ลบข้อมูลเดิม และไม่มี migration บน source

PHP lint ผ่านเฉพาะไฟล์ PHP ที่แก้และชุดทดสอบที่เกี่ยวข้อง; `git diff --check` ผ่าน ไม่เหลือ SV-01 test trigger บน clone หรือ listener ที่ port 18764 และ `LIVE_ENABLED=false` ใน repository

รอบ SV-03 แก้ [VesselRiskPreviewService.php](private/classes/VesselRiskPreviewService.php), [fixture server](tests/vessel_risk_v2_fixture.php), [design](VESSEL_RISK_IMPLEMENTATION_DESIGN_TH.md), [implementation report](VESSEL_RISK_IMPLEMENTATION_REPORT_TH.md) และรายงานนี้; เพิ่ม [storage tests](tests/vessel_risk_sv03_storage_validation.php) และ [encoding tests](tests/vessel_risk_sv03_encoding_validation.php). เพิ่ม preview runs 15–17 เฉพาะ clone (รวม run FAILED สำหรับ write-failure); manifest ที่แก้จำลองถูก rollback และไฟล์ทดสอบชั่วคราว/link ถูกลบ ส่วน frozen evidence ของ runs ที่สำเร็จเก็บไว้ใน session fixture

PHP lint ผ่านทั้ง 4 ไฟล์ PHP ที่เกี่ยวข้องและ `git diff --check` ผ่าน; legacy inline preview runs 1–3 ยังอ่านได้ ไม่มี test listener ค้าง และ `LIVE_ENABLED=false`

รอบ 8 กรณีแก้ [configuration UI](public/superuser/vessel_risk/index.php), [V2 panel](private/shared/vessel_risk_v2_panel.php) และภาษา [ไทย](private/lang/th/vessel_risk_configuration.php)/[อังกฤษ](private/lang/en/vessel_risk_configuration.php); เพิ่มชุดทดสอบทั้งสี่ในข้อ 6.1 และอัปเดตรายงานนี้ โดยเก็บ clone fixtures Notification 11627–11628 และ versions 8–10 เป็นหลักฐาน ไม่ publish หรือแก้ configuration ของฐานข้อมูลต้นทาง

รอบข้อ 6.2 แก้ [evaluator](private/classes/VesselRiskEvaluatorV2.php) และ [assessment service](private/classes/VesselRiskAssessmentV2Service.php) เฉพาะ SV-05/SV-06; เพิ่มชุดทดสอบที่ลิงก์ในข้อ 6.2 และปรับ weighted fixture ให้มีหลักฐาน release จำลอง การทดสอบสร้าง Notification 11629–11636 เฉพาะ clone รวม 11630 ที่แสดง failure ก่อนแก้; ตารางจำลอง PIT-03 ที่สร้างเฉพาะรอบถูกลบหลังทดสอบ ไม่แก้ Design, threshold, Approved Configuration, ML หรือ Transshipment Risk

รอบข้อ 6.3 แก้ W-08 ใน [Design](VESSEL_RISK_IMPLEMENTATION_DESIGN_TH.md), [configuration UI](public/superuser/vessel_risk/index.php), ภาษา [ไทย](private/lang/th/vessel_risk_configuration.php)/[อังกฤษ](private/lang/en/vessel_risk_configuration.php), [evaluator](private/classes/VesselRiskEvaluatorV2.php), [configuration service](private/classes/VesselRiskConfigurationService.php), [preview service](private/classes/VesselRiskPreviewService.php) และ [assessment service](private/classes/VesselRiskAssessmentV2Service.php); เพิ่มชุดทดสอบตามข้อ 6.3 และ [migration typed audit reference](private/database/migrations/20261201_vessel_risk_assessment_audit_refs.sql) พร้อม exception ใน [.gitignore](.gitignore). Migration รันสองครั้งเฉพาะ clone เพื่อตรวจ restart safety; ต้อง deploy migration ก่อนใช้ assessment code ใหม่ ไม่รันบน source และไม่ backfill audit เดิม

Clone มี Notification 11637–11639, test Draft 11–14 และ preview runs 18–22 เป็นหลักฐาน; Draft 12 รับค่า preview เฉพาะการทดสอบ Published configuration ไม่เปลี่ยน Notification 11637 สร้างก่อน migration และไม่มี typed reference ย้อนหลัง; 11639 เป็น W-08 retest หลังเพิ่ม final-rule reason การทดสอบ lifecycle และ BIGINT ใช้ temporary tables จึงไม่เปลี่ยน schedule หรือ auto-increment จริง PHP lint และ targeted tests ผ่าน

รอบข้อ 6.4 แก้ [configuration UI](public/superuser/vessel_risk/index.php), [V2 panel](private/shared/vessel_risk_v2_panel.php), ภาษา [ไทย](private/lang/th/vessel_risk_configuration.php)/[อังกฤษ](private/lang/en/vessel_risk_configuration.php), เพิ่ม [reason helper](private/shared/vessel_risk_reason.php) และชุดทดสอบที่ลิงก์ในข้อ 6.4; เก็บ clone fixtures 11640–11643 และฐานข้อมูลสำเนา/backup เป็นหลักฐาน ไม่เปลี่ยนหลักเกณฑ์, threshold, Approved Configuration, PK, ML หรือ Transshipment Risk และไม่มี migration บน source

หลังแก้ UI: targeted HTTP TH/EN และ W-08 ผ่าน; PHP lint ไฟล์ PHP ที่แก้/เพิ่มรอบนี้ผ่าน, TH/EN key parity 234 keys, matrix ตรง Design 81 IDs ไม่มีซ้ำ และ `git diff --check` ผ่าน; clone ไม่มี `reg04_audit_` test trigger, Live OFF และหยุด fixture server แล้วโดย port 18764 ไม่ฟัง ไม่มี Commit/Push

## 17. Database and Source Code Integrity

- Read-only เทียบ source `urans` ทั้ง **49 ตาราง** กับ `implementation_clone.json` ด้วย row count, `CHECKSUM TABLE` และ hash ของ `SHOW CREATE TABLE`: **ไม่มีตารางเปลี่ยน** ณ 2026-12-01 07:29:17 +07:00
- ก่อนแก้ SV-02 เปรียบเทียบ SHA-256 ของไฟล์ 2,332 รายการกับ `system_verification_baseline.json` ที่เก็บก่อน interruption: **ไม่มีไฟล์เปลี่ยนหรือสูญหาย**; จากนั้น evaluator เปลี่ยนตามการแก้ SV-02 โดยตั้งใจ ไฟล์ทดสอบและรายงานใหม่ไม่อยู่ใน baseline นั้น
- PHP lint ผ่านสำหรับไฟล์ทดสอบใหม่ทั้งสาม และ `git diff --check` ผ่าน; ตรวจ `git status --short` แล้วมี worktree เดิมและไฟล์ใหม่ ห้ามตีความว่าไฟล์เดิมทั้งหมดเกิดจากรอบนี้
- `VesselRiskFeature::LIVE_ENABLED` ยังเป็น `false`; ไม่มี listener ที่ port 18764 ขณะตรวจ ไม่มี test server ใหม่
- ไม่มี Commit, Push, source migration, auto-publish, backfill หรือ retraining

### ตรวจยืนยันหลังเครื่องดับและซ่อมฐานข้อมูล — 1 ธันวาคม 2026

- เชื่อมต่อฐานข้อมูล `urans` ด้วยการตั้งค่าของแอปสำเร็จ และ `SELECT` ตอบกลับ; MariaDB 10.4.32 มี `read_only=0` จึงไม่ได้อ้างว่า server บังคับ read-only โดยการตรวจรอบนี้ใช้คำสั่งอ่านเท่านั้น ไม่แก้ข้อมูลต้นทาง
- งาน SV-02 ที่แก้และรายงานไว้ก่อนเครื่องดับยังอยู่ จึงไม่แก้ evaluator ซ้ำ ไม่เปลี่ยนหลักเกณฑ์หรือ threshold และไม่ทดสอบ System Verification ทั้งหมดใหม่
- รันเฉพาะ P9-02 จาก interval vectors: **20/20 ผ่าน** ครอบคลุมต่ำกว่า/เท่ากับ/สูงกว่า 55% และ 95% ทั้งด้านเพิ่มและลด รวมกรณี threshold ทศนิยมที่ใช้เฉพาะข้อมูลจำลอง สถานะ P9-02 คงเป็น **PASS**
- Regression ข้อมูลจำลอง P07: **8/8 ผ่าน** และ P08: **16/16 ผ่าน**; PHP lint ของ evaluator และไฟล์ vectors ที่เกี่ยวข้องผ่าน ไม่ใช้ DB ในการทดสอบเหล่านี้
- `LIVE_ENABLED` ยังคงเป็น `false`; ไม่ดำเนินการ SV-01 หรือ SV-03 และไม่มี Commit/Push ผลนี้ไม่เปลี่ยนสถานะ **NOT READY**

## 18. Remaining BLOCKED and NOT VERIFIED Cases

11 BLOCKED และ 6 NOT VERIFIED ระบุครบในข้อ 5; SIM-03, PIT-03, DQ-01 และ DQ-02 พักตามคำสั่ง ส่วน UI-01 และ MIG-01 ยังมีข้อจำกัดตามข้อ 6.4 และ 14 ไม่ใช้ simulated coverage เป็น operational evidence

## 19. System Readiness Conclusion

**NOT READY**: REG-02/REG-04 และ targeted SV-01 ผ่านตามขอบเขตที่ระบุ แต่ source contracts ทั้งเก้ายัง BLOCKED และ UI, operational rollback, concurrency, audit/security บางส่วนยังไม่ได้พิสูจน์ครบ ห้ามเปิด V2 บนระบบจริงหรืออนุมานว่าระบบพร้อมจากผลทดสอบจำลอง

## 20. Recommendations for Data Source Verification

ยังไม่เข้าสู่ขั้นตอน Data Source Verification ให้ปิด defect และทดสอบ System Verification ที่เหลือก่อน จากนั้นขอเจ้าของข้อมูลยืนยัน event admissibility, history coverage/freshness, detention/revocation state, catch/voyage semantics, actual entries, timestamp precision และ PIT revisions โดยไม่สมมติข้อมูลที่ยังไม่อนุมัติ
