# Local Sales change log

Scope: `sales/`. Read at the start of each task involving this app.
See the [workspace map](../REPOSITORY_MAP.md) and
[logging instructions](../AGENTS.md). Newest entries first; dates use
Asia/Kolkata. This log starts on 2026-12-15 and does not reconstruct earlier work.

## 2026-12-20: Prepare local source for GitHub

- Added credential-free `wc_sales_config.example.php`; the configured original remains local.
- Local Admin/Sales examples were synced to existing environment copies without
  copying secrets. DIMS has no sandbox/production counterpart.
- Git import excludes credentials, uploads, database dumps and runtime files;
  shared styles and the product-batch plugin source are included as dependencies.
- Checks: 267 local-source PHP syntax checks and invoice/PDF/Sales fixtures
  passed; staged credential exclusions and four copied examples verified.
  Import retains pre-existing whitespace issues. `./bin/brew lgtm` is unavailable
  because this workspace has no `bin/brew`.
- Deployment: none. GitHub source publication is separate from hosting or SQL
  deployment; see root `GITHUB_SOURCE_SETUP.md` for clone and configuration steps.

## 2026-12-16: Synchronise local shared code and tests

- Synced the two current batch test files into sandbox and production Sales.
  Active runtime already matched, apart from intentional production safeguards
  and store configuration. Local runtime and tests were unchanged.
- Verified copied code against local source, preserving configuration, credentials,
  environment instructions, uploaded assets and production error suppression.
- Checks: 654 PHP/JS syntax checks and copied API, batch, invoice-PDF and routing
  fixtures passed. Browser checks cover both environments at 320/768/1024/1440px;
  full outcomes and file hashes are in the sync report. No live/database checks
  were run. `./bin/brew lgtm` is unavailable because there is no `bin/brew`.
- Deployment: none. Existing ZIPs were not rebuilt. See
  `SYNC_DEPLOYMENT_20261216.md` at the workspace root for upload order and checks.

## 2026-12-15: Initialise persistent task history

- Added `AGENTS.md` and `CHANGELOG.md` so future sessions load this app's
  context and record changes here.
- Application code, configuration and pre-existing changes were preserved.
- Validation: documentation links and six-app coverage checked.
  `./bin/brew lgtm` is unavailable because the workspace has no `bin/brew`.
- Deployment: none. This entry records local documentation changes only.
