# รายงานผลการทดสอบระบบ Vessel Risk V2 ฉบับสุดท้าย (End-to-End)

วันที่ทดสอบ: 1 ธันวาคม 2026
ผู้ทดสอบ: ระบบทดสอบอัตโนมัติผ่าน Browser และ CLI บน Clone เท่านั้น

## สรุปผู้บริหาร

- การพัฒนา P07–P09 (Catch per Voyage, Entry Frequency, Entry Interval) เชื่อมแหล่งข้อมูลจริง (PPS) เสร็จสมบูรณ์ตามแนวทาง conservative ที่อนุมัติ: เมื่อข้อมูลจริงยังไม่ผ่าน contract (ความละเอียดเวลา, coverage, นิยาม voyage) ระบบให้ **N/A พร้อมเหตุผลตามจริง** โดยไม่ขวางการประเมินรวม
- ทดสอบ End-to-End ครบทั้ง 10 หัวข้อผ่าน **Browser และ Workflow จริง** บน Clone แยก (`urans_test_v2_c01d57a4e621`) ตั้งแต่ตั้งค่าหลักเกณฑ์ → Publish → แจ้งเข้าเทียบท่า → ประเมินอัตโนมัติ → แสดงผล TH/EN → Snapshot → สิทธิ์ → ความเป็นอิสระจากระบบอื่น
- **ผลรวม: ระบบพร้อมส่งมอบในขอบเขตที่ทดสอบได้บน Clone** โดยมีเงื่อนไขตรวจรับที่เหลือ (ข้อ 5 ของรายงาน) ซึ่งเป็นการตรวจรับเชิงข้อมูล/นโยบายโดยเจ้าของข้อมูล ไม่ใช่ข้อบกพร่องของโค้ด
- ฐานข้อมูลต้นฉบับ `urans` **ไม่ถูกแก้ไขใดๆ**, `VesselRiskFeature::LIVE_ENABLED` ใน repository ยังคง **false (V2 Live OFF)**, และ **ไม่มีการ Commit/Push**

## 1. สภาพแวดล้อมการทดสอบ

| รายการ | ค่า |
| --- | --- |
| Clone หลัก | `urans_test_v2_c01d57a4e621` (มี V2 schema + configuration lifecycle ครบ) |
| Clone regression | `urans_test_v2_5d060dc98446` (nine synthetic, lifecycle, integration เดิม) |
| Web ทดสอบ | PHP built-in server แยก (127.0.0.1:18765) ชี้ Clone เท่านั้น ผ่าน fixture สำเนาโค้ด |
| V2 Live | เปิด `LIVE_ENABLED=true` **เฉพาะสำเนาโค้ดใน fixture** เพื่อทดสอบ workflow อัตโนมัติจริงบน Clone; ไฟล์จริงใน repository คง `false` ตลอด (คืนค่า fixture เป็น `false` หลังทดสอบแล้ว) |
| ผู้ใช้ทดสอบ | `v2_fixture_superuser` / `v2_fixture_admin` / `v2_fixture_inspector` (มีเฉพาะใน Clone) |
| ภาพหลักฐาน | `docs/vessel-risk-v2/e2e/*.png` (19 ภาพ) |

การแยกข้อมูล: รายการที่ขึ้นต้น `E2E REAL-DATA:` ใช้ข้อมูลจริงที่มีในระบบ (ไม่เติมเหตุการณ์ใดๆ); รายการ `E2E SIMULATED:` / `SIM-TEST:` เป็นข้อมูลจำลองที่สร้างบน Clone ด้วย [tests/vessel_risk_e2e_sim_fixture.php](../../tests/vessel_risk_e2e_sim_fixture.php) เท่านั้น

## 2. งาน P07–P09 ที่ปิดในรอบนี้

- [VesselRiskPpsSource.php](../../private/classes/VesselRiskPpsSource.php): จับ (capture) ข้อมูล PPS ภายใน freeze transaction เดียวกับ P01–P06 โดย
  - อ่านเฉพาะ mapping ที่ `verified_by/verified_at` ครบ + batch `COMPLETED` + `berth_date` มีค่า
  - ปฏิเสธการสืบค้นแบบไร้ดัชนี (`PPS_INDEX_UNAVAILABLE`) แทนการ scan ทั้งตารางขณะล็อก
  - ตัดข้อมูลที่รู้หลังเวลา T ทุกช่องทาง (berth/created/updated/batch completed/mapping verified)
  - `berth_date` เป็นระดับวัน จึงสรุปได้อย่างมากแค่ `DATE_PRECISION_UNCONFIRMED` ไม่ปลอมเป็นเวลาเข้าจริง (สอดคล้องหลักเกณฑ์ P08/P09 ที่ต้องการ precision ระดับวินาที)
  - P07 คง `COMPLETED_VOYAGE_CONTRACT_UNCONFIRMED` เพราะ PPS เป็น cargo ของเรือขนถ่าย ยังไม่ได้รับการรับรองให้ใช้เป็น Catch per Voyage proxy (ตามเอกสาร design ข้อ 6.3)
- ผล: ทั้ง 9 Parameters ถูกคำนวณ/บันทึก/แสดงผลครบทุกครั้ง โดย P07–P09 เป็น N/A พร้อมเหตุผล ตามข้อกำหนด "ข้อมูลไม่เพียงพอให้แสดง N/A ไม่ถือเป็นอุปสรรค"

การทดสอบ P07–P09 (CLI บน Clone): `tests/vessel_risk_pps_source_clone.php` — **PASS 15/15**; `tests/vessel_risk_pps_http.php` — **PASS TH/EN** (แสดงครบ 9 ตัวแปรและเหตุผล N/A ของ P07–P09 สองภาษา)

## 3. Test Matrix ตามหัวข้อที่สั่ง 10 ข้อ

| # | หัวข้อ | ผล | หลักฐาน |
| --- | --- | --- | --- |
| 1 | ตั้งค่าหลักเกณฑ์ น้ำหนัก Threshold | **PASS** | สร้าง draft (สำเนาค่าอนุมัติจากรุ่น 22), น้ำหนักรวมผิด → ระบบปฏิเสธ 422 "น้ำหนักรวมต้องเท่ากับ 100% พอดี" (`03-config-validate-weight-error-th.png`), ค่าอนุมัติ validate ผ่าน + save (`04-config-draft-saved-th.png`); percentile preview อ้างอิงผลชุดก่อน (SIM-03/preview tests PASS, `../percentile-preview.png`) |
| 2 | Publish และการนำไปใช้ | **PASS** | Publish รุ่น 23 ผ่านฟอร์มจริง (ต้องติ๊กยืนยัน + เวลา UTC ครบวินาที) (`05-config-published-v23-th.png`, `16-...-en.png`); DB: รุ่น 22 ถูกปิด effective_to = effective_from รุ่นใหม่; การประเมินทุกใบหลังจากนั้นใช้ "#24 / 23 / abb931d6…" จริง |
| 3 | แจ้งเข้าเทียบท่า + ประเมินอัตโนมัติ | **PASS — บน Clone (Live เปิดเฉพาะ fixture)** | Inspector กรอกฟอร์มจริงผ่าน autocomplete (`06-notification-add-form-th.png`) → redirect ไป `view.php#vessel-risk` พร้อมผลทันที (post-commit auto assessment) ใบ #11757–#11760 |
| 4 | คำนวณ 9 Parameters จากแหล่งข้อมูลจริง | **PASS ในขอบเขตข้อมูลที่มี** | P01–P06 จาก `vessel_compliance_records`/evidence/licenses ภายใต้ PIT lock; P07–P09 จาก PPS → N/A พร้อมเหตุผลจริง (P07 contract, P08/P09 `PPS_INDEX_UNAVAILABLE` บนตารางจริงที่ยังไม่มีดัชนีที่อนุมัติ); บันทึกครบ 9 แถวใน `vessel_risk_assessment_parameters` ทุกใบ |
| 5 | ความถูกต้อง LOW/MEDIUM/HIGH/N/A | **PASS** | จริง: #11757 LOW (0.00, coverage 80%) `07b-...png`; จำลอง: #11758 **MEDIUM ที่ boundary 25.00 พอดี** `09-...png`, #11759 **HIGH ที่ boundary 50.00 พอดี** `10-...png`; N/A สุดท้าย: #11756 "ข้อมูลไม่เพียงพอ" coverage 30% + ป้ายคะแนนชั่วคราว `12-...png`; N/A รายตัวแปร: P07–P09 ทุกใบ |
| 6 | Cold Start + Mandatory Override | **PASS** | Cold Start: เรือไม่มีประวัติ → LOW "ไม่พบประวัติที่บันทึกไว้ในระบบ" ทันทีโดยไม่รอ 12 เดือน และเหตุการณ์ก่อน Baseline (2026-11-01) ยังถูกนับ (เคส MEDIUM/HIGH ใช้เหตุ เม.ย./ต.ค. 2026); Override: #11760 คะแนน 18.75 (LOW) แต่ **Final HIGH** ด้วย `P04_CONFIRMED_CURRENT_STATE` + หลักฐานแสดงบนหน้าจอ `11-override-high-panel-en.png`, `11b-...-th.png` |
| 7 | หน้าจอจริง TH/EN | **PASS** | ทุกหน้า (config, ใบแจ้ง, ผลประเมิน, เหตุผล N/A) ตรวจทั้งสองภาษา: `07b/08/11/11b/16-*.png` + HTTP tests TH/EN PASS |
| 8 | Snapshot และผลย้อนหลัง | **PASS** | เปิดใบเก่าซ้ำได้ผลเดิมเป๊ะ (เวลาอ้างอิง 16:16:02.821844 คงที่); CLI: retry คง frozen input byte เดิม; รายการใบแจ้ง + Audit log แสดง `VESSEL_RISK_V2_ASSESSED` (`14-notification-list-th.png`, `17-audit-log-v2-entries.png`) |
| 9 | สิทธิ์ตาม Role | **PASS บางส่วน** | superuser เข้าหน้า config ได้; inspector และ admin ถูก redirect ออก (`13-role-inspector-denied.png`, `15-role-admin-denied.png`); inspector เห็นผลประเมินในใบแจ้งของตน; role อื่น (liaison, executive ฯลฯ) ไม่มีผู้ใช้ fixture จึง **NOT VERIFIED ผ่าน browser** (gate เป็น role-based เดียวกัน) |
| 10 | ไม่กระทบ ML / Label / Transshipment / ระบบเดิม | **PASS ในขอบเขตที่ตรวจ** | หน้า Transshipment Controls, การประเมินความเสี่ยงเดิม (legacy), dashboard ML (โมเดล READY_WITH_WARNING) ทำงานปกติ; workflow ใบแจ้ง (น้ำหนัก/ท่า/สถานะ) ไม่เปลี่ยน; CLI เดิมด้าน ML independence และ transshipment ยัง PASS; ฐานต้นฉบับไม่มีแถว/ตาราง V2 ใหม่ |

## 4. การตรวจความปลอดภัยของฐานข้อมูลต้นฉบับ (`urans`)

ตรวจหลังจบการทดสอบทั้งหมด:

- ใบแจ้ง `E2E %`/`TEST:%` = **0**, แถว `SIM-TEST:%` = **0**, ผู้ใช้ `v2_fixture_%` = **0**
- ไม่มีตาราง `vessel_risk_config*` และไม่มีแถว engine `VESSEL_WEIGHTED_V2`
- พบ 1 แถวใน `vessel_risk_assessments` วันนี้ (08:54) — เป็นเอนจิน **`VESSEL_PERCENTILE_V1`** (ระบบเดิมที่ใช้งานจริง, ผู้ใช้ id 4) เกิดก่อนเริ่มการทดสอบรอบนี้ ไม่เกี่ยวกับ V2 และไม่ได้มาจากเครื่องมือทดสอบ (เครื่องมือทั้งหมด guard ชื่อฐานข้อมูล Clone และใช้ผู้ใช้ fixture เท่านั้น)

## 5. Regression (CLI) ที่รันซ้ำในรอบนี้

| ชุดทดสอบ | ผล |
| --- | --- |
| `vessel_risk_v2_validation.php` (evaluator vectors 59 ข้อ) | PASS |
| `vessel_risk_system_verification_vectors/frequency/interval.php` | PASS |
| `vessel_risk_cold_start_vectors.php` | PASS |
| `vessel_risk_compliance_clone.php` (P01–P06 + PIT + lifecycle) | PASS |
| `vessel_risk_nine_synthetic_clone.php` (renderer 9 ตัวแปร TH/EN + gate) | PASS |
| `vessel_risk_pps_source_clone.php` (P07–P09 ใหม่) | PASS 15/15 |
| `vessel_risk_pps_http.php`, `vessel_risk_compliance_http.php` (TH/EN) | PASS |

`vessel_risk_configuration_validation.php` ต้องใช้ Clone เปล่าที่ไม่มี config version จึงไม่รันซ้ำรอบนี้ (โค้ด configuration ไม่ถูกแก้ตั้งแต่ครั้งที่ PASS; การทดสอบ UI ข้อ 1–2 ครอบคลุม lifecycle เดียวกันผ่านหน้าจอจริงแล้ว)

## 6. ข้อจำกัดคงเหลือ (NOT VERIFIED / เงื่อนไขก่อนใช้จริง)

1. **P07–P09 กรณีข้อมูลผ่านเกณฑ์จริง (READY)** — ยังไม่มีข้อมูลปฏิบัติการที่ผ่าน contract (voyage definition, actual-entry timestamp ระดับวินาที, coverage certification) จึงพิสูจน์ได้เฉพาะเส้นทาง N/A; การเปิดใช้คะแนนจริงต้องอนุมัติ: (ก) การใช้ PPS cargo เป็น catch proxy หรือแหล่งใหม่ (ข) นโยบาย date precision/complete-day proxy (ค) ดัชนี PPS (`pps_vessel_mapping.vessel_id`, `pps_port_calls.vessel_name`) บนฐานจริง (ง) กลไก coverage evidence ที่มี writer ปฏิบัติการ
2. **Operational source contract P01–P06** — ความหมาย `VERIFIED`/`CONVICTED`, ความครบของช่องทางบันทึกเหตุ และ lifecycle evidence writer จริง ต้องตรวจรับโดยเจ้าของข้อมูล (ผลจำลองไม่รับรองข้อมูลปฏิบัติการ)
3. **Live-ON บนระบบจริง** — พฤติกรรม auto-assessment พิสูจน์บน Clone ที่เปิด flag เฉพาะ fixture; การเปิดจริงต้องทำตามขั้นตอน deployment/migration ที่อนุมัติ (migration V2 ยังไม่รันบนฐานจริง)
4. **โหลด/Concurrency ระดับ production** — ทดสอบ lock/PIT บน Clone แล้ว แต่ไม่ได้วัด workload จริง, deadlock ภาคสนาม, หรือ isolation ของ environment อื่น
5. **Role อื่นนอกจาก superuser/admin/inspector** — ไม่มีบัญชี fixture จึงไม่ได้ทดสอบผ่าน browser
6. หมายเหตุย่อย: แบนเนอร์ "การประเมินจริง: ปิด" ในหน้า config/ผลประเมินเป็นข้อความคงที่ ไม่ได้อ่านค่า flag จริง (ไม่กระทบการทำงาน; ควรพิจารณาแก้เมื่อเปิด Live จริง)

## 7. สรุปความพร้อมส่งมอบ

**พร้อมส่งมอบในขอบเขต Clone-verified**: โค้ด V2 ครบทั้งสาย (configuration → publish → freeze → source adapter → evaluator → snapshot → UI TH/EN → audit → role gate) ทำงานถูกต้องตามหลักเกณฑ์ที่อนุมัติ รวมถึง boundary ของ threshold (25/50), Mandatory Override, Cold Start Policy และการกัน N/A อย่างปลอดภัยของ P07–P09 โดยไม่มีผลกระทบต่อฐานต้นฉบับ, ML, Label Pipeline, Transshipment Risk และระบบเดิม

การเปิดใช้งานจริง (V2 Live ON) ให้ดำเนินการหลังผ่านการตรวจรับข้อ 6.1–6.4 และได้รับอนุมัติ migration/deployment เท่านั้น — ยังไม่ Commit/Push จนกว่าจะได้รับอนุมัติ

## ภาคผนวก: ใบแจ้งทดสอบบน Clone

| ใบแจ้ง | เรือ | ชนิดข้อมูล | ผล |
| --- | --- | --- | --- |
| #11757 | AUNG SOE MIN (522) | จริง | LOW 0.00 / coverage 80% / P07–P09 N/A |
| #11758 | CHIT THA MEE-27 (529) | จำลอง (เหตุ เม.ย. 2026) | MEDIUM 25.00 |
| #11759 | PHYO PHYO KYAW (533) | จำลอง (เหตุ ต.ค. 2026) | HIGH 50.00 |
| #11760 | MYAT THU AUNG-15 (534) | จำลอง (กักเรือ + evidence) | Final HIGH (override), score 18.75 |
| #11756 | TEST: COLD PIT (ชุดก่อน) | จำลอง | INSUFFICIENT_DATA / coverage 30% |
