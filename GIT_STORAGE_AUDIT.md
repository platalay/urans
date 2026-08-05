# GIT_STORAGE_AUDIT.md

## Scope และข้อจำกัด
- รายงานนี้อ้างอิงจากโค้ดจริงและโครงสร้างไฟล์ที่ตรวจพบใน workspace เท่านั้น
- ไม่ได้รันคำสั่ง git ใด ๆ (ตามข้อกำหนด) ดังนั้นช่อง Current Git Status จะระบุเป็น Unknown/Needs Git Verification ในรายการที่ต้องยืนยันด้วย git
- จุดอ้างอิง path constants: `private/initialize.php` (กำหนด `PROJECT_PATH`, `PUBLIC_PATH`, `PRIVATE_PATH`, `STORAGE_PATH`)

## Master Path Audit Table

| Path | Referenced By | Actual Purpose | Runtime Created | Git Track Recommended | Current Git Status | Notes |
|---|---|---|---|---|---|---|
| `storage/ml` | `private/classes/MLDatasetPackageService.php:1900-1903`, `private/classes/DecisionTreeTrainingService.php:1618-1621` | Base path สำหรับ ML runtime artifacts | Yes (ผ่าน `ensureStorageDirectories()` + `mkdir`) | No (ignore content) | Unknown (git not executed) | เป็น runtime root ของ ML pipeline |
| `storage/ml/datasets` | `private/classes/MLDatasetPackageService.php:1905-1907`, `private/classes/DecisionTreeTrainingService.php:1623-1626` | เก็บ dataset run artifacts เช่น `dataset.csv`, `manifest.json`, `features.json`, `label.json`, logs ต่อ run | Yes | No (ignore content, keep `.gitkeep`) | Unknown (git not executed) | พบโฟลเดอร์ run จำนวนมากในเครื่องจริง |
| `storage/ml/models` | `private/classes/MLDatasetPackageService.php:1910-1912`, `private/classes/DecisionTreeTrainingService.php:1628-1631` | เก็บ model run artifacts (`MR-*`) | Yes | No (ignore content, keep `.gitkeep`) | Unknown (git not executed) | พบ `MR-*` หลายรายการในเครื่องจริง |
| `storage/ml/logs` | `private/classes/MLDatasetPackageService.php:1915-1917`, `private/classes/DecisionTreeTrainingService.php:1633-1635` | เก็บ log สำหรับงาน ML runtime | Yes | No (ignore content, keep `.gitkeep`) | Unknown (git not executed) | สอดคล้องกับ `.gitignore` ปัจจุบัน |
| `storage/ml/tmp` | `private/classes/MLDatasetPackageService.php:1920-1922`, `private/classes/MLDatasetPackageService.php:1932-1947` | เก็บไฟล์ชั่วคราวรายวัน/ราย run (`*.part`, `*.ready`, `*.summary.json`) | Yes | No (ignore content) | Unknown (git not executed) | พบ run temp folders จำนวนมาก; ยังไม่พบ `.gitkeep` ใต้ `storage/ml/tmp` |
| `public/uploads/profile` | `public/profile/upload_photo.php:53-67`, `public/profile/index.php:25`, `private/shared/topbar.php:19` | เก็บรูปโปรไฟล์ที่ browser เรียกใช้โดยตรงผ่าน URL `/uploads/profile/...` | Yes (`mkdir` เมื่อไม่มีโฟลเดอร์) | No (ignore uploaded files) | Unknown (git not executed) | พบไฟล์รูปจริง (`user_*.png`) ในโฟลเดอร์ |
| `private/uploads/pps` | `public/pps/process_import.php:86-110`, `public/pps/batches/process.php:321-333` | เก็บไฟล์ PPS Excel ที่อัปโหลดเพื่อประมวลผล batch | Yes (`mkdir` เมื่อไม่มีโฟลเดอร์) | No (ignore uploaded files) | Unknown (git not executed) | พบไฟล์ `.xlsx` จริงหลายไฟล์ |
| `storage/logs` | `.gitignore` (runtime logs section) | โฟลเดอร์ log runtime เชิงนโยบาย | Not proven from app code scan | No (ignore content, keep `.gitkeep`) | Unknown (git not executed) | มี `.gitkeep` อยู่แล้ว |
| `storage/imports` | `.gitignore` (imports section) | โฟลเดอร์ import runtime เชิงนโยบาย | Not proven from app code scan | No (ignore content, keep `.gitkeep`) | Unknown (git not executed) | มี `.gitkeep` อยู่แล้ว |
| `storage/exports` | `.gitignore` (exports section) | โฟลเดอร์ export runtime เชิงนโยบาย | Not proven from app code scan | No (ignore content, keep `.gitkeep`) | Unknown (git not executed) | มี `.gitkeep` อยู่แล้ว |
| `storage/uploads/profile` | `.gitignore` (user uploads section) | นโยบายเดิมสำหรับ profile uploads ใน storage | Not proven from app code scan | No (ถ้าใช้งานจริงในอนาคต) | Unknown (git not executed) | ปัจจุบันโค้ดใช้งานจริงที่ `public/uploads/profile` ไม่ใช่เส้นทางนี้ |
| `temp` | `private/classes/DecisionTreeTrainingService.php:1392-1401` | เก็บ worker script สำหรับ background training และไฟล์ทดลอง/dev หลายชนิด | No (ใช้ไฟล์ใน repo โดยตรง) | No (already ignored) | Unknown (git not executed) | ถูก ignore ทั้งโฟลเดอร์ใน `.gitignore` |

## A) Paths ที่ควร Track (keep in Git)

1. โครงโฟลเดอร์ว่าง/anchor files เท่านั้น (เช่น `.gitkeep`) สำหรับ runtime dirs ต่อไปนี้
   - `storage/logs/.gitkeep`
   - `storage/imports/.gitkeep`
   - `storage/exports/.gitkeep`
   - `storage/ml/datasets/.gitkeep`
   - `storage/ml/logs/.gitkeep`
   - `storage/ml/models/.gitkeep`
2. โค้ดและสคริปต์ใน `temp/` ไม่ควรถูก track ตามนโยบายปัจจุบัน (`temp/` ถูก ignore ทั้งโฟลเดอร์)
3. ควรเพิ่ม anchor สำหรับ `storage/ml/tmp/.gitkeep` หากต้องการให้โครงสร้างครบตาม pattern เดียวกัน

## B) Paths ที่ควร Ignore

1. ML runtime artifacts
   - `storage/ml/datasets/*`
   - `storage/ml/models/*`
   - `storage/ml/logs/*`
   - `storage/ml/tmp/*`
2. Runtime logs/imports/exports
   - `storage/logs/*`
   - `storage/imports/*`
   - `storage/exports/*`
3. User-uploaded files ที่พิสูจน์จากโค้ดว่าเกิดขึ้นจริง
   - `public/uploads/profile/*` (เพราะ upload handler เขียนที่ path นี้โดยตรง)
   - `private/uploads/pps/*` (เพราะ PPS import เขียนที่ path นี้โดยตรง)
4. Optional legacy policy (ถ้ายังต้องรองรับ)
   - `storage/uploads/profile/*` (ตอนนี้ไม่พบการใช้งานจริงในโค้ด)

## C) Runtime files ที่ "ถ้าถูก tracked อยู่" ควรถอดออกจาก index

หมายเหตุ: รายการนี้ยืนยันได้จากไฟล์ที่มีอยู่จริงในเครื่อง แต่ยังยืนยันสถานะ "tracked แล้วหรือยัง" ไม่ได้เพราะไม่ได้รัน git command

1. `public/uploads/profile/user_*.png`
2. `private/uploads/pps/pps_*.xlsx`
3. `storage/ml/datasets/DS-*/` ทั้งหมด
4. `storage/ml/models/MR-*/` ทั้งหมด
5. `storage/ml/tmp/DS-*/` ทั้งหมด
6. ไฟล์ runtime ใด ๆ ภายใต้ `storage/logs/`, `storage/imports/`, `storage/exports/` (หากมี)

## D) ข้อเสนอ `.gitignore` (based on evidence)

ข้อเสนอหลัก: คงกฎเดิมสำหรับ `storage/*` และ `storage/ml/*` แล้วเพิ่มกฎสำหรับเส้นทาง upload ที่โค้ดใช้งานจริง

```gitignore
# Existing runtime storage ignores (keep)
storage/logs/*
!storage/logs/.gitkeep

storage/imports/*
!storage/imports/.gitkeep

storage/exports/*
!storage/exports/.gitkeep

storage/ml/datasets/*
!storage/ml/datasets/.gitkeep

storage/ml/logs/*
!storage/ml/logs/.gitkeep

storage/ml/models/*
!storage/ml/models/.gitkeep

storage/ml/tmp/*
!storage/ml/tmp/.gitkeep

# Evidence-based upload ignores (add)
public/uploads/profile/*
!public/uploads/profile/.gitkeep

private/uploads/pps/*
!private/uploads/pps/.gitkeep

# Optional legacy (keep only if needed)
storage/uploads/profile/*
!storage/uploads/profile/.gitkeep
```

เหตุผลเชิงหลักฐาน:
- `public/profile/upload_photo.php` เขียนไฟล์ไปที่ `PUBLIC_PATH . '/uploads/profile'`
- `public/pps/process_import.php` เขียนไฟล์ไปที่ `PRIVATE_PATH . '/uploads/pps'`
- `public/pps/batches/process.php` อ่านไฟล์จาก `PRIVATE_PATH . '/uploads/pps/' . $batch['stored_filename']`

## E) Recommended Git Commands (not executed)

1. ตรวจว่าไฟล์ runtime ไหนถูก track อยู่
```bash
git ls-files public/uploads/profile private/uploads/pps storage/ml storage/logs storage/imports storage/exports storage/uploads/profile
```

2. ตรวจว่า `.gitignore` rule ใดมีผลกับไฟล์ตัวอย่าง
```bash
git check-ignore -v public/uploads/profile/user_4_1785899796.png
git check-ignore -v private/uploads/pps/pps_20260719_060852_045bbed8.xlsx
```

3. ถอด runtime artifacts ออกจาก index (กรณีถูก track อยู่แล้ว)
```bash
git rm -r --cached public/uploads/profile private/uploads/pps storage/ml storage/logs storage/imports storage/exports storage/uploads/profile
```

4. เก็บเฉพาะ `.gitkeep` (หรือไฟล์ anchor ที่ต้องการ)
```bash
git add public/uploads/profile/.gitkeep private/uploads/pps/.gitkeep storage/logs/.gitkeep storage/imports/.gitkeep storage/exports/.gitkeep storage/ml/datasets/.gitkeep storage/ml/logs/.gitkeep storage/ml/models/.gitkeep storage/ml/tmp/.gitkeep
```

5. ตรวจผลสุดท้ายก่อน commit
```bash
git status
git diff -- .gitignore
```

---

## สรุปสั้น
- เส้นทาง runtime ที่โค้ดใช้จริงและเสี่ยงหลุดเข้า git มากที่สุดคือ `public/uploads/profile` และ `private/uploads/pps` ซึ่งยังไม่ถูก ignore ใน `.gitignore` ปัจจุบัน
- กลุ่ม `storage/ml/*` ถูกออกแบบให้เป็น runtime artifacts และควรคงนโยบาย ignore ตามเดิม
- `storage/uploads/profile` อยู่ใน `.gitignore` แต่ไม่พบการอ้างอิงใช้งานจริงจากโค้ดที่สแกน จัดเป็น legacy/uncertain path จนกว่าจะมี code reference เพิ่มเติม
