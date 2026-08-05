# ML_STORAGE_STRUCTURE_DESIGN

## 1. Current Repository Findings
- Repository root confirmed: `C:/xampp/htdocs/URANS` with top-level folders `public/`, `private/`, `storage/`, `docs/`, `temp/`.
- Active web app entry is under `public/` (for example `public/index.php`, `public/admin/models/train.php`).
- Existing non-public data area already exists at `storage/` with: `storage/exports/`, `storage/imports/`, `storage/logs/`, `storage/uploads/`.
- Existing upload folders also exist at `public/uploads/profile/` and `private/uploads/pps/`.
- Existing runtime log conventions:
  - PHP error log configured in `C:/xampp/php/php.ini` (`error_log` points to `C:/xampp/php/logs/php_error_log`).
  - Application frequently uses `error_log(...)` and endpoint JSON error responses.
- No repository backup directory was found during scan (no `backup`/`backups` folder in project tree).
- Current path configuration is centralized in `private/initialize.php`:
  - `PROJECT_PATH`, `PUBLIC_PATH`, `PRIVATE_PATH`, `STORAGE_PATH`, `PYTHON_PATH`, etc.
- Absolute path pattern in project:
  - Pages/endpoints define `ROOT_PATH` with `dirname(__DIR__)` depth.
  - Core constants are derived from file location, not from current working directory.
- XAMPP/Apache configuration found:
  - `DocumentRoot "C:/xampp/htdocs"`.
  - Alias `/URANS` -> `C:/xampp/htdocs/URANS/public`.
- Windows write-permission observation (ACL): `storage/` and `private/` inherit Modify permission for `Authenticated Users`, which is compatible with PHP write operations in typical XAMPP setups.

## 2. Recommended Directory Structure
Recommended single base path:
- `STORAGE_PATH . '/ml'` (resolved on this host as `C:/xampp/htdocs/URANS/storage/ml`)

Recommended structure:
- `storage/ml/datasets/` : dataset package output per run.
- `storage/ml/models/` : model artifacts produced by Python CLI.
- `storage/ml/logs/` : dataset preparation and training log files.
- `storage/ml/tmp/` : in-progress and temporary files (`.tmp`, `.part`).

Directory tree:
```text
storage/
└── ml/
  ├── datasets/
  ├── models/
  ├── logs/
  └── tmp/
```

Ownership and access policy:
- Folder ownership: managed by server-side application area under project `storage/`.
- PHP requirement: write access required to `storage/ml/*` (create, write, rename, delete temp files).
- Python CLI requirement: read access to `storage/ml/datasets/*`; write access to `storage/ml/models/*` and `storage/ml/logs/*` when training is enabled later.
- Public access policy: direct public URL access to `storage/ml/*` is not allowed by design; access should be mediated via authenticated endpoints only.

Reason for this choice:
- Reuses existing server-side storage convention (`storage/` already present).
- Keeps ML artifacts outside `public/`.
- Minimizes future code spread by using existing `STORAGE_PATH` constant.

## 3. Dataset Run Structure
Per-run layout:
- `storage/ml/datasets/DS-YYYYMMDD-HHMMSS-XXXX/`
  - `dataset.csv`
  - `manifest.json`
  - `features.json`
  - `label.json`
  - `preparation.log`

Run ID recommendation:
- `dataset_run_id = DS-<UTC timestamp YYYYMMDD-HHMMSS>-<random 4-8 hex>`
- Example: `DS-20260802-135501-A19F`

Collision prevention:
- Timestamp + cryptographic random suffix.
- If path exists, regenerate suffix and retry.

Path safety rules:
- Never use user input directly as folder/file name.
- Construct path only from trusted base (`STORAGE_PATH`) + server-generated run ID.
- Validate generated run ID with strict regex before using it in path operations.

## 4. Path Configuration
Use one central accessor only (Step ML-2):
- Base constant source: `STORAGE_PATH` from `private/initialize.php`.
- Add one storage helper/config function that returns canonical ML paths (`ml_base`, `datasets`, `models`, `logs`, `tmp`).

Rules:
- No hardcoded `C:/xampp/htdocs/URANS` in controllers/services.
- No path concatenation from request values.
- No dependency on process current working directory.
- Build paths via base + segment join; normalize separators with `DIRECTORY_SEPARATOR` where needed.
- Use `realpath` for validation checks when resolving existing directories.

Cross-platform target:
- Works on Windows/XAMPP now and Linux later because base path comes from runtime constants, not OS-specific literals.

## 5. Security Controls
- Dataset/model files must not be exposed as direct URL paths.
- File download must go through authenticated/authorized endpoint only.
- Reject path traversal (`..`, absolute path fragments, unexpected separators) by strict ID validation + base-path prefix check.
- Restrict allowed output extensions per file type (`.csv`, `.json`, `.log`, model extensions explicitly whitelisted).
- Apply CSV-safe writing (quote/escape values, neutralize formula-leading cells when exporting user-origin text).
- Use `json_encode(..., JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)` for manifests.
- Never return absolute server paths in UI/API response.
- Do not execute uploaded files from storage.
- Python CLI must accept only system-generated package paths from trusted base, never arbitrary user-supplied paths.

## 6. Write Permission and Folder Creation
Startup/runtime checks should verify:
- base folder exists.
- folder writable.
- subfolder creation succeeds.

Recommendation:
- System should auto-create missing ML folders with `mkdir($path, 0775, true)` (same pattern already used in existing codebase).
- If creation fails, return explicit actionable error (folder + operation + reason), never silent fail.

Manual creation requirement:
- Initial manual creation is not required if parent `storage/` is writable.
- Manual action is required only when host ACL denies write.

## 7. Temporary File and Failure Handling
- Write to temporary file first (for example `dataset.csv.part` in `storage/ml/tmp/` or run folder).
- Only after full success, atomically rename/move to final target (`dataset.csv`).
- Do not mark package as READY until all required files are finalized.
- On failure, keep run status as FAILED and leave partials with `.tmp`/`.part` suffix for diagnostics.
- Retry must create a new `dataset_run_id`; never append into an existing READY package.

## 8. Retention and Cleanup
Initial policy (design only, no code in this round):
- Keep all `READY` dataset packages.
- Keep model artifacts (no automatic deletion in v1).
- Cleanup candidates: `FAILED` and stale `.tmp/.part` in `tmp/` after an agreed retention window (for example 7-30 days).
- Keep logs under `storage/ml/logs/` for traceability; rotate/cleanup policy to be added in later step.

## 9. Expected Implementation Files
Expected touch points in Step ML-2 (not implemented now):
- Storage path config/helper (new shared helper/config).
- Dataset package service (create/finalize package files).
- Daily batch endpoint/service.
- Finalize endpoint for run completion.
- Authenticated download endpoint for package files.
- `public/admin/models/train.php` integration points (trigger/status display only).

## 10. Final Decision
1. Manual folder pre-creation required: **NO** (if `storage/` writable).
2. Auto-create folders: `storage/ml/`, `storage/ml/datasets/`, `storage/ml/models/`, `storage/ml/logs/`, `storage/ml/tmp/`.
3. Dataset Package path: `STORAGE_PATH . '/ml/datasets/<dataset_run_id>'`.
4. Python CLI read path: package paths under `STORAGE_PATH . '/ml/datasets/'`; model output under `STORAGE_PATH . '/ml/models/'`.
5. Schema change required: **NO**.
