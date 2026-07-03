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

## v0.7.0 — Analytics Dashboard
- Risk Dashboard
- Inspection Dashboard
- Executive Dashboard
- Charts & Analytics

## v0.8.0 — Machine Learning Foundation
- Feature Engineering
- Training Dataset
- Model Management
- Prediction History
- Model Selection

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
| Notification Center | 🚧 |
| Language | ⏳ |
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
