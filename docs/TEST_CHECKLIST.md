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