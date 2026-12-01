# Implementation Design: Vessel Risk Assessment และ Superuser Vessel Risk Configuration

สถานะ: **Implementation Design เท่านั้น — ยังไม่อนุมัติให้พัฒนา/เปิดใช้**

ตรวจ Local `urans` ณ **2026-12-01T04:14:33+07:00**; เวลาอ้างอิง Asia/Bangkok
ใช้ข้อกำหนดแนบล่าสุด 16 หมวดของผู้ใช้แทนข้อกำหนดเดิมทั้งหมดสำหรับการออกแบบนี้
เอกสารเดิมยังคงอยู่เพื่อเป็นหลักฐาน ไม่แก้ประวัติหรือทำให้ระบบเดิมเปลี่ยนพฤติกรรม

การอ่านสถานะ:

- **A — ข้อกำหนดปัจจุบัน**: สิ่งที่ระบุให้ทำในฉบับล่าสุด ไม่ได้หมายถึงอนุมัติลงมือแก้ระบบแล้ว
- **T — Default ชั่วคราว**: P9 ใช้ 55/95 ตามฉบับล่าสุด แต่ต้องทวนสอบและไม่เปิดใช้เอง
- **P — ข้อเสนอรออนุมัติ**: วิธีออกแบบ/นโยบายที่ยังไม่ได้รับการตัดสินจากผู้ใช้
- **BLOCKED**: ข้อมูล/หลักฐานยังไม่พร้อม ไม่อนุมานเป็น LOW และไม่ใช้ผลวิเคราะห์ย้อนหลังแทน operational validation

เอกสารหลักฐาน:
[Catch per Voyage](VESSEL_RISK_CATCH_ANALYSIS_TH.md),
[Port Entry Frequency](VESSEL_RISK_PORT_ENTRY_FREQUENCY_ANALYSIS_TH.md).
ค่าที่เสนอในรายงานเก่าไม่ลบล้าง Default ใหม่ เช่น P8 ต้องใช้ 55/95 ไม่ใช่ 56.52/95.14
และ P7 ใหม่ต้องใช้เที่ยวที่เสร็จแล้ว ไม่ใช้ข้อมูลเที่ยว Notification ปัจจุบัน

## 1. Executive Summary

เสนอขยาย service และ panel Vessel Risk เดิมเป็น engine รุ่น `VESSEL_WEIGHTED_V2`
ใช้ 9 Parameters ตามลำดับใหม่, Rule-based classification ราย Parameter และ Weighted Score
อ่านเกณฑ์จาก Published Vessel Configuration ที่ตรึงเวอร์ชัน ไม่อ่านเกณฑ์จาก ML Contract
เพิ่มหน้าจอ Configuration เฉพาะ Superuser โดยไม่สร้างหน้าประเมินเรือซ้ำ

สิ่งที่เป็น A: น้ำหนัก 15/10/15/15/15/10/10/5/5, recency 6/12 เดือน,
special conditions P4/P5, own-vessel baseline P7–9, P7=30/65, P8=55/95,
P9=55/95 ชั่วคราว, DQ/point-in-time, versioning, audit, simulation และ TH/EN

สิ่งที่ยังเป็น P: คะแนนเริ่มต้นที่ผู้ใช้ระบุว่า “เสนอ” 0/50/100, Final cutoffs,
minimum weighted coverage, Final override เมื่อถูกกัก/เพิกถอน, semantic edge cases ของแหล่งข้อมูล
และรายละเอียด schema/การ rollout ในเอกสารนี้

ข้อเสนอเพื่อพิจารณา: Final LOW `[0,50)`, MEDIUM `[50,75)`, HIGH `[75,100]`,
Minimum Weighted Coverage **80%**; ไม่ใช่ค่าที่พิสูจน์จาก outcome แล้ว
ต้องตัดสิน Final override ก่อน Publish แรก ไม่ใช้พฤติกรรม override ของระบบเก่าแทนการอนุมัติ

ข้อมูลปัจจุบัน: 49 ตาราง, Master 423 ลำ, PPS 12,421 Port Calls;
strict mapping ปัจจุบัน 11,158 แถว แต่ PPS สิ้นสุดมิถุนายนและนำเข้ากรกฎาคม
ไม่มี evidence รับรอง completeness/arrival lifecycle ครบ
Compliance มี 6 แถว ไม่มี ACTIVE/VERIFIED, Assessment/Status ใน source DB ยังไม่มีแถว
**ยังรับรอง production readiness ของทั้ง 9 Parameters ไม่ได้**
ไม่มีการนำผลประเมินทดสอบในฐานแยกมาเป็นข้อมูลจริง

## 2. Current System Analysis

| จุดตรวจจริง | พฤติกรรมปัจจุบัน | ผลต่อแบบใหม่ |
| --- | --- | --- |
| [VesselRiskAssessmentService](private/classes/VesselRiskAssessmentService.php#L7) | `VESSEL_PERCENTILE_V1`; 9 ช่องลำดับเก่า; คำนวณได้บางช่องจากจำนวนเหตุการณ์ | แยก engine version และ stable parameter code ห้ามตีความ array index เดิมเป็น P1–9 ใหม่ |
| [calculate](private/classes/VesselRiskAssessmentService.php#L49) | midrank Percentile เทียบเรือลำอื่นที่มี ACTIVE history; ค่าเฉลี่ยคะแนนน้ำหนักเท่ากัน | ไม่ใช้ใน V2 ซึ่งใช้ recency/own history และน้ำหนักที่ตั้งได้ |
| [publishedContract](private/classes/VesselRiskAssessmentService.php#L265) | gate โดย feature list ใน metadata ของ active ML model | V2 ไม่เรียก ไม่ขึ้นกับ Publish ML; ไม่แก้ ML activation |
| [Rule/DQF](private/classes/VesselRiskAssessmentService.php#L55) | max ของ percentile level กับ DQF rule level; missing identity อาจเป็น MEDIUM | ไม่สืบทอดเป็น Final policy ใหม่โดยเงียบ ๆ; identity/DQ ที่จำเป็นไม่ชัดให้ N/A พร้อมเหตุผล |
| [add](public/inspector/notification/add.php#L219), [edit](public/inspector/notification/edit.php#L356) | mark revision ใน transaction แล้ว attempt แยก transaction หลังบันทึก | รักษา flow ไม่ให้ Vessel Risk failure ย้อนล้ม Notification ที่บันทึกแล้ว |
| [current/status](private/classes/VesselRiskAssessmentService.php#L224) | revision token, latest status pointer, append assessment snapshot; ปฏิเสธ stale token | ใช้ต่อ เพิ่ม frozen context สำหรับ T/config/source manifest |
| [view](public/inspector/notification/view.php#L1), [panel](private/shared/vessel_risk_panel.php#L1) | หน้า Inspector เดิม; GET อ่าน snapshot, POST retry | ขยาย panel เดิม แยก renderer V1/V2 และ retry ไม่เปลี่ยน T/config โดยไม่แจ้ง |
| [Superuser dashboard](public/superuser/index.php#L1), [menu](private/shared/sidebars/sidebar_superuser.php#L48) | มี menu ML/compliance แต่ไม่มี Vessel Configuration | เพิ่ม module ภายใต้ Superuser ไม่ใช้ ML definitions แทน |
| [Audit model](private/models/Auditlog.php#L3) | `audit_logs` เก็บ actor/action/description; `record_id` เป็น INT | reuse actor/audit infrastructure; เพิ่ม structured detail ไม่เปลี่ยน PK เดิม |
| [Historical PPS](private/classes/HistoricalVesselFeatureService.php#L323) | AREP-first COALESCE, ไม่ตรวจ known-at/coverage | ห้ามใช้ resolver นี้เป็น calculation contract V2 โดยตรง เพราะใช้ร่วมกับ ML |

ข้อควรระวังของงานอ่าน:
[ML registry constructor](private/classes/MLModelRegistryService.php#L9) และ
[ML definition constructor](private/classes/MLDefinitionRegistryService.php#L5) อาจ ensure schema;
[license eligibility](private/classes/VesselLicenseStatusService.php#L69) เรียก sync และอิงวันนี้
จึงไม่ได้ instantiate service เหล่านี้ในการสำรวจ ใช้ PDO SELECT/SHOW/CHECKSUM ตรง

## 3. Approved Requirements / ข้อกำหนดปัจจุบันและสถานะอนุมัติ

| ID | รายการ | สถานะ |
| --- | --- | --- |
| A01 | 9 Parameters และน้ำหนักรวม 100% ตามตารางข้อ 4 | A; น้ำหนักได้รับความเห็นชอบชัดเจน |
| A02 | P1–6 ใช้เหตุการณ์ล่าสุด; HIGH <6 เดือน, MEDIUM 6–<12, LOW ≥12 หรือ no-history ที่ยืนยันได้ | A |
| A03 | P4 ยังถูกกัก / P5 เพิกถอนและยืนยันไม่มีใบอนุญาตใหม่ถูกต้อง: Parameter HIGH | A; ห้าม Superuser ปิดเงื่อนไขพิเศษด้วยการปรับ recency |
| A04 | P7 12 เดือนก่อนเที่ยว, ≥10 เที่ยว; 30/65 | A |
| A05 | P8 Target 60 วัน / Reference ก่อน Target 360 วัน, 6×60, ≥20 เที่ยว; 55/95 | A |
| A06 | P9 completed interval สองครั้งล่าสุด / Reference ก่อน interval start 360 วัน, ≥20 intervals | A; Threshold 55/95 เป็น T |
| A07 | known-before-T, mapping, cancellation, completeness, freshness, N/A reasons | A; ไม่เปิดใช้เกณฑ์ที่ยังไม่พร้อมเอง |
| A08 | UI ปรับ period/minimum/score/weight/percentile/threshold ได้ตามชนิด; immutable Published; TH/EN | A |
| A09 | Weighted Score ตาม available weights; ไม่มีตัวหารห้ามเป็น LOW | A |
| A10 | ผลเดิมไม่เปลี่ยน, Superuser-only configuration, audit ทุกการเปลี่ยน | A |
| A11 | ไม่แก้ ML/labels/Transshipment; ใช้หน้าผล Vessel Risk เดิม | A |
| P01 | Default parameter scores 0/50/100 | ผู้ใช้เรียกว่า “เสนอ”; บันทึก Draft ได้ รอยืนยันก่อน Publish แรก |
| P02 | Final cutoffs 50/75 และ Coverage 80% | ข้อเสนอข้อ 8 รออนุมัติ |
| P03 | Final hard override จาก P4/P5 และลำดับเทียบ coverage | ต้องให้ผู้ใช้เลือกตามข้อ 8.3 |
| P04 | Mapping/type overlap, completion/coverage contracts, boundary/date precision, schema และ rollout | ข้อเสนอรายละเอียดในฉบับนี้ รออนุมัติ |

การอนุมัติ default ไม่เท่ากับรับรองความพร้อมข้อมูล และไม่ให้สิทธิแก้ Source/DB ในงานออกแบบนี้

## 4. Parameter Definitions

| Code | No. / Parameter (EN) | ชื่อไทย | Weight % | Logic |
| --- | --- | --- | --- | --- |
| P01 | 1 Legal Violation History | ประวัติการกระทำผิดกฎหมาย | 15 | latest-event recency |
| P02 | 2 Administrative Action History | ประวัติมาตรการทางปกครอง | 10 | latest-event recency |
| P03 | 3 Port Entry Denial History | ประวัติการปฏิเสธเข้าเทียบท่า | 15 | latest-event recency |
| P04 | 4 Vessel Detention History | ประวัติการกักเรือ | 15 | recency + ongoing detention |
| P05 | 5 License Revocation History | ประวัติการเพิกถอนใบอนุญาต | 15 | recency + revoked/no valid replacement |
| P06 | 6 Confirmed Abnormal Event History | ประวัติเหตุการณ์ผิดปกติที่ยืนยันแล้ว | 10 | latest confirmed event recency |
| P07 | 7 Catch per Voyage | ปริมาณสัตว์น้ำต่อเที่ยว | 10 | own-vessel quantity deviation |
| P08 | 8 Port Entry Frequency | ความถี่เข้าเทียบท่า | 5 | own-vessel count deviation |
| P09 | 9 Port Entry Interval | ช่วงห่างระหว่างการเข้าเทียบท่า | 5 | own-vessel completed-interval deviation |
| Total | | | 100 | P1–6=80%; P7–9=20% |

Code คงที่ไม่ขึ้นกับชื่อแปลหรือ sort order:
`legal_history→P01`, `administrative_history→P02`, `entry_denial→P03`,
`detention_history→P04`, `license_history→P05`, `abnormal_history→P06`,
`average_cc→P07` เป็นเพียง legacy mapping label ไม่ใช่ความหมายสูตร,
`entry_frequency→P08`, `entry_interval→P09`
ห้าม rewrite JSON หรือคะแนน snapshot V1 ให้กลายเป็น V2

## 5. Data Source and Field Mapping

| Parameter | ตาราง/ฟิลด์ที่มีจริง | สิ่งที่ยังต้องยืนยัน / proposed adapter contract |
| --- | --- | --- |
| P1 | `vessel_compliance_records.record_group=LEGAL_VIOLATION`, record_date, vessel_master_id | ประเภทความผิด/สถานะคำวินิจฉัยที่นับ, verification เวลาใด, source completeness |
| P2 | `record_group=ADMINISTRATIVE_ACTION` + record_type_id | กลุ่มนี้รวม PORT_ENTRY_DENIED, VESSEL_DETAINED, LICENSE_REVOKED ซึ่งซ้ำ P3–5; ต้องอนุมัติ mapping policy |
| P3 | `port_entry_denied_flag` และ type `PORT_ENTRY_DENIED` | ถ้า type/flag ขัดกันต้อง resolve ไม่ใช้ text keyword เดา |
| P4 | `vessel_detained_flag` และ type `VESSEL_DETAINED` | flag เป็นประวัติ ไม่ใช่ current detention; ต้องมีคำสั่งกัก/ปล่อย + effective time + known-at |
| P5 | `license_revoked_flag`, type `LICENSE_REVOKED`, `vessel_licenses` | ต้องยืนยัน current revocation และไม่มี replacement ที่ถูกต้อง ไม่ใช่แค่ไม่พบ row |
| P6 | `record_group=ABNORMAL_EVENT`, `verification_status=VERIFIED` | VERIFIED known ก่อน T; ไม่แปลง DQF/ML anomaly ที่ยังไม่ยืนยันเป็น confirmed event |
| P7 | `SUM(pps_catch_items.quantity_kg)` GROUP BY port_call_id ก่อน join identity | Port Call ไม่ใช่ fishing voyage ที่พิสูจน์แล้ว; ต้องยืนยัน voyage start/end, quantity finalization และ cargo/catch meaning |
| P8 | `pps_port_calls.berth_date`, ID, source_key, mapping, batch | ต้อง actual-entry identity/lifecycle/coverage; ไม่ใช้ AREP/ETA แทน |
| P9 | actual-entry events สองครั้งล่าสุดจาก adapter เดียวกับ P8 | ต้องลำดับเวลาและ arrival IDs ที่ไม่ซ้ำ; ไม่ใช้ age since last entry |
| Identity | `vessel_master.id`, registry_id, deleted_at; `pps_vessel_mapping` | unique strict target, aliases มีหลักฐาน/เวอร์ชัน; ไม่ใช้ชื่ออย่างเดียวหรือ strip prefix โดยอัตโนมัติ |
| Availability | created_at/updated_at, batch completed_at, mapping verified_at | เป็น proxy ของ current version ไม่ใช่ durable historical knowledge time ที่พิสูจน์ครบ |

เสนอ P1–6 ใช้ ACTIVE + VERIFIED + admissible source/type ตาม source contract
แต่ `VERIFIED` ไม่เท่ากับ `CONVICTED`; ขอบเขต P1 ต้องให้เจ้าของงานกฎหมายรับรอง
`ref_compliance_record_types.default_score` เป็นคะแนน severity ของอีก module ไม่ใช่ parameter score ใหม่
ไม่แก้ค่าหรือเรียก severity มาทดแทน 0/50/100

ตามคำสั่งล่าสุด P2 ต้องไม่นับเหตุเดียวกับ P3–5 ซ้ำ; adapter ตัด special type จาก P2
และหากมีทั้ง generic และ special administrative records ที่ยังพิสูจน์ identity ของเหตุข้ามแถวไม่ได้
ให้ P2 เป็น N/A แทนการสมมติว่าเป็นคนละเหตุหรือเหตุเดียวกัน
ห้ามแอบใช้ group-max/cap หรือลดน้ำหนัก P8/P9 จากข้อเสนอรายงานเก่า เพราะฉบับนี้กำหนด 5%+5% ไว้แล้ว

ปัจจุบันไม่มี typed release/current-revocation/issued-valid-from ครบ:
`case_status=CLOSED`, `record_status=ACTIVE`, `is_active=0`, expiry ผ่านแล้ว หรือ Master inactive
ไม่พิสูจน์ว่า “ยังถูกกัก” หรือ “ถูกเพิกถอนและไม่มีใบอนุญาตใหม่”
License helper ปัจจุบันจำกัดบาง flow กับ MYANMAR, sync สถานะและใช้วันที่ปัจจุบัน
ไม่ใช้ helper ที่เขียนข้อมูลนั้นเพื่อจำลอง license validity ณ T

## 6. Calculation Logic

### 6.1 Clock, boundaries และ recency P1–6

`T` ของ V2 = เวลา DB เริ่มกระบวนการประเมินจริงหลัง Notification Commit สำเร็จ
ไม่ใช่ Notification Time, revision marker, วันที่ที่ผู้ใช้กรอก หรือเวลาประเมินเสร็จ
เก็บ `assessment_reference_at=T` และ `assessed_at=เวลาเสร็จ` แยกจาก Notification revision marker
ทุกค่าอ้าง timezone ชัดเจน; ใช้ Asia/Bangkok ตามระบบและ ISO offset ใน snapshot

ให้ `E` = เหตุการณ์ล่าสุดที่ยืนยันแล้วของ Parameter นั้น ซึ่งเกิดและพร้อมก่อน T
เสนอการเทียบ DATE เมื่อ source มีแค่วัน: `D=DATE(T)`, ไม่ใช้เหตุการณ์วันเดียวกับ D
ยกเว้นมีเวลายืนยันที่ละเอียดพอและนโยบาย date precision ได้รับอนุมัติ
คำนวณ `B6=DATE_SUB(D,INTERVAL 6 MONTH)`, `B12=DATE_SUB(D,INTERVAL 12 MONTH)`
ใช้ calendar-month clamp แบบ MySQL ไม่แปลง 6 เดือนเป็น 180 วัน

| Condition เมื่อข้อมูลที่จำเป็นผ่าน DQ | Parameter level |
| --- | --- |
| P4 ยืนยันว่ากำลังกัก ณ T | HIGH ไม่สนอายุเหตุ |
| P5 ยืนยันยังเพิกถอนและไม่มี valid replacement ณ T | HIGH ไม่สนอายุเหตุ |
| E > B6 และ E < D | HIGH |
| B12 < E ≤ B6 | MEDIUM |
| E ≤ B12 | LOW |
| ตรวจสอบสำเร็จตาม contract และไม่พบประวัติที่บันทึกไว้ในระบบ | LOW |
| สืบค้นล้มเหลว หรือไม่ยืนยัน latestness, source contract, PIT, verification หรือสถานะพิเศษที่จำเป็น | N/A พร้อม reason |

ตัวอย่าง D=2026-12-01: 2026-06-02=HIGH; 2026-06-01=MEDIUM;
2025-12-02=MEDIUM; 2025-12-01=LOW
Cold Start ที่อนุมัติ 1 ธันวาคม 2026 แทนข้อเสนอรอ coverage อย่างน้อย 12 เดือน: Baseline Date เป็นวันเริ่มนโยบายร่วม P01–P06 ใน version ไม่ใช่หลักฐานว่าแหล่งข้อมูลครบหรือเหตุเก่าถูกลบ; ตรวจประวัติที่ยืนยันได้ก่อน Baseline ด้วย หาก source contract และ PIT ปลอดภัย พร้อมผลสืบค้นสำเร็จที่ครบตาม contract จึงระบุไม่มีประวัติที่บันทึกไว้ในระบบเป็น LOW โดยไม่ต้องรอ 12 เดือนหรือให้เจ้าหน้าที่รับรองรายลำ
ข้อมูลไม่พร้อม/ระบุเรือไม่ได้/สืบค้นล้มเหลว/contract หรือข้อมูลจำเป็นไม่ยืนยันเป็น N/A ไม่สมมติว่าผลว่างหมายถึงตรวจสำเร็จ; adapter รุ่นทดลองอ่านแหล่งจริงใน Clone และตรึงก่อน T แต่ความพร้อมเชิงปฏิบัติการของ source contract และหลักฐาน lifecycle ยังไม่ผ่านการรับรอง
ถ้ารู้เพียง historical detention/revocation flag แต่สถานะ ongoing/replacement ไม่ทราบ
อย่าปล่อยให้เหตุเก่าถูกจัด LOW โดยละเลยเงื่อนไขพิเศษ

Baseline จัดเก็บใน canonical payload/hash ของ Configuration Version และ audit changes; draft ระบุวันย้อนหลังได้ ส่วน Publish ต้องมีวันที่ถูกต้องและไม่หลังวัน Effective ตาม Asia/Bangkok (Effective timestamp ยังห้าม backdate ตามเดิม). ผลประเมินและ retry ที่ตรึง version เดิมไม่เปลี่ยน; version เดิมที่ไม่มี Baseline คง semantics เดิมเพื่อรักษา hash/snapshot. ไม่ seed หรือ auto-publish และไม่เกี่ยวกับ ML

สัญญา input สำหรับ Cold Start: source ต้องยืนยัน contract, ตรวจสำเร็จครบ `ALL_RECORDED_HISTORY` ณ T และส่ง `events` แม้เป็น array ว่าง; P04/P05 ต้องตรวจสถานะปัจจุบันที่จำเป็นได้ด้วย หากมีเหตุเพิกถอนเก่าต้องมีหลักฐาน valid replacement ที่เกิดภายหลัง หรือใช้ confirmed hard override หากเข้าเงื่อนไข ไม่ใช่การให้เจ้าหน้าที่รับรองการไม่มีประวัติรายลำ. Clone freeze ยอมรับ READY P01–P06 จาก adapter ที่จับ source ภายใน transaction เท่านั้น แต่การผ่านการทดสอบข้อมูลจำลองไม่ใช่หลักฐานรับรอง source contract หรือ lifecycle ในระบบจริง; P07–P09 ยังคง BLOCKED. หากระบุตัวเรือไม่ได้ใน version ที่มี Baseline ให้ freeze ทุก parameter เป็น BLOCKED พร้อมเหตุผล ไม่สร้าง vessel ID ปลอม

### 6.2 Common deviation

```text
signed = 100 × (observed − own_historical_arithmetic_mean) / own_historical_arithmetic_mean
absolute = ABS(signed)
LOW: absolute ≤ lower_absolute_threshold
MEDIUM: lower_absolute_threshold < absolute ≤ upper_absolute_threshold
HIGH: absolute > upper_absolute_threshold
```

mean=0 → N/A; ไม่บวก pseudocount, ไม่แทน denominator=1, ไม่ cap deviation ที่ 100%
weight/score อยู่ 0–100 แต่ **absolute deviation และ threshold อาจเกิน 100%**
แสดง signed/absolute เสมอเมื่อใช้ deviation; ไม่มีการเทียบปริมาณ/ความถี่กับ fleet mean

### 6.3 P7

1. เลือกเที่ยวล่าสุดที่เสร็จแล้วของเรือลำเดิมก่อน T โดยมี completion และ quantity evidence ที่รู้ก่อน T
2. ห้ามใช้เที่ยวที่กำลังแจ้งเข้า หรือ current preliminary/control quantity ที่เพิ่งเกิดหลัง T
3. ข้อเสนอ boundary: reference คือ 12 calendar months ก่อน **เวลาเริ่มเที่ยวเป้าหมาย**
   ใช้เฉพาะเที่ยวก่อนหน้าที่เสร็จแล้วในช่วงนั้น และไม่รวม target
   ต้องยืนยันนิยาม voyage/anchor นี้ก่อนเปิดใช้; ไม่อ้างว่าฟิลด์ PPS AREP เป็น voyage start
4. reference ≥10 เที่ยว, Q หน่วย kg ที่ยืนยันหน่วยและรวมต่อเที่ยวครั้งเดียว, mean แบบ arithmetic
5. threshold 30/65; known mean>0 และ confirmed actual Q=0 ให้ deviation −100%
   แต่ไม่พบ catch items/ไม่มีสินค้าไม่ได้แปลว่าได้ Q=0 โดยอัตโนมัติ
6. ไม่เลือกเที่ยวเก่าที่ดูมีข้อมูลครบแทนเที่ยวล่าสุดที่ข้อมูลขาดโดยไม่แจ้ง;
   ถ้าพิสูจน์ latest completed voyage/quantity ของเที่ยวนั้นไม่ได้ให้ N/A

รายงาน Catch เก่าใช้ AREP-first proxy และ positive-only cargo sample เพื่อสำรวจ
ไม่ใช่ specification ของ completed fishing voyage ใหม่
PPS ชุดนี้เป็น cargo ของเรือขนถ่าย ต้องให้ผู้ใช้รับรองว่าจะใช้เป็น Catch per Voyage proxy หรือหาแหล่งใหม่

### 6.4 P8

```text
Target:    [T − 60 days, T)
Reference: [T − 420 days, T − 60 days)
Reference blocks: 6 × 60 days; disjoint จาก Target
observed = จำนวน actual entries ใน Target
mu = SUM(reference entry counts) / 6
minimum reference entries = 20
thresholds = 55 / 95
```

เมื่อมีแต่ DATE เสนอใช้ `S=DATE(T) 00:00` แทนปลายช่วงทั้งหมดอย่างสอดคล้อง
และแสดง “complete-day proxy” ไม่อ้างว่ามีความละเอียดถึงเวลารับจริง
ทางเลือกผลิตจริงที่ตรง T มากที่สุดคือเก็บ actual-entry timestamp; เรื่อง date precision รออนุมัติ
อย่าผสม target แบบ timestamp กับ reference แบบ DATE

coverage ต้องรับรองทั้ง 420 วัน ไม่ใช่แค่มีอย่างน้อยหนึ่งรายการทุก block
หาก coverage ยืนยันแล้วและ count=0 จริง **ต้องนับ 0** ใน block/Target ได้
เช่น target=0, mu=2 → absolute=100%, HIGH; ต่างจากข้อมูลหายที่ต้องเป็น N/A
ไม่ใช้ positive-block research filter ในรายงานเก่ามาปิดกั้น true-zero ที่พิสูจน์แล้ว

### 6.5 P9

ให้ actual entries ล่าสุดสองครั้งที่เสร็จแล้วและรู้ก่อน T คือ `a < b < T`
observed interval = `(b−a)` เป็น elapsed days จากวินาที/86,400 เมื่อมีเวลา
ไม่ใช่ `T−b` และไม่มีการใช้ next future entry

Reference คือ `[a−360 days, a)` ของเรือลำเดิม;
ข้อเสนอ boundary ที่ใช้คำนวณหลักฐานในข้อ 6.6 คือ **ทั้งต้นและปลาย interval อยู่ภายในช่วง**
นับ adjacent actual-entry pairs ที่ไม่ข้ามเหตุการณ์กลาง; interval ที่จบตรง a ไม่เข้าฐาน
target `[a,b]` ไม่อยู่ใน mean; ≥20 reference intervals ซึ่งต้องมีอย่างน้อย 21 reference entries
ไม่ใช่ 20 entries=20 intervals
ถ้าต้องการเลือกช่วงตาม end-date อย่างเดียวให้อนุมัติเป็นอีก policy ก่อนใช้งาน ไม่สลับเอง

วันที่เดียวกันแต่มี timestamp/IDs พิสูจน์ลำดับได้อาจเป็นหลายการเข้าจริง
หากมีแค่ DATE และเรียงไม่ได้ให้ N/A ไม่ใช้ ID เป็นเวลา ไม่ยุบวันแล้วถือว่าพิสูจน์ dedup แล้ว
threshold 55/95 ยังคงเป็นค่าเริ่มต้นชั่วคราวตามคำขอ

### 6.6 P9 percentile check ขนาดย่อจาก Local จริง

ใช้ PPS strict-mapped ปัจจุบัน 11,158 แถว; แหล่งเดียวกับรายงาน P8 ซึ่งตรวจ COUNT/CHECKSUM
กับ snapshot ใหม่แล้วตรงทั้ง 49 ตาราง จึงใช้ extract เดิมทำซ้ำ offline โดยไม่ query เพิ่ม/แก้ฐาน
ใช้เฉพาะข้อมูลที่พร้อมก่อนเวลา **วิเคราะห์ปัจจุบัน** และ events ก่อนวันวิเคราะห์
แต่ **ไม่อ้างว่าพร้อมก่อน historical endpoint**

คัดความกำกวมวันเดียวกัน/ลำดับวันขัดแย้งใน target+reference ออก ไม่ยุบให้กลายเป็นเหตุการณ์เดียว
reference ต้องมี span อยู่หลัง 2025-01-01 และ ≥20 intervals ตามข้อ 6.5
การมี span ไม่ใช่ coverage guarantee; current strict mapping ยังมี NAME_EXACT aliases ที่ต้องทวน

| ชุดพรรณนา ไม่ใช่ operational validation | เรือ | ตัวอย่าง | P50 abs % | P75 | P90 | P95 | P99 |
| --- | --- | --- | --- | --- | --- | --- | --- |
| latest completed observed interval ต่อเรือ ณ snapshot ปัจจุบัน | 104 | 104 | 40.82 | 58.73 | 96.72 | 478.18 | 689.62 |
| rolling completed intervals ที่สิ้นสุด 2025-07-01–2026-06-30 | 113 | 1,389 | 34.26 | 53.70 | 70.93 | 88.86 | 578.30 |

Latest set จาก Master 423 ลำ:
ไม่ถึงสอง arrivals=133, span ไม่ครบ=59, reference intervals<20=105,
target วันเดียวกันลำดับไม่ชัด=2, reference มีวันซ้ำไม่ชัด=17,
chronology ขัดแย้ง=3; เหลือ 104 ลำ รวมครบ 423

ที่แถบชั่วคราว 55/95:

| ชุด | LOW | MEDIUM | HIGH | ไม่ผ่าน descriptive selection |
| --- | --- | --- | --- | --- |
| Latest: denominator=423 เรือ | 74 (17.49%) | 19 (4.49%) | 11 (2.60%) | 319 (75.41%) |
| Rolling: denominator=1,389 ตัวอย่างที่คัดผ่าน | 1,063 (76.53%) | 269 (19.37%) | 57 (4.10%) | ไม่ได้ใช้ denominator นี้อ้าง coverage ทั้งกองเรือ |

**Operational eligible ที่ยืนยันได้ปัจจุบัน = 0/423 ลำ** เพราะ coverage/latestness ไม่ยืนยัน
และ strict historical known-before-endpoint ของ 1,389 คู่ = 0
ตัวเลข band ข้างบนเป็นการทวนเชิงพรรณนาเท่านั้น ไม่ใช่ผลประเมินเรือจริง
แต่ละเรือเทียบ mean ของตน; quantile เป็นการสรุป distribution ของ deviations ไม่ใช่ fleet mean
Rolling มีหลายตัวอย่างต่อเรือ/reference ซ้อนกัน ไม่ใช่ independent samples

P95 ต่างมากระหว่าง latest กับ rolling และ tail อาจเกิดจาก gaps/coverage/การหยุดเดินเรือ
จึง **ไม่แทน 55/95 ด้วย 53.70/88.86 หรือ 58.73/478.18 โดยอัตโนมัติ**
คง 55/95 เป็น T ใน Draft, แสดงข้อจำกัด และรอ point-in-time data-readiness approval
ตรวจทวน 1,493 interval calculations ด้วยวิธี prefix slice อีกทาง และตรวจ quantile แบบ inclusive interpolation
ไม่มีรายงานวิเคราะห์ขนาดใหญ่เพิ่ม

## 7. Data Quality and Point-in-Time Assessment

### 7.1 Source contract และ availability

ข้อมูลทุกชิ้นต้องมี:
`vessel_id`, source identity/record ID, event/valid period, knowledge/received timestamp,
immutable revision reference/hash, cancellation/amendment state, mapping version และ coverage evidence
ห้ามถือว่าฟิลด์ที่เสนอเหล่านี้มีอยู่แล้วใน PPS/Notification

`event_at<T` และ `known_at<T` เป็นคนละเงื่อนไข
known_at ต้องหมายถึงข้อมูลที่ระบบเข้าถึงได้จริง ไม่ใช่วันที่ในไฟล์หรือ created_at ที่ backdate ได้
ให้ capture consistent-read input manifest ที่ intake: eligible committed source revision IDs/hash และ evidence IDs
ไม่ใช้แค่ MAX(id) เป็น high-watermark เพราะอาจมี transaction ที่ยังไม่ commit แทรกอยู่
แช่ config ID และ input manifest พร้อม T; delayed worker/retry ใช้ชุดเดิม
ถ้า row ถูกแก้ภายหลังและไม่มีเวอร์ชันเดิม ห้ามใช้ค่าปัจจุบันเติมย้อนหลัง ให้ N/A/error ตามชนิดเหตุ

PPS current-version proxy จากงานวิเคราะห์คือ max ของ row created/updated, batch completed,
mapping created/updated/verified และ Master created; ไม่ได้พิสูจน์ full temporal truth
PPS imported กรกฎาคม, mapping กรกฎาคม, batch 4 completed สิงหาคม; วันที่เหตุการณ์ถึงมิถุนายน
Notification date ถึงพฤษภาคม, current versions ส่วนใหญ่แก้กรกฎาคม;
รายการท่า URANS ถึงพฤษภาคมและสิงหาคมเพียง 1 แถว ไม่ยืนยัน continuous feed

### 7.2 Coverage และ freshness

แยกอย่างน้อย:

- `CONFIRMED_COMPLETE`: ขอบเขตเรือ/ท่า/ชนิดข้อมูล/ช่วงเวลาที่แหล่งรับรองครบ พร้อมผู้รับรอง/เวลา/หลักฐาน
- `PARTIAL`, `UNKNOWN`, `STALE`: ไม่สามารถแปล missing rows เป็น zero
- feed current แต่เรือไม่มีการเข้า → อาจเป็น true zero ไม่ใช่ feed stale โดยอัตโนมัติ
- “เที่ยวล่าสุดเก่า” กับ “แหล่งข้อมูลไม่อัปเดต” ไม่ใช่สิ่งเดียวกัน

เสนอ operational authorization แยกแต่ละ Parameter ใน version:
`BLOCKED/APPROVED` พร้อม approved evidence reference
การ Publish ค่าตัวเลขไม่ปลด BLOCKED; ข้อมูลใหม่เข้ามาก็ไม่อนุมัติเปิดเอง
แม้ APPROVED แล้ว ทุก assessment ยังต้องผ่าน DQ ณ T ไม่ใช่ bypass ด้วย checkbox
ไม่ให้ Superuser ประกาศ coverage จากการเห็นว่ามีรายการในทุก block โดยไม่มี source evidence

### 7.3 Reason taxonomy และ errors

`IDENTITY_UNRESOLVED`, `MAPPING_AMBIGUOUS`, `SOURCE_NOT_KNOWN_AT_T`,
`HISTORICAL_VERSION_UNAVAILABLE`, `COVERAGE_UNKNOWN`, `SOURCE_STALE`,
`NO_CONFIRMED_EVENT_HISTORY`, `INSUFFICIENT_RECORDS`, `NO_COMPLETED_VOYAGE`,
`COMPLETION_UNVERIFIED`, `QUANTITY_UNIT_UNVERIFIED`, `DUPLICATE_UNRESOLVED`,
`CHRONOLOGY_INVALID`, `DETENTION_STATE_UNKNOWN`, `REPLACEMENT_LICENSE_UNKNOWN`,
`MEAN_ZERO`, `OPERATIONAL_NOT_APPROVED`

`NO_CONFIRMED_EVENT_HISTORY` ไม่ใช่ LOW เว้นแต่ evidence ยืนยันไม่มีเหตุได้จริง
เก็บ primary reason และ supporting reasons; keys คงที่ มีข้อความ TH/EN และข้อมูลประกอบ
DB unavailable/JSON เสีย/config corrupt เป็น technical failure → FAILED/UNAVAILABLE + error log
ไม่กลืน exception เป็น “ไม่มีประวัติ” หรือ return LOW/success-shaped empty data
business N/A เป็น assessment READY ที่มีรายละเอียด ไม่ใช่ทำให้หน้าเว็บค้าง

## 8. Weighted Risk Score

ให้ `A` เป็น Parameters ที่ประเมินได้; score เป็นคะแนนตาม level ของ Parameter นั้น
รวม weights ทั้ง 9 ยังต้อง 100 แม้บางตัวเป็น N/A

```text
Weighted Risk Score = Σ(i∈A)(score_i × weight_i) / Σ(i∈A)(weight_i)
Weighted Coverage  = 100 × Σ(i∈A)(weight_i) / Σ(all)(weight_i)
Raw contribution_i = score_i × weight_i / 100
Normalized contribution_i = score_i × weight_i / available_weight
```

แสดง contribution ทั้งหน่วย/denominator ชัดเจน; ผลรวม normalized contribution = score
N/A ไม่ได้คะแนน 0 และไม่เข้า denominator
Parameter weight=0 ยังประเมินและนับ available count ได้ แต่ contribution/coverage เป็น 0
ถ้า available parameters มีแต่ weight=0 → score=NULL, coverage=0, Final ไม่ใช่ LOW

เสนอ weights เก็บ basis points (100%=10,000 bp) เพื่อตรวจผลรวม exact;
scores DECIMAL(5,2) ช่วง 0–100; `LOW < MEDIUM < HIGH` ทุก Parameter
เก็บ numerator/denominator หรือ decimal string เต็ม precision ใน snapshot
ไม่ตัดสินระดับจากค่าปัดที่แสดงหรือจาก overall_score DECIMAL(12,8) เพียงอย่างเดียว

### 8.1 ข้อเสนอ Final thresholds / coverage

| เรื่อง | ข้อเสนอ P | เหตุผล / ข้อจำกัด |
| --- | --- | --- |
| LOW | 0 ≤ score <50 | คล้าย cutpoints เดิม ลดความสับสนในการแสดงผล แต่ความหมาย score ใหม่ต่างจาก percentile |
| MEDIUM | 50 ≤ score <75 | ต่อเนื่องไม่ทับ/ไม่มีช่องว่าง |
| HIGH | 75 ≤ score ≤100 | ยังไม่ยืนยัน operating characteristics ด้วย outcomes |
| Minimum weighted coverage | 80% | เท่ากับน้ำหนัก P1–6 ทั้งหมด เป็น trade-off ที่อธิบายได้ ไม่ใช่ค่าที่ข้อมูลพิสูจน์ว่าปลอดภัย |
| coverage<80% | Final `INSUFFICIENT_DATA` | score ยังแสดงเป็น provisional diagnostic พร้อมคำเตือน ไม่ label LOW/MEDIUM/HIGH ตาม score อย่างเดียว |

UI ใช้สอง cutpoints เพื่อสร้างสามช่วง ไม่ให้กรอกสามช่วงอิสระจนมี gap/overlap
ต้อง 0<medium_start<high_start≤100 และ minimum coverage 0–100
ถ้า minimum coverage=0 ก็ยังห้าม zero denominator เป็น LOW
ข้อเสนอทางเลือกให้พิจารณา: ต้องยืนยัน P4/P5 ก่อน Final LOW เพิ่มจาก coverage
ยังไม่บังคับ critical-parameter gate นี้โดยไม่ได้รับอนุมัติ

### 8.2 ตัวอย่างที่ใช้เป็น test oracle

| Inputs (default scores/weights) | Score | Coverage | Available / N/A | Final ตามข้อเสนอ coverage80 ไม่มี override |
| --- | --- | --- | --- | --- |
| ทุกตัว MEDIUM | 50 | 100% | 9 / 0 | MEDIUM |
| P1 HIGH, P2 MEDIUM, ที่เหลือ N/A | (100×15+50×10)/25=80 | 25% | 2 / 7 | INSUFFICIENT_DATA ไม่ใช่ HIGH จาก score อย่างเดียว |
| ทุกตัว N/A | NULL | 0% | 0 / 9 | INSUFFICIENT_DATA |
| P4 HIGH ตัวเดียว, ที่เหลือ LOW แต่ available ครบ | 15 | 100% | 9 / 0 | LOW ถ้า weighted-only — เหตุที่ต้องเลือก Final override |
| P5 HIGH ตัวเดียว, ที่เหลือ LOW แต่ available ครบ | 15 | 100% | 9 / 0 | เหมือนแถว P4 |

### 8.3 Final override: ต้องตัดสินโดยผู้ใช้

| ทางเลือก | วิธีทำ | ผล |
| --- | --- | --- |
| A weighted-only | special conditions บังคับเฉพาะ Parameter HIGH | อาจได้ Final LOW แม้ยังถูกกัก ตามตัวอย่างข้างบน |
| B confirmed hard override | confirmed ongoing detention / revoked-no-valid-replacement บังคับ Final HIGH | สอดคล้อง precaution แต่ต้องอนุมัติว่า override แม้ coverage ต่ำหรือไม่ |
| C coverage-gated override | จะบังคับ Final HIGH ต่อเมื่อผ่าน minimum coverage | อาจแสดง INSUFFICIENT_DATA ทั้งที่มีคำสั่งกักที่ยืนยันแล้ว |

ข้อเสนอให้พิจารณา **B โดยแสดง coverage/score แยก ไม่สร้างคะแนนปลอม 100**
แต่ **ยังไม่ตัดสินใจแทนผู้ใช้**; Draft เก็บ `final_override_policy=UNDECIDED`
และห้าม Publish รุ่นแรกจนเลือกชัดเจน
ถ้าเลือก B ต้องบันทึก rule evidence IDs และกำหนด precedence:
confirmed override ก่อน coverage gate; ถ้าไม่เข้า override ใช้ zero-denominator/coverage/score ตามลำดับ
ถ้าไม่มี Parameter ที่ประเมินได้เลย ย่อมไม่มี confirmed P4/P5 override และไม่เป็น LOW
DQF severity เก่าไม่ใช่ confirmed detention/revocation และไม่ถูกยกมา override ใน V2 โดยอัตโนมัติ

## 9. Superuser Configuration UI Design

เสนอเพิ่ม module **Vessel Risk Configuration / ตั้งค่าความเสี่ยงเรือ**
ใต้ analytics/risk ใน Superuser sidebar แยกจาก Machine Learning
หน้า list แสดง version, DRAFT/PUBLISHED/ARCHIVED, effective window, actor/time, reason, readiness
กดดู Published ได้แบบ readonly; แก้ไขผ่าน Clone to Draft เท่านั้น

| ส่วน UI | Controls / validations |
| --- | --- |
| P1–6 | high/medium boundary เดือนและ low boundary เดือนแยกต่อ Parameter; render HIGH/MEDIUM/LOW ให้เห็นทั้งสามช่วง; 0<high_limit<low_start; special P4/P5 เป็นข้อความ locked ไม่ให้ปิด |
| P7–9 period | P7 reference months/min voyages; P8 target days/reference days/min entries + derived equal-size blocks; P9 reference days/min intervals; ไม่มีช่อง current-age แทน completed interval |
| P7–9 thresholds | lower/upper **absolute deviation** ที่ใช้จริง แยกจาก lower/upper **percentile selector** P75/P95; finite, 0≤abs_lower<abs_upper ไม่ cap 100 |
| Parameter score | LOW/MEDIUM/HIGH score ต่อ Parameter; 0–100 และ strict ascending |
| Weight | ทั้ง 9, live total, subtotal P1–6 และ P7–9; ไม่ติดลบ; รวม exact100% จึง Publish ได้ |
| Final | preview สามช่วงจากสอง cutpoints, minimum weighted coverage, override policy + approval |
| Readiness | หลักฐาน/สถานะต่อ Parameter, warning BLOCKED; ไม่มี “ถือ missing เป็น zero” หรือ bypass evidence |
| Governance | effective date/time/timezone, change reason required, save draft revision, diff ก่อน Publish |

ถ้าเปลี่ยน P8 evaluation/reference period ต้องแบ่งเท่ากันได้:
`historical_days % evaluation_days = 0`; derived K แสดงชัด
ไม่ hardcode 6 ใน engine เมื่อ Superuser เปลี่ยน period แต่ default ยังเป็น 360/60=6
กรณีเปลี่ยนแล้วคุณภาพการคัดข้อมูล/preview เดิมไม่ตรงต้อง invalidate preview และ readiness approval ที่เกี่ยวข้อง

ปุ่ม: Save Draft, Validate, Calculate Percentiles, Simulate, View Diff, Publish, Clone, View History, Archive
ไม่มี Hard Delete; action ที่แก้ข้อมูลใช้ POST+CSRF+reason ไม่ใช้ GET
หน้า input ใช้ labels/validation/error/empty states ภาษา TH/EN ผ่าน `t()` และ escape ด้วย `h()`
แสดงสถานะด้วยข้อความ/ไอคอน ไม่พึ่งสีเพียงอย่างเดียว

## 10. Configuration Simulation

### 10.1 Percentile preview contract

ใช้ empirical quantile ของ **absolute own-vessel deviations** ไม่ใช่ percentile rank ของ vessel raw value
R7 linear interpolation: ตำแหน่ง `(N−1)×p/100`
P75/P95 เป็น default selector สำหรับการทดลอง ไม่ใช่ absolute thresholds=75/95

preview ต้องแสดงและตรึง:

- dataset reference/id, digest, source revisions/manifest, parameter definition version และ mode
- reference period, target/evaluation period, snapshot/as-of time, capture timezone
- จำนวนเรือทั้งหมด/ผ่าน/ไม่ผ่านแยกจากจำนวนเที่ยวหรือ intervals ทั้งหมด/ผ่าน/ไม่ผ่าน
- excluded reasons แบบ mutually exclusive primary + supporting reasons ที่ไม่เอามาบวกซ้ำ
- selected percentile values และ computed absolute cutpoints
- LOW/MEDIUM/HIGH/N/A counts/percentages โดยระบุ denominator “ทุก candidate samples” และ “eligible only”
- calculated_at, sample weighting policy (เสนอ one sample ต่อ candidate ไม่ใช่หนึ่งเรือหนึ่ง vote โดยอัตโนมัติ)
- completeness/freshness/identity limitations และ operational eligibility จริง

mode `STRICT_PIT` สำหรับข้อมูลที่รับรองได้; `EXPLORATORY_ASOF` สำหรับ hindsight research ติดป้ายไม่ใช่ validation
ถ้าไม่มี eligible samples → computed threshold=NULL ไม่ให้ 0/100 สำเร็จรูป
ถ้าค่า P75=P95 → แจ้ง collapsed cutpoints ไม่แอบขยับ epsilon หรือเปลี่ยน percentile เอง

ปุ่ม “นำค่าที่คำนวณไปใส่ Draft” ต้องเลือกยืนยันชัดเจน, แสดง before/after, reason, dataset/run ID
เขียนเฉพาะ Draft ที่ revision/hash ตรงกับ run; ไม่มีผลต่อ Published
ถ้า exploratory/data readiness ยังไม่ผ่าน ใช้ประกอบวิจัยได้แต่ห้ามถือว่าผ่าน production validation
แหล่งข้อมูลใหม่ไม่ trigger recalculation หรือแก้ Published thresholds เอง

Preview Storage ใช้ directory ส่วนตัวนอก project และทุก web-exposed root; ต้องกำหนด
`VESSEL_RISK_PREVIEW_WEB_ROOTS` เป็น absolute directory ที่มีอยู่จริง ครอบคลุม DocumentRoot
และ filesystem targets ที่เผยผ่าน Alias หรือ mapping ของทุก web server โดยคั่นด้วย
platform path separator (`;` บน Windows, `:` บน Unix) หากไม่กำหนดหรือยืนยันไม่ได้ให้ fail-closed
ตรวจ canonical path ของ storage กับรายการดังกล่าวและ request DocumentRoot เมื่อมี
ผู้ดูแลต้องตรวจ Alias, junction, symbolic link และ ACL จริงแยก เพราะรายการ roots
ไม่สามารถค้นหาหรือรับรอง mapping ที่ไม่ได้ระบุโดยอัตโนมัติ
การอ่าน frozen file ต้องตรวจ manifest/hash และความถูกต้องของ gzip/NDJSON โดยไม่สร้าง input ใหม่แทน

### 10.2 Draft เทียบ Published

ใช้ **input evidence bundle และ T เดียวกัน** กับ evaluator เดียวกัน:
คำนวณ baseline ด้วย Published version และอีกชุดด้วย Draft version
ไม่เอา result snapshot เก่าคนละ input มาเทียบจนดูเหมือน config ทำให้ความเสี่ยงเปลี่ยน
หากเทียบ stored legacy results ให้แยก tab และระบุ engine/input ต่างกัน ไม่อ้าง causal config diff

ผลรายตัวอย่าง: score, final level, coverage, available/N/A, reason และ score/level delta
สรุป distribution และ transition matrix รวม INSUFFICIENT_DATA และ RULE_OVERRIDE หากเกี่ยวข้อง
“จำนวนเปลี่ยนระดับ” denominator ต้องรวมตัวอย่างที่มี outcomes ทั้งสองฝั่ง; รายงาน failed/unevaluable แยก
กรณียังไม่มี Published config ให้ baseline=`NO_PUBLISHED_CONFIGURATION` ไม่สร้างสมมติว่า LOW
ถ้า Draft ยังมี Final policy=`UNDECIDED` จำลอง parameter levels/score/coverage ได้
แต่ Final ให้ `FINAL_POLICY_UNDECIDED` ไม่เลือก override แทนผู้ใช้
การเปรียบเทียบ Final distribution แบบสมบูรณ์ต้องเลือก simulation policy ชัดเจนก่อน

เก็บ preview/simulation ใน run store แยกจาก `vessel_risk_assessments/status`
ไม่เปลี่ยน Notification, current pointer, audit assessment จริง หรือส่ง system notification ว่าประเมินสำเร็จ
กำหนด row/job limit, progress, cancel และ FAILED reason; ไม่ปล่อย browser request ค้าง
หากทำ background ในอนาคต ให้เป็น durable bounded job ไม่พึ่ง PHP process ที่ผู้ใช้ปิดหน้าแล้วหาย

## 11. Database Design

### 11.1 สิ่งที่มีจริงและการ reuse

สำรวจ SHOW CREATE TABLE ของทั้ง 49 ตารางก่อนเสนอ:

| ตารางเดิม | สำคัญจาก schema จริง | แนวทาง |
| --- | --- | --- |
| `vessel_risk_assessments` | id BIGINT UNSIGNED PK; notification_id INT; vessel_master_id BIGINT UNSIGNED NULL; assessment_version VARCHAR40; final_level VARCHAR24; overall_score DECIMAL(12,8); result_json LONGTEXT | reuse parent append-only; ไม่แปลงหรือ backfill V1 เป็น V2 |
| `vessel_risk_status` | notification_id INT PK; request_token CHAR32; assessment_status VARCHAR16; assessment_id BIGINT UNSIGNED NULL | reuse latest pointer/retry state; เพิ่ม frozen request context แบบ nullable |
| `notifications` | id INT PK; vessel_risk_revision CHAR32; risk_status enum ของระบบเดิม | ไม่ใช้ risk_status/risk_assessed_at จัดเก็บ Vessel Risk ใหม่ เพราะเป็น scope อื่น |
| `vessel_master` | id BIGINT UNSIGNED PK และ FK/version log เดิม | ไม่เปลี่ยน PK/identity หรือจำกัด study ด้วย license-active อย่างเดียว |
| `audit_logs` | id INT PK; record_id INT nullable; actor/name/time/action/description | reuse audit header; structured changes เพิ่ม sidecar |
| `ml_*`, `ref_compliance_record_types` | เป็น ML governance / compliance type severity ที่มีหน้าที่อื่น | ไม่ใช้เป็น Vessel Config tables และไม่เปลี่ยน semantics |

ชื่อ fields/tables ด้านล่างเป็น **ข้อเสนอ ยังไม่มีใน DB**
เสนอ InnoDB, utf8mb4_unicode_ci สำหรับตารางใหม่; ไม่เปลี่ยน collation ตารางเดิมทั้งระบบ
FK เดิมบาง module ใช้ signed/unsigned ต่างกัน ต้องตรวจ exact type ก่อนเพิ่ม FK ห้าม cast หรือลบข้อมูลแก้ปัญหา

### 11.2 ตารางใหม่ 7 ตาราง: แต่ละตารางมีเหตุผลจำเป็น

| ตารางเสนอ | Fields หลัก/ชนิด | Keys / เหตุผล |
| --- | --- | --- |
| `vessel_risk_configurations` | id INT signed PK, code VARCHAR40, name_th/en VARCHAR200, lock_revision INT, created_by INT, created_at DATETIME6 | UNIQUE(code); master row ใช้ serialize Publish; ไม่ reuse ML lock |
| `vessel_risk_config_versions` | id INT signed PK, configuration_id INT, version_no INT, status VARCHAR16, revision INT, engine_contract VARCHAR40, final_medium_start/final_high_start DECIMAL(8,4), min_coverage DECIMAL(5,2), final_override_policy VARCHAR32, effective_from/to DATETIME6 nullable, created_by/at, published_by/at, archived_by/at, withdrawn_at, change_reason TEXT, canonical_json LONGTEXT, canonical_sha256 CHAR64 | UNIQUE(master,version_no); FK master RESTRICT; payload/hash immutable หลัง Publish; final-threshold fields อยู่ใน version ไม่สร้าง threshold table ซ้ำสำหรับเพียงสองค่า |
| `vessel_risk_parameter_configs` | id INT signed PK, version_id INT, parameter_code CHAR3, weight_bp INT, score_low/medium/high DECIMAL(5,2), recency_high_months/low_months INT nullable, evaluation_days INT nullable, reference_length INT nullable, reference_unit VARCHAR8, min_history INT nullable, abs_lower/upper DECIMAL(20,8) nullable, percentile_lower/upper DECIMAL(5,2) nullable, source_policy_json LONGTEXT, readiness_status VARCHAR16, readiness_evidence_json LONGTEXT | UNIQUE(version_id,parameter_code); exactly9 rows; FK version RESTRICT; typed columns + allowlisted JSON เฉพาะ provenance/source contract ไม่อนุญาต executable SQL/formula |
| `vessel_risk_preview_runs` | id INT signed PK, run_kind VARCHAR16=PERCENTILE/SIMULATION, draft_version_id/revision/hash, baseline_version_id nullable, mode, status, requested_by/at, completed_at, input_manifest_json/hash, result_summary_json, detail_manifest_json, failure_code | FK version RESTRICT; แยก simulation/percentile จาก live assessment; summary มี cutpoints/counts/denominators; detail เป็นข้อมูล JSON หรือ private content-addressed file พร้อม SHA256/access guard |
| `vessel_risk_assessment_parameters` | id BIGINT UNSIGNED PK, assessment_id BIGINT UNSIGNED, parameter_code CHAR3, level VARCHAR24 nullable, score DECIMAL(5,2) nullable, weight_bp INT, raw/normalized contribution DECIMAL(20,12) nullable, observed/reference_mean DECIMAL(28,12) nullable, history_count INT nullable, reference_from/to DATETIME6, signed/absolute DECIMAL(28,12) nullable, reason_code VARCHAR64, detail_json LONGTEXT | UNIQUE(assessment_id,parameter_code); FK parent RESTRICT; searchable9 rows + immutable evidence snapshot ไม่อ่านชื่อ/weight จาก current config มา render ผลเก่า |
| `vessel_risk_config_audit_details` | id BIGINT UNSIGNED PK, audit_log_id INT, config_version_id INT, parameter_code CHAR3 nullable, field_path VARCHAR160, old_json/new_json LONGTEXT, change_reason TEXT, before_hash/after_hash CHAR64 | FK audit/version RESTRICT; หนึ่ง action มีหลาย changed fields; reuse actor/username/time จาก audit header ไม่ตัด JSON ทิ้งเพราะ TEXT ยาวไม่พอ |
| `vessel_risk_evidence` | id BIGINT UNSIGNED PK, kind VARCHAR24, vessel_id BIGINT UNSIGNED, source_table VARCHAR64/source_id VARCHAR100/source_revision VARCHAR100, event_at/valid_from/to DATETIME6 nullable, known_at DATETIME6, captured_at, supersedes_id BIGINT UNSIGNED nullable, payload_json LONGTEXT, sha256 CHAR64, provenance_json LONGTEXT | append-only; kinds จำกัด SOURCE_REVISION/COVERAGE/DETENTION_STATE/LICENSE_STATE; FK Master/supersedes RESTRICT; UNIQUE(source identity,revision,kind) ตาม normalized contract; index(vessel_id,kind,known_at,event_at) |

evidence ไม่ใช่ที่สร้างข้อมูลจริงที่ขาดขึ้นเอง:
แต่ละ kind ต้องมี payload schema แยก, source reference, หลักฐาน/ผู้รับรอง และเวลา
SOURCE_REVISION เก็บเฉพาะฟิลด์ที่จำเป็นต่อการประเมิน ไม่คัดลอกข้อมูลเจ้าของเรือ/บุคคลเกินจำเป็น
COVERAGE ระบุช่วง/ขอบเขต/แหล่งที่รับรอง; state evidence ระบุคำสั่งกัก/ปล่อยหรือผลตรวจใบอนุญาต
ถ้าไม่มี source producer ที่ออกหลักฐานได้ ให้คง BLOCKED ไม่สร้าง evidence จาก COUNT(*)=0
ใช้ table เดียวสำหรับ evidence ที่มี lifecycle append-only เหมือนกัน แต่ไม่ใช้ JSON แทน typed config ทั้งหมด

### 11.3 เพิ่ม fields เดิมแบบ additive

`vessel_risk_assessments`:
`configuration_version_id INT NULL`, `assessment_reference_at DATETIME(6) NULL`,
`request_token CHAR(32) NULL`, `weighted_coverage DECIMAL(5,2) NULL`,
`available_parameters TINYINT UNSIGNED NULL`, `na_parameters TINYINT UNSIGNED NULL`,
`input_manifest_sha256 CHAR(64) NULL`, `result_schema_version VARCHAR(20) NULL`
index(notification_id,request_token), index(configuration_version_id,assessment_reference_at)
unique request สำหรับ V2 ต้องทำหลังตรวจ duplicates และตัดสินวิธีแยก namespace V1;
legacy NULL คงเดิม ไม่กำหนด DEFAULT config แทนประวัติที่ไม่มี

`vessel_risk_status`:
`assessment_reference_at DATETIME(6) NULL`, `configuration_version_id INT NULL`,
`engine_version VARCHAR(40) NULL`, `request_snapshot_json LONGTEXT NULL`,
`request_hash CHAR(64) NULL`
เก็บ T/config/source manifest ที่ sealed สำหรับ pending/retry; mutable pointer ยังมีหนึ่ง row ต่อ Notification
เมื่อ revision ใหม่แทนที่ pending เดิม stale token ต้องไม่ publish ทับผลปัจจุบัน
ไม่จำเป็นเพิ่ม queue/table ประเมินซ้ำใน MVP; หาก asynchronous scale ในอนาคตต้องออกแบบ durable requests แยก

ใหม่ FK config/version/audit ใช้ INT signed ให้เข้ากับ actor/audit IDs จริง
assessment/detail/evidence ใช้ BIGINT UNSIGNED ให้ตรง parent/Master
audit record_id INT ห้ามยัด BIGINT จน overflow: config IDs เป็น INT;
assessment ID ที่เกิน INT ให้ลง typed audit detail/result reference และ record_id=NULL ตาม contract
การใช้งาน V2 ต้อง deploy [migration assessment audit reference](private/database/migrations/20261201_vessel_risk_assessment_audit_refs.sql) ซึ่งเพิ่ม typed BIGINT assessment reference ผูก audit header และ assessment ใน transaction เดียวกัน; ไม่ backfill audit เดิมอัตโนมัติ
ห้ามเปลี่ยน PK `audit_logs` หรือ silently narrow ID

### 11.4 Snapshot payload V2 และ consistency

ต้องมี:
`engine_version`, `result_schema_version`, notification revision/ID, vessel ID,
T/requested_at/assessed_at, config ID/version/hash + immutable config snapshot,
input manifest/evidence IDs/hash, nine parameter results,
weighted numerator/denominator/raw score, coverage, available/NA counts,
score-derived level, final level, final-rule reason/evidence และ limitations

`final_rule_reason` ระบุ `OVERRIDE_HIGH`, `NO_AVAILABLE_WEIGHT`,
`BELOW_MINIMUM_COVERAGE` หรือ `SCORE_LEVEL` ตามกฎที่กำหนด final level;
override evidence อยู่ใน `override_reasons` ส่วน `SCORE_LEVEL` ตรวจสอบได้จาก
numerator/denominator และ thresholds ใน snapshot

Parent, 9 details, latest pointer และ assessment audit commit ใน transaction เดียวกัน
details ไม่ใช้ current config join แทน frozen weights/thresholds;
ไม่มี config FK ใน V1 ให้ render legacy ชัดเจน ไม่บังคับ join จนผลเดิมหาย
backup/hash เก็บไว้ทำ audit ได้แม้ source ถูกแก้ภายหลัง
ถ้าใช้ cached JSON กับ detail rows ต้องสร้างจาก result object เดียวและตรวจ consistency ก่อน commit

## 12. Configuration Version Control

### 12.1 State machine และ immutable semantics

`DRAFT → PUBLISHED → ARCHIVED`; clone สร้าง version ใหม่ ไม่ reset Published กลับเป็น Draft
Draft edit ใช้ optimistic revision; update หาก revision ตรง มิฉะนั้น 409
Published ไม่ให้แก้ semantic payload, parameter rows, thresholds, weights, scores หรือ hash โดยตรง
**lifecycle metadata เท่านั้น** ที่ Publish/Archive operation จัดการได้ตาม transition พร้อม audit
เช่นปิด effective_to เมื่อมี successor; ไม่ใช่ช่องทางแก้หลักเกณฑ์ Published
ขอบเขตการเปลี่ยน metadata นี้เป็นข้อเสนอเชิงเทคนิคให้อนุมัติในแบบ

canonical JSON ต้องสร้างจาก normalized typed configuration ทั้งชุดใน transaction เดียวกัน
เรียง keys/Parameter codes คงที่และ serialize decimals แบบแน่นอน
ไม่รับ canonical hash จาก client; server คำนวณเองด้วย schema/hash algorithm version
runtime reader ตรวจ typed rows ตรงกับ published canonical hash ถ้าไม่ตรงให้ technical failure
ไม่ fallback ไปอ่านอีก representation โดยเงียบ ๆ
hash ของหลักเกณฑ์ไม่รวม mutable lifecycle metadata ซึ่งเก็บ before/after ใน audit แยก

ช่วงใช้เป็น `[effective_from,effective_to)`; NULL end=ไม่มี successor
สำหรับการอ่านอดีตต้องรวม ARCHIVED ที่เคย effective ณ T
ห้าม query เฉพาะ status=PUBLISHED แล้วทำให้หาเกณฑ์เก่าไม่พบ

### 12.2 Publish transaction และ concurrency

1. authorize Superuser จาก trusted session + POST/CSRF; ตรวจ reason/revision
2. BEGIN; lock master row `SELECT ... FOR UPDATE`
3. reread Draft/revision/hash; validate exactly9, weights/scores/period/cutpoints, approvals และ source-policy compatibility
4. effective_from ต้องไม่ก่อนเวลาประกาศจริง ไม่ backdate; วันอนาคตต้อง timezone ชัด
5. ตรวจ predecessor/successor ทั้ง published schedule ภายใต้ lock; duplicate start ปฏิเสธ
6. ตั้งช่วงใหม่ถึง successor.from และปิด predecessor.to ที่ start ใหม่
   metadata changes ทั้งหมด audit; assert ไม่ overlap/no orphan gap ใน timeline ที่ประกาศใช้
7. freeze canonical payload/hash, publish actor/time, per-field structured audit ใน transaction เดียว
8. commit; ไม่มี batch reassessment, ไม่เขียน Notification หรือ ML tables

`CHECK/UNIQUE` ตรวจผลรวม 9 rows หรือ temporal overlap ข้าม rows ไม่พอ
ต้องมี serialized service transaction, FK/constraints เท่าที่ MariaDB รองรับและ integration test แข่งกันจริง
ห้ามมี endpoint อื่นเขียน publication window ข้าม service นี้
no eligible config ณ T → `CONFIGURATION_UNAVAILABLE` ไม่ใช้ Draft/latest/future config แทน

ตัวอย่าง lookup ที่เสนอสำหรับ implementation (ยังไม่ได้รันกับ schema ใหม่):

```sql
SELECT *
FROM vessel_risk_config_versions
WHERE configuration_id = :configuration_id
  AND status IN ('PUBLISHED', 'ARCHIVED')
  AND published_at <= :published_by_reference
  AND withdrawn_at IS NULL
  AND effective_from <= :effective_from_reference
  AND (effective_to IS NULL OR :effective_to_reference < effective_to)
ORDER BY effective_from DESC;
```

bind ทั้งสาม reference parameters ด้วย T ค่าเดียวกัน; ใช้ชื่อไม่ซ้ำเมื่อ driver ปิด emulated prepares
ต้องตรวจว่าได้ **exactly one row** ไม่ใช้ LIMIT 1 ซ่อน overlapping schedule
การ Archive ที่เคย effective ต้องไม่ตั้ง withdrawn_at; การถอน schedule อนุญาตเฉพาะที่ยังไม่เคยเริ่มใช้

### 12.3 Freeze assessment request

Notification transaction บันทึก revision marker แล้ว Commit ก่อนเริ่ม V2; marker นั้นไม่ใช่ T
V2 สร้าง durable claim ก่อน จากนั้นใน transaction แยก lock revision/status และ configuration master
ก่อนจับ T ด้วย DB clock เลือก configuration ที่ effective ณ T แล้ว Freeze input bundle พร้อม hash
การ Publish ใช้ master lock เดียวกัน; ไม่มี configuration ที่เข้าเงื่อนไขต้อง fail-closed
การอ่าน source ต้องพิสูจน์ event และ knowledge ก่อน T, ไม่ใช้เที่ยวปัจจุบันที่ไม่เข้าเกณฑ์
และต้อง indexed/bounded ต่อ vessel ไม่ full-fleet scan ในหน้า Notification

รุ่นทดลองบน Clone ล็อก source P01–P06 ก่อนอ่าน DB clock เป็น T และยอมรับ READY จาก adapter จริง
สำหรับ Baseline version โดยตรวจโครงสร้าง bundle, event และเวลา; P07–P09 และ provider อื่นยังต้อง BLOCKED.
หลักฐาน synthetic และการทดสอบ lock บน MariaDB Clone ไม่รับรอง completeness, admissibility หรือ workflow ในระบบจริง
โดยเฉพาะการรอ lock อาจเลื่อน T และต้องพิจารณาผลกระทบก่อน deployment; ไม่เปิด V2 Live
attempt/retry ใช้ T/config/input ที่ Freeze สำเร็จแล้ว แม้ Publish รุ่นใหม่ระหว่างรอ
retry technical failure ต้องไม่สร้าง T ใหม่หรือใช้ข้อมูลที่รู้ภายหลัง; ถ้าไม่มี snapshot เดิมห้ามสร้างย้อนหลัง
กรณี status ไม่ถูกบันทึกหรือค้างก่อน Freeze ให้แสดงว่าไม่มีผลปัจจุบันเมื่อเชื่อมฐานข้อมูลได้
ถ้าต้องการประเมินใหม่ ณ ปัจจุบันให้เป็น explicit new assessment/revision พร้อม reference ใหม่และ audit
การแก้ Notification เสนอสร้าง current-time revision ใหม่ตาม flow เดิม ไม่เขียนทับ snapshots เดิม
การแก้วันที่ใบแจ้งย้อนหลังไม่ทำให้ T กลายเป็นอดีต

## 13. Audit Log

reuse [Audit::log](private/classes/Audit.php#L5) /
[audit_log](private/helpers/audit_helper.php#L3)
ซึ่งเขียนผ่าน [ActiveRecord](private/database/ActiveRecord.php#L9)
และ bind PDO จาก [initialize](private/initialize.php#L97)
ใน implementation ต้องทดสอบว่า connection เดียวกับ transaction ของ configuration จริง
ไม่ audit ผ่าน connection อีกตัวแล้วบันทึก config สำเร็จแต่ audit ล้มเหลว

Actions อย่างน้อย:
`VR_CONFIG_CREATED`, `VR_DRAFT_UPDATED`, `VR_PREVIEW_REQUESTED/COMPLETED/FAILED`,
`VR_CONFIG_VALIDATION_FAILED`, `VR_THRESHOLDS_APPLIED_TO_DRAFT`,
`VR_CONFIG_PUBLISHED`, `VR_CONFIG_ARCHIVED`, `VR_SCHEDULE_WITHDRAWN`,
`VR_ROLLBACK_PUBLISHED`, `VESSEL_RISK_ASSESSED`, `VR_ASSESSMENT_FAILED`

ทุก change เก็บ User ID, Username snapshot, action, parameter/field path,
config ID/version, old/new, reason และ timestamp; all-parameter action ใช้ parameter=NULL + field diffs
actor มาจาก session ไม่รับจาก POST; snapshot names เพื่อดูย้อนหลังเมื่อ username เปลี่ยน
audit failure ของ mutation → rollback mutation พร้อมแจ้ง error; ไม่ silent success
validation/permission failures log แยกแบบไม่เผย credentials
ไม่มี Hard Delete ของ version/audit/detail ที่เกี่ยวข้องกับผลประเมิน
FK RESTRICT ไม่ได้กันการแก้ payload ทั้งหมด จึงต้องมี application guard, DB least-privilege
และ retention/backup policy ที่ไม่ลบ audit header ก่อน structured detail

## 14. Role and Permission

| Action | Superuser | Inspector | Admin/Executive/roles อื่น |
| --- | --- | --- | --- |
| List/View config/history/preview | อนุญาต | ปฏิเสธ | ปฏิเสธ |
| Save/Clone/Validate/Percentile/Simulate/Publish/Archive/Withdraw | อนุญาตตาม state/CSRF | ปฏิเสธ | ปฏิเสธ |
| ดูผล Vessel Risk ผ่าน Notification | ยึด permission ของ route เดิม ไม่ขยายจากสิทธิ config เอง | ตามเดิม | ตามเดิม |
| แก้ ML/Transshipment ผ่านงานนี้ | ไม่มี action เพิ่ม | ไม่มี action เพิ่ม | ไม่มี actionเพิ่ม |

[route เดิม](public/inspector/notification/view.php#L5) กำหนด Inspector;
อย่าเปิดให้ Superuser เข้า route นี้โดยอ้อมเพียงเพื่อเพิ่ม configuration module
preview สำหรับ Superuser เป็นความสามารถของ module ใหม่ ไม่เปลี่ยน permission module อื่น

เสนอ routes ภายใต้ `/superuser/vessel_risk_configuration/`:
GET index/view/edit/preview/status/history; POST save/clone/validate/calculate_percentiles/
simulate/apply_preview/publish/archive/withdraw_schedule
เป็นชื่อเสนอ ไม่สร้างไฟล์จริงในงานนี้

Page guard reuse `require_role(['superuser'])`; endpoint ตรวจซ้ำ session/role แล้ว fail closed
ไม่เชื่อ menu visibility, hidden inputs, query-string role หรือ direct request
anonymous→401/login ตามชนิด response; authenticated non-superuser→403 สำหรับ endpoints
wrong method→405, CSRF→419/400 ตาม module convention, invalid input→422, revision/state conflict→409
GET/status ไม่ mutate config/assessment; download private preview ต้อง guard เช่นเดียวกัน
parameter codes/field paths allowlist; PDO prepared parameters; ไม่รับ SQL/expression จาก UI
ทดสอบ XSS ใน reason/source labels และ CSRF ในทุก mutation

## 15. Vessel Risk Assessment Result UI

ใช้ [panel เดิม](private/shared/vessel_risk_panel.php#L1) ในหน้า Notification
ไม่เพิ่มหน้าประเมินเรือซ้ำ; V1 renderer ยังคงดู snapshot ตาม version เดิม

Header V2:
Final level, weighted score (หรือ N/A), weighted coverage,
available/9, N/A count, configuration version/effective reference,
assessment reference T, processed time, reference/notification revision,
override/provisional/insufficient warning และ source readiness
ไม่เรียก percentage จำนวน Parameters ว่า weighted coverage

| ประเภท | รายละเอียดที่แสดง |
| --- | --- |
| ทุก Parameter | ชื่อ TH/EN, observed value พร้อมหน่วย, level, configured score, weight, weighted contribution, assessment reason/N/A reasons, source/evidence references |
| P1–6 | latest event/date, elapsed calendar classification, verification/coverage; current state P4/P5 แยกจาก history |
| P7 | target completed voyage ID/start/end/kg; history count/12-month period/mean; signed/absolute |
| P8 | target actual-entry count/window; reference 6 block counts/mean/total history/coverage; signed/absolute |
| P9 | actual arrivals a,b, completed interval days; reference intervals/mean/window; signed/absolute; ไม่ label age ว่า interval |

Score-derived level กับ Final override level แสดงแยกพร้อมเหตุผล
ถ้า coverage ต่ำ แม้ numeric score=80 ให้แสดง provisional score และ Final INSUFFICIENT_DATA
ค่าปัดเศษที่ข้าม cutpoint ให้แสดง precision เพิ่ม/อธิบาย ไม่จัดระดับจากค่าที่ปัดแล้ว
ถ้า weight=0 แสดง “ประเมินได้แต่ไม่ร่วมคะแนน”; N/A ไม่แสดง 0
technical FAILED มีข้อความ/ปุ่ม retry ที่ไม่เปลี่ยน reference โดยเงียบ ๆ
คำเตือนทั้ง TH/EN: **LOW ไม่ได้หมายความว่าได้รับการยกเว้นจากการตรวจเรือ**

## 16. ML Feature Relationship

ตรวจ active metadata: `MR-20260803-092832-1212` มี 52 trained feature codes
ความสัมพันธ์ต่อไปนี้เป็นการรายงานเท่านั้น ไม่ใช่การอนุญาตเปลี่ยน ML/Label/Training/Transshipment

| Vessel Parameter | Features ที่เกี่ยวข้องในระบบปัจจุบัน | Source / calculation ปัจจุบัน | นิยามต่าง/Leakage/overlap |
| --- | --- | --- | --- |
| P1 | legal_violation_count_12m, legal_violation_count_24m | ACTIVE compliance group LEGAL_VIOLATION ก่อน Notification date; count ใน lookback | count ไม่ใช่ latest recency; ไม่บังคับ VERIFIED/known-at ใน SQL นี้; 12/24m ซ้ำซ้อนกัน |
| P2 | administrative_action_count_12m | count ADMINISTRATIVE_ACTION | รวมเหตุที่อาจเป็น P3–5; ไม่ใช่ล่าสุดตามเวลา |
| P3 | port_entry_denied_count_24m | sum port_entry_denied_flag ใน 24m | history count ไม่ใช่ recency/confirmed actual refusal; ไม่ใช้ text/permission decision แทน |
| P4 | vessel_detained_count_24m | sum detained flag 24m | ไม่ยืนยัน ongoing state และไม่มี release chronology |
| P5 | license_revoked_count_24m | sum revoked flag 24m | ไม่ได้ตรวจ valid replacement ณ T |
| P6 | abnormal_event_count_6m, abnormal_event_count_12m | count ABNORMAL_EVENT | ไม่ใช่ confirmed latest event อย่างชัดเจน; DQF ไม่ใช่ confirmed event |
| P7 | estimated_weight_kg, has_preliminary_weight; historical_weight_mismatch_rate | preliminary estimate ของ Notification; historical mismatch CC/estimate ตาม resolver | ไม่ใช่ completed voyage quantity เทียบ own mean; post-notification data/label sources อาจยังไม่พร้อม ณ T |
| P7 ใกล้เคียงแต่คนละความหมาย | cc_count, cc_multiple_flag | นับใบ Catch Certificate ไม่ใช่น้ำหนักจับ | ห้ามตีความ average_cc เดิมว่า mean Catch per Voyage |
| P8 | previous_entry_count, is_first_entry, entry_count_7d, entry_count_30d, entry_count_90d | strict mapped PPS; AREP-first event date | ไม่มี entry_count_60d ที่ยืนยันใน active list; ไม่ใช่ target60/ref360/own deviation; หลาย window ซ้อนกัน |
| P9 | days_since_previous_entry | cutoff date ลบ max PPS event date | current age ไม่ใช่ last completed a→b interval; สัมพันธ์เชิงกลไกกับ count |
| Cross-cutting | compliance_total_before_notification, days_since_last_compliance | all-compliance count และวันจาก latest record รวมประเภท | ไม่แยก latest ของแต่ละ P; current-version/verification leakage |
| Cross-cutting | dqf_high/warn/total_count, dqf_high/warn_flag, completeness_percent | active current DQFs; available feature percentage | ไม่ใช่ weighted coverage หรืออนุญาตใช้ DQF override Final V2 |

หลักฐาน:
[feature routing](private/classes/NotificationFeatureBuilder.php#L254),
[compliance SQL](private/classes/NotificationFeatureBuilder.php#L580),
[PPS resolver](private/classes/HistoricalVesselFeatureService.php#L323),
[preliminary cutoff](private/classes/NotificationFeatureBuilder.php#L641).
บาง related feature เช่น `excess_percent`, `excess_weight_kg`,
`weight_excess_over_5_flag`, `weight_excess_over_10_flag` มีใน catalog
และ [label-leakage list](private/classes/NotificationFeatureBuilder.php#L30)
แต่ไม่อยู่ใน trained feature list 52 ตัวของ active model นี้
ต้องแยก “มีใน catalog” กับ “ถูกฝึกใน active model” เสมอ

[RuleBasedRiskLabelBuilder](private/classes/RuleBasedRiskLabelBuilder.php#L3) และ
[label metadata](private/classes/MLDatasetPackageService.php#L173)
อ้าง confirmed outcomes, preliminary excess, compliance, controls
Label thresholds 5/10% **ไม่ใช่** P7 30/65 หรือ P8/P9 55/95
การนำผลของเที่ยวปัจจุบันหลัง T มาสร้าง Vessel score แล้วใช้เป็น ML feature/label
จะเสี่ยง target leakage/circular feedback จึงไม่มี connection นี้ในแบบ V2
P6 ต้องไม่รับ unconfirmed anomaly ที่ V2/ML เพิ่งสร้างเองเป็นเหตุ confirmed

แยก dependency ทิศทาง:
raw source อาจใช้ร่วมกันได้ แต่ Vessel evaluator/config/results ไม่อ่าน ML score/Transshipment score
Publish Vessel config ไม่ activate/retrain ML; Publish ML ไม่เปลี่ยน V2/config/snapshots
ไม่แก้ shared HistoricalVesselFeatureService เพียงเพื่อให้ Vessel V2 ผ่าน เพราะกระทบ ML นิยามเดิม
ใช้ reader ใหม่ที่ pure/read-only และ reuse เฉพาะ helper ที่ semantics ตรงจริง

## 17. Impact Analysis

| พื้นที่ | เปลี่ยนหลังอนุมัติได้เฉพาะที่จำเป็น | สิ่งที่ต้องไม่เปลี่ยน |
| --- | --- | --- |
| Vessel service | V2 evaluator/config reader, frozen context, detail persistence, versioned renderer | legacy V1 result JSON/สูตร replay, no-history ไม่กลายเป็น zero |
| Notification add/edit/view/data | จุด freeze revision/reference; panel/list fields ที่จำเป็น | Notification save/cancel/complete behavior, risk_status ของ Transshipment, permission เดิม |
| Superuser | module/menu/config/preview actions ใหม่ | ไม่ใช้ admin ML permission ที่อนุญาต admin มาด้วย |
| Languages | new `vessel_risk_configuration` และ V2 result keys ใน th/en + sidebar key | ไม่ rename key เดิมจนหน้าปัจจุบันเสีย |
| DB | additive 7 tables + nullable fields/indexes ที่ผ่านตรวจ compatibility | ไม่เปลี่ยน PK, ไม่ rewrite records/snapshots, ไม่ backfill operational assessments |
| ML/Labels/Transshipment | regression evidence เท่านั้น | ไม่แก้ feature definitions/contracts/training artifacts, no retrain |

ข้อมูล P8/P9 สะท้อนพฤติกรรมบางส่วนเดียวกัน และ P2 อาจทับ P3–5:
รายงาน lineage/overlap ใน preview แต่ห้าม cap/group-max/ปรับน้ำหนักที่อนุมัติแล้วโดยอัตโนมัติ
ถ้าจะเปลี่ยนนโยบายซ้ำซ้อนต้องอนุมัติเป็น version/requirement ถัดไป

## 18. Migration and Rollback Plan

**เป็นแผนอนาคต ไม่ได้รันในงานนี้**

1. Backup schema/data/source/model hashes และตรวจ referential/orphan/type/collation/duplicates
2. Migration additive ใน isolated clone ก่อน: สร้างตารางตาม dependencies master→version→parameter/run/audit/evidence/details
   เพิ่ม nullable parent/status fields; ไม่แก้ PK หรือบังคับ NOT NULL กับ legacy
3. ตรวจ compatibility ของ FK, JSON validation และ index sizing บน MariaDB เวอร์ชันจริง
   ไม่มี UNIQUE(source_key) บน PPS จนพิสูจน์ dedup ได้ ไม่ซ่อมข้อมูลจริงผ่าน migration
4. deploy code แบบ dormant: **V2 live switch OFF**, renderer อ่าน V1 ได้, config UI ยังปิดหาก schema ไม่พร้อม
   ห้าม runtime constructor ensureSchema; ตรวจ migration version แล้วแสดง unavailable ชัดเจน
5. ผู้มีสิทธิสร้าง default **Draft** ผ่าน UI หรือ explicit audited initialization ที่ผู้ใช้อนุมัติ
   exactly9 rows/weights100; ไม่มี auto-publish seed หรือ default fallback ใน Source Code ที่ข้าม UI
6. dry-run/preview ใน clone, readiness contracts, UAT TH/EN, transaction/permission/regression tests
7. ขออนุมัติคะแนน Final/coverage/override/source definitions และ production readiness
8. Publish explicit effective date แล้วเปิดเฉพาะ prospective V2 requests ที่อนุมัติ
   unready Parameters คง N/A/BLOCKED; ไม่มี mass reassessment หรือเขียนผลย้อนหลัง

DDL MySQL/MariaDB อาจ auto-commit จึงไม่อ้างว่า ROLLBACK transaction ย้อน schema ได้ทั้งหมด
migration ต้อง restart-safe, ตรวจแต่ละขั้น, มี backup/restore ที่ทดสอบแล้ว

Rollback:

- Code: ปิด V2 live intake/preview mutations; ไม่ replay งาน V2 ด้วย V1 engine
  ถ้า binary เดิมไม่เข้าใจ V2 ให้ใช้ maintenance/compatibility reader ไม่แสดงผลใหม่ว่าเป็น V1
  in-flight requests ตรึง engine/config/T เดิม; drain หรือ mark failed อย่างมี audit ไม่เปลี่ยนสูตรระหว่าง retry
- Config: ไม่แก้ Published เดิม; clone เกณฑ์รุ่นที่อนุมัติแล้วเป็น version ใหม่และ Publish ณ เวลาปัจจุบัน
  snapshots เก่ายังคงอ้างรุ่นเดิม
- Future schedules: ต้องแสดงรายการที่อาจกลับมาบังคับใช้หลัง rollback
  การถอนรุ่นที่ยังไม่เริ่มใช้เป็น explicit lifecycle operation (`withdrawn_at`, ARCHIVED, audit)
  ภายใต้ master lock แล้วคำนวณ windows ใหม่; ห้ามถอนช่วงที่เคยมีผลย้อนหลังหรือ hard delete
  rollback ต้องยืนยันว่าจะถอน/แทน schedules ใด ไม่ปล่อย future version กลับมาเงียบ ๆ
- Schema: production ที่มี references แล้ว **ไม่ DROP** ตาราง/columns/audit
  เก็บ additive schema ไว้ ใช้ forward-fix หรือ restore เฉพาะใน maintenance ตามแผนที่อนุมัติ
  destructive down migration อนุญาตเฉพาะ clone/ยังไม่มีข้อมูลและมีการอนุมัติแยก

## 19. Implementation Plan

| Phase | Deliverable หลังอนุมัติ | Exit gate |
| --- | --- | --- |
| 0 Decision | ratify pending items ข้อ 21 + source contract owner | ไม่มี Final policy/source semantics ที่ engine ต้องเดา |
| 1 Persistence | migrations/config/evidence/audit repositories + version validators | clone migration/rollback/idempotence/integrity ผ่าน |
| 2 Pure evaluator | P1–9, DQ, weighted engine, exact boundaries, V1 isolation | unit fixtures + independent arithmetic oracle ผ่าน |
| 3 Config UI | Superuser list/edit/clone/history, score/weight/final, TH/EN | direct-request permissions/CSRF/server validations ผ่าน |
| 4 Preview | percentile + simulation ใช้ evaluator/input bundle เดียวกัน | manifest reproducibility, no live writes, approvals/hash invalidation ผ่าน |
| 5 Integration | Notification frozen context/transaction/status + existing panel/list | failure isolation, retry race, stale token, legacy compatibility ผ่าน |
| 6 Readiness/UAT | source evidence/coverage producer, PIT shadow cases, regressions | data-ready approvals; thresholds ไม่ auto-refresh |
| 7 Controlled release | explicit Publish/effective date/live switch | ผู้ใช้อนุมัติ Implementation Design และการเปิดจริง; rollback rehearsal ผ่าน |

Default constants อาจใช้เพื่อ prefill **Draft initialization** ที่ versioned/audited เท่านั้น
runtime ต้องอ่าน Published config ของ request; ห้าม hardcode ค่าที่ UI แก้แล้ว engine ยังไม่ใช้
สูตร/ชนิด special rule เป็น implementation invariant; ค่า threshold/period/score/weight ที่ user ปรับได้เป็น config

## 20. Test Cases

ตารางนี้เป็น **test plan ไม่ใช่ผลทดสอบระบบใหม่ที่ยังไม่ได้พัฒนา**
ใช้ isolated fixtures ไม่สร้างข้อมูลทดสอบใน `urans`
ไม่รัน tests เดิมที่ create/seed databases ในขั้น design นี้
ตัวเลข Final ด้านล่างอ้างข้อเสนอ score0/50/100, cutoff50/75, coverage80 เว้นแต่ระบุอื่น

| ID | Input / Action | Expected oracle |
| --- | --- | --- |
| REC-01 | P1–6, D=2026-12-01, latest=2026-06-02 | HIGH หลัง DQ ผ่าน |
| REC-02 | latest=2026-06-01 | MEDIUM (ตรง 6 เดือน) |
| REC-03 | latest=2025-12-02 | MEDIUM |
| REC-04 | latest=2025-12-01 / เก่ากว่า | LOW (ตรง/เกิน 12 เดือน) |
| REC-05 | ไม่มี record + complete coverage/source evidence | LOW; ไม่มี record แต่ไม่รับรอง coverage → N/A |
| REC-06 | leap/month-end: D=2024-08-31 | B6=2024-02-29; E=02-29 MEDIUM, E=03-01 HIGH |
| REC-07 | cancelled/deleted/rejected/unverified/latest event known หลัง T | ไม่ใช้เป็น confirmed eligible latest; ไม่แทน missing เป็น LOW |
| REC-08 | same-date event ไม่มี timestamp | ทำตาม approved date precision policy; ไม่เรียงด้วย ID |
| SP-01 | P4 มีคำสั่งยืนยัน ongoing แม้เกิน12เดือน | Parameter HIGH; ปรับ recency ไม่ปลด rule |
| SP-02 | detained_flag=1 อย่างเดียวหรือ case CLOSED แต่ไม่รู้ release | N/A state reason ไม่สรุป ongoing/ปล่อยแล้ว |
| SP-03 | P5 ยืนยัน revoke และ no valid replacement | Parameter HIGH แม้เหตุเก่า |
| SP-04 | มี valid replacement รู้ก่อน T | ไม่เข้า special override; ใช้ approved recency เมื่อ DQ ผ่าน |
| SP-05 | ไม่พบ license rows / expiry ผ่าน / Master inactive | ไม่เท่ากับยืนยัน revoke-no-replacement; N/A เมื่อหลักฐานไม่พอ |
| SP-06 | replacement เกิด/ทราบหลัง T | ไม่ใช้ย้อนหลัง |
| P7-01 | historical mean100kg, Q130/130.0001 | LOW / MEDIUM |
| P7-02 | mean100, Q165/165.0001 | MEDIUM / HIGH |
| P7-03 | mean100, Q70/69.9999 และ Q35/34.9999 | LOW/MEDIUM และ MEDIUM/HIGH (ลดลง) |
| P7-04 | history9/10 completed voyages | N/A / ประเมินได้เมื่อ DQ ผ่าน |
| P7-05 | target ยังไม่จบ/current Notification quantity หรือ history มี target | ต้องไม่ใช้; target-in-reference assertion ล้ม |
| P7-06 | kg/ton unitไม่ชัด, join species ทำ Q คูณ, ปริมาณบางรายการ NULL | N/A/validation failure ไม่เติมหรือคูณ1000เอง |
| P7-07 | verified actual Q0, mean100 / reference mean0 | deviation−100 HIGH / N/A-MEAN_ZERO |
| P8-01 | mean20, target31/31.0001 ใน unit-test arithmetic | abs55 LOW / MEDIUM; integration count ต้องเป็นจำนวนเต็ม |
| P8-02 | mean20, target39/39.0001 | abs95 MEDIUM / HIGH; ไม่ปัดก่อนตัด |
| P8-03 | mean20, target9/8.9999 และ1/0.9999 | ลด55 LOW/เกิน55 MEDIUM; ลด95 MEDIUM/เกิน95 HIGH |
| P8-04 | reference19/20 entries; 6 blocks ชัดเจน | N/A / ผ่าน history เมื่อ coverage ผ่าน |
| P8-05 | event ตรง T−420, T−60, T | reference included / target includedไม่อยู่ref / excluded |
| P8-06 | target0 + complete evidence / targetไม่พบแถว+unknown feed | abs100 HIGH / N/A ไม่ใช่0frequency |
| P8-07 | บาง reference blocks เป็น true0 แต่ total≥20 | คิด0ได้เมื่อ complete; ไม่ใช้ positive-block research gate |
| P8-08 | Notification counts มากแต่ไม่มี actual-entry evidence | ไม่ใช้แทน actual count |
| P9-01 | a=June1,b=June11,T=December1, mu10 | observed10 ไม่ใช่ T−June11; abs0 LOW |
| P9-02 | mean20days, target31/39/40 | abs55 LOW /95 MEDIUM /100 HIGH |
| P9-03 | 20 entries referenceให้19 intervals; 21 entriesให้20 | N/A / ผ่านขั้นต่ำเมื่อเงื่อนไขอื่นผ่าน |
| P9-04 | interval endpoint ตรง a / straddle ref start / target a→b | ไม่เข้า reference ตาม proposed contained-pairs policy |
| P9-05 | ใช้ arrival ถัดไปหลัง T หรือใช้ current censored age | reject ไม่ใช่ completed interval |
| P9-06 | สอง arrivals วันเดียว ไม่มีเวลา/unique proof | N/A; ถ้ามีเวลาพิสูจน์ต่างกันใช้ fractional elapsed daysได้ |
| PIT-01 | eventก่อนT แต่ import/mapping/batch completeหลังT | N/A ไม่เกิด data leakage |
| PIT-02 | sourceถูกแก้/cancelหลังT | ใช้ committed immutable revision ที่ sealed ณT; ไม่มีเวอร์ชันให้ N/A ไม่อ่านค่าปัจจุบันแทน |
| PIT-03 | source transactionยังไม่commit ณT แต่ IDต่ำกว่าMAX | ไม่หลุดเข้า manifest ผ่านMAX(id) |
| PIT-04 | timestamp/timezoneต่าง/CLI timezoneผิด | แปลง/ตรวจตามcontract ไม่เลื่อนวัน boundary |
| PIT-05 | source currentแต่เรือไม่เดิน กับ feed stale | แยก true zero/state evidence จาก missing feed |
| DQ-01 | duplicate source voyage / ambiguous mapping / NAME aliasไม่ยืนยัน | N/A เฉพาะ impacted parameter พร้อม reason ไม่มี join multiplication |
| DQ-02 | ทุก mean0, one-record sample SD, ไม่มี samples | N/A arithmetic/preview ไม่สร้าง0/100สำเร็จรูป |
| DQ-03 | confirmed eventมาจาก unreviewed ML/currentV2 anomaly | ไม่รับเป็น P6 confirmation และไม่อ่านผลของเที่ยวปัจจุบันกลับเข้าตัวเอง |
| W-01 | ทุกscore50 / partial P1=100 P2=50 | score50 coverage100 / score80 coverage25ตามข้อ8.2 |
| W-02 | N/Aทุกตัว / availableเฉพาะweight0 | scoreNULL Finalไม่LOW ทั้งคู่; count available แยกจากweight |
| W-03 | weight−1 หรือรวม99.99/100.01 | 422/Publish blocked ทั้ง clientและserver |
| W-04 | scores−1/101/LOW=MEDIUM/descending | invalid/Publish blocked |
| W-05 | score49.9999/50/74.9999/75, coverageครบ | LOW/MEDIUM/MEDIUM/HIGH |
| W-06 | coverage79.99/80; score80 | INSUFFICIENT_DATA / HIGH ตามข้อเสนอ |
| W-07 | P4HIGHตัวเดียว othersLOW | score15; Finalตาม policyที่เลือกเท่านั้น ไม่ hardcodeคำตอบก่อนอนุมัติ |
| W-08 | Configuration จำลองสำหรับทดสอบ: raw 49.999999, display 50.00, high cutoff 50 | classify MEDIUM จาก raw ไม่ใช้ค่าปัด; snapshot เก็บ numerator/denominator และ precision/reason; ไม่เปลี่ยน Approved Configuration |
| CFG-01 | แก้ weight/score/periodผ่านUIแล้วsimulate | evaluatorใช้ค่าที่แก้จริง; ไม่ยังอ่านconstantเดิม |
| CFG-02 | เปลี่ยน P8 target/referenceหารไม่ลงตัว | validation blocked; ไม่ truncateจำนวนblocks |
| CFG-03 | เปลี่ยน Draft / แก้ Publishedผ่านdirectPOST | liveไม่เปลี่ยน /409และaudit; ต้องclone |
| CFG-04 | สองผู้แก้ Draftrevisionเดียวกัน | คนหลัง409 ไม่ lost update |
| CFG-05 | สองPublishเวลาเดียวกัน / duplicateeffectiveFrom | serialize master; ไม่เกิดoverlapหรือduplicatePublishedwindow |
| CFG-06 | effective boundary / future config / ไม่มีeligibleconfig | เลือกรุ่นตรง[start,end); ไม่ใช้futureหรือDraftfallback |
| CFG-07 | Publishใหม่ระหว่างworker/retry | ใช้ frozen version/T/input เดิม |
| CFG-08 | stale Notificationtokenทำงานจบทีหลัง | ไม่ทับ lateststatusหรือcurrentpointer |
| CFG-09 | Archivedversionมีassessmentอ้าง / attemptdelete | ดูย้อนหลังได้; RESTRICT/guard ไม่harddelete |
| CFG-10 | withdrawfuture schedule / attemptedwithdrawpast | อนุญาตเฉพาะfutureที่ยังไม่ใช้พร้อมaudit / rejectย้อนหลัง |
| PRE-01 | deviations[0,10,20,30,40] | P75=30 P95=38 แบบR7; ไม่ใช่midrank |
| PRE-02 | selectorP75/P95แต่Draftabs30/65 | published/defaultไม่เปลี่ยนจนexplicitapply+Publish |
| PRE-03 | P75=P95 / 0eligible / absP95>100 | แจ้งcollapsed /NULL / รองรับ>100ไม่cap |
| PRE-04 | applyrunที่Draftrevision/hashเปลี่ยนแล้ว | 409 ต้องคำนวณใหม่/ยืนยันใหม่ |
| SIM-01 | configเหมือนกัน+input/Tเดียวกัน | delta0; deterministicresult |
| SIM-02 | Draftเปลี่ยนจน levelเปลี่ยน | transition/distribution/NAdenominatorsตรงrows; ไม่เขียนassessmentจริง |
| SIM-03 | เปรียบlegacyคนละinput / jobล้มเหลว | ติดป้ายแยก /FAILEDไม่successและไม่ค้าง |
| PERM-01 | Superuserเข้าทั้งmenu/page/backend/download | ผ่านตามstate; session actorไม่ใช่POSTactor |
| PERM-02 | admin/inspector/anonymous directURL/directPOST/status/download | ปฏิเสธตาม401/403/route; ไม่มีmutation |
| PERM-03 | CSRFผิด/GETmutation/XSSreason/SQLfieldinjection | reject/escape/allowlist; ไม่แตะmoduleอื่น |
| AUD-01 | draft/update/apply/publish/archive/withdraw | actor/name/version/parameter/old/new/reason/timeครบ |
| AUD-02 | auditinsertล้มเหลว / PDOคนละconnection | transactionต้องไม่commitmutation; connectiontestจับได้ |
| AUD-03 | BIGINTassessmentIDเกินINTauditrecord_id | ไม่overflow; ใช้typedreferenceตามcontract |
| UI-01 | TH/ENทุกlabel/error/reason/empty/state/result | keysครบ ไม่โชว์rawkey; LOWwarningมีทั้งสองภาษา |
| UI-02 | P1ไม่มีdeviation / P9ไม่มีquantity / N/Aไม่มีscore0 | conditionalfieldsตรงประเภท ไม่ทำให้เจ้าหน้าที่ตีความผิด |
| REG-01 | เปิดV1 snapshotหลังdeploy/Pubใหม่ | JSON/hash/levelเดิมไม่เปลี่ยน rendererยังอ่านได้ |
| REG-02 | PublishMLmodel /ไม่มีactiveMLmodel | V2ไม่เปลี่ยนและยังทำงานจากVesselconfigเมื่อข้อมูลพร้อม |
| REG-03 | PublishVesselconfig | MLfeatures/labels/artifacts/Transshipmentscoreไม่เปลี่ยน |
| REG-04 | Notification save/edit/cancel/complete และVesselattemptFAILED | behaviorเดิมคงอยู่; failureแยก ไม่สร้างNotificationซ้ำ |
| MIG-01 | migrationสองรอบ/legacyNULL/FKtypes/rollback | restart-safe; PK/ข้อมูลเดิมไม่เปลี่ยน ไม่มีบังคับlegacyเป็นV2 |

### 20.1 Cold Start Acceptance Matrix เพิ่มเติม

รายการนี้แยกจาก 81 กรณีเดิมในข้อ 20 และใช้ผลจริงในรายงาน System Verification:

| ID | กรณี | ผลที่ต้องได้ |
| --- | --- | --- |
| CS-01 | Draft ตั้ง/เปลี่ยนวันที่ย้อนหลังและ audit | baseline อยู่ใน version/hash และ audit old/new/actor |
| CS-02 | Publish/effective date และวันอนาคต | ใช้เมื่อ effective; ไม่มีวันที่หรือวันหลัง Effective ถูกปฏิเสธ |
| CS-03 | ตรวจสำเร็จ ไม่พบประวัติ P01–P06 | LOW พร้อมเหตุผล ไม่รอครบ 12 เดือนหรือรับรองรายลำ |
| CS-04 | เหตุที่ยืนยันได้ก่อน Baseline และขอบเขต 6/12 เดือน | ไม่ลบเหตุเดิม; ได้ HIGH/MEDIUM/LOW ตามอายุเหตุ |
| CS-05 | source/identity/ข้อมูลจำเป็นไม่ยืนยัน | N/A พร้อมเหตุผล ไม่แทนด้วย LOW |
| CS-06 | P04/P05 mandatory override และสถานะไม่ยืนยัน | override HIGH เมื่อยืนยัน; สถานะที่จำเป็นไม่ยืนยันเป็น N/A |
| CS-07 | เปลี่ยน Baseline ภายหลัง / frozen retry | Snapshot เดิมและ frozen T/config/input/ผลไม่เปลี่ยน |
| CS-08 | ML active model เปลี่ยน/ไม่มี model | ผล Cold Start ไม่ขึ้นกับ ML |
| CS-09 | ภาษาไทย/อังกฤษ | แสดง Baseline, เหตุผลไม่พบประวัติในระบบ และ LOW ไม่ยกเว้นการตรวจ |
| CS-10 | Source Contract / PIT ของแหล่งจริง | ห้าม READY/LOW จนพิสูจน์ contract และ PIT สำเร็จ |

## 21. Outstanding Issues and Approval Requirements

| ID | ต้องอนุมัติ/ยืนยัน | ผลถ้ายังไม่ตกลง |
| --- | --- | --- |
| O01 | ratify parameter scores0/50/100 | คง Draft ไม่ Publish baselineที่ยังเป็นข้อเสนอ |
| O02 | Final cutoffs50/75 และ mincoverage80 หรือค่าอื่น | Final policyยังไม่พร้อม |
| O03 | Final override A/B/C, precedenceเทียบcoverage, optionalP4/P5gateก่อนLOW | ห้ามตัดสินแทนผู้ใช้; UNDECIDEDบล็อกPublish |
| O04 | event admissibility P1–6 โดยเจ้าของงาน, VERIFIED/case status และP2inclusive/exclusiveP3–5 | อาจนับเหตุผิด/ซ้ำ จึงต้องแช่sourcepolicyก่อนเปิดจริง |
| O05 | current detention/release และrevoke/replacementแหล่งใดรับรองได้ | P4/P5ไม่อาศัยhistoricalflagเดาสถานะปัจจุบัน |
| O06 | P7 “catch” vs cargo/PortCall, actualcompletedvoyage, reference anchor start, หน่วยและtruezero | P7BLOCKEDจนได้ข้อมูล/นิยามที่ยืนยัน |
| O07 | actual-entry eventID/lifecycle/timestamps, complete-dayproxyยอมรับหรือไม่, P9containedintervalboundary | P8/P9BLOCKEDจนsourcecontractพร้อม |
| O08 | coverage/freshnessเจ้าของข้อมูลและหลักฐาน, minimumreadinessrequirements, source revision producer | ไม่แปลmissingเป็นzero/LOWและไม่เปิดเพราะมีข้อมูลเพิ่มเอง |
| O09 | P9temporary55/95ทวนด้วยข้อมูลPITต่อเนื่อง | ผลล่าสุดเชิงพรรณนาไม่พอยืนยันP95; ไม่อัปเดตthresholdอัตโนมัติ |
| O10 | proposed7tables/additivefields, metadata lifecycle/scheduling/withdraw, evidence/audit retention | ยังไม่รันmigrationหรือสร้างschemaจริง |
| O11 | rollout/feature switch/explicitassessment-on-edit/retry semantics และUATpermissions | ยังไม่เชื่อมระบบจริงหรือประเมินย้อนหลัง |

### 21.1 ผลตรวจ read-only และรายการส่งมอบ

สร้างเอกสารใน workspace เพียง:
[VESSEL_RISK_IMPLEMENTATION_DESIGN_TH.md](VESSEL_RISK_IMPLEMENTATION_DESIGN_TH.md)
เก็บสคริปต์และหลักฐานอ่าน/วิเคราะห์ไว้ใน session files นอก source ของระบบ
ไม่แก้เอกสารเดิม ไม่แก้ Source/Schema/PK/ข้อมูล/Risk Engine/ML/Labels/Transshipment
ไม่รันเว็บ ไม่สร้าง Notification ไม่ Retrain ไม่ Commit/Push

การตรวจเชิงตัวเลขที่ทำแล้วในงาน design:
P9 reference/target boundary และ mean 1,493 คู่, quantiles ทวนอีกสูตร,
ตัวอย่าง weighted/zero-denominator/true-zero arithmetic;
สิ่งนี้ **ไม่ใช่การผ่าน test plan ของ V2 ที่ยังไม่ถูกพัฒนา**

ผลตรวจ integrity สุดท้าย ณ **2026-12-01T04:33:03+07:00**:
**COUNT/CHECKSUM/SHOW CREATE TABLE SHA256 ก่อน–หลังตรงกันครบทั้ง49ตาราง**
รวมรายชื่อตาราง ไม่พบข้อมูลหรือ schema เปลี่ยนแปลง
**SHA256 และรายชื่อไฟล์เดิม474ไฟล์ตรงกัน** รวม Source Code, tests, JS/CSS,
เอกสารเดิม/รายงาน Catch/P8 และ model artifacts/metadata ที่มี path
มี inactive ML rows 2 แถวที่ไม่มี artifact_path อยู่ก่อนแล้ว ไม่ได้สร้าง/แก้ในงานนี้
ตรวจโครงสร้างครบ21หัวข้อ, Default weights9ตัวรวม100%, local source links32ลิงก์
และ Test Plan81กรณีไม่มีรหัสซ้ำ; Test Plan ยังไม่ได้รันกับระบบ V2
การยืนยันนี้คือ persistent state ก่อน–หลังตรงกันและไม่มี DML/DDL จากการวิเคราะห์
ไม่อ้างว่าเป็นหลักฐานว่าผู้ใช้อื่นในสภาพแวดล้อมร่วมไม่เคยเขียนแล้วคืนค่าในระหว่างจุดตรวจ

หลักฐานทำซ้ำใน session files:
`design_source_data.json`, `design_analysis_results.json`, `design_p9_rows.json`,
`design_integrity_verification.json`, `design_validation_results.json`
พร้อม `design_extract.php`, `design_analyze.py`, `design_validate.py`
ไม่มี credentials หรือข้อมูลเจ้าของเรือ/บุคคลในรายงาน

ข้อจำกัดสรุป: ไม่มี positive ACTIVE/VERIFIED compliance, current-state evidenceไม่ครบ,
PPSนำเข้าย้อนหลัง/ไม่สด/ไม่มีcoverageรับรอง, mapping aliasesและduplicate-dayยังต้องทวน,
P7ยังเป็นcargo proxy, P9tailไวต่อชุดตัวอย่าง
ข้อจำกัดเหล่านี้แยกจากการอนุมัติตัวเลข default และต้องแก้ที่ความพร้อมข้อมูล ไม่ใช่แก้สูตรให้ผ่าน

**เมื่อผู้ใช้อนุมัติ Implementation Design และข้อเลือกที่จำเป็นแล้ว
จึงเข้าสู่การพัฒนาหน้า Superuser Configuration, engine และผลแสดงจริงตามแผน**
