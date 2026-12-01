# รายงานการพัฒนาและทดสอบ Vessel Risk V2: Source Integration

วันที่ 1 ธันวาคม 2026  
สถานะรวม: **ยังไม่พร้อมตรวจรับ / V2 Live OFF** — P01–P06 ผ่านการทดสอบตามกรณีจำลองที่ระบุ แต่ยังไม่พิสูจน์ source contract และ lifecycle สำหรับการใช้งานจริง; End-to-End โดยใช้ source จริงครบ P01–P09 **ไม่ผ่านขอบเขตที่ร้องขอ** เพราะ P07–P09 ยัง BLOCKED

## 1. ขอบเขตและสิ่งที่เปลี่ยน

- [Compliance source](private/classes/VesselRiskComplianceSource.php) อ่าน `vessel_master`, `vessel_compliance_records`, `ref_compliance_record_types`, `vessel_risk_evidence` และ `vessel_licenses` ภายใน transaction แบบ REPEATABLE READ พร้อมล็อกก่อนจับ T. อ่าน event ตามกลุ่ม/type/flag และตรวจสถานะ; event วันเดียวกับ T หรือวันตรง boundary 6/12 เดือนที่มีเพียง DATE ให้ N/A เมื่อยังแยกเวลาไม่ได้. ประวัติก่อน Baseline ยังคำนวณ
- [Source adapter](private/classes/VesselRiskSourceAdapter.php) และ [freeze service](private/classes/VesselRiskAssessmentV2Service.php) ทดลองรับผล P01–P06 จาก locked capture สำหรับ version ที่มี Baseline; provider อื่นและ P07–P09 ยังไม่ผ่าน READY gate. สืบค้นสำเร็จและไม่มีรายการที่เข้าเกณฑ์ใน fixture ให้ LOW; รายการที่ยังยืนยันไม่ได้ให้ N/A พร้อมเหตุผล. หากการเชื่อมต่อ/transaction ล้มเหลวจนบันทึกไม่ได้ flow บันทึก FAILED เมื่อทำได้และ log ข้อผิดพลาด ไม่อ้างว่าบันทึก N/A สำเร็จ
- P02 ตัด special event P03–P05 ที่เป็นแถวเดียวกัน และให้ N/A เมื่อมีทั้ง generic และ special rows ที่ยังพิสูจน์ identity ข้ามแถวไม่ได้. type/flag ที่ขัดกันในเหตุที่มีผลให้ N/A
- P04/P05 ใช้หลักฐาน lifecycle แบบ append-only ใน `vessel_risk_evidence` ที่ผูก source id และ hash revision; ตรวจเวลา, hash, ช่วงมีผล, ผู้สืบทอด (`supersedes_id`) และข้อมูล license ที่จำเป็น. มี confirmed current override ให้ HIGH แม้ประวัติรายการอื่นยังไม่ยืนยัน. **หลักฐานในชุดทดสอบเป็นข้อมูลจำลอง ไม่ใช่การรับรองสถานะ operational**
- เพิ่ม [index migration](private/database/migrations/20261201_vessel_risk_compliance_pit_index.sql) สำหรับ `(vessel_master_id,id)` โดยไม่เปลี่ยน Primary Key; รันสองครั้งเฉพาะ Clone แยกและตรวจ PK ของ `vessel_compliance_records` ก่อน/หลังตรงกัน. ตรวจ metadata ฐานต้นทางแล้วไม่มี index ใหม่นี้
- เพิ่ม [ชุดทดสอบ source/freeze บน Clone](tests/vessel_risk_compliance_clone.php) และ [HTTP test](tests/vessel_risk_compliance_http.php); อัปเดต [Design](VESSEL_RISK_IMPLEMENTATION_DESIGN_TH.md). ข้อความแสดงข้อผิดพลาด source schema รองรับ TH/EN

ทดสอบบน Clone แยก `urans_test_v2_c01d57a4e621` ซึ่ง restore จาก backup Clone เดิม; เพิ่ม fixture record, evidence, notification และ Baseline configuration version จำลองเฉพาะ Clone นี้. ตรวจ hash ของ version เดิมไม่เปลี่ยน; การ publish version จำลองมีผลกับ schedule ใน Clone แยกเท่านั้น. Regression บางชุดใช้ Clone เดิม `urans_test_v2_5d060dc98446` กับ temporary tables. ไม่มีการแก้ข้อมูลหรือ migration บนฐานต้นทาง, ไม่เปลี่ยน Primary Key, คะแนน/น้ำหนัก/threshold, ML, Label Pipeline หรือ Transshipment Risk; ไม่ Commit/Push

## 2. Test Matrix

PASS ในตารางหมายถึงเฉพาะ fixture และขอบเขตที่อธิบาย ไม่ใช่การรับรองข้อมูลจริง

| กรณี | ผล | หลักฐาน |
| --- | --- | --- |
| ไม่มีประวัติที่เข้าเกณฑ์ P01–P06 | **PASS — Clone fixture** | `startAfterCommit` → source capture → freeze → evaluator → บันทึกผล: ทั้งหก LOW พร้อม `NO_RECORDED_HISTORY`; ไม่รอ 12 เดือนหรือรับรองไม่มีประวัติรายลำ |
| ประวัติก่อน Baseline และเปลี่ยน Baseline | **PASS — ขอบเขตทดสอบ** | Clone event P01 อายุ 8 เดือนก่อน Baseline ได้ MEDIUM; cold-start vectors และ clone lifecycle ทดสอบ Baseline ต่างค่าและรักษาเหตุเก่า ด้วย input จำลอง |
| ข้อมูลไม่ยืนยัน/สืบค้นไม่ได้ | **PASS บางส่วน** | record UNVERIFIED, legal outcome ไม่ยืนยัน, type/flag ขัดกัน, lifecycle ไม่พร้อม และ hash evidence ผิด ให้ N/A; schema ขาด field จำลองใน temporary table ให้ reason ที่แปล TH/EN. ไม่ได้จำลอง network failure จริงขณะบันทึกผล |
| P02 ซ้ำกับ P03–P05 | **PASS บางส่วน** | denial แถวเดียวไม่ถูกนับ P02 และถูกนับ P03; generic และ special แยกแถวที่ยังแยกเหตุไม่ได้ให้ P02 N/A. ยังไม่ได้พิสูจน์ canonical event identity ในข้อมูลปฏิบัติการ |
| P04 กัก/ปล่อย และ override | **PASS — Clone fixture** | event เก่าโดยไม่มีสถานะให้ N/A; หลักฐานจำลอง DETAINED ให้ HIGH แม้มี unverified record อื่น; RELEASED ที่ supersede แล้วใช้ recency; ผล HIGH เก่าคงเดิม |
| P05 เพิกถอน/ใบอนุญาตใหม่ และ override | **PASS — Clone fixture** | หลักฐานจำลองเพิกถอนโดยไม่มี replacement ให้ HIGH แม้มี unverified record อื่น; VALID_REPLACEMENT ที่ supersede พร้อม license จำลอง active/unexpired กลับใช้ recency; payload/hash ไม่ตรงให้ N/A |
| ไม่ใช้เหตุ/หลักฐานหลัง T | **PASS บางส่วน** | เหตุวันที่อนาคตและ lifecycle evidence ที่ known หลัง T ไม่เปลี่ยนผล; insert หลัง source capture ถูก lock timeout จาก connection ที่สอง และหลังปลด lock การประเมินใหม่เห็นข้อมูลใหม่ |
| Concurrent mutation และ PIT | **PASS บางส่วน / NOT VERIFIED สำหรับ operational load** | บน MariaDB Clone ใช้สอง connections ทดสอบว่า insert compliance, update record/type, insert license/evidence รอจน lock timeout ระหว่าง capture. ไม่ได้ทดสอบทุก isolation/plan, commit ordering แบบครอบคลุม, workload หรือ deadlock ภาคสนาม; ไม่ยืนยันการ reconstruct ข้อมูลย้อนหลังที่ไม่เคย freeze |
| ผลย้อนหลังและ ML independence | **PASS บางส่วน** | ผล JSON เดิมคง byte-for-byte หลังเพิ่ม record, cancel และ release; clone lifecycle จำลองเปลี่ยน active/no active model ใน temporary tables แล้วยืนยันผลเดิม. ไม่แก้หรือทดสอบกลไก ML ทั้งระบบ |
| UI TH/EN | **PASS บางส่วน** | HTTP Clone แสดงผลที่ผ่าน source/freeze จริงของ fixture พร้อม P01–P09, Baseline, no-history reason และคำเตือน LOW สองภาษา; ตรวจ renderer ของผลดังกล่าวด้วย. P07–P09 ในผลนี้เป็น N/A ไม่ใช่ READY |
| Evaluator และการบันทึก P01–P09 | **PASS เฉพาะ synthetic input** | [nine synthetic test](tests/vessel_risk_nine_synthetic_clone.php) คำนวณ/บันทึกครบเก้าและแสดง renderer TH/EN แต่สร้าง frozen input จำลองโดยตรงและ **ข้าม freeze gate** |
| End-to-End จาก source ถึงหน้าจอครบเก้า READY | **FAIL / NOT VERIFIED** | P07–P09 strict source ยัง BLOCKED; exploratory P08/P09 ไม่ใช่ operational evidence. ห้ามตีความ renderer เก้า label หรือ synthetic input ว่าผ่าน source E2E |
| PHP lint / regression | **PASS** | lint source/test ใหม่; cold-start vectors/clone, V2 vectors, P07–P09 calculation vectors และ nine synthetic clone ผ่าน. ความผิดพลาดที่จงใจฉีดถูก log. HTTP fixture server หยุดแล้ว |

ไม่รัน System Verification ทั้งหมดซ้ำ และไม่เปลี่ยนสถานะ SIM-03, PIT-03, DQ-01 หรือ DQ-02 ที่พักไว้ใน matrix เดิมจากผลย่อยข้างต้น

## 3. ข้อจำกัดที่มีผลและงานที่ยังต้องดำเนินการ

1. **Operational source contract ยังไม่ยืนยัน:** ข้อมูลจริงที่ตรวจมีแต่ UNVERIFIED/ไม่ ACTIVE และไม่พบ writer การยืนยันใน repository ที่ตรวจ. การใช้ `ACTIVE`/`VERIFIED`, ความครบของชนิดเหตุ, ความหมายกฎหมาย P01 และ source scope ต้องตรวจรับโดยเจ้าของข้อมูลก่อนนำไปใช้จริง. Code ปัจจุบัน conservative สำหรับ P01: VERIFIED ที่ไม่ใช่ `CONVICTED` ให้ N/A; **ไม่ได้ประกาศว่า CONVICTED เป็นเกณฑ์เดียวที่อนุมัติแล้ว**. การทดสอบ fixture ไม่พิสูจน์ว่าระบบจริงรองรับการยืนยันเหตุครบทุกช่องทาง
2. **Lifecycle evidence ยังไม่มี operational writer ที่พิสูจน์ได้:** JSON `verified`, provenance, `replacement_checked` และ hash ที่สร้างด้วยมือใน fixture เป็นเพียง test data. Hash ป้องกันการเปลี่ยน payload หลังสร้าง ไม่รับรองผู้ให้หลักฐาน ความถูกต้องของคำสั่งกัก/ปล่อย หรือว่า license เป็น replacement จริง. ต้องมีหลักฐานและวิธีบันทึกที่เชื่อถือได้จาก workflow ที่มีอยู่ก่อนใช้ผล P04/P05; ไม่มีเหตุที่พิสูจน์ได้ไม่ใช่เหตุให้รอเหตุจริงหรือเพิ่มการรับรองไม่มีประวัติรายลำ
3. **เวลา T และ locking:** implementation จับ T หลังล็อก source จึงอาจเลื่อนเวลาประเมินเมื่อรอ transaction อื่น; ต้องพิจารณาความสอดคล้องกับนิยาม T ที่อนุมัติและผลกระทบก่อน deployment. การล็อก reference types ทั้งตารางและช่วง index อาจกระทบงานเขียนและเกิด lock timeout/deadlock; ยังไม่ได้วัด production workload. ผลทดสอบบน Clone ไม่รับประกัน isolation หรือ execution plan ใน environment อื่น
4. **ความละเอียดวันที่/ข้อมูลหลัง T:** เนื่องจาก `record_date` มีระดับวัน จึงให้ N/A สำหรับวันที่ตรงวัน T หรือ boundary 6/12 เดือน แทนการเดาเวลา. Current row capture ไม่สร้างหลักฐานย้อนหลังสำหรับ assessment ที่ไม่เคย freeze. การ reconstruct หรือยืนยันข้อมูลที่เกิด/ทราบก่อน T ต้องมีหลักฐานจริง ไม่ใช่ timestamp หรือ hash อย่างเดียว
5. **P07–P09:** ยังไม่พิสูจน์ voyage, actual arrival, identity, coverage และ PIT จึงคง BLOCKED และยังไม่ผ่าน E2E เก้า READY. ไม่มีการแก้หลักเกณฑ์หรือสร้าง source readiness ปลอมเพื่อให้ทดสอบผ่าน
6. **Migration/deployment:** ก่อนนำไปใช้ต้องทบทวนและอนุมัติ source contract, lifecycle evidence, T และ lock/performance; ตรวจ backup/rollback, schema และ index บน environment เป้าหมายก่อนเสนอรัน migration. Migration ใหม่ยังไม่รันบน source/production; ไม่เปิด V2 Live จนผ่านการตรวจรับและดำเนินการตามขั้นตอน deployment ที่อนุมัติ

รายละเอียดข้อมูลต้นทางเดิมอยู่ใน [รายงานตรวจ source](VESSEL_RISK_DATA_SOURCE_VERIFICATION_P01_P06_TH.md); รายงานนั้นเป็น snapshot แบบ read-only ณ เวลาตรวจ ไม่ใช่หลักฐานว่าข้อมูลหรือ contract ในอนาคตครบถ้วน
