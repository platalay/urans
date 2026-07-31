# Changelog

All notable changes to this project will be documented in this file.
## [v0.6.3] - 2026-07-30

### Added

#### Transhipment Control Module
- Transhipment Control management
- Multiple importer support
- Multiple inspector support
- Planned port and actual port tracking
- Port snapshot support
- Legacy raw port preservation
- Transhipment workflow pages

#### Database
- Added `transhipment_controls`
- Added `transhipment_control_importers`
- Added `transhipment_control_inspectors`

#### Legacy Data Migration
- Migrated historical transhipment control records
- Migrated historical importer records
- Migrated historical inspector records
- Preserved legacy port text for audit and traceability

### Changed

- Standardized transhipment workflow using normalized relational tables
- Separated importers and inspectors into reusable child tables
- Improved historical data compatibility while preserving legacy information
- Completed operational workflows for officer data entry

### Technical

- Supported one-to-many relationships between transhipment controls and importers
- Supported one-to-many relationships between transhipment controls and inspectors
- Introduced port snapshot architecture for historical consistency
- Established foundation for future transhipment risk analysis


## v0.6.2 — Workflow Completion & Data Import Foundation

**Goal**

Complete operational workflows and establish standardized import architecture.

### Completed

- Notification Workflow
- Preliminary Weight Workflow
- Notification Port Workflow
- Risk Assessment Workflow
- View Pages
- Validation & Business Rules
- Redirect & User Flow
- Workflow Status
- Data Quality Improvements

### PPS Foundation

- PPS Import
- PPS Batch History
- PPS Batch Detail
- PPS Statistics
- PPS Data Quality

### Vessel Foundation

- Vessel ETL Import
- Batch History
- Batch Detail
- Snapshot
- Data Quality
- Vessel Master Merge
- Duplicate File Detection (SHA-256)

### Localization

- Language Foundation
- Vessel Language Audit
- Role-based Language Audit (In Progress)

## [v0.6.1] - 2026-07-05

### Added
- Dashboard foundation
- Role-based dashboard overview
- Shared overview widget
- Overview service functions
- Superuser overview cards
- Admin overview cards
- Inspector overview cards
- Liaison overview cards
- Neighboring overview cards
- International overview cards
- Executive overview cards
- Notification view page
- Notification workflow status display
- Risk status support for notifications
- Dashboard localization for Thai and English

### Changed
- Refined inspector notification workflow
- Updated notification list to show Weight, Port, Risk, and Status
- Updated risk assessment flow to require Weight and Port before assessment
- Updated dashboard overview KPIs to match role responsibilities
- Updated Liaison and Neighboring overview to focus on vessel master activity

### Database
- Added `risk_status` to `notifications`
- Added support for dashboard counts by notification date

## [v0.6.0] - 2026-07-03

### Added
- Language Engine documentation
- Language file structure
- JavaScript localization support

### Changed
- Standardized language helper using `t('group', 'key')`
- Standardized localization architecture for new Views
- Localized Topbar component

### Technical
- Added Language Engine coding standards
- Implemented shared JavaScript language object
- Established module-based language organization


## [v0.5.4] - 2026-07-03

### Added
- Notification Engine
- Event Matrix configuration
- Role-based notification recipient mapping
- Notification Center
- Mark notification as read
- Mark all notifications as read
- Notification Engine architecture documentation

### Changed
- Centralized notification processing through `NotificationService`
- Separated notification policy from application controllers
- Extended configurable notification management using Event Matrix

### Technical
- Implemented reusable `NotificationService`
- Added `system_notification_events`
- Added `system_notification_event_roles`
- Added `system_notifications`
- Added `system_notification_reads`
- Added notification polling and read APIs
- Added administrator password reset audit logging


## [v0.5.3] - 2026-07-02

### Added
- Profile update audit logging
- Password change audit logging
- Profile photo update audit logging

### Changed
- Integrated User Profile module with centralized audit logging
- Extended reusable audit logging across profile management

### Technical
- Reused `audit_log()` helper for profile-related activities
- Standardized audit logging across User Profile module


## [v0.5.2] - 2026-07-02

### Added
- Reusable `audit_log()` helper
- Notification create audit logging
- Notification update audit logging
- Notification delete audit logging

### Changed
- Standardized audit logging across Notification module
- Integrated Notification CRUD with centralized audit logging
- Reused common audit helper to reduce duplicated logging code

### Technical
- Added `private/helpers/audit_helper.php`
- Registered audit helper in `initialize.php`
- Established reusable Audit Service foundation for future modules


## [v0.5.1] - 2026-07-02

### Added
- Audit Log Management module
- Audit Log listing page
- Search and filter by keyword
- Filter by user
- Filter by action
- Filter by module
- Filter by date range
- DataTables integration with pagination and sorting
- Audit log detail dialog using SweetAlert2
- Color-coded action badges
- Page-specific JavaScript support via footer_script.php

### Changed
- Improved Audit Log user interface and layout
- Standardized audit log date/time display format
- Optimized table column widths and alignment
- Disabled duplicate DataTables search box
- Limited sortable columns to Date/Time, User and Action
- Enhanced filter form usability

### Security
- Restricted Audit Log access to:
  - Superuser
  - Admin
  - International (SEAFDEC)

### Technical
- Added reusable `find_by_sql()` method to ActiveRecord
- Reused existing application layout, authentication and permission structure
- Maintained local assets (no external CDN dependencies)

## [v0.5.0] - 2026-07-02

### Added
- Added audit log foundation
- Added AuditLog model
- Added Audit service
- Added audit logging for login and logout
- Added audit logging for user create, update, and delete actions

### Changed
- Improved ActiveRecord create/update hooks to apply timestamp/user/IP fields only when supported by model columns

### Notes
- Audit Management page is planned for v0.5.1


## [v0.4.3] - 2026-07-02

### Added
- Self-service user profile module
- My Profile page
- Profile photo upload
- Change password page

### Changed
- Users can update their own full name and email
- Topbar now displays the user's profile photo
- Profile photo upload automatically replaces the previous image

### Security
- Current password verification required before changing password
- Duplicate email validation for profile updates
- Profile photo upload validation (JPG, JPEG, PNG, MIME type, max 2 MB)
- Users can modify only their own profile information


## [v0.4.2] - 2026-07-02

### Added
- Self-service user profile module
- Profile page displaying current user information
- User profile routing

## [v0.4.1] - 2026-07-01

### Added
- User delete workflow
- User reset password page
- Delete action in User Management
- Reset Password action in User Management

### Security
- Added CSRF protection for delete and reset password workflows
- Added confirmation dialog before deleting users

### Changed
- Added generic delete() method to ActiveRecord
- Improved User Management module with complete CRUD operations

## [v0.4.0] - 2026-07-01

### Added
- User management module
- User listing page
- Add user page
- Edit user page
- Country selection from ref_countries

### Security
- Role-based access control for user administration
- CSRF protection for create and edit user forms

### Changed
- Added generic update() method to ActiveRecord



## [v0.3.3] - 2026-06-26

### Security

#### Added
- Added role-based middleware helpers
- Added require_login(), require_role(), and require_roles()
- Loaded authentication middleware through initialize.php

#### Changed
- Centralized basic access control checks using the existing session system


## [v0.3.2] - 2026-06-26

### Changed
- Introduced LoginController as the first MVC controller
- Moved authentication logic from login.php into LoginController
- Preserved existing login UI and business logic
- Simplified future MVC migration while maintaining backward compatibility

## [v0.3.1] - 2026-06-24

### Security

#### Changed
- Converted delete actions from GET links to POST forms
- Added CSRF protection to delete workflows for port, notification, and preliminary weight modules

#### Fixed
- Prevented direct GET requests from performing delete actions

## [v0.3.0] - 2026-06-24

### Security

#### Added

* Basic CSRF protection for important POST forms
* Added CSRF helper functions: `csrf_token()`, `csrf_field()`, `csrf_verify()`
* Added CSRF verification to login, notification, vessel, port, preliminary weight, and admin user POST workflows

## [v0.2.0] - 2026-06-24

### Security Foundation

#### Added

* Support configuration through `.env`
* Added `.env.example` template
* Added secure session cookie settings
* Added inactive session timeout (30 minutes)

#### Changed

* Moved database credentials from source code to environment variables
* Session cookies now use HttpOnly and SameSite=Lax settings

#### Security

* Prevent accidental exposure of database credentials in Git repository
* Regenerate session ID after successful login
* Automatic logout after inactivity timeout

---

## [v0.1.0] - 2026-02-19

### Initial Prototype Release

#### Added

* User authentication and role-based access control
* Multi-language support (Thai / English)
* Vessel Registry ETL module
* Import batch management
* Data Quality Framework (DQF) validation
* Vessel master and snapshot management
* Notification management module
* Species, port and vessel reference data management
* Preliminary weight recording module
* Risk assessment rule engine
* Risk result visualization
* Audit trail for data import operations

#### Implemented Risk Rules

* RB-DQF-HIGH
* RB-DQF-WARN
* RB-001 Missing vessel master
* RB-002 Multiple carrier vessels
* RB-003 Multiple species
* RB-004 Ice supply notification
* RB-005 Missing species information
* RB-006 Excess preliminary weight

#### Database

* Initial PostgreSQL integration
* ETL staging and master data architecture
* Core reference tables
* Notification data structure

#### Deliverables

* Software Requirements Specification (SRS)
* System Prototype
* ER Diagram
* Data Dictionary
* ETL Design Document
