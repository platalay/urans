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

### Request Category

- Before deploying Category code, back up `data_correction_messages` and verify the backup can be restored. In a maintenance window, apply `private/database/migrations/20261021_data_correction_message_category.sql` to the intended database, then deploy the matching PHP files together. MySQL/MariaDB DDL implicitly commits; do not rely on a transaction to undo this migration.
- The migration adds only `category_code CHAR(2) NULL DEFAULT NULL`, without a CHECK constraint, using syntax supported by MySQL 5.7 and MariaDB 10.4. It does not UPDATE, backfill, delete or reclassify existing requests. Apply once; inspect existing schema before rerunning. Verify row counts and original field values after migration. If the earlier Local-only revision with a CHECK was already applied, do not rerun this migration; that existing Local constraint is not removed by this file.
- PHP strictly accepts only string codes `01` through `07` for new requests; missing, malformed and unsupported values return HTTP 422 before any write. Database CHECK enforcement is not required or relied upon. Do not claim a MySQL 5.7 runtime test unless an actual MySQL 5.7 server was used.
- New requests require one category. Legacy NULL values display as Not specified; they are not changed by review/status updates. Category is the requester's classification, not confirmation that data is incorrect.
- Standard codes: `01` Incorrect Data, `02` Outdated Data, `03` Missing Data, `04` Duplicate Data, `05` Conflicting Data, `06` Data Verification, `07` Other. TH/EN labels use the existing language system.
- Category appears in the existing Subject cell and detail dialog; no DataTables column/index or shared-helper changes are required. Subject sorting and keyword search retain their original meanings; no new category filter is introduced.
- The existing create/status Audit snapshots include `category_code`. Notification event codes, messages and recipients are unchanged; attachment handling and private storage are unchanged.
- Run `php tests\vessel_database_validation.php --data-correction-only` on a local development database server. It clones schema into a random disposable database, applies the Category migration to a legacy fixture if missing, runs Category and existing attachment/Inbox/rollback regressions, and removes its database/storage/HTTP servers. It does not migrate or modify the application database. Without this selector, the existing full runner also includes Category checks.
- [ ] Verify all seven required options in TH/EN; reject missing, unknown, malformed and array values with no writes. Check original CSRF, legacy NULL, same-role ownership, Admin/Superuser review, Audit and Notification recipients.
- [ ] Browser-check Category create/list/detail in TH/EN on desktop/mobile, including unchanged Actions-first, hidden ID, ten-row paging, subject sort/search, attachments and legacy requests. Do not rerun unrelated DataTables.

### Role-based Recipient

- Back up `data_correction_messages` and verify restoration before applying `private/database/migrations/20261021_data_correction_message_recipient.sql` once, before deploying the matching PHP files. It adds only a nullable `recipient_role VARCHAR(20)` and an index, without CHECK, UPDATE or backfill. MySQL/MariaDB DDL implicitly commits; a transaction does not undo this migration.
- Store the existing role codes. Superuser can send to superuser/admin/inspector/liaison/neighboring; the other four roles can send to admin/inspector/liaison/neighboring, including themselves. The server validates the same matrix as the required dropdown.
- All roles, including Admin/Superuser, see only their own requests or requests addressed to their role. Only recipient-role members can reply or change status. Legacy NULL recipients resolve to Admin without rewriting rows. Executive/International have no menu or URL/API/file access.
- Keep the existing list/detail dialog and four statuses (NEW/IN_PROGRESS/RESOLVED/REJECTED), with RESOLVED used to close. No permanent-close rule or separate shared Inbox is added; role members see the same request row. Category and the nine-column DataTables contract stay unchanged; recipient labels appear beneath Subject.
- Create and update use the existing Audit events/snapshots, including sender, raw recipient role and actual responder ID. Existing System Notification dispatch for these three Data Correction events resolves active recipient-role members plus the sender, deduplicated and including the actor. Unrouted events and other modules retain their Event Matrix behavior. Existing notification read status stays per user.
- Request/attachment/Audit/Notification writes are transactional. Review locks the shared row so Audit before/after reflect the serialized updates; the existing latest-reply workflow is retained, not replaced by a threaded conversation or versioned editing system.
- Run `php tests\vessel_database_validation.php --data-correction-only` against Local/Test: recipient migration preservation, 25 Matrix pairs, same-role members, unrelated-role isolation including Admin/Superuser, legacy NULL, TH/EN, real notification Inbox/Audit and existing Category/Attachment regressions. The runner removes its owned schema, files and servers. MySQL 5.7 syntax is supported, but runtime compatibility must not be reported as tested without a real MySQL 5.7 environment.

### Recipient reply attachments

- Saved sender evidence and reply files use the same responsive detail grid. JPG/JPEG/PNG thumbnails load through the existing authorized preview URL; clicking a thumbnail opens that same full-size preview in a new tab. PDFs show a PDF icon linked to the existing viewer. Each card retains its filename and original protected download link; no public storage URLs, backend or permission changes are introduced.
- [ ] Check both saved-file groups with JPG/JPEG/PNG/PDF on desktop/mobile: image thumbnails actually decode, PDF cards use icons, grid fits the container, preview links open full-size images/native PDF viewer, and every download retains exact bytes/name. Cover empty lists and long filenames without changing upload selections.
- `tests/data_correction_saved_attachment_validation.cjs` checks only saved-file display/preview/download using the same isolated browser harness prerequisites described below: pass its owned `http://127.0.0.1:<test-port>` and an existing evidence directory. Review the generated request/reply PDF-viewer screenshots to confirm actual PDF rendering, not only HTTP success.
- Both Create and Reply file inputs show an immediate thumbnail for selected JPG/JPEG/PNG files and a PDF icon/name for PDFs. Each card has a localized remove button. Later selections append to the pending list; removing one card changes only that file. Submission rebuilds the existing multipart field and count from the remaining files, applying the same per-file/count/POST limits. Closing/resetting either form clears its pending selection and releases thumbnail object URLs; failed submissions retain the selection for correction/retry.
- [ ] In both forms, select images and PDF, add another batch, remove first/middle/last files independently, add again and submit. Compare actual multipart filenames/count/bytes and stored metadata with only the remaining cards. Check all-removed/no-file submission, cancel/reopen reset, failed validation retention, TH/EN remove labels and mobile cards. No upload endpoint or service changes are required.
- `tests/data_correction_attachment_selection_validation.cjs` runs those focused Chromium checks against an owned isolated instance of the existing database-test harness: `node tests\data_correction_attachment_selection_validation.cjs http://127.0.0.1:<test-port> <existing-evidence-directory>`. It requires existing `playwright-core`/Chromium (`NODE_PATH` and `CHROMIUM_EXECUTABLE_PATH` may select installed tools), the harness's synthetic users/CSRF/test headers, and the actual page/assets. Never point it at the main application database; the harness owner must clean up its schema/storage/server.

- Before deploying the matching PHP files, back up `data_correction_message_attachments` and verify restoration. Apply `private/database/migrations/20261021_data_correction_reply_attachments.sql` once: it only adds `attachment_type VARCHAR(10) NOT NULL DEFAULT 'REQUEST'`, without CHECK, UPDATE or deletion. Existing metadata/files remain sender evidence; explicit `REPLY` distinguishes replies even when the sender is also a member of the recipient role. Verify all original metadata and private file hashes after migration. DDL implicitly commits.
- The existing recipient reply form accepts optional JPG/JPEG/PNG/PDF files, at most 10 MiB each, through the same validation service, private storage and protected preview/download endpoint. The upload input is below the reply and is shown/enabled only for an authorized recipient when attachments are ready.
- Request evidence and reply attachments have separate detail lists. Reply attachments accumulate on the same request; text-only replies do not replace or delete earlier files. The existing latest-reply text and four statuses are unchanged; no reply history or deletion feature is introduced.
- Server-side recipient authorization applies before uploads and inside the existing transaction; the service also verifies the active uploader's actual role. Sender and recipient-role readers retain the same access rules, including self-role and legacy NULL-to-Admin handling. Unrelated Admin/Superuser and excluded roles gain no access.
- The existing `DATA_CORRECTION_STATUS_UPDATE` Audit snapshot records the actual responder and new batch's safe file metadata, without private paths. Reply files use the existing `DATA_CORRECTION_REPLY` Notification even when reply text/status is unchanged; the existing status-change event and sender/recipient-role routing remain unchanged. Attachment, Audit, Notification and Inbox failures roll back DB changes and remove only newly created files.
- Run `php tests\vessel_database_validation.php --reply-attachments-only` for focused real HTTP upload/permission/preview/download/rollback checks, upload limits, TH/EN DOM and populated legacy-schema migration preservation. `--data-correction-only` includes this suite alongside the affected existing Category, Recipient and Attachment regressions. Both selectors use owned synthetic schemas/storage and clean up after themselves.
- [ ] Browser-check an authorized recipient's multipart reply with images/PDF, separate lists and protected preview/download, then check sender read-only access and a second member of the recipient role. Verify TH/EN and disabled/unavailable upload controls. Distinguish browser PDF viewer rendering from successful byte/header checks.

Configuration and deployment prerequisites:

- Keep `URANS_DATA_CORRECTION_ATTACHMENTS_ENABLED=0` until preparation is complete.
- Back up the target database before applying `private/database/migrations/20261020_data_correction_message_attachments.sql`.
- Keep attachment files private and outside every web document root. Grant only the web-process account and administrators the necessary access.
- Provision `storage/attachments/data_correction` inside the project and grant the PHP process write access, then explicitly set `URANS_DATA_CORRECTION_ATTACHMENTS_ENABLED=1`. This opt-in works in production without changing `APP_ENV`; do not enable development mode to use attachments.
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