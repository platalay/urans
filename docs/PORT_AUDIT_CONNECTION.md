# Port audit development connection

The secondary connection is opt-in and separate from `Database::connect()`. It is
restricted to `APP_ENV=development` and a local MySQL host (`localhost` or
`127.0.0.1`). It selects the database configured by `PORT_AUDIT_DB_NAME`, uses `utf8mb4`, native PDO prepared
statements, exceptions, and the same `+07:00` session time zone as URANS.

## Separate e-License connection

`ElicenseDatabase` is a separate PostgreSQL PDO connection used to prefill the
Port Master import form. Configure `ELICENSE_DB_HOST`,
`ELICENSE_DB_PORT`, `ELICENSE_DB_NAME`, `ELICENSE_DB_USER`, and
`ELICENSE_DB_PASS` in `.env`. No values are inferred from FVSCIS or URANS.
Use a dedicated SELECT-only account. The connection also sets the session's
default transactions to read-only; account permissions are the actual write
protection.

`ElicensePortRepository::connect()->findByLicenseNo($licenseNo)` uses the
exact supplied licence value and returns all active matches, including
duplicates, or an empty array when none match. It does not interpret geographic
IDs. `findForImportByLicenseNo()` returns all active matches with address
details and geographic names resolved through the e-License lookup tables.
Database and configuration errors are surfaced
without exposing connection credentials. `pdo_pgsql` is required.

Provision a dedicated account with **SELECT only** on `port_audit.pipo_port`,
`port_audit.province`, `port_audit.amphur`, `port_audit.pipo_center` and
`port_audit.port_type`
through the database administrator. No account or grant is created by URANS.
Configure all five variables `PORT_AUDIT_DB_HOST`, `PORT_AUDIT_DB_PORT`,
`PORT_AUDIT_DB_NAME`, `PORT_AUDIT_DB_USER` and `PORT_AUDIT_DB_PASS` in the local
`.env` file. No connection values fall back to the URANS account or are inferred.
The host must be local and the port must be between 1 and 65535. Do not put
credentials in tracked files, and use `.env` only if the project root is not
publicly accessible. The existing `.env` loader overrides process environment
variables when the same names are present in `.env`.

After the standard initialization, use:

```php
$ports = PortAuditPortRepository::connect();
$port = $ports->findById('123');
$licenses = $ports->findByLicenseNo('example');
$matches = $ports->searchByName('example', 25, 0);
$page = $ports->getPage(25, 0);
$count = $ports->countRecords();
```

Licence lookups return all matches, ordered by source ID. Name search is a
literal substring search, with database collation semantics; pages are ordered
by ID. Offset is zero-based, and invalid pagination and IDs throw exceptions.
Raw source values are returned without interpreting flags or zero dates. No
write operation against the source is provided. The account's SELECT-only
grant is the database-level write protection; the repository alone cannot
restrict a more privileged account.

The Admin Port Master page reads source rows with `province_id = 53` using
this connection, joins `province.name` and `port_type.type`, and
compares nonempty licence numbers with URANS `ref_port` using the existing
case and whitespace normalization. Both active and inactive matches count,
and multiple existing URANS matches are shown without merging their IDs.
The summary counts all PIPO Ranong rows and all URANS `ref_port` rows,
including every status and regardless of table filters. It counts unmatched
nonempty licence numbers separately in each direction and reports blank
licence numbers separately; counts are per row rather than per distinct licence.
Province, port type and status filters apply to the source data. Source `using`
is displayed as enabled, `not using` as disabled, and other values are shown
without inferring their meaning. Blank source licences cannot be matched or added.
Only the `admin` role can add an unmatched source row with `usedat = using`
through the existing reference-port form; province, status and source licence
are reloaded and checked at save time.
The comparison page and reference-port management endpoints are restricted to
`admin`. Superuser, inspector and liaison can view URANS ports in the separate
read-only port list. Legacy source-free creation and hard deletion are disabled;
the legacy edit URL directs administrators to the reference-port editor.
The form prefills the PIPO name, licence, center and port type, plus the
e-License province, district, subdistrict, village number and postal code.
The house number is entered by the administrator; `port_street` is not mapped
to it. Descriptive fields remain editable. Missing or duplicate active e-License
matches and connection errors block the form and save; they are checked again
at save time. Location differences or incomplete e-License lookup data are
shown as warnings; the form uses e-License location fields.
The Port Master process endpoint rejects the legacy source-free `create`
action so a direct POST cannot bypass these checks.
Concurrent imports through that flow are serialized using InnoDB locking.
No schema change or transaction-data migration is needed.

## Port Master access validation, 2026-11-25

- PASS: isolated SQLite fixtures covered all seven roles' page and endpoint
  access, direct legacy requests, administrator status changes, duplicate
  imports, and invalid notification port IDs. Sidebar checks covered Thai and
  English menus. PHP syntax checks passed.
- PASS: the real administrator browser displayed the comparison and read-only
  port list; direct legacy POST requests returned 403, and source-free
  creation was rejected. No real port data was changed in these checks.
- NOT VERIFIED: browser and backend requests using real non-administrator
  accounts, and real database writes for import, status changes, duplicates,
  and notification edits. e-License connectivity was not retested for this fix.

Run `C:\xampp\php\php.exe tests\port_audit_validation.php` from the project root
with the dedicated account configured. It performs SELECTs only against both
databases, except for a deliberately invalid SELECT to check exception handling.

## Local source analysis, 2026-11-22

Read-only inspection of MariaDB 10.4.32 found 1,753 rows. `id` is an unsigned
`bigint` auto-increment column with the only index, a unique index named `id`.
There is **no declared primary key**: the column metadata reports `PRI` because
the non-null unique index is used as the key. No foreign keys involving this
table were declared. The apparent related
lookup tables are `province`, `amphur`, and `pipo_center`; their relationships
are not enforced by foreign keys.

| Column | Type | Nullable |
| --- | --- | --- |
| id | bigint unsigned, auto-increment, unique | no |
| create_date | timestamp (updates on row update) | no |
| name | varchar(255) | yes |
| province_id | int | no |
| amphur_id | int | yes |
| port_lat, port_lon | decimal(11,8) | yes |
| date_expire | timestamp, default zero timestamp | no |
| license_no, port_license_type, usedat | varchar(255) | yes |
| pipo_center_id | int | yes |
| active, cancelled, aborted | tinyint(1) | yes |

All 15 requested columns had zero SQL NULLs in this snapshot. `license_no` had
no empty strings, 1,751 distinct non-NULL values, and two duplicated values
(two rows each). Both duplicate pairs have the same name and different expiry
dates; this is consistent with, but does not establish, renewal history.

Expiry values are timestamps, including 10 zero timestamps. Nonzero values ranged
from `2017-07-07 00:00:00` to `2028-08-27 00:00:00` in the inspection session;
1,751 values had midnight time and two had `19:46:26`. Timestamp display depends
on the connection time zone.

`usedat` values were `using` (1,550), `not using` (139), `expire` (45), empty
(14), and the literal text `NULL` (5). `active` was 0/1 in 131/1,622 rows;
`cancelled` in 1,491/262; and `aborted` in 1,423/330. These values and labels
do not establish authoritative business semantics. For example, 233 rows had
`usedat=using`, `active=1`, `cancelled=1`, and `aborted=1`. Do not filter or
infer current licences without confirmation from the source system owner.

All 1,753 names were valid UTF-8 and 1,744 contained Thai characters. Counts
are a snapshot and may change; no source rows or credentials are included here.
