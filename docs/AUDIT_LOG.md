# Audit Log

**Version:** Current Implementation

**Status:** Partially Consistent

**Since:** UNKNOWN

---

# Purpose

The Audit Log subsystem records who performed which action on which business record.

Current implementation supports these goals:

- Trace user activities across core modules
- Record selected data changes for accountability
- Support troubleshooting via actor, action, target, and timestamp
- Support security review using IP address and user agent fields

The subsystem does not currently implement a dedicated immutable storage policy, retention policy, or built-in integrity verification.

## ML run references and strict SQL mode

`audit_logs.record_id` is a nullable integer reference. Dataset (`DS-...`) and
model (`MR-...`) run IDs are string identifiers, not numeric record keys. ML
dataset preparation, training/prediction, and activation audit events therefore
store SQL `NULL` in `record_id` and retain the complete `dataset_run_id` or
`model_run_id` in the JSON `description`, including the previous run on
deactivation. Other audit fields and numeric business-record references are
unchanged. Do not cast a run ID to integer or disable strict SQL mode.

Run `php tests\ml_strict_audit_validation.php` on local development to validate
preparation, both Python trainers, and ML audit references under session-only
`STRICT_TRANS_TABLES`. It uses a new test database with schema-only copies, a
synthetic feature/label fixture, and separate temporary storage; it also sets
strict mode on each test worker connection. Python dependencies and local
database create/drop permissions must already be available. Successful runs
remove the isolated database and files; an incomplete worker retains its
isolated resources rather than deleting files underneath that worker.

---

# Architecture Overview

```
User Action
      |
      v
Controller / Process Endpoint
      |
      v
Business Validation
      |
      v
Business DB Operation
      |
      +------------------------------+
      |                              |
      v                              v
Audit::log() / audit_log()      NotificationService::dispatch() (optional)
      |
      v
AuditLog::create()
(ActiveRecord)
      |
      v
audit_logs
      |
      v
Audit Log Viewer
(/audit_logs/index.php)
```

Key runtime components:

- Static utility class: Audit (private/classes/Audit.php)
- Helper function: audit_log() (private/helpers/audit_helper.php)
- ActiveRecord model: AuditLog (private/models/Auditlog.php)
- Viewer page: public/audit_logs/index.php

---

# Application Flow

## 1) Login / Logout

Login

1. LoginController validates credentials
2. Session is created
3. Audit::log('LOGIN', 'users', user_id, 'User logged in')
4. Redirect by role

Logout

1. logout.php calls Audit::log('LOGOUT', 'users', $_SESSION['user_id'] ?? null, ...)
2. Session logout clears session values
3. Redirect to login page

Observed behavior:

- LOGOUT may store record_id = NULL when session user_id is unavailable

## 2) Create / Update / Delete (general pattern)

Two patterns exist in current codebase:

Pattern A: Business write then audit (autocommit context)

- Used in multiple endpoints (for example admin users, profile, ref_person, ref_port, vessel, port)
- Business change is persisted first
- Audit is written next

Pattern B: Transaction + audit before commit

- Used in some endpoints (for example transhipment_controls/store.php, transhipment_controls/update.php, transhipment_controls/delete.php, pps_vessel_mapping/index.php)
- Audit write occurs before transaction commit
- Audit failure can rollback business transaction in these flows

Pattern C: Transaction commit then audit

- Used in some endpoints (for example inspector notification complete/cancel/delete, notification_port add/edit/delete, preliminary_weight add/edit/delete, and some vessel/pps flows)
- Business commit is completed first
- Audit failure does not rollback already committed business data

## 3) Import

Vessel import and PPS import log event-style actions such as:

- VESSEL_IMPORT
- VESSEL_MERGE
- VESSEL_IMPORT_REJECTED
- PPS_IMPORT_CREATE
- PPS_IMPORT_PROCESS
- PPS_IMPORT_FAILED

Descriptions often include summarized counts and operational context in plain text.

## 4) Complete / Cancel

Notification workflow includes explicit status action codes:

- NOTIFICATION_COMPLETED
- NOTIFICATION_CANCELLED
- NOTIFICATION_DELETED

Legacy/older records also contain NOTIFICATION_DELETE.

## 5) Stabilized CRUD Coverage (Sprint 1)

Current production coverage for CRUD auditing includes:

- Vessel: edit/delete use Audit::log()
- Port: add/edit/delete use Audit::log()
- Notification Port: add/edit/delete use Audit::log()
- Preliminary Weight: add/edit/delete use Audit::log()

Representative action codes in current use for these modules:

- VESSEL_UPDATE, VESSEL_DELETE
- PORT_CREATE, PORT_UPDATE, PORT_DELETE
- NOTIFICATION_PORT_CREATE, NOTIFICATION_PORT_UPDATE, NOTIFICATION_PORT_DELETE
- PRELIMINARY_WEIGHT_CREATE, PRELIMINARY_WEIGHT_UPDATE, PRELIMINARY_WEIGHT_DELETE

---

# Database Structure

## 1) audit_logs

### Purpose

Stores transaction-level and activity-level audit trail records.

### Live DB Structure (verified from running database)

| Field | Type | Description |
|---|---|---|
| id | int(11) | Primary key (auto_increment) |
| created_at | datetime | Record creation timestamp (default current_timestamp()) |
| user_id | int(11) | Actor user id from session; nullable |
| username | varchar(100) | Actor username snapshot; nullable |
| role | varchar(50) | Actor role snapshot; nullable |
| action | varchar(100) | Action code (required) |
| target_table | varchar(100) | Module/entity/table marker |
| record_id | int(11) | Target record id; nullable |
| description | text | Human-readable detail |
| ip_address | varchar(45) | Client IP (IPv4/IPv6 text); nullable |
| user_agent | text | Client user-agent; nullable |

Primary Key:

- PRIMARY (id)

Other indexes:

- No secondary indexes were found

Foreign keys:

- No foreign key referencing relationship to audit_logs was found

Table metadata (live DB):

- Engine: InnoDB
- Collation: utf8mb4_general_ci
- CREATE_TIME: 2026-07-23 04:33:02
- UPDATE_TIME: 2026-07-31 19:45:13

Notes:

- old_data/new_data columns do NOT exist in this table
- module/entity discriminator field in use is target_table

## 2) Related Tables

No dedicated child table for audit details or audit snapshots was found.

Other tables are related by usage pattern (not FK):

- users (actor identity source)
- business tables referenced in target_table values

Migration history for audit_logs:

- NOT_FOUND (no explicit migration artifact confirmed in inspected workspace)

SQL dump cross-check:

- temp SQL files did not provide a discoverable audit_logs definition in this workspace snapshot
- Live database schema was used as source of truth

---

# Audit Class / Audit Service

## Audit (private/classes/Audit.php)

Type:

- Static Utility

Method:

```php
public static function log(
    string $action,
    ?string $target_table = null,
    $record_id = null,
    ?string $description = null
): bool
```

Behavior:

- Reads actor fields directly from $_SESSION
- Uppercases action using strtoupper()
- Reads network metadata from $_SERVER['REMOTE_ADDR'] and $_SERVER['HTTP_USER_AGENT']
- Persists via AuditLog::create([...])
- Returns bool (or throws when PDO raises exception)

## audit_log helper (private/helpers/audit_helper.php)

Type:

- Helper Function

Method:

```php
function audit_log(
    string $action,
    ?string $target_table = null,
    $record_id = null,
    ?string $description = null
): bool
```

Behavior differences vs Audit::log:

- Does NOT normalize action case
- Uses fallback 'CLI' for ip_address and user_agent when server vars are missing

## AuditLog model (private/models/Auditlog.php)

Type:

- ActiveRecord Model

Methods in use:

- create(array $data)
- search(array $filters)
- distinct_users()
- distinct_actions()
- distinct_modules()

Return types:

- create() returns bool from ActiveRecord::create (or exception)
- search()/distinct_*() return arrays

No AuditService class was found.

---

# Audit Data Model

Current data semantics in audit_logs:

- actor_id equivalent: user_id
- actor username snapshot: username
- actor role snapshot: role
- action code: action
- module/entity marker: target_table
- target record: record_id
- detail payload: description
- network origin: ip_address
- client context: user_agent
- event time: created_at

old_data / new_data handling:

- No dedicated old_data/new_data columns
- Some modules serialize before/after/value snapshots into description text using JSON fragments

Examples of description strategies:

- Simple: "User updated"
- Contextual: "Notification cancelled: <label>"
- Snapshot-like: "... | before={...} | after={...}"
- Aggregate import summary with counters

---

# Audit Event Flow

Observed flow variants:

## Variant A: Inside transaction before commit

```
Business Action
      |
      v
Validate Permission + Validate Data
      |
      v
Begin Transaction
      |
      v
Write Business Data
      |
      v
Create Audit Record
      |
      v
Commit / Rollback
```

Effect:

- Audit failure can abort the business transaction

## Variant B: After transaction commit

```
Business Action
      |
      v
Validate Permission + Validate Data
      |
      v
Begin Transaction
      |
      v
Write Business Data
      |
      v
Commit
      |
      v
Create Audit Record
      |
      v
Response
```

Effect:

- Business data remains committed even if audit write fails later

## Variant C: No explicit transaction

```
Business Action
      |
      v
Validate Permission + Validate Data
      |
      v
Write Business Data (autocommit)
      |
      v
Create Audit Record
      |
      v
Response
```

Effect:

- Business write and audit write are not atomic

---

# Audit Log Viewer

Page:

- URL: /audit_logs/index.php
- File: public/audit_logs/index.php

Roles (server-side):

- superuser
- admin
- international

Guard:

- require_login()
- role allowlist check in page controller

Data source:

- Auditlog::search($filters)
- No dedicated AJAX endpoint
- DataTables is used on preloaded HTML table (client-side enhancement)

Filters:

- free text (q)
- user_id
- action
- module (target_table)
- date_from
- date_to

Columns rendered:

- Date/Time
- User
- Role
- Action
- Module
- Record ID
- Description
- IP
- Detail button (modal)

Detail view:

- Modal only (SweetAlert)
- Includes user_agent when available
- Code attempts to show old_value/new_value keys, but these fields are not present in audit_logs rows

Pagination:

- DataTables client-side pagination
- Backend search currently caps records to 1000 rows in Auditlog::search()

Read-only behavior:

- No create/update/delete endpoint for audit_logs was found
- Viewer behaves as read-only

Export:

- NOT_FOUND

---

# Action Codes

Action codes observed in live audit_logs table and call locations.

| Action Code | Module | Meaning | Usage Location |
|---|---|---|---|
| LOGIN | users | User login success | private/controllers/LoginController.php |
| LOGOUT | users | User logout | public/logout.php |
| USER_CREATE | users | Create user account | public/admin/users/new.php |
| USER_UPDATE | users | Update user account profile/role fields | public/admin/users/edit.php |
| USER_PASSWORD_RESET | users | Reset another user's password | public/admin/users/reset_password.php |
| USER_DELETE | users | User status change/delete legacy naming in data | public/admin/users/delete.php (dynamic event_code) |
| USER_DEACTIVATED | users | Deactivate user account | public/admin/users/delete.php |
| USER_REACTIVATED | users | Reactivate user account | public/admin/users/delete.php |
| PROFILE_UPDATE | users | Update own profile fields | public/profile/update.php |
| PROFILE_PHOTO_UPDATE | users | Update own profile image | public/profile/upload_photo.php |
| PASSWORD_CHANGE | users | Change own password | public/profile/change_password.php |
| NOTIFICATION_CREATE | notifications | Create business notification | public/inspector/notification/add.php |
| NOTIFICATION_UPDATE | notifications | Update business notification | public/inspector/notification/edit.php |
| NOTIFICATION_DELETE | notifications | Legacy delete action code present in DB | public/inspector/notification/delete.php (older behavior) |
| NOTIFICATION_DELETED | notifications | Hard delete notification | public/inspector/notification/delete.php |
| NOTIFICATION_CANCELLED | notifications | Cancel notification | public/inspector/notification/delete.php |
| NOTIFICATION_COMPLETED | notifications | Complete notification | public/inspector/notification/complete.php |
| TRANSHIPMENT_CONTROL_CREATE | transhipment_controls | Create control record | public/transhipment_controls/store.php |
| TRANSHIPMENT_CONTROL_UPDATE | transhipment_controls | Update control record | public/transhipment_controls/update.php |
| TRANSHIPMENT_CONTROL_DELETE | transhipment_controls | Delete control record | public/transhipment_controls/delete.php |
| DATA_CORRECTION_CREATE | data_correction_messages | Create correction message | public/data_correction_message/process.php |
| DATA_CORRECTION_STATUS_UPDATE | data_correction_messages | Admin status/reply update | public/data_correction_message/process.php |
| PERSON_CREATE | ref_person | Create reference person | public/ref_person/process.php |
| PERSON_UPDATE | ref_person | Update reference person | public/ref_person/process.php |
| PERSON_DEACTIVATE | ref_person | Deactivate reference person | public/ref_person/process.php |
| PERSON_ACTIVATE | ref_person | Activate reference person | public/ref_person/process.php |
| REF_PORT_CREATE | ref_port | Create reference port | public/ref_port/process.php |
| REF_PORT_UPDATE | ref_port | Update reference port | public/ref_port/process.php |
| REF_PORT_DEACTIVATE | ref_port | Deactivate reference port | public/ref_port/process.php |
| REF_PORT_REACTIVATE | ref_port | Reactivate reference port | public/ref_port/process.php |
| PPS_IMPORT_CREATE | pps_import_batches | Upload PPS file, create batch | public/pps/process_import.php |
| PPS_IMPORT_PROCESS | pps_import_batches | Process PPS batch data | public/pps/batches/process.php |
| PPS_IMPORT_FAILED | pps_import_batches | PPS processing failure | public/pps/batches/process.php |
| PPS_VESSEL_MAPPING_SYNC | pps_vessel_mapping | Generate/update mapping candidates | public/pps_vessel_mapping/index.php |
| PPS_VESSEL_MAPPING_CONFIRM_NAME_EXACT | pps_vessel_mapping | Confirm NAME_EXACT match | public/pps_vessel_mapping/edit.php |
| VESSEL_IMPORT_REJECTED | etl_import_batches | Vessel import rejected | public/vessel/import/process.php |
| VESSEL_MERGE | etl_import_batches | Merge snapshot to master | public/vessel/import/process.php, public/vessel/upload_registry.php |
| VESSEL_IMPORT | etl_import_batches | Vessel import completion summary | public/vessel/import/process.php |

Notes:

- Stored action values are uppercase in current data snapshot
- Dashboard helper has a lowercase comparison for login action in one function (inconsistent with stored uppercase data)

---

# Module Coverage

Status legend:

- IMPLEMENTED
- PARTIAL
- NOT_IMPLEMENTED
- NOT_APPLICABLE
- NOT_CHECKED

| Module / Action | CREATE | UPDATE | DELETE | CANCEL | COMPLETE | IMPORT | LOGIN/LOGOUT | STATUS |
|---|---|---|---|---|---|---|---|---|
| User Management (admin/users) | IMPLEMENTED | IMPLEMENTED | PARTIAL | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | IMPLEMENTED |
| Login / Logout | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | IMPLEMENTED | NOT_APPLICABLE |
| Vessel Master (manual edit/delete) | NOT_IMPLEMENTED | NOT_IMPLEMENTED | NOT_IMPLEMENTED | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | PARTIAL |
| Vessel License (direct module) | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND |
| Vessel Import | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | IMPLEMENTED | NOT_APPLICABLE | PARTIAL |
| PPS Import | IMPLEMENTED | PARTIAL | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | IMPLEMENTED | NOT_APPLICABLE | PARTIAL |
| PPS Mapping | IMPLEMENTED | IMPLEMENTED | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE |
| Business Notifications (inspector/notification) | IMPLEMENTED | IMPLEMENTED | IMPLEMENTED | IMPLEMENTED | IMPLEMENTED | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE |
| Preliminary Weight | NOT_IMPLEMENTED | NOT_IMPLEMENTED | NOT_IMPLEMENTED | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE |
| Notification Port | NOT_IMPLEMENTED | NOT_IMPLEMENTED | NOT_IMPLEMENTED | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE |
| Transhipment Control | IMPLEMENTED | IMPLEMENTED | IMPLEMENTED | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE |
| Master Data Ref Person | IMPLEMENTED | IMPLEMENTED | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | IMPLEMENTED |
| Master Data Ref Port (new process module) | IMPLEMENTED | IMPLEMENTED | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | IMPLEMENTED |
| Port module (legacy CRUD page) | NOT_IMPLEMENTED | NOT_IMPLEMENTED | NOT_IMPLEMENTED | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE |
| Country module | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND |
| Species | NOT_IMPLEMENTED | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE |
| Data Correction Message | IMPLEMENTED | IMPLEMENTED | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | NOT_APPLICABLE | IMPLEMENTED |
| System Notification Configuration | NOT_CHECKED | NOT_CHECKED | NOT_CHECKED | NOT_CHECKED | NOT_CHECKED | NOT_CHECKED | NOT_CHECKED | NOT_CHECKED |
| Report / Export | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND | NOT_FOUND |

Coverage notes:

- IMPLEMENTED is used only where a real audit call site is present in runtime code paths
- Some action families exist in code but were not yet observed in current DB sample (for example TRANSHIPMENT_CONTROL_UPDATE)

---

# Design Principles

## Centralized Audit Logging

Current implementation has a central Audit class and a helper function that both write into AuditLog::create().

Controllers mostly call one of these two APIs instead of writing raw SQL into audit_logs.

## Immutable Audit Records

Intended principle: audit rows should be read-only.

Current enforcement: no web endpoint for update/delete of audit_logs was found.

## Actor Identification

Current implementation reads actor context from PHP session values:

- $_SESSION['user_id']
- $_SESSION['username']
- $_SESSION['role']

It does not use $session->get_user_id() inside the Audit class/helper.

## Change Tracking

There are no dedicated old_data/new_data fields in audit_logs.

Change snapshots are inconsistently embedded as JSON text in description in selected modules.

## Sensitive Data Protection

No explicit redaction layer exists in Audit class/helper.

Observed practice:

- Password values/hashes were not found in sampled descriptions
- Some descriptions include business payload snapshots that may contain sensitive operational details

## Separation of Concerns

Business Data

-> Business tables

Audit Trail

-> audit_logs

System Notifications

-> system_notifications + system_notification_reads

The three concepts are mostly separated in persistence, but many controllers call Audit and NotificationService in the same request flow.

---

# Security Considerations

- Audit viewer access is role-restricted to superuser, admin, international
- Viewer is read-only in current UI
- IP and user-agent are captured when available
- Several records have NULL ip/user-agent (commonly non-browser or missing server vars)
- Actor fields can be NULL (observed in LOGOUT when session user_id is not available)
- No direct endpoint for modifying audit_logs was found
- JSON output in viewer modal is escaped before rendering
- Audit failure handling is inconsistent across modules:
  - In some flows, failure can rollback business transaction
  - In others, business commit may already be persisted

---

# Known Gaps

- Inconsistent API usage: Audit::log() and audit_log() coexist with different defaults and action normalization behavior
- Inconsistent transaction timing relative to audit write (before commit vs after commit)
- No dedicated old_data/new_data columns in audit_logs
- Some modules rely on plain description text only (limited change detail)
- Action naming inconsistency observed historically (NOTIFICATION_DELETE vs NOTIFICATION_DELETED)
- Dashboard login counter query uses lowercase 'login' while stored actions are uppercase
- Viewer code references old_value/new_value keys that are not present in current schema
- Legacy/parallel modules diverge in audit coverage (example: ref_port legacy CRUD pages vs ref_port/process.php)
- Some business modules have no audit coverage (notification_port, preliminary_weight, port legacy CRUD, vessel manual edit/delete)
- No explicit retention policy found for audit_logs
- No secondary indexes found on audit_logs (may affect large-scale filter performance)

---

# Future Extensions

These are future considerations and are NOT confirmed as implemented:

- Dedicated old_data and new_data columns or child detail table
- Unified audit API (single entry point)
- Standardized transaction strategy for audit durability/atomicity
- Advanced server-side pagination/search endpoint for audit viewer
- Export capability for audit viewer
- Retention and archival policy
- Integrity verification (tamper evidence)
- Operational security alerts from specific action patterns

---

# Relationship with Notification Engine

The systems are distinct:

- Audit Log records who did what on which data
- System Notification informs recipients about events
- Business Notifications are operational records (for example vessel notification workflow)

Current coupling pattern:

- Multiple controllers invoke audit first and then NotificationService::dispatch()
- This pairing is present in modules such as admin users, inspector notifications, data correction, profile password change, ref_person, ref_port, and vessel import
- Ordering and transaction context are not uniform across all modules

---

# Summary

URANS currently uses a working but mixed-style audit implementation centered on Audit::log()/audit_log() and the audit_logs table. The core actor/action/module/time fields are present and actively used, and a read-only audit viewer exists at /audit_logs/index.php with role-based access and filtering. Coverage is strong in user management, notification workflows, import pipelines, and selected master-data process endpoints, but incomplete in several legacy or parallel modules. The current implementation is best classified as Inconsistent due to mixed APIs, mixed transaction timing, uneven module coverage, and schema/UI mismatches around old/new value handling.
