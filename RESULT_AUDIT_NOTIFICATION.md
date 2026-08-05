# RESULT_AUDIT_NOTIFICATION

## ขอบเขตการตรวจ
- อ้างอิงเอกสาร: [docs/AUDIT_LOG.md](docs/AUDIT_LOG.md), [docs/NOTIFICATION_ENGINE.md](docs/NOTIFICATION_ENGINE.md)
- ตรวจเทียบกับโค้ดจริงในส่วน Audit, Notification Engine, Notification UI flow และจุดเขียนข้อมูลหลักในระบบ
- เน้นหาช่องว่างที่มีผลต่อความถูกต้อง, ความปลอดภัย, และความครบถ้วนของร่องรอยการทำงาน

## สรุปภาพรวม
- สถาปัตยกรรมหลักของ Notification Engine และ Audit มีอยู่จริงและใช้งานได้ในหลายโมดูล
- แต่ยังมีช่องว่างสำคัญเรื่องความสม่ำเสมอของ Audit coverage, ความสอดคล้อง Session pattern, และ API contract ของ topbar notification
- เอกสารบางส่วนไม่ตรงกับสถานะปัจจุบันของโค้ด จึงควรอัปเดตเอกสารควบคู่การแก้โค้ด

## Findings (เรียงตามความรุนแรง)

### Critical
1. Topbar Mark-as-read ใช้พารามิเตอร์ไม่ตรงกับ endpoint และไม่ส่ง CSRF ทำให้คลิกแจ้งเตือนอาจ mark read ไม่ได้
- Frontend ส่ง key เป็น id: [public/assets/js/notifications.js](public/assets/js/notifications.js#L90)
- Endpoint ต้องการ key เป็น system_notification_id และตรวจ CSRF: [public/notifications/mark_read.php](public/notifications/mark_read.php#L14), [public/notifications/mark_read.php](public/notifications/mark_read.php#L23)
- หน้า shared script ยังไม่ประกาศ token สำหรับ JS topbar: [private/shared/footer_script.php](private/shared/footer_script.php#L15)

2. บางจุดเขียนข้อมูลธุรกิจแต่ไม่มี Audit trail
- แก้ไขเรือ: [public/vessel/edit.php](public/vessel/edit.php#L74)
- ลบ/soft-delete เรือ: [public/vessel/delete.php](public/vessel/delete.php#L37)
- เพิ่ม/แก้ไข/ลบท่าเรือ: [public/port/add.php](public/port/add.php#L49), [public/port/edit.php](public/port/edit.php#L52), [public/port/delete.php](public/port/delete.php#L45)
- preliminary weight add/edit/delete ยังไม่พบการเรียก audit log

### High
3. Notification port module มี TODO ว่าต้องเพิ่ม Audit และ Dispatch แต่ยังไม่ทำ
- พบ TODO ชัดเจน: [public/inspector/notification_port/edit.php](public/inspector/notification_port/edit.php#L192)
- add/delete ของโมดูลเดียวกันยังไม่พบ audit log

4. Session access pattern ไม่สอดคล้องกับเอกสาร Notification Engine
- เอกสารระบุให้ใช้ Session object: [docs/NOTIFICATION_ENGINE.md](docs/NOTIFICATION_ENGINE.md)
- แต่มีการอ่าน session ตรงหลายจุด เช่น
  - [private/classes/Audit.php](private/classes/Audit.php#L12)
  - [private/helpers/audit_helper.php](private/helpers/audit_helper.php#L11)
  - [public/logout.php](public/logout.php#L5)
  - [public/notifications/datatable.php](public/notifications/datatable.php#L66)
  - [public/pps_vessel_mapping/edit.php](public/pps_vessel_mapping/edit.php#L94)

5. Endpoint JSON บางจุดพึ่งพา require_login ที่ redirect HTML เมื่อ session หมดอายุ
- [public/notifications/fetch.php](public/notifications/fetch.php#L5)
- require_login redirect ไป login: [private/helpers/functions.php](private/helpers/functions.php#L84)
- เสี่ยงทำให้ client ที่คาด JSON parse ผิดเมื่อหมด session

### Medium
6. NotificationService มี method mark_as_read และ mark_all_as_read แต่ endpoint ไปยิง SQL โดยตรง
- มี method ใน service: [private/classes/NotificationService.php](private/classes/NotificationService.php#L237), [private/classes/NotificationService.php](private/classes/NotificationService.php#L258)
- แต่ endpoint ไม่เรียก service: [public/notifications/mark_read.php](public/notifications/mark_read.php), [public/notifications/mark_all_read.php](public/notifications/mark_all_read.php)
- ผลคือ logic กระจาย, ดูแลยาก, โอกาสไม่สอดคล้องในอนาคตสูง

7. Notification create/notify ยังไม่ atomic
- create แล้วค่อย loop notify แยก statement: [private/classes/NotificationService.php](private/classes/NotificationService.php#L120), [private/classes/NotificationService.php](private/classes/NotificationService.php#L162)
- หาก insert inbox บาง user fail อาจเกิด partial delivery โดยไม่มี rollback

8. ใช้ action code ไม่สม่ำเสมอระหว่าง Audit::log และ audit_log
- Audit class แปลง uppercase: [private/classes/Audit.php](private/classes/Audit.php#L15)
- helper ไม่ normalize: [private/helpers/audit_helper.php](private/helpers/audit_helper.php#L14)
- ทำให้ filter/action taxonomy ในรายงาน audit ไม่คงที่

9. Audit search limit คงที่ 1000 แถว
- [private/models/Auditlog.php](private/models/Auditlog.php#L103)
- เมื่อข้อมูลโตขึ้นจะเกิด blind spot ในการตรวจย้อนหลัง

10. หน้ารายละเอียด audit ยังมีโค้ดอ้าง old_value/new_value ที่ schema ปัจจุบันไม่มี
- [public/audit_logs/index.php](public/audit_logs/index.php#L201)
- ทำให้ความคาดหวังผู้ใช้ไม่ตรงกับข้อมูลจริง

### Low
11. เอกสาร Notification Engine ล้าสมัยบางจุด
- เอกสารบอก Notification History เป็นอนาคต แต่มีหน้าใช้งานแล้ว: [public/notifications/index.php](public/notifications/index.php)
- ควรอัปเดตเอกสารให้ตรงสภาพปัจจุบัน

12. Minor code quality
- page_title ถูกกำหนดซ้ำ: [public/notifications/index.php](public/notifications/index.php#L83)

## สิ่งที่ยังขาด และควรเพิ่ม

### A) Audit Coverage Matrix (ต้องเพิ่ม)
- เพิ่ม checklist กลางว่าทุก Create/Update/Delete endpoint ต้องมี audit event อะไร
- บังคับผ่าน CI script ตรวจหา endpoint เขียนข้อมูลที่ไม่มี Audit::log หรือ audit_log

### B) Notification Contract (ต้องเพิ่ม)
- กำหนด contract กลางสำหรับ topbar API
- fetch: response JSON schema
- mark_read: request field มาตรฐานเดียว (system_notification_id)
- รวม CSRF token strategy สำหรับ AJAX ทุก endpoint

### C) JSON Auth Strategy (ต้องเพิ่ม)
- สำหรับ endpoint ที่ตอบ JSON ให้คืน 401 JSON แทน redirect HTML
- เพิ่ม helper เช่น require_login_json()

### D) Service-first Write Path (ควรเพิ่ม)
- ย้าย SQL ตรงใน [public/notifications/mark_read.php](public/notifications/mark_read.php) และ [public/notifications/mark_all_read.php](public/notifications/mark_all_read.php) ให้เรียก NotificationService
- คุม validation, auth, และ error handling จากจุดเดียว

### E) Transactional Reliability (ควรเพิ่ม)
- ใน NotificationService::create + notify ใช้ transaction ครอบทั้งชุด
- เพิ่ม idempotency/unique protection ที่ระดับข้อมูลรับมอบต่อ user

### F) Audit Query Performance (ควรเพิ่ม)
- เพิ่มดัชนีที่รองรับฟิลเตอร์ที่ใช้งานจริงในหน้า audit
- ออกแบบ pagination ที่ backend แทน LIMIT ตายตัว

### G) Documentation Sync (ต้องเพิ่ม)
- อัปเดต [docs/NOTIFICATION_ENGINE.md](docs/NOTIFICATION_ENGINE.md) และ [docs/AUDIT_LOG.md](docs/AUDIT_LOG.md) ให้ตรงโค้ดจริง
- ระบุชัดเจนว่า endpoint ไหนต้องมี Audit และ endpoint ไหนต้อง dispatch

## แผนแก้ไขที่แนะนำ (ลำดับดำเนินการ)
1. แก้ topbar mark_read contract + CSRF ให้ใช้งานได้จริง
2. เพิ่ม audit log ให้ endpoint เขียนข้อมูลที่ยังขาด (vessel, port, preliminary_weight, notification_port)
3. ทำ JSON auth helper และย้าย endpoint notification ให้ใช้ NotificationService
4. ปรับ NotificationService ให้เป็น transaction-safe
5. อัปเดตเอกสารให้ตรงกับ implementation และเพิ่ม checklist บังคับ

## สรุปสุดท้าย
ระบบมีฐานที่ดี แต่ยังขาดความสม่ำเสมอในจุดที่กระทบ traceability และความถูกต้องของ Notification flow โดยเฉพาะ topbar mark-as-read และ audit coverage ของบางโมดูลหลัก หากปิด 5 เรื่องตามแผนข้างต้น จะยกระดับความน่าเชื่อถือของทั้ง Audit และ Notification ได้ชัดเจน
