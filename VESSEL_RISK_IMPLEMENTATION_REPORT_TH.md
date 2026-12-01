# รายงานการพัฒนา Vessel Risk V2

วันที่: 1 ธันวาคม 2026  
Engine: `VESSEL_WEIGHTED_V2`  
สถานะ: พัฒนาและทดสอบแกนระบบบน Isolated Clone แล้ว; **ยังไม่พร้อมเปิด Production**

## 1. Implementation Summary

ดำเนินการจากงานและ fixture เดิม ไม่เริ่มทดสอบ Notification ใหม่ทั้งหมด พัฒนาระบบ Configuration, Evaluator, Preview/Simulation และ Result Panel ตามคำอนุมัติล่าสุด โดยไม่เปลี่ยน Transshipment Risk, ML Features, Label Pipeline, Training Pipeline หรือ Model

| ประเด็น | ผล |
| --- | --- |
| V2 Live Switch | **OFF**: `VesselRiskFeature::LIVE_ENABLED = false` |
| ฐานข้อมูลต้นทาง | `urans` ใช้อ่านและตรวจสอบเท่านั้น ไม่รัน Migration |
| Clone หลัก | `urans_test_v2_5d060dc98446` |
| Notification ทดสอบ V2 | ใช้รายการเดิม ID **11588**; เพิ่มจากต้นฉบับเพียง 1 รายการตลอดชุดทดสอบนี้ |
| Assessment บนรายการดังกล่าว | 3 immutable snapshots จากการทดสอบ explicit revision/retry/override ไม่ใช่ Notification ซ้ำ |
| Default Configuration | Published ID 6 / Version 5 เฉพาะ Clone; Draft ID 7 / Version 6 คืนค่า Approved Defaults แล้ว |
| Publish | เฉพาะการกด/เรียก explicit ใน Clone เพื่อทดสอบ governance และ integration; ไม่มี Auto Publish |
| ข้อมูลจริงที่พร้อมประเมินแบบ Operational | **0 เรือ**; ประเด็น source contract ที่ยังไม่อนุมัติยัง BLOCKED/N/A |
| Commit / Push / Retrain / Backfill | ไม่ดำเนินการ |

คำอนุมัติล่าสุดใช้ Final Threshold **25/50** แทนข้อเสนอ 50/75 ใน [Implementation Design](VESSEL_RISK_IMPLEMENTATION_DESIGN_TH.md) โดยไม่แก้รายงาน Design เดิม

ขอบเขต Phase 1–5 พัฒนาและตรวจสอบการทำงานหลักแล้ว ส่วน Phase 6 มีผลทดสอบและข้อจำกัดตามข้อ 11–15 **ไม่อ้างว่าผ่านครบ 81 กรณี หรือพร้อมใช้งานกับข้อมูลจริง**

## 2. Approved Configuration

| Code | Parameter | Weight | LOW / MEDIUM / HIGH Score |
| --- | --- | ---: | --- |
| P01 | Legal Violation History | 15% | 0 / 50 / 100 |
| P02 | Administrative Action History | 10% | 0 / 50 / 100 |
| P03 | Port Entry Denial History | 15% | 0 / 50 / 100 |
| P04 | Vessel Detention History | 15% | 0 / 50 / 100 |
| P05 | License Revocation History | 15% | 0 / 50 / 100 |
| P06 | Confirmed Abnormal Event History | 10% | 0 / 50 / 100 |
| P07 | Catch per Voyage | 10% | 0 / 50 / 100 |
| P08 | Port Entry Frequency | 5% | 0 / 50 / 100 |
| P09 | Port Entry Interval | 5% | 0 / 50 / 100 |
| รวม | P01–P06 = 80%; P07–P09 = 20% | **100%** | ปรับคะแนนและน้ำหนักผ่าน Superuser ได้ |

- P01–P06: เหตุล่าสุดของเรือลำเดิม; HIGH น้อยกว่า 6 เดือนปฏิทิน, MEDIUM ตั้งแต่ 6 แต่น้อยกว่า 12 เดือน, LOW ตั้งแต่ 12 เดือน หรือไม่มีเหตุโดยมีหลักฐาน coverage ครบ; ไม่ยืนยันข้อมูลให้ N/A
- P02: ไม่นับ `PORT_ENTRY_DENIED`, `VESSEL_DETAINED`, `LICENSE_REVOKED` ใน Evaluator เท่านั้น ไม่แก้ Compliance Records

| กติกา | P07 | P08 | P09 |
| --- | --- | --- | --- |
| Observed | เที่ยวล่าสุดที่เสร็จแล้ว ไม่ใช่เที่ยว Notification ปัจจุบัน | Actual entries ใน `[T−60 วัน,T)` | ช่วงเข้าเทียบท่าที่จบแล้วล่าสุด `a→b`, `b<T` |
| Reference | 12 เดือนก่อนเริ่มเที่ยวเป้าหมาย | 360 วันก่อนช่วงเป้าหมาย แบ่ง 6 ช่วง ช่วงละ 60 วัน | 360 วันก่อน `a`; ใช้คู่ที่ทั้งสองปลายอยู่ในช่วงอ้างอิง |
| Minimum | 10 voyages | 20 entries | 20 intervals หรืออย่างน้อย 21 reference entries |
| LOW | absolute deviation ≤30% | ≤55% | ≤55% |
| MEDIUM | >30% ถึง 65% | >55% ถึง 95% | >55% ถึง 95% |
| HIGH | >65% | >95% | >95% |

P09 คงเกณฑ์ชั่วคราว 55/95 ไม่แทนด้วย Percentile ที่คำนวณใหม่ ทั้ง date precision และ contained-pairs boundary ยังไม่ถือเป็น source contract ที่อนุมัติสำหรับข้อมูลจริง

```text
Weighted Risk Score = Σ(Available Score × Weight) / Σ(Available Weight)
Weighted Coverage  = Σ(Available Weight) / Σ(All Weight) × 100
LOW                = 0 ≤ Score < 25
MEDIUM             = 25 ≤ Score < 50
HIGH               = 50 ≤ Score ≤ 100
Minimum Coverage   = 80%
```

N/A ไม่แทนด้วย 0; ไม่มี available weight ให้ Score=NULL เมื่อ coverage ไม่ถึงขั้นต่ำให้ INSUFFICIENT_DATA และแสดงคะแนนที่มีเป็น Provisional เว้นแต่เข้า Confirmed Hard Override

**Override บังคับ:** ยืนยันสถานะกักเรือปัจจุบัน หรือยืนยันเพิกถอนโดยไม่มีใบอนุญาตใหม่ที่ถูกต้อง ณ T → Final HIGH ก่อนพิจารณา coverage และ score โดยไม่เปลี่ยนคะแนนเป็น 100 และปิดกฎนี้ผ่าน Configuration ไม่ได้

## 3. รายชื่อไฟล์ที่สร้างและแก้ไข

### สร้างใหม่ในงาน Implementation

| กลุ่ม | ไฟล์ |
| --- | --- |
| Configuration | [VesselRiskConfiguration.php](private/classes/VesselRiskConfiguration.php), [VesselRiskConfigurationService.php](private/classes/VesselRiskConfigurationService.php) |
| Evaluator / Sources | [VesselRiskEvaluatorV2.php](private/classes/VesselRiskEvaluatorV2.php), [VesselRiskSourceAdapter.php](private/classes/VesselRiskSourceAdapter.php) |
| Preview / Integration | [VesselRiskPreviewService.php](private/classes/VesselRiskPreviewService.php), [VesselRiskAssessmentV2Service.php](private/classes/VesselRiskAssessmentV2Service.php), [VesselRiskFeature.php](private/classes/VesselRiskFeature.php) |
| Migration | [20261201_vessel_weighted_v2.sql](private/database/migrations/20261201_vessel_weighted_v2.sql) |
| UI | [Superuser Configuration](public/superuser/vessel_risk/index.php), [V2 Result Panel](private/shared/vessel_risk_v2_panel.php) |
| ภาษา | [TH](private/lang/th/vessel_risk_configuration.php), [EN](private/lang/en/vessel_risk_configuration.php) |
| Tests | [Configuration](tests/vessel_risk_configuration_validation.php), [Pure V2](tests/vessel_risk_v2_validation.php), [Integration](tests/vessel_risk_v2_integration_validation.php), [HTTP](tests/vessel_risk_v2_http_validation.php), [Preview Failure](tests/vessel_risk_v2_preview_failure_validation.php), [Fixture](tests/vessel_risk_v2_fixture.php) |
| รายงานและภาพ | รายงานฉบับนี้ และภาพ 3 ภาพใน [docs/vessel-risk-v2](docs/vessel-risk-v2/) |

### แก้ไขไฟล์ที่มีอยู่ใน baseline ก่อน Implementation

- [VesselRiskAssessmentService.php](private/classes/VesselRiskAssessmentService.php): เพิ่ม dormant dispatch โดย Live OFF ยังใช้ V1
- [vessel_risk_panel.php](private/shared/vessel_risk_panel.php): แยก renderer ตาม version และเพิ่มข้อความ LOW ไม่ยกเว้นการตรวจ
- [Notification View](public/inspector/notification/view.php): รักษา frozen token สำหรับ V2 และปฏิเสธ retry V2 เมื่อ Live OFF
- [Superuser Sidebar](private/shared/sidebars/sidebar_superuser.php), [TH Sidebar](private/lang/th/sidebar.php), [EN Sidebar](private/lang/en/sidebar.php): เมนูแยกจาก ML
- [.gitignore](.gitignore): เพิ่มข้อยกเว้น Migration V2 ชื่อเฉพาะ

Worktree มีงานเดิมที่ยังไม่ Commit เช่น Notification add/edit/data/index, ภาษา Notification, V1 classes/migrations/tests และรายงานก่อนหน้า จึงไม่ถือทุกบรรทัดใน `git diff` ว่าเกิดจาก Implementation นี้ ไม่ย้อนกลับหรือแก้ทับงานเดิม

Helper สำหรับตรวจ Clone, integrity, browser fixture และผลเชิงเครื่องเก็บใน session evidence ไม่เพิ่มเข้า Source Code ของระบบจริง

## 4. Database Migration และ Rollback

Migration เพิ่ม 7 ตาราง: `vessel_risk_configurations`, `vessel_risk_config_versions`, `vessel_risk_parameter_configs`, `vessel_risk_preview_runs`, `vessel_risk_assessment_parameters`, `vessel_risk_config_audit_details`, `vessel_risk_evidence` และ nullable fields/indexes บนตารางผล/สถานะเดิม

- รัน Migration **2 รอบบน Clone เดิมสำเร็จ**; ไม่มี seed Configuration, evidence หรือ Auto Publish ใน Migration
- ตรวจ Primary Key ทั้งชื่อคอลัมน์ ชนิดข้อมูล nullability และ extra ของตารางเดิมครบ **49 ตาราง** ตรงกับต้นฉบับ
- Parent assessment ID เป็น BIGINT UNSIGNED, users ID เป็น BIGINT signed แต่ audit header user_id/record_id เป็น INT signed จึงไม่บังคับเปลี่ยน PK เดิม
- Actor ID เกิน INT ใช้ nullable audit header และเก็บ full actor ID ใน structured detail; ทดสอบ actor 3,000,000,000 บน Clone สำเร็จ
- มี guards ป้องกันแก้ Published payload/parameters และ update/delete V2 snapshots/details รวมถึง hard delete Configuration, evidence และ audit ที่เกี่ยวข้อง
- ไม่เปลี่ยนพฤติกรรม update/delete ของ legacy V1 และ audit ที่ไม่เกี่ยวข้องตาม governance tests
- MySQL/MariaDB DDL อาจ auto-commit; ไม่อ้างว่า transaction rollback ย้อน schema ทั้งหมดได้

**Rollback Plan**

1. คง/ปิด Live Switch และหยุดรับ V2 requests ใหม่; ปิด preview mutations หากจำเป็น
2. คง V2-compatible read-only renderer และข้อมูลเดิม ห้ามนำงาน V2 ไป replay ด้วย V1
3. เกณฑ์ผิดให้ Clone รุ่นที่ถูกต้องเป็น Draft และ Publish รุ่นใหม่เมื่อได้รับอนุมัติ ไม่แก้ Published เดิม
4. ตรวจ future schedules และถอนเฉพาะรุ่นอนาคตผ่าน lifecycle operation พร้อม audit ไม่ hard delete
5. ไม่ DROP ตาราง/คอลัมน์ที่มีประวัติหรือ references; ใช้ forward fix หรือ restore ภายใต้ maintenance plan ที่อนุมัติ
6. ต้องซ้อม backup/restore และ in-flight rollback เพิ่มก่อน Production; **ยังไม่ได้ทดสอบ destructive down migration หรือ restore rehearsal**

## 5. Vessel Risk Engine V2

[Evaluator](private/classes/VesselRiskEvaluatorV2.php) เป็น pure function ไม่เปิด DB และไม่เรียก Python/ML รับ Configuration และ frozen input bundle แยกจาก V1

- ใช้ stable codes P01–P09 และอ่าน thresholds, periods, minimum history, scores, weights และ final cutoffs จาก Configuration
- รวมคะแนนและน้ำหนักด้วย integer basis points; เปรียบเทียบคะแนนรูปเศษส่วนกับ cutoffs ความละเอียด 8 ตำแหน่ง ไม่ปัดคะแนนก่อนจัดระดับ ต้องใช้ PHP 64-bit
- Month-end/leap-year ใช้ calendar-month clamp ไม่ใช้ 180/365 วันแทน 6/12 เดือน
- ตรวจ own vessel, source identity/revision, verified status และ known-before-T ตาม trusted bundle contract
- P07 ไม่ใช้เที่ยวเป้าหมาย/เที่ยว Notification ปัจจุบันสร้าง baseline; P08 แยก target/reference; P09 ไม่ใช้ censored age นับจากการเข้าครั้งสุดท้ายถึง T
- ค่าเฉลี่ย 0, ประวัติไม่พอ, coverage ไม่ยืนยัน และความกำกวมเป็น N/A พร้อม reason ไม่เติม 0
- ค่าเฉลี่ย/ความเบี่ยงเบนที่เกินขอบเขต floating-point ถูกแจ้ง N/A ไม่ปล่อย INF/NaN ไปเป็นผลสำเร็จหรือ JSON เสีย
- สถานะพิเศษต้องมี verified/current proof, vessel/source/revision/evidence IDs, known_at และ validity range ที่ครอบคลุม T; historical flags หรือ DQF HIGH ของ V1 ไม่เพียงพอ

ผลสำคัญจาก fixture:

| กรณี | Score จริง | Coverage | Final |
| --- | ---: | ---: | --- |
| P01–P06 LOW มี coverage ครบตามหลักฐานจำลอง | 0 | 80% | LOW |
| คะแนนที่ boundary 25 / 50 | 25 / 50 | 80% | MEDIUM / HIGH |
| Coverage 79.99 ไม่มี override | คงคะแนนจริง | 79.99% | INSUFFICIENT_DATA |
| ยืนยันกักเรือ แต่ weighted level เป็น LOW | 18.75 | 80% | **HIGH** |
| กำหนดน้ำหนัก P04=0 แต่ยืนยันกักเรือ | 0 | 65% | **HIGH** |
| มีเฉพาะ P04 ที่ weight=0 และยืนยันสถานะ | NULL | 0% | **HIGH**, ไม่สร้างคะแนนปลอม |
| ทุกตัว N/A ไม่มี override | NULL | 0% | INSUFFICIENT_DATA |

## 6. Superuser Configuration UI

ใช้งานผ่าน [หน้า Configuration](public/superuser/vessel_risk/index.php) และเมนูเฉพาะ Superuser ไม่ใช้สิทธิ์ Admin ของ ML

มี Save Draft, Validate, Calculate Percentiles, Simulate, View Diff, Publish, Clone, View History และ Archive พร้อมเหตุผลการเปลี่ยนแปลง รองรับ TH/EN

- แก้ period/score/weight รายตัว, P07–P09 reference/minimum/percentile/absolute thresholds และ P08 evaluation days
- แสดงผลรวมน้ำหนักทันที รวม P01–P06 และ P07–P09; ทดสอบ client warning ที่ 99% และคืน 100%
- server ตรวจ exactly 9 parameters, allowlisted fields, weights รวม 100%, score order/range และ P08 reference ต้องหาร evaluation period ลงตัว
- ไม่รับการ overpost เพื่อปิด mandatory override
- ใช้ session actor, repository-standard role guard และ CSRF; unauthenticated/admin/inspector ถูก redirect ตามมาตรฐานเดิมของ URANS ไม่ใช่สมมติว่าต้องตอบ 403
- Published controls ปิดการแก้ และ direct POST ถูกปฏิเสธ ต้อง Clone เป็น Draft ใหม่
- แก้ redirect หลัง Save/Clone เพื่อไม่พา run ของ Draft เก่าติดไปด้วย; ทดสอบ Save จาก URL ที่มี run คนละ Draft แล้วกลับ URL ถูกต้อง
- run ที่ stale แสดงคำเตือนและไม่มี Apply action

![Superuser Configuration ค่า Approved Defaults](docs/vessel-risk-v2/configuration.png)

ภาพจาก UI จริงบน Clone หลังคืนค่า Approved Defaults ไม่ใช่ mockup

## 7. Percentile Calculation และ Simulation

[Preview Service](private/classes/VesselRiskPreviewService.php) ใช้ Evaluator และ input เดียวกันสำหรับ Draft/Published ไม่อ่าน score ของเรืออื่นมาสร้าง baseline รายเรือ

- Percentile ใช้ R7 บน absolute deviations ของกลุ่มเรือที่ผ่านเงื่อนไข; default selectors P75/P95
- ใช้หนึ่ง latest sample ต่อเรือ พร้อม candidate/eligible/sample counts, N/A reasons และ distributions
- การใช้ fleet distribution ในหน้านี้เป็นเครื่องมือวิเคราะห์ threshold ไม่ใช่การเปลี่ยนสูตร own-vessel baseline
- คำนวณแล้ว **ไม่ apply และไม่ Publish อัตโนมัติ**; Apply ได้เฉพาะ Draft ที่ revision/hash ยังตรง พร้อมการยืนยัน
- ถ้าข้อมูลไม่พอ คืน threshold=NULL; cutpoints ยุบเป็นค่าเดียวปฏิเสธการ Apply; รองรับ deviation เกิน 100%
- Simulation เก็บ configuration snapshots, T, hashes และ input bundle ชุดเดียวกันทั้งสองด้าน; ไม่มี Published ณ T ต้องแสดงว่าไม่มี baseline ไม่เลือก Draft/future แทน
- จำกัด 500 vessels และตรวจ computation budget 20 วินาที; เป็น synchronous preview มี progress message **ไม่ใช่ durable background queue และไม่มี cancel workflow**
- ความล้มเหลวหลังยืนยัน actor/Draft จะ rollback งาน แล้วบันทึก FAILED run กับ structured audit แยก transaction; ไม่สร้าง threshold สำเร็จรูป ไม่ค้าง RUNNING และห้าม Apply
- ถ้า failure audit เองล้มเหลว จะ rollback ทั้ง FAILED run/header/detail และแสดง/log error ไม่อ้างว่าบันทึกสำเร็จ

### 7.1 ผลข้อมูลจริงเชิง Exploratory

423 candidate vessels; P09 คัดผ่านเพื่อบรรยายเชิงสถิติ **103 เรือ/103 samples**, N/A 320 เรือ โดย **Operational Eligible = 0**

| รายการ | ผล |
| --- | ---: |
| P75 absolute deviation | 58.842508570276266% |
| P95 absolute deviation | 479.29784158149556% |
| เกณฑ์ที่คงใช้ใน Default Draft | **55 / 95** |
| LOW | 73 เรือ; 17.26% ของทั้งหมด / 70.87% ของ eligible |
| MEDIUM | 19 เรือ; 4.49% / 18.45% |
| HIGH | 11 เรือ; 2.60% / 10.68% |
| N/A | 320 เรือ; 75.65% ของทั้งหมด |

Primary exclusion: descriptive source span ไม่พอ 59, minimum history ไม่พอ 105, same-time ambiguous 18, chronology conflict 5 และมี actual-entry proxy น้อยกว่า 2 ครั้ง 133 รวม 320

ใช้ PPS berth DATE เป็น proxy ที่ติดป้าย Exploratory อย่างชัดเจน ไม่รับรอง actual arrival/complete feed/day precision การศึกษา Design เดิมได้ 104 เรือ แต่ adapter นี้ block chronology conflict ระดับทั้งเรืออย่างระมัดระวัง จึงเหลือ 103 **ไม่อ้างว่าเป็น cohort เดียวกันทุกประการ**

### 7.2 ยืนยัน Configuration ส่งผลต่อการคำนวณจริง

1. แก้ P09 upper threshold ผ่าน UI จาก 95 เป็น 1000 แล้วคำนวณข้อมูลจริง: sample ยัง 103, HIGH ลด **11 → 0**, MEDIUM เพิ่ม **19 → 30**, LOW 73 คงเดิม จากนั้นคืน 95
2. แก้ LOW scores ของ P01–P03 ผ่าน UI เป็น 75 และ MEDIUM scores เป็น 90 ชั่วคราว แล้ว simulate ด้วย **synthetic trusted evidence เท่านั้น**:
   - ใช้ common inputs 423 เรือ และ coverage 80% ทั้งสองด้าน
   - Published defaults ได้ score 0 / LOW
   - Draft ที่แก้จริงได้ `(75×15 + 75×10 + 75×15)/80 = 37.5` / MEDIUM
   - เปลี่ยนระดับ **423/423 หรือ 100%**, transition `LOW -> MEDIUM`
   - Published hash และ assessment count ไม่เปลี่ยน และคืน Draft เป็น scores 0/50/100 แล้ว
3. ใช้ actual STRICT_PIT inputs กับ Draft/Published defaults ที่เหมือนกัน: เปรียบเทียบ 423 เรือ, เปลี่ยนระดับ 0; ทุกเรือยังไม่ผ่าน operational readiness

ข้อ 2 ไม่ใช่ผลประเมินจริงของ 423 เรือ และไม่ได้สร้าง operational snapshots 423 รายการ

![Exploratory Percentile Preview บน Clone](docs/vessel-risk-v2/percentile-preview.png)

ภาพ run 9 แสดง default thresholds เทียบค่าคำนวณใหม่ เป็น historical preview ของ revision ขณะทดสอบ; การ Save Draft ภายหลังทำให้ run นี้ stale และต้องคำนวณใหม่ก่อน Apply

### 7.3 Private input storage

พบ MariaDB `max_allowed_packet=1,048,576` bytes ทำให้เก็บ frozen inputs ทั้ง fleet ใน SQL field เดียวไม่ได้ จึงใช้ private content-addressed gzip NDJSON และเก็บ filename/hash/size manifest ใน DB **ไม่ได้แก้ค่า MySQL ส่วนกลาง**

ต้องกำหนด `VESSEL_RISK_PREVIEW_STORAGE` เป็น durable directory นอก project และ web root พร้อม ACL/backup และกำหนด `VESSEL_RISK_PREVIEW_WEB_ROOTS` เป็นรายการ absolute directory ที่มีอยู่จริง ครอบคลุม DocumentRoot และ filesystem targets ของ Alias/การเผยผ่าน web server ทุกตัว คั่นด้วย `;` บน Windows หรือ `:` บน Unix; หากไม่กำหนดหรือยืนยันไม่ได้ Preview ใหม่จะ fail-closed ทั้ง HTTP และ CLI ระบบตรวจ current request DocumentRoot เพิ่มเมื่อมี

รายการ roots เป็นความรับผิดชอบของผู้ดูแล deployment: การตรวจ path ไม่สามารถค้นพบ Alias, junction หรือ symlink ใหม่โดยอัตโนมัติ ต้องตรวจ server configuration, filesystem และ ACL/backup ก่อนใช้งานและเมื่อมีการเปลี่ยนแปลง ไม่มี public download endpoint; ตรวจ manifest, content hash, gzip และ NDJSON ก่อนอ่าน ไฟล์หาย/เสียต้องแจ้ง error ไม่แทน input ใหม่เงียบ ๆ การบันทึก FAILED run ไม่มี complete input manifest และไม่ถือว่า replayable

## 8. Configuration Version Control

- Draft → Published → Archived; Clone สร้าง version ใหม่ ไม่ reset Published กลับเป็น Draft
- Canonical normalized decimal payload/hash ตรวจตรงกับ typed parameter rows; ไม่รับ hash จาก client
- Draft revision ใช้ optimistic concurrency; stale revision ถูกปฏิเสธ
- Publish/lifecycle serialize ด้วย master-row lock และ audit ใน transaction เดียวกัน
- Effective windows ใช้ `[from,to)`; อ่าน historical Archived ที่เคยมีผล ณ T ได้
- Withdraw อนาคตปรับ schedule และ audit; ไม่ลบ history หรือย้อนเปลี่ยนเกณฑ์ที่เคย effective
- Governance timestamps ใช้ UTC โดยชัดเจน; assessment/reference ใช้ Asia/Bangkok และ offset ตาม contract ไม่อ้างว่าทุก DATETIME ในระบบเดิมเป็น timezone เดียวกัน

ทดสอบ sequential conflicts, future schedules, half-open boundary, withdrawal และ archived lookup แล้ว แต่ **ยังไม่ได้พิสูจน์ด้วย concurrent connections แข่ง Publish จริง**

## 9. Audit Log

ใช้ audit header เดิมร่วมกับ structured Vessel Risk audit details ผ่าน PDO connection เดียวกับ mutation

- Configuration actions มี actor/username snapshot, version, field path, old/new, reason และ before/after hashes
- Preview success/failure มี run reference และ configuration hash; Apply reason อ้าง run/mode/parameters
- Assessment success เก็บ actor/notification/config/result reference และ immutable result/input hashes
- ทดสอบ config audit failure, assessment audit failure และ preview failure-audit failure ว่าไม่ commit mutation/orphaned parent/detail
- Assessment processing failure มี error log และ status FAILED; **ยังไม่มี structured assessment-failure audit action ครบตามรายการที่ Design เสนอ**
- ไม่อ้างว่าทุก validation/permission denial มี structured audit ครบทุกแบบ; endpoint guard/CSRF/HTTP validation ที่ทดสอบได้แสดงในข้อ 11

Audit guards ไม่ได้ทดแทน least-privilege DB accounts, backup/retention และการเฝ้าระวังผู้มีสิทธิ์ DDL

## 10. Vessel Risk Assessment Result

ใช้ [Notification View เดิม](public/inspector/notification/view.php) ไม่สร้างหน้าประเมินใหม่ซ้ำ

แสดง Final Level, score-derived level, Weighted Score/Coverage, available/NA จาก 9, Configuration ID/version/hash, reference/processed timestamps และ override reason/evidence

รายละเอียดราย Parameter แสดง observed/history/reference window, relevant deviation, score/weight/contributions, criteria และ evidence; P01–P06 ไม่แสดงช่อง deviation ที่ไม่เกี่ยวข้อง

- V1 ใช้ renderer เดิม ไม่อ่าน fields ของ V2
- V2 ใช้ stored snapshot ไม่ join current criteria แทน frozen rules
- ทุก GET ไม่ประเมินใหม่; Live OFF ทำให้ direct V2 retry ตอบ 409 ไม่สร้าง V1 ทับ V2
- มีข้อความ **LOW ไม่ได้หมายความว่าได้รับการยกเว้นจากการตรวจเรือ**

Notification 11588 ล่าสุดเป็น **fixture จำลอง**: P01 LOW, P04 ยืนยัน detention จำลอง, อื่น N/A → score **50**, coverage **30%**, available **2/9**, N/A **7**, Final **HIGH** และ Provisional Score

ถ้าไม่มี override ค่า coverage 30% ต้องเป็น INSUFFICIENT_DATA แม้ score-derived level เป็น HIGH หลักฐาน `TEST:SIMULATED-DETENTION-NOT-REAL` ไม่ใช่คำสั่งกักเรือจริง และไม่ได้เพิ่มลง Compliance/License ต้นทาง สอง snapshots ก่อนหน้าคงเดิม

![Vessel Risk Assessment Result จาก Notification เดิม](docs/vessel-risk-v2/assessment-result.png)

## 11. Test Results

### 11.1 ชุดที่รันจริง

| ชุด | ผล | หลักฐาน/ขอบเขต |
| --- | --- | --- |
| Migration บน Clone เดิม 2 รอบ | PASS | Restart-safe, ไม่มี seed/Auto Publish |
| Configuration governance | PASS | Authorization, hash/typed decimals, stale revision, immutable guards, future schedules/withdrawal, large actor, audit rollback |
| Pure V2 | **PASS 56 assertions** | Boundary 25/50, coverage 79.99/80, own-history, P02 exclusions, P04/P05 overrides, zero-weight/NULL score, decimal boundaries, finite arithmetic, V1/V2 rendering |
| Integration | **PASS 36 assertions** | Same inputs, editable score/threshold, strict readiness, explicit Apply/stale guard, frozen/idempotent/stale token, audit rollback/retry, protected modules |
| HTTP | **PASS 29 assertions** | Roles/direct requests, CSRF, 422 validation, immutable Published, TH/EN key parity, FAILED preview rendering/no Apply, existing result GET, live-OFF retry 409 |
| Preview failure | **PASS 9 assertions** | Durable FAILED + audit, original exception, incomplete manifest, Apply rejection, audit rollback, no config/assessment mutation |
| Final actual-data/clone checks | **PASS 103 assertions** | P09 cohort/quantiles, zero-delta simulation, 49 original PK comparisons, 44 protected clone table checks, Notification/snapshot counts, Live OFF |
| Recovery หลัง intentional failure | PASS | Successful real-data preview run 13; FAILED run 11 ยังอยู่; P09 103 samples/HIGH 11; ไม่เพิ่ม assessment |
| UI-to-simulation transition | PASS | Run 14: synthetic common inputs 423, actual score 0→37.5, LOW→MEDIUM 423, Published/snapshots unchanged |
| Browser | PASS ตามรายการ | Save/Publish/Clone, disabled Published inputs, weight subtotal, threshold effect, stale-run redirect, score edits/restoration, result/evidence screenshot ไม่มี horizontal overflow |
| PHP lint | **PASS 25 files** | Vessel Risk classes, new/related PHP UI/lang/tests |
| Git whitespace | PASS | `git diff --check` |

จำนวน assertions ไม่ใช่จำนวน unique acceptance cases และนำไปอ้างว่าผ่าน 81 cases ไม่ได้ การทดสอบ deliberate failures มี error logs ตามคาด ไม่ใช่ความล้มเหลวที่ซ่อนแล้วรายงาน PASS

คำสั่งหลักที่ใช้ เช่น:

```powershell
& C:\xampp\php\php.exe tests\vessel_risk_v2_validation.php
& C:\xampp\php\php.exe tests\vessel_risk_v2_http_validation.php <existing-fixture-directory>
& C:\xampp\php\php.exe tests\vessel_risk_v2_preview_failure_validation.php <existing-fixture-directory>
git --no-pager diff --check
```

Configuration governance ต้องเริ่มบน empty configuration clone; Integration และ failure fixtures มี completion guards **ห้ามลบ marker หรือรันเริ่มต้นซ้ำบนฐานทดสอบที่เสร็จแล้ว** การตรวจขั้นสุดท้ายใช้รายการ/clone เดิมและ helper ที่มี guard เฉพาะขั้น

ปัญหาที่พบและแก้ระหว่างพัฒนา: packet limit → private input files; CSRF/render test setup → โหลด helper จริง; HTTP validation status → ออก status นอก run branch; V1/V2 renderer boundary → แยกทั้ง block; stale run redirect → ล้าง run หลัง mutations; evidence overflow → wrap; preview exceptions → durable FAILED/audit/recovery

### 11.2 Mapping แผน 81 กรณี

PASS หมายถึงพฤติกรรมหลักมีหลักฐานตามช่องท้าย ไม่ใช่ exhaustive combinations; NOT VERIFIED คือยังตรวจไม่ครบตามกรณีเดิมแม้บางส่วนผ่าน; BLOCKED คือ source/business contract ยังไม่อนุมัติ ไม่แปลงเป็นสมมติฐานให้ผ่าน Final oracle ปรับเป็น 25/50, minimum 80%, mandatory override B และ P09 55/95 แล้ว

| ID | สถานะ | หลักฐานหรือส่วนที่ยังขาด |
| --- | --- | --- |
| REC-01 | PASS | P01 boundary หลัง 6-month cutoff ใช้ shared recency evaluator |
| REC-02 | PASS | ตรง 6 เดือนเป็น MEDIUM |
| REC-03 | PASS | ก่อนครบ 12 เดือนเป็น MEDIUM |
| REC-04 | PASS | ตรง 12 เดือนเป็น LOW |
| REC-05 | PASS | complete no-history LOW; unknown coverage score NULL |
| REC-06 | NOT VERIFIED | Leap/month-end clamp ผ่าน; ยังไม่รัน event-boundary vector ครบทุกตัว |
| REC-07 | NOT VERIFIED | Unverified/known-at-T/duplicate ผ่าน; cancelled/deleted/rejected combinations ยังไม่ครบ |
| REC-08 | BLOCKED | Date-only operational precision policy ยังไม่อนุมัติ |
| SP-01 | PASS | Current detention แม้เหตุเก่ากว่า 12 เดือนยัง HIGH |
| SP-02 | NOT VERIFIED | Historical current=false ไม่ override; master flags/case-state matrix ยังไม่ครบ |
| SP-03 | PASS | Confirmed revoked/no replacement ให้ HIGH โดย score ยังเป็น configured 75 |
| SP-04 | BLOCKED | Valid-replacement operational evidence contract |
| SP-05 | BLOCKED | Missing/expired/inactive license ไม่ใช่หลักฐาน current revocation |
| SP-06 | BLOCKED | Replacement/revision availability contract ณ T |
| P7-01 | PASS | 130/130.0001 เทียบ mean100 |
| P7-02 | PASS | 165/165.0001 เทียบ mean100 |
| P7-03 | NOT VERIFIED | Target0/HIGH ผ่าน; lower-side boundary vectors ยังไม่ครบ |
| P7-04 | NOT VERIFIED | 10 histories ผ่าน; 9-versus-10 vector ยังไม่ครบ |
| P7-05 | PASS | Target ไม่อยู่ reference และตัด current Notification voyage |
| P7-06 | BLOCKED | Catch/cargo/unit/completion semantics ยังไม่อนุมัติ |
| P7-07 | NOT VERIFIED | Confirmed target0/HIGH ผ่าน; reference mean0 vector ยังไม่ครบ |
| P8-01 | NOT VERIFIED | ยังไม่รัน exact 55% count/arithmetic vectors ทั้งคู่ |
| P8-02 | NOT VERIFIED | ยังไม่รัน exact 95% vectors ทั้งคู่ |
| P8-03 | NOT VERIFIED | Certified zero target ลด100% ผ่าน; lower-side cutpoints ยังไม่ครบ |
| P8-04 | NOT VERIFIED | Minimum gate มีใน engine; 19/20-entry vector ยังไม่ครบ |
| P8-05 | NOT VERIFIED | T−60 boundary/disjoint ผ่าน; endpoints ทุกตัวตามแผนยังไม่ครบ |
| P8-06 | PASS | Certified zero HIGH; unknown zero N/A |
| P8-07 | NOT VERIFIED | ยังไม่ทดสอบ mixed zero/nonzero reference blocks ครบ |
| P8-08 | BLOCKED | Actual-entry lifecycle/producer ยังไม่อนุมัติ; ไม่ใช้ Notification เป็น actual |
| P9-01 | PASS | Latest completed interval ไม่เปลี่ยนเป็น current censored age เมื่อเลื่อน T |
| P9-02 | NOT VERIFIED | 100% deviation/HIGH ผ่าน; exact 55/95 day vectors ยังไม่ครบ |
| P9-03 | PASS | 21 reference events=20 intervals; ลดหนึ่ง event แล้วไม่ผ่าน |
| P9-04 | NOT VERIFIED | Contained-pairs ใช้ใน engine; straddle/start endpoint vectors ยังไม่ครบ |
| P9-05 | NOT VERIFIED | ไม่ใช้ current age ผ่าน; future-next-arrival vector ยังไม่ครบ |
| P9-06 | BLOCKED | Operational same-day/date precision ยังไม่อนุมัติ |
| PIT-01 | BLOCKED | known-at gate ผ่านใน fixtures แต่ real batch/mapping completeness producer ยังไม่มี contract |
| PIT-02 | BLOCKED | Real immutable source revision/cancel history ยังไม่พร้อม |
| PIT-03 | NOT VERIFIED | ยังไม่ทดสอบ concurrent uncommitted source transaction |
| PIT-04 | NOT VERIFIED | ใช้ explicit parsing/timezones; ยังไม่ทดสอบ process clock/timezone matrix ครบ |
| PIT-05 | BLOCKED | Real freshness/completeness/true-zero contract |
| DQ-01 | NOT VERIFIED | Compliance duplicate และ real ambiguous exclusions ผ่าน; voyage/join matrix ยังไม่ครบ |
| DQ-02 | NOT VERIFIED | Empty/collapsed quantiles และ finite overflow ผ่าน; mean0/SD matrix ยังไม่ครบ |
| DQ-03 | BLOCKED | P06 confirmation producer/origin admissibility ยังไม่อนุมัติ |
| W-01 | NOT VERIFIED | Actual weighted arithmetic ผ่านหลาย fixture; all-nine and partial 80-score vectors ตามแผนยังไม่ครบ |
| W-02 | PASS | All N/A และ zero available weight ไม่กลายเป็น LOW/0 |
| W-03 | NOT VERIFIED | Negative และ 99% invalid ผ่าน; 99.99/100.01 vectors ยังไม่ครบ |
| W-04 | NOT VERIFIED | Negative/descending ผ่าน; 101/equal-score vectors ยังไม่ครบ |
| W-05 | PASS | Approved boundaries 24.99/25/49.99/50 |
| W-06 | PASS | Coverage 79.99 insufficient; 80 ผ่าน gate |
| W-07 | PASS | Weighted LOW 18.75 แต่ confirmed override เป็น HIGH; score ไม่เป็น 100 |
| W-08 | NOT VERIFIED | Fractional weights และ cutoff 8dp ผ่าน; raw-near-cutoff/display-rounded vector ยังไม่ครบ |
| CFG-01 | PASS | Real UI threshold และ score edits เปลี่ยน actual preview/simulation; ยังไม่ exhaustive ทุก control |
| CFG-02 | PASS | P08 59-day block ที่หาร360ไม่ลงตัวถูก HTTP422 |
| CFG-03 | PASS | Draft ไม่เปลี่ยน Published; direct Published edit ถูกปฏิเสธ |
| CFG-04 | PASS | Sequential stale revision rejected ไม่ lost update |
| CFG-05 | NOT VERIFIED | Master lock มีจริง; ยังไม่แข่ง Publish ด้วยสอง connections |
| CFG-06 | NOT VERIFIED | Half-open/future schedule ผ่าน; no-eligible/config-overlap failure vectors ยังไม่ครบ |
| CFG-07 | NOT VERIFIED | Retry คง T/config/input; ยังไม่ Publish แทรกขณะ worker ทำงานจริง |
| CFG-08 | PASS | Stale Notification token ไม่ทับ current pointer |
| CFG-09 | NOT VERIFIED | Archived lookup/no-delete guards ผ่าน; referenced archived assessment scenario ยังไม่ครบ |
| CFG-10 | PASS | Withdraw future และ active-without-successor rejection ผ่าน |
| PRE-01 | PASS | Known R7 vector [0,10,20,30] P75=22.5 และ actual-data quantiles |
| PRE-02 | PASS | Compute ไม่ auto-apply; explicit Apply เปลี่ยน Draft เท่านั้นและคืน defaults |
| PRE-03 | NOT VERIFIED | Empty/collapsed quantiles และ >100 config ผ่าน; collapsed Apply UI case ยังไม่ครบ |
| PRE-04 | PASS | Stale run/revision/hash ถูกปฏิเสธ |
| SIM-01 | PASS | Actual STRICT same inputs/config423 เรือ เปลี่ยนระดับ0 |
| SIM-02 | PASS | UI-edited scores กับ synthetic common inputs: LOW→MEDIUM423, score0→37.5, no snapshots |
| SIM-03 | NOT VERIFIED | Durable FAILED/no Apply/recovery ผ่าน; legacy different-input comparison ยังไม่ครบ |
| PERM-01 | PASS | Superuser page/backend/menu ตาม implementation; ไม่มี download endpoint ใหม่ |
| PERM-02 | PASS | Anonymous/admin/inspector direct GET/POST ถูกปฏิเสธโดย standard redirects |
| PERM-03 | NOT VERIFIED | CSRF/overposting/allowlist ผ่าน; XSS/SQL-injection/GET-mutation matrix ยังไม่ครบ |
| AUD-01 | NOT VERIFIED | Lifecycle/preview success-failure structured audits ผ่าน; ยังไม่ตรวจทุก field/action แบบ exhaustive |
| AUD-02 | PASS | Config, assessment และ failure-audit rollback บน PDO connection เดียวกัน |
| AUD-03 | NOT VERIFIED | Actor BIGINT ผ่าน; assessment ID >INT vector ยังไม่รันจริง |
| UI-01 | NOT VERIFIED | TH/EN HTTP/key parity/LOW warning ผ่าน; ทุก error/reason/empty state ยังไม่ครบ |
| UI-02 | PASS | Renderer แยกชนิด, deviation เฉพาะ P07–P09, N/A ไม่เป็น score0 |
| REG-01 | PASS | V1 regression/fingerprints และ renderer แยกไม่เปลี่ยนสูตร V1 |
| REG-02 | NOT VERIFIED | Pure V2 ไม่อ่าน ML contract; ยังไม่สลับ active ML model ทำ E2E จริง |
| REG-03 | PASS | Publish บน Clone ไม่เปลี่ยน protected ML/label/Transshipment tables |
| REG-04 | NOT VERIFIED | Audit failure/retry และ Live OFF ผ่าน; Notification lifecycle full matrix หลัง seam ยังไม่ครบ |
| MIG-01 | NOT VERIFIED | Migration2รอบ/PK/integrity ผ่าน; destructive rollback/restore rehearsal ยังไม่ทำ |

ไม่มี known failing assertion ในชุดที่รันจบล่าสุด แต่ยังมี BLOCKED/NOT VERIFIED ตามตาราง จึงไม่ตีความเป็น acceptance ผ่านทั้งหมด

สรุป Mapping 81 กรณี: **PASS 34 / FAIL 0 / BLOCKED 11 / NOT VERIFIED 36** โดยหลายกรณี NOT VERIFIED มีส่วนที่ผ่านแล้วตามหมายเหตุ

## 12. Regression Test Results

- [V1 regression](tests/vessel_risk_validation.php) ผ่านก่อน final dormant integration seam: สูตร/snapshot/audit rollback/strict MySQL/month-end และตรวจ model-artifact hashes 15,440 รายการตาม runner
- หลัง seam ทดสอบ V1/V2 renderer แบบเปลี่ยน warning เป็น exception, HTTP result GET และ direct retry Live OFF เพิ่ม ไม่อ้างว่าเป็น full Notification CRUD regression
- เทียบ fingerprints **474 ไฟล์** จาก baseline ก่อน Implementation: unchanged 467, เปลี่ยนเฉพาะ allowlist 7 ไฟล์ในข้อ 3; ไม่พบ unexpected changes
- Hash ของ Design เดิมยังเป็น `8f809affce3966cacaec53c3966cc1efd9d8da41ec78577c403b17e7ea37adb0`
- Catch/P8 analysis reports เดิม และ protected ML/label/training/shared source ที่อยู่ใน baseline ไม่เปลี่ยน
- ตรวจ Clone protected original tables **44 ตาราง** ด้วย checksum ตรงต้นฉบับ ยกเว้น 5 ตารางที่ใช้ fixture โดยตั้งใจ: users, notifications, audit_logs, vessel_risk_assessments, vessel_risk_status
- ฐาน `urans` ตรวจครบ 49 ตารางด้วย row counts/checksums/SHOW CREATE TABLE hashes เทียบ baseline แล้วไม่เปลี่ยน ณ **2026-12-01 06:17:42 +07:00**; ไม่พบ Migration V2 หรือผลทดสอบถูกเขียนลงต้นทาง
- Git diff ตรวจ scope และ whitespace แล้ว; ไม่ Commit/Push

ผลตรวจ source integrity เชิงเครื่องเก็บใน `implementation_source_integrity.json` และ file integrity ใน `implementation_file_integrity.json` ภายใน session evidence

## 13. Data Readiness

| กลุ่ม | Operational | เหตุผล |
| --- | --- | --- |
| P01–P03/P06 | BLOCKED/N/A | Event admissibility, confirmed origin, complete no-history และ PIT revisions ยังไม่ ratify |
| P04 | BLOCKED/N/A | ไม่มี approved current detention/release evidence producer |
| P05 | BLOCKED/N/A | ไม่มี approved revocation/replacement validity producer |
| P07 | BLOCKED/N/A | Catch vs PPS cargo, completed voyage/anchor, units และ coverage ยังไม่ยืนยัน |
| P08 | BLOCKED/N/A | Actual arrival lifecycle, coverage/freshness/PIT ยังไม่ยืนยัน |
| P09 | BLOCKED/N/A | Actual entries, date precision, reference-boundary และ completeness ยังไม่ยืนยัน |

Real STRICT_PIT adapter ตั้งใจไม่รับรองสิ่งที่ยังไม่มี contract ทั้ง 9 parameters จึงไม่มีเรือพร้อมใช้งานจริง ไม่มี toggle ใน UI เพื่อเปลี่ยนข้อมูลจริงให้ READY โดยไม่มีหลักฐาน

ตาราง evidence และ provider interface เป็นโครงรองรับ ยังไม่ใช่การอนุมัติ source semantics ค่า READY ใน tests มาจาก provider ที่ระบุ `TEST_*` เท่านั้น ไม่ได้แปลงข้อมูลจริงให้ผ่าน

## 14. Outstanding Issues

1. ต้องยืนยัน source/evidence contracts ข้อ 13 โดยเจ้าของข้อมูลก่อนพัฒนา real READY producers ไม่ตีความ missing ว่าไม่มีเหตุ/ไม่มีเที่ยว
2. ยังต้องทำ concurrency race tests, immutable revision/PIT producer tests, full Notification lifecycle regression และ UAT cases ที่ NOT VERIFIED
3. Preview เป็น bounded synchronous workflow: ถ้าเกิน500เรือหรือ budget ต้องพัฒนา batch/queue เพิ่ม; timer ตรวจระหว่างเรือ ไม่สามารถยกเลิก DB query ที่ค้างกลางคำสั่งได้ และยังไม่มี cancel/resume worker
4. Private file storage ต้องจัดการ ACL, disk quota, backup/restore คู่กับ DB และ retention; concurrency/disk-full/network/storage-corruption matrix ยังไม่ครบ
5. ต้องเพิ่ม structured assessment-failure/validation-denial audit coverage หากจะให้ครบรายการ Design; ปัจจุบัน failure ไม่ silent แต่ไม่ได้มี structured actions ครบทุกแบบ
6. ต้องซ้อม migration interruption/restore/rollback รวม future schedules และ in-flight requests
7. หากเปิด Live ในอนาคต ต้องทดสอบ failure isolation ของ intake เพิ่ม: freeze อยู่ใน Notification transaction และอาจทำให้ intake rollback หากไม่มี Published config/identity/source collection ล้มเหลว; Live OFF ปัจจุบันไม่เข้าทางนี้
8. ต้องอนุมัติการใช้ date proxy/contained intervals แยกต่างหาก หากต้องการใช้จริง การมี Exploratory results ไม่ถือเป็น approval

## 15. Production Readiness

**NOT READY / ACTIVATION BLOCKED**

ส่วนที่พิสูจน์แล้วคือ configurable core, governance, isolated migration, preview/simulation, frozen snapshots และ existing result rendering ตาม tests ที่ระบุ ไม่ใช่การรับรอง operating accuracy ของ real data

- V2 Live Switch ยัง OFF
- ไม่รัน Migration/Publish บน `urans` หรือ Production
- ไม่เปลี่ยน ML/Transshipment และไม่ประเมินย้อนหลัง
- ค่า real operational readiness ยัง0
- ยังไม่อนุมัติ Commit, Push, Production Migration หรือ Activation แทนผู้ใช้

หยุด temporary fixture server หลังตรวจเสร็จแล้ว และยืนยันว่า port 18764 ปฏิเสธการเชื่อมต่อ เก็บ Clone และ immutable test evidence ไว้ ไม่ลบ Configuration/Assessment/Audit เพื่อทำให้ผลดูสะอาด

## 16. Deployment Plan

1. ผู้ใช้ตรวจรายงาน/diff และอนุมัติ Commit/Push แยกต่างหาก
2. ปิดรายการ BLOCKED/NOT VERIFIED ที่เป็น release gate โดยเฉพาะ data semantics, PIT, concurrency, intake failure isolation และ rollback
3. เตรียม PHP 64-bit, compatible MariaDB, least-privilege DB account และ private `VESSEL_RISK_PREVIEW_STORAGE` นอก project/web root พร้อม backup
4. Backup schema/data/source/model และซ้อม restore/migration บน staging clone รวม DB+private frozen inputs
5. หลังได้รับอนุมัติ Production Migration จึงรัน additive SQL โดยคง Live OFF ตรวจ schema/guards/legacy compatibility ไม่มี runtime auto-migration
6. ให้ Superuser สร้าง Approved Default Draft อย่าง explicit ตรวจ exactly9/weights100/final25/50/coverage80/mandatoryoverride และทำ UAT TH/EN
7. เมื่อ data contracts พร้อม ให้ทดสอบ shadow/operational validation; พิจารณา threshold/proxy decisions ผ่าน Configuration version โดยไม่ auto-refresh จาก Percentile
8. Publish effective date อย่าง explicit เมื่อได้รับอนุมัติ; ไม่มี mass reassessment และไม่เลือก future criteria ย้อนหลัง
9. ขออนุมัติ Production Activation แยก แล้วจึงเปลี่ยน Live Switch สำหรับ prospective requests พร้อม monitoring FAILED/INSUFFICIENT_DATA/coverage/override
10. หากต้อง rollback ให้ปิด intake V2 แต่เก็บ compatible reader/history และใช้แผนข้อ 4 ไม่ hard delete หรือ replay V2 เป็น V1

**ส่งรายงานนี้เพื่อพิจารณาก่อนอนุมัติ Commit, Push, Production Migration และ Production Activation**
