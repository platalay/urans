# รายงานวิเคราะห์สาเหตุ `transhipment_controls.notification_port_id`

วันที่ตรวจสอบ: 23 พฤศจิกายน 2026  
ขอบเขต: ฐานข้อมูล local development `urans` (MariaDB 10.4.32) และ source code/Git history ที่อยู่ใน workspace นี้เท่านั้น  
วิธีตรวจฐานข้อมูล: เริ่ม transaction แบบ `READ ONLY` และใช้ `SELECT`/metadata queries เท่านั้น

## 1. สรุปผล

พบความผิดปกติครบทั้ง 248 แถว และมีหลักฐานหนักแน่นว่าความผิดพลาดมาจาก **การนำเข้าข้อมูล legacy แบบ batch** ไม่ใช่เส้นทางบันทึกปัจจุบัน:

- ทั้ง 248 แถวมี `source_type='LEGACY'`, `notification_port_id = port_id`, และ `created_at` อยู่ระหว่าง `2026-07-31 19:18:16` ถึง `19:18:21` (+07:00); `created_by` และ `created_ip` เป็น `NULL` ทุกแถว
- `notification_port_id` ทุกค่าชี้ไปยัง `notification_port.id` ที่มีอยู่จริง แต่ทั้ง 248 แถวชี้ไปยังแถวของ **คนละ `notification_id`** กับ control
- ใน Git history พบเส้นทาง `store.php` ปัจจุบันครั้งแรกใน commit `3c59ad6` เวลา `2026-07-31 19:37:46 +07:00` ซึ่งเกิดหลังเวลาสร้าง batch ในฐานข้อมูล และกำหนด `source_type='NOTIFICATION'`; โค้ดตรวจว่าแถว `notification_port` อยู่ในใบแจ้งเดียวกันก่อน INSERT
- ไม่พบไฟล์/คำสั่ง migration หรือ import ที่บันทึกใน Git ซึ่งใช้สร้าง 248 แถว จึงพิสูจน์ได้ว่าเป็นชุด legacy ที่มีการผูก ID ผิด namespace แต่ **ยังระบุบรรทัดของ migration ที่คัดลอก `port_id` ไปยัง `notification_port_id` ไม่ได้** ข้อสรุปที่แม่นยำคือ legacy batch เป็นแหล่งกำเนิดที่มีหลักฐานสนับสนุนมากที่สุด ส่วนคำสั่งต้นเหตุที่แน่นอนยังต้องหา migration artifact/log ต้นฉบับ

การจับคู่ย้อนหลังด้วย `notification_id` เดียวกันและ `port_id` เดียวกันพบผู้สมัครเพียงแถวเดียว 228 controls; อีก 20 controls มีผู้สมัครซ้ำ 2–3 แถวและยังชี้ `notification_port.id` ที่ถูกต้องแบบเฉพาะเจาะจงไม่ได้ ไม่มีรายการที่ไม่พบผู้สมัครภายใต้เงื่อนไขดังกล่าว การจับคู่ 228 รายการเป็นการกู้คืนจากข้อมูลปัจจุบัน ไม่ใช่หลักฐานจาก FK เดิมหรือบันทึกการนำเข้า และยังต้องให้เจ้าของข้อมูลอนุมัติก่อนแก้ไข

**ไม่มีการแก้ไขฐานข้อมูล, source code, schema หรือความสัมพันธ์ใด ๆ ในงานนี้**

## 2. Schema, ความหมาย ID และข้อบังคับ

ตรวจ metadata ของ `notifications`, `notification_port` และ `transhipment_controls`:

| ตาราง/คอลัมน์ | โครงสร้างที่พบ | ความหมายจากโค้ด |
|---|---|---|
| `notifications.id` | `int(11)` signed, PRIMARY KEY | ID ใบแจ้ง |
| `notification_port.id` | `bigint unsigned`, PRIMARY KEY | ID ของแถวท่าที่แจ้ง |
| `notification_port.notification_id` | `bigint unsigned`, ไม่มี index เพิ่ม | ใบแจ้งเจ้าของแถวท่า |
| `notification_port.port_id` | `bigint unsigned` nullable, ไม่มี index เพิ่ม | Port ID ของท่าที่แจ้ง |
| `transhipment_controls.id` | `int(11)` signed, PRIMARY KEY | ID รายการควบคุม |
| `transhipment_controls.notification_id` | `int(11)` signed, ไม่มี index เพิ่ม | ID ใบแจ้งของรายการควบคุม |
| `transhipment_controls.notification_port_id` | `int(11)` signed nullable, ไม่มี index เพิ่ม | ต้องอ้าง `notification_port.id` ไม่ใช่ Port ID |
| `transhipment_controls.port_id` | `int(11)` signed nullable, ไม่มี index เพิ่ม | Port ID ของท่าที่เกิดการควบคุมจริง |
| `port_name_snapshot`, `port_raw_text`, `is_port_changed` | `varchar(255)`, `varchar(500)`, `tinyint(1)` ตามลำดับ | snapshot/ข้อความดิบ/flag ประกอบรายการ ไม่ใช่ FK |

ทั้งสามตารางมีเฉพาะ PRIMARY index ใน metadata ที่ตรวจ และไม่พบ Foreign Key ที่ประกาศระหว่างตารางเหล่านี้ รวมถึงไม่มี FK จาก `transhipment_controls.notification_port_id` ไป `notification_port.id` หรือจาก `notification_id` ไป `notifications.id` ดังนั้นฐานข้อมูลไม่บังคับว่าแถวที่เชื่อมกันต้องเป็นใบแจ้งเดียวกัน

การเพิ่ม FK แบบคอลัมน์เดียวจาก `notification_port_id` ไป `notification_port.id` เพียงอย่างเดียวไม่แก้ความผิดปกตินี้: ค่าเสียทั้ง 248 ค่ายังชี้ `id` ที่มีอยู่ จึงอาจผ่านการตรวจ existence ทั้งที่เป็นคนละใบแจ้ง อีกทั้งชนิดคอลัมน์ปัจจุบันต่างกัน (`int` signed กับ `bigint unsigned`) ต้องออกแบบและทดสอบแยกต่างหาก ห้ามเพิ่ม constraint ในขั้นตอนนี้

## 3. Source code และ Git history

### 3.1 เส้นทางบันทึกปัจจุบัน

- ฟอร์มสร้างรายการนำ `np.id` มาใส่ hidden field `notification_port_id` ([create.php](public/transhipment_controls/create.php#L112), [create.php](public/transhipment_controls/create.php#L315))
- `store.php` รับ `notification_port_id` กับ `port_id` แยกตัวแปร ([store.php](public/transhipment_controls/store.php#L146)) และค้นแถวด้วยทั้ง `np.id` และ `np.notification_id = :notification_id`; ถ้าไม่ใช่แถวของใบแจ้งนั้นจะไม่ผ่าน validation ([store.php](public/transhipment_controls/store.php#L184))
- INSERT แยกคอลัมน์ `notification_port_id` และ `port_id` ([store.php](public/transhipment_controls/store.php#L378)); ตอน bind ก็ส่งค่าจากคนละตัวแปร ([store.php](public/transhipment_controls/store.php#L488)) และกำหนด `source_type='NOTIFICATION'` ([store.php](public/transhipment_controls/store.php#L419))
- `update.php` โหลดแถว `notification_port` ด้วย ID ปัจจุบันและคำนวณ `is_port_changed` เทียบกับ `np.port_id` ([update.php](public/transhipment_controls/update.php#L76), [update.php](public/transhipment_controls/update.php#L232)) แต่ UPDATE ไม่ได้เปลี่ยน `notification_port_id` ([update.php](public/transhipment_controls/update.php#L262))
- ค้น source ที่อยู่ใน workspace ไม่พบ INSERT/UPDATE ของ `transhipment_controls` เพิ่มเติมนอกเหนือจาก `store.php` และ `update.php`; ไม่พบไฟล์ migration/import สำหรับ 248 แถว

ดังนั้นโค้ด `store.php` ปัจจุบันไม่ควรสร้าง cross-notification link แบบที่พบ และ `update.php` ปัจจุบันไม่ใช่จุดที่เปลี่ยนค่า `notification_port_id` ได้ อย่างไรก็ตาม `update.php` ใช้ลิงก์เดิมที่ผิดเพื่อคำนวณ flag และ snapshot หากมีผู้บันทึกแก้ control ที่ผิดในอนาคต อาจเขียนค่าเหล่านั้นทับโดยอาศัยแถว notification ผิดใบ

### 3.2 หลักฐาน provenance และขอบเขตการพิสูจน์

| หลักฐาน | ผลตรวจ |
|---|---|
| `source_type` ของ controls | `LEGACY` จำนวน 248/248 |
| เวลาสร้าง | ทั้ง 248 แถวอยู่ในช่วง 5 วินาที `2026-07-31 19:18:16–19:18:21 +07:00` |
| ผู้สร้าง/IP | `created_by` และ `created_ip` เป็น `NULL` จำนวน 248/248 |
| Audit | พบ `audit_logs` ที่อ้าง `target_table='transhipment_controls'` และ record IDs ในชุดนี้เพียง 2 รายการ |
| Trigger | ไม่พบ trigger บน `transhipment_controls` หรือ `notification_port` |
| Git | writer ที่ตรวจพบเริ่มปรากฏใน commit `3c59ad6` (`Complete transhipment control workflow and legacy migration`) เวลา `2026-07-31 19:37:46 +07:00`; ไม่พบ importer/migration code ที่อธิบาย INSERT ชุด 19:18 |

**ข้อสรุปที่พิสูจน์ได้:** ทั้ง 248 แถวเกิดจากกระบวนการที่ระบุเป็น `LEGACY` และถูกสร้างแบบ batch; ลิงก์ผิดเป็นการปะปน namespace ระหว่าง ID ท่า (`port_id`) กับ ID แถวท่าแจ้ง (`notification_port_id`) ในผลลัพธ์ที่นำเข้า  
**ข้อสรุปที่ยังพิสูจน์ไม่ได้:** ไม่พบ SQL/โค้ดต้นฉบับหรือ migration log ที่ยืนยันว่าคำสั่งใดกำหนด `notification_port_id = port_id`; จึงไม่ระบุผู้กระทำหรือจุดในโปรแกรมเฉพาะเจาะจง และไม่ตัดความเป็นไปได้ของการแปลง/โหลดข้อมูลด้วยเครื่องมือภายนอก

## 4. ผลตรวจ 248 แถว

| การตรวจ | ผล |
|---|---:|
| จำนวน controls | 248 |
| `notification_port_id = port_id` | 248 |
| ค่า `notification_port_id` มีแถว `notification_port.id` รองรับ | 248 |
| แถวที่ join แล้ว `notification_port.notification_id <> transhipment_controls.notification_id` | 248 |
| orphan ที่ไม่มี `notification_port.id` ดังกล่าว | 0 |
| `notification_id` ของ control ไม่ซ้ำกันในชุดนี้ | 248 |
| `is_port_changed = 0` / `= 1` | 248 / 0 |
| `port_name_snapshot` และ `port_raw_text` ไม่ว่าง | 248 / 248 |
| snapshot ตรงกับชื่อปัจจุบันของ `ref_port` ที่ `tc.port_id` | 248 |
| แถวผิดที่ `notification_port.port_id` ของ ID ที่ join ผิดยังเท่ากับ actual `tc.port_id` | 26 |
| แถวผิดที่ `notification_port.port_id` ของ ID ที่ joinผิดไม่เท่ากับ actual `tc.port_id` | 222 |
| จำนวนชื่อ snapshot / ค่า raw text ที่แตกต่างกัน | 26 / 91 |

ความหมาย: การที่ ID มีแถวปลายทางให้ join ไม่ได้ทำให้ความสัมพันธ์ถูกต้อง เพราะทุก ID ที่ join ได้เป็นของใบแจ้งอื่น ใน 222 แถวชื่อท่าจากแถว join ผิดยิ่งไม่ตรงกับ actual ID ขณะที่ snapshot ทั้งหมดตรงกับ actual ID ปัจจุบัน ข้อความ `port_raw_text` เป็นข้อมูลประกอบซึ่งมีหลายรูปแบบและไม่ใช่ key สำหรับเลือก `notification_port.id`; flag `is_port_changed=0` ทุกแถวก็ไม่อาจยืนยันความสัมพันธ์เดิมได้เมื่อ source type และ FK ผิดพร้อมกัน

### 4.1 การจัดกลุ่ม candidate ภายในใบแจ้งเดียวกัน

คัด candidate โดยใช้ `notification_port.notification_id = transhipment_controls.notification_id` และ `notification_port.port_id = transhipment_controls.port_id` (ใช้ร่วมกับ `is_port_changed=0` และ snapshot ที่ตรงกับ actual):

| จำนวน candidate ที่เหลือ | จำนวน controls | ความหมาย |
|---|---:|---|
| หนึ่งแถว | 228 | ระบุ candidate ได้แถวเดียวจากข้อมูลปัจจุบัน; เป็นการกู้คืนที่มีหลักฐานสนับสนุนสูง แต่ไม่ใช่หลักฐานการจับคู่เดิมจาก migration |
| มากกว่าหนึ่งแถว | 20 | ยังแยก `notification_port.id` ที่ถูกต้องไม่ได้ |
| ไม่พบ | 0 | ไม่พบกรณีนี้ใน snapshot ที่ตรวจ |

ใน 248 controls มี 165 รายการที่ใบแจ้งมีแถวท่าแจ้งหนึ่งแถว และ 83 รายการที่ใบแจ้งมีแถวท่ามากกว่าหนึ่งแถว ใน 83 รายการหลัง 63 มี candidate ที่ `port_id` ตรงเพียงหนึ่งแถว ส่วน 20 มี candidate `port_id` ซ้ำ การดู `control_date`, `arrival_date` และ `unloading_date` ไม่แยก 20 กรณีนี้ได้ เพราะ candidate ซ้ำมีวันตรงกันด้วย และ control ไม่มี `port_order` ที่ผูกกับแถวใดแถวหนึ่ง

#### Candidate เดียวที่กู้คืนได้จากข้อมูลปัจจุบัน

รูปแบบในตาราง: `transhipment_controls.id = candidate notification_port.id` (228 คู่)

```text
1=168 | 2=190 | 3=198 | 4=295
5=296 | 6=303 | 7=325 | 8=329
9=335 | 10=338 | 11=510 | 12=587
13=590 | 14=707 | 15=909 | 17=935
19=1004 | 20=1013 | 21=1203 | 22=1205
23=1292 | 24=1299 | 25=1470 | 26=1476
27=1561 | 28=1692 | 29=1723 | 30=1785
31=1913 | 32=2015 | 33=2027 | 34=2064
35=2604 | 36=2810 | 37=2818 | 38=2819
39=2877 | 40=2881 | 41=2934 | 42=2939
43=2945 | 44=2989 | 45=3008 | 46=3012
47=3024 | 48=3040 | 51=3442 | 52=3490
53=3496 | 54=3544 | 55=3545 | 56=3559
57=3561 | 58=3576 | 59=3626 | 60=3631
62=3673 | 63=3690 | 65=3694 | 66=3700
67=3713 | 68=3722 | 69=3723 | 70=3772
71=3798 | 72=3805 | 73=3814 | 74=3816
75=3826 | 76=3869 | 77=3871 | 78=3880
79=3892 | 80=3960 | 81=3976 | 82=3989
83=4008 | 84=4063 | 85=4071 | 86=4073
87=4082 | 88=4117 | 89=4125 | 90=4137
91=4175 | 92=4213 | 93=4221 | 94=4237
95=4238 | 96=4266 | 97=4334 | 98=4335
99=4378 | 100=4397 | 101=4400 | 102=4440
103=4442 | 104=4461 | 105=4480 | 106=4485
107=4503 | 108=4516 | 109=4669 | 110=4685
111=4715 | 112=4725 | 113=4745 | 114=4771
115=4844 | 116=4912 | 117=5230 | 118=5333
121=5458 | 122=5491 | 123=5583 | 124=5606
125=5621 | 126=5748 | 127=5749 | 128=5816
129=5962 | 130=5964 | 131=5988 | 132=5993
133=6061 | 134=6078 | 135=6146 | 136=6187
137=6361 | 138=6367 | 139=6371 | 140=6427
141=6515 | 143=6537 | 144=6538 | 145=6548
146=6594 | 147=6780 | 148=6781 | 149=6782
151=6812 | 152=6836 | 153=6837 | 154=6910
156=6930 | 158=6973 | 159=7142 | 160=7372
162=7500 | 163=7504 | 164=7505 | 165=7506
166=7508 | 167=7573 | 168=8701 | 169=8715
170=8722 | 172=8733 | 176=8990 | 177=9078
178=9203 | 179=9208 | 183=9330 | 184=9332
185=9346 | 186=9349 | 187=9351 | 188=9355
189=9356 | 190=9590 | 191=9594 | 192=9713
193=9719 | 194=9864 | 195=9886 | 196=9915
197=9927 | 198=9942 | 199=9959 | 200=10020
201=10053 | 202=10055 | 203=10056 | 204=10059
205=10061 | 206=10075 | 207=10079 | 208=10268
209=10275 | 210=10280 | 211=10325 | 212=10326
213=10328 | 214=10333 | 215=10339 | 216=10344
217=10346 | 218=10347 | 219=10362 | 220=10377
221=10403 | 222=10428 | 223=10432 | 224=10434
225=10440 | 226=10455 | 227=10458 | 228=10467
229=10551 | 230=10555 | 231=10573 | 232=10596
233=10597 | 234=10598 | 235=10609 | 236=10610
237=10633 | 238=10638 | 239=10649 | 240=10662
241=10667 | 242=10700 | 243=10701 | 244=10711
245=10713 | 246=10757 | 247=10816 | 248=10832
```

#### ยังระบุ candidate เดียวไม่ได้

ทุก ID ในคอลัมน์ซ้ายมี candidate หลายแถวในใบแจ้งเดียวกัน โดยยังไม่เลือกแถวใด:

| Control ID | Candidate `notification_port.id` |
|---:|---|
| 16 | 912, 913 |
| 18 | 974, 975 |
| 49 | 3204, 3205 |
| 50 | 3420, 3421 |
| 61 | 3633, 3634 |
| 64 | 3691, 3692 |
| 119 | 5409, 5410 |
| 120 | 5449, 5450 |
| 142 | 6516, 6517 |
| 150 | 6809, 6811 |
| 155 | 6918, 6920 |
| 157 | 6968, 6969, 6970 |
| 161 | 7399, 7400 |
| 171 | 8724, 8725 |
| 173 | 8734, 8735 |
| 174 | 8894, 8895 |
| 175 | 8988, 8989 |
| 180 | 9231, 9232 |
| 181 | 9293, 9294 |
| 182 | 9322, 9323 |

### 4.2 `port_name_snapshot`, `port_raw_text`, `is_port_changed`

- `port_name_snapshot` ตรงกับชื่อปัจจุบันของ actual `tc.port_id` ทั้ง 248 แถว จึงสนับสนุนว่า `tc.port_id` เป็นข้อมูลท่าจริงที่ถูกบันทึกไว้ แต่ไม่ยืนยันว่าค่า snapshot ไม่เคยถูกเปลี่ยนหรือว่าลิงก์แจ้งเดิมคือ candidate ใด
- `port_raw_text` มีข้อมูลครบ 248 แถว แต่มี 91 รูปแบบที่แตกต่างกัน รวมข้อความสะกดต่างและข้อความหลายชื่อ; ไม่ควรใช้ string matching อัตโนมัติเลือก `notification_port.id`
- `is_port_changed=0` ทุกแถว แต่ 222 แถวที่แถว `notification_port` ซึ่ง join ผิดมี `port_id` ไม่ตรงกับ actual `tc.port_id` จึงไม่ควรใช้ flag นี้เป็นหลักฐานเดี่ยว โดยเฉพาะเมื่อข้อมูลมาจาก legacy batch และไม่มี source artifact

## 5. ผลกระทบต่อระบบ

### ประวัติใบแจ้งและหน้าจอ

- รายการควบคุมยังผูกกับใบแจ้งตาม `transhipment_controls.notification_id`; หน้า notification โหลด controls ด้วยค่านี้และแสดง actual port จาก `tc.port_id` ([notification/view.php](public/inspector/notification/view.php#L145)) ดังนั้นการนับ/แสดงรายการควบคุมภายใต้ใบแจ้งโดยตรงไม่ได้เปลี่ยนจาก `notification_port_id` อย่างเดียว
- หน้ารายการ/รายละเอียด/แก้ไข control join แถวแจ้งท่าด้วย `np.id = tc.notification_port_id` โดยไม่มีเงื่อนไขว่า `np.notification_id = tc.notification_id`; จึงใช้แถวแจ้งท่าจากคนละใบแจ้งครบ 248 แถว ใน 222 แถว `port_id` ของแถวที่ join ผิดไม่ตรง actual port ส่วนอีก 26 แถวอาจแสดงชื่อท่าที่ตรงกันโดยบังเอิญ แต่ลำดับ/บริบทใบแจ้งยังผิด ([index.php](public/transhipment_controls/index.php#L89), [view.php](public/transhipment_controls/view.php#L33), [edit.php](public/transhipment_controls/edit.php#L32))
- การแก้ control ปัจจุบันอาจคำนวณ `is_port_changed` และ `port_name_snapshot` จากแถวแจ้งท่าผิด จึงควรงดแก้ไขรายการเหล่านี้จนกว่าจะอนุมัติแนวทาง reconciliation

### Risk, analytics และรายงาน

- Feature สำหรับ historical port compliance เปรียบเทียบ `notification_port` กับ `transhipment_controls` ด้วย `notification_id` และ `port_id`; ไม่ใช้ `tc.notification_port_id` โดยตรง ([HistoricalVesselFeatureService.php](private/classes/HistoricalVesselFeatureService.php#L396), [matching query](private/classes/HistoricalVesselFeatureService.php#L828)) ส่วน feature builder ใช้ actual `tc.port_id` แยกจาก notified `np.port_id` ([NotificationFeatureBuilder.php](private/classes/NotificationFeatureBuilder.php#L520))
- ดังนั้นความผิดพลาดของ FK-like column นี้เพียงอย่างเดียวไม่มีหลักฐานว่าทำให้ risk feature เหล่านี้เปลี่ยน แต่ flag ที่แสดงในหน้า control และชื่อท่าที่ใช้ในรายงาน control อาจทำให้เจ้าหน้าที่ตีความผิด; ไม่อาจยืนยันความถูกต้องของ `tc.port_id` หรือการนำเข้าฟิลด์อื่นจากการตรวจครั้งนี้
- สถิติที่นับ controls ด้วย `notification_id` ยังอ้างอิงใบแจ้งได้ แต่รายงานที่ join `notification_port` ด้วย `notification_port_id` จะได้ชื่อท่า/ลำดับผิด

### Port Migration ไป `pipo_port.id`

- `notification_port_id` เป็น ID แถวแจ้งท่า ไม่ใช่ Port ID และต้องไม่ถูกแทนค่าด้วย mapping `ref_port.id → pipo_port.id`
- การย้าย Port ID ต้องพิจารณา `notification_port.port_id` และ `transhipment_controls.port_id` แยกกัน โดยคง `transhipment_controls.id`, `notification_port.id`, `notification_id`, ข้อความ snapshot/raw และประวัติไว้
- ก่อน migration ต้องจัดการ mapping 20 controls ที่กำกวม หรือบันทึก unresolved อย่างชัดเจน; mapping แบบ unique 228 รายการควรผ่านการอนุมัติจากเจ้าของข้อมูล และทดสอบ join แบบ same-notification ใหม่ก่อน cutover
- แผน migration เดิมก็ระบุให้คง `notification_port_id` และแยกมันจาก Port ID ([PORT_MIGRATION_IMPACT_ANALYSIS.md](PORT_MIGRATION_IMPACT_ANALYSIS.md#L40), [แผน cutover](PORT_MIGRATION_IMPACT_ANALYSIS.md#L173), [validation](PORT_MIGRATION_IMPACT_ANALYSIS.md#L181))

## 6. แนวทางแก้ไขที่ปลอดภัย (ยังไม่ดำเนินการ)

1. ขอ migration/import script, command history, backup หรือ deployment artifact ของวันที่ 31 กรกฎาคม 2026; ตรวจว่ามีการคัดลอก `port_id` เข้า `notification_port_id` จริงหรือมี conversion ขั้นกลางอื่น
2. เก็บสำเนา read-only ของ 248 แถวพร้อม primary key, ค่าเดิมทุกคอลัมน์, timestamp และ checksum ก่อนพิจารณาแก้ พร้อมคงหลักฐานต้นทางไว้ตามนโยบาย retention
3. ให้เจ้าของข้อมูลทบทวน 228 unique-candidate pairs; สำหรับ 20 ambiguous controls ขอหลักฐานจาก legacy source/ลำดับแถว/เอกสารประกอบ ห้ามเลือกจากชื่อหรือ ID ที่ใกล้กันโดยอัตโนมัติ
4. หลังได้รับอนุมัติเท่านั้น จัดทำ change manifest ที่ระบุค่าเดิมและค่าใหม่ต่อ control; เปลี่ยนเฉพาะ `notification_port_id` ที่พิสูจน์ได้ และเก็บ before/after audit ที่ตรวจสอบย้อนหลังได้ ห้ามแก้ `port_id`, `notification_id`, control IDs, snapshot, raw text หรือ flag เพื่อทำให้ join ดูถูกต้องโดยไม่มีหลักฐานแยก
5. ตรวจซ้ำหลังแก้ด้วยเงื่อนไข `tc.notification_id = np.notification_id`; ทดสอบหน้าประวัติ/รายละเอียด/แก้ไข, feature และรายงาน รวมทั้งเงื่อนไข constraint ที่อาจพิจารณาในอนาคต โดยไม่ถือว่า FK แบบ existence อย่างเดียวเพียงพอ
6. ทำ Port Migration เป็นงานแยก โดยใช้ mapping ที่อนุมัติสำหรับ `port_id` เท่านั้น และรักษาความสัมพันธ์ของ `notification_port_id` หลัง reconciliation

## 7. ข้อจำกัดของการตรวจ

- เป็นข้อมูล local development snapshot ไม่ใช่ production และไม่ใช่ snapshot transaction แบบข้ามระบบ
- ไม่มี source code หรือ log ของ legacy import ที่สร้างแถวชุดนี้ใน repository/Git history ที่ตรวจได้
- รายการ candidate อาศัยค่า `notification_id`, `port_id`, snapshot และ flag ในฐานข้อมูลปัจจุบัน; ไม่ใช่เอกสารยืนยันความสัมพันธ์ ณ เวลาทำธุรกรรม
- ไม่มีการ INSERT, UPDATE, DELETE, ALTER, migration, sync หรือแก้ source code; รอการอนุมัติก่อนดำเนินการทุกกรณี
