# รายงานวิเคราะห์ผลกระทบการย้ายทะเบียนท่าเรือ URANS

วันที่ตรวจสอบ: 22 พฤศจิกายน 2026; สภาพแวดล้อม: local development เท่านั้น  
สถานะ: **Impact analysis — ยังไม่อนุมัติหรือดำเนินการ migration**

## 1. ขอบเขตและข้อจำกัด

เป้าหมายที่วิเคราะห์คือใช้ `port_audit.pipo_port.id` เป็น Port ID มาตรฐาน อ่าน master ผ่าน view ใหม่หากรองรับ ไม่เพิ่ม `pipo_port_id` ใน `ref_port` ไม่สร้าง mapping table ถาวร และไม่ใช้ `ref_port.id` เป็น Port ID หลัง migration สำเร็จ โดยไม่แก้ไขข้อมูลหรือโครงสร้าง `port_audit`

ตรวจด้วย SELECT, information_schema, EXPLAIN, การอ่าน source code และตัวอย่าง artifacts ใน development เท่านั้น ไม่สร้าง view ไม่รัน migration ไม่เปลี่ยน connection หรือ source code และไม่ตรวจ production ผลตัวเลขเป็นภาพ ณ เวลาตรวจ ไม่ใช่ snapshot แบบ atomic ระหว่างสองฐานข้อมูล และต้องตรวจซ้ำก่อน cutover จริง

ใช้ `Database::connect()` เดิมและการอ่านข้าม schema ด้วยบัญชี local เดิม บัญชีที่ตรวจมี `ALL PRIVILEGES` ระดับ global จึง **ไม่ใช่หลักฐานว่าบัญชี runtime แบบ least privilege ใช้งาน view ได้** และไม่มีการทดสอบ CREATE VIEW จริง ไม่มีการบันทึก credentials ในรายงาน

ระดับความเสี่ยง: **วิกฤต** = ต้องแก้/ตัดสินใจก่อน cutover; **สูง** = อาจกระทบความถูกต้องหรือการทำงาน; **กลาง** = ต้องออกแบบและทดสอบตามขอบเขต

## 2. สรุปผู้บริหาร

**ยังไม่ควร cutover**:

1. `ref_port` ระนอง 147 ID มี 144 ID ที่พบเลขใบอนุญาตตรงกับต้นทางระนองแบบตัวอักษรตรงตัว แต่ 94 ID ใน 46 กลุ่มจะถูกยุบเป็น 46 source ID หากยืนยันว่าเป็นท่าเดียวกันจริง การยุบหลายต่อหนึ่งย้อนกลับจาก source ID อย่างเดียวไม่ได้
2. URANS อีก 3 ID ยังไม่มี source ID ที่ตรง business key แต่ถูกอ้างอิงใน `notification_port` รวม **702 แถว** และ `transhipment_controls` **18 แถว** การบังคับเปลี่ยนเป็น NULL หรือละทิ้งประวัติไม่ใช่การรักษาความสัมพันธ์
3. `transhipment_controls.port_id` และ `audit_logs.record_id` เป็น `int` signed ขณะที่ source ID เป็น `bigint unsigned`; ID ที่พบขณะนี้ยังอยู่ในช่วง `int` แต่ไม่มีหลักประกันสำหรับอนาคต
4. การเปลี่ยน ID มีผลต่อการนับท่า การเทียบประวัติ และ ML: พบไฟล์ dataset 39 จาก 130 ไฟล์ที่มีคอลัมน์ `last_port_of_entry` รวม 17,441 แถวที่มีค่า ตัวเลขนี้นับแถวข้ามไฟล์ซึ่งอาจซ้ำกัน ไม่ใช่จำนวนธุรกรรมที่ไม่ซ้ำ
5. Cross-database SELECT ทำงานใน local MariaDB เดียวกัน แต่ยังไม่ได้สร้างหรือทดสอบ view, สิทธิ์ runtime, การกู้คืน และสถาปัตยกรรม production

## 3. โครงสร้างและวัตถุฐานข้อมูลที่ตรวจพบ

### 3.1 Master และตารางธุรกรรม

| ตาราง/คอลัมน์ | โครงสร้างที่พบ | ผลกระทบ |
|---|---|---|
| `urans.ref_port.id` | `bigint unsigned`, auto-increment, **PRIMARY KEY**; index มีเฉพาะ `PRIMARY` | Old Port ID; ห้ามใช้เป็น Port ID หลัง cutover แต่ข้อมูลเดิมและประวัติต้องเก็บอย่างปลอดภัย |
| `urans.ref_port.license_no` | `varchar(100)` nullable; ไม่มี index/unique | ไม่รับประกัน business key ไม่ซ้ำ |
| `port_audit.pipo_port.id` | `bigint unsigned`, auto-increment, unique index ชื่อ `id`; **ไม่มี PRIMARY KEY ที่ประกาศ** | เป็น candidate canonical ID ตามเป้าหมาย แต่ความคงทน/การลบ/ต่ออายุของ ID ต้องได้รับการรับรอง |
| `port_audit.pipo_port.license_no` | `varchar(255)` nullable; ไม่มี index | เลขใบอนุญาตไม่ใช่ unique key ทั้งระบบ; ต้นทางทั้งฐานมีเลขซ้ำ 2 กลุ่ม 4 แถว |
| `notification_port.id` | `bigint unsigned` PRIMARY KEY | เป็น ID ของ **แถวแจ้งท่า** ไม่ใช่ Port ID; ต้องคงเดิม |
| `notification_port.port_id` | `bigint unsigned` nullable; ไม่มี index แยก | เก็บ old `ref_port.id` โดยไม่มี FK ที่ประกาศ; เป็นคอลัมน์หลักที่ต้องแปลง |
| `transhipment_controls.id` | `int` signed PRIMARY KEY | เป็น ID ของรายการควบคุม ต้องคงเดิม |
| `transhipment_controls.port_id` | `int` signed nullable; ไม่มี index แยก | เก็บ old Port ID; ต้องประเมินชนิดและแปลงพร้อม `notification_port.port_id` |
| `transhipment_controls.notification_port_id` | `int` signed nullable | อ้าง **`notification_port.id`** ตามโค้ด ไม่ใช่ `ref_port.id`; ห้ามแปลงด้วย mapping Port ID |
| `transhipment_controls.port_name_snapshot`, `port_raw_text` | `varchar(255)` และ `varchar(500)` nullable | ข้อความประวัติ ไม่ใช่ Port ID; ต้องรักษา semantics เดิม |
| `audit_logs.target_table`, `record_id`, `description` | `record_id` เป็น `int` signed; target table เป็นข้อความ | ID ใน audit ที่ `target_table=ref_port` เป็น namespace เก่า ห้ามตีความเป็น source ID หรือแก้ประวัติย้อนหลัง |
| `pps_port_calls.psm_port`, `post_inspection_port`, `last_port` | ข้อความ | ชื่อท่า PPS ไม่ใช่ FK ไป `ref_port`; บางค่ารวมท่าต่างประเทศ ต้องให้เจ้าของข้อมูลตัดสินขอบเขตก่อนแปลง |
| `pps_catch_items.port_call_id` | `bigint unsigned` | อ้าง `pps_port_calls.id` ตามโค้ด **ไม่ใช่ Port ID**; ห้ามใช้ mapping ท่าเรือ |
| `data_correction_messages` | ประเภทข้อมูลและรายละเอียดเป็นข้อความอิสระ | พบกลุ่ม `Port Data` 3 และ `ท่าเรือ` 1 แถว; ต้องตรวจ reference และเอกสารแนบโดยผู้มีสิทธิ์ ไม่สมมติว่าข้อความเป็น FK |

`ref_port`, `notification_port`, `transhipment_controls`, `audit_logs` และ `pipo_port` ใช้ InnoDB ในเครื่องนี้; collation ของต้นทาง `utf8_unicode_ci`, ตารางหลัก URANS `utf8mb4_unicode_ci`. ไม่มี foreign key ที่ประกาศเกี่ยวกับ `ref_port`, `notification_port`, `transhipment_controls` หรือ `pps_port_calls` ใน metadata ที่อ่านได้ และไม่พบ FK เข้า/ออก `pipo_port`

### 3.2 View, routine และ index

- `information_schema` ของ `urans` ในบัญชีตรวจนี้ไม่พบ view, stored routine, trigger หรือ event เลย จึงไม่พบ dependency ผ่านวัตถุเหล่านี้ใน snapshot นี้ ไม่ยืนยันสภาพ production หรือ external consumers
- `ref_port`, `notification_port`, `transhipment_controls` และ `pps_port_calls` มีเพียง PRIMARY index ใน metadata; `pipo_port` มี unique index `id` เพียงตัวเดียว
- EXPLAIN ใน local พบ lookup ด้วย source ID ใช้ index `id` (`const`, ประมาณ 1 แถว); การค้น `license_no`, `province_id` และ `name` ใช้ full scan ประมาณ 1,753 แถว ไม่ควรสมมติว่า view สร้าง index ใหม่หรือแก้ปัญหาประสิทธิภาพได้ และข้อกำหนดห้ามแก้ schema ต้นทาง
- ไม่พบ FK ที่ป้องกัน orphan ระดับฐานข้อมูล; การใช้ view เป็น master ไม่ทำให้ view กลายเป็น FK target ที่บังคับความสัมพันธ์อัตโนมัติ ต้องออกแบบ validation และรับมือการลบ/เปลี่ยน source ID

### 3.3 ความต่างด้านข้อมูล

`pipo_port` มี `name`, `province_id`, `amphur_id`, `pipo_center_id`, พิกัด, expiry, licence type และสถานะต้นทาง ขณะที่ `ref_port` มีชื่ออังกฤษ ผู้ประกอบการ โทรศัพท์ ที่อยู่ รหัสไปรษณีย์ ประเภทกิจกรรม และสถานะ URANS ซึ่งไม่มีคู่ข้อมูลตรงใน `pipo_port` ไม่ควรสร้างค่าเสมือนเป็น NULL แล้วถือว่าคง UX/ข้อมูลครบ

ตารางต้นทาง `province`, `amphur`, `pipo_center` อาจใช้แปลรหัสเป็นข้อความ; ตรวจ local แล้วไม่พบรหัสอ้างอิงที่หาแถวปลายทางไม่พบในสาม lookup นี้ แต่ไม่มี FK ที่ประกาศใน `pipo_port` และต้องทดสอบสิทธิ์/availability ของ lookup เพิ่มก่อนนำมาใช้

ทั่วต้นทางมี 1,753 แถวใน 23 จังหวัด เทียบกับ URANS 147 แถวซึ่งปัจจุบันทั้งหมดเป็นระนอง การแสดง source ทั้งหมดจะเปลี่ยนขอบเขต UI/dashboard อย่างมีนัยสำคัญ ต้นทางมี zero expiry 10 แถว; 25 แถวระนองมี `usedat=using`, `active=1`, `cancelled=1`, `aborted=1` พร้อมกัน ห้ามถือว่า `active` เท่ากับ `ref_port.is_active` หรืออนุมานสถานะโดยไม่มีเจ้าของข้อมูลยืนยัน

## 4. วิเคราะห์การแปลง ID และประวัติ

### 4.1 ผลตรวจระนอง

เทียบ `license_no` แบบสตริงตรงตัว ไม่ใช้ชื่อหรือสถานะเป็นตัวตัดสิน:

| รายการ | จำนวน | ความหมาย |
|---|---:|---|
| source `province_id=53` | 117 | 96 source ID มี key ตรง URANS และ 21 source ID ยังไม่มี key ใน URANS |
| URANS old ID ที่พบ key ต้นทาง | 144 | 50 old ID ต่อ 50 source ID แบบหนึ่งต่อหนึ่ง; อีก 94 old ID อยู่ใน 46 กลุ่ม key ซ้ำ |
| URANS key ซ้ำ | 46 กลุ่ม / 94 แถว | 44 กลุ่มมี 2 old ID และ 2 กลุ่มมี 3 old ID; **อาจ** เป็น 94→46 หากเจ้าของข้อมูลยืนยันอัตลักษณ์ |
| URANS ไม่มี key ตรง source | 3 old ID | ID 144 และ 150, 148: โดย 2 รายการมีเลขใบอนุญาตว่าง และอีก 1 รายการมีเลขแต่ไม่ตรง |
| ชื่อแตกต่าง | 17 จาก 144 คู่ candidate | 11 คู่หนึ่งต่อหนึ่ง และ 6 คู่ในกลุ่มกำกวม; เปรียบเทียบสตริงดิบเท่านั้น |
| ค่า active แตกต่าง | 20 จาก 144 คู่ candidate | 4 คู่หนึ่งต่อหนึ่ง และ 16 คู่กำกวม; ไม่ยืนยันว่า semantics เหมือนกัน |

ไม่พบเลขใบอนุญาตซ้ำหรือว่างใน source ระนอง และไม่มี source ระนองอยู่ในกลุ่มเลขซ้ำทั่วต้นทาง ณ เวลาตรวจ ตรวจ old ID 144, 148, 150 เพิ่มกับ source ทุกจังหวัดแล้วไม่พบ key ตรงตัว และไม่พบ old ID ใดที่มี candidate source หลายแถวเมื่อเทียบ key ตรงตัวทั่วต้นทาง การตรง key ทำให้คำนวณ candidate ได้ แต่ **ไม่พิสูจน์** ว่าแต่ละ old ID เป็นท่าเดียวกันหรือ source record นั้นคือ licence/renewal ที่ถูกต้อง ต้องตรวจแต่ละกลุ่มก่อนอนุมัติ รายงาน Mapping รายแถวที่จัดทำในการวิเคราะห์ก่อนหน้ายังเป็นเพียง candidate ไม่ใช่คำสั่ง migration

ต้นทาง ID ปัจจุบันอยู่ช่วง 3,970–8,723; old ID อยู่ช่วง 1–150 และไม่พบตัวเลขซ้อนกันใน local snapshot **ห้ามอาศัยช่วงตัวเลขแยก namespace** ในอนาคต

### 4.2 ข้อมูลที่อ้างอิงและ baseline

| ข้อมูล | จำนวนที่ตรวจพบ |
|---|---:|
| `notification_port` ทั้งหมด / มี `port_id` / NULL | 10,910 / 10,902 / 8 |
| `transhipment_controls` ทั้งหมด / มี `port_id` | 248 / 248 |
| orphan ของ `port_id` ที่มีค่าเมื่อเทียบ `ref_port` | 0 ทั้งสองตาราง |
| รายการแจ้งท่าที่อ้าง 144 old ID ที่มี candidate | 10,200 |
| รายการควบคุมที่อ้าง 144 old ID ที่มี candidate | 230 |
| รายการแจ้งท่าที่อ้าง old ID 144, 148, 150 ซึ่งยังไม่พบ key | 254, 3, 445 ตามลำดับ รวม **702** |
| รายการควบคุมที่อ้าง old ID 144, 148, 150 ซึ่งยังไม่พบ key | 4, 0, 14 ตามลำดับ รวม **18** |
| รายการแจ้งท่า/ควบคุมที่อ้าง 94 old ID ใน 46 กลุ่มกำกวม | 161 / 1 |
| `transhipment_controls` ที่มีทั้ง `port_name_snapshot` และ `port_raw_text` ไม่ว่าง | 248 / 248 |
| audit `target_table=ref_port` | 9 แถว มี `record_id` ทั้งหมด; ยังพบ audit ของ `notification_port` 3 และ `transhipment_controls` 2 |

ตรวจจำลองแบบ SELECT โดย **สมมติ** ว่า old ID ที่มี key เดียวกันคือ source ID เดียวกัน: ไม่พบ notification ใดที่มี old ID ต่างกันแล้วกลายเป็น source ID เดียวกันใน notification เดียวกัน และไม่พบคู่แจ้งท่า/ควบคุมต่าง old ID ที่กลายเป็น source ID เดียวกันใน notification เดียวกันในข้อมูลที่จับคู่ได้ การตรวจสองข้อนี้ไม่ได้พิสูจน์ว่าการยุบถูกต้องหรือปลอดภัยกับข้อมูลที่ยังไม่ match หรือข้อมูลในอนาคต

พบ baseline ที่มี `notification_id, port_id` ซ้ำเดิม **223 กลุ่ม / 448 แถว** แม้หน้าเพิ่มใหม่ตรวจไม่ให้ซ้ำ แต่ฐานข้อมูลไม่มี unique constraint จึงต้องรักษา baseline และตรวจแถวจริง ไม่ตั้งสมมติฐานว่าทุกรายการไม่มีซ้ำ

`is_port_changed`, `COUNT(DISTINCT port_id)`, port set, pair/streak และ mismatch อาศัย identity เดิม การยุบหลาย ID อาจเปลี่ยนผลในระดับประวัติข้าม notification แม้ผล collision ข้างต้นเป็นศูนย์ ต้องเปรียบเทียบราย transaction และราย vessel ก่อน/หลัง ไม่ใช่ตรวจเพียงจำนวนแถว

### 4.3 ขนาด ID และความหมายของประวัติ

ปัจจุบันไม่มี source ID เกิน 2,147,483,647 หรือ JavaScript safe integer แต่ชนิด `bigint unsigned` รองรับค่ามากกว่าสองขีดจำกัดนั้น; local PHP เป็น 64-bit ซึ่งยังไม่ครอบคลุม `bigint unsigned` ทั้งช่วง โค้ดมี `(int)`, `PDO::PARAM_INT` และ HTML/JSON ID ต้องทดสอบรูปแบบ string และขอบเขตจริงก่อนกำหนดสัญญา API รวมทั้ง `audit_logs.record_id` ที่เป็น signed int

ชื่อท่าย้อนหลังในหลายหน้ามาจาก join master ปัจจุบันก่อน snapshot; เมื่อชื่อเปลี่ยนหรือ source ถูกลบ ประวัติที่แสดงอาจเปลี่ยนหรือหายไป `port_name_snapshot` ในโค้ดสร้างจากชื่อท่าแจ้ง ไม่ควรถือว่าเป็น snapshot ของท่าจริงทุกกรณีโดยอัตโนมัติ

## 5. จุดใช้งานในโค้ดและงานที่ต้องแก้/ตรวจ

ตารางนี้ระบุหลักฐานที่พบ ไม่ได้หมายความว่าทุกไฟล์ต้องแก้ทันที; บรรทัดเป็นจุดเริ่มตรวจใน repository ณ เวลาจัดทำ

| พื้นที่ / ไฟล์ | ผลกระทบและงานที่ต้องพิจารณา | เสี่ยง |
|---|---|---|
| [`public/ref_port/process.php`](public/ref_port/process.php) | อ่าน/สร้าง/แก้/ปิด/เปิด `ref_port`, ตรวจ duplicate, ส่ง audit/notification และรับ ID; ต้องยุติ/เปลี่ยน write path ให้สอดคล้อง source read-only โดยยังคงสิทธิ์, CSRF, audit และ contract | วิกฤต |
| [`public/ref_port/datatables.php`](public/ref_port/datatables.php), [`public/ref_port/index.php`](public/ref_port/index.php) | JSON DataTables, ชื่อฟิลด์, กรองจังหวัด/กิจกรรม, ชื่อ, สถานะ, inline JavaScript และ action ใช้ schema/ID เดิม; view อย่างเดียวไม่มีข้อมูลบางฟิลด์ | สูง |
| [`public/ref_port/create.php`](public/ref_port/create.php), [`edit.php`](public/ref_port/edit.php), [`view.php`](public/ref_port/view.php) | redirect ไป UI/actions เดิม; ตรวจ route/URL/bookmark และกำหนดการแสดง/สิทธิ์ใหม่ | สูง |
| [`public/port/index.php`](public/port/index.php), [`view.php`](public/port/view.php), [`add.php`](public/port/add.php), [`edit.php`](public/port/edit.php), [`delete.php`](public/port/delete.php) | legacy CRUD ยังอ่าน/เขียน/ลบ `ref_port` โดยตรง; ต้องจัดการทุก route ไม่ใช่ปิดเฉพาะ UI ใหม่ โดยไม่เขียน source | วิกฤต |
| [`public/inspector/notification_port/add.php`](public/inspector/notification_port/add.php), [`edit.php`](public/inspector/notification_port/edit.php), [`data.php`](public/inspector/notification_port/data.php), [`delete.php`](public/inspector/notification_port/delete.php) | selector, validation, duplicate check, join, JSON และ audit ต้องสอดคล้อง ID ใหม่; `data.php` บางตัวแปรชื่อ `$port_id` คือ `notification_port.id`, ไม่ใช่ master ID | วิกฤต |
| [`public/transhipment_controls/create.php`](public/transhipment_controls/create.php), [`store.php`](public/transhipment_controls/store.php), [`edit.php`](public/transhipment_controls/edit.php), [`update.php`](public/transhipment_controls/update.php) | join/selector, validation, `is_port_changed`, snapshot และชนิด `port_id`; ต้องคง `notification_port_id` เป็น ID แถวแจ้งท่า | วิกฤต |
| [`public/transhipment_controls/index.php`](public/transhipment_controls/index.php), [`view.php`](public/transhipment_controls/view.php), [`delete.php`](public/transhipment_controls/delete.php) | รายการ/รายละเอียด join master และแสดง snapshot; delete/audit ทำงานกับ transaction ID ต้อง regression test | สูง |
| [`public/inspector/notification/view.php`](public/inspector/notification/view.php), [`risk_result.php`](public/inspector/notification/risk_result.php) | join ชื่อท่า, รายงานท่าจริง และผลความเสี่ยง/ชื่อย้อนหลัง; ต้องแยก display ณ เหตุการณ์กับชื่อปัจจุบัน | สูง |
| [`private/classes/HistoricalVesselFeatureService.php`](private/classes/HistoricalVesselFeatureService.php) | distinct ID, matching, port set/pair/streak และชื่อจาก `ref_port` เปลี่ยนผลเมื่อ many-to-one | วิกฤต |
| [`private/classes/NotificationFeatureBuilder.php`](private/classes/NotificationFeatureBuilder.php), [`private/config/ml_feature_groups.php`](private/config/ml_feature_groups.php) | `last_port_of_entry` ส่ง ID เป็น categorical และ historical features ใช้ ID; ต้อง version feature contract/model และตรวจ training/inference | วิกฤต |
| [`private/classes/MLDatasetPreparationService.php`](private/classes/MLDatasetPreparationService.php), [`MLDatasetPackageService.php`](private/classes/MLDatasetPackageService.php), `storage/ml/datasets`, `storage/ml/models` | ตรวจ provenance และ artifacts ที่ใช้ feature ดังกล่าว; dataset 39 ไฟล์มี `last_port_of_entry` ไม่ควรแก้ artifact ประวัติย้อนหลังโดยพลการ | สูง |
| [`private/classes/ComplianceRecordService.php`](private/classes/ComplianceRecordService.php) | อ่าน snapshot/raw text ในรายงาน compliance; รักษาข้อความประวัติและทดสอบการแสดงผล | สูง |
| [`private/dashboard/services/overview_service.php`](private/dashboard/services/overview_service.php), [`dashboard_shared_service.php`](private/dashboard/services/dashboard_shared_service.php) | นับ active จาก `ref_port`; helper จับ exception แล้วคืน 0/[] จึงอาจแสดงศูนย์เมื่อ source/view ล่ม ต้องออกแบบสถานะ unavailable แยกจากศูนย์ | สูง |
| [`public/pps/batches/process.php`](public/pps/batches/process.php), [`public/pps/data/port_calls_data.php`](public/pps/data/port_calls_data.php), [`port_calls.php`](public/pps/data/port_calls.php), [`port_call_view.php`](public/pps/data/port_call_view.php), [`catch_items_data.php`](public/pps/data/catch_items_data.php), [`public/pps/statistics/index.php`](public/pps/statistics/index.php), [`private/classes/StatisticsService.php`](private/classes/StatisticsService.php) | PPS ใช้ชื่อท่าเป็นข้อความและ `port_call_id` คนละ namespace; ตัดสินใจก่อนว่าอยู่ในขอบเขต canonical Port ID หรือคงเป็น source text, อย่าแปลงตรงๆ | กลาง |
| [`private/shared/sidebars/sidebar_admin.php`](private/shared/sidebars/sidebar_admin.php), [`sidebar_superuser.php`](private/shared/sidebars/sidebar_superuser.php), [`private/lang/th/ref_port.php`](private/lang/th/ref_port.php), [`private/lang/en/ref_port.php`](private/lang/en/ref_port.php) | ตรวจเมนู ภาษา ข้อความ audit/สิทธิ์และ UX read-only | กลาง |
| [`docs/AUDIT_LOG.md`](docs/AUDIT_LOG.md), [`docs/ML_FEATURE_BUILDER_ANALYSIS.md`](docs/ML_FEATURE_BUILDER_ANALYSIS.md), [`docs/URANS_INPUT_DATA_FOR_FEATURE_ENGINEERING.md`](docs/URANS_INPUT_DATA_FOR_FEATURE_ENGINEERING.md) | ทบทวนสัญญา audit/feature และเอกสาร schema หลังตัดสินใจ | กลาง |
| [`private/database/PortAuditDatabase.php`](private/database/PortAuditDatabase.php), [`private/classes/PortAuditPortRepository.php`](private/classes/PortAuditPortRepository.php), [`private/database/Database.php`](private/database/Database.php) | source connection เดิมจำกัด development/localhost; cross-schema view บน primary เป็นอีก access path และต้องผ่านการออกแบบสิทธิ์ โดยไม่แทน connection เดิม | สูง |
| [`tests/port_audit_validation.php`](tests/port_audit_validation.php), [`tests/sidebar_grouping_validation.php`](tests/sidebar_grouping_validation.php), [`tests/fixtures/sidebar_navigation_baseline.json`](tests/fixtures/sidebar_navigation_baseline.json) | เพิ่ม/ปรับ regression ที่จำเป็นตามพฤติกรรมใหม่; ไม่ถือว่า test เหล่านี้ครอบคลุม migration transaction หรือ ML parity แล้ว | สูง |

ตรวจ source PHP/SQL/JS/Python ที่เข้าถึงได้ด้วยคำค้น `ref_port`, `port_id`, `notification_port_id`, `primary_port_id`, `port_name_snapshot` และ feature ที่เกี่ยวข้อง; ไม่พบ external JavaScript หรือไฟล์ SQL ในขอบเขตค้นที่มีการอ้างตรง แต่มี JavaScript ฝังใน PHP และ DataTables JSON endpoints ตามตาราง ข้อมูลอิสระ, exports นอกเครื่อง, API consumers ภายนอก, scheduled jobs ภายนอก, artifacts และ production อาจมี dependency ที่การค้นนี้มองไม่เห็น ต้องทำ inventory เพิ่มก่อนอนุมัติ

## 6. ความเป็นไปได้ของ cross-database view

**ข้อเท็จจริง:** local เป็น MariaDB 10.4.32 มี `urans` และ `port_audit` บน instance เดียวกัน และ primary connection บัญชีตรวจสามารถ SELECT `port_audit.pipo_port` แบบระบุ schema ได้ การทำ cross-schema view จึงมีความเป็นไปได้ทางสถาปัตยกรรม **แต่ยังไม่ได้ทดสอบ CREATE VIEW, DDL, สิทธิ์ของบัญชี runtime หรือการล่มของต้นทาง**; ข้อเท็จจริงนี้ไม่ยืนยัน production

**แนวทางเสนอเพื่อประเมินใน development หลังได้รับอนุมัติ:**

- สร้าง view ชื่อใหม่ใน `urans` ที่ expose `pipo_port.id` โดยตรงและฟิลด์ที่กำหนดสัญญาอย่างชัดเจน ไม่สร้างใน source, ไม่เขียนทับ `ref_port`, ไม่เติม ID จาก `ref_port`; ใช้ lookup ต้นทางเฉพาะที่จำเป็นและกำหนดผลเมื่อ lookup ขาด
- View อ่านข้าม schema ได้เฉพาะเมื่อฐานอยู่บน instance ที่รองรับและมีสิทธิ์เหมาะสม; PDO connection แยกไปอีก server **ไม่ได้** ทำให้ view บน primary ข้าม server ได้เอง หาก production อยู่คนละ server ต้องมีทางเลือกที่ได้รับอนุมัติใหม่ ไม่สมมติใช้ federation
- Deployer ต้องมีสิทธิ์ CREATE VIEW ใน `urans` และสิทธิ์ที่จำเป็นบน source; runtime ให้ SELECT เฉพาะ view/แหล่งที่จำเป็น การเลือก `SQL SECURITY INVOKER` ต้องให้ผู้เรียกอ่าน underlying objects ได้ ส่วน `DEFINER` ต้องมีบัญชี definer สิทธิ์ต่ำ คงอยู่ และตรวจความเสี่ยง privilege escalation/backup restore; ทั้งสองแบบต้องทดสอบจริง ห้ามใช้บัญชีตรวจสิทธิ์กว้างเป็น runtime
- View ไม่เก็บ snapshot และความพร้อมใช้งานขึ้นกับ source, account และ server; ห้ามใช้ค่าศูนย์หรือรายการว่างแทนข้อผิดพลาด เมื่ออ่าน source ไม่ได้ให้แสดง unavailable อย่างชัดเจน, log/alert และระงับการเลือกหรือบันทึก Port ID ใหม่ตามนโยบายที่อนุมัติ การแสดง snapshot ย้อนหลังต้องระบุว่าเป็นข้อมูลประวัติ ไม่ใช่ master สด
- ต้นทาง `create_date` เป็น timestamp ที่อัปเดตเมื่อแถวเปลี่ยน ไม่ควรถือว่าเป็นวันที่สร้างถาวร; ตรวจ timezone, zero timestamp, collation, ภาษาไทย, source ID lifecycle และความเสถียรของผลเมื่อ source เปลี่ยน
- ทดสอบ EXPLAIN, latency, pagination, count/filter, โหลดจริง และผลกระทบ full scan; ไม่เพิ่ม index ที่ source ภายใต้ข้อจำกัดนี้

## 7. แผนเสนอ: Migration, Validation และ Rollback

แผนนี้เป็นข้อเสนอเพื่ออนุมัติภายหลัง **ไม่ใช่ script และยังไม่มีการเปลี่ยนข้อมูล**

### 7.1 ก่อนเริ่ม / decision gates

1. เจ้าของ source รับรองว่า `pipo_port.id` หมายถึง entity ใด คงที่ตลอด lifecycle หรือไม่ และกรณีต่ออายุ/ยกเลิก/ลบ/คืนค่าใช้ ID เดิมหรือใหม่ พร้อม SLA, สิทธิ์ และนโยบายประวัติ; ถ้า ID เป็น licence record ที่เปลี่ยนทุก renewal ต้องตัดสินว่าตรงกับ Port ID มาตรฐานจริงหรือไม่
2. เจ้าของข้อมูลตรวจและลงนาม 46 กลุ่ม duplicate, 3 old ID ไม่มี key และข้อมูลอ้างอิง 702/18 แถว รวมทั้งชื่อที่ต่างและ source 21 รายการใหม่ ห้ามอนุมัติด้วยเลขหรือชื่อเพียงอย่างเดียว หาก 3 old ID ไม่มี source ID ที่ยืนยันได้ **ให้หยุด cutover** จนมีแนวทางที่สอดคล้องข้อห้ามแก้ source และรักษาประวัติ; ไม่แอบคง old ID เป็น Port ID, ไม่เดา ID และไม่แทนด้วย NULL
3. ตัดสินใจนโยบายข้อมูล URANS ที่ source ไม่มี, จังหวัด/การแสดงทั่วประเทศ, สิทธิ์สร้าง/แก้ master, semantics active/expiry, ย้อนหลัง/ชื่อ snapshot, ขอบเขต PPS, data correction, audit, exports และ consumers ภายนอก
4. ออกแบบ canonical view และ runtime/DDL grants ใน development โดยคง primary connection เดิม; ยืนยัน server topology, database owners, outage behavior และสิทธิ์อย่าง least privilege
5. ตรวจ integer range ทั้ง DB/PHP/JS/API/audit และ schema/index ในทุก environment; ประเมินการขยาย `transhipment_controls.port_id` และ audit contract โดยไม่แก้ source หรือ primary key โดยพลการ

### 7.2 เตรียมและซักซ้อม

1. Inventory transaction IDs, nullable/orphans, 223 กลุ่มซ้ำ baseline, audit, snapshots, correction records, datasets/models, API/exports และ background consumers พร้อมเจ้าของข้อมูล
2. สร้าง **manifest ชั่วคราวที่ได้รับอนุมัติ** ของ old ID → source ID พร้อมหลักฐานการตัดสินใจและรายการ unresolved; ไม่สร้าง mapping table ถาวรและไม่ใช้ manifest เป็น master runtime หลัง migration สำเร็จ เก็บ artifact/backup ที่ควบคุมสิทธิ์และ retention ตามนโยบาย audit
3. สำรองแถว master เดิมและ transaction แบบราย row primary key พร้อม old `port_id`, snapshot, timestamps และ checksum; เก็บ audit history/metadata แยกแบบแก้ไขไม่ได้ รวมทั้ง configuration/code/view version และข้อมูลที่จำเป็นต่อ rollback ให้ครบ โดยไม่เปลี่ยน `notification_port.id` หรือ `transhipment_controls.id`
4. ซักซ้อมบนสำเนา development แยกจากระบบใช้งาน: freeze การเขียนและประสาน snapshot ต้นทาง/ปลายทาง, สร้าง view และปรับ consumers ภายหลังอนุมัติ, ทดสอบแปลงเป็นชุดที่ตรวจสอบและทำซ้ำอย่างปลอดภัย หากข้อมูล source เปลี่ยนระหว่างสำรวจถึง cutover ต้อง revalidate และให้ผู้อนุมัติรับทราบ
5. กำหนด version feature/model; เปรียบเทียบ output ก่อน/หลังกับข้อมูลตัวแทน ตรวจ model ที่ใช้ raw categorical ID และกลุ่ม port features โดยเฉพาะ ทดสอบ/ฝึกใหม่และอนุมัติตาม governance หากจำเป็น ไม่แก้ datasets หรือ models ประวัติเงียบๆ

### 7.3 Cutover ที่เสนอเมื่อทุก gate ผ่าน

1. กำหนด maintenance window และปิด write paths/งานเบื้องหลัง/consumer ที่เกี่ยวข้องทั้งเก่าและใหม่; export baseline และยืนยัน checksum, แหล่งข้อมูลและ manifest ล่าสุด
2. แปลง `notification_port.port_id` และ `transhipment_controls.port_id` ตามรายการที่อนุมัติ โดยคง PK ของ transaction, `notification_port_id`, ลำดับ, วันที่, ข้อความ snapshot และ audit เดิม; ไม่เปลี่ยน source หรือสร้าง mapping table ถาวร
3. เปิด code/view/config ที่ทดสอบแล้วเป็นชุดเดียวกันโดยไม่แทน primary connection; ปิด legacy master CRUD และตรวจว่า runtime ไม่ใช้ old ID เป็น Port ID หลัง cutover เสร็จ รวมทั้ง token/URL/queue/cache/API ค้างเก่า
4. DDL ของ MariaDB อาจ auto-commit จึงห้ามสมมติว่า view, schema change, data migration และ deploy ทั้งหมด rollback ได้ใน transaction เดียว ต้องกำหนด checkpoint และลำดับย้อนกลับแยกต่างหาก
5. เปิดใช้งานเมื่อ validation ผ่านและผู้รับผิดชอบอนุมัติ; บันทึก migration audit ใหม่โดยไม่แก้ audit เดิมและเฝ้าระวัง source unavailable, orphan, latency และ model drift

### 7.4 Validation / เกณฑ์ผ่าน

- Manifest: ทุก old ID ที่มีการใช้งานต้องได้รับการตัดสินใจและมี source ID ที่ยืนยันได้; ตรวจ 46 กลุ่มและ 3 unmatched รายรายการ ไม่มี key/ID ที่เดา ไม่มี mixed namespace หลัง cutover
- ความสัมพันธ์: จำนวน row และ transaction PK ต้องเท่าเดิม, `notification_port_id` ยังชี้ notification row เดิม, `port_order`, วันที่, raw text และ snapshots ไม่สูญหาย; NULL 8 รายการเดิมต้องอธิบายแยก ตรวจ orphan และ range โดยไม่ยอมรับข้อผิดพลาดเป็นศูนย์
- Baseline: เปรียบเทียบ 223 กลุ่ม duplicate เดิม, notifications ที่ใช้ ID กำกวม, notified-vs-actual `is_port_changed`, distinct count, port set/pair/streak และ mismatch ระดับ notification/vessel; จัดทำรายการค่าที่เปลี่ยนจาก many-to-one ให้เจ้าของข้อมูลอนุมัติ ไม่ถือว่าศูนย์ collision หมายถึงผลเท่าเดิม
- UI/API: read-only master ทั้ง route ใหม่และ legacy, selectors, DataTables, search/filter/order/paging, Thai UTF-8, expired/zero dates, inactive/cancelled, roles/permissions/CSRF, audit/notification, ID > signed int และ JS safe integer, source unavailable และ source row ถูกลบ
- View: ตรวจ SELECT ของบัญชี least privilege จริง, definer/invoker, lookup permissions, latency/EXPLAIN และ error reporting; ตรวจ source 23 จังหวัดเทียบกับ scope ที่อนุมัติ ไม่รับ silent fallback
- ML/report: feature-contract version, training/inference parity และผลโมเดลที่เกี่ยวข้องกับ `last_port_of_entry`/historical port; รักษา datasets/model/audit รุ่นเก่าเพื่อ reproduce ผลเดิม

### 7.5 Rollback ที่เสนอ

หยุดการเขียนและ jobs ก่อนย้อนกลับ; กู้ code/config/view ตาม checkpoint และกู้ค่า **ราย transaction row ID** จาก backup/manifest พร้อม timestamps/snapshots และ master เดิมตามแผนที่อนุมัติ ตรวจ counts, references, audit history, roles และ ML version ก่อนเปิดบริการ

การยุบ 94 old ID เป็น 46 source ID เป็น many-to-one: source ID เดียวไม่บอกว่าแถวเดิมอ้าง old ID ใด จึงย้อนด้วย reverse lookup อย่างเดียวไม่ได้ ต้องมี pre-image รายแถวและ migration evidence ที่เก็บปลอดภัยนอก mapping table ถาวร หากมีธุรกรรมใหม่หลัง cutover อาจไม่มี old ID ที่กำหนดได้แน่ชัด; ต้องหยุดเขียนและมีแผนบันทึก/ตัดสินธุรกรรมใหม่หรือกู้คืนแบบ point-in-time ที่ผ่านการอนุมัติก่อน มิฉะนั้น **rollback แบบไม่สูญเสียข้อมูลไม่รับประกัน**

## 8. ประเด็นที่ต้องตัดสินใจก่อนดำเนินการ

1. เจ้าของ source ยืนยันได้หรือไม่ว่า ID ระบุท่าจริงอย่างถาวร รวมกรณีต่ออายุ ยกเลิก ลบ หรือเปลี่ยนชื่อ?
2. old ID 94 รายการใน 46 กลุ่มเป็นท่าเดียวกันจริงหรือไม่ และจะอนุมัติผลกระทบต่อประวัติ/ML อย่างไร?
3. จะรักษา 3 old ID ที่ไม่มี source key และ 702/18 แถวอ้างอิงอย่างไร **โดยไม่แก้ source, ไม่คง old ID เป็น Port ID หลัง cutover และไม่สูญเสียประวัติ**?
4. จะเก็บ/แสดงชื่ออังกฤษ ผู้ประกอบการ ที่อยู่ ข้อมูลเพิ่มเติมและ audit ย้อนหลังที่ source ไม่มีอย่างไร โดยไม่สร้าง mapping table ถาวร?
5. จะเปิดข้อมูลทั้ง 23 จังหวัดหรือจำกัด scope อย่างไร และนิยาม active/expired/cancelled รวม zero expiry อย่างไร?
6. production อยู่ instance เดียวกันหรือไม่, ใครเป็น definer, grants ใดจำเป็น, source ล่มหรือถูกเปลี่ยน/ลบแล้วระบบต้องทำอย่างไร?
7. จะ version/retrain model และเก็บ artifacts/manifest/pre-image สำหรับ audit และ rollback นานเท่าใด โดยไม่ทำให้ artifact กลายเป็น mapping table ถาวร?
8. งาน PPS, ระบบภายนอก, export และข้อมูล correction ใดต้องใช้ canonical ID จริง และใครรับผิดชอบตรวจ?
