# รายงานวิเคราะห์ Vessel Risk Parameter 8: ความถี่ในการเข้าเทียบท่าเรือ

**สถานะ: Read-only / เสนอเพื่อพิจารณาอนุมัติ / ยังไม่ใช่เกณฑ์เปิดใช้**

ข้อมูล Local `urans` ณ **2026-12-01T03:23:16+07:00 (Asia/Bangkok, UTC+07:00)**;
Vessel Master ที่ไม่ถูก soft-delete **423 ลำ** รวมเรือที่สถานะใบอนุญาต inactive
เพื่อไม่ทำให้ประชากรศึกษาประวัติหายไปตามสถานะปัจจุบัน

เรียกความถี่ว่า **P8** และระยะห่างว่า **P9** ตามคำขอครั้งนี้เท่านั้น:
[ข้อกำหนดปัจจุบัน](VESSEL_RISK_REQUIREMENTS.md#L20) ยังเรียงสองเรื่องนี้เป็นข้อ 2–3
และระบุว่ายังไม่มีทิศทางความเสี่ยงที่ยืนยัน จึงต้องเป็น N/A
รายงานนี้ไม่แก้หมายเลข ไม่เปลี่ยน Parameters 1–7 ไม่เปลี่ยน Risk Engine, Label Pipeline หรือ ML
ไม่เรียกประเมินหรือบันทึกผลย้อนหลัง และไม่ Commit/Push

## 1. ข้อสรุปสำหรับการพิจารณา

1. แหล่งหลักที่ใกล้เคียง **เข้าเทียบท่าจริง** ที่สุดคือ `pps_port_calls.berth_date`
   ซึ่งนำเข้าจากคอลัมน์ “วันที่เข้าเทียบท่า”; `arep_date` คือ “วันที่ยื่น AREP”
   และ Notification คือใบแจ้ง ไม่ใช่หลักฐานยืนยันว่าเข้าแล้ว ห้ามรวมสองแหล่งแล้วนับเป็นเที่ยวเพิ่ม
2. PPS มี 12,421 Port Calls; จับคู่ปัจจุบันแบบ confidence 100 และ unique target
   เข้า Master ได้ **11,158 แถว** เหลือ 1,263 แถวที่ไม่ผ่าน identity gate
   ชุดนี้เป็น **observed berth-record proxy** ไม่ใช่จำนวนการเข้าท่าที่พิสูจน์ครบทุกเที่ยว
3. ข้อมูล PPS สิ้นสุด **2026-06-30** และถูกนำเข้ากรกฎาคม;
   mapping พร้อมกรกฎาคม และ batch 4 พร้อมสมบูรณ์สิงหาคม
   ทุกแถวในชุด 11,158 แถว **ยังไม่พร้อมในระบบก่อนวันเหตุการณ์ของแถวนั้น**
   จึงห้ามนำผลเชิงพรรณนาข้างล่างไปอ้างเป็น point-in-time backtest
4. `notifications` มีวันออกใบแจ้งสิ้นสุด **2026-05-31** และนำเข้ากรกฎาคม;
   `notification_port.arrival_date` มีประวัติหลักถึงพฤษภาคม และมีเพิ่มเพียง **1 แถวในสิงหาคม**
   ไม่ใช่หลักฐานว่า feed ต่อเนื่องถึงสิงหาคมหรือปัจจุบัน
5. ณ 2026-12-01 ไม่พบแถว PPS หรือแถว arrival ของ URANS ในช่วง 30/60/90 วันล่าสุด
   และไม่มีหลักฐาน completeness/watermark ของ feed:
   **เรือที่ยืนยันว่าพร้อมประเมิน P8 จริงได้ = 0/423 ลำ (0%)**
   ความหมายคือ *ยืนยันความพร้อมไม่ได้* ไม่ใช่เรือทุกลำเข้าเทียบท่าศูนย์ครั้งหรือมีความเสี่ยง LOW
6. ทางเลือกศึกษาต่อคือ **60 วัน + ประวัติก่อนช่วงเป้าหมาย 360 วัน + อย่างน้อย 20 แถวประวัติ**
   เพราะลดความไวต่อหนึ่งเที่ยวเมื่อเทียบกับ 30 วัน และยังมี 6 reference blocks แทน 4 blocks ของ 90 วัน
   แต่ยังพิสูจน์ไม่ได้ว่า “ดีที่สุด” ในการทำนายการกระทำผิด ไม่มีผลตรวจ/labels ใช้ยืนยัน
7. เกณฑ์ตัวเลขที่เสนอในข้อ 9 เป็นเพียง **แถบความผิดปกติสำหรับการวิจัย**
   ไม่ใช่เกณฑ์ลงโทษ/ความเสี่ยงที่ได้รับอนุมัติ ต้องผ่าน availability, identity และ coverage ก่อนเสมอ
   ไม่ได้นำเกณฑ์ของ P7 มาใช้

## 2. แหล่งข้อมูล ความหมาย และความเป็นอิสระจากการรอผลตรวจ

| แหล่ง / ฟิลด์ | ความหมายที่ตรวจพบ | ใช้ศึกษานี้อย่างไร |
| --- | --- | --- |
| `pps_port_calls.berth_date` | วันที่เข้าเทียบท่าตามไฟล์ PPS มีเฉพาะ DATE | แหล่งหลักของ observed actual-entry proxy; ไม่แปลง AREP มาแทน |
| `pps_port_calls.arep_date`, `eta_at` | วันที่ยื่น AREP / กำหนดมาถึง | ตรวจคุณภาพเท่านั้น ไม่ใช่ actual entry |
| `pps_port_calls.departure_date` | วันที่ออกจากท่า | ตรวจลำดับวันและ sensitivity ไม่ใช้แทนวันที่เข้า |
| `notifications.notification_date/time` | วันที่/เวลาออกใบแจ้งเข้าเทียบท่า ตาม UI | แยกเป็น notification-frequency proxy เท่านั้น |
| `notifications.created_at/updated_at` | เวลา row ปัจจุบันถูกสร้าง/แก้ | ใช้เป็น local availability proxy ไม่ถือว่าเป็นเวลา PPS รับข้อมูลจากท่าจริง |
| `notification_port.arrival_date/time` | วันเวลาเข้าท่าในรายการท่าของ Notification | แหล่งเสริมแยกต่างหาก ไม่มี immutable arrival-confirmation flag; หลายท่าต่อใบแจ้งได้ |
| `transhipment_controls.control_date` | วันควบคุมขนถ่าย | ไม่ใช่วันเข้า; ไม่ใช้รอผลของ Notification ปัจจุบัน |
| `pps_vessel_mapping` | จับคู่ source identity กับ Master ปัจจุบัน | confidence=100, ไม่ UNMATCHED, unique target, Master ไม่ถูกลบ |
| `pps_import_batches.completed_at` | เวลาที่ batch ปัจจุบันเสร็จ | ต้องพร้อมก่อนเวลาประเมินจริง ห้ามใช้แค่วันเหตุการณ์ |

หลักฐาน:
[อ่าน AREP](public/pps/batches/process.php#L536),
[อ่าน berth date](public/pps/batches/process.php#L580),
[ชื่อฟิลด์วันออกใบแจ้ง](private/lang/th/notification.php#L106),
[แก้รายการ arrival แยกจากใบแจ้ง](public/inspector/notification_port/edit.php#L136),
[หน้าควบคุมขนถ่ายอ่าน arrival จากรายการท่า](public/transhipment_controls/create.php#L110).
มี Vessel Master version log แต่ไม่ได้ทำให้ PPS rows / mapping / Notification ทุกเวอร์ชัน
กลายเป็น temporal history ที่ใช้ย้อนเวลาได้โดยอัตโนมัติ

การประเมินทันทีเมื่อรับ Notification **เป็นไปได้เชิงหลักการ** โดยตรึง `T=เวลารับจริง`
อ่านเฉพาะประวัติการเข้าท่าที่เกิดแล้วและรู้แล้วก่อน T; ไม่รอ cargo, inspection หรือ unloading ของเที่ยวปัจจุบัน
ไม่เพิ่ม Notification ปัจจุบันเข้า count ของ actual entry และไม่เพิ่ม `+1` ล่วงหน้า
ถ้าประวัติยังไม่พร้อมให้ N/A ทันที ไม่ค้างรอผลตรวจและไม่แทนด้วยศูนย์
ข้อมูลปัจจุบันยังไม่รองรับความพร้อมเชิงปฏิบัติการนี้

## 3. การเชื่อม Master การซ้ำ การยกเลิก และคุณภาพ

| รายการ | ผลจริง / การจัดการ |
| --- | --- |
| PPS ทั้งหมด / strict-mapped ปัจจุบัน | 12,421 / 11,158 แถว; แยก identity ไม่ผ่าน 1,263 แถว |
| Mapping ทั้งหมด | 406 แถว: REGISTRATION_EXACT 100%=274, NAME_EXACT 100%=51, NAME_EXACT 90%=30, UNMATCHED=51 |
| Strict mapping ambiguity / duplicate source identity | 0 กลุ่ม; GROUP BY source name + registration ก่อน join เพื่อไม่คูณแถว |
| Strict mapping อ้าง Master ที่หาย/ถูกลบ | 0 แถว mapping |
| REGISTRATION_EXACT เทียบ Master registry_id ตรงตัว | 274/274 แถว mapping ตรง; ชุดนี้มี PPS 8,747 แถว |
| NAME_EXACT 100% เทียบ Master registry_id | 51/51 ต่างตัวอักษร; ต่างเพียงช่องว่าง/ขีด 3 แถว ที่เหลือต้องทวน alias/prefix/year format ไม่ถือว่า confidence 100 รับรองถูกทั้งหมด |
| ตัวอย่าง registry ที่ไม่ตรง | Master 597: KT/0006/2025 กับ KT/0006/25; Master 834: 101117 กับ ON-101117; ไม่ตัดสินว่าเป็นคนละลำจากข้อความต่างเพียงอย่างเดียว |
| PPS source_key / noti_no ซ้ำ | 0 กลุ่ม / 0 กลุ่ม; source_key ยังไม่ใช่หลักฐาน unique voyage จริงจากภายนอก |
| PPS ชื่อ+ทะเบียน+วันเดียวกัน หลายแถว | 719 กลุ่ม ในข้อมูลดิบ |
| PPS strict Master ลำเดียวกันวันเดียวกัน | 614 กลุ่ม; เกินหนึ่งแถว 621 แถว; สูงสุด 3 แถว/วัน |
| Notification vessel+date+time ซ้ำ | 0 กลุ่ม; วันเดียวกันยังอาจมีหลายใบ ไม่ถือว่าซ้ำโดยอัตโนมัติ |
| Notification orphan Master | 0 แถว |
| Notification สถานะ | ACTIVE 11,584 / COMPLETED 1 / CANCELLED 0 |
| Lifecycle ขัดแย้ง | ID 11585 / Master 921: ACTIVE แต่ cancelled_at=2026-07-31 05:20:44; ตัดออกจาก clean notification proxy |
| Notification วัน/เวลาขาด | ID 11587 / Master 873: วันและเวลา NULL; ตัดออก; ไม่เติม 00:00 หรือวัน created_at |
| Clean notification proxy | 11,583 แถว หลังตัด 2 แถวข้างต้น; ไม่มีการแก้ข้อมูลต้นทาง |
| AREP ขาด / AREP หลังวันเข้า | 82 / 3 แถว; ไม่ใช้ AREP เป็นวันเข้า |
| AREP เท่ากับวันเข้า / ไม่เท่ากันเมื่อมีทั้งคู่ | 11868 / 471 แถว |
| วันออกก่อนวันเข้า | 6 แถวดิบ; 5 แถวอยู่ในชุด strict; ค่าหลักเก็บเป็น descriptive proxy พร้อม flag และทดสอบตัดออกแยกต่างหาก |
| PPS ไม่มีสินค้าในชุด strict | 341 แถว ยังคงนับ observed entry; ไม่ต้องมีสัตว์น้ำหรือผลขนถ่ายก่อน |
| PPS movement_type ไม่ใช่ IMPORT ในชุด strict | 347 แถว ยังคงนับ observed entry; ไม่คัดทิ้งด้วยเงื่อนไข Catch per Voyage |
| PPS noti_no เท่ากับ local Notification ID แบบข้อความ | 0/12,421; ไม่มี foreign key ยืนยันว่าเป็นคีย์ namespace เดียวกัน |

`notification_port` มี **10,910 แถว / 7,505 Notifications / 268 ลำ**
วัน/เวลาเข้าท่าไม่ขาดและ orphan Notification=0 แต่ซ้ำคีย์ลำ+ท่า+วัน+เวลา **224 กลุ่ม**;
มีหลายท่าต่อ Notification จึงไม่สามารถแทน “หนึ่งใบแจ้ง = หนึ่ง actual entry” ได้
ช่วงวันเข้าคือ 2025-01-01–2026-08-13;
การสร้างข้อมูลเริ่ม 2026-07-31 06:23:48 และล่าสุด 2026-08-13 15:25:50
มิถุนายน–กรกฎาคม 2026 ไม่พบแถว และสิงหาคมมี 1 แถว
แถววันสิงหาคมเพียงแถวเดียวไม่ใช่หลักฐานต่อเนื่องของประวัติ
`transhipment_controls` มี 248 แถว / 248 Notifications
วันที่ควบคุม 2025-01-07–2026-05-26 ไม่ได้ให้ประวัติ actual entry ที่ครบกองเรือ

ห้ามนับรวม PPS + Notification + รายการท่าของ URANS เพราะอาจเป็นเหตุการณ์เดียวกันคนละระบบ
ไม่ยุบรายการวันเดียวกันเป็นเที่ยวเดียวทันที เนื่องจาก PPS ไม่มีเวลาที่เข้า
จึงยังแยก multiple legitimate entries กับ duplicated voyage ไม่ได้
มี sensitivity ยุบเป็น vessel-date เพื่อดูผลเท่านั้น ไม่ได้แก้ข้อมูล

การยกเลิก:
[ทางยกเลิก Notification](public/inspector/notification/delete.php#L123)
เปลี่ยน status และ cancelled_at แต่มี
[ทางลบจริงแบบเดิม](public/inspector/notification/delete.php#L169) ด้วย
จึงสรุปไม่ได้ว่า status CANCELLED=0 แปลว่าไม่เคยยกเลิก/ลบ
PPS ไม่มี normalized cancellation status; berth_decision ทั้ง 12,421 แถวเป็นอนุญาตเข้าท่า
แต่การอนุญาตไม่เท่ากับการยืนยันว่าเข้าจริงจากแหล่งอิสระ
[source key](public/pps/batches/process.php#L259) ใช้ NOTI ก่อน PIR ก่อนทะเบียน+วัน+ท่า
และ [การนำเข้าซ้ำ](public/pps/batches/process.php#L1029) แก้แถวเดิม/แทน catch items ได้
จึงไม่ใช่ immutable event ledger

## 4. ความเป็นปัจจุบันและข้อมูลที่มีจริงก่อนเวลาประเมิน

| เรื่อง | ข้อเท็จจริงจาก SQL |
| --- | --- |
| Clock | SQL ใช้ Asia/Bangkok; export ระบุ UTC+07:00 ไม่ใช้ PHP CLI timezone ค่าเริ่มต้น |
| PPS event span | 2025-01-01–2026-06-30 (18 เดือน) |
| PPS rows created | 2026-07-19 06:43:33–2026-07-20 14:18:08 |
| PPS updated หลังสร้าง | 4 แถว |
| Mapping created | 2026-07-21 04:39:00–04:39:01 |
| Mapping verified/updated ล่าสุด | 2026-07-23 05:23:30 |
| Batch 4 completed_at | 2026-08-04 08:26:41; ครอบคลุม current version ของ Port Calls 4 แถว |
| Notification event span | 2025-01-01–2026-05-31 และ NULL 1 แถว |
| Notification created | 2026-07-26 16:25:47–2026-07-31 03:25:26 |
| Notification current version แก้หลังสร้าง | 11,584 แถว จาก 11,585 แถว; ไม่สามารถสมมติว่าค่าแก้แล้วมีอยู่ตอนสร้างใบแจ้ง |
| PPS ที่พร้อมก่อนเวลารับ Notification แรก | 11,154 แถวตาม conservative version-time gate; อีก 4 แถวติด batch 4 |
| PPS ที่มีอยู่ในระบบก่อน event date ของตน | 0/11,158 แถว |

`known_at` สำหรับ PPS proxy คำนวณเป็นค่าสูงสุดของ
`pc.created_at, pc.updated_at, batch.completed_at, mapping.created_at, mapping.updated_at,
mapping.verified_at, master.created_at`
โดยจัดกลุ่ม mapping และใช้เวลาสูงสุดของ strict matches ที่เลือก
ไม่ใช้ `master.updated_at` ทั้งแถวเป็นเวลาเปลี่ยน identity เพราะอาจเป็นเพียง license sync
แต่จึงยังต้องยืนยัน identity version ในการทำ point-in-time จริง
นี่เป็น **conservative current-version availability proxy** ไม่ใช่เวลารับข้อความจากต้นทางที่พิสูจน์ครบ

แยกผลให้ชัด:

- **สถิติเชิงพรรณนาที่ทราบ ณ วัน export**: ใช้ข้อมูลที่รู้ก่อนวัน export เท่านั้น
  แยกเวลาเป้าหมาย/ประวัติ ไม่ใช้ event ในอนาคตของช่วงเป้าหมายในการสร้าง baseline
  แต่มีข้อมูลที่นำเข้าภายหลังช่วงที่กำลังพรรณนา จึงไม่ใช่การจำลองว่าเจ้าหน้าที่รู้อะไรตอนนั้น
- **Point-in-time ณ historical endpoint**: ต้อง `known_at < endpoint` เพิ่มด้วย
  ทั้ง 3,293 คู่ที่ใช้พรรณนาประวัติด้านล่างไม่มี PPS ที่พร้อมในระบบก่อน endpoint นั้น
  จึงมี **0 คู่** ที่ใช้รับรอง operational backtest ได้
- **ทันทีที่รับ Notification จริงในกรกฎาคม**: แม้ PPS ส่วนใหญ่ถูกนำเข้าแล้ว
  หน้าต่างเป้าหมายบางส่วนเลยวันสิ้นสุด PPS และ current version ของใบแจ้งส่วนใหญ่ถูกแก้ภายหลังรับ
  จึงรับรองประวัติครบและ original state ณ เวลารับไม่ได้
- **ปัจจุบัน**: PPS ห่างจากวันวิเคราะห์ 154 วัน
  ไม่มีแถว recent 30/60/90 วัน; `notification_port` ก็ไม่มีแถวหลังสิงหาคม
  ช่วงกันยายน–พฤศจิกายนเป็น UNKNOWN ไม่ใช่ true zero

ไม่พบคอลัมน์ coverage_start/end, complete_through, watermark, feed_status, received_at หรือ ingested_at
จาก metadata query ที่แนบ และไม่พบหลักฐานใน source ที่ตรวจว่ารับรอง feed ครบทุกท่า/ทุกเที่ยว/ทุกช่วงเวลา
import batch COMPLETED หมายถึงประมวลผลไฟล์เสร็จ ไม่ได้แปลว่าข้อมูลธุรกรรมครบทั้งช่วง
การมีรายการอย่างน้อยหนึ่งแถวในแต่ละ block **ยังไม่รับรอง coverage** เช่นกัน

## 5. วิธีนับและนิยามสถิติรายเรือ

### 5.1 ช่วงศึกษา

- หน้าต่าง 12 เดือนปฏิทินปัจจุบันที่จบแล้ว: **2025-12-01 ถึงก่อน 2026-12-01**
  PPS พบ 4,221 แถว ใน 246 ลำ; กรกฎาคม–พฤศจิกายนไม่มี feed
- หน้าต่าง 12 เดือนปฏิทินล่าสุดตามวันเข้า PPS: **2025-07-01 ถึงก่อน 2026-07-01**
  พบ 7,562 แถว ใน 266 ลำ
- Notification proxy 12 เดือนล่าสุดตามวันออกใบแจ้ง: **2025-06-01 ถึงก่อน 2026-06-01**
  พบ 7,757 แถว ใน 291 ลำ
  ไม่ใช้เทียบอัตราเที่ยวกับ PPS เนื่องจากความหมาย ช่วงเวลา และ coverage ต่างกัน

### 5.2 ไม่เติม zero ให้ช่วงที่ไม่พบข้อมูล

ตารางรายเรือครบ 423 ลำอยู่ภาคผนวก A1–A5
ตัวเลขเดือนเป็น **จำนวนแถวที่พบเท่านั้น** ไม่รับรองว่าเท่ากับหรือเป็นขอบเขตต่ำสุดของจำนวนเข้าเทียบท่าจริง
เพราะอาจมีทั้งรายการขาด รายการซ้ำ และข้อมูลผิด;
`U` หมายถึงไม่พบแถว/coverage ไม่ยืนยัน ไม่ใช่เข้าท่าศูนย์ครั้ง
ผลรวมแถวอาจเป็น 0 เพื่อรายงานผล SELECT COUNT เท่านั้น ไม่ส่ง 0 นั้นเข้าสูตร anomaly หรือ risk level

ค่าเฉลี่ย Median Min Max Sample SD และ CV ใน A1–A3 คำนวณเฉพาะ **เดือนที่พบแถว**
โดยระบุจำนวนเดือน M ทุกลำ:
`mean=SUM(c_m)/M`, `SD=sqrt(SUM((c_m-mean)^2)/(M-1))`, `CV=100*SD/mean`
Median เป็นค่ากลางตามปกติ; SD/CV เป็น N/A ถ้า M<2
**ไม่ใช่ค่าเฉลี่ย frequency ครบ 12 เดือน** และอาจ selection-biased สูง
จงใจไม่รายงานค่าเฉลี่ย 12 เดือนที่ต้องถือ U เป็น 0 โดยไม่มีหลักฐาน
ค่าของ 30/60/90 วันก็เป็น observed rows; `0*` หมายถึงไม่พบแถวและ risk=N/A

### 5.3 เปรียบเทียบเฉพาะเรือลำเดิมและแยก reference ออกจาก target

ให้ `S` เป็นวันสิ้นสุดแบบ exclusive ที่เวลา 00:00, `W` เป็น 30/60/90 วัน
เนื่องจาก PPS ไม่มีเวลาที่เข้า ให้ใช้เฉพาะวันก่อน `DATE(T)` เมื่อประเมินจริง
ไม่ตีความรายการวันเดียวกับการประเมินว่าเกิดก่อนเวลารับโดยไม่มี timestamp

```text
Target:    [S-W, S)                 ความยาว W วัน
Reference: [S-W-360, S-W)           ความยาว 360 วันก่อน Target เท่านั้น
K = 360/W                          12 / 6 / 4 blocks ตามลำดับ
mu_v,W = mean(count ของเรือ v ใน K reference blocks)
signed_deviation = 100 * (target_count_v - mu_v,W) / mu_v,W
absolute_deviation = abs(signed_deviation)
```

ไม่ใช้ค่าเฉลี่ยจำนวนเที่ยวของเรือลำอื่น ไม่ใช้ Target สร้าง mu ไม่ใช้รายการตั้งแต่ S เป็นต้นไป
360 วันเป็นประมาณ 12 เดือนที่แบ่ง blocks ยาวเท่ากันได้พอดี ไม่ใช่ 12 เดือนปฏิทิน
ทั้ง Reference+Target ต้องการ span 390/420/450 วัน; **ไม่ใช่ใช้ประวัติรวมเพียง 12 เดือน**
ตารางรายเดือนด้านบนยังใช้ 12 เดือนปฏิทินตรงตามที่ระบุ

ชุดเปรียบเทียบเชิงพรรณนาแบบระวังข้อมูลขาด:
ต้องมี source span ถึง reference start, Target พบอย่างน้อย 1 แถว,
ทุก reference block พบอย่างน้อย 1 แถว และ reference total อย่างน้อย 10 แถว
block ที่ไม่พบแถวเป็น UNKNOWN และไม่สร้าง deviation
เป็นเกณฑ์คัด **เพื่อไม่สมมติ zero** เท่านั้น ไม่ใช่การพิสูจน์ประวัติครบ
จึงเลือกเรือที่เข้าเรื่อย ๆ มากกว่าลำที่ห่าง/ขาดข้อมูล และยังวิเคราะห์ “ลดจนไม่พบรายการเลย” ไม่ได้
ถ้ายืนยัน coverage ได้จริงในอนาคต zero อาจเป็นจำนวนจริง แต่รายงานนี้ยังไม่อนุญาตแทนค่าเช่นนั้น

ประเมิน descriptive checkpoints ทุก 7 วัน ตั้งแต่ 2025-07-02 ถึง 2026-07-01 รวม 53 จุด
แต่ตัดจุดที่ source span ย้อนกลับไม่ครบก่อนคัดเรือ
หน้าต่างเลื่อนซ้อนกัน จึง **ไม่ใช่ 3,293 ตัวอย่างอิสระ**
ไม่มี confidence interval/p-value ที่สมมติ independent samples
reference ของแต่ละจุดอยู่ก่อน target ของจุดนั้น แม้ event เดียวอาจอยู่ในตัวอย่างของคนละจุด

## 6. เปรียบเทียบ 30 / 60 / 90 วัน

| W | Target ล่าสุด | Reference ล่าสุด | K | ลำพรรณนาได้ ≥10 | % ของ 423 | คู่ weekly | ลำ weekly |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 30 | [2026-06-01, 2026-07-01) | [2025-06-06, 2026-06-01) | 12 | 22 | 5.20% | 553 | 39 |
| 60 | [2026-05-02, 2026-07-01) | [2025-05-07, 2026-05-02) | 6 | 50 | 11.82% | 1208 | 113 |
| 90 | [2026-04-02, 2026-07-01) | [2025-04-07, 2026-04-02) | 4 | 73 | 17.26% | 1532 | 150 |

### 6.1 จำนวนประวัติขั้นต่ำ: เทียบทางเลือกจริง ณ endpoint 2026-07-01

| Reference rows ขั้นต่ำ | 30 วัน: ลำ (%) | 60 วัน: ลำ (%) | 90 วัน: ลำ (%) |
| --- | --- | --- | --- |
| 5 | 22 (5.20%) | 50 (11.82%) | 73 (17.26%) |
| 10 | 22 (5.20%) | 50 (11.82%) | 73 (17.26%) |
| 20 | 21 (4.96%) | 48 (11.35%) | 64 (15.13%) |
| 30 | 17 (4.02%) | 32 (7.57%) | 41 (9.69%) |

จำนวนนี้คือผู้ผ่านข้อจำกัด descriptive positive-block เท่านั้น ไม่ใช่ operational-ready
กรณี 5 กับ 10 ได้เท่ากันเป็นคุณสมบัติของข้อมูล/การคัด block ไม่ใช่หลักฐานว่า 5 เพียงพอ
ทุกทางเลือกมี operational-ready ที่ยืนยันได้ปัจจุบัน **0/423 (0%)**

แยกการคัดออกตามลำดับ เพื่อไม่บวกเหตุผลซ้ำ:

| W | Target ไม่พบแถว (UNKNOWN) | มี Target แต่ Reference block ว่าง (UNKNOWN) | ผ่าน descriptive ≥10 |
| --- | --- | --- | --- |
| 30 | 329 | 72 | 22 |
| 60 | 323 | 50 | 50 |
| 90 | 315 | 35 | 73 |

### 6.2 Signed และ absolute deviation: weekly descriptive samples

| W / ชนิด | N คู่ | P50 % | P75 % | P90 % | P95 % | P99 % |
| --- | --- | --- | --- | --- | --- | --- |
| 30 / signed | 553 | -2.04 | 20.00 | 43.40 | 66.67 | 122.22 |
| 30 / absolute | 553 | 20.00 | 36.84 | 61.03 | 76.99 | 122.22 |
| 60 / signed | 1208 | -1.33 | 31.74 | 63.64 | 84.62 | 130.62 |
| 60 / absolute | 1208 | 30.43 | 56.52 | 80.00 | 94.64 | 130.62 |
| 90 / signed | 1532 | -13.51 | 20.93 | 60.00 | 81.82 | 146.15 |
| 90 / absolute | 1532 | 38.46 | 65.52 | 81.82 | 91.09 | 146.15 |

| W | เพิ่มขึ้น | ลดลง | เท่าเดิม |
| --- | --- | --- | --- |
| 30 | 239 | 286 | 28 |
| 60 | 568 | 605 | 35 |
| 90 | 576 | 909 | 47 |

Signed บวก=พบแถวมาถี่ขึ้นกว่าประวัติเรือลำเดิม; ลบ=ห่างลง;
absolute ใช้จับทั้งสองทิศทางแต่ต้องแสดงเครื่องหมายประกอบเสมอ
P99 แปรปรวนจากตัวอย่างน้อย/ซ้อนกันและความละเอียดจำนวนเต็ม ไม่ใช่หลักฐานผิดกฎหมาย
ไม่ใช้ CV ของ signed deviation เพราะค่าเฉลี่ยอาจใกล้ศูนย์หรือติดลบ

### 6.3 ตัดความต่างของประชากร: เฉพาะเรือและ checkpoint เดียวกันที่ผ่านทั้งสาม W

| W | คู่ / ลำ (ชุดเดียวกัน) | Median |Δ| % | P95 |Δ| % | Median reference CV % | Median ผลของเพิ่ม 1 แถว % |
| --- | --- | --- | --- | --- | --- |
| 30 | 333 / 35 | 20.00 | 66.34 | 32.52 | 31.58 |
| 60 | 333 / 35 | 16.67 | 58.82 | 25.95 | 15.79 |
| 90 | 333 / 35 | 16.67 | 59.73 | 20.38 | 10.26 |

ในชุดเดียวกัน 60 วันลดผลจากการเพิ่มหนึ่งแถวจาก 31.58% เหลือ 15.79%
ขณะที่ 90 วันเหลือ 10.26% แต่ reference มีเพียง 4 blocks และตอบสนองต่อการเปลี่ยนใหม่ช้ากว่า
จึงเสนอ 60 วันเป็นจุดเริ่มวิจัย ไม่อ้างว่าหน้าต่างยาวทำให้ false alarm ต่ำกว่าหรือ accuracy ดีกว่า
ค่าของทั้งประชากรในข้อ 6.2 ต่างจาก common cohort มาก แสดงความไวต่อการคัดประชากรอย่างชัดเจน

## 7. ฤดูกาลและ sensitivity ต่อคุณภาพ

มีข้อมูล PPS เพียง 18 เดือน สังเกตเดือนชื่อเดียวกันข้ามปีได้เฉพาะมกราคม–มิถุนายน
เปรียบเทียบเฉพาะเรือลำเดิมที่ทั้งสองเดือนมีแถว
ปรับเป็น observed rows ต่อวันของเดือนก่อนคำนวณ % เปลี่ยน
ไม่เติมเดือนที่หายเป็นศูนย์ ผลนี้เป็น year-on-year contrast ไม่ใช่ seasonal adjustment ที่ยืนยันแล้ว

| เดือน (2025→2026) | เรือที่มีทั้งสองเดือน | Median เปลี่ยน % | P75 % | P95 % |
| --- | --- | --- | --- | --- |
| 1 | 161 | 0.00 | 50.00 | 200.00 |
| 2 | 149 | 0.00 | 50.00 | 160.00 |
| 3 | 159 | 0.00 | 33.33 | 105.00 |
| 4 | 55 | 0.00 | 0.00 | 130.00 |
| 5 | 49 | 0.00 | 100.00 | 165.00 |
| 6 | 45 | 0.00 | 20.00 | 246.67 |

Median ทั้งหกเดือนเท่ากับ 0% ในชุดที่จับคู่ได้ แต่ tail กว้างและจำนวนเรือลดจาก 161 เหลือ 45 ลำ
ไม่อาจสรุปว่าไม่มีฤดูกาล หรือว่าเดือนเมษายนที่รายการลดเป็นพฤติกรรมจริง
อาจมีทั้ง operating season, data omission, coverage และองค์ประกอบเรือที่เปลี่ยน
ต้องมีอย่างน้อยสอง annual cycles ที่รับรอง coverage เพื่อเริ่มแยกฤดูกาลจาก trend;
24 เดือนเป็นความต้องการสังเกตซ้ำ มิใช่ minimum history ที่พิสูจน์แล้วสำหรับเปิดใช้

| ทางเลือกข้อมูล / W | PPS แถวคงเหลือ | ลำ descriptive ล่าสุด | P95 |Δ| % ล่าสุด |
| --- | --- | --- | --- |
| registration_exact_only / 30 | 8747 | 22 | 42.31 |
| registration_exact_only / 60 | 8747 | 47 | 79.39 |
| registration_exact_only / 90 | 8747 | 65 | 86.00 |
| exclude_bad_chronology / 30 | 11153 | 22 | 42.31 |
| exclude_bad_chronology / 60 | 11153 | 50 | 78.77 |
| exclude_bad_chronology / 90 | 11153 | 73 | 86.84 |

| ยุบ vessel-date (sensitivity เท่านั้น) | ลำเดิม/ยุบ | P99 |Δ| เดิม % | P99 |Δ| ยุบ % |
| --- | --- | --- | --- |
| 30 | 22/22 | 55.76 | 46.32 |
| 60 | 50/50 | 111.33 | 111.33 |
| 90 | 73/73 | 102.11 | 102.06 |

การตัดวันออกก่อนวันเข้าเหลือ 11,153 แถวไม่ได้ทำให้รับรองความครบถ้วนได้
การใช้ REGISTRATION_EXACT อย่างเดียวเหลือ 8,747 แถวและลด coverage;
ไม่ใช่การพิสูจน์ว่า NAME_EXACT ทั้งหมดผิด แต่เป็นความไม่แน่นอนของ identity
การยุบวันเดียวกันทำให้ tail บางค่าเปลี่ยน จึงควรมี external voyage/arrival ID และ timestamp
ก่อนเปิดใช้ แทนการตัดซ้ำด้วยวันเพียงอย่างเดียว

## 8. ความซ้ำซ้อนกับ Parameter 9: ความสัมพันธ์เบื้องต้นเท่านั้น

คำนวณ Pearson และ Spearman **แยกภายในเรือลำเดิม** ตลอด checkpoints ไม่เอาจำนวนเที่ยวเฉลี่ยกองเรือมาเป็นฐาน
ใช้เฉพาะลำที่มีอย่างน้อย 6 paired checkpoints; หากตัวแปรคงที่ให้ N/A ไม่แทน correlation ด้วย 0
Spearman ใช้ average ranks สำหรับ ties
สรุป median ของ coefficients รายเรือ ไม่รายงาน pooled raw correlation ข้ามเรือ
จำนวน 6 เป็นข้อจำกัดรายงานเชิงสำรวจ ไม่ใช่หลักฐานเพียงพอสำหรับ statistical inference

แยกระยะห่างสองความหมาย:

- **age**: จำนวนวันจากวันเข้าล่าสุดที่อยู่ก่อน S ถึง S (`S-last_entry`);
  เป็น censored interval ที่ยังไม่จบ ไม่ใช่ช่วงห่างเต็มระหว่างการเข้า 2 ครั้ง
- **gap**: วันเข้าล่าสุดลบวันเข้าก่อนหน้า โดยทั้งคู่ก่อน S;
  เป็น completed inter-entry interval; แถววันเดียวกันให้ gap=0 จึงมี ties/ความไม่แน่นอน

ทั้งคู่ไม่ใช้วันเข้าถัดไปหลัง S; ภาคผนวก A5 แสดง coefficient รายเรือทั้งหมด

| W | ลำ r/rho(age) นิยามได้ | Median Pearson(age) | Median Spearman(age) | ลำ r/rho(gap) | Median Pearson(gap) | Median Spearman(gap) |
| --- | --- | --- | --- | --- | --- | --- |
| 30 | 28 | -0.5058 | -0.4622 | 28 | -0.4076 | -0.3322 |
| 60 | 76 | -0.6348 | -0.5584 | 73 | -0.2010 | -0.1576 |
| 90 | 123 | -0.7136 | -0.6963 | 74 | -0.3018 | -0.2190 |

ความสัมพันธ์เชิงลบกับ age ค่อนข้างชัดในเรือที่วิเคราะห์ได้ เพราะความถี่ต่ำและเวลาตั้งแต่ครั้งก่อนนาน
มีความเกี่ยวข้องเชิงกลไก จึงมีโอกาสนับพฤติกรรมซ้ำ
แต่ completed gap สัมพันธ์อ่อนกว่าและมีบางลำทิศทางตรงข้าม
จึงสรุปไม่ได้ว่าทั้งสอง parameter เหมือนกันทั้งหมดหรือเป็นตัวแทนกันได้สมบูรณ์
โดยเฉพาะ 90 วันมีหลายลำที่ completed gap คงที่จน coefficient นิยามไม่ได้

ข้อจำกัด: sample คัดเรือ active, windows ซ้อน, count เป็นจำนวนเต็ม,
ไม่มี timestamp รายการวันเดียวกัน, ประวัตินำเข้าภายหลัง endpoint และไม่มี coverage guarantee
ไม่ตีความค่าเหล่านี้เป็น causal effect, validation ของ P9 หรือเหตุผลกำหนด cutoff P9

**แนวทางเสนอป้องกัน double counting โดยไม่กำหนด P9**:
ระยะแรกใช้ P8 เป็นสัญญาณหลักและแสดง interval เป็น contextual evidence ไม่บวกคะแนนอัตโนมัติ
หากภายหลังอนุมัติให้ทั้งคู่มีคะแนน ควรพิจารณากลุ่ม “entry-behaviour” เดียวและ cap/max ของกลุ่ม
แทนบวกสองครั้ง ต้องประเมิน incremental information และผ่านอนุมัติต่างหาก
รายงานนี้ไม่ตั้ง LOW/MEDIUM/HIGH ของ P9 ไม่แก้ weight/สูตรของระบบ

## 9. ข้อเสนอ P8 เพื่อพิจารณา — ยังไม่เปิดใช้

### 9.1 หน้าต่าง ประวัติ และ minimum sample

- **เสนอศึกษาต่อ W=60 วัน**, reference ก่อน Target 360 วัน แบ่ง 6 blocks เท่ากัน
  มีข้อมูลอย่างน้อยประมาณ 420 วันรวม Target; ทั้งหมดต้อง known ก่อนเวลารับจริง
- **เสนอขั้นต่ำ 20 actual-entry records ก่อน Target** สำหรับชุดวิจัย
  ใน endpoint ล่าสุด descriptive coverage ลดเพียง 50→48 ลำ (11.35% ของ Master) จากขั้นต่ำ 10
  หากเพิ่มเป็น 30 เหลือ 32 ลำ (7.57%)
  จึงเลือก 20 เป็น trade-off ที่มีตัวเลขรองรับ ไม่ได้พิสูจน์ error rate หรือความเพียงพอทางสถิติ
- ต้องรับรอง reference coverage ทั้ง 360 วันและ target coverage ตลอด 60 วัน
  ไม่ใช้แค่ “ครบ 20 แถว” หรือ “มีอย่างน้อยหนึ่งแถวทุก block” เป็นหลักฐานแทน coverage
  ความเสี่ยงของเรือไม่ต่อเนื่อง/หยุดเดินเรือยังต้องแยกจากข้อมูลไม่มา
- ยังไม่ใช้ seasonal adjustment; หากจะใช้ต้องศึกษาข้อมูลต่อเนื่องหลายรอบปีเพิ่มเติม

### 9.2 สูตรและแถบเชิงสถิติที่เสนอให้ทวน

ใช้ `signed=100*(observed_target/own_reference_mean -1)` และ `A=abs(signed)`
แสดงทิศทางเพิ่ม/ลดและ baseline count ควบคู่ระดับเสมอ
ไม่ใช้ค่าเฉลี่ยจำนวนเที่ยวของกองเรือ ไม่ใช้ threshold ของ P7

ชุด W=60 / reference≥20 มี **1,118 คู่ จาก 101 ลำ**;
P50/P75/P90/P95/P99 ของ A คือ
29.73/56.52/80.59/95.14/134.10%

| แถบเสนอสำหรับวิจัยเท่านั้น | นิยามเชิงตัวเลข (ใช้ค่าจริงไม่ปัดก่อนตัดสิน) |
| --- | --- |
| LOW-anomaly | A ≤ P75 = 56.521739% |
| MEDIUM-anomaly | P75 < A ≤ P95 = 95.139373% |
| HIGH-anomaly | A > P95 |
| N/A | ไม่ผ่าน availability/identity/coverage/history หรือหารด้วย mean=0 ไม่ได้ |

นี่คือ **การเสนอแบ่งชั้นจาก quantiles ที่วัดจริง** ไม่ใช่ความน่าจะเป็นกระทำผิด
การเลือก P75/P95 เป็นทางเลือกเชิงนโยบายให้พิจารณา ไม่ใช่จุดเหมาะที่สุดที่ข้อมูลพิสูจน์แล้ว
เป็นทั้งสองทิศทาง: A สูงจากเพิ่มขึ้นหรือลดลงก็เป็น anomaly แบบเดียวกัน แต่ต้องแสดงเครื่องหมาย
ยังไม่มี independently adjudicated outcomes เพื่อวัด precision, recall, false alarm หรือกำหนด “HIGH-risk”

**ไม่เสนอให้นำตัวเลขนี้ใช้จริงในขณะนี้**:
common cohort ของ 60 วันมี P75 |Δ| เพียง 29.41%
ต่างจาก 56.52% ของชุดคัด≥20 อย่างมาก
สะท้อน selection/operating-pattern sensitivity
จึงยังระบุ production LOW/MEDIUM/HIGH ที่ผ่านข้อกำหนด point-in-time ไม่ได้
ต้องเก็บข้อมูลที่พร้อมทันเวลาและรับรอง coverage แล้วทวน cutoff ใหม่ก่อนอนุมัติ

### 9.3 N/A ต้องแยกเหตุผล ไม่ใช้เป็น LOW/HIGH โดยอัตโนมัติ

1. `IDENTITY_UNRESOLVED`: mapping ไม่ชัด/เปลี่ยน alias/มีหลาย target/ไม่มี Master
2. `SOURCE_NOT_AVAILABLE_AT_T`: source, mapping, current version หรือ batch พร้อมตั้งแต่ T เป็นต้นไป
3. `COVERAGE_UNKNOWN` / `FEED_STALE`: ยืนยันไม่ได้ว่าข้อมูลช่วง Target หรือ Reference ครบ
4. `INSUFFICIENT_HISTORY`: history ต่ำกว่า minimum หรือ span ย้อนกลับไม่ครบ
5. `ZERO_REFERENCE_MEAN`: หากยืนยัน true-zero reference ได้ในอนาคต ก็ยังหารเปอร์เซ็นต์ไม่ได้;
   ต้องออกแบบ first-entry/new-activity แยก ไม่บวก pseudocount หรือให้ HIGH เอง
6. `CHRONOLOGY_OR_DUPLICATE_UNRESOLVED`: ลำดับวันขัดแย้งหรืออาจเป็น voyage ซ้ำที่ยังแก้ไม่ได้
7. `NON_OPERATING_STATUS_UNKNOWN`: แยกหยุดกิจการ/หยุดฤดูจากความถี่ต่ำไม่ได้

ปัจจุบันควรเป็น **N/A ทั้ง 423 ลำในฐานะ P8 ที่ต้องมี coverage ยืนยัน**
ไม่ใช่ยกเลิก Vessel Risk ทั้งระบบ และไม่เปลี่ยน Parameters 1–7

### 9.4 ความพร้อมและเงื่อนไขก่อนพัฒนา

ต้องมี arrival feed ที่ต่อเนื่อง, external stable event ID, timestamp เหตุการณ์/เวลารับ,
cancellation/amendment lifecycle, mapping effective history และ completeness watermark ที่ตรวจสอบได้
แล้วทำ point-in-time shadow study โดยไม่เพิ่มเที่ยวปัจจุบัน ไม่รอผลตรวจปัจจุบัน
ทดสอบ alias/การซ้ำ/true-zero/หยุดกิจการ/ฤดูกาล และความซ้ำซ้อนกับ interval
จึงค่อยเสนออนุมัติสูตร ระดับ weight และกติกา P9 อีกครั้ง
**การจัดทำรายงานไม่ใช่การอนุมัติให้แก้หรือเปิดใช้ระบบ**

## 10. Source Code ปัจจุบัน: จุดที่ต้องแยกจากข้อเสนอ

- [HistoricalVesselFeatureService.php](private/classes/HistoricalVesselFeatureService.php#L250)
  เลือก Notification เก่าด้วย event datetime และ exclude ID ปัจจุบัน
  แต่ SQL นี้ไม่คัด cancellation และไม่ตรวจ created/updated availability
- [PPS history SQL](private/classes/HistoricalVesselFeatureService.php#L323)
  ใช้ `COALESCE(arep_date, berth_date, unloading_start_date, unloading_end_date)`
  ซึ่งให้ AREP มาก่อน actual berth; ไม่มี availability/coverage gate
  และแปลง count ว่างเป็น integer 0
  จึงไม่ใช่การคำนวณ P8 ตามนิยามวิจัยครั้งนี้
- [NotificationFeatureBuilder.php](private/classes/NotificationFeatureBuilder.php#L294)
  route entry_count_7d/30d/90d และ days_since_previous_entry ไปยัง historical resolver
  การพบ feature เหล่านี้ไม่ได้ยืนยันว่าเป็น actual-arrival event stream ที่พร้อมใช้งาน ณ T
- [ข้อกำหนด Vessel Risk](VESSEL_RISK_REQUIREMENTS.md#L66)
  ระบุ frequency/interval ยังไม่มีทิศทางที่ยืนยัน และให้ N/A
  รายงานนี้เป็นการเตรียมข้อมูลเพื่อขอพิจารณา ไม่เปลี่ยนเงื่อนไขเดิมหรือ Published Model Contract

ข้อสังเกตเหล่านี้เป็น read-only findings ไม่มีการแก้โค้ด/สูตร/โมเดลให้การวิเคราะห์ “ผ่าน”

## 11. SQL ที่ใช้และหลักฐานทำซ้ำ

ใช้ PDO ตรงจาก CLI กับ Local `urans` ไม่โหลด bootstrap/session, ไม่เรียก registry constructor,
ไม่เปิดหน้าเว็บและไม่เรียก Risk Engine/ML
เริ่มด้วย `SET TRANSACTION READ ONLY; START TRANSACTION;` และจบ `ROLLBACK;`
คำสั่งอ่านตารางคือ SELECT / metadata SELECT / CHECKSUM TABLE เท่านั้น
แต่ละ validation SELECT จำกัดเวลา 60 วินาทีด้วย `SET STATEMENT max_statement_time=60 FOR ...`
พบการตรวจแบบ join ราย block ที่ช้า จึงเปลี่ยนเป็น aggregate ก่อน join ในสคริปต์วิเคราะห์ภายนอก
ไม่สร้าง index/temp table ถาวร ไม่ปรับ config และไม่แก้ระบบเพื่อให้ query ผ่าน

SQL ให้ 0 observed rows ด้วย COUNT/COALESCE ได้ แต่ชั้นวิเคราะห์จะติด UNKNOWN
ไม่ส่งศูนย์เข้าค่า reference/risk โดยไม่มี coverage
SQL สรุปเดือนใช้เฉพาะกลุ่มเดือนที่มีแถวตรงกับนิยาม M ในข้อ 5

### 11.1 ชุด PPS และ unique mapping ที่ export จริง

```sql
SELECT pc.id,pc.import_batch_id,pc.vessel_name,pc.vessel_registration_no,
       pc.arep_date,pc.berth_date,pc.departure_date,pc.noti_no,pc.pir_no,
       pc.berth_decision,pc.has_cargo,pc.will_unload,pc.movement_type,
       pc.source_key,pc.created_at,pc.updated_at,
       b.status batch_status,b.completed_at batch_completed_at,
       m.vessel_id,m.target_count,m.mapping_rows,m.mapping_known_at,
       v.created_at master_created_at,v.deleted_at master_deleted_at
FROM pps_port_calls pc
LEFT JOIN pps_import_batches b ON b.id=pc.import_batch_id
LEFT JOIN (
 SELECT source_vessel_name,COALESCE(source_registration_no,'') source_registration_no,
        COUNT(*) mapping_rows,
        COUNT(DISTINCT CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) target_count,
        MIN(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) vessel_id,
        MAX(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED'
          THEN GREATEST(created_at,COALESCE(updated_at,created_at),COALESCE(verified_at,created_at)) END) mapping_known_at
 FROM pps_vessel_mapping
 GROUP BY source_vessel_name,COALESCE(source_registration_no,'')
) m ON m.source_vessel_name=pc.vessel_name
 AND m.source_registration_no=COALESCE(pc.vessel_registration_no,'')
LEFT JOIN vessel_master v ON v.id=m.vessel_id
ORDER BY pc.id;
```

SELECT ประกอบที่ export ใช้:

```sql
SELECT id,vessel_name,is_active,data_status,deleted_at,created_at,updated_at
FROM vessel_master ORDER BY id;
SELECT id,vessel_master_id,vessel_name,registry_no,notification_date,notification_time,
       activity_type,notification_status,cancelled_at,created_at,updated_at
FROM notifications ORDER BY id;
SELECT match_method,confidence_score,COUNT(*) n,COUNT(DISTINCT vessel_id) vessels
FROM pps_vessel_mapping GROUP BY match_method,confidence_score;
SELECT id,status,total_rows,port_call_count,created_at,completed_at
FROM pps_import_batches ORDER BY id;
```

### 11.2 Quality audit SELECTs จาก export

**source_key_duplicates**

```sql
SELECT source_key,COUNT(*) n FROM pps_port_calls WHERE source_key IS NOT NULL GROUP BY source_key HAVING COUNT(*)>1;
```

**mapping_duplicates**

```sql
SELECT source_vessel_name,COALESCE(source_registration_no,'') registration,COUNT(*) n,COUNT(DISTINCT vessel_id) targets FROM pps_vessel_mapping WHERE confidence_score=100 AND vessel_id IS NOT NULL AND COALESCE(match_method,'')<>'UNMATCHED' GROUP BY source_vessel_name,registration HAVING COUNT(*)>1;
```

**notification_duplicates**

```sql
SELECT vessel_master_id,notification_date,notification_time,COUNT(*) n FROM notifications WHERE notification_date IS NOT NULL AND notification_status<>'CANCELLED' GROUP BY vessel_master_id,notification_date,notification_time HAVING COUNT(*)>1;
```

**source_crosswalk**

```sql
SELECT COUNT(*) pps_with_noti,SUM(n.id IS NOT NULL) exact_noti_equals_local_id FROM pps_port_calls pc LEFT JOIN notifications n ON BINARY pc.noti_no=BINARY CAST(n.id AS CHAR) WHERE pc.noti_no IS NOT NULL;
```

**master_orphan_notifications**

```sql
SELECT COUNT(*) n FROM notifications n LEFT JOIN vessel_master v ON v.id=n.vessel_master_id WHERE v.id IS NULL;
```

### 11.3 Independent SQL validation และ source audit (คำสั่งที่สำเร็จ)

**schema_relevant**

```sql
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('transhipment_controls','notification_port','pps_port_calls','pps_import_batches','vessel_version_log','vessel_master','notifications','pps_vessel_mapping') ORDER BY TABLE_NAME,ORDINAL_POSITION;
```

**coverage_columns**

```sql
SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND (COLUMN_NAME REGEXP 'watermark|complete_through|coverage_start|coverage_end|feed_status|received_at|ingested_at');
```

**clock_and_versions**

```sql
SELECT MIN(notification_date) first_event,MAX(notification_date) last_event,MIN(created_at) first_created,MAX(created_at) last_created,SUM(updated_at>created_at) modified_later,SUM(notification_date IS NULL) missing_date FROM notifications;
```

**notification_conflicts**

```sql
SELECT id,vessel_master_id,notification_status,notification_date,cancelled_at FROM notifications WHERE notification_status<>'CANCELLED' AND cancelled_at IS NOT NULL;
```

**urans_port_quality**

```sql
SELECT COUNT(*) rows_n,COUNT(DISTINCT np.notification_id) notification_n,COUNT(DISTINCT n.vessel_master_id) vessel_n,SUM(np.arrival_date IS NULL) missing_arrival_date,SUM(np.arrival_time IS NULL) missing_arrival_time,MIN(np.arrival_date) first_arrival,MAX(np.arrival_date) last_arrival,MIN(np.created_at) first_created,MAX(np.created_at) last_created,SUM(n.id IS NULL) orphan_notification,SUM(n.notification_status='CANCELLED' OR n.cancelled_at IS NOT NULL) cancelled_or_conflict,SUM(np.arrival_date>np.unloading_date) arrival_after_unloading FROM notification_port np LEFT JOIN notifications n ON n.id=np.notification_id;
```

**urans_port_duplicate_groups**

```sql
SELECT n.vessel_master_id,np.port_id,np.arrival_date,np.arrival_time,COUNT(*) n FROM notification_port np JOIN notifications n ON n.id=np.notification_id WHERE np.arrival_date IS NOT NULL GROUP BY n.vessel_master_id,np.port_id,np.arrival_date,np.arrival_time HAVING COUNT(*)>1;
```

**control_summary**

```sql
SELECT COUNT(*) rows_n,MIN(control_date) first_control,MAX(control_date) last_control,COUNT(DISTINCT notification_id) notification_n FROM transhipment_controls;
```

**master_mapping_literal_quality**

```sql
SELECT m.match_method,COUNT(*) mapping_n,COUNT(DISTINCT m.vessel_id) vessels,SUM(v.id IS NULL OR v.deleted_at IS NOT NULL) invalid_master,SUM(NULLIF(TRIM(m.source_registration_no),'') IS NULL) missing_source_registry,SUM(NULLIF(TRIM(v.registry_id),'') IS NULL) missing_master_registry,SUM(NULLIF(TRIM(m.source_registration_no),'') IS NOT NULL AND NULLIF(TRIM(v.registry_id),'') IS NOT NULL AND BINARY TRIM(m.source_registration_no)<>BINARY TRIM(v.registry_id)) literal_registry_disagreements FROM pps_vessel_mapping m LEFT JOIN vessel_master v ON v.id=m.vessel_id WHERE m.confidence_score=100 AND m.vessel_id IS NOT NULL AND COALESCE(m.match_method,'')<>'UNMATCHED' GROUP BY m.match_method;
```

**name_mapping_registry_examples**

```sql
SELECT m.vessel_id,m.source_registration_no,v.registry_id FROM pps_vessel_mapping m JOIN vessel_master v ON v.id=m.vessel_id WHERE m.confidence_score=100 AND m.match_method='NAME_EXACT' ORDER BY m.mapping_id LIMIT 5;
```

**name_mapping_registry_punctuation**

```sql
SELECT COUNT(*) n,SUM(BINARY REPLACE(REPLACE(TRIM(m.source_registration_no),'-',''),' ','')=BINARY REPLACE(REPLACE(TRIM(v.registry_id),'-',''),' ','')) punctuation_only_match FROM pps_vessel_mapping m JOIN vessel_master v ON v.id=m.vessel_id WHERE m.confidence_score=100 AND m.match_method='NAME_EXACT';
```

**urans_port_monthly_totals**

```sql
SELECT DATE_FORMAT(arrival_date,'%Y-%m') month_key,COUNT(*) n,COUNT(DISTINCT notification_id) notification_n FROM notification_port GROUP BY month_key ORDER BY month_key;
```

**pps_monthly**

```sql
WITH base AS (SELECT pc.id,pc.import_batch_id,pc.vessel_name,pc.vessel_registration_no,
       pc.arep_date,pc.berth_date,pc.departure_date,pc.noti_no,pc.pir_no,
       pc.berth_decision,pc.has_cargo,pc.will_unload,pc.movement_type,
       pc.source_key,pc.created_at,pc.updated_at,
       b.status batch_status,b.completed_at batch_completed_at,
       m.vessel_id,m.target_count,m.mapping_rows,m.mapping_known_at,
       v.created_at master_created_at,v.deleted_at master_deleted_at
FROM pps_port_calls pc
LEFT JOIN pps_import_batches b ON b.id=pc.import_batch_id
LEFT JOIN (
 SELECT source_vessel_name,COALESCE(source_registration_no,'') source_registration_no,
        COUNT(*) mapping_rows,
        COUNT(DISTINCT CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) target_count,
        MIN(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) vessel_id,
        MAX(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED'
          THEN GREATEST(created_at,COALESCE(updated_at,created_at),COALESCE(verified_at,created_at)) END) mapping_known_at
 FROM pps_vessel_mapping
 GROUP BY source_vessel_name,COALESCE(source_registration_no,'')
) m ON m.source_vessel_name=pc.vessel_name
 AND m.source_registration_no=COALESCE(pc.vessel_registration_no,'')
LEFT JOIN vessel_master v ON v.id=m.vessel_id
), eligible AS (
 SELECT *,GREATEST(created_at,COALESCE(updated_at,created_at),batch_completed_at,mapping_known_at,master_created_at) known_at
 FROM base WHERE target_count=1 AND vessel_id IS NOT NULL AND master_created_at IS NOT NULL
 AND master_deleted_at IS NULL AND batch_status='COMPLETED' AND batch_completed_at IS NOT NULL
 AND berth_date IS NOT NULL
 AND GREATEST(created_at,COALESCE(updated_at,created_at),batch_completed_at,mapping_known_at,master_created_at)<'2026-12-01 03:23:16'
) SELECT vessel_id,DATE_FORMAT(berth_date,'%Y-%m') month_key,COUNT(*) n FROM eligible WHERE berth_date<'2026-12-01' GROUP BY vessel_id,month_key ORDER BY vessel_id,month_key;
```

**notification_monthly**

```sql
SELECT n.vessel_master_id vessel_id,DATE_FORMAT(n.notification_date,'%Y-%m') month_key,COUNT(*) n FROM notifications n JOIN vessel_master v ON v.id=n.vessel_master_id WHERE v.deleted_at IS NULL AND n.notification_status<>'CANCELLED' AND n.cancelled_at IS NULL AND n.notification_date IS NOT NULL AND n.notification_time IS NOT NULL AND GREATEST(n.created_at,COALESCE(n.updated_at,n.created_at),v.created_at)<'2026-12-01 03:23:16' AND n.notification_date<'2026-12-01' GROUP BY vessel_id,month_key ORDER BY vessel_id,month_key;
```

**strict_endpoint_availability**

```sql
WITH base AS (SELECT pc.id,pc.import_batch_id,pc.vessel_name,pc.vessel_registration_no,
       pc.arep_date,pc.berth_date,pc.departure_date,pc.noti_no,pc.pir_no,
       pc.berth_decision,pc.has_cargo,pc.will_unload,pc.movement_type,
       pc.source_key,pc.created_at,pc.updated_at,
       b.status batch_status,b.completed_at batch_completed_at,
       m.vessel_id,m.target_count,m.mapping_rows,m.mapping_known_at,
       v.created_at master_created_at,v.deleted_at master_deleted_at
FROM pps_port_calls pc
LEFT JOIN pps_import_batches b ON b.id=pc.import_batch_id
LEFT JOIN (
 SELECT source_vessel_name,COALESCE(source_registration_no,'') source_registration_no,
        COUNT(*) mapping_rows,
        COUNT(DISTINCT CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) target_count,
        MIN(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) vessel_id,
        MAX(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED'
          THEN GREATEST(created_at,COALESCE(updated_at,created_at),COALESCE(verified_at,created_at)) END) mapping_known_at
 FROM pps_vessel_mapping
 GROUP BY source_vessel_name,COALESCE(source_registration_no,'')
) m ON m.source_vessel_name=pc.vessel_name
 AND m.source_registration_no=COALESCE(pc.vessel_registration_no,'')
LEFT JOIN vessel_master v ON v.id=m.vessel_id
), eligible AS (
 SELECT *,GREATEST(created_at,COALESCE(updated_at,created_at),batch_completed_at,mapping_known_at,master_created_at) known_at
 FROM base WHERE target_count=1 AND vessel_id IS NOT NULL AND master_created_at IS NOT NULL
 AND master_deleted_at IS NULL AND batch_status='COMPLETED' AND batch_completed_at IS NOT NULL
 AND berth_date IS NOT NULL
 AND GREATEST(created_at,COALESCE(updated_at,created_at),batch_completed_at,mapping_known_at,master_created_at)<'2026-12-01 03:23:16'
) SELECT COUNT(*) historical_rows,SUM(known_at<TIMESTAMP(berth_date)) known_before_event,SUM(berth_date>='2026-09-02') recent_90d_observed,SUM(known_at<'2026-07-26 16:25:47') known_before_first_notification_receipt FROM eligible;
```

**name_only_pps_ids**

```sql
SELECT pc.id FROM pps_port_calls pc JOIN pps_vessel_mapping m ON m.source_vessel_name=pc.vessel_name AND COALESCE(m.source_registration_no,'')=COALESCE(pc.vessel_registration_no,'') WHERE m.confidence_score=100 AND m.match_method='NAME_EXACT' ORDER BY pc.id;
```

**stats_current**

```sql
WITH base AS (SELECT pc.id,pc.import_batch_id,pc.vessel_name,pc.vessel_registration_no,
       pc.arep_date,pc.berth_date,pc.departure_date,pc.noti_no,pc.pir_no,
       pc.berth_decision,pc.has_cargo,pc.will_unload,pc.movement_type,
       pc.source_key,pc.created_at,pc.updated_at,
       b.status batch_status,b.completed_at batch_completed_at,
       m.vessel_id,m.target_count,m.mapping_rows,m.mapping_known_at,
       v.created_at master_created_at,v.deleted_at master_deleted_at
FROM pps_port_calls pc
LEFT JOIN pps_import_batches b ON b.id=pc.import_batch_id
LEFT JOIN (
 SELECT source_vessel_name,COALESCE(source_registration_no,'') source_registration_no,
        COUNT(*) mapping_rows,
        COUNT(DISTINCT CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) target_count,
        MIN(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) vessel_id,
        MAX(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED'
          THEN GREATEST(created_at,COALESCE(updated_at,created_at),COALESCE(verified_at,created_at)) END) mapping_known_at
 FROM pps_vessel_mapping
 GROUP BY source_vessel_name,COALESCE(source_registration_no,'')
) m ON m.source_vessel_name=pc.vessel_name
 AND m.source_registration_no=COALESCE(pc.vessel_registration_no,'')
LEFT JOIN vessel_master v ON v.id=m.vessel_id
), eligible AS (
 SELECT *,GREATEST(created_at,COALESCE(updated_at,created_at),batch_completed_at,mapping_known_at,master_created_at) known_at
 FROM base WHERE target_count=1 AND vessel_id IS NOT NULL AND master_created_at IS NOT NULL
 AND master_deleted_at IS NULL AND batch_status='COMPLETED' AND batch_completed_at IS NOT NULL
 AND berth_date IS NOT NULL
 AND GREATEST(created_at,COALESCE(updated_at,created_at),batch_completed_at,mapping_known_at,master_created_at)<'2026-12-01 03:23:16'
), monthly AS (
      SELECT vessel_id,DATE_FORMAT(berth_date,'%Y-%m') month_key,COUNT(*) n FROM eligible
      WHERE berth_date>='2025-12-01' AND berth_date<'2026-12-01' GROUP BY vessel_id,month_key
    ), medians AS (
      SELECT *,PERCENTILE_CONT(0.5) WITHIN GROUP (ORDER BY n) OVER (PARTITION BY vessel_id) median_n FROM monthly
    ) SELECT vessel_id,COUNT(*) months_with_rows,SUM(n) total_observed,AVG(n) mean_n,MAX(median_n) median_n,
      MIN(n) min_n,MAX(n) max_n,STDDEV_SAMP(n) sd_n
      FROM medians GROUP BY vessel_id ORDER BY vessel_id;
```

**stats_latest**

```sql
WITH base AS (SELECT pc.id,pc.import_batch_id,pc.vessel_name,pc.vessel_registration_no,
       pc.arep_date,pc.berth_date,pc.departure_date,pc.noti_no,pc.pir_no,
       pc.berth_decision,pc.has_cargo,pc.will_unload,pc.movement_type,
       pc.source_key,pc.created_at,pc.updated_at,
       b.status batch_status,b.completed_at batch_completed_at,
       m.vessel_id,m.target_count,m.mapping_rows,m.mapping_known_at,
       v.created_at master_created_at,v.deleted_at master_deleted_at
FROM pps_port_calls pc
LEFT JOIN pps_import_batches b ON b.id=pc.import_batch_id
LEFT JOIN (
 SELECT source_vessel_name,COALESCE(source_registration_no,'') source_registration_no,
        COUNT(*) mapping_rows,
        COUNT(DISTINCT CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) target_count,
        MIN(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) vessel_id,
        MAX(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED'
          THEN GREATEST(created_at,COALESCE(updated_at,created_at),COALESCE(verified_at,created_at)) END) mapping_known_at
 FROM pps_vessel_mapping
 GROUP BY source_vessel_name,COALESCE(source_registration_no,'')
) m ON m.source_vessel_name=pc.vessel_name
 AND m.source_registration_no=COALESCE(pc.vessel_registration_no,'')
LEFT JOIN vessel_master v ON v.id=m.vessel_id
), eligible AS (
 SELECT *,GREATEST(created_at,COALESCE(updated_at,created_at),batch_completed_at,mapping_known_at,master_created_at) known_at
 FROM base WHERE target_count=1 AND vessel_id IS NOT NULL AND master_created_at IS NOT NULL
 AND master_deleted_at IS NULL AND batch_status='COMPLETED' AND batch_completed_at IS NOT NULL
 AND berth_date IS NOT NULL
 AND GREATEST(created_at,COALESCE(updated_at,created_at),batch_completed_at,mapping_known_at,master_created_at)<'2026-12-01 03:23:16'
), monthly AS (
      SELECT vessel_id,DATE_FORMAT(berth_date,'%Y-%m') month_key,COUNT(*) n FROM eligible
      WHERE berth_date>='2025-07-01' AND berth_date<'2026-07-01' GROUP BY vessel_id,month_key
    ), medians AS (
      SELECT *,PERCENTILE_CONT(0.5) WITHIN GROUP (ORDER BY n) OVER (PARTITION BY vessel_id) median_n FROM monthly
    ) SELECT vessel_id,COUNT(*) months_with_rows,SUM(n) total_observed,AVG(n) mean_n,MAX(median_n) median_n,
      MIN(n) min_n,MAX(n) max_n,STDDEV_SAMP(n) sd_n
      FROM medians GROUP BY vessel_id ORDER BY vessel_id;
```

**latest_blocks**

```sql
WITH RECURSIVE seq AS (
 SELECT 0 i UNION ALL SELECT i+1 FROM seq WHERE i<11
), base AS (SELECT pc.id,pc.import_batch_id,pc.vessel_name,pc.vessel_registration_no,
       pc.arep_date,pc.berth_date,pc.departure_date,pc.noti_no,pc.pir_no,
       pc.berth_decision,pc.has_cargo,pc.will_unload,pc.movement_type,
       pc.source_key,pc.created_at,pc.updated_at,
       b.status batch_status,b.completed_at batch_completed_at,
       m.vessel_id,m.target_count,m.mapping_rows,m.mapping_known_at,
       v.created_at master_created_at,v.deleted_at master_deleted_at
FROM pps_port_calls pc
LEFT JOIN pps_import_batches b ON b.id=pc.import_batch_id
LEFT JOIN (
 SELECT source_vessel_name,COALESCE(source_registration_no,'') source_registration_no,
        COUNT(*) mapping_rows,
        COUNT(DISTINCT CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) target_count,
        MIN(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) vessel_id,
        MAX(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED'
          THEN GREATEST(created_at,COALESCE(updated_at,created_at),COALESCE(verified_at,created_at)) END) mapping_known_at
 FROM pps_vessel_mapping
 GROUP BY source_vessel_name,COALESCE(source_registration_no,'')
) m ON m.source_vessel_name=pc.vessel_name
 AND m.source_registration_no=COALESCE(pc.vessel_registration_no,'')
LEFT JOIN vessel_master v ON v.id=m.vessel_id
), eligible AS (
 SELECT *,GREATEST(created_at,COALESCE(updated_at,created_at),batch_completed_at,mapping_known_at,master_created_at) known_at
 FROM base WHERE target_count=1 AND vessel_id IS NOT NULL AND master_created_at IS NOT NULL
 AND master_deleted_at IS NULL AND batch_status='COMPLETED' AND batch_completed_at IS NOT NULL
 AND berth_date IS NOT NULL
 AND GREATEST(created_at,COALESCE(updated_at,created_at),batch_completed_at,mapping_known_at,master_created_at)<'2026-12-01 03:23:16'
), alternatives AS (SELECT 30 w,12 k UNION ALL SELECT 60,6 UNION ALL SELECT 90,4),
aggregated AS (
 SELECT e.vessel_id,a.w,FLOOR(DATEDIFF(e.berth_date,DATE_SUB('2026-07-01',INTERVAL (360+a.w) DAY))/a.w) i,COUNT(*) n
 FROM eligible e CROSS JOIN alternatives a
 WHERE e.berth_date>=DATE_SUB('2026-07-01',INTERVAL (360+a.w) DAY)
 AND e.berth_date<DATE_SUB('2026-07-01',INTERVAL a.w DAY) GROUP BY e.vessel_id,a.w,i
)
SELECT v.id vessel_id,a.w,s.i,COALESCE(g.n,0) n
FROM vessel_master v CROSS JOIN alternatives a JOIN seq s ON s.i<a.k
LEFT JOIN aggregated g ON g.vessel_id=v.id AND g.w=a.w AND g.i=s.i
WHERE v.deleted_at IS NULL ORDER BY v.id,a.w,s.i;
```

**latest_target_counts**

```sql
WITH base AS (SELECT pc.id,pc.import_batch_id,pc.vessel_name,pc.vessel_registration_no,
       pc.arep_date,pc.berth_date,pc.departure_date,pc.noti_no,pc.pir_no,
       pc.berth_decision,pc.has_cargo,pc.will_unload,pc.movement_type,
       pc.source_key,pc.created_at,pc.updated_at,
       b.status batch_status,b.completed_at batch_completed_at,
       m.vessel_id,m.target_count,m.mapping_rows,m.mapping_known_at,
       v.created_at master_created_at,v.deleted_at master_deleted_at
FROM pps_port_calls pc
LEFT JOIN pps_import_batches b ON b.id=pc.import_batch_id
LEFT JOIN (
 SELECT source_vessel_name,COALESCE(source_registration_no,'') source_registration_no,
        COUNT(*) mapping_rows,
        COUNT(DISTINCT CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) target_count,
        MIN(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED' THEN vessel_id END) vessel_id,
        MAX(CASE WHEN confidence_score=100 AND vessel_id IS NOT NULL
          AND COALESCE(match_method,'')<>'UNMATCHED'
          THEN GREATEST(created_at,COALESCE(updated_at,created_at),COALESCE(verified_at,created_at)) END) mapping_known_at
 FROM pps_vessel_mapping
 GROUP BY source_vessel_name,COALESCE(source_registration_no,'')
) m ON m.source_vessel_name=pc.vessel_name
 AND m.source_registration_no=COALESCE(pc.vessel_registration_no,'')
LEFT JOIN vessel_master v ON v.id=m.vessel_id
), eligible AS (
 SELECT *,GREATEST(created_at,COALESCE(updated_at,created_at),batch_completed_at,mapping_known_at,master_created_at) known_at
 FROM base WHERE target_count=1 AND vessel_id IS NOT NULL AND master_created_at IS NOT NULL
 AND master_deleted_at IS NULL AND batch_status='COMPLETED' AND batch_completed_at IS NOT NULL
 AND berth_date IS NOT NULL
 AND GREATEST(created_at,COALESCE(updated_at,created_at),batch_completed_at,mapping_known_at,master_created_at)<'2026-12-01 03:23:16'
), alternatives AS (SELECT 30 w UNION ALL SELECT 60 UNION ALL SELECT 90),
aggregated AS (
 SELECT e.vessel_id,a.w,COUNT(*) n FROM eligible e CROSS JOIN alternatives a
 WHERE e.berth_date>=DATE_SUB('2026-07-01',INTERVAL a.w DAY) AND e.berth_date<'2026-07-01'
 GROUP BY e.vessel_id,a.w
)
SELECT v.id vessel_id,a.w,COALESCE(g.n,0) n FROM vessel_master v CROSS JOIN alternatives a
LEFT JOIN aggregated g ON g.vessel_id=v.id AND g.w=a.w WHERE v.deleted_at IS NULL ORDER BY v.id,a.w;
```

Median SQL ใช้ `PERCENTILE_CONT(0.5)`; SD ใช้ `STDDEV_SAMP`
เทียบ Python ภายใน precision ของผล MariaDB ที่ปัด 4 ตำแหน่ง (absolute tolerance 0.000051)
percentiles ของ deviation ใช้ linear interpolation `(N-1)*p`;
ตรวจทวนด้วย `statistics.quantiles(method='inclusive')` คนละเส้นทาง
Correlation ตรวจทวนด้วยสูตร cross-products และ Spearman ranks จาก cumulative frequencies
ไม่ใช้ ML library หรือ model inference

## 12. การตรวจสอบความถูกต้องและขอบเขตการยืนยันไม่เปลี่ยนข้อมูล

| รายการตรวจ | ผล |
| --- | --- |
| Monthly count cells เทียบ SQL | 15228 |
| กลุ่มสถิติรายเดือน mean/median/min/max/SD เทียบ SQL | 512 |
| Reference block counts เทียบ SQL | 9306 |
| Target counts 423×3 เทียบ SQL | 1269 |
| Weekly contrast / nonoverlap / known-at boundary | 3293 |
| Pearson/Spearman coefficients ตรวจด้วยอีกสูตร | 920 |
| ไฟล์ source / ข้อกำหนด / รายงาน Catch เดิม SHA256 ไม่เปลี่ยน | 318 |
| ML model/metadata ที่ active SHA256 ไม่เปลี่ยน | 2 |

**COUNT และ CHECKSUM TABLE ก่อน–หลังตรงกันครบ 49 base tables;
ไม่พบตารางเปลี่ยนแปลง** รวม Notifications, PPS, Vessel Risk snapshots/status, Label/ML tables และ audit log
จุดตรวจหลังวิเคราะห์: **2026-12-01T03:54:08+07:00**; baseline อยู่ใน export **2026-12-01T03:23:16+07:00**
เปรียบเทียบรายชื่อตารางด้วย ไม่ใช่ตรวจเฉพาะจำนวนเรือ
ยืนยันได้ว่าการวิเคราะห์นี้ไม่ส่ง DML/DDL และไม่พบความเปลี่ยนแปลงของ persistent table state ระหว่างจุดตรวจ
ไม่อ้างว่า checksum เป็นหลักฐานทางนิติวิทยาศาสตร์ว่าผู้ใช้อื่นไม่เคยเขียนแล้วคืนค่าในระหว่างนั้น
สภาพแวดล้อมอาจมีผู้ใช้ร่วมกัน

ไม่แตะ dirty worktree เดิมและรายงาน Catch เดิม; เพิ่มเฉพาะรายงานที่ร้องขอใน workspace
สคริปต์ extraction/analysis/validation และหลักฐาน JSON เก็บใน session files นอก source ของระบบ
ไม่มี Commit/Push

Reproducibility bundle ใน session files:
`frequency_extract.php`, `frequency_analyze.py`, `frequency_sql_validate.php`,
`frequency_validate.py`, `frequency_report.py`,
`frequency_source_data.json`, `frequency_analysis_results.json`,
`frequency_weekly_rows.json`, `frequency_sql_validation.json`,
`frequency_validation_results.json`, `frequency_database_verification.json`
ไม่บรรจุ credentials หรือข้อมูลเจ้าของเรือ/บุคคลในรายงาน

| หลักฐาน | SHA256 |
| --- | --- |
| frequency_source_data.json | 5e4179a493313f4ef233500ed6d41ba42e6358d16f771a892ac6ff31654c210b |
| frequency_analysis_results.json | 15248cd8a35a80211f17712ec588337ae11e4d8bef8ad2c28ab3deb71599a20d |
| frequency_weekly_rows.json | bacc2eb0c6bc2efc269586a765a4e032fb7e23b369e3ac1aa4128f0aa9ff21c3 |
| frequency_sql_validation.json | 87a8f0a53eb0c87a8949adead8e9a11a6a5e4d273b95fcce6ce0e97b0ab44d8f |

## ภาคผนวก: วิธีอ่านสถิติรายเรือครบทุกลำ

- ทุกตารางมี Master ID ไม่ซ้ำครบ 423 ลำ รวมลำที่ไม่พบข้อมูล
- ตัวเลขเป็น observed rows ไม่ใช่ certified true arrivals; `U` = เดือนที่ไม่พบแถว/ไม่ยืนยัน coverage
- Monthly vector เรียงตามเดือนที่กำกับ ไม่แทรกเดือนที่ไม่ได้ระบุ; รวม=แถวที่พบ
- Mean/Median/Min/Max/SD/CV คำนวณจาก M เดือนที่มีแถวเท่านั้น; ไม่เติม U เป็น 0
- C30/C60/C90 คือ observed counts ก่อน endpoint ของตาราง; `0*` = query ไม่พบแถว แต่ frequency/risk ยัง N/A
- ชื่อเรือใช้ Master ปัจจุบัน ไม่ใช่ประวัติชื่อ ณ วันเกิดเหตุ

## A1. PPS 12 เดือนปฏิทินปัจจุบัน

เดือนเรียง: **2025-12 / 2026-01 / 02 / 03 / 04 / 05 / 06 / 07 / 08 / 09 / 10 / 11**; endpoint exclusive **2026-12-01**

| ID | เรือ | Monthly observed vector | รวมแถว | M | Mean | Median | Min | Max | Sample SD | CV % | C30/60/90 observed |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 517 | AUNG KO PHYO | 13/U/U/U/U/U/U/U/U/U/U/U | 13 | 1 | 13.00 | 13.00 | 13.00 | 13.00 | — | — | 0*/0*/0* |
| 518 | NGAR JAPAN-45 | 3/3/3/2/U/U/4/U/U/U/U/U | 15 | 5 | 3.00 | 3.00 | 2.00 | 4.00 | 0.71 | 23.57 | 0*/0*/0* |
| 519 | ZIN MAR SOE-999 | 3/6/4/5/U/U/U/U/U/U/U/U | 18 | 4 | 4.50 | 4.50 | 3.00 | 6.00 | 1.29 | 28.69 | 0*/0*/0* |
| 520 | YOON LA PYAE LIN-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 521 | PHOO PHOO-3 | 5/5/4/5/1/6/5/U/U/U/U/U | 31 | 7 | 4.43 | 5.00 | 1.00 | 6.00 | 1.62 | 36.54 | 0*/0*/0* |
| 522 | AUNG SOE MIN | 3/3/3/3/U/U/U/U/U/U/U/U | 12 | 4 | 3.00 | 3.00 | 3.00 | 3.00 | 0.00 | 0.00 | 0*/0*/0* |
| 523 | SHWE MOE-99 | 1/3/1/2/3/2/2/U/U/U/U/U | 14 | 7 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 524 | TIN TUN AUNG | 3/2/U/U/U/U/U/U/U/U/U/U | 5 | 2 | 2.50 | 2.50 | 2.00 | 3.00 | 0.71 | 28.28 | 0*/0*/0* |
| 525 | TAING HTET KYAW-7 | 3/5/3/3/U/U/1/U/U/U/U/U | 15 | 5 | 3.00 | 3.00 | 1.00 | 5.00 | 1.41 | 47.14 | 0*/0*/0* |
| 526 | MIN PYI KYAW-9 | 3/3/5/4/U/U/5/U/U/U/U/U | 20 | 5 | 4.00 | 4.00 | 3.00 | 5.00 | 1.00 | 25.00 | 0*/0*/0* |
| 527 | PYI PHYO TUN-33 | 2/U/U/U/U/U/U/U/U/U/U/U | 2 | 1 | 2.00 | 2.00 | 2.00 | 2.00 | — | — | 0*/0*/0* |
| 528 | SOE SOE LIN LIN-1 | 1/4/3/3/2/U/U/U/U/U/U/U | 13 | 5 | 2.60 | 3.00 | 1.00 | 4.00 | 1.14 | 43.85 | 0*/0*/0* |
| 529 | CHIT THA MEE-27 | 17/5/U/U/1/1/1/U/U/U/U/U | 25 | 5 | 5.00 | 1.00 | 1.00 | 17.00 | 6.93 | 138.56 | 0*/0*/0* |
| 530 | NGWE YA HMONE-7 | 3/5/2/3/U/U/U/U/U/U/U/U | 13 | 4 | 3.25 | 3.00 | 2.00 | 5.00 | 1.26 | 38.72 | 0*/0*/0* |
| 531 | AUNG MYINT TAR-9 | 4/3/3/3/U/U/U/U/U/U/U/U | 13 | 4 | 3.25 | 3.00 | 3.00 | 4.00 | 0.50 | 15.38 | 0*/0*/0* |
| 532 | DANA HLAING-17 | 5/5/6/7/U/U/7/U/U/U/U/U | 30 | 5 | 6.00 | 6.00 | 5.00 | 7.00 | 1.00 | 16.67 | 0*/0*/0* |
| 533 | PHYO PHYO KYAW | 2/3/2/2/2/2/2/U/U/U/U/U | 15 | 7 | 2.14 | 2.00 | 2.00 | 3.00 | 0.38 | 17.64 | 0*/0*/0* |
| 534 | MYAT THU AUNG-15 | 4/4/4/5/U/U/3/U/U/U/U/U | 20 | 5 | 4.00 | 4.00 | 3.00 | 5.00 | 0.71 | 17.68 | 0*/0*/0* |
| 535 | PHYO THET AUNG | 4/3/4/4/U/U/1/U/U/U/U/U | 16 | 5 | 3.20 | 4.00 | 1.00 | 4.00 | 1.30 | 40.75 | 0*/0*/0* |
| 536 | HTOO HTOO | 4/3/4/4/3/3/4/U/U/U/U/U | 25 | 7 | 3.57 | 4.00 | 3.00 | 4.00 | 0.53 | 14.97 | 0*/0*/0* |
| 537 | GON YAUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 538 | TINE HTET KYAW-27 | 2/3/3/2/2/3/1/U/U/U/U/U | 16 | 7 | 2.29 | 2.00 | 1.00 | 3.00 | 0.76 | 33.07 | 0*/0*/0* |
| 539 | AUNG TA KHON-777 | 2/3/2/2/U/1/2/U/U/U/U/U | 12 | 6 | 2.00 | 2.00 | 1.00 | 3.00 | 0.63 | 31.62 | 0*/0*/0* |
| 540 | THOON SHWE SIN | 4/4/3/3/U/U/U/U/U/U/U/U | 14 | 4 | 3.50 | 3.50 | 3.00 | 4.00 | 0.58 | 16.50 | 0*/0*/0* |
| 541 | DHANA THARYI-1 | 5/2/U/U/U/U/U/U/U/U/U/U | 7 | 2 | 3.50 | 3.50 | 2.00 | 5.00 | 2.12 | 60.61 | 0*/0*/0* |
| 542 | HSU WAI PHYO-108 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 543 | SOE PYI SONE-7 | 2/3/2/2/2/2/2/U/U/U/U/U | 15 | 7 | 2.14 | 2.00 | 2.00 | 3.00 | 0.38 | 17.64 | 0*/0*/0* |
| 544 | JUE JUE SAN-9 | 4/3/4/3/3/5/4/U/U/U/U/U | 26 | 7 | 3.71 | 4.00 | 3.00 | 5.00 | 0.76 | 20.35 | 0*/0*/0* |
| 545 | NYEIN CHAN AUNG-11 | 2/3/3/2/3/1/U/U/U/U/U/U | 14 | 6 | 2.33 | 2.50 | 1.00 | 3.00 | 0.82 | 34.99 | 0*/0*/0* |
| 546 | NYEIN CHAN AUNG-5 | 3/3/2/4/2/3/4/U/U/U/U/U | 21 | 7 | 3.00 | 3.00 | 2.00 | 4.00 | 0.82 | 27.22 | 0*/0*/0* |
| 547 | DANA HLAING-44 | 5/4/6/5/1/6/7/U/U/U/U/U | 34 | 7 | 4.86 | 5.00 | 1.00 | 7.00 | 1.95 | 40.18 | 0*/0*/0* |
| 548 | MYINT MYAT THU-99 | 4/4/3/4/U/U/1/U/U/U/U/U | 16 | 5 | 3.20 | 4.00 | 1.00 | 4.00 | 1.30 | 40.75 | 0*/0*/0* |
| 549 | PAW MYAR | 55/60/54/1/U/U/U/U/U/U/U/U | 170 | 4 | 42.50 | 54.50 | 1.00 | 60.00 | 27.79 | 65.39 | 0*/0*/0* |
| 550 | NYEIN CHAN AUNG-3 | 4/4/4/3/3/4/2/U/U/U/U/U | 24 | 7 | 3.43 | 4.00 | 2.00 | 4.00 | 0.79 | 22.95 | 0*/0*/0* |
| 551 | SHIN SHIN | 1/1/U/U/U/U/U/U/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 552 | MON MYAT AUNG-1 | 7/4/4/4/U/U/U/U/U/U/U/U | 19 | 4 | 4.75 | 4.00 | 4.00 | 7.00 | 1.50 | 31.58 | 0*/0*/0* |
| 553 | AUNG MYINT NAING | 17/13/15/16/12/18/13/U/U/U/U/U | 104 | 7 | 14.86 | 15.00 | 12.00 | 18.00 | 2.27 | 15.26 | 0*/0*/0* |
| 554 | NAING LINN AUNG | 4/3/2/2/U/3/1/U/U/U/U/U | 15 | 6 | 2.50 | 2.50 | 1.00 | 4.00 | 1.05 | 41.95 | 0*/0*/0* |
| 555 | HTET HTET WIN | 2/1/U/U/U/U/U/U/U/U/U/U | 3 | 2 | 1.50 | 1.50 | 1.00 | 2.00 | 0.71 | 47.14 | 0*/0*/0* |
| 556 | THEIN THAN PHYO-5 | 29/8/U/U/U/U/U/U/U/U/U/U | 37 | 2 | 18.50 | 18.50 | 8.00 | 29.00 | 14.85 | 80.27 | 0*/0*/0* |
| 557 | ZIN MAR SOE-1 | 6/5/2/4/U/U/U/U/U/U/U/U | 17 | 4 | 4.25 | 4.50 | 2.00 | 6.00 | 1.71 | 40.18 | 0*/0*/0* |
| 558 | MYAT MOE | 4/U/U/U/U/U/U/U/U/U/U/U | 4 | 1 | 4.00 | 4.00 | 4.00 | 4.00 | — | — | 0*/0*/0* |
| 559 | YADANAR TUN-555 | 4/4/4/2/1/U/U/U/U/U/U/U | 15 | 5 | 3.00 | 4.00 | 1.00 | 4.00 | 1.41 | 47.14 | 0*/0*/0* |
| 560 | ZIN MAR SOE-5 | 3/3/2/2/U/U/U/U/U/U/U/U | 10 | 4 | 2.50 | 2.50 | 2.00 | 3.00 | 0.58 | 23.09 | 0*/0*/0* |
| 561 | TOE TOE AUNG-27 | 2/3/2/1/U/U/2/U/U/U/U/U | 10 | 5 | 2.00 | 2.00 | 1.00 | 3.00 | 0.71 | 35.36 | 0*/0*/0* |
| 562 | NGWE KAN MAW-9 | 2/1/2/3/U/U/U/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 563 | MA SHWE OO-99 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 564 | AUNG THEIN TOE-25 | 2/1/2/2/U/U/U/U/U/U/U/U | 7 | 4 | 1.75 | 2.00 | 1.00 | 2.00 | 0.50 | 28.57 | 0*/0*/0* |
| 565 | TOE TET AUNG-63 | 2/2/5/5/6/5/5/U/U/U/U/U | 30 | 7 | 4.29 | 5.00 | 2.00 | 6.00 | 1.60 | 37.42 | 0*/0*/0* |
| 566 | WINE NAY-7 | 15/14/14/1/U/10/10/U/U/U/U/U | 64 | 6 | 10.67 | 12.00 | 1.00 | 15.00 | 5.20 | 48.77 | 0*/0*/0* |
| 567 | THEIN THAN YU | 3/2/U/2/U/U/U/U/U/U/U/U | 7 | 3 | 2.33 | 2.00 | 2.00 | 3.00 | 0.58 | 24.74 | 0*/0*/0* |
| 568 | ENGIN PHYU-11 | 5/3/2/1/U/U/U/U/U/U/U/U | 11 | 4 | 2.75 | 2.50 | 1.00 | 5.00 | 1.71 | 62.10 | 0*/0*/0* |
| 569 | SHWE NADI-117 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 570 | MA SHWE OO-777 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 571 | PYI PHYO TUN-3 | U/2/2/1/U/U/U/U/U/U/U/U | 5 | 3 | 1.67 | 2.00 | 1.00 | 2.00 | 0.58 | 34.64 | 0*/0*/0* |
| 572 | KAY TI-75 | 24/4/2/3/1/U/U/U/U/U/U/U | 34 | 5 | 6.80 | 3.00 | 1.00 | 24.00 | 9.68 | 142.35 | 0*/0*/0* |
| 573 | SHWE MOE-2 | 2/U/2/1/U/1/1/U/U/U/U/U | 7 | 5 | 1.40 | 1.00 | 1.00 | 2.00 | 0.55 | 39.12 | 0*/0*/0* |
| 574 | KO KO HTWE | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 575 | SHWE YI-82 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 576 | KAUNG PYI-2 | 7/U/U/U/U/U/U/U/U/U/U/U | 7 | 1 | 7.00 | 7.00 | 7.00 | 7.00 | — | — | 0*/0*/0* |
| 577 | KYAW BO HEIN | 3/4/4/5/2/4/2/U/U/U/U/U | 24 | 7 | 3.43 | 4.00 | 2.00 | 5.00 | 1.13 | 33.07 | 0*/0*/0* |
| 578 | PHOO PHOO | 24/11/12/1/U/U/U/U/U/U/U/U | 48 | 4 | 12.00 | 11.50 | 1.00 | 24.00 | 9.42 | 78.47 | 0*/0*/0* |
| 579 | MIBA MYINTTAR-777 | 25/20/17/2/U/6/2/U/U/U/U/U | 72 | 6 | 12.00 | 11.50 | 2.00 | 25.00 | 9.94 | 82.83 | 0*/0*/0* |
| 580 | CHIT PHYO AUNG-9 | 20/16/5/1/U/U/U/U/U/U/U/U | 42 | 4 | 10.50 | 10.50 | 1.00 | 20.00 | 8.96 | 85.36 | 0*/0*/0* |
| 581 | YATANARLIN | 29/22/20/1/1/U/U/U/U/U/U/U | 73 | 5 | 14.60 | 20.00 | 1.00 | 29.00 | 12.86 | 88.06 | 0*/0*/0* |
| 582 | NAING NAING-2 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 583 | SOE THI HA-999 | 2/2/2/6/3/4/3/U/U/U/U/U | 22 | 7 | 3.14 | 3.00 | 2.00 | 6.00 | 1.46 | 46.58 | 0*/0*/0* |
| 584 | AHR MAN PYAE-3 | 2/3/3/5/3/4/4/U/U/U/U/U | 24 | 7 | 3.43 | 3.00 | 2.00 | 5.00 | 0.98 | 28.46 | 0*/0*/0* |
| 585 | SOE THI HA-9 | 2/4/3/4/4/2/3/U/U/U/U/U | 22 | 7 | 3.14 | 3.00 | 2.00 | 4.00 | 0.90 | 28.63 | 0*/0*/0* |
| 586 | SOE THI HA-5 | 3/4/3/4/2/3/3/U/U/U/U/U | 22 | 7 | 3.14 | 3.00 | 2.00 | 4.00 | 0.69 | 21.96 | 0*/0*/0* |
| 587 | YAN LIN KYAW-11 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 588 | NGWE LA YAUNG | 3/4/2/3/U/U/U/U/U/U/U/U | 12 | 4 | 3.00 | 3.00 | 2.00 | 4.00 | 0.82 | 27.22 | 0*/0*/0* |
| 589 | KAUNG SAN-1 | 35/42/35/14/10/27/10/U/U/U/U/U | 173 | 7 | 24.71 | 27.00 | 10.00 | 42.00 | 13.31 | 53.87 | 0*/0*/0* |
| 590 | JUE JUE SAN-15 | 4/4/3/4/3/U/U/U/U/U/U/U | 18 | 5 | 3.60 | 4.00 | 3.00 | 4.00 | 0.55 | 15.21 | 0*/0*/0* |
| 591 | JUE JUE SAN-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 592 | WINE NAY-333 | U/1/6/U/U/11/10/U/U/U/U/U | 28 | 4 | 7.00 | 8.00 | 1.00 | 11.00 | 4.55 | 64.94 | 0*/0*/0* |
| 593 | THIDAR AUNG-3 | 2/3/2/2/2/3/2/U/U/U/U/U | 16 | 7 | 2.29 | 2.00 | 2.00 | 3.00 | 0.49 | 21.35 | 0*/0*/0* |
| 594 | PYAE PHYO HLAING-7 | 6/4/4/3/U/U/U/U/U/U/U/U | 17 | 4 | 4.25 | 4.00 | 3.00 | 6.00 | 1.26 | 29.61 | 0*/0*/0* |
| 595 | PYAE PHYO MAUNG-41 | 2/3/4/6/2/2/3/U/U/U/U/U | 22 | 7 | 3.14 | 3.00 | 2.00 | 6.00 | 1.46 | 46.58 | 0*/0*/0* |
| 596 | AUNG SU PAING | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 597 | AI AI | 8/32/18/2/U/U/U/U/U/U/U/U | 60 | 4 | 15.00 | 13.00 | 2.00 | 32.00 | 13.11 | 87.43 | 0*/0*/0* |
| 598 | PYAE HEIN HTET-9 | 4/2/1/3/U/4/3/U/U/U/U/U | 17 | 6 | 2.83 | 3.00 | 1.00 | 4.00 | 1.17 | 41.26 | 0*/0*/0* |
| 599 | SOE THIDAR-3 | 4/3/2/U/U/U/U/U/U/U/U/U | 9 | 3 | 3.00 | 3.00 | 2.00 | 4.00 | 1.00 | 33.33 | 0*/0*/0* |
| 600 | WIN YADANAR-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 601 | KAUNG PYI SONE-77 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 602 | NGWE TOE PWAR-7 | 4/4/4/4/5/3/2/U/U/U/U/U | 26 | 7 | 3.71 | 4.00 | 2.00 | 5.00 | 0.95 | 25.61 | 0*/0*/0* |
| 603 | MOE KAUNG | U/5/U/U/U/U/U/U/U/U/U/U | 5 | 1 | 5.00 | 5.00 | 5.00 | 5.00 | — | — | 0*/0*/0* |
| 604 | TOE TAT AUNG-18 | 4/5/4/5/3/4/4/U/U/U/U/U | 29 | 7 | 4.14 | 4.00 | 3.00 | 5.00 | 0.69 | 16.66 | 0*/0*/0* |
| 605 | HEIN | 4/3/5/4/U/U/U/U/U/U/U/U | 16 | 4 | 4.00 | 4.00 | 3.00 | 5.00 | 0.82 | 20.41 | 0*/0*/0* |
| 606 | DANA HLAING-77 | 5/5/4/6/1/7/6/U/U/U/U/U | 34 | 7 | 4.86 | 5.00 | 1.00 | 7.00 | 1.95 | 40.18 | 0*/0*/0* |
| 607 | SHAUNG SAN TUN-1 | 7/5/5/7/5/7/2/U/U/U/U/U | 38 | 7 | 5.43 | 5.00 | 2.00 | 7.00 | 1.81 | 33.39 | 0*/0*/0* |
| 608 | HSU WAI PHYO-99 | 2/2/1/2/3/2/U/U/U/U/U/U | 12 | 6 | 2.00 | 2.00 | 1.00 | 3.00 | 0.63 | 31.62 | 0*/0*/0* |
| 609 | YADANAR TUN-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 610 | HSU WAI PHYO-63 | 1/2/1/2/2/2/U/U/U/U/U/U | 10 | 6 | 1.67 | 2.00 | 1.00 | 2.00 | 0.52 | 30.98 | 0*/0*/0* |
| 611 | SU WAI PHYO-27 | 1/2/1/1/3/2/U/U/U/U/U/U | 10 | 6 | 1.67 | 1.50 | 1.00 | 3.00 | 0.82 | 48.99 | 0*/0*/0* |
| 612 | AUNG PYAE SAN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 613 | DANA AHR MAN-3 | 3/2/2/1/U/U/U/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 614 | YADANAR AYE | U/1/U/U/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 615 | PHYO HTET ZAW-1 | 3/3/2/2/1/U/U/U/U/U/U/U | 11 | 5 | 2.20 | 2.00 | 1.00 | 3.00 | 0.84 | 38.03 | 0*/0*/0* |
| 616 | SHWE YATI LIN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 617 | TUN LIN YAUNG-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 618 | NGWE LIN YAUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 619 | NGWE LIN YAUNG-1 | 1/2/2/2/U/U/U/U/U/U/U/U | 7 | 4 | 1.75 | 2.00 | 1.00 | 2.00 | 0.50 | 28.57 | 0*/0*/0* |
| 620 | AUNG THEIN TOE-3 | U/2/1/3/U/U/U/U/U/U/U/U | 6 | 3 | 2.00 | 2.00 | 1.00 | 3.00 | 1.00 | 50.00 | 0*/0*/0* |
| 621 | SHWE TOE TOE-333 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 622 | YADANAR SOE-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 623 | TET LAN-61 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 624 | AUNG MYAT TUN-27 | 2/3/3/4/4/5/3/U/U/U/U/U | 24 | 7 | 3.43 | 3.00 | 2.00 | 5.00 | 0.98 | 28.46 | 0*/0*/0* |
| 625 | PYI PHYO TUN-37 | 2/1/2/1/U/U/U/U/U/U/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/0* |
| 626 | YADANAR TOE TET WIN | 7/6/4/6/6/6/5/U/U/U/U/U | 40 | 7 | 5.71 | 6.00 | 4.00 | 7.00 | 0.95 | 16.65 | 0*/0*/0* |
| 627 | PYI PHYO TUN-35 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 628 | NGWE ZIN YAW-2 | 2/1/1/2/1/U/U/U/U/U/U/U | 7 | 5 | 1.40 | 1.00 | 1.00 | 2.00 | 0.55 | 39.12 | 0*/0*/0* |
| 629 | SHWE HEIN SAN | 2/4/2/1/1/1/1/U/U/U/U/U | 12 | 7 | 1.71 | 1.00 | 1.00 | 4.00 | 1.11 | 64.91 | 0*/0*/0* |
| 630 | AUNG PYI SONE-45 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 631 | AUNG TOE MYAT-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 632 | AUNG MYAT TUN-1 | 3/3/4/2/3/3/3/U/U/U/U/U | 21 | 7 | 3.00 | 3.00 | 2.00 | 4.00 | 0.58 | 19.25 | 0*/0*/0* |
| 633 | THAN HTAY AUNG-567 | 3/3/3/4/3/3/2/U/U/U/U/U | 21 | 7 | 3.00 | 3.00 | 2.00 | 4.00 | 0.58 | 19.25 | 0*/0*/0* |
| 634 | SHWE MINE TWAY | 2/1/2/2/4/2/U/U/U/U/U/U | 13 | 6 | 2.17 | 2.00 | 1.00 | 4.00 | 0.98 | 45.38 | 0*/0*/0* |
| 635 | PYAE PHYO MAUNG-54 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 636 | ZIN MIN THANT - 9 | U/3/2/2/1/2/2/U/U/U/U/U | 12 | 6 | 2.00 | 2.00 | 1.00 | 3.00 | 0.63 | 31.62 | 0*/0*/0* |
| 637 | TOE TET KYAW-99 | 4/4/3/3/U/U/U/U/U/U/U/U | 14 | 4 | 3.50 | 3.50 | 3.00 | 4.00 | 0.58 | 16.50 | 0*/0*/0* |
| 638 | AUNG SU PAING-7 | 3/1/2/2/U/2/2/U/U/U/U/U | 12 | 6 | 2.00 | 2.00 | 1.00 | 3.00 | 0.63 | 31.62 | 0*/0*/0* |
| 639 | YA MIN THU | U/6/6/7/U/U/U/U/U/U/U/U | 19 | 3 | 6.33 | 6.00 | 6.00 | 7.00 | 0.58 | 9.12 | 0*/0*/0* |
| 640 | DANA HLAING-22 | 1/2/2/U/U/U/8/U/U/U/U/U | 13 | 4 | 3.25 | 2.00 | 1.00 | 8.00 | 3.20 | 98.51 | 0*/0*/0* |
| 641 | KAN KAUNG | 3/4/4/3/U/U/U/U/U/U/U/U | 14 | 4 | 3.50 | 3.50 | 3.00 | 4.00 | 0.58 | 16.50 | 0*/0*/0* |
| 642 | YAN KYAW AUNG-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 643 | PYI YADANAR KYAW | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 644 | MOE MOE AUNG-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 645 | SHWE MINGALA-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 646 | SOE HLAING MOE-7 | 1/2/1/U/U/U/U/U/U/U/U/U | 4 | 3 | 1.33 | 1.00 | 1.00 | 2.00 | 0.58 | 43.30 | 0*/0*/0* |
| 647 | PYI PHYO AUNG-7 | 2/3/2/2/U/U/U/U/U/U/U/U | 9 | 4 | 2.25 | 2.00 | 2.00 | 3.00 | 0.50 | 22.22 | 0*/0*/0* |
| 648 | SHWE YI-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 649 | YADANAR WIN-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 650 | SOE THI HA | 3/1/3/5/2/2/4/U/U/U/U/U | 20 | 7 | 2.86 | 3.00 | 1.00 | 5.00 | 1.35 | 47.08 | 0*/0*/0* |
| 651 | PYAE PHYO MAUNG-555 | 2/U/U/U/U/U/U/U/U/U/U/U | 2 | 1 | 2.00 | 2.00 | 2.00 | 2.00 | — | — | 0*/0*/0* |
| 652 | SOE THIDAR | 3/4/4/3/U/3/4/U/U/U/U/U | 21 | 6 | 3.50 | 3.50 | 3.00 | 4.00 | 0.55 | 15.65 | 0*/0*/0* |
| 653 | MYAT MYAT AUNG-50 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 654 | TOE TAT AUNG-3 | 2/2/1/1/1/1/1/U/U/U/U/U | 9 | 7 | 1.29 | 1.00 | 1.00 | 2.00 | 0.49 | 37.95 | 0*/0*/0* |
| 655 | HSU YADANAR LIN | 3/10/7/U/U/U/U/U/U/U/U/U | 20 | 3 | 6.67 | 7.00 | 3.00 | 10.00 | 3.51 | 52.68 | 0*/0*/0* |
| 656 | PYAE PHYO MAUNG-14 | 2/5/3/5/3/2/3/U/U/U/U/U | 23 | 7 | 3.29 | 3.00 | 2.00 | 5.00 | 1.25 | 38.15 | 0*/0*/0* |
| 657 | THAN HTAY AUNG-360 | 2/4/4/5/2/2/4/U/U/U/U/U | 23 | 7 | 3.29 | 4.00 | 2.00 | 5.00 | 1.25 | 38.15 | 0*/0*/0* |
| 658 | MFV.AUNG LWIN LWIN ZAW-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 659 | FV.PHYO MYAT CHAN THAR | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 660 | FV. AUNG SEIN LWIN-555 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 661 | FV.MOE MOE LWIN-36 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 662 | FV. MYO THU HTIKE-45 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 663 | FV. HEIN LIN PAING | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 664 | FV. KHINE TUN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 665 | FV. SEIN PWAR AUNG-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 666 | FV. LIN PHYO AUNG-9 | 1/3/3/3/U/U/U/U/U/U/U/U | 10 | 4 | 2.50 | 3.00 | 1.00 | 3.00 | 1.00 | 40.00 | 0*/0*/0* |
| 667 | FV. LIN THIDAR AUNG-1 | U/U/U/1/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 668 | FV. LIN SANDAR AUNG-56 | 1/1/U/2/U/U/U/U/U/U/U/U | 4 | 3 | 1.33 | 1.00 | 1.00 | 2.00 | 0.58 | 43.30 | 0*/0*/0* |
| 669 | FV. KYAW KHINE TOE-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 670 | FV. KYAW KHINE TOE-37 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 671 | FV. THU KHA MAUNG-12 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 672 | FV. TOE LWIN LWIN ZAW | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 673 | FV. TOE TOE LWIN-34 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 674 | FV. TOE TOE LWIN-59 | U/1/U/U/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 675 | FV. TOE TOE LWIN-99 | 1/U/U/U/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 676 | FV.SEIN PHYO AUNG-11 | 2/1/2/2/1/U/1/U/U/U/U/U | 9 | 6 | 1.50 | 1.50 | 1.00 | 2.00 | 0.55 | 36.51 | 0*/0*/0* |
| 677 | FV. YADANAR HTAY-11 | 1/1/1/2/U/U/U/U/U/U/U/U | 5 | 4 | 1.25 | 1.00 | 1.00 | 2.00 | 0.50 | 40.00 | 0*/0*/0* |
| 678 | YADANAR HTAY-45 | U/2/3/2/U/U/U/U/U/U/U/U | 7 | 3 | 2.33 | 2.00 | 2.00 | 3.00 | 0.58 | 24.74 | 0*/0*/0* |
| 679 | FV. HTOO HTET AUNG-81 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 680 | FV. AUNG THANT ZIN-216 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 681 | FV. AUNG THANT ZIN-225 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 682 | FV. AUNG THANT ZIN-243 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 683 | FV. AUNG THANT ZIN-333 | 4/3/2/5/U/U/U/U/U/U/U/U | 14 | 4 | 3.50 | 3.50 | 2.00 | 5.00 | 1.29 | 36.89 | 0*/0*/0* |
| 684 | FV. AUNG THANT ZIN-252 | 2/1/U/U/U/U/U/U/U/U/U/U | 3 | 2 | 1.50 | 1.50 | 1.00 | 2.00 | 0.71 | 47.14 | 0*/0*/0* |
| 685 | FV.SHWE ZIN YAW-108 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 686 | FV.SHWE ZIN YAW-207 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 687 | FV. MYAT PHYO AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 688 | FV. PHYO PWINT AUNG-555 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 689 | MFV. KHINE MYAT WIN | U/1/U/1/U/U/U/U/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 690 | FV. MYA SEIN AUNG-15 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 691 | FV. LINN MYAT KYAW-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 692 | FV. MYA SEIN AUNG-808 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 693 | FV. HTOO HTET AUNG-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 694 | FV. HTOO HTET AUNG -27 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 695 | FV. HTOO HTET AUNG-99 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 696 | FV. AUNG ZAY YAR MIN-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 697 | FV. TUN LIN AUNG-24 | 1/1/U/U/U/U/U/U/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 698 | MYAT MYAT OO-198 | 2/4/2/2/U/U/2/U/U/U/U/U | 12 | 5 | 2.40 | 2.00 | 2.00 | 4.00 | 0.89 | 37.27 | 0*/0*/0* |
| 699 | FV. MYAT MYAT OO-189 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 700 | FV. MYAT MYAT OO-225 | 2/3/2/3/U/U/U/U/U/U/U/U | 10 | 4 | 2.50 | 2.50 | 2.00 | 3.00 | 0.58 | 23.09 | 0*/0*/0* |
| 701 | FV. MYAT MYAT OO-261 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 702 | MYAT MYAT OO-117 | 2/1/2/4/U/U/U/U/U/U/U/U | 9 | 4 | 2.25 | 2.00 | 1.00 | 4.00 | 1.26 | 55.92 | 0*/0*/0* |
| 703 | FV. KHINE MYAT WIN-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 704 | FV.ABC-11 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 705 | FV.ABC-99 | 3/4/2/3/U/U/U/U/U/U/U/U | 12 | 4 | 3.00 | 3.00 | 2.00 | 4.00 | 0.82 | 27.22 | 0*/0*/0* |
| 706 | MFV. AUNG SU MON-57 | 1/1/2/2/1/U/U/U/U/U/U/U | 7 | 5 | 1.40 | 1.00 | 1.00 | 2.00 | 0.55 | 39.12 | 0*/0*/0* |
| 707 | FV. ZAW TA KHON | U/1/1/1/U/U/U/U/U/U/U/U | 3 | 3 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 708 | FV. TUN LIN AUNG-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 709 | MFV. TUN LIN AUNG-32 | U/1/U/1/U/U/U/U/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 710 | FV. PHYO KYAW KYAW-54 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 711 | FV. PHYO KYAW KYAW-72 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 712 | FV. PHYO KYAW KYAW-108 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 713 | FV. HTAR WARA MYAT AUNG-6 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 714 | FV. MYO MYINT HLAING | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 715 | FV. HTAR WARA MYAT AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 716 | FV. HTAR WARA MYAT AUNG-8 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 717 | FV. HTAR WARA MYAT AUNG-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 718 | FV. HTOO PWAR AUNG-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 719 | FV. HTOO PWAR AUNG-6 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 720 | FV. HTOO PAING AUNG-6 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 721 | FV. ANNAWAR AUNG-8 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 722 | FV. HTAR WARA PWAR AUNG-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 723 | FV. NAING NAING | U/2/3/1/U/U/U/U/U/U/U/U | 6 | 3 | 2.00 | 2.00 | 1.00 | 3.00 | 1.00 | 50.00 | 0*/0*/0* |
| 724 | FV. SHWE TOE YIN | 1/2/2/3/1/U/U/U/U/U/U/U | 9 | 5 | 1.80 | 2.00 | 1.00 | 3.00 | 0.84 | 46.48 | 0*/0*/0* |
| 725 | FV. DANA AUNG-6 | 1/2/3/2/U/U/U/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 726 | FV. DANA AUNG-15 | U/2/3/3/U/U/U/U/U/U/U/U | 8 | 3 | 2.67 | 3.00 | 2.00 | 3.00 | 0.58 | 21.65 | 0*/0*/0* |
| 727 | MV. TET HTET PAING-888 | U/U/2/2/U/U/U/U/U/U/U/U | 4 | 2 | 2.00 | 2.00 | 2.00 | 2.00 | 0.00 | 0.00 | 0*/0*/0* |
| 728 | FV.NGWE PIN LAE-152 | U/2/U/U/U/U/U/U/U/U/U/U | 2 | 1 | 2.00 | 2.00 | 2.00 | 2.00 | — | — | 0*/0*/0* |
| 729 | FV. KHINE LIN SOE-27 | 2/2/2/3/U/U/U/U/U/U/U/U | 9 | 4 | 2.25 | 2.00 | 2.00 | 3.00 | 0.50 | 22.22 | 0*/0*/0* |
| 730 | FV. CHAN MYAE KYAW | U/2/U/2/U/U/U/U/U/U/U/U | 4 | 2 | 2.00 | 2.00 | 2.00 | 2.00 | 0.00 | 0.00 | 0*/0*/0* |
| 731 | FV. MOE SANDAR AUNG-1 | 3/4/3/2/U/U/U/U/U/U/U/U | 12 | 4 | 3.00 | 3.00 | 2.00 | 4.00 | 0.82 | 27.22 | 0*/0*/0* |
| 732 | FV. AUNG MOE THEIN-5 | U/U/1/2/U/U/1/U/U/U/U/U | 4 | 3 | 1.33 | 1.00 | 1.00 | 2.00 | 0.58 | 43.30 | 0*/0*/0* |
| 733 | FV. KYAW SAN LIN-43 | 6/3/4/3/U/U/U/U/U/U/U/U | 16 | 4 | 4.00 | 3.50 | 3.00 | 6.00 | 1.41 | 35.36 | 0*/0*/0* |
| 734 | FV. CHAN MYAE NAING | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 735 | FV. CHAN MYAE NAING-1 | 2/1/3/2/U/U/U/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 736 | FV. KHINE LIN SOE-36 | 1/1/2/2/U/U/U/U/U/U/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/0* |
| 737 | KHINE LIN SOE-106 | 3/1/1/2/1/U/1/U/U/U/U/U | 9 | 6 | 1.50 | 1.00 | 1.00 | 3.00 | 0.84 | 55.78 | 0*/0*/0* |
| 738 | MFV. KHINE LIN SOE-333 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 739 | FV.KHINE LIN SOE-39 | 1/1/3/2/U/U/U/U/U/U/U/U | 7 | 4 | 1.75 | 1.50 | 1.00 | 3.00 | 0.96 | 54.71 | 0*/0*/0* |
| 740 | WAI YAN AUNG-20 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 741 | FV. LIN PO PO AUNG -1 | U/2/2/U/U/U/1/U/U/U/U/U | 5 | 3 | 1.67 | 2.00 | 1.00 | 2.00 | 0.58 | 34.64 | 0*/0*/0* |
| 742 | FV. LIN PO PO AUNG -3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 743 | FV. LIN PO PO AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 744 | FV. LIN PO PO AUNG -5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 745 | LIN HTOO AUNG-1 | 2/2/1/1/U/U/U/U/U/U/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/0* |
| 746 | FV. LINN HTOO AUNG-2 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 747 | FV. LINN HTOO AUNG-2 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 748 | FV. TET HTET PAING-12 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 749 | FV. TET HTET PAING-111 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 750 | FV. TET HTET PAING-555 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 751 | FV. TET HTET PAING-10 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 752 | FV. AUNG THU ZAW-142 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 753 | FV. AUNG THU ZAW-144 | U/3/4/U/U/U/U/U/U/U/U/U | 7 | 2 | 3.50 | 3.50 | 3.00 | 4.00 | 0.71 | 20.20 | 0*/0*/0* |
| 754 | AUNG THU ZAW-333 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 755 | FV. AUNG THU ZAW-369 | 1/U/U/2/U/U/U/U/U/U/U/U | 3 | 2 | 1.50 | 1.50 | 1.00 | 2.00 | 0.71 | 47.14 | 0*/0*/0* |
| 756 | AUNG THU ZAW-555 | U/2/1/2/U/U/2/U/U/U/U/U | 7 | 4 | 1.75 | 2.00 | 1.00 | 2.00 | 0.50 | 28.57 | 0*/0*/0* |
| 757 | FV. AUNG THU ZAW-123 | 4/3/3/2/U/U/U/U/U/U/U/U | 12 | 4 | 3.00 | 3.00 | 2.00 | 4.00 | 0.82 | 27.22 | 0*/0*/0* |
| 758 | FV. KYAW KHINE TOE-11 | 4/4/4/4/1/U/1/U/U/U/U/U | 18 | 6 | 3.00 | 4.00 | 1.00 | 4.00 | 1.55 | 51.64 | 0*/0*/0* |
| 759 | FV. LINN THIDAR AUNG-9 | 2/2/3/2/1/U/U/U/U/U/U/U | 10 | 5 | 2.00 | 2.00 | 1.00 | 3.00 | 0.71 | 35.36 | 0*/0*/0* |
| 760 | FV. LIN SANDAR AUNG-5 | 1/U/U/3/U/U/U/U/U/U/U/U | 4 | 2 | 2.00 | 2.00 | 1.00 | 3.00 | 1.41 | 70.71 | 0*/0*/0* |
| 761 | FV. TUN LIN AUNG-16 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 762 | FV.AUNG SU MON-29 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 763 | DANA ARR MAN-18 | 1/2/3/2/U/U/U/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 764 | FV.SOE SAN AUNG-1 | U/1/U/2/U/U/U/U/U/U/U/U | 3 | 2 | 1.50 | 1.50 | 1.00 | 2.00 | 0.71 | 47.14 | 0*/0*/0* |
| 765 | FV. NILAR | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 766 | AUNG PYAE PHYO-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 767 | FV. AUNG CHIT KHIN-27 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 768 | FV. AUNG THU KHA-102 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 769 | FV. AUNG THU KHA-106 | U/2/1/2/U/U/U/U/U/U/U/U | 5 | 3 | 1.67 | 2.00 | 1.00 | 2.00 | 0.58 | 34.64 | 0*/0*/0* |
| 770 | FV. AUNG THU KHA-11 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 771 | AYE YAR NADI-88 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 772 | SHWE WIN TOE | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 773 | WAI YAN AUNG-59 | 1/2/2/1/U/U/U/U/U/U/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/0* |
| 774 | FV. MYO MYINT THEIN | U/2/3/2/1/U/U/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 775 | FV. KHINE TUN KHINE-5 | U/2/3/3/U/U/U/U/U/U/U/U | 8 | 3 | 2.67 | 3.00 | 2.00 | 3.00 | 0.58 | 21.65 | 0*/0*/0* |
| 776 | FV. AUNG THU ZAW-145 | 1/U/U/2/U/U/U/U/U/U/U/U | 3 | 2 | 1.50 | 1.50 | 1.00 | 2.00 | 0.71 | 47.14 | 0*/0*/0* |
| 777 | MYAT MYAT OO-279 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 778 | FV. MYAT WIN HEIN-27 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 779 | HNIN WAI LIN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 780 | FV.HNIN WAI LIN-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 781 | MYAT WIN THEIN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 782 | FV. MYAT WIN THEIN-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 783 | FV. MYAT WIN HEIN-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 784 | FV. NGWE TOE-72 | 3/3/3/2/U/U/U/U/U/U/U/U | 11 | 4 | 2.75 | 3.00 | 2.00 | 3.00 | 0.50 | 18.18 | 0*/0*/0* |
| 785 | AUNG SU MON-45 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 786 | FV. PYI PHYO TUN-6 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 787 | MV.PYI PHYO TUN-10 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 788 | FV.SEIN PHYO AUNG-1 | 4/1/2/1/U/U/1/U/U/U/U/U | 9 | 5 | 1.80 | 1.00 | 1.00 | 4.00 | 1.30 | 72.44 | 0*/0*/0* |
| 789 | FV. MYINT MYAT THEIN-555 | 3/4/3/3/1/U/1/U/U/U/U/U | 15 | 6 | 2.50 | 3.00 | 1.00 | 4.00 | 1.22 | 48.99 | 0*/0*/0* |
| 790 | FV. MYINT MYAT HEIN-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 791 | FV.YADANAR HTAY-5 | 2/1/1/2/U/U/1/U/U/U/U/U | 7 | 5 | 1.40 | 1.00 | 1.00 | 2.00 | 0.55 | 39.12 | 0*/0*/0* |
| 792 | FV.KYAW ZIN WIN-126 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 793 | FV. AUNG THEIK DI-9 | 2/2/1/3/U/U/U/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 794 | SEIN LIN HTIKE-18 | U/1/1/2/U/U/U/U/U/U/U/U | 4 | 3 | 1.33 | 1.00 | 1.00 | 2.00 | 0.58 | 43.30 | 0*/0*/0* |
| 795 | KYAUK NI MAW-888 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 796 | YE MYAT THU -1 | 6/4/5/5/U/U/U/U/U/U/U/U | 20 | 4 | 5.00 | 5.00 | 4.00 | 6.00 | 0.82 | 16.33 | 0*/0*/0* |
| 797 | KYAW SAN LIN-34 | 2/3/5/4/U/U/U/U/U/U/U/U | 14 | 4 | 3.50 | 3.50 | 2.00 | 5.00 | 1.29 | 36.89 | 0*/0*/0* |
| 798 | MOE SANDAR AUNG-27 | 4/3/4/3/U/U/U/U/U/U/U/U | 14 | 4 | 3.50 | 3.50 | 3.00 | 4.00 | 0.58 | 16.50 | 0*/0*/0* |
| 799 | AUNG THEIN SOE-5 | 5/4/4/3/1/U/U/U/U/U/U/U | 17 | 5 | 3.40 | 4.00 | 1.00 | 5.00 | 1.52 | 44.61 | 0*/0*/0* |
| 800 | KHINE LIN SOE-54 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 801 | SU MYAT MOE-27 | 3/4/3/3/U/U/U/U/U/U/U/U | 13 | 4 | 3.25 | 3.00 | 3.00 | 4.00 | 0.50 | 15.38 | 0*/0*/0* |
| 802 | PHYO THANDAR AUNG-11 | 3/3/4/3/U/U/U/U/U/U/U/U | 13 | 4 | 3.25 | 3.00 | 3.00 | 4.00 | 0.50 | 15.38 | 0*/0*/0* |
| 803 | AUNG MYINT MYAT-54 | 3/3/2/2/U/U/2/U/U/U/U/U | 12 | 5 | 2.40 | 2.00 | 2.00 | 3.00 | 0.55 | 22.82 | 0*/0*/0* |
| 804 | YADANAR PHYO-11 | 4/4/3/3/U/U/U/U/U/U/U/U | 14 | 4 | 3.50 | 3.50 | 3.00 | 4.00 | 0.58 | 16.50 | 0*/0*/0* |
| 805 | PHOE LA PYAE | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 806 | AUNG MOE THAN-3 | 5/4/3/3/U/U/U/U/U/U/U/U | 15 | 4 | 3.75 | 3.50 | 3.00 | 5.00 | 0.96 | 25.53 | 0*/0*/0* |
| 807 | SEIN PHYO AUNG-25 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 808 | SU KHA TIN | 4/3/2/2/U/U/U/U/U/U/U/U | 11 | 4 | 2.75 | 2.50 | 2.00 | 4.00 | 0.96 | 34.82 | 0*/0*/0* |
| 809 | TOE LIN SHEIN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 810 | KYAW SAN LIN-45 | 1/4/3/1/U/U/U/U/U/U/U/U | 9 | 4 | 2.25 | 2.00 | 1.00 | 4.00 | 1.50 | 66.67 | 0*/0*/0* |
| 811 | KYAW SAN LIN-25 | 3/3/5/1/U/U/U/U/U/U/U/U | 12 | 4 | 3.00 | 3.00 | 1.00 | 5.00 | 1.63 | 54.43 | 0*/0*/0* |
| 812 | AUNG WIN HEIN - 7 | 3/3/3/2/U/U/U/U/U/U/U/U | 11 | 4 | 2.75 | 3.00 | 2.00 | 3.00 | 0.50 | 18.18 | 0*/0*/0* |
| 813 | THIDAR | 4/4/4/4/U/U/U/U/U/U/U/U | 16 | 4 | 4.00 | 4.00 | 4.00 | 4.00 | 0.00 | 0.00 | 0*/0*/0* |
| 814 | HLAING HLAING TOE-17 | 1/1/U/1/U/U/U/U/U/U/U/U | 3 | 3 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 815 | AUNG TUN OO | 1/2/2/2/U/U/U/U/U/U/U/U | 7 | 4 | 1.75 | 2.00 | 1.00 | 2.00 | 0.50 | 28.57 | 0*/0*/0* |
| 816 | SHWE YI-1 | 2/3/2/4/U/U/1/U/U/U/U/U | 12 | 5 | 2.40 | 2.00 | 1.00 | 4.00 | 1.14 | 47.51 | 0*/0*/0* |
| 817 | KHINE LIN SOE-21 | 2/3/2/3/U/U/U/U/U/U/U/U | 10 | 4 | 2.50 | 2.50 | 2.00 | 3.00 | 0.58 | 23.09 | 0*/0*/0* |
| 818 | KHINE LIN SOE-25 | 2/3/2/3/1/U/U/U/U/U/U/U | 11 | 5 | 2.20 | 2.00 | 1.00 | 3.00 | 0.84 | 38.03 | 0*/0*/0* |
| 819 | CHAN MYAE NAING-5 | 2/4/2/2/U/U/U/U/U/U/U/U | 10 | 4 | 2.50 | 2.00 | 2.00 | 4.00 | 1.00 | 40.00 | 0*/0*/0* |
| 820 | KHINE LIN SOE-243 | U/2/2/1/U/U/1/U/U/U/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/0* |
| 821 | TOE TOE AUNG-2 | 6/5/4/4/U/U/U/U/U/U/U/U | 19 | 4 | 4.75 | 4.50 | 4.00 | 6.00 | 0.96 | 20.16 | 0*/0*/0* |
| 822 | NGWE ZIN YAW-135 | 2/1/2/1/U/U/1/U/U/U/U/U | 7 | 5 | 1.40 | 1.00 | 1.00 | 2.00 | 0.55 | 39.12 | 0*/0*/0* |
| 823 | KHINE ZIN YAW-999 | 1/1/2/2/U/U/1/U/U/U/U/U | 7 | 5 | 1.40 | 1.00 | 1.00 | 2.00 | 0.55 | 39.12 | 0*/0*/0* |
| 824 | SHWE YI-52 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 825 | NGWE ZIN YAW-225 | U/3/2/2/U/U/U/U/U/U/U/U | 7 | 3 | 2.33 | 2.00 | 2.00 | 3.00 | 0.58 | 24.74 | 0*/0*/0* |
| 826 | NGWE ZIN YAW-95 | 3/1/1/U/U/U/U/U/U/U/U/U | 5 | 3 | 1.67 | 1.00 | 1.00 | 3.00 | 1.15 | 69.28 | 0*/0*/0* |
| 827 | NGWE ZIN YAW-115 | U/1/U/U/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 828 | SHINE HTET KYAW | 3/5/3/3/U/U/U/U/U/U/U/U | 14 | 4 | 3.50 | 3.00 | 3.00 | 5.00 | 1.00 | 28.57 | 0*/0*/0* |
| 829 | CHAN MYAE NAING-7 | 2/1/2/3/U/U/U/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 830 | AUNG PHYO HLAING-9 | 4/4/4/5/1/U/2/U/U/U/U/U | 20 | 6 | 3.33 | 4.00 | 1.00 | 5.00 | 1.51 | 45.17 | 0*/0*/0* |
| 831 | TOE TET PWAR | 3/3/3/3/1/U/1/U/U/U/U/U | 14 | 6 | 2.33 | 3.00 | 1.00 | 3.00 | 1.03 | 44.26 | 0*/0*/0* |
| 832 | SHWE YI-440 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 833 | SEIN PHYO AUNG-81 | 4/4/4/3/U/U/U/U/U/U/U/U | 15 | 4 | 3.75 | 4.00 | 3.00 | 4.00 | 0.50 | 13.33 | 0*/0*/0* |
| 834 | ANNAWAR SOE-36 | U/4/3/2/U/U/U/U/U/U/U/U | 9 | 3 | 3.00 | 3.00 | 2.00 | 4.00 | 1.00 | 33.33 | 0*/0*/0* |
| 835 | TOE TOE HLAING-1 | 4/4/3/2/U/U/U/U/U/U/U/U | 13 | 4 | 3.25 | 3.50 | 2.00 | 4.00 | 0.96 | 29.46 | 0*/0*/0* |
| 836 | TOE TOE HLAING-27 | 4/5/4/1/U/U/2/U/U/U/U/U | 16 | 5 | 3.20 | 4.00 | 1.00 | 5.00 | 1.64 | 51.35 | 0*/0*/0* |
| 837 | SEIN LIN HTIKE-25 | 4/4/3/2/U/U/U/U/U/U/U/U | 13 | 4 | 3.25 | 3.50 | 2.00 | 4.00 | 0.96 | 29.46 | 0*/0*/0* |
| 838 | EI SU AUNG-24 | 3/2/3/3/U/U/U/U/U/U/U/U | 11 | 4 | 2.75 | 3.00 | 2.00 | 3.00 | 0.50 | 18.18 | 0*/0*/0* |
| 839 | MYAT MYAT PHYO-99 | 7/6/4/2/U/U/2/U/U/U/U/U | 21 | 5 | 4.20 | 4.00 | 2.00 | 7.00 | 2.28 | 54.29 | 0*/0*/0* |
| 840 | SHWE YI-880 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 841 | SU MYAT MOE-36 | 4/3/3/3/U/U/U/U/U/U/U/U | 13 | 4 | 3.25 | 3.00 | 3.00 | 4.00 | 0.50 | 15.38 | 0*/0*/0* |
| 842 | MON MYAT OO-3 | U/U/U/2/1/U/U/U/U/U/U/U | 3 | 2 | 1.50 | 1.50 | 1.00 | 2.00 | 0.71 | 47.14 | 0*/0*/0* |
| 843 | ZIN MIN THANT-3 | 2/2/1/U/1/1/1/U/U/U/U/U | 8 | 6 | 1.33 | 1.00 | 1.00 | 2.00 | 0.52 | 38.73 | 0*/0*/0* |
| 844 | AUNG WIN PHYO-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 845 | ZAW LIN HTET | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 846 | KHINE KHINE SAN-2 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 847 | KHINE KHINE SAN-7 | 1/U/U/U/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 848 | FV.DANA HLAING-74 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 849 | KHAING KHAING SAN-2 | 2/2/1/3/U/U/U/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 850 | AUNG SU PAING-9 | 4/2/2/2/1/2/2/U/U/U/U/U | 15 | 7 | 2.14 | 2.00 | 1.00 | 4.00 | 0.90 | 41.99 | 0*/0*/0* |
| 851 | AUNG TINE KYAW | 3/2/3/2/1/4/2/U/U/U/U/U | 17 | 7 | 2.43 | 2.00 | 1.00 | 4.00 | 0.98 | 40.18 | 0*/0*/0* |
| 852 | NGAR MIN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 853 | PYAE SONE PHYO | U/U/2/3/2/2/U/U/U/U/U/U | 9 | 4 | 2.25 | 2.00 | 2.00 | 3.00 | 0.50 | 22.22 | 0*/0*/0* |
| 854 | KYAW SHU YA-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 855 | FV.TET HTET PAING-333 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 856 | TET HTET PAING-777 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 857 | FV. SU MYAT KHAING-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 858 | FV. PIN LAE AKARI-04 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 859 | FV. PIN LAE AKARI-168 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 860 | FV. PIN LAE AIKRI-09 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 861 | AUNG TOE MYAT-18 | 1/1/3/2/4/2/2/U/U/U/U/U | 15 | 7 | 2.14 | 2.00 | 1.00 | 4.00 | 1.07 | 49.89 | 0*/0*/0* |
| 862 | MIN MIN TOE-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 863 | ANNAWAR SOE-16 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 864 | SOE THI HA-99 | 1/4/3/4/2/3/2/U/U/U/U/U | 19 | 7 | 2.71 | 3.00 | 1.00 | 4.00 | 1.11 | 40.99 | 0*/0*/0* |
| 865 | FV.SEIN PHYO AUNG-52 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 866 | WINE NAY-9 | 13/14/8/1/U/8/9/U/U/U/U/U | 53 | 6 | 8.83 | 8.50 | 1.00 | 14.00 | 4.62 | 52.33 | 0*/0*/0* |
| 867 | HTIKE LIN AUNG-1 | 2/2/2/3/2/2/2/U/U/U/U/U | 15 | 7 | 2.14 | 2.00 | 2.00 | 3.00 | 0.38 | 17.64 | 0*/0*/0* |
| 868 | FV. AUNG THEIN SOE-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 869 | FV. SWE SWE MYAT | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 870 | HTET MYAT AUNG-9 | 2/2/4/1/U/1/1/U/U/U/U/U | 11 | 6 | 1.83 | 1.50 | 1.00 | 4.00 | 1.17 | 63.77 | 0*/0*/0* |
| 871 | FV. ZAY YAR AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 872 | AUNG PYAE SONE-999 | 2/3/3/3/U/2/4/U/U/U/U/U | 17 | 6 | 2.83 | 3.00 | 2.00 | 4.00 | 0.75 | 26.57 | 0*/0*/0* |
| 873 | AUNG MYAT TUN-18 | 3/3/1/2/U/1/3/U/U/U/U/U | 13 | 6 | 2.17 | 2.50 | 1.00 | 3.00 | 0.98 | 45.38 | 0*/0*/0* |
| 874 | FV. LUCKY AUNG-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 875 | FV. HINN THAZIN AUNG-27 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 876 | THIDAR AUNG | 1/3/2/2/2/2/2/U/U/U/U/U | 14 | 7 | 2.00 | 2.00 | 1.00 | 3.00 | 0.58 | 28.87 | 0*/0*/0* |
| 877 | FV. MYO THU HTIKE-36 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 878 | FV. MYAT THAN YUN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 879 | NGWE PIN LAE-165 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 880 | MYO MYAT AUNG-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 881 | TET LAN-36 | 3/3/2/2/3/3/3/U/U/U/U/U | 19 | 7 | 2.71 | 3.00 | 2.00 | 3.00 | 0.49 | 17.98 | 0*/0*/0* |
| 882 | FV. MOE KAUNG KIN-75 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 883 | HTIKE THU SAN-7 | 8/3/2/1/U/U/U/U/U/U/U/U | 14 | 4 | 3.50 | 2.50 | 1.00 | 8.00 | 3.11 | 88.83 | 0*/0*/0* |
| 884 | KAUNG PYAE SONE | U/3/3/2/1/2/2/U/U/U/U/U | 13 | 6 | 2.17 | 2.00 | 1.00 | 3.00 | 0.75 | 34.74 | 0*/0*/0* |
| 885 | HTIKE THU SAN-27 | 3/2/3/2/U/U/U/U/U/U/U/U | 10 | 4 | 2.50 | 2.50 | 2.00 | 3.00 | 0.58 | 23.09 | 0*/0*/0* |
| 886 | FV. HTOO HTET AUNG-999 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 887 | AUNG NAING THU-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 888 | SHWE YI-23 | 5/4/3/4/U/U/U/U/U/U/U/U | 16 | 4 | 4.00 | 4.00 | 3.00 | 5.00 | 0.82 | 20.41 | 0*/0*/0* |
| 889 | FV. HTAY HTAY-73 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 890 | FV. ANAWAR HLWAN-995 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 891 | A 997 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 892 | SHWE MING TWAY-7 | 3/1/U/U/U/2/2/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 893 | PYAE PHYO TUN-31 | 2/2/1/2/U/U/U/U/U/U/U/U | 7 | 4 | 1.75 | 2.00 | 1.00 | 2.00 | 0.50 | 28.57 | 0*/0*/0* |
| 894 | AUNG THEIN TOE-34 | 2/2/2/2/U/U/U/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 2.00 | 2.00 | 0.00 | 0.00 | 0*/0*/0* |
| 895 | THIRI YADANAR-7 | 2/4/3/U/U/U/U/U/U/U/U/U | 9 | 3 | 3.00 | 3.00 | 2.00 | 4.00 | 1.00 | 33.33 | 0*/0*/0* |
| 896 | SHWE YEE-9 | 5/3/3/3/U/U/U/U/U/U/U/U | 14 | 4 | 3.50 | 3.00 | 3.00 | 5.00 | 1.00 | 28.57 | 0*/0*/0* |
| 897 | KHINE KHINE SAN-8 | U/1/U/1/U/U/U/U/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 898 | PIT TAI HTAUNG-81 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 899 | PIT TAI HTAUNG-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 900 | SHWE LINN-3 | 14/10/2/U/U/U/U/U/U/U/U/U | 26 | 3 | 8.67 | 10.00 | 2.00 | 14.00 | 6.11 | 70.50 | 0*/0*/0* |
| 901 | FV.MYAT THU YA-11 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 902 | SHWE NADI-99 | 6/6/1/U/U/U/U/U/U/U/U/U | 13 | 3 | 4.33 | 6.00 | 1.00 | 6.00 | 2.89 | 66.62 | 0*/0*/0* |
| 903 | AUNG THU KHA-12 | 2/2/1/2/U/U/U/U/U/U/U/U | 7 | 4 | 1.75 | 2.00 | 1.00 | 2.00 | 0.50 | 28.57 | 0*/0*/0* |
| 904 | MYAT MYAT AUNG-45 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 905 | ZAR NI HEIN | 19/19/19/3/4/21/17/U/U/U/U/U | 102 | 7 | 14.57 | 19.00 | 3.00 | 21.00 | 7.66 | 52.54 | 0*/0*/0* |
| 906 | KHINE KHINE SAN-4 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 907 | KAUNG PYI SHLAN | 3/U/U/U/U/U/U/U/U/U/U/U | 3 | 1 | 3.00 | 3.00 | 3.00 | 3.00 | — | — | 0*/0*/0* |
| 908 | ZAR NI HTIKE-47 | 23/19/18/5/3/14/18/U/U/U/U/U | 100 | 7 | 14.29 | 18.00 | 3.00 | 23.00 | 7.52 | 52.65 | 0*/0*/0* |
| 909 | AUNG MYINT NAING-9 | 4/4/3/5/1/6/8/U/U/U/U/U | 31 | 7 | 4.43 | 4.00 | 1.00 | 8.00 | 2.23 | 50.25 | 0*/0*/0* |
| 910 | FV.LIN LIN HTET | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 911 | HTOO HTOO TOE-5 | 2/1/3/2/U/U/U/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 912 | LIN HTET HTET AUNG | 3/1/2/3/U/U/U/U/U/U/U/U | 9 | 4 | 2.25 | 2.50 | 1.00 | 3.00 | 0.96 | 42.55 | 0*/0*/0* |
| 913 | KAUNG PYI SHLAN-5 | 6/U/U/U/U/U/U/U/U/U/U/U | 6 | 1 | 6.00 | 6.00 | 6.00 | 6.00 | — | — | 0*/0*/0* |
| 914 | YA DANAR TOE-97 | 3/2/3/3/1/U/U/U/U/U/U/U | 12 | 5 | 2.40 | 3.00 | 1.00 | 3.00 | 0.89 | 37.27 | 0*/0*/0* |
| 915 | FV. TOE TOE LWIN-49 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 916 | AUNG MOE THAN-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 917 | FV. LIN THAN OO-5 | 3/3/2/3/U/U/1/U/U/U/U/U | 12 | 5 | 2.40 | 3.00 | 1.00 | 3.00 | 0.89 | 37.27 | 0*/0*/0* |
| 918 | SHWE NGAMAN-2 | 14/20/16/1/U/1/15/U/U/U/U/U | 67 | 6 | 11.17 | 14.50 | 1.00 | 20.00 | 8.13 | 72.84 | 0*/0*/0* |
| 919 | NGWE LIN AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 920 | MYAT MIN THU-9 | U/49/49/1/U/24/18/U/U/U/U/U | 141 | 5 | 28.20 | 24.00 | 1.00 | 49.00 | 20.78 | 73.68 | 0*/0*/0* |
| 921 | WYNE WYNE | U/27/17/U/U/12/5/U/U/U/U/U | 61 | 4 | 15.25 | 14.50 | 5.00 | 27.00 | 9.25 | 60.66 | 0*/0*/0* |
| 922 | YADANAR TOE TET WIN-99 | U/2/5/4/4/6/6/U/U/U/U/U | 27 | 6 | 4.50 | 4.50 | 2.00 | 6.00 | 1.52 | 33.70 | 0*/0*/0* |
| 923 | FV. AUNG SU MON-39 | U/2/3/4/U/U/U/U/U/U/U/U | 9 | 3 | 3.00 | 3.00 | 2.00 | 4.00 | 1.00 | 33.33 | 0*/0*/0* |
| 924 | MV.YADANAR LIN SEIN PHYO | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 925 | MV.AUNG CHAN THAR-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 926 | AUNG SEIN MYAT-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 927 | MV.PYI PHYO TUN-15 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 928 | MV. WE THAR KHAR | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 929 | MV.AUNG THEIN THAN-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 930 | MV.KHINE ZIN YAW-99 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 931 | MV. YE WINT AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 932 | MV.ZWE MYINT MYAT TUN-11 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 933 | MV.AUNG SEIN MYAT-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 934 | MV.WAY PON LA | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 935 | MV.ALLIANCE-001 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 936 | MV.KHINE ZIN YAW-07 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 937 | MV.AUNG MYITTAR-541 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 938 | MV.AUNG MYITTAR-54 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 939 | NGWE KAN MAW-99 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |

## A2. PPS 12 เดือนล่าสุดตามข้อมูล

เดือนเรียง: **2025-07 / 08 / 09 / 10 / 11 / 12 / 2026-01 / 02 / 03 / 04 / 05 / 06**; endpoint exclusive **2026-07-01**

| ID | เรือ | Monthly observed vector | รวมแถว | M | Mean | Median | Min | Max | Sample SD | CV % | C30/60/90 observed |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 517 | AUNG KO PHYO | U/U/20/34/31/13/U/U/U/U/U/U | 98 | 4 | 24.50 | 25.50 | 13.00 | 34.00 | 9.75 | 39.78 | 0*/0*/0* |
| 518 | NGAR JAPAN-45 | U/U/U/1/2/3/3/3/2/U/U/4 | 18 | 7 | 2.57 | 3.00 | 1.00 | 4.00 | 0.98 | 37.95 | 4/4/4 |
| 519 | ZIN MAR SOE-999 | 3/3/4/4/5/3/6/4/5/U/U/U | 37 | 9 | 4.11 | 4.00 | 3.00 | 6.00 | 1.05 | 25.64 | 0*/0*/0* |
| 520 | YOON LA PYAE LIN-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 521 | PHOO PHOO-3 | 3/4/5/5/4/5/5/4/5/1/6/5 | 52 | 12 | 4.33 | 5.00 | 1.00 | 6.00 | 1.30 | 30.06 | 5/11/11 |
| 522 | AUNG SOE MIN | U/U/U/2/4/3/3/3/3/U/U/U | 18 | 6 | 3.00 | 3.00 | 2.00 | 4.00 | 0.63 | 21.08 | 0*/0*/0* |
| 523 | SHWE MOE-99 | 4/3/2/2/U/1/3/1/2/3/2/2 | 25 | 11 | 2.27 | 2.00 | 1.00 | 4.00 | 0.90 | 39.80 | 2/4/7 |
| 524 | TIN TUN AUNG | 7/7/1/3/2/3/2/U/U/U/U/U | 25 | 7 | 3.57 | 3.00 | 1.00 | 7.00 | 2.44 | 68.31 | 0*/0*/0* |
| 525 | TAING HTET KYAW-7 | 3/3/2/1/U/3/5/3/3/U/U/1 | 24 | 9 | 2.67 | 3.00 | 1.00 | 5.00 | 1.22 | 45.93 | 1/1/1 |
| 526 | MIN PYI KYAW-9 | 4/3/1/3/5/3/3/5/4/U/U/5 | 36 | 10 | 3.60 | 3.50 | 1.00 | 5.00 | 1.26 | 35.14 | 5/5/5 |
| 527 | PYI PHYO TUN-33 | U/U/U/U/2/2/U/U/U/U/U/U | 4 | 2 | 2.00 | 2.00 | 2.00 | 2.00 | 0.00 | 0.00 | 0*/0*/0* |
| 528 | SOE SOE LIN LIN-1 | 2/U/U/1/1/1/4/3/3/2/U/U | 17 | 8 | 2.12 | 2.00 | 1.00 | 4.00 | 1.13 | 52.99 | 0*/0*/2 |
| 529 | CHIT THA MEE-27 | U/U/U/U/6/17/5/U/U/1/1/1 | 31 | 6 | 5.17 | 3.00 | 1.00 | 17.00 | 6.21 | 120.20 | 1/1/3 |
| 530 | NGWE YA HMONE-7 | 1/4/U/U/2/3/5/2/3/U/U/U | 20 | 7 | 2.86 | 3.00 | 1.00 | 5.00 | 1.35 | 47.08 | 0*/0*/0* |
| 531 | AUNG MYINT TAR-9 | U/U/1/3/3/4/3/3/3/U/U/U | 20 | 7 | 2.86 | 3.00 | 1.00 | 4.00 | 0.90 | 31.49 | 0*/0*/0* |
| 532 | DANA HLAING-17 | 5/5/3/3/3/5/5/6/7/U/U/7 | 49 | 10 | 4.90 | 5.00 | 3.00 | 7.00 | 1.52 | 31.10 | 7/7/7 |
| 533 | PHYO PHYO KYAW | 3/2/2/2/2/2/3/2/2/2/2/2 | 26 | 12 | 2.17 | 2.00 | 2.00 | 3.00 | 0.39 | 17.97 | 2/4/6 |
| 534 | MYAT THU AUNG-15 | 5/5/4/5/3/4/4/4/5/U/U/3 | 42 | 10 | 4.20 | 4.00 | 3.00 | 5.00 | 0.79 | 18.78 | 3/3/3 |
| 535 | PHYO THET AUNG | 3/4/1/3/4/4/3/4/4/U/U/1 | 31 | 10 | 3.10 | 3.50 | 1.00 | 4.00 | 1.20 | 38.62 | 1/1/1 |
| 536 | HTOO HTOO | 2/3/3/4/3/4/3/4/4/3/3/4 | 40 | 12 | 3.33 | 3.00 | 2.00 | 4.00 | 0.65 | 19.54 | 4/7/10 |
| 537 | GON YAUNG | U/1/2/1/3/U/U/U/U/U/U/U | 7 | 4 | 1.75 | 1.50 | 1.00 | 3.00 | 0.96 | 54.71 | 0*/0*/0* |
| 538 | TINE HTET KYAW-27 | U/U/U/1/U/2/3/3/2/2/3/1 | 17 | 8 | 2.12 | 2.00 | 1.00 | 3.00 | 0.83 | 39.27 | 1/4/6 |
| 539 | AUNG TA KHON-777 | 2/1/3/2/3/2/3/2/2/U/1/2 | 23 | 11 | 2.09 | 2.00 | 1.00 | 3.00 | 0.70 | 33.51 | 2/3/3 |
| 540 | THOON SHWE SIN | U/U/2/1/3/4/4/3/3/U/U/U | 20 | 7 | 2.86 | 3.00 | 1.00 | 4.00 | 1.07 | 37.42 | 0*/0*/0* |
| 541 | DHANA THARYI-1 | 5/3/19/8/7/5/2/U/U/U/U/U | 49 | 7 | 7.00 | 5.00 | 2.00 | 19.00 | 5.69 | 81.23 | 0*/0*/0* |
| 542 | HSU WAI PHYO-108 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 543 | SOE PYI SONE-7 | 2/2/2/2/2/2/3/2/2/2/2/2 | 25 | 12 | 2.08 | 2.00 | 2.00 | 3.00 | 0.29 | 13.86 | 2/4/6 |
| 544 | JUE JUE SAN-9 | 2/U/1/2/3/4/3/4/3/3/5/4 | 34 | 11 | 3.09 | 3.00 | 1.00 | 5.00 | 1.14 | 36.76 | 4/9/11 |
| 545 | NYEIN CHAN AUNG-11 | 1/U/U/1/2/2/3/3/2/3/1/U | 18 | 9 | 2.00 | 2.00 | 1.00 | 3.00 | 0.87 | 43.30 | 0*/1/4 |
| 546 | NYEIN CHAN AUNG-5 | 2/3/2/2/2/3/3/2/4/2/3/4 | 32 | 12 | 2.67 | 2.50 | 2.00 | 4.00 | 0.78 | 29.19 | 4/7/9 |
| 547 | DANA HLAING-44 | 4/6/5/7/5/5/4/6/5/1/6/7 | 61 | 12 | 5.08 | 5.00 | 1.00 | 7.00 | 1.62 | 31.90 | 7/13/14 |
| 548 | MYINT MYAT THU-99 | U/U/U/U/3/4/4/3/4/U/U/1 | 19 | 6 | 3.17 | 3.50 | 1.00 | 4.00 | 1.17 | 36.92 | 1/1/1 |
| 549 | PAW MYAR | 7/16/34/53/51/55/60/54/1/U/U/U | 331 | 9 | 36.78 | 51.00 | 1.00 | 60.00 | 23.02 | 62.59 | 0*/0*/0* |
| 550 | NYEIN CHAN AUNG-3 | 3/2/3/4/4/4/4/4/3/3/4/2 | 40 | 12 | 3.33 | 3.50 | 2.00 | 4.00 | 0.78 | 23.35 | 2/5/9 |
| 551 | SHIN SHIN | 2/14/21/22/3/1/1/U/U/U/U/U | 64 | 7 | 9.14 | 3.00 | 1.00 | 22.00 | 9.58 | 104.80 | 0*/0*/0* |
| 552 | MON MYAT AUNG-1 | U/1/4/6/3/7/4/4/4/U/U/U | 33 | 8 | 4.12 | 4.00 | 1.00 | 7.00 | 1.81 | 43.82 | 0*/0*/0* |
| 553 | AUNG MYINT NAING | 11/18/17/18/7/17/13/15/16/12/18/13 | 175 | 12 | 14.58 | 15.50 | 7.00 | 18.00 | 3.45 | 23.66 | 13/30/43 |
| 554 | NAING LINN AUNG | 1/4/3/2/2/4/3/2/2/U/3/1 | 27 | 11 | 2.45 | 2.00 | 1.00 | 4.00 | 1.04 | 42.20 | 1/4/4 |
| 555 | HTET HTET WIN | 1/U/7/12/4/2/1/U/U/U/U/U | 27 | 6 | 4.50 | 3.00 | 1.00 | 12.00 | 4.32 | 96.10 | 0*/0*/0* |
| 556 | THEIN THAN PHYO-5 | 24/19/35/40/31/29/8/U/U/U/U/U | 186 | 7 | 26.57 | 29.00 | 8.00 | 40.00 | 10.69 | 40.23 | 0*/0*/0* |
| 557 | ZIN MAR SOE-1 | U/U/U/U/3/6/5/2/4/U/U/U | 20 | 5 | 4.00 | 4.00 | 2.00 | 6.00 | 1.58 | 39.53 | 0*/0*/0* |
| 558 | MYAT MOE | U/U/U/U/2/4/U/U/U/U/U/U | 6 | 2 | 3.00 | 3.00 | 2.00 | 4.00 | 1.41 | 47.14 | 0*/0*/0* |
| 559 | YADANAR TUN-555 | 2/3/5/4/2/4/4/4/2/1/U/U | 31 | 10 | 3.10 | 3.50 | 1.00 | 5.00 | 1.29 | 41.51 | 0*/0*/0* |
| 560 | ZIN MAR SOE-5 | U/3/4/1/2/3/3/2/2/U/U/U | 20 | 8 | 2.50 | 2.50 | 1.00 | 4.00 | 0.93 | 37.03 | 0*/0*/0* |
| 561 | TOE TOE AUNG-27 | 3/3/2/3/3/2/3/2/1/U/U/2 | 24 | 10 | 2.40 | 2.50 | 1.00 | 3.00 | 0.70 | 29.13 | 2/2/2 |
| 562 | NGWE KAN MAW-9 | U/1/1/2/3/2/1/2/3/U/U/U | 15 | 8 | 1.88 | 2.00 | 1.00 | 3.00 | 0.83 | 44.51 | 0*/0*/0* |
| 563 | MA SHWE OO-99 | U/U/1/1/U/U/U/U/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 564 | AUNG THEIN TOE-25 | U/U/U/1/1/2/1/2/2/U/U/U | 9 | 6 | 1.50 | 1.50 | 1.00 | 2.00 | 0.55 | 36.51 | 0*/0*/0* |
| 565 | TOE TET AUNG-63 | 3/3/3/U/U/2/2/5/5/6/5/5 | 39 | 10 | 3.90 | 4.00 | 2.00 | 6.00 | 1.45 | 37.16 | 5/10/16 |
| 566 | WINE NAY-7 | 12/15/1/7/11/15/14/14/1/U/10/10 | 110 | 11 | 10.00 | 11.00 | 1.00 | 15.00 | 5.08 | 50.79 | 10/20/20 |
| 567 | THEIN THAN YU | U/U/U/3/2/3/2/U/2/U/U/U | 12 | 5 | 2.40 | 2.00 | 2.00 | 3.00 | 0.55 | 22.82 | 0*/0*/0* |
| 568 | ENGIN PHYU-11 | U/U/U/U/3/5/3/2/1/U/U/U | 14 | 5 | 2.80 | 3.00 | 1.00 | 5.00 | 1.48 | 52.97 | 0*/0*/0* |
| 569 | SHWE NADI-117 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 570 | MA SHWE OO-777 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 571 | PYI PHYO TUN-3 | U/U/U/U/U/U/2/2/1/U/U/U | 5 | 3 | 1.67 | 2.00 | 1.00 | 2.00 | 0.58 | 34.64 | 0*/0*/0* |
| 572 | KAY TI-75 | U/U/3/23/15/24/4/2/3/1/U/U | 75 | 8 | 9.38 | 3.50 | 1.00 | 24.00 | 9.75 | 104.03 | 0*/0*/1 |
| 573 | SHWE MOE-2 | 3/2/2/2/2/2/U/2/1/U/1/1 | 18 | 10 | 1.80 | 2.00 | 1.00 | 3.00 | 0.63 | 35.14 | 1/2/2 |
| 574 | KO KO HTWE | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 575 | SHWE YI-82 | U/U/U/U/2/U/U/U/U/U/U/U | 2 | 1 | 2.00 | 2.00 | 2.00 | 2.00 | — | — | 0*/0*/0* |
| 576 | KAUNG PYI-2 | 6/12/30/20/16/7/U/U/U/U/U/U | 91 | 6 | 15.17 | 14.00 | 6.00 | 30.00 | 9.00 | 59.33 | 0*/0*/0* |
| 577 | KYAW BO HEIN | 2/3/2/2/2/3/4/4/5/2/4/2 | 35 | 12 | 2.92 | 2.50 | 2.00 | 5.00 | 1.08 | 37.15 | 2/6/8 |
| 578 | PHOO PHOO | 1/9/32/25/21/24/11/12/1/U/U/U | 136 | 9 | 15.11 | 12.00 | 1.00 | 32.00 | 10.95 | 72.45 | 0*/0*/0* |
| 579 | MIBA MYINTTAR-777 | 1/2/U/5/24/25/20/17/2/U/6/2 | 104 | 10 | 10.40 | 5.50 | 1.00 | 25.00 | 9.90 | 95.21 | 2/8/8 |
| 580 | CHIT PHYO AUNG-9 | 7/15/26/27/24/20/16/5/1/U/U/U | 141 | 9 | 15.67 | 16.00 | 1.00 | 27.00 | 9.54 | 60.89 | 0*/0*/0* |
| 581 | YATANARLIN | 5/8/19/25/29/29/22/20/1/1/U/U | 159 | 10 | 15.90 | 19.50 | 1.00 | 29.00 | 11.13 | 70.00 | 0*/0*/1 |
| 582 | NAING NAING-2 | 6/3/U/U/U/U/U/U/U/U/U/U | 9 | 2 | 4.50 | 4.50 | 3.00 | 6.00 | 2.12 | 47.14 | 0*/0*/0* |
| 583 | SOE THI HA-999 | 2/3/2/2/2/2/2/2/6/3/4/3 | 33 | 12 | 2.75 | 2.00 | 2.00 | 6.00 | 1.22 | 44.20 | 3/7/10 |
| 584 | AHR MAN PYAE-3 | 3/2/2/2/2/2/3/3/5/3/4/4 | 35 | 12 | 2.92 | 3.00 | 2.00 | 5.00 | 1.00 | 34.16 | 4/8/11 |
| 585 | SOE THI HA-9 | 2/3/2/2/1/2/4/3/4/4/2/3 | 32 | 12 | 2.67 | 2.50 | 1.00 | 4.00 | 0.98 | 36.93 | 3/5/9 |
| 586 | SOE THI HA-5 | 3/3/2/2/2/3/4/3/4/2/3/3 | 34 | 12 | 2.83 | 3.00 | 2.00 | 4.00 | 0.72 | 25.33 | 3/6/8 |
| 587 | YAN LIN KYAW-11 | 4/1/U/U/U/U/U/U/U/U/U/U | 5 | 2 | 2.50 | 2.50 | 1.00 | 4.00 | 2.12 | 84.85 | 0*/0*/0* |
| 588 | NGWE LA YAUNG | U/U/U/U/1/3/4/2/3/U/U/U | 13 | 5 | 2.60 | 3.00 | 1.00 | 4.00 | 1.14 | 43.85 | 0*/0*/0* |
| 589 | KAUNG SAN-1 | 11/14/34/28/33/35/42/35/14/10/27/10 | 293 | 12 | 24.42 | 27.50 | 10.00 | 42.00 | 11.80 | 48.32 | 10/37/46 |
| 590 | JUE JUE SAN-15 | U/U/U/2/3/4/4/3/4/3/U/U | 23 | 7 | 3.29 | 3.00 | 2.00 | 4.00 | 0.76 | 23.01 | 0*/0*/3 |
| 591 | JUE JUE SAN-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 592 | WINE NAY-333 | 2/U/13/11/13/U/1/6/U/U/11/10 | 67 | 8 | 8.38 | 10.50 | 1.00 | 13.00 | 4.78 | 57.06 | 10/20/21 |
| 593 | THIDAR AUNG-3 | 3/3/2/2/2/2/3/2/2/2/3/2 | 28 | 12 | 2.33 | 2.00 | 2.00 | 3.00 | 0.49 | 21.10 | 2/5/7 |
| 594 | PYAE PHYO HLAING-7 | U/U/U/U/3/6/4/4/3/U/U/U | 20 | 5 | 4.00 | 4.00 | 3.00 | 6.00 | 1.22 | 30.62 | 0*/0*/0* |
| 595 | PYAE PHYO MAUNG-41 | 2/3/2/1/U/2/3/4/6/2/2/3 | 30 | 11 | 2.73 | 2.00 | 1.00 | 6.00 | 1.35 | 49.44 | 3/5/7 |
| 596 | AUNG SU PAING | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 597 | AI AI | 10/11/31/28/13/8/32/18/2/U/U/U | 153 | 9 | 17.00 | 13.00 | 2.00 | 32.00 | 10.90 | 64.10 | 0*/0*/0* |
| 598 | PYAE HEIN HTET-9 | 1/3/4/2/4/4/2/1/3/U/4/3 | 31 | 11 | 2.82 | 3.00 | 1.00 | 4.00 | 1.17 | 41.44 | 3/7/7 |
| 599 | SOE THIDAR-3 | U/U/2/1/4/4/3/2/U/U/U/U | 16 | 6 | 2.67 | 2.50 | 1.00 | 4.00 | 1.21 | 45.41 | 0*/0*/0* |
| 600 | WIN YADANAR-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 601 | KAUNG PYI SONE-77 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 602 | NGWE TOE PWAR-7 | 3/2/2/2/3/4/4/4/4/5/3/2 | 38 | 12 | 3.17 | 3.00 | 2.00 | 5.00 | 1.03 | 32.52 | 2/5/10 |
| 603 | MOE KAUNG | U/U/U/U/U/U/5/U/U/U/U/U | 5 | 1 | 5.00 | 5.00 | 5.00 | 5.00 | — | — | 0*/0*/0* |
| 604 | TOE TAT AUNG-18 | 4/4/4/4/4/4/5/4/5/3/4/4 | 49 | 12 | 4.08 | 4.00 | 3.00 | 5.00 | 0.51 | 12.61 | 4/8/11 |
| 605 | HEIN | U/U/3/4/5/4/3/5/4/U/U/U | 28 | 7 | 4.00 | 4.00 | 3.00 | 5.00 | 0.82 | 20.41 | 0*/0*/0* |
| 606 | DANA HLAING-77 | 5/6/6/6/5/5/5/4/6/1/7/6 | 62 | 12 | 5.17 | 5.50 | 1.00 | 7.00 | 1.53 | 29.57 | 6/12/14 |
| 607 | SHAUNG SAN TUN-1 | 6/U/5/6/7/7/5/5/7/5/7/2 | 62 | 11 | 5.64 | 6.00 | 2.00 | 7.00 | 1.50 | 26.64 | 2/8/14 |
| 608 | HSU WAI PHYO-99 | U/U/1/1/1/2/2/1/2/3/2/U | 15 | 9 | 1.67 | 2.00 | 1.00 | 3.00 | 0.71 | 42.43 | 0*/2/5 |
| 609 | YADANAR TUN-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 610 | HSU WAI PHYO-63 | U/U/U/U/1/1/2/1/2/2/2/U | 11 | 7 | 1.57 | 2.00 | 1.00 | 2.00 | 0.53 | 34.02 | 0*/2/4 |
| 611 | SU WAI PHYO-27 | U/U/U/1/1/1/2/1/1/3/2/U | 12 | 8 | 1.50 | 1.00 | 1.00 | 3.00 | 0.76 | 50.40 | 0*/2/5 |
| 612 | AUNG PYAE SAN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 613 | DANA AHR MAN-3 | U/U/U/U/U/3/2/2/1/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 614 | YADANAR AYE | U/U/U/U/U/U/1/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 615 | PHYO HTET ZAW-1 | U/U/U/U/1/3/3/2/2/1/U/U | 12 | 6 | 2.00 | 2.00 | 1.00 | 3.00 | 0.89 | 44.72 | 0*/0*/1 |
| 616 | SHWE YATI LIN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 617 | TUN LIN YAUNG-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 618 | NGWE LIN YAUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 619 | NGWE LIN YAUNG-1 | U/U/U/U/U/1/2/2/2/U/U/U | 7 | 4 | 1.75 | 2.00 | 1.00 | 2.00 | 0.50 | 28.57 | 0*/0*/0* |
| 620 | AUNG THEIN TOE-3 | 3/3/4/1/3/U/2/1/3/U/U/U | 20 | 8 | 2.50 | 3.00 | 1.00 | 4.00 | 1.07 | 42.76 | 0*/0*/0* |
| 621 | SHWE TOE TOE-333 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 622 | YADANAR SOE-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 623 | TET LAN-61 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 624 | AUNG MYAT TUN-27 | 4/4/4/4/5/2/3/3/4/4/5/3 | 45 | 12 | 3.75 | 4.00 | 2.00 | 5.00 | 0.87 | 23.09 | 3/8/12 |
| 625 | PYI PHYO TUN-37 | U/U/U/U/2/2/1/2/1/U/U/U | 8 | 5 | 1.60 | 2.00 | 1.00 | 2.00 | 0.55 | 34.23 | 0*/0*/0* |
| 626 | YADANAR TOE TET WIN | 7/6/5/4/6/7/6/4/6/6/6/5 | 68 | 12 | 5.67 | 6.00 | 4.00 | 7.00 | 0.98 | 17.38 | 5/11/17 |
| 627 | PYI PHYO TUN-35 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 628 | NGWE ZIN YAW-2 | 1/1/1/U/U/2/1/1/2/1/U/U | 10 | 8 | 1.25 | 1.00 | 1.00 | 2.00 | 0.46 | 37.03 | 0*/0*/1 |
| 629 | SHWE HEIN SAN | 1/U/U/U/U/2/4/2/1/1/1/1 | 13 | 8 | 1.62 | 1.00 | 1.00 | 4.00 | 1.06 | 65.27 | 1/2/3 |
| 630 | AUNG PYI SONE-45 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 631 | AUNG TOE MYAT-1 | 1/U/U/U/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 632 | AUNG MYAT TUN-1 | 3/U/U/U/U/3/3/4/2/3/3/3 | 24 | 8 | 3.00 | 3.00 | 2.00 | 4.00 | 0.53 | 17.82 | 3/6/8 |
| 633 | THAN HTAY AUNG-567 | 3/2/2/3/4/3/3/3/4/3/3/2 | 35 | 12 | 2.92 | 3.00 | 2.00 | 4.00 | 0.67 | 22.92 | 2/5/8 |
| 634 | SHWE MINE TWAY | 3/5/2/3/2/2/1/2/2/4/2/U | 28 | 11 | 2.55 | 2.00 | 1.00 | 5.00 | 1.13 | 44.32 | 0*/2/6 |
| 635 | PYAE PHYO MAUNG-54 | 2/1/U/U/U/U/U/U/U/U/U/U | 3 | 2 | 1.50 | 1.50 | 1.00 | 2.00 | 0.71 | 47.14 | 0*/0*/0* |
| 636 | ZIN MIN THANT - 9 | 2/2/2/2/U/U/3/2/2/1/2/2 | 20 | 10 | 2.00 | 2.00 | 1.00 | 3.00 | 0.47 | 23.57 | 2/4/5 |
| 637 | TOE TET KYAW-99 | U/U/U/3/3/4/4/3/3/U/U/U | 20 | 6 | 3.33 | 3.00 | 3.00 | 4.00 | 0.52 | 15.49 | 0*/0*/0* |
| 638 | AUNG SU PAING-7 | U/U/U/U/3/3/1/2/2/U/2/2 | 15 | 7 | 2.14 | 2.00 | 1.00 | 3.00 | 0.69 | 32.20 | 2/4/4 |
| 639 | YA MIN THU | 1/U/U/U/U/U/6/6/7/U/U/U | 20 | 4 | 5.00 | 6.00 | 1.00 | 7.00 | 2.71 | 54.16 | 0*/0*/0* |
| 640 | DANA HLAING-22 | 6/3/2/2/3/1/2/2/U/U/U/8 | 29 | 9 | 3.22 | 2.00 | 1.00 | 8.00 | 2.28 | 70.73 | 8/8/8 |
| 641 | KAN KAUNG | 2/3/3/2/4/3/4/4/3/U/U/U | 28 | 9 | 3.11 | 3.00 | 2.00 | 4.00 | 0.78 | 25.13 | 0*/0*/0* |
| 642 | YAN KYAW AUNG-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 643 | PYI YADANAR KYAW | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 644 | MOE MOE AUNG-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 645 | SHWE MINGALA-7 | U/2/1/2/U/U/U/U/U/U/U/U | 5 | 3 | 1.67 | 2.00 | 1.00 | 2.00 | 0.58 | 34.64 | 0*/0*/0* |
| 646 | SOE HLAING MOE-7 | U/U/U/U/U/1/2/1/U/U/U/U | 4 | 3 | 1.33 | 1.00 | 1.00 | 2.00 | 0.58 | 43.30 | 0*/0*/0* |
| 647 | PYI PHYO AUNG-7 | U/U/U/1/1/2/3/2/2/U/U/U | 11 | 6 | 1.83 | 2.00 | 1.00 | 3.00 | 0.75 | 41.06 | 0*/0*/0* |
| 648 | SHWE YI-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 649 | YADANAR WIN-5 | 3/U/U/U/U/U/U/U/U/U/U/U | 3 | 1 | 3.00 | 3.00 | 3.00 | 3.00 | — | — | 0*/0*/0* |
| 650 | SOE THI HA | 2/3/2/1/1/3/1/3/5/2/2/4 | 29 | 12 | 2.42 | 2.00 | 1.00 | 5.00 | 1.24 | 51.31 | 4/6/8 |
| 651 | PYAE PHYO MAUNG-555 | U/1/2/2/1/2/U/U/U/U/U/U | 8 | 5 | 1.60 | 2.00 | 1.00 | 2.00 | 0.55 | 34.23 | 0*/0*/0* |
| 652 | SOE THIDAR | 1/1/6/4/4/3/4/4/3/U/3/4 | 37 | 11 | 3.36 | 4.00 | 1.00 | 6.00 | 1.43 | 42.61 | 4/7/7 |
| 653 | MYAT MYAT AUNG-50 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 654 | TOE TAT AUNG-3 | 2/2/1/2/2/2/2/1/1/1/1/1 | 18 | 12 | 1.50 | 1.50 | 1.00 | 2.00 | 0.52 | 34.82 | 1/2/3 |
| 655 | HSU YADANAR LIN | U/U/U/6/12/3/10/7/U/U/U/U | 38 | 5 | 7.60 | 7.00 | 3.00 | 12.00 | 3.51 | 46.15 | 0*/0*/0* |
| 656 | PYAE PHYO MAUNG-14 | 2/3/1/3/3/2/5/3/5/3/2/3 | 35 | 12 | 2.92 | 3.00 | 1.00 | 5.00 | 1.16 | 39.93 | 3/5/8 |
| 657 | THAN HTAY AUNG-360 | 3/2/2/2/3/2/4/4/5/2/2/4 | 35 | 12 | 2.92 | 2.50 | 2.00 | 5.00 | 1.08 | 37.15 | 4/6/8 |
| 658 | MFV.AUNG LWIN LWIN ZAW-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 659 | FV.PHYO MYAT CHAN THAR | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 660 | FV. AUNG SEIN LWIN-555 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 661 | FV.MOE MOE LWIN-36 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 662 | FV. MYO THU HTIKE-45 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 663 | FV. HEIN LIN PAING | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 664 | FV. KHINE TUN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 665 | FV. SEIN PWAR AUNG-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 666 | FV. LIN PHYO AUNG-9 | 2/3/1/2/2/1/3/3/3/U/U/U | 20 | 9 | 2.22 | 2.00 | 1.00 | 3.00 | 0.83 | 37.50 | 0*/0*/0* |
| 667 | FV. LIN THIDAR AUNG-1 | U/U/U/U/U/U/U/U/1/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 668 | FV. LIN SANDAR AUNG-56 | U/1/2/2/3/1/1/U/2/U/U/U | 12 | 7 | 1.71 | 2.00 | 1.00 | 3.00 | 0.76 | 44.10 | 0*/0*/0* |
| 669 | FV. KYAW KHINE TOE-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 670 | FV. KYAW KHINE TOE-37 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 671 | FV. THU KHA MAUNG-12 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 672 | FV. TOE LWIN LWIN ZAW | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 673 | FV. TOE TOE LWIN-34 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 674 | FV. TOE TOE LWIN-59 | U/U/U/U/U/U/1/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 675 | FV. TOE TOE LWIN-99 | U/U/2/1/2/1/U/U/U/U/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/0* |
| 676 | FV.SEIN PHYO AUNG-11 | 2/3/1/3/1/2/1/2/2/1/U/1 | 19 | 11 | 1.73 | 2.00 | 1.00 | 3.00 | 0.79 | 45.52 | 1/1/2 |
| 677 | FV. YADANAR HTAY-11 | 1/4/1/1/U/1/1/1/2/U/U/U | 12 | 8 | 1.50 | 1.00 | 1.00 | 4.00 | 1.07 | 71.27 | 0*/0*/0* |
| 678 | YADANAR HTAY-45 | 2/1/1/2/2/U/2/3/2/U/U/U | 15 | 8 | 1.88 | 2.00 | 1.00 | 3.00 | 0.64 | 34.18 | 0*/0*/0* |
| 679 | FV. HTOO HTET AUNG-81 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 680 | FV. AUNG THANT ZIN-216 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 681 | FV. AUNG THANT ZIN-225 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 682 | FV. AUNG THANT ZIN-243 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 683 | FV. AUNG THANT ZIN-333 | U/U/2/3/2/4/3/2/5/U/U/U | 21 | 7 | 3.00 | 3.00 | 2.00 | 5.00 | 1.15 | 38.49 | 0*/0*/0* |
| 684 | FV. AUNG THANT ZIN-252 | U/U/U/U/U/2/1/U/U/U/U/U | 3 | 2 | 1.50 | 1.50 | 1.00 | 2.00 | 0.71 | 47.14 | 0*/0*/0* |
| 685 | FV.SHWE ZIN YAW-108 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 686 | FV.SHWE ZIN YAW-207 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 687 | FV. MYAT PHYO AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 688 | FV. PHYO PWINT AUNG-555 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 689 | MFV. KHINE MYAT WIN | U/U/U/U/U/U/1/U/1/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 690 | FV. MYA SEIN AUNG-15 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 691 | FV. LINN MYAT KYAW-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 692 | FV. MYA SEIN AUNG-808 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 693 | FV. HTOO HTET AUNG-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 694 | FV. HTOO HTET AUNG -27 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 695 | FV. HTOO HTET AUNG-99 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 696 | FV. AUNG ZAY YAR MIN-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 697 | FV. TUN LIN AUNG-24 | U/U/U/U/U/1/1/U/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 698 | MYAT MYAT OO-198 | 1/2/1/2/2/2/4/2/2/U/U/2 | 20 | 10 | 2.00 | 2.00 | 1.00 | 4.00 | 0.82 | 40.82 | 2/2/2 |
| 699 | FV. MYAT MYAT OO-189 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 700 | FV. MYAT MYAT OO-225 | 3/2/1/2/2/2/3/2/3/U/U/U | 20 | 9 | 2.22 | 2.00 | 1.00 | 3.00 | 0.67 | 30.00 | 0*/0*/0* |
| 701 | FV. MYAT MYAT OO-261 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 702 | MYAT MYAT OO-117 | 2/2/2/1/2/2/1/2/4/U/U/U | 18 | 9 | 2.00 | 2.00 | 1.00 | 4.00 | 0.87 | 43.30 | 0*/0*/0* |
| 703 | FV. KHINE MYAT WIN-1 | U/U/1/2/3/U/U/U/U/U/U/U | 6 | 3 | 2.00 | 2.00 | 1.00 | 3.00 | 1.00 | 50.00 | 0*/0*/0* |
| 704 | FV.ABC-11 | U/U/U/3/U/U/U/U/U/U/U/U | 3 | 1 | 3.00 | 3.00 | 3.00 | 3.00 | — | — | 0*/0*/0* |
| 705 | FV.ABC-99 | U/1/1/3/3/3/4/2/3/U/U/U | 20 | 8 | 2.50 | 3.00 | 1.00 | 4.00 | 1.07 | 42.76 | 0*/0*/0* |
| 706 | MFV. AUNG SU MON-57 | U/U/U/U/U/1/1/2/2/1/U/U | 7 | 5 | 1.40 | 1.00 | 1.00 | 2.00 | 0.55 | 39.12 | 0*/0*/1 |
| 707 | FV. ZAW TA KHON | U/U/U/U/U/U/1/1/1/U/U/U | 3 | 3 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 708 | FV. TUN LIN AUNG-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 709 | MFV. TUN LIN AUNG-32 | U/U/U/U/U/U/1/U/1/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 710 | FV. PHYO KYAW KYAW-54 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 711 | FV. PHYO KYAW KYAW-72 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 712 | FV. PHYO KYAW KYAW-108 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 713 | FV. HTAR WARA MYAT AUNG-6 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 714 | FV. MYO MYINT HLAING | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 715 | FV. HTAR WARA MYAT AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 716 | FV. HTAR WARA MYAT AUNG-8 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 717 | FV. HTAR WARA MYAT AUNG-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 718 | FV. HTOO PWAR AUNG-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 719 | FV. HTOO PWAR AUNG-6 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 720 | FV. HTOO PAING AUNG-6 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 721 | FV. ANNAWAR AUNG-8 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 722 | FV. HTAR WARA PWAR AUNG-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 723 | FV. NAING NAING | U/U/U/1/2/U/2/3/1/U/U/U | 9 | 5 | 1.80 | 2.00 | 1.00 | 3.00 | 0.84 | 46.48 | 0*/0*/0* |
| 724 | FV. SHWE TOE YIN | U/U/2/1/2/1/2/2/3/1/U/U | 14 | 8 | 1.75 | 2.00 | 1.00 | 3.00 | 0.71 | 40.41 | 0*/0*/0* |
| 725 | FV. DANA AUNG-6 | U/U/1/2/1/1/2/3/2/U/U/U | 12 | 7 | 1.71 | 2.00 | 1.00 | 3.00 | 0.76 | 44.10 | 0*/0*/0* |
| 726 | FV. DANA AUNG-15 | U/U/2/1/1/U/2/3/3/U/U/U | 12 | 6 | 2.00 | 2.00 | 1.00 | 3.00 | 0.89 | 44.72 | 0*/0*/0* |
| 727 | MV. TET HTET PAING-888 | U/U/1/U/1/U/U/2/2/U/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/0* |
| 728 | FV.NGWE PIN LAE-152 | U/U/U/U/2/U/2/U/U/U/U/U | 4 | 2 | 2.00 | 2.00 | 2.00 | 2.00 | 0.00 | 0.00 | 0*/0*/0* |
| 729 | FV. KHINE LIN SOE-27 | U/U/U/2/2/2/2/2/3/U/U/U | 13 | 6 | 2.17 | 2.00 | 2.00 | 3.00 | 0.41 | 18.84 | 0*/0*/0* |
| 730 | FV. CHAN MYAE KYAW | U/1/1/1/1/U/2/U/2/U/U/U | 8 | 6 | 1.33 | 1.00 | 1.00 | 2.00 | 0.52 | 38.73 | 0*/0*/0* |
| 731 | FV. MOE SANDAR AUNG-1 | U/3/3/4/4/3/4/3/2/U/U/U | 26 | 8 | 3.25 | 3.00 | 2.00 | 4.00 | 0.71 | 21.76 | 0*/0*/0* |
| 732 | FV. AUNG MOE THEIN-5 | 1/2/U/U/U/U/U/1/2/U/U/1 | 7 | 5 | 1.40 | 1.00 | 1.00 | 2.00 | 0.55 | 39.12 | 1/1/1 |
| 733 | FV. KYAW SAN LIN-43 | U/4/3/4/U/6/3/4/3/U/U/U | 27 | 7 | 3.86 | 4.00 | 3.00 | 6.00 | 1.07 | 27.72 | 0*/0*/0* |
| 734 | FV. CHAN MYAE NAING | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 735 | FV. CHAN MYAE NAING-1 | U/U/U/1/2/2/1/3/2/U/U/U | 11 | 6 | 1.83 | 2.00 | 1.00 | 3.00 | 0.75 | 41.06 | 0*/0*/0* |
| 736 | FV. KHINE LIN SOE-36 | U/U/2/1/1/1/1/2/2/U/U/U | 10 | 7 | 1.43 | 1.00 | 1.00 | 2.00 | 0.53 | 37.42 | 0*/0*/0* |
| 737 | KHINE LIN SOE-106 | 2/3/2/3/3/3/1/1/2/1/U/1 | 22 | 11 | 2.00 | 2.00 | 1.00 | 3.00 | 0.89 | 44.72 | 1/1/1 |
| 738 | MFV. KHINE LIN SOE-333 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 739 | FV.KHINE LIN SOE-39 | U/U/U/U/U/1/1/3/2/U/U/U | 7 | 4 | 1.75 | 1.50 | 1.00 | 3.00 | 0.96 | 54.71 | 0*/0*/0* |
| 740 | WAI YAN AUNG-20 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 741 | FV. LIN PO PO AUNG -1 | 2/1/1/2/2/U/2/2/U/U/U/1 | 13 | 8 | 1.62 | 2.00 | 1.00 | 2.00 | 0.52 | 31.85 | 1/1/1 |
| 742 | FV. LIN PO PO AUNG -3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 743 | FV. LIN PO PO AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 744 | FV. LIN PO PO AUNG -5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 745 | LIN HTOO AUNG-1 | 1/2/2/2/U/2/2/1/1/U/U/U | 13 | 8 | 1.62 | 2.00 | 1.00 | 2.00 | 0.52 | 31.85 | 0*/0*/0* |
| 746 | FV. LINN HTOO AUNG-2 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 747 | FV. LINN HTOO AUNG-2 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 748 | FV. TET HTET PAING-12 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 749 | FV. TET HTET PAING-111 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 750 | FV. TET HTET PAING-555 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 751 | FV. TET HTET PAING-10 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 752 | FV. AUNG THU ZAW-142 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 753 | FV. AUNG THU ZAW-144 | U/U/U/U/U/U/3/4/U/U/U/U | 7 | 2 | 3.50 | 3.50 | 3.00 | 4.00 | 0.71 | 20.20 | 0*/0*/0* |
| 754 | AUNG THU ZAW-333 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 755 | FV. AUNG THU ZAW-369 | U/1/2/3/2/1/U/U/2/U/U/U | 11 | 6 | 1.83 | 2.00 | 1.00 | 3.00 | 0.75 | 41.06 | 0*/0*/0* |
| 756 | AUNG THU ZAW-555 | 4/2/U/U/U/U/2/1/2/U/U/2 | 13 | 6 | 2.17 | 2.00 | 1.00 | 4.00 | 0.98 | 45.38 | 2/2/2 |
| 757 | FV. AUNG THU ZAW-123 | U/U/U/U/U/4/3/3/2/U/U/U | 12 | 4 | 3.00 | 3.00 | 2.00 | 4.00 | 0.82 | 27.22 | 0*/0*/0* |
| 758 | FV. KYAW KHINE TOE-11 | 2/4/3/4/2/4/4/4/4/1/U/1 | 33 | 11 | 3.00 | 4.00 | 1.00 | 4.00 | 1.26 | 42.16 | 1/1/2 |
| 759 | FV. LINN THIDAR AUNG-9 | 3/3/2/2/2/2/2/3/2/1/U/U | 22 | 10 | 2.20 | 2.00 | 1.00 | 3.00 | 0.63 | 28.75 | 0*/0*/0* |
| 760 | FV. LIN SANDAR AUNG-5 | 1/3/1/U/U/1/U/U/3/U/U/U | 9 | 5 | 1.80 | 1.00 | 1.00 | 3.00 | 1.10 | 60.86 | 0*/0*/0* |
| 761 | FV. TUN LIN AUNG-16 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 762 | FV.AUNG SU MON-29 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 763 | DANA ARR MAN-18 | U/1/2/1/2/1/2/3/2/U/U/U | 14 | 8 | 1.75 | 2.00 | 1.00 | 3.00 | 0.71 | 40.41 | 0*/0*/0* |
| 764 | FV.SOE SAN AUNG-1 | U/U/1/U/2/U/1/U/2/U/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/0* |
| 765 | FV. NILAR | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 766 | AUNG PYAE PHYO-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 767 | FV. AUNG CHIT KHIN-27 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 768 | FV. AUNG THU KHA-102 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 769 | FV. AUNG THU KHA-106 | 1/1/1/1/1/U/2/1/2/U/U/U | 10 | 8 | 1.25 | 1.00 | 1.00 | 2.00 | 0.46 | 37.03 | 0*/0*/0* |
| 770 | FV. AUNG THU KHA-11 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 771 | AYE YAR NADI-88 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 772 | SHWE WIN TOE | 3/U/U/U/U/U/U/U/U/U/U/U | 3 | 1 | 3.00 | 3.00 | 3.00 | 3.00 | — | — | 0*/0*/0* |
| 773 | WAI YAN AUNG-59 | U/U/U/1/2/1/2/2/1/U/U/U | 9 | 6 | 1.50 | 1.50 | 1.00 | 2.00 | 0.55 | 36.51 | 0*/0*/0* |
| 774 | FV. MYO MYINT THEIN | U/U/U/U/1/U/2/3/2/1/U/U | 9 | 5 | 1.80 | 2.00 | 1.00 | 3.00 | 0.84 | 46.48 | 0*/0*/0* |
| 775 | FV. KHINE TUN KHINE-5 | U/U/U/1/2/U/2/3/3/U/U/U | 11 | 5 | 2.20 | 2.00 | 1.00 | 3.00 | 0.84 | 38.03 | 0*/0*/0* |
| 776 | FV. AUNG THU ZAW-145 | U/3/1/3/2/1/U/U/2/U/U/U | 12 | 6 | 2.00 | 2.00 | 1.00 | 3.00 | 0.89 | 44.72 | 0*/0*/0* |
| 777 | MYAT MYAT OO-279 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 778 | FV. MYAT WIN HEIN-27 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 779 | HNIN WAI LIN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 780 | FV.HNIN WAI LIN-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 781 | MYAT WIN THEIN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 782 | FV. MYAT WIN THEIN-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 783 | FV. MYAT WIN HEIN-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 784 | FV. NGWE TOE-72 | 3/2/U/3/3/3/3/3/2/U/U/U | 22 | 8 | 2.75 | 3.00 | 2.00 | 3.00 | 0.46 | 16.83 | 0*/0*/0* |
| 785 | AUNG SU MON-45 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 786 | FV. PYI PHYO TUN-6 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 787 | MV.PYI PHYO TUN-10 | U/U/U/1/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 788 | FV.SEIN PHYO AUNG-1 | U/U/2/3/1/4/1/2/1/U/U/1 | 15 | 8 | 1.88 | 1.50 | 1.00 | 4.00 | 1.13 | 60.05 | 1/1/1 |
| 789 | FV. MYINT MYAT THEIN-555 | 3/3/2/2/3/3/4/3/3/1/U/1 | 28 | 11 | 2.55 | 3.00 | 1.00 | 4.00 | 0.93 | 36.70 | 1/1/1 |
| 790 | FV. MYINT MYAT HEIN-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 791 | FV.YADANAR HTAY-5 | U/1/2/3/1/2/1/1/2/U/U/1 | 14 | 9 | 1.56 | 1.00 | 1.00 | 3.00 | 0.73 | 46.70 | 1/1/1 |
| 792 | FV.KYAW ZIN WIN-126 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 793 | FV. AUNG THEIK DI-9 | U/U/1/2/2/2/2/1/3/U/U/U | 13 | 7 | 1.86 | 2.00 | 1.00 | 3.00 | 0.69 | 37.16 | 0*/0*/0* |
| 794 | SEIN LIN HTIKE-18 | U/U/1/2/2/U/1/1/2/U/U/U | 9 | 6 | 1.50 | 1.50 | 1.00 | 2.00 | 0.55 | 36.51 | 0*/0*/0* |
| 795 | KYAUK NI MAW-888 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 796 | YE MYAT THU -1 | 2/4/5/4/3/6/4/5/5/U/U/U | 38 | 9 | 4.22 | 4.00 | 2.00 | 6.00 | 1.20 | 28.46 | 0*/0*/0* |
| 797 | KYAW SAN LIN-34 | 4/3/4/3/3/2/3/5/4/U/U/U | 31 | 9 | 3.44 | 3.00 | 2.00 | 5.00 | 0.88 | 25.60 | 0*/0*/0* |
| 798 | MOE SANDAR AUNG-27 | U/3/2/2/3/4/3/4/3/U/U/U | 24 | 8 | 3.00 | 3.00 | 2.00 | 4.00 | 0.76 | 25.20 | 0*/0*/0* |
| 799 | AUNG THEIN SOE-5 | 2/2/U/2/3/5/4/4/3/1/U/U | 26 | 9 | 2.89 | 3.00 | 1.00 | 5.00 | 1.27 | 43.94 | 0*/0*/0* |
| 800 | KHINE LIN SOE-54 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 801 | SU MYAT MOE-27 | U/1/3/2/3/3/4/3/3/U/U/U | 22 | 8 | 2.75 | 3.00 | 1.00 | 4.00 | 0.89 | 32.23 | 0*/0*/0* |
| 802 | PHYO THANDAR AUNG-11 | U/2/2/3/3/3/3/4/3/U/U/U | 23 | 8 | 2.88 | 3.00 | 2.00 | 4.00 | 0.64 | 22.29 | 0*/0*/0* |
| 803 | AUNG MYINT MYAT-54 | 3/4/2/3/3/3/3/2/2/U/U/2 | 27 | 10 | 2.70 | 3.00 | 2.00 | 4.00 | 0.67 | 25.00 | 2/2/2 |
| 804 | YADANAR PHYO-11 | U/2/2/2/4/4/4/3/3/U/U/U | 24 | 8 | 3.00 | 3.00 | 2.00 | 4.00 | 0.93 | 30.86 | 0*/0*/0* |
| 805 | PHOE LA PYAE | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 806 | AUNG MOE THAN-3 | U/3/2/2/3/5/4/3/3/U/U/U | 25 | 8 | 3.12 | 3.00 | 2.00 | 5.00 | 0.99 | 31.71 | 0*/0*/0* |
| 807 | SEIN PHYO AUNG-25 | U/2/2/3/2/U/U/U/U/U/U/U | 9 | 4 | 2.25 | 2.00 | 2.00 | 3.00 | 0.50 | 22.22 | 0*/0*/0* |
| 808 | SU KHA TIN | 3/5/1/4/3/4/3/2/2/U/U/U | 27 | 9 | 3.00 | 3.00 | 1.00 | 5.00 | 1.22 | 40.82 | 0*/0*/0* |
| 809 | TOE LIN SHEIN | 2/4/1/1/1/U/U/U/U/U/U/U | 9 | 5 | 1.80 | 1.00 | 1.00 | 4.00 | 1.30 | 72.44 | 0*/0*/0* |
| 810 | KYAW SAN LIN-45 | U/U/2/U/U/1/4/3/1/U/U/U | 11 | 5 | 2.20 | 2.00 | 1.00 | 4.00 | 1.30 | 59.27 | 0*/0*/0* |
| 811 | KYAW SAN LIN-25 | U/U/U/2/2/3/3/5/1/U/U/U | 16 | 6 | 2.67 | 2.50 | 1.00 | 5.00 | 1.37 | 51.23 | 0*/0*/0* |
| 812 | AUNG WIN HEIN - 7 | 3/3/3/3/3/3/3/3/2/U/U/U | 26 | 9 | 2.89 | 3.00 | 2.00 | 3.00 | 0.33 | 11.54 | 0*/0*/0* |
| 813 | THIDAR | U/2/2/4/3/4/4/4/4/U/U/U | 27 | 8 | 3.38 | 4.00 | 2.00 | 4.00 | 0.92 | 27.14 | 0*/0*/0* |
| 814 | HLAING HLAING TOE-17 | 1/2/U/1/2/1/1/U/1/U/U/U | 9 | 7 | 1.29 | 1.00 | 1.00 | 2.00 | 0.49 | 37.95 | 0*/0*/0* |
| 815 | AUNG TUN OO | U/U/1/3/2/1/2/2/2/U/U/U | 13 | 7 | 1.86 | 2.00 | 1.00 | 3.00 | 0.69 | 37.16 | 0*/0*/0* |
| 816 | SHWE YI-1 | 2/2/2/1/1/2/3/2/4/U/U/1 | 20 | 10 | 2.00 | 2.00 | 1.00 | 4.00 | 0.94 | 47.14 | 1/1/1 |
| 817 | KHINE LIN SOE-21 | U/1/2/1/2/2/3/2/3/U/U/U | 16 | 8 | 2.00 | 2.00 | 1.00 | 3.00 | 0.76 | 37.80 | 0*/0*/0* |
| 818 | KHINE LIN SOE-25 | U/2/2/2/1/2/3/2/3/1/U/U | 18 | 9 | 2.00 | 2.00 | 1.00 | 3.00 | 0.71 | 35.36 | 0*/0*/0* |
| 819 | CHAN MYAE NAING-5 | U/U/2/2/1/2/4/2/2/U/U/U | 15 | 7 | 2.14 | 2.00 | 1.00 | 4.00 | 0.90 | 41.99 | 0*/0*/0* |
| 820 | KHINE LIN SOE-243 | 2/2/3/1/1/U/2/2/1/U/U/1 | 15 | 9 | 1.67 | 2.00 | 1.00 | 3.00 | 0.71 | 42.43 | 1/1/1 |
| 821 | TOE TOE AUNG-2 | 4/4/1/5/6/6/5/4/4/U/U/U | 39 | 9 | 4.33 | 4.00 | 1.00 | 6.00 | 1.50 | 34.62 | 0*/0*/0* |
| 822 | NGWE ZIN YAW-135 | 1/3/2/3/U/2/1/2/1/U/U/1 | 16 | 9 | 1.78 | 2.00 | 1.00 | 3.00 | 0.83 | 46.88 | 1/1/1 |
| 823 | KHINE ZIN YAW-999 | 3/2/2/3/1/1/1/2/2/U/U/1 | 18 | 10 | 1.80 | 2.00 | 1.00 | 3.00 | 0.79 | 43.82 | 1/1/1 |
| 824 | SHWE YI-52 | U/U/1/2/1/U/U/U/U/U/U/U | 4 | 3 | 1.33 | 1.00 | 1.00 | 2.00 | 0.58 | 43.30 | 0*/0*/0* |
| 825 | NGWE ZIN YAW-225 | U/2/1/2/U/U/3/2/2/U/U/U | 12 | 6 | 2.00 | 2.00 | 1.00 | 3.00 | 0.63 | 31.62 | 0*/0*/0* |
| 826 | NGWE ZIN YAW-95 | 3/2/1/U/3/3/1/1/U/U/U/U | 14 | 7 | 2.00 | 2.00 | 1.00 | 3.00 | 1.00 | 50.00 | 0*/0*/0* |
| 827 | NGWE ZIN YAW-115 | U/2/1/U/2/U/1/U/U/U/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/0* |
| 828 | SHINE HTET KYAW | U/U/U/1/3/3/5/3/3/U/U/U | 18 | 6 | 3.00 | 3.00 | 1.00 | 5.00 | 1.26 | 42.16 | 0*/0*/0* |
| 829 | CHAN MYAE NAING-7 | U/1/1/2/1/2/1/2/3/U/U/U | 13 | 8 | 1.62 | 1.50 | 1.00 | 3.00 | 0.74 | 45.79 | 0*/0*/0* |
| 830 | AUNG PHYO HLAING-9 | 6/4/2/3/3/4/4/4/5/1/U/2 | 38 | 11 | 3.45 | 4.00 | 1.00 | 6.00 | 1.44 | 41.68 | 2/2/2 |
| 831 | TOE TET PWAR | 3/4/3/3/3/3/3/3/3/1/U/1 | 30 | 11 | 2.73 | 3.00 | 1.00 | 4.00 | 0.90 | 33.17 | 1/1/1 |
| 832 | SHWE YI-440 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 833 | SEIN PHYO AUNG-81 | U/U/1/2/3/4/4/4/3/U/U/U | 21 | 7 | 3.00 | 3.00 | 1.00 | 4.00 | 1.15 | 38.49 | 0*/0*/0* |
| 834 | ANNAWAR SOE-36 | U/U/U/U/U/U/4/3/2/U/U/U | 9 | 3 | 3.00 | 3.00 | 2.00 | 4.00 | 1.00 | 33.33 | 0*/0*/0* |
| 835 | TOE TOE HLAING-1 | U/U/U/1/3/4/4/3/2/U/U/U | 17 | 6 | 2.83 | 3.00 | 1.00 | 4.00 | 1.17 | 41.26 | 0*/0*/0* |
| 836 | TOE TOE HLAING-27 | 2/4/2/3/3/4/5/4/1/U/U/2 | 30 | 10 | 3.00 | 3.00 | 1.00 | 5.00 | 1.25 | 41.57 | 2/2/2 |
| 837 | SEIN LIN HTIKE-25 | U/U/U/1/3/4/4/3/2/U/U/U | 17 | 6 | 2.83 | 3.00 | 1.00 | 4.00 | 1.17 | 41.26 | 0*/0*/0* |
| 838 | EI SU AUNG-24 | 1/4/3/3/2/3/2/3/3/U/U/U | 24 | 9 | 2.67 | 3.00 | 1.00 | 4.00 | 0.87 | 32.48 | 0*/0*/0* |
| 839 | MYAT MYAT PHYO-99 | 5/6/4/4/5/7/6/4/2/U/U/2 | 45 | 10 | 4.50 | 4.50 | 2.00 | 7.00 | 1.65 | 36.66 | 2/2/2 |
| 840 | SHWE YI-880 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 841 | SU MYAT MOE-36 | U/2/2/3/3/4/3/3/3/U/U/U | 23 | 8 | 2.88 | 3.00 | 2.00 | 4.00 | 0.64 | 22.29 | 0*/0*/0* |
| 842 | MON MYAT OO-3 | U/U/U/1/U/U/U/U/2/1/U/U | 4 | 3 | 1.33 | 1.00 | 1.00 | 2.00 | 0.58 | 43.30 | 0*/0*/1 |
| 843 | ZIN MIN THANT-3 | 1/1/2/1/2/2/2/1/U/1/1/1 | 15 | 11 | 1.36 | 1.00 | 1.00 | 2.00 | 0.50 | 37.00 | 1/2/3 |
| 844 | AUNG WIN PHYO-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 845 | ZAW LIN HTET | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 846 | KHINE KHINE SAN-2 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 847 | KHINE KHINE SAN-7 | 1/3/2/4/U/1/U/U/U/U/U/U | 11 | 5 | 2.20 | 2.00 | 1.00 | 4.00 | 1.30 | 59.27 | 0*/0*/0* |
| 848 | FV.DANA HLAING-74 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 849 | KHAING KHAING SAN-2 | U/2/2/2/2/2/2/1/3/U/U/U | 16 | 8 | 2.00 | 2.00 | 1.00 | 3.00 | 0.53 | 26.73 | 0*/0*/0* |
| 850 | AUNG SU PAING-9 | 1/3/1/1/3/4/2/2/2/1/2/2 | 24 | 12 | 2.00 | 2.00 | 1.00 | 4.00 | 0.95 | 47.67 | 2/4/5 |
| 851 | AUNG TINE KYAW | U/2/3/2/3/3/2/3/2/1/4/2 | 27 | 11 | 2.45 | 2.00 | 1.00 | 4.00 | 0.82 | 33.42 | 2/6/7 |
| 852 | NGAR MIN | 1/U/U/U/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 853 | PYAE SONE PHYO | U/U/U/U/U/U/U/2/3/2/2/U | 9 | 4 | 2.25 | 2.00 | 2.00 | 3.00 | 0.50 | 22.22 | 0*/1/4 |
| 854 | KYAW SHU YA-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 855 | FV.TET HTET PAING-333 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 856 | TET HTET PAING-777 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 857 | FV. SU MYAT KHAING-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 858 | FV. PIN LAE AKARI-04 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 859 | FV. PIN LAE AKARI-168 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 860 | FV. PIN LAE AIKRI-09 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 861 | AUNG TOE MYAT-18 | 2/2/2/1/4/1/1/3/2/4/2/2 | 26 | 12 | 2.17 | 2.00 | 1.00 | 4.00 | 1.03 | 47.53 | 2/4/8 |
| 862 | MIN MIN TOE-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 863 | ANNAWAR SOE-16 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 864 | SOE THI HA-99 | 2/2/3/4/1/1/4/3/4/2/3/2 | 31 | 12 | 2.58 | 2.50 | 1.00 | 4.00 | 1.08 | 41.95 | 2/5/7 |
| 865 | FV.SEIN PHYO AUNG-52 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 866 | WINE NAY-9 | 12/15/13/13/6/13/14/8/1/U/8/9 | 112 | 11 | 10.18 | 12.00 | 1.00 | 15.00 | 4.21 | 41.39 | 9/17/17 |
| 867 | HTIKE LIN AUNG-1 | 1/3/1/3/2/2/2/2/3/2/2/2 | 25 | 12 | 2.08 | 2.00 | 1.00 | 3.00 | 0.67 | 32.09 | 2/4/6 |
| 868 | FV. AUNG THEIN SOE-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 869 | FV. SWE SWE MYAT | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 870 | HTET MYAT AUNG-9 | 2/2/2/1/3/2/2/4/1/U/1/1 | 21 | 11 | 1.91 | 2.00 | 1.00 | 4.00 | 0.94 | 49.44 | 1/2/2 |
| 871 | FV. ZAY YAR AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 872 | AUNG PYAE SONE-999 | 2/3/2/2/2/2/3/3/3/U/2/4 | 28 | 11 | 2.55 | 2.00 | 2.00 | 4.00 | 0.69 | 27.01 | 4/6/6 |
| 873 | AUNG MYAT TUN-18 | 1/4/4/5/3/3/3/1/2/U/1/3 | 30 | 11 | 2.73 | 3.00 | 1.00 | 5.00 | 1.35 | 49.44 | 3/4/4 |
| 874 | FV. LUCKY AUNG-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 875 | FV. HINN THAZIN AUNG-27 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 876 | THIDAR AUNG | U/1/2/3/2/1/3/2/2/2/2/2 | 22 | 11 | 2.00 | 2.00 | 1.00 | 3.00 | 0.63 | 31.62 | 2/4/6 |
| 877 | FV. MYO THU HTIKE-36 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 878 | FV. MYAT THAN YUN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 879 | NGWE PIN LAE-165 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 880 | MYO MYAT AUNG-5 | U/U/2/U/U/U/U/U/U/U/U/U | 2 | 1 | 2.00 | 2.00 | 2.00 | 2.00 | — | — | 0*/0*/0* |
| 881 | TET LAN-36 | U/1/2/3/3/3/3/2/2/3/3/3 | 28 | 11 | 2.55 | 3.00 | 1.00 | 3.00 | 0.69 | 27.01 | 3/6/8 |
| 882 | FV. MOE KAUNG KIN-75 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 883 | HTIKE THU SAN-7 | U/U/U/4/7/8/3/2/1/U/U/U | 25 | 6 | 4.17 | 3.50 | 1.00 | 8.00 | 2.79 | 66.88 | 0*/0*/0* |
| 884 | KAUNG PYAE SONE | U/2/2/1/2/U/3/3/2/1/2/2 | 20 | 10 | 2.00 | 2.00 | 1.00 | 3.00 | 0.67 | 33.33 | 2/4/5 |
| 885 | HTIKE THU SAN-27 | U/U/U/U/U/3/2/3/2/U/U/U | 10 | 4 | 2.50 | 2.50 | 2.00 | 3.00 | 0.58 | 23.09 | 0*/0*/0* |
| 886 | FV. HTOO HTET AUNG-999 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 887 | AUNG NAING THU-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 888 | SHWE YI-23 | U/1/1/2/3/5/4/3/4/U/U/U | 23 | 8 | 2.88 | 3.00 | 1.00 | 5.00 | 1.46 | 50.70 | 0*/0*/0* |
| 889 | FV. HTAY HTAY-73 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 890 | FV. ANAWAR HLWAN-995 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 891 | A 997 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 892 | SHWE MING TWAY-7 | U/U/1/2/1/3/1/U/U/U/2/2 | 12 | 7 | 1.71 | 2.00 | 1.00 | 3.00 | 0.76 | 44.10 | 2/4/4 |
| 893 | PYAE PHYO TUN-31 | U/U/U/1/2/2/2/1/2/U/U/U | 10 | 6 | 1.67 | 2.00 | 1.00 | 2.00 | 0.52 | 30.98 | 0*/0*/0* |
| 894 | AUNG THEIN TOE-34 | U/U/U/U/1/2/2/2/2/U/U/U | 9 | 5 | 1.80 | 2.00 | 1.00 | 2.00 | 0.45 | 24.85 | 0*/0*/0* |
| 895 | THIRI YADANAR-7 | U/U/U/U/1/2/4/3/U/U/U/U | 10 | 4 | 2.50 | 2.50 | 1.00 | 4.00 | 1.29 | 51.64 | 0*/0*/0* |
| 896 | SHWE YEE-9 | U/U/2/2/2/5/3/3/3/U/U/U | 20 | 7 | 2.86 | 3.00 | 2.00 | 5.00 | 1.07 | 37.42 | 0*/0*/0* |
| 897 | KHINE KHINE SAN-8 | U/U/U/U/U/U/1/U/1/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 898 | PIT TAI HTAUNG-81 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 899 | PIT TAI HTAUNG-18 | U/U/U/1/1/U/U/U/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 900 | SHWE LINN-3 | 1/U/15/13/22/14/10/2/U/U/U/U | 77 | 7 | 11.00 | 13.00 | 1.00 | 22.00 | 7.44 | 67.62 | 0*/0*/0* |
| 901 | FV.MYAT THU YA-11 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 902 | SHWE NADI-99 | U/U/U/3/5/6/6/1/U/U/U/U | 21 | 5 | 4.20 | 5.00 | 1.00 | 6.00 | 2.17 | 51.62 | 0*/0*/0* |
| 903 | AUNG THU KHA-12 | U/U/U/U/2/2/2/1/2/U/U/U | 9 | 5 | 1.80 | 2.00 | 1.00 | 2.00 | 0.45 | 24.85 | 0*/0*/0* |
| 904 | MYAT MYAT AUNG-45 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 905 | ZAR NI HEIN | U/U/U/18/26/19/19/19/3/4/21/17 | 146 | 9 | 16.22 | 19.00 | 3.00 | 26.00 | 7.66 | 47.23 | 17/38/41 |
| 906 | KHINE KHINE SAN-4 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 907 | KAUNG PYI SHLAN | U/U/U/U/3/3/U/U/U/U/U/U | 6 | 2 | 3.00 | 3.00 | 3.00 | 3.00 | 0.00 | 0.00 | 0*/0*/0* |
| 908 | ZAR NI HTIKE-47 | U/U/U/1/27/23/19/18/5/3/14/18 | 128 | 9 | 14.22 | 18.00 | 1.00 | 27.00 | 9.20 | 64.71 | 18/32/35 |
| 909 | AUNG MYINT NAING-9 | U/U/U/U/10/4/4/3/5/1/6/8 | 41 | 8 | 5.12 | 4.50 | 1.00 | 10.00 | 2.85 | 55.62 | 8/14/15 |
| 910 | FV.LIN LIN HTET | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 911 | HTOO HTOO TOE-5 | U/U/U/U/2/2/1/3/2/U/U/U | 10 | 5 | 2.00 | 2.00 | 1.00 | 3.00 | 0.71 | 35.36 | 0*/0*/0* |
| 912 | LIN HTET HTET AUNG | U/U/U/U/1/3/1/2/3/U/U/U | 10 | 5 | 2.00 | 2.00 | 1.00 | 3.00 | 1.00 | 50.00 | 0*/0*/0* |
| 913 | KAUNG PYI SHLAN-5 | U/U/U/U/2/6/U/U/U/U/U/U | 8 | 2 | 4.00 | 4.00 | 2.00 | 6.00 | 2.83 | 70.71 | 0*/0*/0* |
| 914 | YA DANAR TOE-97 | U/U/U/U/1/3/2/3/3/1/U/U | 13 | 6 | 2.17 | 2.50 | 1.00 | 3.00 | 0.98 | 45.38 | 0*/0*/0* |
| 915 | FV. TOE TOE LWIN-49 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 916 | AUNG MOE THAN-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 917 | FV. LIN THAN OO-5 | 2/3/1/3/2/3/3/2/3/U/U/1 | 23 | 10 | 2.30 | 2.50 | 1.00 | 3.00 | 0.82 | 35.79 | 1/1/1 |
| 918 | SHWE NGAMAN-2 | U/U/U/U/U/14/20/16/1/U/1/15 | 67 | 6 | 11.17 | 14.50 | 1.00 | 20.00 | 8.13 | 72.84 | 15/16/16 |
| 919 | NGWE LIN AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 920 | MYAT MIN THU-9 | U/U/U/U/U/U/49/49/1/U/24/18 | 141 | 5 | 28.20 | 24.00 | 1.00 | 49.00 | 20.78 | 73.68 | 18/42/42 |
| 921 | WYNE WYNE | U/U/U/U/U/U/27/17/U/U/12/5 | 61 | 4 | 15.25 | 14.50 | 5.00 | 27.00 | 9.25 | 60.66 | 5/17/17 |
| 922 | YADANAR TOE TET WIN-99 | U/U/U/U/U/U/2/5/4/4/6/6 | 27 | 6 | 4.50 | 4.50 | 2.00 | 6.00 | 1.52 | 33.70 | 6/12/16 |
| 923 | FV. AUNG SU MON-39 | U/U/U/U/U/U/2/3/4/U/U/U | 9 | 3 | 3.00 | 3.00 | 2.00 | 4.00 | 1.00 | 33.33 | 0*/0*/0* |
| 924 | MV.YADANAR LIN SEIN PHYO | 1/1/U/2/U/U/U/U/U/U/U/U | 4 | 3 | 1.33 | 1.00 | 1.00 | 2.00 | 0.58 | 43.30 | 0*/0*/0* |
| 925 | MV.AUNG CHAN THAR-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 926 | AUNG SEIN MYAT-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 927 | MV.PYI PHYO TUN-15 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 928 | MV. WE THAR KHAR | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 929 | MV.AUNG THEIN THAN-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 930 | MV.KHINE ZIN YAW-99 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 931 | MV. YE WINT AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 932 | MV.ZWE MYINT MYAT TUN-11 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 933 | MV.AUNG SEIN MYAT-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 934 | MV.WAY PON LA | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 935 | MV.ALLIANCE-001 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 936 | MV.KHINE ZIN YAW-07 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 937 | MV.AUNG MYITTAR-541 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 938 | MV.AUNG MYITTAR-54 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 939 | NGWE KAN MAW-99 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |

## A3. Notification proxy 12 เดือนล่าสุด แยกจาก actual entry

เดือนเรียง: **2025-06 / 07 / 08 / 09 / 10 / 11 / 12 / 2026-01 / 02 / 03 / 04 / 05**; endpoint exclusive **2026-06-01**

| ID | เรือ | Monthly observed vector | รวมแถว | M | Mean | Median | Min | Max | Sample SD | CV % | C30/60/90 observed |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 517 | AUNG KO PHYO | 1/U/U/19/33/31/14/U/U/U/U/U | 98 | 5 | 19.60 | 19.00 | 1.00 | 33.00 | 13.11 | 66.87 | 0*/0*/0* |
| 518 | NGAR JAPAN-45 | U/U/U/U/1/2/3/3/3/2/U/U | 14 | 6 | 2.33 | 2.50 | 1.00 | 3.00 | 0.82 | 34.99 | 0*/0*/2 |
| 519 | ZIN MAR SOE-999 | 2/3/3/4/4/5/3/5/4/5/U/U | 38 | 10 | 3.80 | 4.00 | 2.00 | 5.00 | 1.03 | 27.18 | 0*/0*/5 |
| 520 | YOON LA PYAE LIN-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 521 | PHOO PHOO-3 | 5/3/4/5/5/4/5/4/4/5/1/6 | 51 | 12 | 4.25 | 4.50 | 1.00 | 6.00 | 1.29 | 30.31 | 6/6/12 |
| 522 | AUNG SOE MIN | U/U/U/U/2/4/3/3/3/3/U/U | 18 | 6 | 3.00 | 3.00 | 2.00 | 4.00 | 0.63 | 21.08 | 0*/0*/3 |
| 523 | SHWE MOE-99 | U/U/U/U/U/U/1/3/1/2/3/2 | 12 | 6 | 2.00 | 2.00 | 1.00 | 3.00 | 0.89 | 44.72 | 2/5/6 |
| 524 | TIN TUN AUNG | 1/7/7/1/3/2/3/2/U/U/U/U | 26 | 8 | 3.25 | 2.50 | 1.00 | 7.00 | 2.43 | 74.92 | 0*/0*/0* |
| 525 | TAING HTET KYAW-7 | U/3/3/2/1/U/3/5/3/3/U/U | 23 | 8 | 2.88 | 3.00 | 1.00 | 5.00 | 1.13 | 39.16 | 0*/0*/3 |
| 526 | MIN PYI KYAW-9 | 2/4/3/1/3/5/3/3/6/4/U/U | 34 | 10 | 3.40 | 3.00 | 1.00 | 6.00 | 1.43 | 42.05 | 0*/0*/4 |
| 527 | PYI PHYO TUN-33 | U/U/U/U/U/2/3/U/U/U/U/U | 5 | 2 | 2.50 | 2.50 | 2.00 | 3.00 | 0.71 | 28.28 | 0*/0*/0* |
| 528 | SOE SOE LIN LIN-1 | 1/2/U/U/1/1/1/4/3/3/2/U | 18 | 9 | 2.00 | 2.00 | 1.00 | 4.00 | 1.12 | 55.90 | 0*/2/5 |
| 529 | CHIT THA MEE-27 | U/U/U/U/U/6/17/5/U/U/1/1 | 30 | 5 | 6.00 | 5.00 | 1.00 | 17.00 | 6.56 | 109.29 | 0*/2/2 |
| 530 | NGWE YA HMONE-7 | U/1/4/U/U/2/3/5/2/3/U/U | 20 | 7 | 2.86 | 3.00 | 1.00 | 5.00 | 1.35 | 47.08 | 0*/0*/3 |
| 531 | AUNG MYINT TAR-9 | U/U/U/1/3/3/4/3/3/3/U/U | 20 | 7 | 2.86 | 3.00 | 1.00 | 4.00 | 0.90 | 31.49 | 0*/0*/3 |
| 532 | DANA HLAING-17 | 2/5/4/3/3/3/5/5/6/7/U/U | 43 | 10 | 4.30 | 4.50 | 2.00 | 7.00 | 1.57 | 36.44 | 0*/0*/7 |
| 533 | PHYO PHYO KYAW | 4/3/2/2/2/2/2/2/2/2/2/2 | 27 | 12 | 2.25 | 2.00 | 2.00 | 4.00 | 0.62 | 27.63 | 2/4/6 |
| 534 | MYAT THU AUNG-15 | U/5/5/4/5/3/4/4/4/5/U/U | 39 | 9 | 4.33 | 4.00 | 3.00 | 5.00 | 0.71 | 16.32 | 0*/0*/5 |
| 535 | PHYO THET AUNG | 1/3/4/1/3/4/4/3/4/4/U/U | 31 | 10 | 3.10 | 3.50 | 1.00 | 4.00 | 1.20 | 38.62 | 0*/0*/4 |
| 536 | HTOO HTOO | 4/2/3/3/4/3/4/3/4/4/3/3 | 40 | 12 | 3.33 | 3.00 | 2.00 | 4.00 | 0.65 | 19.54 | 3/6/10 |
| 537 | GON YAUNG | U/U/1/2/2/2/U/U/U/U/U/U | 7 | 4 | 1.75 | 2.00 | 1.00 | 2.00 | 0.50 | 28.57 | 0*/0*/0* |
| 538 | TINE HTET KYAW-27 | U/U/U/U/1/U/2/3/3/2/2/3 | 16 | 7 | 2.29 | 2.00 | 1.00 | 3.00 | 0.76 | 33.07 | 3/5/7 |
| 539 | AUNG TA KHON-777 | 3/2/1/3/2/3/2/3/2/2/U/1 | 24 | 11 | 2.18 | 2.00 | 1.00 | 3.00 | 0.75 | 34.41 | 1/1/3 |
| 540 | THOON SHWE SIN | 1/U/U/2/1/2/4/4/3/3/U/U | 20 | 8 | 2.50 | 2.50 | 1.00 | 4.00 | 1.20 | 47.81 | 0*/0*/3 |
| 541 | DHANA THARYI-1 | 15/5/3/19/8/6/5/2/U/U/U/U | 63 | 8 | 7.88 | 5.50 | 2.00 | 19.00 | 6.01 | 76.32 | 0*/0*/0* |
| 542 | HSU WAI PHYO-108 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 543 | SOE PYI SONE-7 | 3/2/2/2/2/2/2/2/2/2/2/2 | 25 | 12 | 2.08 | 2.00 | 2.00 | 3.00 | 0.29 | 13.86 | 2/4/6 |
| 544 | JUE JUE SAN-9 | 1/2/U/1/2/3/4/3/4/3/3/5 | 31 | 11 | 2.82 | 3.00 | 1.00 | 5.00 | 1.25 | 44.37 | 5/7/11 |
| 545 | NYEIN CHAN AUNG-11 | 4/1/U/U/1/2/2/3/3/2/3/1 | 22 | 10 | 2.20 | 2.00 | 1.00 | 4.00 | 1.03 | 46.95 | 1/4/6 |
| 546 | NYEIN CHAN AUNG-5 | U/2/3/2/2/2/3/3/2/4/2/3 | 28 | 11 | 2.55 | 2.00 | 2.00 | 4.00 | 0.69 | 27.01 | 3/5/9 |
| 547 | DANA HLAING-44 | 6/4/6/5/7/5/5/4/6/5/1/6 | 60 | 12 | 5.00 | 5.00 | 1.00 | 7.00 | 1.54 | 30.75 | 6/7/12 |
| 548 | MYINT MYAT THU-99 | U/U/U/U/U/3/4/4/3/4/U/U | 18 | 5 | 3.60 | 4.00 | 3.00 | 4.00 | 0.55 | 15.21 | 0*/0*/3 |
| 549 | PAW MYAR | 16/7/15/32/53/50/55/59/55/1/U/44 | 387 | 11 | 35.18 | 44.00 | 1.00 | 59.00 | 21.72 | 61.72 | 43/44/44 |
| 550 | NYEIN CHAN AUNG-3 | 3/3/2/3/4/4/4/4/4/3/3/4 | 41 | 12 | 3.42 | 3.50 | 2.00 | 4.00 | 0.67 | 19.57 | 3/7/10 |
| 551 | SHIN SHIN | 7/2/14/21/22/3/1/1/U/U/U/U | 71 | 8 | 8.88 | 5.00 | 1.00 | 22.00 | 8.90 | 100.32 | 0*/0*/0* |
| 552 | MON MYAT AUNG-1 | U/U/1/4/6/3/7/4/4/4/U/U | 33 | 8 | 4.12 | 4.00 | 1.00 | 7.00 | 1.81 | 43.82 | 0*/0*/4 |
| 553 | AUNG MYINT NAING | 16/11/18/17/18/6/17/11/15/16/12/18 | 175 | 12 | 14.58 | 16.00 | 6.00 | 18.00 | 3.78 | 25.90 | 17/30/45 |
| 554 | NAING LINN AUNG | 3/1/4/3/2/2/4/2/2/2/U/3 | 28 | 11 | 2.55 | 2.00 | 1.00 | 4.00 | 0.93 | 36.70 | 3/3/5 |
| 555 | HTET HTET WIN | 5/1/U/7/11/4/2/1/U/U/U/1 | 32 | 8 | 4.00 | 3.00 | 1.00 | 11.00 | 3.59 | 89.64 | 1/1/1 |
| 556 | THEIN THAN PHYO-5 | 39/24/19/35/40/31/29/8/U/U/U/U | 225 | 8 | 28.12 | 30.00 | 8.00 | 40.00 | 10.83 | 38.50 | 0*/0*/0* |
| 557 | ZIN MAR SOE-1 | U/U/U/U/U/3/6/5/2/4/U/U | 20 | 5 | 4.00 | 4.00 | 2.00 | 6.00 | 1.58 | 39.53 | 0*/0*/4 |
| 558 | MYAT MOE | U/U/U/U/U/2/4/U/U/U/U/U | 6 | 2 | 3.00 | 3.00 | 2.00 | 4.00 | 1.41 | 47.14 | 0*/0*/0* |
| 559 | YADANAR TUN-555 | U/2/3/5/4/2/4/4/4/2/1/U | 31 | 10 | 3.10 | 3.50 | 1.00 | 5.00 | 1.29 | 41.51 | 0*/0*/3 |
| 560 | ZIN MAR SOE-5 | U/U/3/4/1/2/3/2/2/2/U/U | 19 | 8 | 2.38 | 2.00 | 1.00 | 4.00 | 0.92 | 38.57 | 0*/0*/2 |
| 561 | TOE TOE AUNG-27 | 1/3/3/2/3/3/2/3/2/1/U/U | 23 | 10 | 2.30 | 2.50 | 1.00 | 3.00 | 0.82 | 35.79 | 0*/0*/1 |
| 562 | NGWE KAN MAW-9 | U/U/1/1/2/3/2/1/2/3/U/U | 15 | 8 | 1.88 | 2.00 | 1.00 | 3.00 | 0.83 | 44.51 | 0*/0*/3 |
| 563 | MA SHWE OO-99 | U/U/U/1/1/U/U/U/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 564 | AUNG THEIN TOE-25 | U/U/U/U/1/1/2/1/2/2/U/U | 9 | 6 | 1.50 | 1.50 | 1.00 | 2.00 | 0.55 | 36.51 | 0*/0*/2 |
| 565 | TOE TET AUNG-63 | 4/3/3/3/U/U/2/2/5/5/6/5 | 38 | 10 | 3.80 | 3.50 | 2.00 | 6.00 | 1.40 | 36.80 | 5/11/16 |
| 566 | WINE NAY-7 | 32/12/15/1/7/11/14/14/14/1/U/10 | 131 | 11 | 11.91 | 12.00 | 1.00 | 32.00 | 8.32 | 69.90 | 10/10/11 |
| 567 | THEIN THAN YU | U/U/U/U/3/2/3/2/U/2/U/U | 12 | 5 | 2.40 | 2.00 | 2.00 | 3.00 | 0.55 | 22.82 | 0*/0*/2 |
| 568 | ENGIN PHYU-11 | U/U/U/U/U/3/5/3/2/1/U/U | 14 | 5 | 2.80 | 3.00 | 1.00 | 5.00 | 1.48 | 52.97 | 0*/0*/1 |
| 569 | SHWE NADI-117 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 570 | MA SHWE OO-777 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 571 | PYI PHYO TUN-3 | U/U/U/U/U/U/U/2/2/1/U/U | 5 | 3 | 1.67 | 2.00 | 1.00 | 2.00 | 0.58 | 34.64 | 0*/0*/1 |
| 572 | KAY TI-75 | U/U/U/3/24/15/24/4/2/3/2/U | 77 | 8 | 9.62 | 3.50 | 2.00 | 24.00 | 9.84 | 102.24 | 0*/2/5 |
| 573 | SHWE MOE-2 | 2/3/2/2/2/2/2/U/2/1/U/1 | 19 | 10 | 1.90 | 2.00 | 1.00 | 3.00 | 0.57 | 29.88 | 1/1/2 |
| 574 | KO KO HTWE | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 575 | SHWE YI-82 | U/U/U/U/U/2/U/U/U/U/U/U | 2 | 1 | 2.00 | 2.00 | 2.00 | 2.00 | — | — | 0*/0*/0* |
| 576 | KAUNG PYI-2 | 5/6/12/28/20/16/7/U/U/U/U/U | 94 | 7 | 13.43 | 12.00 | 5.00 | 28.00 | 8.48 | 63.17 | 0*/0*/0* |
| 577 | KYAW BO HEIN | 3/2/4/2/2/2/3/4/4/5/2/4 | 37 | 12 | 3.08 | 3.00 | 2.00 | 5.00 | 1.08 | 35.14 | 4/6/11 |
| 578 | PHOO PHOO | U/1/10/32/25/21/24/10/12/1/1/U | 137 | 10 | 13.70 | 11.00 | 1.00 | 32.00 | 11.24 | 82.01 | 0*/1/1 |
| 579 | MIBA MYINTTAR-777 | 2/1/2/U/5/23/25/18/17/2/U/6 | 101 | 10 | 10.10 | 5.50 | 1.00 | 25.00 | 9.55 | 94.56 | 6/6/7 |
| 580 | CHIT PHYO AUNG-9 | 2/7/15/26/27/24/20/16/5/1/U/U | 143 | 10 | 14.30 | 15.50 | 1.00 | 27.00 | 9.98 | 69.78 | 0*/0*/0* |
| 581 | YATANARLIN | 1/5/8/20/25/29/29/20/20/1/1/10 | 169 | 12 | 14.08 | 15.00 | 1.00 | 29.00 | 10.95 | 77.75 | 10/11/11 |
| 582 | NAING NAING-2 | 6/6/3/U/U/U/U/U/U/U/U/U | 15 | 3 | 5.00 | 6.00 | 3.00 | 6.00 | 1.73 | 34.64 | 0*/0*/0* |
| 583 | SOE THI HA-999 | 3/2/3/2/2/2/2/2/2/6/3/4 | 33 | 12 | 2.75 | 2.00 | 2.00 | 6.00 | 1.22 | 44.20 | 4/7/13 |
| 584 | AHR MAN PYAE-3 | 3/3/2/2/2/2/2/3/3/5/3/3 | 33 | 12 | 2.75 | 3.00 | 2.00 | 5.00 | 0.87 | 31.49 | 3/6/10 |
| 585 | SOE THI HA-9 | 4/2/3/2/2/1/2/4/3/4/4/2 | 33 | 12 | 2.75 | 2.50 | 1.00 | 4.00 | 1.06 | 38.37 | 2/6/10 |
| 586 | SOE THI HA-5 | 1/3/3/2/2/2/3/3/3/4/2/3 | 31 | 12 | 2.58 | 3.00 | 1.00 | 4.00 | 0.79 | 30.70 | 3/5/9 |
| 587 | YAN LIN KYAW-11 | U/4/1/U/U/U/U/U/U/U/U/U | 5 | 2 | 2.50 | 2.50 | 1.00 | 4.00 | 2.12 | 84.85 | 0*/0*/0* |
| 588 | NGWE LA YAUNG | U/U/U/U/U/U/3/4/3/3/U/U | 13 | 4 | 3.25 | 3.00 | 3.00 | 4.00 | 0.50 | 15.38 | 0*/0*/3 |
| 589 | KAUNG SAN-1 | 15/11/14/34/28/33/34/39/35/14/10/27 | 294 | 12 | 24.50 | 27.50 | 10.00 | 39.00 | 10.85 | 44.29 | 27/36/50 |
| 590 | JUE JUE SAN-15 | U/U/U/U/2/3/4/4/3/4/3/U | 23 | 7 | 3.29 | 3.00 | 2.00 | 4.00 | 0.76 | 23.01 | 0*/3/6 |
| 591 | JUE JUE SAN-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 592 | WINE NAY-333 | U/U/U/U/U/13/U/1/6/U/U/11 | 31 | 4 | 7.75 | 8.50 | 1.00 | 13.00 | 5.38 | 69.39 | 10/11/11 |
| 593 | THIDAR AUNG-3 | 5/3/3/2/2/2/2/3/2/2/2/3 | 31 | 12 | 2.58 | 2.00 | 2.00 | 5.00 | 0.90 | 34.85 | 3/5/7 |
| 594 | PYAE PHYO HLAING-7 | U/U/U/U/U/3/6/2/4/3/U/U | 18 | 5 | 3.60 | 3.00 | 2.00 | 6.00 | 1.52 | 42.13 | 0*/0*/3 |
| 595 | PYAE PHYO MAUNG-41 | U/2/3/2/1/U/2/3/4/6/2/2 | 27 | 10 | 2.70 | 2.00 | 1.00 | 6.00 | 1.42 | 52.52 | 2/4/10 |
| 596 | AUNG SU PAING | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 597 | AI AI | 15/10/11/31/28/12/8/29/18/2/3/5 | 172 | 12 | 14.33 | 11.50 | 2.00 | 31.00 | 10.17 | 70.92 | 4/8/10 |
| 598 | PYAE HEIN HTET-9 | 2/2/3/4/2/3/4/1/U/3/U/4 | 28 | 10 | 2.80 | 3.00 | 1.00 | 4.00 | 1.03 | 36.89 | 4/4/7 |
| 599 | SOE THIDAR-3 | U/U/U/2/1/4/4/3/2/U/U/U | 16 | 6 | 2.67 | 2.50 | 1.00 | 4.00 | 1.21 | 45.41 | 0*/0*/0* |
| 600 | WIN YADANAR-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 601 | KAUNG PYI SONE-77 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 602 | NGWE TOE PWAR-7 | 3/3/2/2/2/3/4/4/4/4/5/3 | 39 | 12 | 3.25 | 3.00 | 2.00 | 5.00 | 0.97 | 29.70 | 3/8/12 |
| 603 | MOE KAUNG | U/U/U/U/U/U/U/5/U/U/U/U | 5 | 1 | 5.00 | 5.00 | 5.00 | 5.00 | — | — | 0*/0*/0* |
| 604 | TOE TAT AUNG-18 | 5/4/4/4/4/4/4/5/3/5/3/4 | 49 | 12 | 4.08 | 4.00 | 3.00 | 5.00 | 0.67 | 16.37 | 4/7/11 |
| 605 | HEIN | U/U/U/3/4/5/4/3/5/4/U/U | 28 | 7 | 4.00 | 4.00 | 3.00 | 5.00 | 0.82 | 20.41 | 0*/0*/4 |
| 606 | DANA HLAING-77 | 5/5/6/6/6/5/5/5/4/6/1/7 | 61 | 12 | 5.08 | 5.00 | 1.00 | 7.00 | 1.51 | 29.61 | 6/8/13 |
| 607 | SHAUNG SAN TUN-1 | 6/6/U/5/6/7/7/5/5/7/5/7 | 66 | 11 | 6.00 | 6.00 | 5.00 | 7.00 | 0.89 | 14.91 | 6/12/18 |
| 608 | HSU WAI PHYO-99 | U/U/U/1/1/1/2/2/1/2/3/2 | 15 | 9 | 1.67 | 2.00 | 1.00 | 3.00 | 0.71 | 42.43 | 2/5/7 |
| 609 | YADANAR TUN-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 610 | HSU WAI PHYO-63 | U/U/U/U/U/1/1/2/1/2/2/2 | 11 | 7 | 1.57 | 2.00 | 1.00 | 2.00 | 0.53 | 34.02 | 2/4/6 |
| 611 | SU WAI PHYO-27 | U/U/U/U/1/1/1/2/1/1/3/2 | 12 | 8 | 1.50 | 1.00 | 1.00 | 3.00 | 0.76 | 50.40 | 2/5/6 |
| 612 | AUNG PYAE SAN | 1/U/U/U/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 613 | DANA AHR MAN-3 | U/U/U/U/U/U/3/2/2/1/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/1 |
| 614 | YADANAR AYE | U/U/U/U/U/U/U/1/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 615 | PHYO HTET ZAW-1 | U/U/U/U/U/1/3/2/3/2/1/U | 12 | 6 | 2.00 | 2.00 | 1.00 | 3.00 | 0.89 | 44.72 | 0*/1/3 |
| 616 | SHWE YATI LIN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 617 | TUN LIN YAUNG-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 618 | NGWE LIN YAUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 619 | NGWE LIN YAUNG-1 | U/U/U/U/U/U/1/2/2/2/U/U | 7 | 4 | 1.75 | 2.00 | 1.00 | 2.00 | 0.50 | 28.57 | 0*/0*/2 |
| 620 | AUNG THEIN TOE-3 | 5/3/3/4/1/3/U/2/1/3/U/U | 25 | 9 | 2.78 | 3.00 | 1.00 | 5.00 | 1.30 | 46.86 | 0*/0*/2 |
| 621 | SHWE TOE TOE-333 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 622 | YADANAR SOE-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 623 | TET LAN-61 | 3/U/U/U/U/U/U/U/U/U/U/U | 3 | 1 | 3.00 | 3.00 | 3.00 | 3.00 | — | — | 0*/0*/0* |
| 624 | AUNG MYAT TUN-27 | 5/4/4/4/4/5/2/3/3/4/4/5 | 47 | 12 | 3.92 | 4.00 | 2.00 | 5.00 | 0.90 | 22.99 | 5/9/13 |
| 625 | PYI PHYO TUN-37 | U/U/U/U/U/2/1/1/2/1/U/U | 7 | 5 | 1.40 | 1.00 | 1.00 | 2.00 | 0.55 | 39.12 | 0*/0*/0* |
| 626 | YADANAR TOE TET WIN | 6/7/6/5/4/6/7/6/4/6/6/6 | 69 | 12 | 5.75 | 6.00 | 4.00 | 7.00 | 0.97 | 16.79 | 6/12/17 |
| 627 | PYI PHYO TUN-35 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 628 | NGWE ZIN YAW-2 | U/1/1/1/U/U/2/1/1/2/2/U | 11 | 8 | 1.38 | 1.00 | 1.00 | 2.00 | 0.52 | 37.64 | 0*/2/4 |
| 629 | SHWE HEIN SAN | U/1/U/U/U/U/1/4/2/1/1/1 | 11 | 7 | 1.57 | 1.00 | 1.00 | 4.00 | 1.13 | 72.16 | 1/2/3 |
| 630 | AUNG PYI SONE-45 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 631 | AUNG TOE MYAT-1 | 1/1/U/U/U/U/U/U/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 632 | AUNG MYAT TUN-1 | 4/3/U/U/U/U/3/3/3/2/3/3 | 24 | 8 | 3.00 | 3.00 | 2.00 | 4.00 | 0.53 | 17.82 | 3/5/8 |
| 633 | THAN HTAY AUNG-567 | 4/3/2/2/3/4/3/3/3/4/3/3 | 37 | 12 | 3.08 | 3.00 | 2.00 | 4.00 | 0.67 | 21.68 | 3/6/9 |
| 634 | SHWE MINE TWAY | 4/3/5/2/3/2/2/1/2/2/4/2 | 32 | 12 | 2.67 | 2.00 | 1.00 | 5.00 | 1.15 | 43.30 | 2/6/8 |
| 635 | PYAE PHYO MAUNG-54 | U/2/1/U/U/U/U/U/U/U/U/U | 3 | 2 | 1.50 | 1.50 | 1.00 | 2.00 | 0.71 | 47.14 | 0*/0*/0* |
| 636 | ZIN MIN THANT - 9 | 3/2/2/2/2/U/U/3/2/2/1/2 | 21 | 10 | 2.10 | 2.00 | 1.00 | 3.00 | 0.57 | 27.03 | 2/3/5 |
| 637 | TOE TET KYAW-99 | U/U/U/U/3/3/4/3/3/3/U/U | 19 | 6 | 3.17 | 3.00 | 3.00 | 4.00 | 0.41 | 12.89 | 0*/0*/3 |
| 638 | AUNG SU PAING-7 | U/U/U/U/U/3/3/1/2/2/U/2 | 13 | 6 | 2.17 | 2.00 | 1.00 | 3.00 | 0.75 | 34.74 | 2/2/3 |
| 639 | YA MIN THU | 3/1/U/U/U/U/U/5/6/8/6/6 | 35 | 7 | 5.00 | 6.00 | 1.00 | 8.00 | 2.31 | 46.19 | 6/12/20 |
| 640 | DANA HLAING-22 | 1/6/3/2/2/3/1/2/2/U/U/U | 22 | 9 | 2.44 | 2.00 | 1.00 | 6.00 | 1.51 | 61.74 | 0*/0*/0* |
| 641 | KAN KAUNG | U/2/3/3/2/4/3/4/4/3/U/U | 28 | 9 | 3.11 | 3.00 | 2.00 | 4.00 | 0.78 | 25.13 | 0*/0*/3 |
| 642 | YAN KYAW AUNG-3 | 1/U/U/U/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 643 | PYI YADANAR KYAW | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 644 | MOE MOE AUNG-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 645 | SHWE MINGALA-7 | 3/U/2/1/2/U/U/U/U/U/U/U | 8 | 4 | 2.00 | 2.00 | 1.00 | 3.00 | 0.82 | 40.82 | 0*/0*/0* |
| 646 | SOE HLAING MOE-7 | U/U/U/U/U/U/1/1/1/U/U/U | 3 | 3 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 647 | PYI PHYO AUNG-7 | U/U/U/U/1/1/2/3/2/2/U/U | 11 | 6 | 1.83 | 2.00 | 1.00 | 3.00 | 0.75 | 41.06 | 0*/0*/2 |
| 648 | SHWE YI-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 649 | YADANAR WIN-5 | 2/3/U/U/U/U/U/U/U/U/U/U | 5 | 2 | 2.50 | 2.50 | 2.00 | 3.00 | 0.71 | 28.28 | 0*/0*/0* |
| 650 | SOE THI HA | U/2/3/2/1/1/3/1/3/6/2/2 | 26 | 11 | 2.36 | 2.00 | 1.00 | 6.00 | 1.43 | 60.64 | 2/4/10 |
| 651 | PYAE PHYO MAUNG-555 | U/U/1/2/2/1/2/U/U/U/U/U | 8 | 5 | 1.60 | 2.00 | 1.00 | 2.00 | 0.55 | 34.23 | 0*/0*/0* |
| 652 | SOE THIDAR | 4/1/1/6/4/4/3/4/4/3/U/3 | 37 | 11 | 3.36 | 4.00 | 1.00 | 6.00 | 1.43 | 42.61 | 3/3/6 |
| 653 | MYAT MYAT AUNG-50 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 654 | TOE TAT AUNG-3 | 1/2/2/1/2/2/2/2/1/1/1/1 | 18 | 12 | 1.50 | 1.50 | 1.00 | 2.00 | 0.52 | 34.82 | 1/2/3 |
| 655 | HSU YADANAR LIN | U/U/U/U/7/12/3/10/8/U/U/U | 40 | 5 | 8.00 | 8.00 | 3.00 | 12.00 | 3.39 | 42.39 | 0*/0*/0* |
| 656 | PYAE PHYO MAUNG-14 | U/2/3/1/3/3/2/4/3/5/3/2 | 31 | 11 | 2.82 | 3.00 | 1.00 | 5.00 | 1.08 | 38.28 | 2/5/10 |
| 657 | THAN HTAY AUNG-360 | U/3/2/2/2/3/2/4/4/5/2/2 | 31 | 11 | 2.82 | 2.00 | 2.00 | 5.00 | 1.08 | 38.28 | 2/4/9 |
| 658 | MFV.AUNG LWIN LWIN ZAW-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 659 | FV.PHYO MYAT CHAN THAR | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 660 | FV. AUNG SEIN LWIN-555 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 661 | FV.MOE MOE LWIN-36 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 662 | FV. MYO THU HTIKE-45 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 663 | FV. HEIN LIN PAING | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 664 | FV. KHINE TUN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 665 | FV. SEIN PWAR AUNG-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 666 | FV. LIN PHYO AUNG-9 | U/2/3/1/2/2/1/3/3/3/U/U | 20 | 9 | 2.22 | 2.00 | 1.00 | 3.00 | 0.83 | 37.50 | 0*/0*/3 |
| 667 | FV. LIN THIDAR AUNG-1 | U/U/U/U/U/U/U/U/U/1/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/1 |
| 668 | FV. LIN SANDAR AUNG-56 | U/U/1/2/2/3/1/1/U/2/U/U | 12 | 7 | 1.71 | 2.00 | 1.00 | 3.00 | 0.76 | 44.10 | 0*/0*/2 |
| 669 | FV. KYAW KHINE TOE-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 670 | FV. KYAW KHINE TOE-37 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 671 | FV. THU KHA MAUNG-12 | U/1/U/U/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 672 | FV. TOE LWIN LWIN ZAW | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 673 | FV. TOE TOE LWIN-34 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 674 | FV. TOE TOE LWIN-59 | U/U/U/U/U/U/U/1/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 675 | FV. TOE TOE LWIN-99 | U/U/U/2/1/2/1/U/U/U/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/0* |
| 676 | FV.SEIN PHYO AUNG-11 | U/2/3/1/3/1/2/1/2/2/1/U | 18 | 10 | 1.80 | 2.00 | 1.00 | 3.00 | 0.79 | 43.82 | 0*/1/3 |
| 677 | FV. YADANAR HTAY-11 | U/1/4/1/1/U/1/1/1/2/U/U | 12 | 8 | 1.50 | 1.00 | 1.00 | 4.00 | 1.07 | 71.27 | 0*/0*/2 |
| 678 | YADANAR HTAY-45 | U/2/1/1/2/2/U/2/3/2/U/U | 15 | 8 | 1.88 | 2.00 | 1.00 | 3.00 | 0.64 | 34.18 | 0*/0*/2 |
| 679 | FV. HTOO HTET AUNG-81 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 680 | FV. AUNG THANT ZIN-216 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 681 | FV. AUNG THANT ZIN-225 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 682 | FV. AUNG THANT ZIN-243 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 683 | FV. AUNG THANT ZIN-333 | U/U/U/2/3/2/4/3/2/5/U/U | 21 | 7 | 3.00 | 3.00 | 2.00 | 5.00 | 1.15 | 38.49 | 0*/0*/5 |
| 684 | FV. AUNG THANT ZIN-252 | U/U/U/U/U/U/2/1/U/U/U/U | 3 | 2 | 1.50 | 1.50 | 1.00 | 2.00 | 0.71 | 47.14 | 0*/0*/0* |
| 685 | FV.SHWE ZIN YAW-108 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 686 | FV.SHWE ZIN YAW-207 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 687 | FV. MYAT PHYO AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 688 | FV. PHYO PWINT AUNG-555 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 689 | MFV. KHINE MYAT WIN | U/U/U/U/U/U/U/1/U/1/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/1 |
| 690 | FV. MYA SEIN AUNG-15 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 691 | FV. LINN MYAT KYAW-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 692 | FV. MYA SEIN AUNG-808 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 693 | FV. HTOO HTET AUNG-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 694 | FV. HTOO HTET AUNG -27 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 695 | FV. HTOO HTET AUNG-99 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 696 | FV. AUNG ZAY YAR MIN-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 697 | FV. TUN LIN AUNG-24 | U/U/U/U/U/U/1/1/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 698 | MYAT MYAT OO-198 | U/1/2/1/2/2/2/3/2/2/U/U | 17 | 9 | 1.89 | 2.00 | 1.00 | 3.00 | 0.60 | 31.81 | 0*/0*/2 |
| 699 | FV. MYAT MYAT OO-189 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 700 | FV. MYAT MYAT OO-225 | U/3/2/1/2/2/2/3/2/3/U/U | 20 | 9 | 2.22 | 2.00 | 1.00 | 3.00 | 0.67 | 30.00 | 0*/0*/3 |
| 701 | FV. MYAT MYAT OO-261 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 702 | MYAT MYAT OO-117 | U/2/2/2/1/2/2/1/2/4/U/U | 18 | 9 | 2.00 | 2.00 | 1.00 | 4.00 | 0.87 | 43.30 | 0*/0*/3 |
| 703 | FV. KHINE MYAT WIN-1 | U/U/U/1/1/3/U/U/U/U/U/U | 5 | 3 | 1.67 | 1.00 | 1.00 | 3.00 | 1.15 | 69.28 | 0*/0*/0* |
| 704 | FV.ABC-11 | U/U/2/1/3/U/U/U/U/U/U/U | 6 | 3 | 2.00 | 2.00 | 1.00 | 3.00 | 1.00 | 50.00 | 0*/0*/0* |
| 705 | FV.ABC-99 | U/U/1/1/3/3/3/3/2/3/U/U | 19 | 8 | 2.38 | 3.00 | 1.00 | 3.00 | 0.92 | 38.57 | 0*/0*/3 |
| 706 | MFV. AUNG SU MON-57 | U/U/U/U/U/U/1/1/2/2/1/U | 7 | 5 | 1.40 | 1.00 | 1.00 | 2.00 | 0.55 | 39.12 | 0*/1/3 |
| 707 | FV. ZAW TA KHON | U/U/U/U/U/U/U/1/1/1/U/U | 3 | 3 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 708 | FV. TUN LIN AUNG-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 709 | MFV. TUN LIN AUNG-32 | U/U/U/U/U/U/U/1/U/1/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/1 |
| 710 | FV. PHYO KYAW KYAW-54 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 711 | FV. PHYO KYAW KYAW-72 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 712 | FV. PHYO KYAW KYAW-108 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 713 | FV. HTAR WARA MYAT AUNG-6 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 714 | FV. MYO MYINT HLAING | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 715 | FV. HTAR WARA MYAT AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 716 | FV. HTAR WARA MYAT AUNG-8 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 717 | FV. HTAR WARA MYAT AUNG-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 718 | FV. HTOO PWAR AUNG-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 719 | FV. HTOO PWAR AUNG-6 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 720 | FV. HTOO PAING AUNG-6 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 721 | FV. ANNAWAR AUNG-8 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 722 | FV. HTAR WARA PWAR AUNG-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 723 | FV. NAING NAING | U/U/U/U/1/2/U/2/3/1/U/U | 9 | 5 | 1.80 | 2.00 | 1.00 | 3.00 | 0.84 | 46.48 | 0*/0*/1 |
| 724 | FV. SHWE TOE YIN | U/U/U/2/1/2/1/1/2/3/1/U | 13 | 8 | 1.62 | 1.50 | 1.00 | 3.00 | 0.74 | 45.79 | 0*/0*/4 |
| 725 | FV. DANA AUNG-6 | U/U/U/1/2/1/1/2/3/2/U/U | 12 | 7 | 1.71 | 2.00 | 1.00 | 3.00 | 0.76 | 44.10 | 0*/0*/2 |
| 726 | FV. DANA AUNG-15 | U/U/U/2/1/1/U/2/3/3/U/U | 12 | 6 | 2.00 | 2.00 | 1.00 | 3.00 | 0.89 | 44.72 | 0*/0*/3 |
| 727 | MV. TET HTET PAING-888 | U/U/U/1/U/1/U/U/2/2/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/2 |
| 728 | FV.NGWE PIN LAE-152 | U/U/U/U/U/2/U/2/U/U/U/U | 4 | 2 | 2.00 | 2.00 | 2.00 | 2.00 | 0.00 | 0.00 | 0*/0*/0* |
| 729 | FV. KHINE LIN SOE-27 | U/U/U/U/2/2/2/2/2/3/U/U | 13 | 6 | 2.17 | 2.00 | 2.00 | 3.00 | 0.41 | 18.84 | 0*/0*/2 |
| 730 | FV. CHAN MYAE KYAW | U/U/1/1/1/1/U/2/U/2/U/U | 8 | 6 | 1.33 | 1.00 | 1.00 | 2.00 | 0.52 | 38.73 | 0*/0*/2 |
| 731 | FV. MOE SANDAR AUNG-1 | U/U/3/3/4/4/3/4/3/2/U/U | 26 | 8 | 3.25 | 3.00 | 2.00 | 4.00 | 0.71 | 21.76 | 0*/0*/2 |
| 732 | FV. AUNG MOE THEIN-5 | U/1/2/U/U/U/U/U/1/2/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/2 |
| 733 | FV. KYAW SAN LIN-43 | U/U/3/3/4/U/6/3/4/3/U/U | 26 | 7 | 3.71 | 3.00 | 3.00 | 6.00 | 1.11 | 29.96 | 0*/0*/3 |
| 734 | FV. CHAN MYAE NAING | U/1/2/1/U/U/2/2/1/2/U/U | 11 | 7 | 1.57 | 2.00 | 1.00 | 2.00 | 0.53 | 34.02 | 0*/0*/2 |
| 735 | FV. CHAN MYAE NAING-1 | U/U/U/U/1/2/2/1/2/2/U/U | 10 | 6 | 1.67 | 2.00 | 1.00 | 2.00 | 0.52 | 30.98 | 0*/0*/2 |
| 736 | FV. KHINE LIN SOE-36 | U/U/1/2/1/1/1/1/2/2/U/U | 11 | 8 | 1.38 | 1.00 | 1.00 | 2.00 | 0.52 | 37.64 | 0*/0*/2 |
| 737 | KHINE LIN SOE-106 | U/2/3/2/3/3/3/1/1/2/1/U | 21 | 10 | 2.10 | 2.00 | 1.00 | 3.00 | 0.88 | 41.70 | 0*/0*/3 |
| 738 | MFV. KHINE LIN SOE-333 | U/2/3/3/2/3/2/3/2/2/1/U | 23 | 10 | 2.30 | 2.00 | 1.00 | 3.00 | 0.67 | 29.35 | 0*/0*/2 |
| 739 | FV.KHINE LIN SOE-39 | U/U/U/U/U/U/1/1/2/2/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/2 |
| 740 | WAI YAN AUNG-20 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 741 | FV. LIN PO PO AUNG -1 | U/2/1/1/2/2/U/2/1/U/U/U | 11 | 7 | 1.57 | 2.00 | 1.00 | 2.00 | 0.53 | 34.02 | 0*/0*/0* |
| 742 | FV. LIN PO PO AUNG -3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 743 | FV. LIN PO PO AUNG | U/U/3/2/1/1/2/1/1/2/U/U | 13 | 8 | 1.62 | 1.50 | 1.00 | 3.00 | 0.74 | 45.79 | 0*/0*/2 |
| 744 | FV. LIN PO PO AUNG -5 | U/1/3/1/2/U/2/2/1/1/U/U | 13 | 8 | 1.62 | 1.50 | 1.00 | 3.00 | 0.74 | 45.79 | 0*/0*/0* |
| 745 | LIN HTOO AUNG-1 | U/1/2/2/2/U/2/2/1/1/U/U | 13 | 8 | 1.62 | 2.00 | 1.00 | 2.00 | 0.52 | 31.85 | 0*/0*/1 |
| 746 | FV. LINN HTOO AUNG-2 | U/2/2/1/1/1/U/2/2/1/1/U | 13 | 9 | 1.44 | 1.00 | 1.00 | 2.00 | 0.53 | 36.49 | 0*/1/2 |
| 747 | FV. LINN HTOO AUNG-2 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 748 | FV. TET HTET PAING-12 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 749 | FV. TET HTET PAING-111 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 750 | FV. TET HTET PAING-555 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 751 | FV. TET HTET PAING-10 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 752 | FV. AUNG THU ZAW-142 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 753 | FV. AUNG THU ZAW-144 | U/U/U/U/U/U/U/3/4/U/U/U | 7 | 2 | 3.50 | 3.50 | 3.00 | 4.00 | 0.71 | 20.20 | 0*/0*/0* |
| 754 | AUNG THU ZAW-333 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 755 | FV. AUNG THU ZAW-369 | U/U/1/2/3/2/1/U/U/2/U/U | 11 | 6 | 1.83 | 2.00 | 1.00 | 3.00 | 0.75 | 41.06 | 0*/0*/2 |
| 756 | AUNG THU ZAW-555 | U/4/2/U/U/U/U/2/1/2/U/U | 11 | 5 | 2.20 | 2.00 | 1.00 | 4.00 | 1.10 | 49.79 | 0*/0*/2 |
| 757 | FV. AUNG THU ZAW-123 | U/U/U/U/U/U/4/3/3/2/U/U | 12 | 4 | 3.00 | 3.00 | 2.00 | 4.00 | 0.82 | 27.22 | 0*/0*/2 |
| 758 | FV. KYAW KHINE TOE-11 | U/2/4/3/4/2/4/4/4/4/1/U | 32 | 10 | 3.20 | 4.00 | 1.00 | 4.00 | 1.14 | 35.48 | 0*/1/5 |
| 759 | FV. LINN THIDAR AUNG-9 | U/3/3/2/2/2/2/2/3/2/1/U | 22 | 10 | 2.20 | 2.00 | 1.00 | 3.00 | 0.63 | 28.75 | 0*/0*/3 |
| 760 | FV. LIN SANDAR AUNG-5 | U/1/2/1/U/U/1/U/U/3/U/U | 8 | 5 | 1.60 | 1.00 | 1.00 | 3.00 | 0.89 | 55.90 | 0*/0*/3 |
| 761 | FV. TUN LIN AUNG-16 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 762 | FV.AUNG SU MON-29 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 763 | DANA ARR MAN-18 | U/U/1/2/1/2/1/2/3/2/U/U | 14 | 8 | 1.75 | 2.00 | 1.00 | 3.00 | 0.71 | 40.41 | 0*/0*/2 |
| 764 | FV.SOE SAN AUNG-1 | U/U/U/1/U/2/U/1/U/2/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/2 |
| 765 | FV. NILAR | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 766 | AUNG PYAE PHYO-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 767 | FV. AUNG CHIT KHIN-27 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 768 | FV. AUNG THU KHA-102 | U/U/2/U/2/U/2/2/2/2/U/U | 12 | 6 | 2.00 | 2.00 | 2.00 | 2.00 | 0.00 | 0.00 | 0*/0*/2 |
| 769 | FV. AUNG THU KHA-106 | U/1/1/1/1/1/U/2/1/2/U/U | 10 | 8 | 1.25 | 1.00 | 1.00 | 2.00 | 0.46 | 37.03 | 0*/0*/2 |
| 770 | FV. AUNG THU KHA-11 | U/4/3/2/1/2/2/2/1/3/U/U | 20 | 9 | 2.22 | 2.00 | 1.00 | 4.00 | 0.97 | 43.73 | 0*/0*/3 |
| 771 | AYE YAR NADI-88 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 772 | SHWE WIN TOE | U/4/4/1/4/4/3/4/4/4/U/U | 32 | 9 | 3.56 | 4.00 | 1.00 | 4.00 | 1.01 | 28.51 | 0*/0*/4 |
| 773 | WAI YAN AUNG-59 | U/U/U/U/1/2/1/2/2/1/U/U | 9 | 6 | 1.50 | 1.50 | 1.00 | 2.00 | 0.55 | 36.51 | 0*/0*/1 |
| 774 | FV. MYO MYINT THEIN | U/U/U/U/U/1/U/2/3/2/1/U | 9 | 5 | 1.80 | 2.00 | 1.00 | 3.00 | 0.84 | 46.48 | 0*/0*/3 |
| 775 | FV. KHINE TUN KHINE-5 | U/U/U/U/1/2/U/2/4/3/U/U | 12 | 5 | 2.40 | 2.00 | 1.00 | 4.00 | 1.14 | 47.51 | 0*/0*/3 |
| 776 | FV. AUNG THU ZAW-145 | U/U/3/1/3/2/1/U/U/2/U/U | 12 | 6 | 2.00 | 2.00 | 1.00 | 3.00 | 0.89 | 44.72 | 0*/0*/2 |
| 777 | MYAT MYAT OO-279 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 778 | FV. MYAT WIN HEIN-27 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 779 | HNIN WAI LIN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 780 | FV.HNIN WAI LIN-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 781 | MYAT WIN THEIN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 782 | FV. MYAT WIN THEIN-1 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 783 | FV. MYAT WIN HEIN-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 784 | FV. NGWE TOE-72 | U/3/2/U/3/3/3/3/3/2/U/U | 22 | 8 | 2.75 | 3.00 | 2.00 | 3.00 | 0.46 | 16.83 | 0*/0*/2 |
| 785 | AUNG SU MON-45 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 786 | FV. PYI PHYO TUN-6 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 787 | MV.PYI PHYO TUN-10 | U/U/U/U/1/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 788 | FV.SEIN PHYO AUNG-1 | U/U/U/2/3/1/4/1/2/1/U/U | 14 | 7 | 2.00 | 2.00 | 1.00 | 4.00 | 1.15 | 57.74 | 0*/0*/1 |
| 789 | FV. MYINT MYAT THEIN-555 | U/3/3/2/2/3/3/4/3/3/1/U | 27 | 10 | 2.70 | 3.00 | 1.00 | 4.00 | 0.82 | 30.49 | 0*/0*/3 |
| 790 | FV. MYINT MYAT HEIN-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 791 | FV.YADANAR HTAY-5 | U/U/U/U/2/1/2/1/1/2/U/U | 9 | 6 | 1.50 | 1.50 | 1.00 | 2.00 | 0.55 | 36.51 | 0*/0*/2 |
| 792 | FV.KYAW ZIN WIN-126 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 793 | FV. AUNG THEIK DI-9 | U/U/U/1/2/2/2/1/1/3/U/U | 12 | 7 | 1.71 | 2.00 | 1.00 | 3.00 | 0.76 | 44.10 | 0*/0*/3 |
| 794 | SEIN LIN HTIKE-18 | U/U/U/1/2/2/U/1/1/2/U/U | 9 | 6 | 1.50 | 1.50 | 1.00 | 2.00 | 0.55 | 36.51 | 0*/0*/2 |
| 795 | KYAUK NI MAW-888 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 796 | YE MYAT THU -1 | U/3/4/5/4/3/6/4/5/5/U/U | 39 | 9 | 4.33 | 4.00 | 3.00 | 6.00 | 1.00 | 23.08 | 0*/0*/5 |
| 797 | KYAW SAN LIN-34 | U/4/3/4/3/3/2/3/5/4/U/U | 31 | 9 | 3.44 | 3.00 | 2.00 | 5.00 | 0.88 | 25.60 | 0*/0*/4 |
| 798 | MOE SANDAR AUNG-27 | U/U/3/2/2/3/4/3/4/3/U/U | 24 | 8 | 3.00 | 3.00 | 2.00 | 4.00 | 0.76 | 25.20 | 0*/0*/3 |
| 799 | AUNG THEIN SOE-5 | U/2/2/U/2/3/5/4/4/3/1/U | 26 | 9 | 2.89 | 3.00 | 1.00 | 5.00 | 1.27 | 43.94 | 0*/0*/4 |
| 800 | KHINE LIN SOE-54 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 801 | SU MYAT MOE-27 | U/U/1/3/2/3/3/4/3/3/U/U | 22 | 8 | 2.75 | 3.00 | 1.00 | 4.00 | 0.89 | 32.23 | 0*/0*/3 |
| 802 | PHYO THANDAR AUNG-11 | U/U/2/2/3/3/3/3/4/3/U/U | 23 | 8 | 2.88 | 3.00 | 2.00 | 4.00 | 0.64 | 22.29 | 0*/0*/3 |
| 803 | AUNG MYINT MYAT-54 | U/3/4/2/3/3/3/2/2/2/U/U | 24 | 9 | 2.67 | 3.00 | 2.00 | 4.00 | 0.71 | 26.52 | 0*/0*/1 |
| 804 | YADANAR PHYO-11 | U/U/2/2/2/4/4/4/3/3/U/U | 24 | 8 | 3.00 | 3.00 | 2.00 | 4.00 | 0.93 | 30.86 | 0*/0*/3 |
| 805 | PHOE LA PYAE | U/U/U/U/U/2/4/5/3/3/U/U | 17 | 5 | 3.40 | 3.00 | 2.00 | 5.00 | 1.14 | 33.53 | 0*/0*/3 |
| 806 | AUNG MOE THAN-3 | U/U/3/2/2/3/5/4/3/3/U/U | 25 | 8 | 3.12 | 3.00 | 2.00 | 5.00 | 0.99 | 31.71 | 0*/0*/3 |
| 807 | SEIN PHYO AUNG-25 | U/U/2/2/3/3/4/3/3/4/U/U | 24 | 8 | 3.00 | 3.00 | 2.00 | 4.00 | 0.76 | 25.20 | 0*/0*/4 |
| 808 | SU KHA TIN | U/3/5/1/4/3/4/3/2/2/U/U | 27 | 9 | 3.00 | 3.00 | 1.00 | 5.00 | 1.22 | 40.82 | 0*/0*/2 |
| 809 | TOE LIN SHEIN | U/2/4/1/1/1/U/U/U/U/U/U | 9 | 5 | 1.80 | 1.00 | 1.00 | 4.00 | 1.30 | 72.44 | 0*/0*/0* |
| 810 | KYAW SAN LIN-45 | U/U/U/2/U/U/1/4/3/1/U/U | 11 | 5 | 2.20 | 2.00 | 1.00 | 4.00 | 1.30 | 59.27 | 0*/0*/1 |
| 811 | KYAW SAN LIN-25 | U/U/U/U/2/2/3/2/5/1/U/U | 15 | 6 | 2.50 | 2.00 | 1.00 | 5.00 | 1.38 | 55.14 | 0*/0*/1 |
| 812 | AUNG WIN HEIN - 7 | U/3/3/3/3/3/3/3/3/2/U/U | 26 | 9 | 2.89 | 3.00 | 2.00 | 3.00 | 0.33 | 11.54 | 0*/0*/2 |
| 813 | THIDAR | U/5/4/2/4/3/4/4/4/4/U/U | 34 | 9 | 3.78 | 4.00 | 2.00 | 5.00 | 0.83 | 22.06 | 0*/0*/4 |
| 814 | HLAING HLAING TOE-17 | U/1/2/U/U/2/1/1/U/1/U/U | 8 | 6 | 1.33 | 1.00 | 1.00 | 2.00 | 0.52 | 38.73 | 0*/0*/1 |
| 815 | AUNG TUN OO | U/U/U/1/3/2/1/2/2/2/U/U | 13 | 7 | 1.86 | 2.00 | 1.00 | 3.00 | 0.69 | 37.16 | 0*/0*/2 |
| 816 | SHWE YI-1 | U/2/2/2/1/1/2/2/2/4/U/U | 18 | 9 | 2.00 | 2.00 | 1.00 | 4.00 | 0.87 | 43.30 | 0*/0*/4 |
| 817 | KHINE LIN SOE-21 | U/U/1/2/1/2/2/3/2/3/U/U | 16 | 8 | 2.00 | 2.00 | 1.00 | 3.00 | 0.76 | 37.80 | 0*/0*/3 |
| 818 | KHINE LIN SOE-25 | U/U/2/2/2/1/2/3/2/3/1/U | 18 | 9 | 2.00 | 2.00 | 1.00 | 3.00 | 0.71 | 35.36 | 0*/0*/3 |
| 819 | CHAN MYAE NAING-5 | U/U/U/2/2/1/2/3/2/2/U/U | 14 | 7 | 2.00 | 2.00 | 1.00 | 3.00 | 0.58 | 28.87 | 0*/0*/2 |
| 820 | KHINE LIN SOE-243 | U/2/2/3/1/1/U/2/2/1/U/U | 14 | 8 | 1.75 | 2.00 | 1.00 | 3.00 | 0.71 | 40.41 | 0*/0*/1 |
| 821 | TOE TOE AUNG-2 | U/4/4/1/5/6/6/4/4/4/U/U | 38 | 9 | 4.22 | 4.00 | 1.00 | 6.00 | 1.48 | 35.08 | 0*/0*/4 |
| 822 | NGWE ZIN YAW-135 | U/1/3/2/3/U/2/1/2/1/U/U | 15 | 8 | 1.88 | 2.00 | 1.00 | 3.00 | 0.83 | 44.51 | 0*/0*/1 |
| 823 | KHINE ZIN YAW-999 | U/3/2/2/3/1/1/1/2/2/U/U | 17 | 9 | 1.89 | 2.00 | 1.00 | 3.00 | 0.78 | 41.39 | 0*/0*/2 |
| 824 | SHWE YI-52 | U/U/U/1/2/1/U/U/U/U/U/U | 4 | 3 | 1.33 | 1.00 | 1.00 | 2.00 | 0.58 | 43.30 | 0*/0*/0* |
| 825 | NGWE ZIN YAW-225 | U/U/2/1/2/U/U/2/2/2/U/U | 11 | 6 | 1.83 | 2.00 | 1.00 | 2.00 | 0.41 | 22.27 | 0*/0*/2 |
| 826 | NGWE ZIN YAW-95 | U/3/2/1/U/3/3/1/1/U/U/U | 14 | 7 | 2.00 | 2.00 | 1.00 | 3.00 | 1.00 | 50.00 | 0*/0*/0* |
| 827 | NGWE ZIN YAW-115 | U/U/2/1/U/2/U/1/U/U/U/U | 6 | 4 | 1.50 | 1.50 | 1.00 | 2.00 | 0.58 | 38.49 | 0*/0*/0* |
| 828 | SHINE HTET KYAW | U/U/U/U/1/3/3/5/3/3/U/U | 18 | 6 | 3.00 | 3.00 | 1.00 | 5.00 | 1.26 | 42.16 | 0*/0*/3 |
| 829 | CHAN MYAE NAING-7 | U/U/1/1/2/1/2/1/2/3/U/U | 13 | 8 | 1.62 | 1.50 | 1.00 | 3.00 | 0.74 | 45.79 | 0*/0*/3 |
| 830 | AUNG PHYO HLAING-9 | U/5/4/2/3/2/4/4/4/5/1/U | 34 | 10 | 3.40 | 4.00 | 1.00 | 5.00 | 1.35 | 39.70 | 0*/0*/6 |
| 831 | TOE TET PWAR | U/3/4/3/3/3/3/3/3/3/1/U | 29 | 10 | 2.90 | 3.00 | 1.00 | 4.00 | 0.74 | 25.44 | 0*/0*/3 |
| 832 | SHWE YI-440 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 833 | SEIN PHYO AUNG-81 | U/U/U/1/2/3/4/3/4/3/U/U | 20 | 7 | 2.86 | 3.00 | 1.00 | 4.00 | 1.07 | 37.42 | 0*/0*/3 |
| 834 | ANNAWAR SOE-36 | U/U/U/U/U/U/U/4/3/2/U/U | 9 | 3 | 3.00 | 3.00 | 2.00 | 4.00 | 1.00 | 33.33 | 0*/0*/2 |
| 835 | TOE TOE HLAING-1 | U/U/U/U/1/3/4/4/3/2/U/U | 17 | 6 | 2.83 | 3.00 | 1.00 | 4.00 | 1.17 | 41.26 | 0*/0*/2 |
| 836 | TOE TOE HLAING-27 | U/2/4/2/3/3/4/3/4/1/U/U | 26 | 9 | 2.89 | 3.00 | 1.00 | 4.00 | 1.05 | 36.49 | 0*/0*/1 |
| 837 | SEIN LIN HTIKE-25 | U/U/U/U/1/3/4/4/3/2/U/U | 17 | 6 | 2.83 | 3.00 | 1.00 | 4.00 | 1.17 | 41.26 | 0*/0*/2 |
| 838 | EI SU AUNG-24 | U/1/4/3/3/2/3/2/3/3/U/U | 24 | 9 | 2.67 | 3.00 | 1.00 | 4.00 | 0.87 | 32.48 | 0*/0*/3 |
| 839 | MYAT MYAT PHYO-99 | U/5/6/4/4/5/7/6/4/2/U/U | 43 | 9 | 4.78 | 5.00 | 2.00 | 7.00 | 1.48 | 31.01 | 0*/0*/2 |
| 840 | SHWE YI-880 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 841 | SU MYAT MOE-36 | U/U/2/2/3/3/4/3/3/3/U/U | 23 | 8 | 2.88 | 3.00 | 2.00 | 4.00 | 0.64 | 22.29 | 0*/0*/3 |
| 842 | MON MYAT OO-3 | U/U/U/U/1/U/U/U/U/2/1/U | 4 | 3 | 1.33 | 1.00 | 1.00 | 2.00 | 0.58 | 43.30 | 0*/1/3 |
| 843 | ZIN MIN THANT-3 | 2/1/1/2/1/2/2/1/1/U/1/1 | 15 | 11 | 1.36 | 1.00 | 1.00 | 2.00 | 0.50 | 37.00 | 1/2/2 |
| 844 | AUNG WIN PHYO-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 845 | ZAW LIN HTET | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 846 | KHINE KHINE SAN-2 | U/U/2/2/2/2/2/2/1/2/U/U | 15 | 8 | 1.88 | 2.00 | 1.00 | 2.00 | 0.35 | 18.86 | 0*/0*/2 |
| 847 | KHINE KHINE SAN-7 | U/1/3/2/4/U/1/U/U/U/U/U | 11 | 5 | 2.20 | 2.00 | 1.00 | 4.00 | 1.30 | 59.27 | 0*/0*/0* |
| 848 | FV.DANA HLAING-74 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 849 | KHAING KHAING SAN-2 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 850 | AUNG SU PAING-9 | 2/1/3/1/1/2/4/2/2/2/1/2 | 23 | 12 | 1.92 | 2.00 | 1.00 | 4.00 | 0.90 | 46.97 | 2/3/5 |
| 851 | AUNG TINE KYAW | U/U/2/3/2/3/3/2/3/2/1/4 | 25 | 10 | 2.50 | 2.50 | 1.00 | 4.00 | 0.85 | 33.99 | 4/5/7 |
| 852 | NGAR MIN | 1/1/U/U/U/U/U/U/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 853 | PYAE SONE PHYO | U/U/U/U/U/U/U/U/2/3/2/2 | 9 | 4 | 2.25 | 2.00 | 2.00 | 3.00 | 0.50 | 22.22 | 1/4/6 |
| 854 | KYAW SHU YA-1 | 1/U/U/U/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 855 | FV.TET HTET PAING-333 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 856 | TET HTET PAING-777 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 857 | FV. SU MYAT KHAING-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 858 | FV. PIN LAE AKARI-04 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 859 | FV. PIN LAE AKARI-168 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 860 | FV. PIN LAE AIKRI-09 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 861 | AUNG TOE MYAT-18 | 1/2/2/2/1/4/1/1/3/2/4/2 | 25 | 12 | 2.08 | 2.00 | 1.00 | 4.00 | 1.08 | 52.01 | 2/6/8 |
| 862 | MIN MIN TOE-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 863 | ANNAWAR SOE-16 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 864 | SOE THI HA-99 | 4/2/2/3/4/1/1/4/3/4/2/3 | 33 | 12 | 2.75 | 3.00 | 1.00 | 4.00 | 1.14 | 41.39 | 3/5/9 |
| 865 | FV.SEIN PHYO AUNG-52 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 866 | WINE NAY-9 | 8/12/15/13/13/6/13/13/8/1/U/8 | 110 | 11 | 10.00 | 12.00 | 1.00 | 15.00 | 4.17 | 41.71 | 8/8/8 |
| 867 | HTIKE LIN AUNG-1 | 1/1/3/1/3/2/2/2/2/3/1/2 | 23 | 12 | 1.92 | 2.00 | 1.00 | 3.00 | 0.79 | 41.37 | 2/3/6 |
| 868 | FV. AUNG THEIN SOE-9 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 869 | FV. SWE SWE MYAT | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 870 | HTET MYAT AUNG-9 | 1/2/2/2/1/3/2/2/4/1/U/1 | 21 | 11 | 1.91 | 2.00 | 1.00 | 4.00 | 0.94 | 49.44 | 1/1/2 |
| 871 | FV. ZAY YAR AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 872 | AUNG PYAE SONE-999 | U/2/3/2/2/2/2/3/3/3/U/2 | 24 | 10 | 2.40 | 2.00 | 2.00 | 3.00 | 0.52 | 21.52 | 2/2/5 |
| 873 | AUNG MYAT TUN-18 | U/1/4/4/5/3/3/2/1/3/U/1 | 27 | 10 | 2.70 | 3.00 | 1.00 | 5.00 | 1.42 | 52.52 | 1/1/3 |
| 874 | FV. LUCKY AUNG-7 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 875 | FV. HINN THAZIN AUNG-27 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 876 | THIDAR AUNG | U/U/1/2/3/2/1/3/2/2/2/2 | 20 | 10 | 2.00 | 2.00 | 1.00 | 3.00 | 0.67 | 33.33 | 2/4/6 |
| 877 | FV. MYO THU HTIKE-36 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 878 | FV. MYAT THAN YUN | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 879 | NGWE PIN LAE-165 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 880 | MYO MYAT AUNG-5 | U/U/U/2/U/U/U/U/U/U/U/U | 2 | 1 | 2.00 | 2.00 | 2.00 | 2.00 | — | — | 0*/0*/0* |
| 881 | TET LAN-36 | U/U/1/2/3/3/3/3/2/2/3/3 | 25 | 10 | 2.50 | 3.00 | 1.00 | 3.00 | 0.71 | 28.28 | 3/5/8 |
| 882 | FV. MOE KAUNG KIN-75 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 883 | HTIKE THU SAN-7 | U/U/U/U/4/7/8/3/2/1/U/U | 25 | 6 | 4.17 | 3.50 | 1.00 | 8.00 | 2.79 | 66.88 | 0*/0*/1 |
| 884 | KAUNG PYAE SONE | U/U/2/2/1/2/U/3/3/2/1/2 | 18 | 9 | 2.00 | 2.00 | 1.00 | 3.00 | 0.71 | 35.36 | 2/3/5 |
| 885 | HTIKE THU SAN-27 | U/U/U/U/U/U/3/2/3/2/U/U | 10 | 4 | 2.50 | 2.50 | 2.00 | 3.00 | 0.58 | 23.09 | 0*/0*/2 |
| 886 | FV. HTOO HTET AUNG-999 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 887 | AUNG NAING THU-5 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 888 | SHWE YI-23 | U/U/2/1/2/3/5/4/3/4/U/U | 24 | 8 | 3.00 | 3.00 | 1.00 | 5.00 | 1.31 | 43.64 | 0*/0*/4 |
| 889 | FV. HTAY HTAY-73 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 890 | FV. ANAWAR HLWAN-995 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 891 | A 997 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 892 | SHWE MING TWAY-7 | U/U/U/1/2/1/3/1/U/U/U/2 | 10 | 6 | 1.67 | 1.50 | 1.00 | 3.00 | 0.82 | 48.99 | 2/2/2 |
| 893 | PYAE PHYO TUN-31 | U/U/U/U/1/2/2/2/1/2/U/U | 10 | 6 | 1.67 | 2.00 | 1.00 | 2.00 | 0.52 | 30.98 | 0*/0*/2 |
| 894 | AUNG THEIN TOE-34 | U/U/U/U/U/1/2/2/2/2/U/U | 9 | 5 | 1.80 | 2.00 | 1.00 | 2.00 | 0.45 | 24.85 | 0*/0*/2 |
| 895 | THIRI YADANAR-7 | U/U/U/U/U/1/2/3/3/U/U/U | 9 | 4 | 2.25 | 2.50 | 1.00 | 3.00 | 0.96 | 42.55 | 0*/0*/0* |
| 896 | SHWE YEE-9 | U/U/U/2/2/2/5/3/3/3/U/U | 20 | 7 | 2.86 | 3.00 | 2.00 | 5.00 | 1.07 | 37.42 | 0*/0*/3 |
| 897 | KHINE KHINE SAN-8 | U/U/U/U/U/U/U/1/U/1/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/1 |
| 898 | PIT TAI HTAUNG-81 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 899 | PIT TAI HTAUNG-18 | U/U/U/U/1/1/U/U/U/U/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 900 | SHWE LINN-3 | U/1/U/15/13/22/14/10/2/U/U/U | 77 | 7 | 11.00 | 13.00 | 1.00 | 22.00 | 7.44 | 67.62 | 0*/0*/0* |
| 901 | FV.MYAT THU YA-11 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 902 | SHWE NADI-99 | U/U/U/U/3/5/6/5/1/U/U/U | 20 | 5 | 4.00 | 5.00 | 1.00 | 6.00 | 2.00 | 50.00 | 0*/0*/0* |
| 903 | AUNG THU KHA-12 | U/U/U/U/U/2/2/1/1/2/U/U | 8 | 5 | 1.60 | 2.00 | 1.00 | 2.00 | 0.55 | 34.23 | 0*/0*/2 |
| 904 | MYAT MYAT AUNG-45 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 905 | ZAR NI HEIN | U/U/U/U/18/26/19/18/19/3/4/21 | 128 | 8 | 16.00 | 18.50 | 3.00 | 26.00 | 8.14 | 50.89 | 21/24/28 |
| 906 | KHINE KHINE SAN-4 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 907 | KAUNG PYI SHLAN | U/U/U/U/U/3/3/U/U/U/U/U | 6 | 2 | 3.00 | 3.00 | 3.00 | 3.00 | 0.00 | 0.00 | 0*/0*/0* |
| 908 | ZAR NI HTIKE-47 | U/U/U/U/1/27/22/17/18/5/3/14 | 107 | 8 | 13.38 | 15.50 | 1.00 | 27.00 | 9.46 | 70.70 | 14/17/21 |
| 909 | AUNG MYINT NAING-9 | U/U/U/U/U/10/4/4/3/5/1/6 | 33 | 7 | 4.71 | 4.00 | 1.00 | 10.00 | 2.81 | 59.64 | 6/7/11 |
| 910 | FV.LIN LIN HTET | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 911 | HTOO HTOO TOE-5 | U/U/U/U/U/2/2/1/3/2/U/U | 10 | 5 | 2.00 | 2.00 | 1.00 | 3.00 | 0.71 | 35.36 | 0*/0*/2 |
| 912 | LIN HTET HTET AUNG | U/U/U/U/U/1/3/1/2/3/U/U | 10 | 5 | 2.00 | 2.00 | 1.00 | 3.00 | 1.00 | 50.00 | 0*/0*/3 |
| 913 | KAUNG PYI SHLAN-5 | U/U/U/U/U/2/6/U/U/U/U/U | 8 | 2 | 4.00 | 4.00 | 2.00 | 6.00 | 2.83 | 70.71 | 0*/0*/0* |
| 914 | YA DANAR TOE-97 | U/U/U/U/U/1/3/2/3/3/1/U | 13 | 6 | 2.17 | 2.50 | 1.00 | 3.00 | 0.98 | 45.38 | 0*/0*/3 |
| 915 | FV. TOE TOE LWIN-49 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 916 | AUNG MOE THAN-3 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 917 | FV. LIN THAN OO-5 | U/2/3/1/3/2/3/2/2/3/U/U | 21 | 9 | 2.33 | 2.00 | 1.00 | 3.00 | 0.71 | 30.30 | 0*/0*/2 |
| 918 | SHWE NGAMAN-2 | U/U/U/U/U/U/14/19/15/1/U/1 | 50 | 5 | 10.00 | 14.00 | 1.00 | 19.00 | 8.43 | 84.26 | 1/1/1 |
| 919 | NGWE LIN AUNG | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 920 | MYAT MIN THU-9 | U/U/U/U/U/U/U/45/49/1/U/24 | 119 | 4 | 29.75 | 34.50 | 1.00 | 49.00 | 22.08 | 74.22 | 24/24/24 |
| 921 | WYNE WYNE | U/U/U/U/U/U/U/27/17/U/U/11 | 55 | 3 | 18.33 | 17.00 | 11.00 | 27.00 | 8.08 | 44.09 | 11/11/11 |
| 922 | YADANAR TOE TET WIN-99 | U/U/U/U/U/U/U/2/5/4/4/6 | 21 | 5 | 4.20 | 4.00 | 2.00 | 6.00 | 1.48 | 35.32 | 6/10/14 |
| 923 | FV. AUNG SU MON-39 | U/U/U/U/U/U/U/2/3/4/U/U | 9 | 3 | 3.00 | 3.00 | 2.00 | 4.00 | 1.00 | 33.33 | 0*/0*/3 |
| 924 | MV.YADANAR LIN SEIN PHYO | U/1/1/U/2/U/U/U/U/U/U/U | 4 | 3 | 1.33 | 1.00 | 1.00 | 2.00 | 0.58 | 43.30 | 0*/0*/0* |
| 925 | MV.AUNG CHAN THAR-18 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 926 | AUNG SEIN MYAT-3 | U/U/U/1/1/2/U/1/2/U/1/1 | 9 | 7 | 1.29 | 1.00 | 1.00 | 2.00 | 0.49 | 37.95 | 0*/1/2 |
| 927 | MV.PYI PHYO TUN-15 | U/U/U/U/U/U/U/U/U/U/U/1 | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 1/1/1 |
| 928 | MV. WE THAR KHAR | U/1/U/U/2/2/2/1/U/U/1/U | 9 | 6 | 1.50 | 1.50 | 1.00 | 2.00 | 0.55 | 36.51 | 0*/1/1 |
| 929 | MV.AUNG THEIN THAN-9 | U/1/U/1/1/1/U/U/U/U/U/U | 4 | 4 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/0* |
| 930 | MV.KHINE ZIN YAW-99 | U/U/U/U/U/1/U/1/2/1/1/1 | 7 | 6 | 1.17 | 1.00 | 1.00 | 2.00 | 0.41 | 34.99 | 1/2/3 |
| 931 | MV. YE WINT AUNG | U/U/1/1/U/1/1/1/U/2/U/U | 7 | 6 | 1.17 | 1.00 | 1.00 | 2.00 | 0.41 | 34.99 | 0*/0*/1 |
| 932 | MV.ZWE MYINT MYAT TUN-11 | 1/U/U/U/U/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 933 | MV.AUNG SEIN MYAT-7 | 1/U/U/1/U/1/U/U/U/1/U/U | 4 | 4 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/1 |
| 934 | MV.WAY PON LA | U/U/U/1/U/U/U/U/U/1/U/U | 2 | 2 | 1.00 | 1.00 | 1.00 | 1.00 | 0.00 | 0.00 | 0*/0*/1 |
| 935 | MV.ALLIANCE-001 | U/U/1/U/U/U/U/U/2/1/U/U | 4 | 3 | 1.33 | 1.00 | 1.00 | 2.00 | 0.58 | 43.30 | 0*/0*/1 |
| 936 | MV.KHINE ZIN YAW-07 | U/U/2/2/4/U/U/U/U/U/U/U | 8 | 3 | 2.67 | 2.00 | 2.00 | 4.00 | 1.15 | 43.30 | 0*/0*/0* |
| 937 | MV.AUNG MYITTAR-541 | U/U/U/U/1/U/U/U/U/U/U/U | 1 | 1 | 1.00 | 1.00 | 1.00 | 1.00 | — | — | 0*/0*/0* |
| 938 | MV.AUNG MYITTAR-54 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |
| 939 | NGWE KAN MAW-99 | U/U/U/U/U/U/U/U/U/U/U/U | 0 | 0 | — | — | — | — | — | — | 0*/0*/0* |

## A4. รายเรือ: Target / reference / deviation ล่าสุด PPS สำหรับทั้งสาม W

endpoint=2026-07-01; descriptive minimum reference=10; **ไม่ใช่ระดับ Vessel Risk**
คอลัมน์ Ref เรียง `N / positive blocks / mean / SD / CV%`
คอลัมน์ Δ เป็น signed% (absolute%); เครื่องหมายบวก/ลบไม่ถูกทิ้ง
รหัส `TU`=Target ไม่พบแถว, `RU`=reference block ไม่พบแถว, `NH`=history ไม่พอ, `SS`=span ไม่พอ
ทั้งหมดเป็น N/A ไม่คำนวณ deviation และไม่ให้ risk LOW
แม้มีค่า Δ ก็ยังมีข้อจำกัด availability/coverage ตามข้อ 4–5

| ID | เรือ | C30 | Ref30 | Δ30 | C60 | Ref60 | Δ60 | C90 | Ref90 | Δ90 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 517 | AUNG KO PHYO | 0* | 99/5/N/A | N/A-TU | 0* | 101/3/N/A | N/A-TU | 0* | 104/3/N/A | N/A-TU |
| 518 | NGAR JAPAN-45 | 4 | 14/6/N/A | N/A-RU | 4 | 14/4/N/A | N/A-RU | 4 | 16/3/N/A | N/A-RU |
| 519 | ZIN MAR SOE-999 | 0* | 39/10/N/A | N/A-TU | 0* | 40/6/N/A | N/A-TU | 0* | 44/4/N/A | N/A-TU |
| 520 | YOON LA PYAE LIN-9 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU |
| 521 | PHOO PHOO-3 | 5 | 51/11/N/A | N/A-RU | 11 | 51/6/8.50/1.87/22.01 | +29.41 (29.41) | 11 | 51/4/12.75/2.22/17.39 | -13.73 (13.73) |
| 522 | AUNG SOE MIN | 0* | 18/6/N/A | N/A-TU | 0* | 18/4/N/A | N/A-TU | 0* | 18/2/N/A | N/A-TU |
| 523 | SHWE MOE-99 | 2 | 25/11/N/A | N/A-RU | 4 | 24/6/4.00/1.67/41.83 | +0.00 (0.00) | 7 | 23/4/5.75/2.06/35.85 | +21.74 (21.74) |
| 524 | TIN TUN AUNG | 0* | 26/8/N/A | N/A-TU | 0* | 26/5/N/A | N/A-TU | 0* | 30/4/N/A | N/A-TU |
| 525 | TAING HTET KYAW-7 | 1 | 23/7/N/A | N/A-RU | 1 | 23/5/N/A | N/A-RU | 1 | 23/3/N/A | N/A-RU |
| 526 | MIN PYI KYAW-9 | 5 | 33/10/N/A | N/A-RU | 5 | 37/6/6.17/1.83/29.75 | -18.92 (18.92) | 5 | 38/4/9.50/2.38/25.06 | -47.37 (47.37) |
| 527 | PYI PHYO TUN-33 | 0* | 4/3/N/A | N/A-TU | 0* | 5/3/N/A | N/A-TU | 0* | 8/2/N/A | N/A-TU |
| 528 | SOE SOE LIN LIN-1 | 0* | 18/9/N/A | N/A-TU | 0* | 20/6/N/A | N/A-TU | 2 | 20/4/5.00/2.94/58.88 | -60.00 (60.00) |
| 529 | CHIT THA MEE-27 | 1 | 30/5/N/A | N/A-RU | 1 | 30/4/N/A | N/A-RU | 3 | 29/3/N/A | N/A-RU |
| 530 | NGWE YA HMONE-7 | 0* | 20/7/N/A | N/A-TU | 0* | 20/4/N/A | N/A-TU | 0* | 23/4/N/A | N/A-TU |
| 531 | AUNG MYINT TAR-9 | 0* | 20/7/N/A | N/A-TU | 0* | 20/4/N/A | N/A-TU | 0* | 21/4/N/A | N/A-TU |
| 532 | DANA HLAING-17 | 7 | 44/10/N/A | N/A-RU | 7 | 44/6/7.33/3.01/41.06 | -4.55 (4.55) | 7 | 48/4/12.00/4.55/37.88 | -41.67 (41.67) |
| 533 | PHYO PHYO KYAW | 2 | 27/12/2.25/0.75/33.50 | -11.11 (11.11) | 4 | 29/6/4.83/1.72/35.64 | -17.24 (17.24) | 6 | 31/4/7.75/2.87/37.06 | -22.58 (22.58) |
| 534 | MYAT THU AUNG-15 | 3 | 39/9/N/A | N/A-RU | 3 | 39/5/N/A | N/A-RU | 3 | 42/4/10.50/5.26/50.09 | -71.43 (71.43) |
| 535 | PHYO THET AUNG | 1 | 30/10/N/A | N/A-RU | 1 | 31/6/5.17/2.23/43.13 | -80.65 (80.65) | 1 | 31/4/7.75/4.27/55.12 | -87.10 (87.10) |
| 536 | HTOO HTOO | 4 | 39/12/3.25/0.62/19.13 | +23.08 (23.08) | 7 | 40/6/6.67/0.82/12.25 | +5.00 (5.00) | 10 | 40/4/10.00/1.41/14.14 | +0.00 (0.00) |
| 537 | GON YAUNG | 0* | 7/4/N/A | N/A-TU | 0* | 7/3/N/A | N/A-TU | 0* | 10/3/N/A | N/A-TU |
| 538 | TINE HTET KYAW-27 | 1 | 16/7/N/A | N/A-RU | 4 | 13/4/N/A | N/A-RU | 6 | 12/3/N/A | N/A-RU |
| 539 | AUNG TA KHON-777 | 2 | 23/11/N/A | N/A-RU | 3 | 23/6/3.83/1.33/34.67 | -21.74 (21.74) | 3 | 24/4/6.00/1.41/23.57 | -50.00 (50.00) |
| 540 | THOON SHWE SIN | 0* | 21/8/N/A | N/A-TU | 0* | 22/5/N/A | N/A-TU | 0* | 23/4/N/A | N/A-TU |
| 541 | DHANA THARYI-1 | 0* | 61/8/N/A | N/A-TU | 0* | 72/5/N/A | N/A-TU | 0* | 76/4/N/A | N/A-TU |
| 542 | HSU WAI PHYO-108 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU |
| 543 | SOE PYI SONE-7 | 2 | 25/12/2.08/0.51/24.72 | -4.00 (4.00) | 4 | 27/6/4.50/1.05/23.31 | -11.11 (11.11) | 6 | 29/4/7.25/1.89/26.11 | -17.24 (17.24) |
| 544 | JUE JUE SAN-9 | 4 | 31/11/N/A | N/A-RU | 9 | 27/6/4.50/2.43/53.98 | +100.00 (100.00) | 11 | 28/4/7.00/3.65/52.16 | +57.14 (57.14) |
| 545 | NYEIN CHAN AUNG-11 | 0* | 21/9/N/A | N/A-TU | 1 | 22/5/N/A | N/A-RU | 4 | 21/3/N/A | N/A-RU |
| 546 | NYEIN CHAN AUNG-5 | 4 | 28/11/N/A | N/A-RU | 7 | 26/6/4.33/1.75/40.41 | +61.54 (61.54) | 9 | 26/4/6.50/2.52/38.72 | +38.46 (38.46) |
| 547 | DANA HLAING-44 | 7 | 59/12/4.92/1.44/29.36 | +42.37 (42.37) | 13 | 59/6/9.83/2.04/20.76 | +32.20 (32.20) | 14 | 61/4/15.25/0.50/3.28 | -8.20 (8.20) |
| 548 | MYINT MYAT THU-99 | 1 | 18/5/N/A | N/A-RU | 1 | 18/3/N/A | N/A-RU | 1 | 20/3/N/A | N/A-RU |
| 549 | PAW MYAR | 0* | 344/9/N/A | N/A-TU | 0* | 356/5/N/A | N/A-TU | 0* | 373/4/N/A | N/A-TU |
| 550 | NYEIN CHAN AUNG-3 | 2 | 40/12/3.33/0.65/19.54 | -40.00 (40.00) | 5 | 41/6/6.83/1.17/17.11 | -26.83 (26.83) | 9 | 40/4/10.00/1.41/14.14 | -10.00 (10.00) |
| 551 | SHIN SHIN | 0* | 68/7/N/A | N/A-TU | 0* | 76/4/N/A | N/A-TU | 0* | 79/3/N/A | N/A-TU |
| 552 | MON MYAT AUNG-1 | 0* | 33/8/N/A | N/A-TU | 0* | 33/5/N/A | N/A-TU | 0* | 35/4/N/A | N/A-TU |
| 553 | AUNG MYINT NAING | 13 | 175/12/14.58/2.71/18.60 | -10.86 (10.86) | 30 | 172/6/28.67/2.88/10.03 | +4.65 (4.65) | 43 | 171/4/42.75/3.50/8.19 | +0.58 (0.58) |
| 554 | NAING LINN AUNG | 1 | 26/10/N/A | N/A-RU | 4 | 23/5/N/A | N/A-RU | 4 | 23/3/N/A | N/A-RU |
| 555 | HTET HTET WIN | 0* | 31/7/N/A | N/A-TU | 0* | 35/5/N/A | N/A-TU | 0* | 38/4/N/A | N/A-TU |
| 556 | THEIN THAN PHYO-5 | 0* | 219/8/N/A | N/A-TU | 0* | 255/5/N/A | N/A-TU | 0* | 260/4/N/A | N/A-TU |
| 557 | ZIN MAR SOE-1 | 0* | 20/5/N/A | N/A-TU | 0* | 20/3/N/A | N/A-TU | 0* | 20/2/N/A | N/A-TU |
| 558 | MYAT MOE | 0* | 6/2/N/A | N/A-TU | 0* | 6/1/N/A | N/A-TU | 0* | 6/1/N/A | N/A-TU |
| 559 | YADANAR TUN-555 | 0* | 31/9/N/A | N/A-TU | 0* | 31/5/N/A | N/A-TU | 0* | 35/4/N/A | N/A-TU |
| 560 | ZIN MAR SOE-5 | 0* | 20/8/N/A | N/A-TU | 0* | 20/5/N/A | N/A-TU | 0* | 22/4/N/A | N/A-TU |
| 561 | TOE TOE AUNG-27 | 2 | 23/10/N/A | N/A-RU | 2 | 23/6/3.83/2.23/58.14 | -47.83 (47.83) | 2 | 25/4/6.25/2.36/37.81 | -68.00 (68.00) |
| 562 | NGWE KAN MAW-9 | 0* | 15/8/N/A | N/A-TU | 0* | 15/5/N/A | N/A-TU | 0* | 17/4/N/A | N/A-TU |
| 563 | MA SHWE OO-99 | 0* | 2/2/N/A | N/A-TU | 0* | 3/2/N/A | N/A-TU | 0* | 4/3/N/A | N/A-TU |
| 564 | AUNG THEIN TOE-25 | 0* | 9/6/N/A | N/A-TU | 0* | 9/4/N/A | N/A-TU | 0* | 12/3/N/A | N/A-TU |
| 565 | TOE TET AUNG-63 | 5 | 38/11/N/A | N/A-RU | 10 | 34/6/5.67/3.20/56.54 | +76.47 (76.47) | 16 | 30/4/7.50/4.20/56.04 | +113.33 (113.33) |
| 566 | WINE NAY-7 | 10 | 124/10/N/A | N/A-RU | 20 | 161/6/26.83/25.13/93.67 | -25.47 (25.47) | 20 | 193/4/48.25/37.94/78.64 | -58.55 (58.55) |
| 567 | THEIN THAN YU | 0* | 12/5/N/A | N/A-TU | 0* | 12/4/N/A | N/A-TU | 0* | 15/3/N/A | N/A-TU |
| 568 | ENGIN PHYU-11 | 0* | 14/5/N/A | N/A-TU | 0* | 14/3/N/A | N/A-TU | 0* | 14/2/N/A | N/A-TU |
| 569 | SHWE NADI-117 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU |
| 570 | MA SHWE OO-777 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU |
| 571 | PYI PHYO TUN-3 | 0* | 5/3/N/A | N/A-TU | 0* | 5/2/N/A | N/A-TU | 0* | 8/2/N/A | N/A-TU |
| 572 | KAY TI-75 | 0* | 75/8/N/A | N/A-TU | 0* | 75/4/N/A | N/A-TU | 1 | 74/3/N/A | N/A-RU |
| 573 | SHWE MOE-2 | 1 | 19/10/N/A | N/A-RU | 2 | 21/6/3.50/1.87/53.45 | -42.86 (42.86) | 2 | 24/4/6.00/2.45/40.82 | -66.67 (66.67) |
| 574 | KO KO HTWE | 0* | 0/0/N/A | N/A-TU | 0* | 6/1/N/A | N/A-TU | 0* | 16/1/N/A | N/A-TU |
| 575 | SHWE YI-82 | 0* | 2/1/N/A | N/A-TU | 0* | 2/1/N/A | N/A-TU | 0* | 3/2/N/A | N/A-TU |
| 576 | KAUNG PYI-2 | 0* | 95/7/N/A | N/A-TU | 0* | 109/4/N/A | N/A-TU | 0* | 116/3/N/A | N/A-TU |
| 577 | KYAW BO HEIN | 2 | 36/12/3.00/1.04/34.82 | -33.33 (33.33) | 6 | 38/6/6.33/1.97/31.05 | -5.26 (5.26) | 8 | 39/4/9.75/3.20/32.84 | -17.95 (17.95) |
| 578 | PHOO PHOO | 0* | 136/8/N/A | N/A-TU | 0* | 139/5/N/A | N/A-TU | 0* | 148/4/N/A | N/A-TU |
| 579 | MIBA MYINTTAR-777 | 2 | 104/10/N/A | N/A-RU | 8 | 107/6/17.83/20.03/112.34 | -55.14 (55.14) | 8 | 116/4/29.00/22.23/76.64 | -72.41 (72.41) |
| 580 | CHIT PHYO AUNG-9 | 0* | 143/9/N/A | N/A-TU | 0* | 148/5/N/A | N/A-TU | 0* | 150/4/N/A | N/A-TU |
| 581 | YATANARLIN | 0* | 160/10/N/A | N/A-TU | 0* | 176/6/N/A | N/A-TU | 1 | 177/4/44.25/26.91/60.82 | -97.74 (97.74) |
| 582 | NAING NAING-2 | 0* | 14/3/N/A | N/A-TU | 0* | 19/2/N/A | N/A-TU | 0* | 25/2/N/A | N/A-TU |
| 583 | SOE THI HA-999 | 3 | 33/12/2.75/1.29/46.84 | +9.09 (9.09) | 7 | 30/6/5.00/2.00/40.00 | +40.00 (40.00) | 10 | 30/4/7.50/1.91/25.53 | +33.33 (33.33) |
| 584 | AHR MAN PYAE-3 | 4 | 34/12/2.83/1.03/36.35 | +41.18 (41.18) | 8 | 32/6/5.33/1.51/28.23 | +50.00 (50.00) | 11 | 30/4/7.50/2.38/31.74 | +46.67 (46.67) |
| 585 | SOE THI HA-9 | 3 | 33/12/2.75/1.06/38.37 | +9.09 (9.09) | 5 | 32/6/5.33/1.86/34.91 | -6.25 (6.25) | 9 | 31/4/7.75/2.50/32.26 | +16.13 (16.13) |
| 586 | SOE THI HA-5 | 3 | 31/11/N/A | N/A-RU | 6 | 30/6/5.00/1.79/35.78 | +20.00 (20.00) | 8 | 31/4/7.75/2.50/32.26 | +3.23 (3.23) |
| 587 | YAN LIN KYAW-11 | 0* | 5/2/N/A | N/A-TU | 0* | 5/2/N/A | N/A-TU | 0* | 9/2/N/A | N/A-TU |
| 588 | NGWE LA YAUNG | 0* | 13/5/N/A | N/A-TU | 0* | 13/3/N/A | N/A-TU | 0* | 15/3/N/A | N/A-TU |
| 589 | KAUNG SAN-1 | 10 | 295/12/24.58/11.94/48.58 | -59.32 (59.32) | 37 | 284/6/47.33/24.68/52.14 | -21.83 (21.83) | 46 | 278/4/69.50/29.08/41.84 | -33.81 (33.81) |
| 590 | JUE JUE SAN-15 | 0* | 23/7/N/A | N/A-TU | 0* | 24/5/N/A | N/A-TU | 3 | 24/3/N/A | N/A-RU |
| 591 | JUE JUE SAN-5 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 592 | WINE NAY-333 | 10 | 60/10/N/A | N/A-RU | 20 | 54/6/9.00/8.00/88.89 | +122.22 (122.22) | 21 | 55/4/13.75/7.27/52.90 | +52.73 (52.73) |
| 593 | THIDAR AUNG-3 | 2 | 30/12/2.50/0.90/36.18 | -20.00 (20.00) | 5 | 31/6/5.17/1.94/37.56 | -3.23 (3.23) | 7 | 34/4/8.50/3.70/43.49 | -17.65 (17.65) |
| 594 | PYAE PHYO HLAING-7 | 0* | 20/5/N/A | N/A-TU | 0* | 20/3/N/A | N/A-TU | 0* | 24/3/N/A | N/A-TU |
| 595 | PYAE PHYO MAUNG-41 | 3 | 27/10/N/A | N/A-RU | 5 | 26/6/4.33/2.80/64.73 | +15.38 (15.38) | 7 | 26/4/6.50/4.73/72.70 | +7.69 (7.69) |
| 596 | AUNG SU PAING | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU |
| 597 | AI AI | 0* | 166/10/N/A | N/A-TU | 0* | 186/6/N/A | N/A-TU | 0* | 194/4/N/A | N/A-TU |
| 598 | PYAE HEIN HTET-9 | 3 | 30/11/N/A | N/A-RU | 7 | 28/6/4.67/1.86/39.90 | +50.00 (50.00) | 7 | 28/4/7.00/2.58/36.89 | +0.00 (0.00) |
| 599 | SOE THIDAR-3 | 0* | 16/6/N/A | N/A-TU | 0* | 16/3/N/A | N/A-TU | 0* | 18/4/N/A | N/A-TU |
| 600 | WIN YADANAR-5 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 601 | KAUNG PYI SONE-77 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU |
| 602 | NGWE TOE PWAR-7 | 2 | 38/12/3.17/1.03/32.52 | -36.84 (36.84) | 5 | 39/6/6.50/1.87/28.78 | -23.08 (23.08) | 10 | 36/4/9.00/2.16/24.00 | +11.11 (11.11) |
| 603 | MOE KAUNG | 0* | 5/1/N/A | N/A-TU | 0* | 5/1/N/A | N/A-TU | 0* | 7/2/N/A | N/A-TU |
| 604 | TOE TAT AUNG-18 | 4 | 49/12/4.08/0.67/16.37 | -2.04 (2.04) | 8 | 49/6/8.17/1.17/14.31 | -2.04 (2.04) | 11 | 50/4/12.50/1.00/8.00 | -12.00 (12.00) |
| 605 | HEIN | 0* | 28/7/N/A | N/A-TU | 0* | 28/4/N/A | N/A-TU | 0* | 29/4/N/A | N/A-TU |
| 606 | DANA HLAING-77 | 6 | 61/12/5.08/1.24/24.40 | +18.03 (18.03) | 12 | 60/6/10.00/2.00/20.00 | +20.00 (20.00) | 14 | 61/4/15.25/0.96/6.28 | -8.20 (8.20) |
| 607 | SHAUNG SAN TUN-1 | 2 | 65/11/N/A | N/A-RU | 8 | 65/6/10.83/2.93/27.02 | -26.15 (26.15) | 14 | 67/4/16.75/4.03/24.07 | -16.42 (16.42) |
| 608 | HSU WAI PHYO-99 | 0* | 15/9/N/A | N/A-TU | 2 | 14/5/N/A | N/A-RU | 5 | 13/4/3.25/1.71/52.55 | +53.85 (53.85) |
| 609 | YADANAR TUN-9 | 0* | 0/0/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU |
| 610 | HSU WAI PHYO-63 | 0* | 11/7/N/A | N/A-TU | 2 | 9/3/N/A | N/A-RU | 4 | 10/3/N/A | N/A-RU |
| 611 | SU WAI PHYO-27 | 0* | 12/8/N/A | N/A-TU | 2 | 10/4/N/A | N/A-RU | 5 | 10/3/N/A | N/A-RU |
| 612 | AUNG PYAE SAN | 0* | 1/1/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU | 0* | 6/1/N/A | N/A-TU |
| 613 | DANA AHR MAN-3 | 0* | 8/4/N/A | N/A-TU | 0* | 9/4/N/A | N/A-TU | 0* | 11/3/N/A | N/A-TU |
| 614 | YADANAR AYE | 0* | 1/1/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU | 0* | 3/2/N/A | N/A-TU |
| 615 | PHYO HTET ZAW-1 | 0* | 12/6/N/A | N/A-TU | 0* | 12/3/N/A | N/A-TU | 1 | 15/3/N/A | N/A-RU |
| 616 | SHWE YATI LIN | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 617 | TUN LIN YAUNG-18 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 618 | NGWE LIN YAUNG | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 2/1/N/A | N/A-TU |
| 619 | NGWE LIN YAUNG-1 | 0* | 7/4/N/A | N/A-TU | 0* | 7/3/N/A | N/A-TU | 0* | 8/3/N/A | N/A-TU |
| 620 | AUNG THEIN TOE-3 | 0* | 24/9/N/A | N/A-TU | 0* | 28/6/N/A | N/A-TU | 0* | 31/4/N/A | N/A-TU |
| 621 | SHWE TOE TOE-333 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 622 | YADANAR SOE-9 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU |
| 623 | TET LAN-61 | 0* | 2/1/N/A | N/A-TU | 0* | 5/1/N/A | N/A-TU | 0* | 8/1/N/A | N/A-TU |
| 624 | AUNG MYAT TUN-27 | 3 | 46/12/3.83/0.83/21.78 | -21.74 (21.74) | 8 | 45/6/7.50/0.84/11.16 | +6.67 (6.67) | 12 | 45/4/11.25/0.96/8.51 | +6.67 (6.67) |
| 625 | PYI PHYO TUN-37 | 0* | 8/4/N/A | N/A-TU | 0* | 9/3/N/A | N/A-TU | 0* | 10/3/N/A | N/A-TU |
| 626 | YADANAR TOE TET WIN | 5 | 68/12/5.67/0.89/15.66 | -11.76 (11.76) | 11 | 69/6/11.50/1.76/15.31 | -4.35 (4.35) | 17 | 71/4/17.75/2.87/16.18 | -4.23 (4.23) |
| 627 | PYI PHYO TUN-35 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 628 | NGWE ZIN YAW-2 | 0* | 10/8/N/A | N/A-TU | 0* | 14/6/N/A | N/A-TU | 1 | 14/4/3.50/1.29/36.89 | -71.43 (71.43) |
| 629 | SHWE HEIN SAN | 1 | 12/8/N/A | N/A-RU | 2 | 11/4/N/A | N/A-RU | 3 | 11/4/2.75/2.36/85.92 | +9.09 (9.09) |
| 630 | AUNG PYI SONE-45 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 631 | AUNG TOE MYAT-1 | 0* | 2/2/N/A | N/A-TU | 0* | 3/2/N/A | N/A-TU | 0* | 8/2/N/A | N/A-TU |
| 632 | AUNG MYAT TUN-1 | 3 | 24/8/N/A | N/A-RU | 6 | 26/5/N/A | N/A-RU | 8 | 27/4/6.75/4.99/73.95 | +18.52 (18.52) |
| 633 | THAN HTAY AUNG-567 | 2 | 36/12/3.00/0.60/20.10 | -33.33 (33.33) | 5 | 36/6/6.00/0.89/14.91 | -16.67 (16.67) | 8 | 36/4/9.00/1.41/15.71 | -11.11 (11.11) |
| 634 | SHWE MINE TWAY | 0* | 31/12/N/A | N/A-TU | 2 | 35/6/5.83/2.32/39.71 | -65.71 (65.71) | 6 | 35/4/8.75/3.86/44.14 | -31.43 (31.43) |
| 635 | PYAE PHYO MAUNG-54 | 0* | 3/2/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU | 0* | 4/2/N/A | N/A-TU |
| 636 | ZIN MIN THANT - 9 | 2 | 20/10/N/A | N/A-RU | 4 | 20/5/N/A | N/A-RU | 5 | 20/4/5.00/2.16/43.20 | +0.00 (0.00) |
| 637 | TOE TET KYAW-99 | 0* | 20/6/N/A | N/A-TU | 0* | 20/4/N/A | N/A-TU | 0* | 20/2/N/A | N/A-TU |
| 638 | AUNG SU PAING-7 | 2 | 13/6/N/A | N/A-RU | 4 | 12/4/N/A | N/A-RU | 4 | 12/3/N/A | N/A-RU |
| 639 | YA MIN THU | 0* | 22/4/N/A | N/A-TU | 0* | 26/3/N/A | N/A-TU | 0* | 35/2/N/A | N/A-TU |
| 640 | DANA HLAING-22 | 8 | 22/9/N/A | N/A-RU | 8 | 22/5/N/A | N/A-RU | 8 | 26/4/6.50/2.08/32.03 | +23.08 (23.08) |
| 641 | KAN KAUNG | 0* | 28/9/N/A | N/A-TU | 0* | 29/6/N/A | N/A-TU | 0* | 29/4/N/A | N/A-TU |
| 642 | YAN KYAW AUNG-3 | 0* | 1/1/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU | 0* | 5/1/N/A | N/A-TU |
| 643 | PYI YADANAR KYAW | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 644 | MOE MOE AUNG-1 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU |
| 645 | SHWE MINGALA-7 | 0* | 8/4/N/A | N/A-TU | 0* | 11/3/N/A | N/A-TU | 0* | 13/3/N/A | N/A-TU |
| 646 | SOE HLAING MOE-7 | 0* | 4/3/N/A | N/A-TU | 0* | 4/2/N/A | N/A-TU | 0* | 6/3/N/A | N/A-TU |
| 647 | PYI PHYO AUNG-7 | 0* | 11/6/N/A | N/A-TU | 0* | 11/4/N/A | N/A-TU | 0* | 12/3/N/A | N/A-TU |
| 648 | SHWE YI-7 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU |
| 649 | YADANAR WIN-5 | 0* | 4/2/N/A | N/A-TU | 0* | 5/2/N/A | N/A-TU | 0* | 5/2/N/A | N/A-TU |
| 650 | SOE THI HA | 4 | 25/11/N/A | N/A-RU | 6 | 24/6/4.00/2.00/50.00 | +50.00 (50.00) | 8 | 24/4/6.00/2.58/43.03 | +33.33 (33.33) |
| 651 | PYAE PHYO MAUNG-555 | 0* | 8/5/N/A | N/A-TU | 0* | 9/4/N/A | N/A-TU | 0* | 10/3/N/A | N/A-TU |
| 652 | SOE THIDAR | 4 | 36/11/N/A | N/A-RU | 7 | 38/6/6.33/2.66/41.97 | +10.53 (10.53) | 7 | 38/4/9.50/1.73/18.23 | -26.32 (26.32) |
| 653 | MYAT MYAT AUNG-50 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU |
| 654 | TOE TAT AUNG-3 | 1 | 18/12/1.50/0.52/34.82 | -33.33 (33.33) | 2 | 18/6/3.00/0.63/21.08 | -33.33 (33.33) | 3 | 19/4/4.75/0.50/10.53 | -36.84 (36.84) |
| 655 | HSU YADANAR LIN | 0* | 38/5/N/A | N/A-TU | 0* | 38/3/N/A | N/A-TU | 0* | 40/3/N/A | N/A-TU |
| 656 | PYAE PHYO MAUNG-14 | 3 | 32/11/N/A | N/A-RU | 5 | 31/6/5.17/2.64/51.09 | -3.23 (3.23) | 8 | 30/4/7.50/4.12/54.97 | +6.67 (6.67) |
| 657 | THAN HTAY AUNG-360 | 4 | 31/11/N/A | N/A-RU | 6 | 30/6/5.00/2.45/48.99 | +20.00 (20.00) | 8 | 30/4/7.50/4.12/54.97 | +6.67 (6.67) |
| 658 | MFV.AUNG LWIN LWIN ZAW-1 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 659 | FV.PHYO MYAT CHAN THAR | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 660 | FV. AUNG SEIN LWIN-555 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 661 | FV.MOE MOE LWIN-36 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 662 | FV. MYO THU HTIKE-45 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 663 | FV. HEIN LIN PAING | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 664 | FV. KHINE TUN | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 665 | FV. SEIN PWAR AUNG-9 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 666 | FV. LIN PHYO AUNG-9 | 0* | 20/9/N/A | N/A-TU | 0* | 20/5/N/A | N/A-TU | 0* | 22/4/N/A | N/A-TU |
| 667 | FV. LIN THIDAR AUNG-1 | 0* | 1/1/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU |
| 668 | FV. LIN SANDAR AUNG-56 | 0* | 12/7/N/A | N/A-TU | 0* | 12/5/N/A | N/A-TU | 0* | 16/4/N/A | N/A-TU |
| 669 | FV. KYAW KHINE TOE-7 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 670 | FV. KYAW KHINE TOE-37 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 671 | FV. THU KHA MAUNG-12 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 672 | FV. TOE LWIN LWIN ZAW | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 673 | FV. TOE TOE LWIN-34 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 674 | FV. TOE TOE LWIN-59 | 0* | 1/1/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU |
| 675 | FV. TOE TOE LWIN-99 | 0* | 6/5/N/A | N/A-TU | 0* | 6/3/N/A | N/A-TU | 0* | 6/2/N/A | N/A-TU |
| 676 | FV.SEIN PHYO AUNG-11 | 1 | 18/10/N/A | N/A-RU | 1 | 18/5/N/A | N/A-RU | 2 | 19/4/4.75/1.89/39.85 | -57.89 (57.89) |
| 677 | FV. YADANAR HTAY-11 | 0* | 12/7/N/A | N/A-TU | 0* | 12/5/N/A | N/A-TU | 0* | 14/4/N/A | N/A-TU |
| 678 | YADANAR HTAY-45 | 0* | 15/8/N/A | N/A-TU | 0* | 15/5/N/A | N/A-TU | 0* | 18/4/N/A | N/A-TU |
| 679 | FV. HTOO HTET AUNG-81 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 680 | FV. AUNG THANT ZIN-216 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 681 | FV. AUNG THANT ZIN-225 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 682 | FV. AUNG THANT ZIN-243 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 683 | FV. AUNG THANT ZIN-333 | 0* | 21/7/N/A | N/A-TU | 0* | 21/4/N/A | N/A-TU | 0* | 23/4/N/A | N/A-TU |
| 684 | FV. AUNG THANT ZIN-252 | 0* | 3/2/N/A | N/A-TU | 0* | 3/2/N/A | N/A-TU | 0* | 3/2/N/A | N/A-TU |
| 685 | FV.SHWE ZIN YAW-108 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 686 | FV.SHWE ZIN YAW-207 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 687 | FV. MYAT PHYO AUNG | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 688 | FV. PHYO PWINT AUNG-555 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 689 | MFV. KHINE MYAT WIN | 0* | 2/2/N/A | N/A-TU | 0* | 2/2/N/A | N/A-TU | 0* | 3/2/N/A | N/A-TU |
| 690 | FV. MYA SEIN AUNG-15 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 691 | FV. LINN MYAT KYAW-1 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 692 | FV. MYA SEIN AUNG-808 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 693 | FV. HTOO HTET AUNG-9 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 694 | FV. HTOO HTET AUNG -27 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 695 | FV. HTOO HTET AUNG-99 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 696 | FV. AUNG ZAY YAR MIN-18 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 697 | FV. TUN LIN AUNG-24 | 0* | 2/2/N/A | N/A-TU | 0* | 2/2/N/A | N/A-TU | 0* | 3/3/N/A | N/A-TU |
| 698 | MYAT MYAT OO-198 | 2 | 18/9/N/A | N/A-RU | 2 | 18/5/N/A | N/A-RU | 2 | 21/4/5.25/2.06/39.27 | -61.90 (61.90) |
| 699 | FV. MYAT MYAT OO-189 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 700 | FV. MYAT MYAT OO-225 | 0* | 20/9/N/A | N/A-TU | 0* | 20/5/N/A | N/A-TU | 0* | 21/4/N/A | N/A-TU |
| 701 | FV. MYAT MYAT OO-261 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 702 | MYAT MYAT OO-117 | 0* | 18/9/N/A | N/A-TU | 0* | 18/5/N/A | N/A-TU | 0* | 20/4/N/A | N/A-TU |
| 703 | FV. KHINE MYAT WIN-1 | 0* | 6/3/N/A | N/A-TU | 0* | 6/2/N/A | N/A-TU | 0* | 6/2/N/A | N/A-TU |
| 704 | FV.ABC-11 | 0* | 3/2/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU | 0* | 3/2/N/A | N/A-TU |
| 705 | FV.ABC-99 | 0* | 20/8/N/A | N/A-TU | 0* | 20/5/N/A | N/A-TU | 0* | 20/3/N/A | N/A-TU |
| 706 | MFV. AUNG SU MON-57 | 0* | 7/5/N/A | N/A-TU | 0* | 7/3/N/A | N/A-TU | 1 | 7/3/N/A | N/A-RU |
| 707 | FV. ZAW TA KHON | 0* | 3/2/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU |
| 708 | FV. TUN LIN AUNG-9 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 709 | MFV. TUN LIN AUNG-32 | 0* | 2/2/N/A | N/A-TU | 0* | 2/2/N/A | N/A-TU | 0* | 2/1/N/A | N/A-TU |
| 710 | FV. PHYO KYAW KYAW-54 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 711 | FV. PHYO KYAW KYAW-72 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 712 | FV. PHYO KYAW KYAW-108 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 713 | FV. HTAR WARA MYAT AUNG-6 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 714 | FV. MYO MYINT HLAING | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 715 | FV. HTAR WARA MYAT AUNG | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 716 | FV. HTAR WARA MYAT AUNG-8 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 717 | FV. HTAR WARA MYAT AUNG-5 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 718 | FV. HTOO PWAR AUNG-5 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 719 | FV. HTOO PWAR AUNG-6 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 720 | FV. HTOO PAING AUNG-6 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 721 | FV. ANNAWAR AUNG-8 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 722 | FV. HTAR WARA PWAR AUNG-7 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 723 | FV. NAING NAING | 0* | 9/5/N/A | N/A-TU | 0* | 9/4/N/A | N/A-TU | 0* | 10/3/N/A | N/A-TU |
| 724 | FV. SHWE TOE YIN | 0* | 14/7/N/A | N/A-TU | 0* | 14/4/N/A | N/A-TU | 0* | 16/4/N/A | N/A-TU |
| 725 | FV. DANA AUNG-6 | 0* | 12/6/N/A | N/A-TU | 0* | 12/4/N/A | N/A-TU | 0* | 14/4/N/A | N/A-TU |
| 726 | FV. DANA AUNG-15 | 0* | 12/7/N/A | N/A-TU | 0* | 12/5/N/A | N/A-TU | 0* | 14/4/N/A | N/A-TU |
| 727 | MV. TET HTET PAING-888 | 0* | 6/4/N/A | N/A-TU | 0* | 6/4/N/A | N/A-TU | 0* | 6/3/N/A | N/A-TU |
| 728 | FV.NGWE PIN LAE-152 | 0* | 4/2/N/A | N/A-TU | 0* | 4/2/N/A | N/A-TU | 0* | 4/2/N/A | N/A-TU |
| 729 | FV. KHINE LIN SOE-27 | 0* | 13/6/N/A | N/A-TU | 0* | 13/4/N/A | N/A-TU | 0* | 16/3/N/A | N/A-TU |
| 730 | FV. CHAN MYAE KYAW | 0* | 8/6/N/A | N/A-TU | 0* | 8/5/N/A | N/A-TU | 0* | 8/3/N/A | N/A-TU |
| 731 | FV. MOE SANDAR AUNG-1 | 0* | 26/8/N/A | N/A-TU | 0* | 26/5/N/A | N/A-TU | 0* | 29/4/N/A | N/A-TU |
| 732 | FV. AUNG MOE THEIN-5 | 1 | 6/4/N/A | N/A-RU | 1 | 6/3/N/A | N/A-RU | 1 | 7/3/N/A | N/A-RU |
| 733 | FV. KYAW SAN LIN-43 | 0* | 27/8/N/A | N/A-TU | 0* | 27/5/N/A | N/A-TU | 0* | 31/4/N/A | N/A-TU |
| 734 | FV. CHAN MYAE NAING | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 735 | FV. CHAN MYAE NAING-1 | 0* | 11/6/N/A | N/A-TU | 0* | 11/4/N/A | N/A-TU | 0* | 11/2/N/A | N/A-TU |
| 736 | FV. KHINE LIN SOE-36 | 0* | 10/7/N/A | N/A-TU | 0* | 10/4/N/A | N/A-TU | 0* | 10/3/N/A | N/A-TU |
| 737 | KHINE LIN SOE-106 | 1 | 21/9/N/A | N/A-RU | 1 | 21/5/N/A | N/A-RU | 1 | 23/4/5.75/2.87/49.95 | -82.61 (82.61) |
| 738 | MFV. KHINE LIN SOE-333 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 739 | FV.KHINE LIN SOE-39 | 0* | 7/4/N/A | N/A-TU | 0* | 7/3/N/A | N/A-TU | 0* | 8/3/N/A | N/A-TU |
| 740 | WAI YAN AUNG-20 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 741 | FV. LIN PO PO AUNG -1 | 1 | 12/7/N/A | N/A-RU | 1 | 12/4/N/A | N/A-RU | 1 | 14/4/3.50/1.29/36.89 | -71.43 (71.43) |
| 742 | FV. LIN PO PO AUNG -3 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 743 | FV. LIN PO PO AUNG | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 744 | FV. LIN PO PO AUNG -5 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 745 | LIN HTOO AUNG-1 | 0* | 13/8/N/A | N/A-TU | 0* | 13/5/N/A | N/A-TU | 0* | 16/4/N/A | N/A-TU |
| 746 | FV. LINN HTOO AUNG-2 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 747 | FV. LINN HTOO AUNG-2 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 748 | FV. TET HTET PAING-12 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 749 | FV. TET HTET PAING-111 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 750 | FV. TET HTET PAING-555 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 751 | FV. TET HTET PAING-10 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 752 | FV. AUNG THU ZAW-142 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 753 | FV. AUNG THU ZAW-144 | 0* | 7/2/N/A | N/A-TU | 0* | 7/1/N/A | N/A-TU | 0* | 7/1/N/A | N/A-TU |
| 754 | AUNG THU ZAW-333 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 755 | FV. AUNG THU ZAW-369 | 0* | 11/6/N/A | N/A-TU | 0* | 11/4/N/A | N/A-TU | 0* | 12/4/N/A | N/A-TU |
| 756 | AUNG THU ZAW-555 | 2 | 11/5/N/A | N/A-RU | 2 | 11/3/N/A | N/A-RU | 2 | 11/2/N/A | N/A-RU |
| 757 | FV. AUNG THU ZAW-123 | 0* | 12/4/N/A | N/A-TU | 0* | 12/3/N/A | N/A-TU | 0* | 12/2/N/A | N/A-TU |
| 758 | FV. KYAW KHINE TOE-11 | 1 | 32/10/N/A | N/A-RU | 1 | 32/5/N/A | N/A-RU | 2 | 35/4/8.75/3.40/38.90 | -77.14 (77.14) |
| 759 | FV. LINN THIDAR AUNG-9 | 0* | 22/9/N/A | N/A-TU | 0* | 22/5/N/A | N/A-TU | 0* | 24/4/N/A | N/A-TU |
| 760 | FV. LIN SANDAR AUNG-5 | 0* | 9/5/N/A | N/A-TU | 0* | 9/4/N/A | N/A-TU | 0* | 9/3/N/A | N/A-TU |
| 761 | FV. TUN LIN AUNG-16 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 762 | FV.AUNG SU MON-29 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 763 | DANA ARR MAN-18 | 0* | 14/8/N/A | N/A-TU | 0* | 14/5/N/A | N/A-TU | 0* | 15/4/N/A | N/A-TU |
| 764 | FV.SOE SAN AUNG-1 | 0* | 6/4/N/A | N/A-TU | 0* | 6/4/N/A | N/A-TU | 0* | 7/4/N/A | N/A-TU |
| 765 | FV. NILAR | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 766 | AUNG PYAE PHYO-18 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 767 | FV. AUNG CHIT KHIN-27 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 2/1/N/A | N/A-TU |
| 768 | FV. AUNG THU KHA-102 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 769 | FV. AUNG THU KHA-106 | 0* | 10/8/N/A | N/A-TU | 0* | 10/5/N/A | N/A-TU | 0* | 11/4/N/A | N/A-TU |
| 770 | FV. AUNG THU KHA-11 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 771 | AYE YAR NADI-88 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 772 | SHWE WIN TOE | 0* | 3/2/N/A | N/A-TU | 0* | 3/2/N/A | N/A-TU | 0* | 3/2/N/A | N/A-TU |
| 773 | WAI YAN AUNG-59 | 0* | 9/6/N/A | N/A-TU | 0* | 9/4/N/A | N/A-TU | 0* | 11/3/N/A | N/A-TU |
| 774 | FV. MYO MYINT THEIN | 0* | 9/4/N/A | N/A-TU | 0* | 9/3/N/A | N/A-TU | 0* | 11/3/N/A | N/A-TU |
| 775 | FV. KHINE TUN KHINE-5 | 0* | 11/6/N/A | N/A-TU | 0* | 11/4/N/A | N/A-TU | 0* | 12/3/N/A | N/A-TU |
| 776 | FV. AUNG THU ZAW-145 | 0* | 12/6/N/A | N/A-TU | 0* | 12/4/N/A | N/A-TU | 0* | 12/3/N/A | N/A-TU |
| 777 | MYAT MYAT OO-279 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 778 | FV. MYAT WIN HEIN-27 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 779 | HNIN WAI LIN | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 780 | FV.HNIN WAI LIN-1 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 781 | MYAT WIN THEIN | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 782 | FV. MYAT WIN THEIN-1 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 783 | FV. MYAT WIN HEIN-18 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 784 | FV. NGWE TOE-72 | 0* | 22/8/N/A | N/A-TU | 0* | 22/5/N/A | N/A-TU | 0* | 26/4/N/A | N/A-TU |
| 785 | AUNG SU MON-45 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 786 | FV. PYI PHYO TUN-6 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 787 | MV.PYI PHYO TUN-10 | 0* | 1/1/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU | 0* | 1/1/N/A | N/A-TU |
| 788 | FV.SEIN PHYO AUNG-1 | 1 | 14/7/N/A | N/A-RU | 1 | 14/4/N/A | N/A-RU | 1 | 17/4/4.25/1.89/44.54 | -76.47 (76.47) |
| 789 | FV. MYINT MYAT THEIN-555 | 1 | 27/9/N/A | N/A-RU | 1 | 27/5/N/A | N/A-RU | 1 | 30/4/7.50/3.32/44.22 | -86.67 (86.67) |
| 790 | FV. MYINT MYAT HEIN-7 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 791 | FV.YADANAR HTAY-5 | 1 | 13/8/N/A | N/A-RU | 1 | 13/5/N/A | N/A-RU | 1 | 13/3/N/A | N/A-RU |
| 792 | FV.KYAW ZIN WIN-126 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 793 | FV. AUNG THEIK DI-9 | 0* | 13/7/N/A | N/A-TU | 0* | 13/4/N/A | N/A-TU | 0* | 16/4/N/A | N/A-TU |
| 794 | SEIN LIN HTIKE-18 | 0* | 9/6/N/A | N/A-TU | 0* | 9/4/N/A | N/A-TU | 0* | 9/3/N/A | N/A-TU |
| 795 | KYAUK NI MAW-888 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 796 | YE MYAT THU -1 | 0* | 38/9/N/A | N/A-TU | 0* | 38/5/N/A | N/A-TU | 0* | 42/4/N/A | N/A-TU |
| 797 | KYAW SAN LIN-34 | 0* | 31/10/N/A | N/A-TU | 0* | 31/6/N/A | N/A-TU | 0* | 35/4/N/A | N/A-TU |
| 798 | MOE SANDAR AUNG-27 | 0* | 24/8/N/A | N/A-TU | 0* | 24/5/N/A | N/A-TU | 0* | 27/4/N/A | N/A-TU |
| 799 | AUNG THEIN SOE-5 | 0* | 26/9/N/A | N/A-TU | 0* | 26/6/N/A | N/A-TU | 0* | 29/4/N/A | N/A-TU |
| 800 | KHINE LIN SOE-54 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 801 | SU MYAT MOE-27 | 0* | 22/8/N/A | N/A-TU | 0* | 22/5/N/A | N/A-TU | 0* | 25/4/N/A | N/A-TU |
| 802 | PHYO THANDAR AUNG-11 | 0* | 23/8/N/A | N/A-TU | 0* | 23/5/N/A | N/A-TU | 0* | 26/4/N/A | N/A-TU |
| 803 | AUNG MYINT MYAT-54 | 2 | 25/9/N/A | N/A-RU | 2 | 25/5/N/A | N/A-RU | 2 | 28/4/7.00/2.94/42.06 | -71.43 (71.43) |
| 804 | YADANAR PHYO-11 | 0* | 24/8/N/A | N/A-TU | 0* | 24/5/N/A | N/A-TU | 0* | 27/4/N/A | N/A-TU |
| 805 | PHOE LA PYAE | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU |
| 806 | AUNG MOE THAN-3 | 0* | 25/8/N/A | N/A-TU | 0* | 25/5/N/A | N/A-TU | 0* | 28/4/N/A | N/A-TU |
| 807 | SEIN PHYO AUNG-25 | 0* | 9/4/N/A | N/A-TU | 0* | 9/3/N/A | N/A-TU | 0* | 12/3/N/A | N/A-TU |
| 808 | SU KHA TIN | 0* | 27/9/N/A | N/A-TU | 0* | 27/5/N/A | N/A-TU | 0* | 31/4/N/A | N/A-TU |
| 809 | TOE LIN SHEIN | 0* | 9/5/N/A | N/A-TU | 0* | 9/3/N/A | N/A-TU | 0* | 9/2/N/A | N/A-TU |
| 810 | KYAW SAN LIN-45 | 0* | 11/5/N/A | N/A-TU | 0* | 11/4/N/A | N/A-TU | 0* | 11/3/N/A | N/A-TU |
| 811 | KYAW SAN LIN-25 | 0* | 16/6/N/A | N/A-TU | 0* | 16/4/N/A | N/A-TU | 0* | 17/3/N/A | N/A-TU |
| 812 | AUNG WIN HEIN - 7 | 0* | 26/9/N/A | N/A-TU | 0* | 26/5/N/A | N/A-TU | 0* | 28/4/N/A | N/A-TU |
| 813 | THIDAR | 0* | 27/8/N/A | N/A-TU | 0* | 27/5/N/A | N/A-TU | 0* | 27/3/N/A | N/A-TU |
| 814 | HLAING HLAING TOE-17 | 0* | 9/7/N/A | N/A-TU | 0* | 9/5/N/A | N/A-TU | 0* | 10/4/N/A | N/A-TU |
| 815 | AUNG TUN OO | 0* | 13/7/N/A | N/A-TU | 0* | 13/4/N/A | N/A-TU | 0* | 16/4/N/A | N/A-TU |
| 816 | SHWE YI-1 | 1 | 19/9/N/A | N/A-RU | 1 | 19/5/N/A | N/A-RU | 1 | 22/4/5.50/2.65/48.10 | -81.82 (81.82) |
| 817 | KHINE LIN SOE-21 | 0* | 16/8/N/A | N/A-TU | 0* | 16/5/N/A | N/A-TU | 0* | 17/4/N/A | N/A-TU |
| 818 | KHINE LIN SOE-25 | 0* | 18/8/N/A | N/A-TU | 0* | 18/5/N/A | N/A-TU | 0* | 19/4/N/A | N/A-TU |
| 819 | CHAN MYAE NAING-5 | 0* | 15/7/N/A | N/A-TU | 0* | 15/4/N/A | N/A-TU | 0* | 16/4/N/A | N/A-TU |
| 820 | KHINE LIN SOE-243 | 1 | 14/8/N/A | N/A-RU | 1 | 14/5/N/A | N/A-RU | 1 | 16/4/4.00/2.45/61.24 | -75.00 (75.00) |
| 821 | TOE TOE AUNG-2 | 0* | 39/10/N/A | N/A-TU | 0* | 39/6/N/A | N/A-TU | 0* | 43/4/N/A | N/A-TU |
| 822 | NGWE ZIN YAW-135 | 1 | 15/8/N/A | N/A-RU | 1 | 15/5/N/A | N/A-RU | 1 | 15/3/N/A | N/A-RU |
| 823 | KHINE ZIN YAW-999 | 1 | 17/9/N/A | N/A-RU | 1 | 17/5/N/A | N/A-RU | 1 | 17/3/N/A | N/A-RU |
| 824 | SHWE YI-52 | 0* | 4/2/N/A | N/A-TU | 0* | 4/1/N/A | N/A-TU | 0* | 7/3/N/A | N/A-TU |
| 825 | NGWE ZIN YAW-225 | 0* | 12/6/N/A | N/A-TU | 0* | 12/4/N/A | N/A-TU | 0* | 15/4/N/A | N/A-TU |
| 826 | NGWE ZIN YAW-95 | 0* | 14/6/N/A | N/A-TU | 0* | 14/3/N/A | N/A-TU | 0* | 14/3/N/A | N/A-TU |
| 827 | NGWE ZIN YAW-115 | 0* | 6/4/N/A | N/A-TU | 0* | 6/4/N/A | N/A-TU | 0* | 6/3/N/A | N/A-TU |
| 828 | SHINE HTET KYAW | 0* | 18/6/N/A | N/A-TU | 0* | 18/4/N/A | N/A-TU | 0* | 20/3/N/A | N/A-TU |
| 829 | CHAN MYAE NAING-7 | 0* | 13/8/N/A | N/A-TU | 0* | 13/5/N/A | N/A-TU | 0* | 15/4/N/A | N/A-TU |
| 830 | AUNG PHYO HLAING-9 | 2 | 36/9/N/A | N/A-RU | 2 | 36/5/N/A | N/A-RU | 2 | 40/4/10.00/4.32/43.20 | -80.00 (80.00) |
| 831 | TOE TET PWAR | 1 | 29/9/N/A | N/A-RU | 1 | 29/5/N/A | N/A-RU | 1 | 33/4/8.25/2.87/34.82 | -87.88 (87.88) |
| 832 | SHWE YI-440 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 2/1/N/A | N/A-TU |
| 833 | SEIN PHYO AUNG-81 | 0* | 21/7/N/A | N/A-TU | 0* | 21/4/N/A | N/A-TU | 0* | 24/4/N/A | N/A-TU |
| 834 | ANNAWAR SOE-36 | 0* | 9/3/N/A | N/A-TU | 0* | 9/2/N/A | N/A-TU | 0* | 12/2/N/A | N/A-TU |
| 835 | TOE TOE HLAING-1 | 0* | 17/6/N/A | N/A-TU | 0* | 17/4/N/A | N/A-TU | 0* | 18/3/N/A | N/A-TU |
| 836 | TOE TOE HLAING-27 | 2 | 28/10/N/A | N/A-RU | 2 | 28/6/4.67/3.27/69.99 | -57.14 (57.14) | 2 | 32/4/8.00/2.45/30.62 | -75.00 (75.00) |
| 837 | SEIN LIN HTIKE-25 | 0* | 17/6/N/A | N/A-TU | 0* | 17/4/N/A | N/A-TU | 0* | 19/3/N/A | N/A-TU |
| 838 | EI SU AUNG-24 | 0* | 24/9/N/A | N/A-TU | 0* | 24/5/N/A | N/A-TU | 0* | 27/4/N/A | N/A-TU |
| 839 | MYAT MYAT PHYO-99 | 2 | 43/10/N/A | N/A-RU | 2 | 43/6/7.17/4.83/67.45 | -72.09 (72.09) | 2 | 44/4/11.00/6.48/58.92 | -81.82 (81.82) |
| 840 | SHWE YI-880 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU |
| 841 | SU MYAT MOE-36 | 0* | 23/8/N/A | N/A-TU | 0* | 23/5/N/A | N/A-TU | 0* | 23/3/N/A | N/A-TU |
| 842 | MON MYAT OO-3 | 0* | 4/3/N/A | N/A-TU | 0* | 4/2/N/A | N/A-TU | 1 | 4/3/N/A | N/A-RU |
| 843 | ZIN MIN THANT-3 | 1 | 16/11/N/A | N/A-RU | 2 | 16/6/2.67/1.03/38.73 | -25.00 (25.00) | 3 | 17/4/4.25/0.96/22.53 | -29.41 (29.41) |
| 844 | AUNG WIN PHYO-3 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 845 | ZAW LIN HTET | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 846 | KHINE KHINE SAN-2 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 847 | KHINE KHINE SAN-7 | 0* | 11/5/N/A | N/A-TU | 0* | 11/3/N/A | N/A-TU | 0* | 11/2/N/A | N/A-TU |
| 848 | FV.DANA HLAING-74 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 849 | KHAING KHAING SAN-2 | 0* | 16/8/N/A | N/A-TU | 0* | 16/5/N/A | N/A-TU | 0* | 19/4/N/A | N/A-TU |
| 850 | AUNG SU PAING-9 | 2 | 24/12/2.00/0.85/42.64 | +0.00 (0.00) | 4 | 22/6/3.67/1.37/37.26 | +9.09 (9.09) | 5 | 21/4/5.25/2.50/47.62 | -4.76 (4.76) |
| 851 | AUNG TINE KYAW | 2 | 25/10/N/A | N/A-RU | 6 | 23/6/3.83/1.33/34.67 | +56.52 (56.52) | 7 | 23/4/5.75/2.22/38.56 | +21.74 (21.74) |
| 852 | NGAR MIN | 0* | 2/2/N/A | N/A-TU | 0* | 2/2/N/A | N/A-TU | 0* | 2/2/N/A | N/A-TU |
| 853 | PYAE SONE PHYO | 0* | 9/4/N/A | N/A-TU | 1 | 9/3/N/A | N/A-RU | 4 | 6/2/N/A | N/A-RU |
| 854 | KYAW SHU YA-1 | 0* | 1/1/N/A | N/A-TU | 0* | 3/1/N/A | N/A-TU | 0* | 4/1/N/A | N/A-TU |
| 855 | FV.TET HTET PAING-333 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 856 | TET HTET PAING-777 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 857 | FV. SU MYAT KHAING-3 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 858 | FV. PIN LAE AKARI-04 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 859 | FV. PIN LAE AKARI-168 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 860 | FV. PIN LAE AIKRI-09 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 861 | AUNG TOE MYAT-18 | 2 | 24/11/N/A | N/A-RU | 4 | 22/5/N/A | N/A-RU | 8 | 18/3/N/A | N/A-RU |
| 862 | MIN MIN TOE-5 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 863 | ANNAWAR SOE-16 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 864 | SOE THI HA-99 | 2 | 33/12/2.75/1.06/38.37 | -27.27 (27.27) | 5 | 32/6/5.33/1.75/32.83 | -6.25 (6.25) | 7 | 30/4/7.50/2.65/35.28 | -6.67 (6.67) |
| 865 | FV.SEIN PHYO AUNG-52 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 866 | WINE NAY-9 | 9 | 111/10/N/A | N/A-RU | 17 | 103/5/N/A | N/A-RU | 17 | 103/4/25.75/12.82/49.77 | -33.98 (33.98) |
| 867 | HTIKE LIN AUNG-1 | 2 | 24/12/2.00/0.43/21.32 | +0.00 (0.00) | 4 | 22/6/3.67/1.37/37.26 | +9.09 (9.09) | 6 | 20/4/5.00/2.71/54.16 | +20.00 (20.00) |
| 868 | FV. AUNG THEIN SOE-9 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 869 | FV. SWE SWE MYAT | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 870 | HTET MYAT AUNG-9 | 1 | 21/11/N/A | N/A-RU | 2 | 20/6/3.33/2.07/61.97 | -40.00 (40.00) | 2 | 20/4/5.00/2.71/54.16 | -60.00 (60.00) |
| 871 | FV. ZAY YAR AUNG | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 872 | AUNG PYAE SONE-999 | 4 | 24/10/N/A | N/A-RU | 6 | 22/5/N/A | N/A-RU | 6 | 22/3/N/A | N/A-RU |
| 873 | AUNG MYAT TUN-18 | 3 | 27/10/N/A | N/A-RU | 4 | 26/5/N/A | N/A-RU | 4 | 26/3/N/A | N/A-RU |
| 874 | FV. LUCKY AUNG-7 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 875 | FV. HINN THAZIN AUNG-27 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 876 | THIDAR AUNG | 2 | 20/10/N/A | N/A-RU | 4 | 18/5/N/A | N/A-RU | 6 | 16/3/N/A | N/A-RU |
| 877 | FV. MYO THU HTIKE-36 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 878 | FV. MYAT THAN YUN | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 879 | NGWE PIN LAE-165 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 880 | MYO MYAT AUNG-5 | 0* | 2/1/N/A | N/A-TU | 0* | 2/1/N/A | N/A-TU | 0* | 2/1/N/A | N/A-TU |
| 881 | TET LAN-36 | 3 | 25/10/N/A | N/A-RU | 6 | 22/5/N/A | N/A-RU | 8 | 20/3/N/A | N/A-RU |
| 882 | FV. MOE KAUNG KIN-75 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 883 | HTIKE THU SAN-7 | 0* | 25/6/N/A | N/A-TU | 0* | 25/4/N/A | N/A-TU | 0* | 25/2/N/A | N/A-TU |
| 884 | KAUNG PYAE SONE | 2 | 18/9/N/A | N/A-RU | 4 | 16/5/N/A | N/A-RU | 5 | 15/3/N/A | N/A-RU |
| 885 | HTIKE THU SAN-27 | 0* | 10/4/N/A | N/A-TU | 0* | 10/3/N/A | N/A-TU | 0* | 10/2/N/A | N/A-TU |
| 886 | FV. HTOO HTET AUNG-999 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 887 | AUNG NAING THU-5 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 888 | SHWE YI-23 | 0* | 23/8/N/A | N/A-TU | 0* | 23/5/N/A | N/A-TU | 0* | 23/3/N/A | N/A-TU |
| 889 | FV. HTAY HTAY-73 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 890 | FV. ANAWAR HLWAN-995 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 891 | A 997 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 892 | SHWE MING TWAY-7 | 2 | 10/6/N/A | N/A-RU | 4 | 8/3/N/A | N/A-RU | 4 | 8/3/N/A | N/A-RU |
| 893 | PYAE PHYO TUN-31 | 0* | 10/6/N/A | N/A-TU | 0* | 10/4/N/A | N/A-TU | 0* | 10/2/N/A | N/A-TU |
| 894 | AUNG THEIN TOE-34 | 0* | 9/5/N/A | N/A-TU | 0* | 9/3/N/A | N/A-TU | 0* | 9/2/N/A | N/A-TU |
| 895 | THIRI YADANAR-7 | 0* | 10/4/N/A | N/A-TU | 0* | 10/2/N/A | N/A-TU | 0* | 10/2/N/A | N/A-TU |
| 896 | SHWE YEE-9 | 0* | 20/7/N/A | N/A-TU | 0* | 20/4/N/A | N/A-TU | 0* | 20/3/N/A | N/A-TU |
| 897 | KHINE KHINE SAN-8 | 0* | 2/2/N/A | N/A-TU | 0* | 2/2/N/A | N/A-TU | 0* | 2/1/N/A | N/A-TU |
| 898 | PIT TAI HTAUNG-81 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 899 | PIT TAI HTAUNG-18 | 0* | 2/2/N/A | N/A-TU | 0* | 2/2/N/A | N/A-TU | 0* | 2/1/N/A | N/A-TU |
| 900 | SHWE LINN-3 | 0* | 77/7/N/A | N/A-TU | 0* | 78/5/N/A | N/A-TU | 0* | 85/4/N/A | N/A-TU |
| 901 | FV.MYAT THU YA-11 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 902 | SHWE NADI-99 | 0* | 21/5/N/A | N/A-TU | 0* | 21/3/N/A | N/A-TU | 0* | 21/2/N/A | N/A-TU |
| 903 | AUNG THU KHA-12 | 0* | 9/5/N/A | N/A-TU | 0* | 9/3/N/A | N/A-TU | 0* | 9/2/N/A | N/A-TU |
| 904 | MYAT MYAT AUNG-45 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 905 | ZAR NI HEIN | 17 | 129/8/N/A | N/A-RU | 38 | 108/4/N/A | N/A-RU | 41 | 105/2/N/A | N/A-RU |
| 906 | KHINE KHINE SAN-4 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 907 | KAUNG PYI SHLAN | 0* | 6/2/N/A | N/A-TU | 0* | 6/1/N/A | N/A-TU | 0* | 6/1/N/A | N/A-TU |
| 908 | ZAR NI HTIKE-47 | 18 | 110/8/N/A | N/A-RU | 32 | 96/4/N/A | N/A-RU | 35 | 93/2/N/A | N/A-RU |
| 909 | AUNG MYINT NAING-9 | 8 | 33/8/N/A | N/A-RU | 14 | 27/4/N/A | N/A-RU | 15 | 26/2/N/A | N/A-RU |
| 910 | FV.LIN LIN HTET | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 911 | HTOO HTOO TOE-5 | 0* | 10/5/N/A | N/A-TU | 0* | 10/3/N/A | N/A-TU | 0* | 10/2/N/A | N/A-TU |
| 912 | LIN HTET HTET AUNG | 0* | 10/5/N/A | N/A-TU | 0* | 10/3/N/A | N/A-TU | 0* | 10/2/N/A | N/A-TU |
| 913 | KAUNG PYI SHLAN-5 | 0* | 8/2/N/A | N/A-TU | 0* | 8/1/N/A | N/A-TU | 0* | 8/1/N/A | N/A-TU |
| 914 | YA DANAR TOE-97 | 0* | 13/5/N/A | N/A-TU | 0* | 13/3/N/A | N/A-TU | 0* | 13/2/N/A | N/A-TU |
| 915 | FV. TOE TOE LWIN-49 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 916 | AUNG MOE THAN-3 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 917 | FV. LIN THAN OO-5 | 1 | 22/9/N/A | N/A-RU | 1 | 22/5/N/A | N/A-RU | 1 | 24/4/6.00/2.71/45.13 | -83.33 (83.33) |
| 918 | SHWE NGAMAN-2 | 15 | 52/4/N/A | N/A-RU | 16 | 51/2/N/A | N/A-RU | 16 | 51/2/N/A | N/A-RU |
| 919 | NGWE LIN AUNG | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 920 | MYAT MIN THU-9 | 18 | 123/3/N/A | N/A-RU | 42 | 99/1/N/A | N/A-RU | 42 | 99/1/N/A | N/A-RU |
| 921 | WYNE WYNE | 5 | 56/4/N/A | N/A-RU | 17 | 44/2/N/A | N/A-RU | 17 | 44/2/N/A | N/A-RU |
| 922 | YADANAR TOE TET WIN-99 | 6 | 21/5/N/A | N/A-RU | 12 | 15/2/N/A | N/A-RU | 16 | 11/1/N/A | N/A-RU |
| 923 | FV. AUNG SU MON-39 | 0* | 9/3/N/A | N/A-TU | 0* | 9/2/N/A | N/A-TU | 0* | 9/1/N/A | N/A-TU |
| 924 | MV.YADANAR LIN SEIN PHYO | 0* | 4/3/N/A | N/A-TU | 0* | 4/2/N/A | N/A-TU | 0* | 4/2/N/A | N/A-TU |
| 925 | MV.AUNG CHAN THAR-18 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 926 | AUNG SEIN MYAT-3 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 927 | MV.PYI PHYO TUN-15 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 928 | MV. WE THAR KHAR | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 929 | MV.AUNG THEIN THAN-9 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 930 | MV.KHINE ZIN YAW-99 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 931 | MV. YE WINT AUNG | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 932 | MV.ZWE MYINT MYAT TUN-11 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 933 | MV.AUNG SEIN MYAT-7 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 934 | MV.WAY PON LA | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 935 | MV.ALLIANCE-001 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 936 | MV.KHINE ZIN YAW-07 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 937 | MV.AUNG MYITTAR-541 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 938 | MV.AUNG MYITTAR-54 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |
| 939 | NGWE KAN MAW-99 | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU | 0* | 0/0/N/A | N/A-TU |

## A5. รายเรือ: ความสัมพันธ์ frequency–interval

แต่ละช่องเรียง `n / Pearson(age) / Spearman(age) / Pearson(gap) / Spearman(gap)`
ใช้ความเปลี่ยนแปลงภายในเรือลำเดิม; n≥6 paired weekly descriptive checkpoints
`—` = คู่ไม่พอหรือตัวแปรคงที่ ไม่ใช่ correlation=0
ไม่ได้กำหนดเกณฑ์ P9 และไม่ผ่าน point-in-time operational validation

| ID | เรือ | W30 n/r/rho/rGap/rhoGap | W60 n/r/rho/rGap/rhoGap | W90 n/r/rho/rGap/rhoGap |
| --- | --- | --- | --- | --- |
| 517 | AUNG KO PHYO | — | — | — |
| 518 | NGAR JAPAN-45 | — | — | — |
| 519 | ZIN MAR SOE-999 | 11/-0.8662/-0.6506/0.2033/0.4182 | 14/-0.9909/-0.9376/0.3184/0.2642 | 13/-0.9969/-0.9986/—/— |
| 520 | YOON LA PYAE LIN-9 | — | — | — |
| 521 | PHOO PHOO-3 | 18/-0.2155/-0.2713/-0.6343/-0.1890 | 19/-0.3000/-0.0688/-0.2832/-0.0918 | 14/-0.0871/-0.0048/-0.3069/-0.4049 |
| 522 | AUNG SOE MIN | — | — | — |
| 523 | SHWE MOE-99 | — | 19/-0.3762/-0.3394/-0.5038/-0.4355 | 14/-0.5776/-0.6534/0.2851/0.3752 |
| 524 | TIN TUN AUNG | — | — | — |
| 525 | TAING HTET KYAW-7 | — | — | 10/-0.9769/-0.9939/—/— |
| 526 | MIN PYI KYAW-9 | 14/-0.8566/-0.6881/-0.6749/-0.7257 | 17/-0.6838/-0.5896/-0.3881/-0.3876 | 14/-0.4391/-0.4180/-0.2950/-0.0185 |
| 527 | PYI PHYO TUN-33 | — | — | — |
| 528 | SOE SOE LIN LIN-1 | — | — | 12/-0.9788/-0.9771/—/— |
| 529 | CHIT THA MEE-27 | — | — | — |
| 530 | NGWE YA HMONE-7 | — | 6/-0.9782/-0.9393/—/— | 13/-0.9689/-0.9917/—/— |
| 531 | AUNG MYINT TAR-9 | — | — | — |
| 532 | DANA HLAING-17 | — | 17/-0.5049/-0.3585/-0.0608/-0.1186 | 14/-0.1044/0.1192/0.6022/0.7037 |
| 533 | PHYO PHYO KYAW | 23/-0.4577/-0.4670/-0.0468/-0.0363 | 19/-0.3566/-0.3669/-0.3173/-0.3127 | 14/-0.5918/-0.6083/-0.4049/-0.4370 |
| 534 | MYAT THU AUNG-15 | — | 12/-0.9935/-0.9609/0.3524/0.4211 | 14/-0.7447/-0.7075/0.3129/0.3452 |
| 535 | PHYO THET AUNG | — | 15/-0.7674/-0.7639/-0.4536/-0.2893 | 14/-0.6945/-0.6777/-0.4052/-0.4146 |
| 536 | HTOO HTOO | 23/-0.4852/-0.4882/-0.2861/-0.2379 | 19/-0.6107/-0.5724/0.1075/0.1310 | 14/-0.5422/-0.5641/0.0928/0.1128 |
| 537 | GON YAUNG | — | — | — |
| 538 | TINE HTET KYAW-27 | — | — | — |
| 539 | AUNG TA KHON-777 | 8/-0.7942/-0.6209/-0.7841/-0.5569 | 19/-0.5473/-0.4496/-0.3601/0.1741 | 14/-0.0133/0.1602/-0.2552/0.1154 |
| 540 | THOON SHWE SIN | — | — | 10/-0.9887/-0.9939/—/— |
| 541 | DHANA THARYI-1 | — | — | — |
| 542 | HSU WAI PHYO-108 | — | — | — |
| 543 | SOE PYI SONE-7 | 23/-0.4388/-0.4432/-0.0190/-0.0119 | 19/-0.3716/-0.3888/-0.2010/-0.2635 | 14/-0.5996/-0.6090/-0.3880/-0.3920 |
| 544 | JUE JUE SAN-9 | — | 18/-0.4792/-0.4379/-0.4434/-0.4811 | 14/-0.6249/-0.6529/-0.4562/-0.4779 |
| 545 | NYEIN CHAN AUNG-11 | — | — | 8/-0.9232/-0.9142/-0.6516/-0.6537 |
| 546 | NYEIN CHAN AUNG-5 | — | 14/-0.4415/-0.4808/-0.5595/-0.4667 | 14/-0.5533/-0.5802/-0.6065/-0.3806 |
| 547 | DANA HLAING-44 | 23/-0.5836/-0.3524/-0.5511/-0.3529 | 19/-0.3597/-0.1396/-0.3725/-0.2239 | 14/-0.0323/0.1815/-0.1003/0.2254 |
| 548 | MYINT MYAT THU-99 | — | — | — |
| 549 | PAW MYAR | — | — | 9/-0.9999/-1.0000/—/— |
| 550 | NYEIN CHAN AUNG-3 | 23/-0.8341/-0.8286/-0.1016/-0.0687 | 19/-0.6576/-0.6236/-0.0020/0.0400 | 14/-0.5940/-0.6195/-0.1231/-0.1474 |
| 551 | SHIN SHIN | — | — | — |
| 552 | MON MYAT AUNG-1 | — | — | 9/-0.9973/-0.9958/—/— |
| 553 | AUNG MYINT NAING | 23/-0.2311/-0.2421/-0.0896/0.0471 | 19/-0.5280/-0.5596/-0.2103/-0.1220 | 14/-0.1387/-0.2262/-0.1278/0.0615 |
| 554 | NAING LINN AUNG | — | — | — |
| 555 | HTET HTET WIN | — | — | — |
| 556 | THEIN THAN PHYO-5 | — | — | — |
| 557 | ZIN MAR SOE-1 | — | — | — |
| 558 | MYAT MOE | — | — | — |
| 559 | YADANAR TUN-555 | — | 7/-0.9704/-0.9370/0.4824/0.4786 | 13/-0.9951/-0.9959/0.4149/0.4261 |
| 560 | ZIN MAR SOE-5 | — | — | 10/-0.9812/-0.9723/—/— |
| 561 | TOE TOE AUNG-27 | — | 12/-0.6925/-0.5822/0.3353/0.1850 | 13/-0.2076/-0.2072/-0.3738/-0.5022 |
| 562 | NGWE KAN MAW-9 | — | — | 9/-0.9837/-0.9747/—/— |
| 563 | MA SHWE OO-99 | — | — | — |
| 564 | AUNG THEIN TOE-25 | — | — | — |
| 565 | TOE TET AUNG-63 | — | 13/-0.7513/-0.7429/-0.2272/-0.2490 | 14/-0.0527/-0.2438/0.2556/0.3266 |
| 566 | WINE NAY-7 | — | 19/-0.3482/-0.1101/-0.3453/-0.5764 | 14/0.4331/0.4305/0.7327/0.5334 |
| 567 | THEIN THAN YU | — | — | — |
| 568 | ENGIN PHYU-11 | — | — | — |
| 569 | SHWE NADI-117 | — | — | — |
| 570 | MA SHWE OO-777 | — | — | — |
| 571 | PYI PHYO TUN-3 | — | — | — |
| 572 | KAY TI-75 | — | — | — |
| 573 | SHWE MOE-2 | — | 16/-0.5176/-0.4122/-0.4741/-0.4825 | 14/-0.0850/0.0072/-0.4327/-0.4167 |
| 574 | KO KO HTWE | — | — | — |
| 575 | SHWE YI-82 | — | — | — |
| 576 | KAUNG PYI-2 | — | — | — |
| 577 | KYAW BO HEIN | 23/-0.7094/-0.7044/-0.3683/-0.3414 | 19/-0.4499/-0.4604/-0.5242/-0.5097 | 14/-0.3717/-0.4411/-0.7136/-0.7464 |
| 578 | PHOO PHOO | — | — | 8/-0.9954/-1.0000/—/— |
| 579 | MIBA MYINTTAR-777 | — | 12/-0.3741/-0.2513/-0.4458/-0.4430 | 14/0.5110/0.5751/-0.3020/-0.4963 |
| 580 | CHIT PHYO AUNG-9 | — | — | 7/-0.9806/-0.9910/—/— |
| 581 | YATANARLIN | — | 6/—/—/—/— | 9/-0.8841/-0.9129/—/— |
| 582 | NAING NAING-2 | — | — | — |
| 583 | SOE THI HA-999 | 23/-0.6036/-0.4954/-0.2159/-0.2756 | 19/-0.3784/-0.3765/-0.0714/0.0164 | 14/-0.4900/-0.4475/-0.2078/-0.1898 |
| 584 | AHR MAN PYAE-3 | 9/-0.5478/-0.4573/-0.8363/-0.8522 | 19/-0.3794/-0.3053/-0.4572/-0.1576 | 14/-0.6245/-0.5321/-0.2221/-0.1031 |
| 585 | SOE THI HA-9 | 23/-0.3926/-0.3179/-0.4113/-0.3161 | 19/-0.2641/-0.1974/-0.0992/-0.2720 | 14/-0.4128/-0.3305/-0.3091/-0.3318 |
| 586 | SOE THI HA-5 | 16/-0.2326/-0.2463/-0.4922/-0.4710 | 19/-0.5059/-0.5497/-0.1929/-0.1214 | 14/-0.1954/-0.3036/-0.1421/-0.0162 |
| 587 | YAN LIN KYAW-11 | — | — | — |
| 588 | NGWE LA YAUNG | — | — | — |
| 589 | KAUNG SAN-1 | 23/-0.3355/-0.2967/-0.3688/-0.5142 | 19/-0.0525/-0.0157/-0.1256/0.0281 | 14/-0.0801/-0.1952/-0.0531/-0.1755 |
| 590 | JUE JUE SAN-15 | — | — | — |
| 591 | JUE JUE SAN-5 | — | — | — |
| 592 | WINE NAY-333 | — | 19/-0.5622/-0.5786/0.6621/0.5156 | 14/-0.7013/-0.8106/0.7195/0.7257 |
| 593 | THIDAR AUNG-3 | 23/-0.3035/-0.1291/-0.4419/-0.2746 | 19/-0.4484/-0.3637/-0.1395/-0.0427 | 14/-0.5276/-0.4479/-0.2108/-0.4167 |
| 594 | PYAE PHYO HLAING-7 | — | — | — |
| 595 | PYAE PHYO MAUNG-41 | — | 16/-0.4368/-0.4666/-0.5078/-0.4928 | 14/0.0338/-0.0089/0.0641/-0.0802 |
| 596 | AUNG SU PAING | — | — | — |
| 597 | AI AI | — | 7/-0.8935/-0.9636/—/— | 11/-0.9633/-0.9977/—/— |
| 598 | PYAE HEIN HTET-9 | 7/-0.1756/-0.3371/0.0983/0.2041 | 8/0.1311/0.2027/0.1406/0.3097 | 8/0.0618/0.0209/0.1657/0.1488 |
| 599 | SOE THIDAR-3 | — | — | — |
| 600 | WIN YADANAR-5 | — | — | — |
| 601 | KAUNG PYI SONE-77 | — | — | — |
| 602 | NGWE TOE PWAR-7 | 23/-0.8188/-0.6353/-0.6728/-0.6097 | 19/-0.6602/-0.4228/-0.7918/-0.6493 | 14/-0.6381/-0.4228/-0.7489/-0.6811 |
| 603 | MOE KAUNG | — | — | — |
| 604 | TOE TAT AUNG-18 | 23/-0.7655/-0.7451/-0.4616/-0.5257 | 19/-0.7519/-0.7613/-0.3093/-0.3363 | 14/-0.4659/-0.2698/0.2758/0.3677 |
| 605 | HEIN | — | — | — |
| 606 | DANA HLAING-77 | 23/-0.5757/-0.4727/-0.4331/-0.2051 | 19/-0.3677/-0.2569/-0.3025/-0.0689 | 14/-0.1689/-0.0866/-0.5148/-0.2473 |
| 607 | SHAUNG SAN TUN-1 | 13/-0.0313/0.0000/-0.3447/-0.4031 | 19/-0.8045/-0.5636/-0.1989/-0.3482 | 14/-0.8966/-0.7754/-0.2652/-0.3521 |
| 608 | HSU WAI PHYO-99 | — | — | 7/-0.1298/-0.4282/-0.8035/-0.8287 |
| 609 | YADANAR TUN-9 | — | — | — |
| 610 | HSU WAI PHYO-63 | — | — | — |
| 611 | SU WAI PHYO-27 | — | — | — |
| 612 | AUNG PYAE SAN | — | — | — |
| 613 | DANA AHR MAN-3 | — | — | — |
| 614 | YADANAR AYE | — | — | — |
| 615 | PHYO HTET ZAW-1 | — | — | — |
| 616 | SHWE YATI LIN | — | — | — |
| 617 | TUN LIN YAUNG-18 | — | — | — |
| 618 | NGWE LIN YAUNG | — | — | — |
| 619 | NGWE LIN YAUNG-1 | — | — | — |
| 620 | AUNG THEIN TOE-3 | — | 13/-0.9236/-0.7919/0.3421/0.3984 | 13/-0.9805/-0.9820/—/— |
| 621 | SHWE TOE TOE-333 | — | — | — |
| 622 | YADANAR SOE-9 | — | — | — |
| 623 | TET LAN-61 | — | — | — |
| 624 | AUNG MYAT TUN-27 | 16/-0.5263/-0.2844/-0.5836/-0.5495 | 16/-0.5140/-0.4621/-0.2633/-0.2270 | 14/0.2216/0.0836/0.7898/0.7464 |
| 625 | PYI PHYO TUN-37 | — | — | — |
| 626 | YADANAR TOE TET WIN | 23/-0.4397/-0.5731/-0.3934/-0.3231 | 19/-0.3438/-0.3370/-0.4788/-0.3194 | 14/-0.6453/-0.7189/-0.0746/0.0153 |
| 627 | PYI PHYO TUN-35 | — | — | — |
| 628 | NGWE ZIN YAW-2 | — | 6/-0.9532/-0.9258/-0.1961/-0.3000 | 13/-0.9519/-0.9251/-0.3858/-0.3813 |
| 629 | SHWE HEIN SAN | — | — | — |
| 630 | AUNG PYI SONE-45 | — | — | — |
| 631 | AUNG TOE MYAT-1 | — | — | — |
| 632 | AUNG MYAT TUN-1 | — | — | 8/0.0000/0.0000/-0.1747/-0.0563 |
| 633 | THAN HTAY AUNG-567 | 23/-0.6581/-0.6695/-0.4039/-0.4030 | 19/-0.4954/-0.5159/-0.5827/-0.5693 | 14/-0.7138/-0.6870/-0.4246/-0.4798 |
| 634 | SHWE MINE TWAY | 19/-0.4080/-0.2734/-0.7043/-0.7190 | 19/-0.4231/-0.2832/-0.6182/-0.6367 | 14/-0.1227/0.1062/-0.3922/-0.1970 |
| 635 | PYAE PHYO MAUNG-54 | — | — | — |
| 636 | ZIN MIN THANT - 9 | — | 15/-0.3226/-0.2998/-0.0860/0.0348 | 14/-0.1827/-0.0381/-0.4581/-0.4095 |
| 637 | TOE TET KYAW-99 | — | — | — |
| 638 | AUNG SU PAING-7 | — | — | — |
| 639 | YA MIN THU | — | — | — |
| 640 | DANA HLAING-22 | — | 10/-0.6916/-0.6336/—/— | 12/-0.7138/-0.7343/—/— |
| 641 | KAN KAUNG | — | 13/-0.9829/-0.9480/-0.4351/-0.4888 | 12/-0.9938/-0.9947/—/— |
| 642 | YAN KYAW AUNG-3 | — | — | — |
| 643 | PYI YADANAR KYAW | — | — | — |
| 644 | MOE MOE AUNG-1 | — | — | — |
| 645 | SHWE MINGALA-7 | — | — | — |
| 646 | SOE HLAING MOE-7 | — | — | — |
| 647 | PYI PHYO AUNG-7 | — | — | — |
| 648 | SHWE YI-7 | — | — | — |
| 649 | YADANAR WIN-5 | — | — | — |
| 650 | SOE THI HA | — | 19/-0.2466/-0.2844/-0.0822/-0.0703 | 14/0.0475/-0.0535/0.1982/0.2119 |
| 651 | PYAE PHYO MAUNG-555 | — | — | — |
| 652 | SOE THIDAR | — | 19/-0.4057/-0.2543/-0.4743/-0.3575 | 14/0.1750/0.3444/-0.3017/0.0592 |
| 653 | MYAT MYAT AUNG-50 | — | — | — |
| 654 | TOE TAT AUNG-3 | 13/-0.4059/-0.4020/-0.6327/-0.7061 | 19/-0.4943/-0.5430/-0.4094/-0.3782 | 14/-0.5019/-0.4479/0.3860/0.3423 |
| 655 | HSU YADANAR LIN | — | — | — |
| 656 | PYAE PHYO MAUNG-14 | — | 19/-0.5325/-0.5549/-0.7060/-0.7238 | 14/-0.3184/-0.3620/-0.5792/-0.5410 |
| 657 | THAN HTAY AUNG-360 | — | 18/-0.3958/-0.2542/-0.3155/-0.3234 | 14/-0.1293/-0.0102/-0.0659/-0.2409 |
| 658 | MFV.AUNG LWIN LWIN ZAW-1 | — | — | — |
| 659 | FV.PHYO MYAT CHAN THAR | — | — | — |
| 660 | FV. AUNG SEIN LWIN-555 | — | — | — |
| 661 | FV.MOE MOE LWIN-36 | — | — | — |
| 662 | FV. MYO THU HTIKE-45 | — | — | — |
| 663 | FV. HEIN LIN PAING | — | — | — |
| 664 | FV. KHINE TUN | — | — | — |
| 665 | FV. SEIN PWAR AUNG-9 | — | — | — |
| 666 | FV. LIN PHYO AUNG-9 | — | 8/-0.9902/-0.9442/0.4510/0.5314 | 13/-0.9929/-0.9945/—/— |
| 667 | FV. LIN THIDAR AUNG-1 | — | — | — |
| 668 | FV. LIN SANDAR AUNG-56 | — | — | 8/-0.8660/-0.9258/—/— |
| 669 | FV. KYAW KHINE TOE-7 | — | — | — |
| 670 | FV. KYAW KHINE TOE-37 | — | — | — |
| 671 | FV. THU KHA MAUNG-12 | — | — | — |
| 672 | FV. TOE LWIN LWIN ZAW | — | — | — |
| 673 | FV. TOE TOE LWIN-34 | — | — | — |
| 674 | FV. TOE TOE LWIN-59 | — | — | — |
| 675 | FV. TOE TOE LWIN-99 | — | — | — |
| 676 | FV.SEIN PHYO AUNG-11 | — | 9/-0.9541/-0.8141/0.0000/-0.1693 | 14/-0.7871/-0.7640/-0.2791/-0.3563 |
| 677 | FV. YADANAR HTAY-11 | — | — | 12/-0.9218/-0.9312/—/— |
| 678 | YADANAR HTAY-45 | — | 10/-0.9110/-0.7964/0.1901/0.1773 | 11/-0.9779/-0.9863/—/— |
| 679 | FV. HTOO HTET AUNG-81 | — | — | — |
| 680 | FV. AUNG THANT ZIN-216 | — | — | — |
| 681 | FV. AUNG THANT ZIN-225 | — | — | — |
| 682 | FV. AUNG THANT ZIN-243 | — | — | — |
| 683 | FV. AUNG THANT ZIN-333 | — | — | 7/-0.9975/-0.9910/—/— |
| 684 | FV. AUNG THANT ZIN-252 | — | — | — |
| 685 | FV.SHWE ZIN YAW-108 | — | — | — |
| 686 | FV.SHWE ZIN YAW-207 | — | — | — |
| 687 | FV. MYAT PHYO AUNG | — | — | — |
| 688 | FV. PHYO PWINT AUNG-555 | — | — | — |
| 689 | MFV. KHINE MYAT WIN | — | — | — |
| 690 | FV. MYA SEIN AUNG-15 | — | — | — |
| 691 | FV. LINN MYAT KYAW-1 | — | — | — |
| 692 | FV. MYA SEIN AUNG-808 | — | — | — |
| 693 | FV. HTOO HTET AUNG-9 | — | — | — |
| 694 | FV. HTOO HTET AUNG -27 | — | — | — |
| 695 | FV. HTOO HTET AUNG-99 | — | — | — |
| 696 | FV. AUNG ZAY YAR MIN-18 | — | — | — |
| 697 | FV. TUN LIN AUNG-24 | — | — | — |
| 698 | MYAT MYAT OO-198 | — | — | 14/-0.4716/-0.4362/-0.3355/-0.1182 |
| 699 | FV. MYAT MYAT OO-189 | — | — | — |
| 700 | FV. MYAT MYAT OO-225 | — | — | 11/-0.9899/-0.9932/—/— |
| 701 | FV. MYAT MYAT OO-261 | — | — | — |
| 702 | MYAT MYAT OO-117 | — | 9/-0.9627/-0.8892/0.2501/0.1175 | 13/-0.9732/-0.9806/—/— |
| 703 | FV. KHINE MYAT WIN-1 | — | — | — |
| 704 | FV.ABC-11 | — | — | — |
| 705 | FV.ABC-99 | — | — | — |
| 706 | MFV. AUNG SU MON-57 | — | — | — |
| 707 | FV. ZAW TA KHON | — | — | — |
| 708 | FV. TUN LIN AUNG-9 | — | — | — |
| 709 | MFV. TUN LIN AUNG-32 | — | — | — |
| 710 | FV. PHYO KYAW KYAW-54 | — | — | — |
| 711 | FV. PHYO KYAW KYAW-72 | — | — | — |
| 712 | FV. PHYO KYAW KYAW-108 | — | — | — |
| 713 | FV. HTAR WARA MYAT AUNG-6 | — | — | — |
| 714 | FV. MYO MYINT HLAING | — | — | — |
| 715 | FV. HTAR WARA MYAT AUNG | — | — | — |
| 716 | FV. HTAR WARA MYAT AUNG-8 | — | — | — |
| 717 | FV. HTAR WARA MYAT AUNG-5 | — | — | — |
| 718 | FV. HTOO PWAR AUNG-5 | — | — | — |
| 719 | FV. HTOO PWAR AUNG-6 | — | — | — |
| 720 | FV. HTOO PAING AUNG-6 | — | — | — |
| 721 | FV. ANNAWAR AUNG-8 | — | — | — |
| 722 | FV. HTAR WARA PWAR AUNG-7 | — | — | — |
| 723 | FV. NAING NAING | — | — | — |
| 724 | FV. SHWE TOE YIN | — | — | 7/-0.9813/-0.8260/0.2689/0.1049 |
| 725 | FV. DANA AUNG-6 | — | — | — |
| 726 | FV. DANA AUNG-15 | — | — | — |
| 727 | MV. TET HTET PAING-888 | — | — | — |
| 728 | FV.NGWE PIN LAE-152 | — | — | — |
| 729 | FV. KHINE LIN SOE-27 | — | — | — |
| 730 | FV. CHAN MYAE KYAW | — | — | — |
| 731 | FV. MOE SANDAR AUNG-1 | — | — | 10/-0.9672/-0.9755/—/— |
| 732 | FV. AUNG MOE THEIN-5 | — | — | — |
| 733 | FV. KYAW SAN LIN-43 | — | — | 12/-0.9849/-0.9859/—/— |
| 734 | FV. CHAN MYAE NAING | — | — | — |
| 735 | FV. CHAN MYAE NAING-1 | — | — | — |
| 736 | FV. KHINE LIN SOE-36 | — | — | — |
| 737 | KHINE LIN SOE-106 | — | 11/-0.7088/-0.6703/-0.4960/-0.2890 | 14/-0.4614/-0.5253/-0.5334/-0.2911 |
| 738 | MFV. KHINE LIN SOE-333 | — | — | — |
| 739 | FV.KHINE LIN SOE-39 | — | — | — |
| 740 | WAI YAN AUNG-20 | — | — | — |
| 741 | FV. LIN PO PO AUNG -1 | — | — | 7/0.0435/-0.2994/-0.4714/-0.5347 |
| 742 | FV. LIN PO PO AUNG -3 | — | — | — |
| 743 | FV. LIN PO PO AUNG | — | — | — |
| 744 | FV. LIN PO PO AUNG -5 | — | — | — |
| 745 | LIN HTOO AUNG-1 | — | 7/-0.8278/-0.8090/0.2402/0.2546 | 10/-0.9218/-0.9244/—/— |
| 746 | FV. LINN HTOO AUNG-2 | — | — | — |
| 747 | FV. LINN HTOO AUNG-2 | — | — | — |
| 748 | FV. TET HTET PAING-12 | — | — | — |
| 749 | FV. TET HTET PAING-111 | — | — | — |
| 750 | FV. TET HTET PAING-555 | — | — | — |
| 751 | FV. TET HTET PAING-10 | — | — | — |
| 752 | FV. AUNG THU ZAW-142 | — | — | — |
| 753 | FV. AUNG THU ZAW-144 | — | — | — |
| 754 | AUNG THU ZAW-333 | — | — | — |
| 755 | FV. AUNG THU ZAW-369 | — | — | — |
| 756 | AUNG THU ZAW-555 | — | — | — |
| 757 | FV. AUNG THU ZAW-123 | — | — | — |
| 758 | FV. KYAW KHINE TOE-11 | — | 8/-0.9979/-0.9386/0.2334/0.0000 | 14/-0.7236/-0.7235/-0.4096/-0.5427 |
| 759 | FV. LINN THIDAR AUNG-9 | — | 9/-0.9716/-0.8770/-0.4706/-0.5455 | 13/-0.9901/-0.9903/-0.3542/-0.3901 |
| 760 | FV. LIN SANDAR AUNG-5 | — | — | — |
| 761 | FV. TUN LIN AUNG-16 | — | — | — |
| 762 | FV.AUNG SU MON-29 | — | — | — |
| 763 | DANA ARR MAN-18 | — | — | 8/-0.9898/-0.9698/—/— |
| 764 | FV.SOE SAN AUNG-1 | — | — | — |
| 765 | FV. NILAR | — | — | — |
| 766 | AUNG PYAE PHYO-18 | — | — | — |
| 767 | FV. AUNG CHIT KHIN-27 | — | — | — |
| 768 | FV. AUNG THU KHA-102 | — | — | — |
| 769 | FV. AUNG THU KHA-106 | — | 8/-0.9635/-0.8660/0.5530/0.5855 | 13/-0.9773/-0.9806/—/— |
| 770 | FV. AUNG THU KHA-11 | — | — | — |
| 771 | AYE YAR NADI-88 | — | — | — |
| 772 | SHWE WIN TOE | — | — | — |
| 773 | WAI YAN AUNG-59 | — | — | — |
| 774 | FV. MYO MYINT THEIN | — | — | — |
| 775 | FV. KHINE TUN KHINE-5 | — | — | — |
| 776 | FV. AUNG THU ZAW-145 | — | — | — |
| 777 | MYAT MYAT OO-279 | — | — | — |
| 778 | FV. MYAT WIN HEIN-27 | — | — | — |
| 779 | HNIN WAI LIN | — | — | — |
| 780 | FV.HNIN WAI LIN-1 | — | — | — |
| 781 | MYAT WIN THEIN | — | — | — |
| 782 | FV. MYAT WIN THEIN-1 | — | — | — |
| 783 | FV. MYAT WIN HEIN-18 | — | — | — |
| 784 | FV. NGWE TOE-72 | — | 9/-0.9862/-0.9531/-0.4557/-0.5388 | 11/-0.9915/-0.9932/—/— |
| 785 | AUNG SU MON-45 | — | — | — |
| 786 | FV. PYI PHYO TUN-6 | — | — | — |
| 787 | MV.PYI PHYO TUN-10 | — | — | — |
| 788 | FV.SEIN PHYO AUNG-1 | — | — | 8/-0.3587/0.0000/-0.5774/-0.5774 |
| 789 | FV. MYINT MYAT THEIN-555 | — | 10/-0.9789/-0.9508/0.3800/0.3514 | 14/-0.7284/-0.6519/-0.3445/-0.0435 |
| 790 | FV. MYINT MYAT HEIN-7 | — | — | — |
| 791 | FV.YADANAR HTAY-5 | — | — | — |
| 792 | FV.KYAW ZIN WIN-126 | — | — | — |
| 793 | FV. AUNG THEIK DI-9 | — | — | — |
| 794 | SEIN LIN HTIKE-18 | — | — | — |
| 795 | KYAUK NI MAW-888 | — | — | — |
| 796 | YE MYAT THU -1 | — | — | 13/-0.9921/-0.9972/—/— |
| 797 | KYAW SAN LIN-34 | — | 13/-0.9898/-0.9480/0.2822/0.3175 | 13/-0.9899/-0.9931/—/— |
| 798 | MOE SANDAR AUNG-27 | — | — | 11/-0.9964/-0.9954/—/— |
| 799 | AUNG THEIN SOE-5 | — | 13/-0.9589/-0.8600/0.4988/0.6565 | 13/-0.9818/-0.9820/0.3676/0.3506 |
| 800 | KHINE LIN SOE-54 | — | — | — |
| 801 | SU MYAT MOE-27 | — | — | 8/-0.9942/-0.9880/—/— |
| 802 | PHYO THANDAR AUNG-11 | — | — | 11/-0.9964/-0.9954/—/— |
| 803 | AUNG MYINT MYAT-54 | — | 6/-0.9292/-0.9411/0.1581/0.1391 | 12/-0.2114/-0.2933/-0.4158/-0.1193 |
| 804 | YADANAR PHYO-11 | — | — | 9/-0.9899/-0.9916/—/— |
| 805 | PHOE LA PYAE | — | — | — |
| 806 | AUNG MOE THAN-3 | — | — | 10/-0.9920/-0.9909/—/— |
| 807 | SEIN PHYO AUNG-25 | — | — | — |
| 808 | SU KHA TIN | — | 10/-0.9727/-0.9723/0.0000/0.0000 | 11/-0.9898/-0.9909/—/— |
| 809 | TOE LIN SHEIN | — | — | — |
| 810 | KYAW SAN LIN-45 | — | — | — |
| 811 | KYAW SAN LIN-25 | — | — | — |
| 812 | AUNG WIN HEIN - 7 | — | — | 9/-0.9832/-0.9874/—/— |
| 813 | THIDAR | — | — | — |
| 814 | HLAING HLAING TOE-17 | — | 6/—/—/—/— | 10/-0.6963/-0.6963/—/— |
| 815 | AUNG TUN OO | — | — | — |
| 816 | SHWE YI-1 | — | 8/-0.9658/-0.9019/0.2774/0.1307 | 14/-0.6586/-0.6497/-0.4640/-0.4497 |
| 817 | KHINE LIN SOE-21 | — | — | 7/-0.9945/-0.9728/—/— |
| 818 | KHINE LIN SOE-25 | — | — | 9/-0.9963/-0.9916/-0.4158/-0.3452 |
| 819 | CHAN MYAE NAING-5 | — | — | — |
| 820 | KHINE LIN SOE-243 | — | — | 11/-0.5001/-0.6027/-0.3560/-0.3626 |
| 821 | TOE TOE AUNG-2 | — | 11/-0.9826/-0.8410/0.2491/0.1334 | 12/-0.9971/-1.0000/—/— |
| 822 | NGWE ZIN YAW-135 | — | — | 8/-0.9578/-0.9636/—/— |
| 823 | KHINE ZIN YAW-999 | — | — | 9/-0.9346/-0.9354/—/— |
| 824 | SHWE YI-52 | — | — | — |
| 825 | NGWE ZIN YAW-225 | — | — | 10/-0.9864/-0.9786/—/— |
| 826 | NGWE ZIN YAW-95 | — | — | 7/—/—/—/— |
| 827 | NGWE ZIN YAW-115 | — | — | — |
| 828 | SHINE HTET KYAW | — | — | — |
| 829 | CHAN MYAE NAING-7 | — | — | 9/-0.9787/-0.9487/—/— |
| 830 | AUNG PHYO HLAING-9 | — | 13/-0.6382/-0.5571/-0.5401/-0.0240 | 14/-0.4028/-0.2856/-0.3730/-0.3279 |
| 831 | TOE TET PWAR | — | 12/-0.9878/-0.9364/-0.4685/-0.6485 | 14/-0.6848/-0.6232/-0.4005/-0.5657 |
| 832 | SHWE YI-440 | — | — | — |
| 833 | SEIN PHYO AUNG-81 | — | — | 7/-0.9980/-0.9910/—/— |
| 834 | ANNAWAR SOE-36 | — | — | — |
| 835 | TOE TOE HLAING-1 | — | — | — |
| 836 | TOE TOE HLAING-27 | — | 10/-0.6946/-0.5549/-0.0358/-0.0438 | 11/-0.5163/-0.6333/0.3449/0.3508 |
| 837 | SEIN LIN HTIKE-25 | — | — | — |
| 838 | EI SU AUNG-24 | — | — | 11/-0.9658/-0.9863/—/— |
| 839 | MYAT MYAT PHYO-99 | — | — | 10/-0.2152/-0.4622/-0.1890/0.0000 |
| 840 | SHWE YI-880 | — | — | — |
| 841 | SU MYAT MOE-36 | — | — | — |
| 842 | MON MYAT OO-3 | — | — | — |
| 843 | ZIN MIN THANT-3 | — | 15/-0.1419/-0.1237/-0.3679/-0.3660 | 14/-0.5672/-0.5626/0.4487/0.4500 |
| 844 | AUNG WIN PHYO-3 | — | — | — |
| 845 | ZAW LIN HTET | — | — | — |
| 846 | KHINE KHINE SAN-2 | — | — | — |
| 847 | KHINE KHINE SAN-7 | — | — | — |
| 848 | FV.DANA HLAING-74 | — | — | — |
| 849 | KHAING KHAING SAN-2 | — | — | 10/-0.9823/-0.9878/—/— |
| 850 | AUNG SU PAING-9 | — | — | 10/-0.3852/-0.3711/-0.1179/-0.1672 |
| 851 | AUNG TINE KYAW | — | 8/-0.6315/-0.3334/-0.5019/-0.5409 | 10/-0.5055/-0.2743/-0.6160/-0.4672 |
| 852 | NGAR MIN | — | — | — |
| 853 | PYAE SONE PHYO | — | — | — |
| 854 | KYAW SHU YA-1 | — | — | — |
| 855 | FV.TET HTET PAING-333 | — | — | — |
| 856 | TET HTET PAING-777 | — | — | — |
| 857 | FV. SU MYAT KHAING-3 | — | — | — |
| 858 | FV. PIN LAE AKARI-04 | — | — | — |
| 859 | FV. PIN LAE AKARI-168 | — | — | — |
| 860 | FV. PIN LAE AIKRI-09 | — | — | — |
| 861 | AUNG TOE MYAT-18 | — | — | — |
| 862 | MIN MIN TOE-5 | — | — | — |
| 863 | ANNAWAR SOE-16 | — | — | — |
| 864 | SOE THI HA-99 | 7/-0.6693/-0.7180/-0.2590/-0.2415 | 19/-0.4840/-0.5471/-0.1899/-0.2540 | 14/-0.5186/-0.4872/-0.0757/0.0340 |
| 865 | FV.SEIN PHYO AUNG-52 | — | — | — |
| 866 | WINE NAY-9 | — | — | — |
| 867 | HTIKE LIN AUNG-1 | — | — | 8/0.5185/0.3780/-0.3333/-0.3333 |
| 868 | FV. AUNG THEIN SOE-9 | — | — | — |
| 869 | FV. SWE SWE MYAT | — | — | — |
| 870 | HTET MYAT AUNG-9 | — | — | — |
| 871 | FV. ZAY YAR AUNG | — | — | — |
| 872 | AUNG PYAE SONE-999 | — | — | 9/0.0346/-0.0132/-0.5745/-0.6280 |
| 873 | AUNG MYAT TUN-18 | — | — | — |
| 874 | FV. LUCKY AUNG-7 | — | — | — |
| 875 | FV. HINN THAZIN AUNG-27 | — | — | — |
| 876 | THIDAR AUNG | — | — | — |
| 877 | FV. MYO THU HTIKE-36 | — | — | — |
| 878 | FV. MYAT THAN YUN | — | — | — |
| 879 | NGWE PIN LAE-165 | — | — | — |
| 880 | MYO MYAT AUNG-5 | — | — | — |
| 881 | TET LAN-36 | — | — | — |
| 882 | FV. MOE KAUNG KIN-75 | — | — | — |
| 883 | HTIKE THU SAN-7 | — | — | — |
| 884 | KAUNG PYAE SONE | — | — | — |
| 885 | HTIKE THU SAN-27 | — | — | — |
| 886 | FV. HTOO HTET AUNG-999 | — | — | — |
| 887 | AUNG NAING THU-5 | — | — | — |
| 888 | SHWE YI-23 | — | — | — |
| 889 | FV. HTAY HTAY-73 | — | — | — |
| 890 | FV. ANAWAR HLWAN-995 | — | — | — |
| 891 | A 997 | — | — | — |
| 892 | SHWE MING TWAY-7 | — | — | — |
| 893 | PYAE PHYO TUN-31 | — | — | — |
| 894 | AUNG THEIN TOE-34 | — | — | — |
| 895 | THIRI YADANAR-7 | — | — | — |
| 896 | SHWE YEE-9 | — | — | — |
| 897 | KHINE KHINE SAN-8 | — | — | — |
| 898 | PIT TAI HTAUNG-81 | — | — | — |
| 899 | PIT TAI HTAUNG-18 | — | — | — |
| 900 | SHWE LINN-3 | — | — | 6/-0.9383/-0.9710/—/— |
| 901 | FV.MYAT THU YA-11 | — | — | — |
| 902 | SHWE NADI-99 | — | — | — |
| 903 | AUNG THU KHA-12 | — | — | — |
| 904 | MYAT MYAT AUNG-45 | — | — | — |
| 905 | ZAR NI HEIN | — | — | — |
| 906 | KHINE KHINE SAN-4 | — | — | — |
| 907 | KAUNG PYI SHLAN | — | — | — |
| 908 | ZAR NI HTIKE-47 | — | — | — |
| 909 | AUNG MYINT NAING-9 | — | — | — |
| 910 | FV.LIN LIN HTET | — | — | — |
| 911 | HTOO HTOO TOE-5 | — | — | — |
| 912 | LIN HTET HTET AUNG | — | — | — |
| 913 | KAUNG PYI SHLAN-5 | — | — | — |
| 914 | YA DANAR TOE-97 | — | — | — |
| 915 | FV. TOE TOE LWIN-49 | — | — | — |
| 916 | AUNG MOE THAN-3 | — | — | — |
| 917 | FV. LIN THAN OO-5 | — | 9/-0.9588/-0.8371/0.3624/0.4803 | 14/-0.7136/-0.6719/-0.3589/-0.4165 |
| 918 | SHWE NGAMAN-2 | — | — | — |
| 919 | NGWE LIN AUNG | — | — | — |
| 920 | MYAT MIN THU-9 | — | — | — |
| 921 | WYNE WYNE | — | — | — |
| 922 | YADANAR TOE TET WIN-99 | — | — | — |
| 923 | FV. AUNG SU MON-39 | — | — | — |
| 924 | MV.YADANAR LIN SEIN PHYO | — | — | — |
| 925 | MV.AUNG CHAN THAR-18 | — | — | — |
| 926 | AUNG SEIN MYAT-3 | — | — | — |
| 927 | MV.PYI PHYO TUN-15 | — | — | — |
| 928 | MV. WE THAR KHAR | — | — | — |
| 929 | MV.AUNG THEIN THAN-9 | — | — | — |
| 930 | MV.KHINE ZIN YAW-99 | — | — | — |
| 931 | MV. YE WINT AUNG | — | — | — |
| 932 | MV.ZWE MYINT MYAT TUN-11 | — | — | — |
| 933 | MV.AUNG SEIN MYAT-7 | — | — | — |
| 934 | MV.WAY PON LA | — | — | — |
| 935 | MV.ALLIANCE-001 | — | — | — |
| 936 | MV.KHINE ZIN YAW-07 | — | — | — |
| 937 | MV.AUNG MYITTAR-541 | — | — | — |
| 938 | MV.AUNG MYITTAR-54 | — | — | — |
| 939 | NGWE KAN MAW-99 | — | — | — |
