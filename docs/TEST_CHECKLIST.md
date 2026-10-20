# URANS Regression Test

## Authentication
- [/] Login
- [/] Logout
- [/] Change Password

## User
- [/] Create
- [/] Update
- [/] Delete

## Notification
- [/] Create
- [/] Update
- [/] Delete

## PPS
- [/] Import

## Vessel
- [ ] Import
- [ ] Merge

## Dashboard
- [ ] All Roles
- [ ] Run `php tests\configuration_validation.php`: request-local values survive missing/conflicting process environment; process-only configuration and existing defaults remain supported. Uses isolated synthetic environment files, never the real credentials.
- [ ] Run `php tests\dashboard_statistics_validation.php` on a local development DB server: native-PDO Audit/Login metrics and all fourteen trend values match independent SQL for empty, populated boundary-date and no-login fixtures. The runner creates/drops an isolated database and requires those privileges; it does not alter application schema/data.
- [ ] On the actual threaded web server, run at least 100 rounds with an explicit concurrency count. Verify response bodies as well as HTTP status (the existing DB connection failure path can return HTTP 200), and inspect the matching PHP error-log interval.
- [ ] Compare rendered Admin/Superuser Audit/Login metrics and chart values against SQL, not only absence of HY093. Preserve native PDO prepares and existing date windows.

## Audit
- [ ] Log Created

## DataTables presentation

- Validate in incremental batches; source wiring alone is not a completed table.
- Run `node tests\datatables_presentation_validation.cjs` with `playwright-core` and Chromium available. `CHROMIUM_EXECUTABLE_PATH` optionally selects an existing browser; `NODE_PATH` can point to an existing external installation. The runner uses the repository's actual jQuery/DataTables/helper without changing application data.
- [ ] Check Actions first only where an Actions column already exists; preserve Details/View placement and all remaining column order.
- [ ] Hide only generic internal row IDs, retaining their values for sorting, searching and actions. Keep Batch ID, Model Run ID, Notification ID, Audit Record ID and vessel/business references visible.
- [ ] Check default 10 rows, existing page-length choices, pagination, sorting and searching against actual row values.
- [ ] For server-side tables, compare outgoing column/search/order indexes with the original endpoint contract, not just the rendered column positions.
- [ ] For Ref Person, Ref Port and Admin Users, exercise row actions after pagination with original CSRF and verify status changes and Audit records in an isolated schema. Check both Admin and Superuser; preserve denied roles.
- [ ] For Transhipment Controls, exercise nonempty searches with native PDO prepares, including matching/no-match and numeric ID queries. Each search expression must have its own named binding; verify result rows against independent SQL without changing PDO settings or search semantics.
- [ ] Verify client/server destroy and immediate reinitialization, hidden IDs, empty tables and absent-table empty states using the shared helper regression.
- [ ] For each accepted page, test TH/EN at desktop and mobile widths, horizontal access to the rightmost column, no-match results, existing role restrictions and row actions after pagination.
- [ ] Initialize the existing sidebar responsive state on first load as well as resize. At mobile widths, active submenus must not intercept leftmost Actions; check ordinary menu open/close and unchanged desktop behavior in both distributed sidebar scripts.
- [ ] For Audit Logs, retain all nine columns and the server-rendered filter form. Check localized DataTables controls and Detail dialogs on later pages; do not change the Audit recording mechanism.
- [ ] For Port and Models, compare every reordered row with the original server-rendered row. Test Port view/edit/delete and Model Run ID activation/CSRF, Active and Not Ready states. Use an isolated schema clone for model activation so real active models cannot be changed.
- [ ] For Vessel Master and Batch histories, keep license/registry/Batch IDs visible, retain original default sort, and check view/edit/delete on later pages with the existing role restrictions. Event handlers must survive paging; JSON embedded in a script element must be valid JSON with script-safe encoding, not HTML entities.
- [ ] Check PPS Process/Retry form mapping for PENDING/FAILED fixtures. Distinguish a captured native POST from executing the import workflow; DataTables presentation acceptance alone does not revalidate file processing.
- [ ] Use owned synthetic fixtures with a local backup, then verify cleanup against the pre-test table hashes. Record source SHA-256, screenshots, console/network errors, limitations and the accepted count out of 18.

## Notification
- [ ] Bell

## Data Correction Attachments

Configuration and deployment prerequisites:

- Keep `URANS_DATA_CORRECTION_ATTACHMENTS_ENABLED=0` until preparation is complete.
- Back up the target database before applying `private/database/migrations/20261020_data_correction_message_attachments.sql`.
- Provision a separate absolute private directory outside the repository and every web document root. Grant only the web-process account and administrators the necessary access.
- Set `URANS_DATA_CORRECTION_ATTACHMENT_ROOT` to that directory, then explicitly set `URANS_DATA_CORRECTION_ATTACHMENTS_ENABLED=1`. This opt-in works in production without changing `APP_ENV`; do not enable development mode to use attachments.
- The UI checks the flag, directory and attachment table before showing the upload control. If unavailable, requests without attachments still work and the page explains the attachment unavailability. Upload attempts fail explicitly.
- Files remain limited to PDF/JPG/JPEG/PNG and 10 MiB each. PHP `post_max_size` includes the entire multipart request, and `max_file_uploads` limits the batch. The UI displays these server limits; oversized requests return HTTP 413 and UI file-count mismatches are rejected without saving a partial batch.
- No new Audit or Notification engine/events are introduced. Create uses `DATA_CORRECTION_CREATE`; replies/status changes use the existing events and Event Matrix.

Automated integration (local/test database server only):

```powershell
php tests\vessel_database_validation.php
```

The runner creates a random isolated database and private temporary storage, clones schema/policies, and uses synthetic users/data. It invokes `tests/data_correction_attachment_validation.php`, then cleans up the test database, files and HTTP servers. It requires local database privileges to create/drop test databases and triggers; do not run it against a production server.

- [ ] Record HEAD, SHA-256 of every in-scope source/test file, command, environment, exit code and full output for the final tested working tree.
- [ ] PDF/image preview bytes and headers; download; missing/path/hash rejection.
- [ ] Five submitter roles, Admin/Superuser, same-role different user, guest and unrelated role.
- [ ] Exactly 10 MiB accepted, one byte over rejected; multipart total, PHP per-file and file-count limits.
- [ ] Feature disabled, missing/unsafe/relative storage, missing migration, explicit production opt-in.
- [ ] Loaded request-local attachment configuration survives missing/conflicting process environment; explicit disabled/empty request values still fail closed and process-only configuration still works.
- [ ] Attachment/Audit/Notification/inbox insert failures roll back DB rows and files; concurrent uploads remain consistent.
- [ ] Actual existing notification fetch/mark-read endpoints: create recipients, sender-only replies/status, CSRF, ownership and independent read state.
- [ ] Existing Audit actor/request ID/before-after and PHP System Log errors; Event Matrix unchanged.

Browser UAT after automated PASS:

- [ ] Real Liaison login, submit optional PDF/image evidence, view own request and preview/download in TH/EN.
- [ ] Real Admin/Superuser login, preview/download, reply/change status; recipient bell/history/read state.
- [ ] Another user cannot view the request or evidence, including another Liaison.
- [ ] Browser renders a valid PDF and images; automated byte/header checks alone do not prove the browser PDF viewer renders.
- [ ] Load the actual Apache request page at least 100 times without changing language or retrying failures; compare the rendered upload control and fetch API readiness on every load. Repeat with concurrent requests to exercise threaded-server configuration.
- [ ] Verify backup/restore of the database and private storage together before approving production deployment.