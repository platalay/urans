# Risk Rules in risk_result.php

อ้างอิงจากหน้า `public/inspector/notification/risk_result.php` โดยตรง

## 1) ภาพรวมการจัดความเสี่ยง

หน้านี้มี 3 ชั้นหลัก:

1. Rule-based engine (ตัวหลัก)
2. Prototype ML layer (ชั้นสนับสนุนการตัดสินใจ)
3. Hybrid final decision (สรุประดับสุดท้าย + action)

ค่าระดับความเสี่ยงที่ใช้คือ: LOW, MEDIUM, HIGH

## 2) ข้อมูลที่ใช้เป็น input

- Vessel DQF flags (HIGH / WARN)
- การผูกเรือกับ vessel master (`vessel_master_id`)
- จำนวน CC (`notification_cc`)
- จำนวนชนิดสัตว์น้ำ (`notification_species`)
- ผลประเมินน้ำหนักเบื้องต้น (`notification_preliminary_weight.excess_percent`)
- จำนวนท่าในแจ้งเรือ (`notification_port`)
- ประเภทกิจกรรม (`activity_type`)

## 3) Rule-based engine: กฎที่ใช้จริง

ค่าเริ่มต้น:

- `risk_level` เริ่มที่ LOW
- `risk_messages` เริ่มว่าง

### RB-DQF

- ถ้ามี DQF severity = HIGH อย่างน้อย 1 รายการ -> ตั้งเป็น HIGH ทันที
- ถ้าไม่มี HIGH แต่มี WARN อย่างน้อย 1 รายการ -> ตั้งเป็น MEDIUM

### RB-001: ไม่ผูก vessel master

- ถ้า `vessel_master_id` ว่าง -> ยกระดับเป็น MEDIUM (ยกเว้นเป็น HIGH อยู่แล้ว)

### RB-002: จำนวน CC

- ถ้า CC >= 2 -> ยกระดับเป็น MEDIUM (ยกเว้นเป็น HIGH อยู่แล้ว)

### RB-003: จำนวนชนิดสัตว์น้ำ

- ถ้า species >= 3 -> ยกระดับเป็น MEDIUM (ยกเว้นเป็น HIGH อยู่แล้ว)

### RB-004: ประเภทกิจกรรม ICE_SUPPLY

- ถ้า `activity_type == ICE_SUPPLY` -> เพิ่มข้อความเตือนเท่านั้น
- กฎนี้ "ไม่" เปลี่ยน risk_level โดยตรง

### RB-005: ไม่พบ species ในกิจกรรมที่ไม่ใช่ ICE_SUPPLY

- ถ้า species == 0 และ activity_type != ICE_SUPPLY -> ยกระดับเป็น MEDIUM (ยกเว้นเป็น HIGH อยู่แล้ว)

### RB-006: Preliminary Weight (excess_percent)

- ถ้า `excess_percent > 10` -> HIGH
- ถ้า `excess_percent > 5` และไม่ถึง 10 -> MEDIUM (ยกเว้นเป็น HIGH อยู่แล้ว)
- ถ้า `excess_percent <= 5` -> ไม่ยกระดับจากกฎนี้

### RB-007 / RB-008: จำนวนท่า

- ถ้า total_ports >= 3 -> MEDIUM (ยกเว้นเป็น HIGH อยู่แล้ว)
- ถ้า total_ports == 0 -> MEDIUM (ยกเว้นเป็น HIGH อยู่แล้ว)

### Default

- ถ้าไม่เข้าเงื่อนไขเสี่ยงใดเลย จะเก็บข้อความ `no_initial_rule_risk`
- ระดับยังคง LOW

## 4) ลำดับความแรงของกฎ (ผลเชิงพฤติกรรม)

- HIGH มีลำดับความสำคัญสูงสุด และจะไม่ถูกลดด้วยกฎ MEDIUM
- กฎ MEDIUM หลายข้อทำงานแบบ "ยกระดับถ้ายังไม่ HIGH"
- จึงเป็น monotonic escalation: LOW -> MEDIUM -> HIGH (ไม่ลดระดับระหว่างประเมิน)

## 5) Prototype ML layer (ชั้นสนับสนุน)

หน้านี้มี ML แบบ prototype โดยคำนวณ `ml_score` จาก features จริง + random jitter เล็กน้อย (`mt_rand(-4,4)`) แล้วแปลงเป็น `ml_risk_level` และ probability

ตัวอย่างน้ำหนักคะแนนที่บวกเข้า `ml_score`:

- DQF HIGH: +38
- DQF WARN: +18
- ไม่มี vessel_master_id: +14
- CC >= 2: +10
- species >= 3: +9
- species == 0 และไม่ใช่ ICE_SUPPLY: +12
- excess_percent > 10: +30
- excess_percent > 5: +15
- excess_percent > 0: +4
- ports >= 3: +10
- ports == 0: +8
- activity ICE_SUPPLY: -5

หมายเหตุ:

- มีการ seed จากข้อมูล notification เพื่อให้ผลคงที่ในเคสเดิมมากขึ้น
- โค้ดระบุชัดว่าเป็น prototype/simulation layer เพื่อการสาธิต

## 6) Hybrid Final Decision (ผลสุดท้ายที่หน้าแสดง)

กติกาสรุปสุดท้าย:

1. ถ้า rule-based เป็น HIGH -> final = HIGH, action = Full Inspection
2. ถ้าไม่เข้าข้อ 1 และ (rule-based เป็น MEDIUM หรือ ML เป็น MEDIUM/HIGH)
   - ถ้า ML เป็น HIGH -> final = HIGH, action = Full Inspection
   - มิฉะนั้น -> final = MEDIUM, action = Enhanced Inspection
3. กรณีอื่นทั้งหมด -> final = LOW, action = Normal Inspection

สรุปสั้น:

- Rule-based HIGH ล็อกผล HIGH
- ในเคสไม่ HIGH, ML มีสิทธิ์ช่วยดันผลขึ้นได้
- Recommended action ผูกกับ final_decision โดยตรง

## 7) Decision Table แบบย่อ

| เงื่อนไขหลัก | ผลระดับ |
|---|---|
| DQF HIGH > 0 | HIGH |
| excess_percent > 10 | HIGH |
| DQF WARN > 0 (และไม่มี HIGH) | MEDIUM |
| ไม่มี vessel_master_id | MEDIUM (ถ้ายังไม่ HIGH) |
| CC >= 2 | MEDIUM (ถ้ายังไม่ HIGH) |
| species >= 3 | MEDIUM (ถ้ายังไม่ HIGH) |
| species = 0 และไม่ใช่ ICE_SUPPLY | MEDIUM (ถ้ายังไม่ HIGH) |
| ports >= 3 หรือ ports = 0 | MEDIUM (ถ้ายังไม่ HIGH) |
| ไม่เข้าเงื่อนไขใดเลย | LOW |

## 8) หมายเหตุสำคัญเชิงระบบ

- RB-004 (ICE_SUPPLY) เป็น informative rule: เพิ่มเหตุผล แต่ไม่เปลี่ยนระดับเอง
- การดึงผู้ประกอบการ/ผู้ประเมินใน preliminary weight ปัจจุบันใช้ bridge tables และ GROUP_CONCAT เพื่อรวมชื่อหลายคนใน 1 ระเบียน
- หน้า risk_result แสดงทั้ง Rule-based result, ML prediction และ Final decision โดย Final decision คือค่าที่ใช้ตัดสินใจปฏิบัติการ
