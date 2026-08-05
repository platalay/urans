# URANS Vessel Compliance Records Design v2.0

## Document Control

| Item | Value |
|---|---|
| Document | URANS Vessel Compliance Records Design |
| Version | 2.0 |
| Project | URANS |
| Core Principle | `vessel_master` is the authoritative vessel identity source |
| Created | 2026-08-02 |
| Status | Approved Design Baseline |

---

# 1. Module Name

**English:** Vessel Compliance Records

**Thai:** ประวัติการปฏิบัติตามกฎหมายและเหตุการณ์ผิดปกติของเรือ

The module stores verified compliance-related facts associated with vessels that already exist in `vessel_master`.

The module covers:

- Legal violations
- Administrative actions
- Port entry denial
- Inspection refusal
- Transhipment denial
- Abnormal events
- Case results
- Fines
- License suspension or revocation
- Vessel detention or seizure
- Information from domestic and foreign agencies

---

# 2. Core Design Principle

## 2.1 Vessel Master is the authoritative source

```text
vessel_master = GOD
```

A Compliance Record can be created only when the vessel has already been positively identified in `vessel_master`.

```text
Compliance Record
        │
        ▼
vessel_master_id is mandatory
```

The system must not create a Compliance Record for:

- An unmatched vessel name
- An unverified registry number
- A vessel identity that is still ambiguous
- A vessel that does not yet exist in `vessel_master`
- A record that might later be matched manually

If the vessel cannot be identified:

```text
Reject Compliance Record Creation
        ↓
Verify source information
        ↓
Create or correct Vessel Master
        ↓
Return to Compliance Record
```

This policy protects vessels from incorrect attribution caused by human error, typing mistakes, similar vessel names, incorrect registry numbers, incomplete external information, or ambiguous identity.

## 2.2 No provisional vessel matching

Version 2.0 explicitly rejects:

- Vessel snapshot matching
- Temporary unidentified vessel records
- Matching after Compliance Record creation
- Compliance history attached only to Notification
- Compliance history attached only to Transhipment Control

`vessel_master_id` is mandatory and must be validated before saving.

---

# 3. Relationship Model

```text
Vessel Master
    │
    ├── Compliance Record 1
    ├── Compliance Record 2
    ├── Compliance Record 3
    └── Compliance Record N
```

Relationship rules:

```text
vessel_master_id          = REQUIRED
record_type_id            = REQUIRED
notification_id           = OPTIONAL
transhipment_control_id   = OPTIONAL
country_id                = OPTIONAL
```

The historical ownership of the record belongs to `vessel_master`.

Notification and Transhipment Control are source-event references only.

---

# 4. Record Groups

## 4.1 LEGAL_VIOLATION

- Illegal fishing
- Unauthorized transhipment
- False document
- Vessel identity violation
- Protected species violation
- Port State violation
- License violation
- Labour violation
- Customs violation
- Other legal violation

## 4.2 ADMINISTRATIVE_ACTION

- Port entry denied
- Port service denied
- Transhipment denied
- License suspended
- License revoked
- Vessel detained
- Official warning
- Other administrative action

## 4.3 ABNORMAL_EVENT

- Inspection refused
- Contact failure
- Port changed
- Document discrepancy
- Vessel identity mismatch
- Abnormal weight
- Abnormal species
- Abnormal route
- Data source conflict
- Foreign risk alert
- Other abnormal event

---
# 5. Risk Assessment Principle

Users record facts.

The system assesses vessel risk.

```text
Compliance Record ≠ Vessel Risk
```

A Compliance Record is factual operational evidence entered by an authorized officer.

Each Compliance Record is classified using a predefined Compliance Record Type, which provides a default weight for risk evaluation.

A single Compliance Record does **not** determine the vessel risk.

The final Vessel Risk is calculated by the URANS Risk Engine using multiple evidence sources, including:

- Current Notification
- Compliance Records
- DQF
- Vessel Master
- CC
- Species
- Preliminary Weight
- Port Information
- Historical Behaviour
- Supply Chain Behaviour
- Rule-based Engine
- Machine Learning (where applicable)

This separation ensures that users record operational facts, while the system remains solely responsible for vessel risk assessment.

# 6. Database Development Standard

All SQL follows `PLATALAY_CREATE_TABLE.md`.

- Every SQL file has a header
- Every table has a table comment
- Every column has a column comment
- Status fields list allowed values
- Flag fields explain `1` and `0`
- Units are specified
- No `INDEX`
- No `UNIQUE KEY`
- No `FOREIGN KEY`

---

# 7. SQL: Reference Record Types

```sql
/*
=========================================================
Module      : Vessel Compliance Records
Table       : ref_compliance_record_types
Purpose     : Store reference types for legal violations,
              administrative actions and abnormal events.
Project     : URANS
Created     : 2026-08-02
Version     : 2.0

Development Standard
- No INDEX
- No UNIQUE KEY
- No FOREIGN KEY
=========================================================
*/

CREATE TABLE ref_compliance_record_types (

    id BIGINT UNSIGNED AUTO_INCREMENT
        COMMENT 'Primary key',

    record_group VARCHAR(30) NOT NULL
        COMMENT 'Record group: LEGAL_VIOLATION | ADMINISTRATIVE_ACTION | ABNORMAL_EVENT',

    record_code VARCHAR(100) NOT NULL
        COMMENT 'System code used to identify the compliance record type',

    record_name_th VARCHAR(255) NOT NULL
        COMMENT 'Compliance record type name in Thai',

    record_name_en VARCHAR(255) NOT NULL
        COMMENT 'Compliance record type name in English',

    description_th TEXT NULL
        COMMENT 'Compliance record type description in Thai',

    description_en TEXT NULL
        COMMENT 'Compliance record type description in English',

    default_score DECIMAL(8,2) NOT NULL DEFAULT 0
        COMMENT 'Default severity score assigned to this record type',

    sort_order INT NOT NULL DEFAULT 0
        COMMENT 'Display order; lower values are displayed first',

    is_active TINYINT(1) NOT NULL DEFAULT 1
        COMMENT '1 = Active and selectable, 0 = Inactive',

    created_by BIGINT UNSIGNED NULL
        COMMENT 'User ID that created the record type',

    updated_by BIGINT UNSIGNED NULL
        COMMENT 'User ID that last updated the record type',

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        COMMENT 'Record creation datetime',

    updated_at DATETIME NULL
        COMMENT 'Record last update datetime',

    PRIMARY KEY (id)

)
COMMENT='Reference types for vessel compliance records'
ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;
```

---

# 8. SQL: Vessel Compliance Records

```sql
/*
=========================================================
Module      : Vessel Compliance Records
Table       : vessel_compliance_records
Purpose     : Store legal violations, administrative
              actions and abnormal events for positively
              identified vessels in vessel_master.
Project     : URANS
Created     : 2026-08-02
Version     : 2.0

Core Rule
- vessel_master_id is mandatory
- No unidentified vessel record is allowed

Development Standard
- No INDEX
- No UNIQUE KEY
- No FOREIGN KEY
=========================================================
*/

CREATE TABLE vessel_compliance_records (

    id BIGINT UNSIGNED AUTO_INCREMENT
        COMMENT 'Primary key',

    vessel_master_id BIGINT UNSIGNED NOT NULL
        COMMENT 'Required vessel master ID; authoritative identity link for long-term vessel compliance history',

    notification_id BIGINT UNSIGNED NULL
        COMMENT 'Related notification ID when the record originated from a notification',

    transhipment_control_id BIGINT UNSIGNED NULL
        COMMENT 'Related transhipment control ID when the record originated from a control event',

    record_type_id BIGINT UNSIGNED NOT NULL
        COMMENT 'Reference compliance record type ID',

    country_id BIGINT UNSIGNED NULL
        COMMENT 'Country ID associated with the incident, source or location',

    record_group VARCHAR(30) NOT NULL
        COMMENT 'Record group: LEGAL_VIOLATION | ADMINISTRATIVE_ACTION | ABNORMAL_EVENT',

    record_date DATE NOT NULL
        COMMENT 'Date when the incident, violation or action occurred',

    detected_date DATE NULL
        COMMENT 'Date when the incident or information was detected or received',

    location_text VARCHAR(255) NULL
        COMMENT 'Incident location or descriptive location text',

    source_type VARCHAR(30) NOT NULL DEFAULT 'SYSTEM'
        COMMENT 'Information source: SYSTEM | LEGACY | DOMESTIC_AGENCY | FOREIGN_AGENCY | SEAFDEC | MANUAL | OTHER',

    source_agency VARCHAR(255) NULL
        COMMENT 'Name of the agency or organization providing the information',

    source_reference_no VARCHAR(150) NULL
        COMMENT 'Official letter number, source document number or external reference number',

    legal_reference VARCHAR(255) NULL
        COMMENT 'Applicable law, regulation, section or legal reference',

    case_reference_no VARCHAR(150) NULL
        COMMENT 'Case number, prosecution number or legal proceeding reference',

    case_status VARCHAR(30) NULL
        COMMENT 'Case status: REPORTED | UNDER_INVESTIGATION | PROSECUTED | CONVICTED | DISMISSED | CLOSED | UNKNOWN',

    fine_amount DECIMAL(15,2) NULL
        COMMENT 'Fine amount imposed by the authority',

    fine_currency VARCHAR(10) NULL
        COMMENT 'Currency code for the fine amount, such as THB, USD or MMK',

    imprisonment_flag TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = Imprisonment imposed, 0 = No imprisonment recorded',

    imprisonment_days INT NULL
        COMMENT 'Imprisonment duration in days',

    vessel_detained_flag TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = Vessel detained, 0 = Vessel not detained',

    vessel_seized_flag TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = Vessel seized, 0 = Vessel not seized',

    catch_seized_flag TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = Catch seized, 0 = Catch not seized',

    gear_seized_flag TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = Fishing gear seized, 0 = Fishing gear not seized',

    license_suspended_flag TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = License suspended, 0 = License not suspended',

    license_revoked_flag TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = License revoked, 0 = License not revoked',

    port_entry_denied_flag TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = Port entry denied, 0 = Port entry not denied',

    transhipment_denied_flag TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = Transhipment denied, 0 = Transhipment not denied',

    inspection_refused_flag TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = Inspection refused, 0 = Inspection not refused',

    title VARCHAR(255) NOT NULL
        COMMENT 'Short title describing the compliance record',

    description TEXT NULL
        COMMENT 'Detailed description of the incident, violation or abnormal event',

    action_taken TEXT NULL
        COMMENT 'Administrative, operational or enforcement action taken',

    case_result TEXT NULL
        COMMENT 'Final or current legal case result',

    remark TEXT NULL
        COMMENT 'Additional remarks or internal notes',

    calculated_severity VARCHAR(20) NULL
        COMMENT 'Calculated severity level: INFORMATION | LOW | MEDIUM | HIGH | CRITICAL',

    severity_score DECIMAL(8,2) NULL
        COMMENT 'Calculated severity score based on configured rules',

    severity_rule_version VARCHAR(50) NULL
        COMMENT 'Version identifier of the severity calculation rules',

    severity_calculated_at DATETIME NULL
        COMMENT 'Datetime when severity was last calculated',

    verification_status VARCHAR(30) NOT NULL DEFAULT 'UNVERIFIED'
        COMMENT 'Verification status: UNVERIFIED | PENDING_VERIFICATION | VERIFIED | REJECTED',

    record_status VARCHAR(30) NOT NULL DEFAULT 'ACTIVE'
        COMMENT 'Record status: ACTIVE | CANCELLED | DELETED',

    created_by BIGINT UNSIGNED NOT NULL
        COMMENT 'User ID that created the compliance record',

    created_ip VARCHAR(45) NULL
        COMMENT 'IP address used to create the compliance record',

    updated_by BIGINT UNSIGNED NULL
        COMMENT 'User ID that last updated the compliance record',

    updated_ip VARCHAR(45) NULL
        COMMENT 'IP address used for the latest update',

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        COMMENT 'Record creation datetime',

    updated_at DATETIME NULL
        COMMENT 'Record last update datetime',

    PRIMARY KEY (id)

)
COMMENT='Historical compliance records for positively identified vessels'
ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;
```

---

# 9. SQL: Attachments

```sql
CREATE TABLE vessel_compliance_attachments (

    id BIGINT UNSIGNED AUTO_INCREMENT
        COMMENT 'Primary key',

    compliance_record_id BIGINT UNSIGNED NOT NULL
        COMMENT 'Reference vessel compliance record ID',

    document_type VARCHAR(50) NULL
        COMMENT 'Document type: CASE_DOCUMENT | COURT_ORDER | FINE_RECEIPT | INSPECTION_REPORT | OFFICIAL_LETTER | PHOTO | VESSEL_DOCUMENT | OTHER',

    original_file_name VARCHAR(255) NOT NULL
        COMMENT 'Original file name provided by the uploader',

    stored_file_name VARCHAR(255) NOT NULL
        COMMENT 'File name used for storage on the server',

    file_path VARCHAR(500) NOT NULL
        COMMENT 'Relative or absolute path to the stored file',

    mime_type VARCHAR(100) NULL
        COMMENT 'File MIME type, such as application/pdf or image/jpeg',

    file_size BIGINT UNSIGNED NULL
        COMMENT 'File size in bytes',

    description VARCHAR(255) NULL
        COMMENT 'Short description of the attachment',

    is_active TINYINT(1) NOT NULL DEFAULT 1
        COMMENT '1 = Attachment active, 0 = Attachment removed or inactive',

    uploaded_by BIGINT UNSIGNED NOT NULL
        COMMENT 'User ID that uploaded the attachment',

    uploaded_ip VARCHAR(45) NULL
        COMMENT 'IP address used to upload the attachment',

    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        COMMENT 'Attachment upload datetime',

    PRIMARY KEY (id)

)
COMMENT='Attachments associated with vessel compliance records'
ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;
```

---

# 10. SQL: Status History

```sql
CREATE TABLE vessel_compliance_status_history (

    id BIGINT UNSIGNED AUTO_INCREMENT
        COMMENT 'Primary key',

    compliance_record_id BIGINT UNSIGNED NOT NULL
        COMMENT 'Reference vessel compliance record ID',

    old_verification_status VARCHAR(30) NULL
        COMMENT 'Previous verification status',

    new_verification_status VARCHAR(30) NULL
        COMMENT 'New verification status: UNVERIFIED | PENDING_VERIFICATION | VERIFIED | REJECTED',

    old_case_status VARCHAR(30) NULL
        COMMENT 'Previous legal case status',

    new_case_status VARCHAR(30) NULL
        COMMENT 'New legal case status: REPORTED | UNDER_INVESTIGATION | PROSECUTED | CONVICTED | DISMISSED | CLOSED | UNKNOWN',

    change_reason TEXT NULL
        COMMENT 'Reason or explanation for the status change',

    changed_by BIGINT UNSIGNED NOT NULL
        COMMENT 'User ID that performed the status change',

    changed_ip VARCHAR(45) NULL
        COMMENT 'IP address used to perform the status change',

    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        COMMENT 'Status change datetime',

    PRIMARY KEY (id)

)
COMMENT='Business status history for vessel compliance records'
ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;
```

---

# 11. Input Validation

Before saving:

```text
vessel_master_id exists
record_type_id exists and is active
record_group matches record type
record_date is valid
title is not empty
created_by is valid
```

Mandatory vessel validation:

```sql
SELECT id, vessel_name, registry_id
FROM vessel_master
WHERE id = :vessel_master_id
LIMIT 1;
```

If no row is returned:

```text
Do not save
Do not create temporary record
Do not create unmatched history
Return validation error
```

Thai message:

```text
ต้องมีข้อมูลเรือในทะเบียนเรือหลักก่อน จึงจะสามารถบันทึกประวัติการปฏิบัติตามกฎหมายได้
```

---

# 12. Workflow

```text
Select Vessel Master
        ↓
Validate Vessel Identity
        ↓
Select Record Group
        ↓
Select Record Type
        ↓
Add Optional Notification / Transhipment Reference
        ↓
Record Facts
        ↓
Attach Supporting Documents
        ↓
Save as UNVERIFIED or VERIFIED
        ↓
Calculate Severity
        ↓
Write Audit Log
        ↓
Update Vessel Compliance History
        ↓
Provide Evidence to Risk Engine
```

---

# 13. Verification Policy

- Inspector-created records may start as `UNVERIFIED`
- Admin, Superuser or authorized Liaison may verify
- Only `VERIFIED` and `ACTIVE` records may force Rule-based Risk escalation
- `UNVERIFIED` records may be displayed as supporting information
- `REJECTED`, `CANCELLED` and `DELETED` records must not affect Risk

---

# 14. Risk Engine Integration

```text
Notification
    ├── DQF
    ├── Vessel Master
    ├── CC
    ├── Species
    ├── Preliminary Weight
    ├── Port
    └── Compliance Records
```

Historical linkage:

```text
notifications.vessel_master_id
            ↓
vessel_compliance_records.vessel_master_id
```

---

# 15. Acceptance Criteria

- Compliance Record cannot be created without valid `vessel_master_id`
- Free-text vessel identity cannot be saved
- Server-side validation is mandatory
- Notification reference must belong to the same vessel
- Transhipment Control reference must belong to the same vessel
- Only historical data before Notification Date may affect Risk
- Only `ACTIVE` and `VERIFIED` records may force escalation
- Audit must be recorded

---

# 16. Final Design Summary

```text
No Vessel Master
=
No Compliance Record
```

URANS will not attach legal or abnormal-event history to an unidentified or ambiguous vessel.

This protects data quality, fairness to vessel owners, Risk reliability, ML reliability, auditability, and operational trust.
