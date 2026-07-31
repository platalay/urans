แนวคิดโมดูลใหม่ : Vessel Enforcement Records (Risk Events)

วัตถุประสงค์
โมดูลนี้ใช้เก็บ "เหตุการณ์ความเสี่ยง" (Risk Events) ของเรือ ซึ่งเป็นข้อมูลสำคัญในการประเมินความเสี่ยงของเรือในระยะยาว ไม่ใช่ข้อมูลของ Notification เนื่องจากเหตุการณ์หลายประเภทอาจเกิดขึ้นก่อน ระหว่าง หรือหลัง Notification หรืออาจไม่มี Notification ในระบบเลย

หลักการออกแบบ
- ผูกข้อมูลกับ vessel_master โดยตรง
- 1 Vessel สามารถมีหลาย Enforcement Records
- ไม่ผูกกับ Notification
- เป็นประวัติถาวรของเรือ (Vessel History)
- รองรับการนำไปใช้ใน Risk Assessment และ Dashboard ในอนาคต

โครงสร้างหลัก

1. vessel_enforcement_records

id
vessel_id
record_type_id
event_date

country_id
port_id

reference_no
title
description
remark

user_id          // เจ้าของข้อมูล (Owner)

created_at
updated_at

หมายเหตุ
- user_id คือเจ้าของข้อมูล ใช้กำหนดสิทธิ์การแก้ไข
- created_at / updated_at ใช้สำหรับ Audit
- ไม่ต้องเพิ่ม FK / INDEX ตามแนวทางของโครงการ

2. ref_record_type

id
code
name_th
name_en
display_order
is_active

เริ่มต้นอาจมีข้อมูล เช่น

PORT_ENTRY_DENIAL
CASE
WARNING
DETENTION
BLACKLIST

อนาคตสามารถเพิ่มประเภทเหตุการณ์ใหม่ได้โดยไม่ต้องแก้ไขโค้ด

สิทธิ์การใช้งาน

บันทึกข้อมูลได้
- Super User
- Admin
- Inspector
- Liaison

แก้ไขข้อมูลได้
- เจ้าของข้อมูล (user_id)
- Admin
- Super User

ลบข้อมูล
- Admin
- Super User
(หรือใช้ Soft Delete หากภายหลังต้องการเก็บประวัติ)

แนวคิดด้าน Risk

Enforcement Record ถือเป็น Risk Event ของเรือ

ตัวอย่างเหตุการณ์
- ถูกปฏิเสธการเข้าเทียบท่า
- มีผลคดี
- ถูกกักเรือ
- ได้รับหนังสือเตือน
- ถูกขึ้นบัญชีเฝ้าระวัง

Risk Engine สามารถนำข้อมูลเหล่านี้ไปใช้ได้ในอนาคต เช่น

- เคยถูกปฏิเสธการเข้าเทียบท่า
- จำนวนคดีภายใน 12 เดือน
- จำนวน Warning
- เหตุการณ์ล่าสุดของเรือ
- แนวโน้มความเสี่ยงของเรือ

การแสดงผล

เพิ่มเมนูใหม่

Vessel Enforcement Records

ภายในหน้า Vessel Detail แสดง Timeline ประวัติของเรือ เช่น

2025-03-12
PORT_ENTRY_DENIAL
Indonesia

2025-08-18
CASE
Thailand

2026-01-05
WARNING
Malaysia

สรุป

โมดูลนี้ไม่ใช่ข้อมูลประกอบ Notification แต่เป็น "ประวัติความเสี่ยงของเรือ (Vessel Risk History)" ซึ่งเป็นองค์ประกอบสำคัญของ Unified Risk Assessment System (URANS) และเป็นฐานข้อมูลที่สามารถนำไปใช้สร้างกฎ Risk Rule, Dashboard และการวิเคราะห์เชิงสถิติได้ในอนาคต