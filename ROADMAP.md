# URANS Development Roadmap

> **URANS (Unified Risk Assessment System for Neighboring Fishing Vessels)**
>
> A secure, data-driven, extensible platform for fisheries inspection, risk assessment, auditability, analytics, and future machine learning.

---

# Development Vision

Transform fisheries inspection from experience-based decision making into a data-driven management platform.

> **Tacit Knowledge → Explicit Knowledge → Data → Information → Decision → Fisheries Management**

---

# Development Principles

1. Foundation before Feature
2. Vertical Slice Development
3. Reuse Components
4. Small Release (Review → Commit → CHANGELOG → Tag → Push)
5. Data-Driven Development
6. Technical Debt First
7. Make it Work → Make it Right → Make it Fast

---

# Documentation

| Document | Purpose |
|-----------|---------|
| README.md | Project overview |
| ROADMAP.md | Development roadmap |
| CHANGELOG.md | Release history |
| ARCHITECTURE.md | System architecture |
| PROJECT_DECISIONS.md | Architecture decisions |

---

# Completed Milestones

## v0.1.x — Initial Prototype ✅
- Authentication
- Role-based Access Control
- ETL Foundation
- Vessel Registry
- Notification Module
- Preliminary Weight
- Risk Rule Engine
- PostgreSQL Integration

## v0.2.x — Security Foundation ✅
- .env configuration
- Secure Session
- Secure Cookies
- Session Timeout

## v0.3.x — Security Hardening ✅
- CSRF Protection
- Secure Delete Workflow
- LoginController (MVC)
- Authentication Middleware

## v0.4.x — User Management ✅
- User CRUD
- Country Management
- Reset Password
- User Profile
- Change Password
- Profile Photo

## v0.5.0–v0.5.3 — Audit Foundation ✅
- Audit Service
- Audit Viewer
- Audit Search
- Notification Audit
- User Profile Audit

---

# Current Architecture

## Foundation
- Authentication
- Authorization
- ActiveRecord
- MVC Migration
- Audit Service
- Notification Logging
- Language Helper

## Core Modules
- ETL
- Vessel Registry
- Notification
- Preliminary Weight
- Risk Rules
- User Management
- User Profile

---

# Next Milestones

## v0.5.4 — Notification Center
- Notification Service
- Topbar Notification
- Badge Counter
- Read / Unread
- Mark as Read
- Mark All as Read
- Notification History
- Auto Refresh

## v0.5.5 — Project Architecture
- ARCHITECTURE.md
- PROJECT_DECISIONS.md
- Coding Standards
- Folder Structure Documentation

## v0.6.0 — Language Foundation
- Standardize language files
- Standardize t() helper
- Sidebar localization
- Topbar localization
- Shared messages
- Dashboard language support

## v0.6.1 — Dashboard Foundation
- Dashboard Overview
- Recent Activities
- User Statistics
- Login Statistics
- Notification Statistics
- Audit Summary
- Quick Actions

# URANS Roadmap

## v0.6.2 — Workflow Completion

**Goal**

Complete all inspection workflows and ensure data quality before analytics and machine learning.

### Planned

- Notification Workflow
- Preliminary Weight Workflow
- Notification Port Workflow
- Risk Assessment Workflow
- View Pages
- Validation & Business Rules
- Redirect & User Flow
- Workflow Status
- Data Quality Improvements
- Localization

---

## v0.7.0 — System Stabilization

Goal

Prepare the system for Machine Learning by improving quality, consistency, and maintainability.

### Planned

- Complete Language Audit
- Audit Log Coverage
- Notification Coverage
- UI / UX Consistency
- Regression Testing
- Documentation
- Code Cleanup

## v0.8.0 — Machine Learning Foundation

**Goal**

Prepare clean datasets and infrastructure for machine learning.

### Planned

- Feature Engineering
- Training Dataset
- Model Management
- Prediction History
- Model Selection

---

## v0.9.0 — Machine Learning Integration

**Goal**

Integrate machine learning models into operational workflows.

### Planned

- Risk Prediction Engine
- Rule-based + ML Hybrid Decision
- Explainable Prediction
- Model Evaluation
- Performance Monitoring
- Model Retraining

---

## v1.0.0 — Production Release

**Goal**

Stable production-ready release for SEAFDEC member countries.

### Planned

- System Optimization
- Performance Tuning
- Security Review
- Complete Documentation
- User Manual
- Administrator Manual
- Deployment Package
- Production Release

## v0.7.0 — Analytics Dashboard

**Goal**

Transform operational data into meaningful information for each user role.

### Planned

- Recent Activities
- User Statistics
- Login Statistics
- Notification Statistics
- Audit Summary
- Quick Actions
- Risk Dashboard
- Inspection Dashboard
- Executive Dashboard
- Charts & Analytics

---

## v0.8.0 — Machine Learning Foundation

**Goal**

Prepare clean datasets and infrastructure for machine learning.

### Planned

- Feature Engineering
- Training Dataset
- Model Management
- Prediction History
- Model Selection

---

## v0.9.0 — Machine Learning Integration

**Goal**

Integrate machine learning models into operational workflows.

### Planned

- Risk Prediction Engine
- Rule-based + ML Hybrid Decision
- Explainable Prediction
- Model Evaluation
- Performance Monitoring
- Model Retraining

---

## v1.0.0 — Production Release

**Goal**

Stable production-ready release for SEAFDEC member countries.

### Planned

- System Optimization
- Performance Tuning
- Security Review
- Complete Documentation
- User Manual
- Administrator Manual
- Deployment Package
- Production Release
---

# Architecture Evolution

Presentation Layer
    ↓
Controllers
    ↓
Business Modules
    ↓
Shared Services
    - Authentication
    - Authorization
    - Audit Service
    - Notification Service
    - Dashboard Service
    - Language Service
    ↓
Data Layer
    ↓
Analytics
    ↓
Machine Learning

---

# Release Strategy

Each release follows:

Plan
→ Develop
→ Test
→ Review
→ Commit
→ CHANGELOG
→ Git Tag
→ Push

---

# Project Status

| Area | Status |
|------|:------:|
| Authentication | ✅ |
| Authorization | ✅ |
| Security | ✅ |
| User Management | ✅ |
| User Profile | ✅ |
| Audit | ✅ |
| Notification Center | ✅ |
| Language | ✅ |
| Dashboard | ⏳ |
| Analytics | ⏳ |
| Machine Learning | ⏳ |

---

# Guiding Philosophy

Every feature should be:

- Secure
- Auditable
- Reusable
- Extensible
- Maintainable

URANS is being developed not merely as a web application, but as a long-term platform for **Data-Driven Fisheries Management**.

# Vessel Master Import Template
# แบบฟอร์มนำเข้าข้อมูลทะเบียนเรือ

Please use the attached Excel file `vessel_master_template.xlsx`.

กรุณาใช้ไฟล์ Excel แนบชื่อ `vessel_master_template.xlsx`

## Important / ข้อสำคัญ

- Do not change the column names.
- ห้ามเปลี่ยนชื่อหัวคอลัมน์

- The column names must remain exactly as shown in the template.
- ชื่อหัวคอลัมน์ต้องตรงตามที่กำหนดในแบบฟอร์มทุกตัว

- The first row must contain the column names.
- แถวแรกต้องเป็นหัวคอลัมน์

- Please save and return the file in `.xlsx` format.
- กรุณาบันทึกและส่งกลับเป็นไฟล์นามสกุล `.xlsx`

- Do not merge cells.
- ห้ามรวมเซลล์

- Enter one vessel per row.
- ข้อมูลเรือหนึ่งลำต่อหนึ่งแถว

## Column Description / คำอธิบายหัวคอลัมน์

| Column name | English description | คำอธิบายภาษาไทย |
|---|---|---|
| `id` | Running number of the row, for example 1, 2, 3. | เลขลำดับของข้อมูล เช่น 1, 2, 3 |
| `vessel_name` | Vessel name. This field must not be blank. | ชื่อเรือ ห้ามเว้นว่าง |
| `owner_name` | Name of the vessel owner. | ชื่อเจ้าของเรือ |
| `license_no` | Vessel license number. Leave blank when unavailable. | เลขที่ใบอนุญาตเรือ หากไม่มีข้อมูลให้เว้นว่าง |
| `flag_country` | Flag country of the vessel, for example MYANMAR. | ประเทศเจ้าของธงเรือ เช่น MYANMAR |
| `vessel_type` | Type of vessel, for example Cargo or Carrier. | ประเภทเรือ เช่น Cargo หรือ Carrier |
| `registry_id` | Certificate of Registry number or vessel registration identifier. | เลข Certificate of Registry หรือเลขทะเบียนเรือ |
| `length_m` | Vessel length in metres. Enter numbers only. | ความยาวเรือ หน่วยเมตร กรอกเป็นตัวเลขเท่านั้น |
| `width_m` | Vessel width in metres. Enter numbers only. | ความกว้างเรือ หน่วยเมตร กรอกเป็นตัวเลขเท่านั้น |
| `gross_tonnage_gt` | Gross tonnage of the vessel. Enter numbers only. Leave blank when unavailable. | ขนาดเรือตันกรอส กรอกเป็นตัวเลขเท่านั้น หากไม่มีข้อมูลให้เว้นว่าง |

## Source Header Mapping / การเทียบหัวคอลัมน์จากไฟล์เดิม

| Existing header | Template column |
|---|---|
| Vessel Name | `vessel_name` |
| Vessel Owner Name | `owner_name` |
| Old Vessel License / Vessel License | `license_no` |
| Flag | `flag_country` |
| Vessel Type | `vessel_type` |
| Certificate of Registry | `registry_id` |
| Length (m) | `length_m` |
| Width (m) | `width_m` |
| Gross tonnage (GT) | `gross_tonnage_gt` |

## Example / ตัวอย่าง

| id | vessel_name | owner_name | license_no | flag_country | vessel_type | registry_id | length_m | width_m | gross_tonnage_gt |
|---:|---|---|---|---|---|---|---:|---:|---:|
| 1 | MV.YADANAR LIN SEIN PHYO | U SAN THEIN |  | MYANMAR | Cargo | ON-101937 | 42.67 | 8.31 | 293.21 |
