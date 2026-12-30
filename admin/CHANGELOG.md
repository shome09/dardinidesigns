# Local Admin change log

Scope: `admin/`. Read at the start of each task involving this app.
See the [workspace map](../REPOSITORY_MAP.md) and
[logging instructions](../AGENTS.md). Newest entries first; dates use
Asia/Kolkata. This log starts on 2026-12-15 and does not reconstruct earlier work.

## 2026-12-30: Add offline product label builder

- Added Print Labels navigation, label-only product fields, form/ZPL design,
  local PNG/PDF renderer/fonts, copies and browser printing. No product writes.
- Added store-scoped shared templates with optimistic revision checks and
  repeat-safe migration; preserved environment settings and independent history.
- Added render, temporary-table, localhost auth/CSRF and synthetic browser tests.
  Full inventory, outcomes, package hashes and rollout: root
  `LABELS_DEPLOYMENT_20261230.md`. `./bin/brew lgtm` is unavailable.
- Deployment: local template-table migration applied and rerun; no hosted upload
  or sandbox/production SQL. Physical printer checks remain deployment work.

## 2026-12-30: Calculate invoice totals and ask on Save/PDF

- Total is now read-only and computed from the editable breakdown on client and
  server, ignoring submitted/manual totals. Save/PDF with a different order total
  shows one confirmation; Keep original finishes invoice-only with no order note.
- Confirm overwrite resumes Save/PDF through the existing locked/idempotent flow.
  Unavailable/ineligible overwrite does not prevent invoice-only completion.
  Plugin 1.2.1 enhances the private note only after a successful confirmation.
- Updated calculation, HTTP/PDF/decision, persistence and browser regressions and
  operator docs. Isolated legacy/HPOS tests cover private note contents/replay.
  Full checks/files/packages/rollout: root `INVOICE_CALCULATED_TOTAL_20261230.md`.
- Synced shared task files; rebuilt the two Admin ZIPs. Deployment: none. No SQL
  or private setting changes. `./bin/brew lgtm` is unavailable in this workspace.

## 2026-12-23: Load browser error reporting after session close

- `auth.php` now prepares/persists the browser CSRF token after successful Admin
  authentication. `includes/error-reporter.php` reuses it after session close,
  fixing missing `window.adminReportError` on invoice and terms pages without
  reopening sessions or exposing the Teams webhook. Updated `ERROR_REPORTING.md`.
- Extended handler regressions for closed/persisted, first authenticated visit,
  missing-token and anonymous cases; preserve helper definitions in the isolated
  test loader. Closed-session regression failed before the fix and passed after.
- Checks: PHP handlers, reporter/Pacific formatting and browser JS tests passed;
  copied runtime/endpoint outcomes are in root `BROWSER_REPORTER_SESSION_FIX_20261223.md`.
  `./bin/brew lgtm` is unavailable because this workspace has no `bin/brew`.
- Synced task files to the existing sandbox/production copies, preserving config
  and independent histories. Sandbox is now `sbx/admin/` (previously `admin_sbx`).
  Deployment: none. Upload reporter helper before auth.php, clear OPcache and
  reload the invoice page. No plugin, SQL or environment change is required.

## 2026-12-23: Editable invoice total, confirmed order overwrite and Pacific alerts

- Updated invoice helper/page/JS and added `includes/invoice-order.php`: editable
  invoice-only total, balanced Save/PDF, legacy drafts and a separate server-side
  full-breakdown order confirmation with stable retry identity and conflict checks.
- Paid/unpaid orders are supported; cancelled/refunded orders are rejected.
  Normal invoice actions do not write orders. The updated shared plugin is required
  for overwrites; quantities, stock, status and payment records are preserved.
- Teams reporter timestamps now use America/Los_Angeles (PST/PDT). Updated
  `ERROR_REPORTING.md`, `INVOICE_EDITING.md`, `README.md` and relevant tests.
- Checks: editable-total red/green, persistence, HTTP/PDF/confirmation/retry,
  synthetic browser and reporter tests; isolated legacy/HPOS WooCommerce tests
  cover concurrency, coupon replacement, refunds, rollback and FIFO preservation.
  Final copied-runtime outcomes and full file inventory are in the root
  `INVOICE_ORDER_TOTAL_DEPLOYMENT_20261223.md`. `./bin/brew lgtm` is unavailable.
- Shared task files were synced locally with environment settings/history retained.
  Deployment: none. No new SQL schema or environment variable is required;
  deploy plugin 1.2.0 to each configured store before the matching Admin runtime.

## 2026-12-20: Prepare local source for GitHub

- Added credential-free `wp_media_config.example.php`; the configured original remains local.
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

## 2026-12-18: Edit invoice amounts and customer terms templates

- Updated `sale-invoice.php` and `includes/sale-invoice.php`; added
  `js/sale-invoice.js` for invoice-only line totals, discount, signed fees,
  shipping and tax. Subtotal recalculates; order total/quantities stay locked.
  Save/PDF require exact reconciliation; preview remains available while editing.
  Existing JSON drafts persist the overrides and remain backwards compatible.
- Added `sale-invoice-terms.php` and
  `db_migrations/20261218_sale_invoice_terms_templates.sql` for store-isolated
  Builder, Fabricator and Homeowner templates. Existing wording is the initial
  default. Selection copies editable text into the invoice; snapshots survive
  later template changes. Existing logo controls and PDF layout were retained.
- Added amount, persistence and browser tests; extended HTTP tests and the order
  fixture with stable line IDs. Updated `README.md` and added `INVOICE_EDITING.md`.
  Full file inventory is in `INVOICE_EDITING_DEPLOYMENT_20261218.md` at the root.
- Checks: amount and HTTP regressions failed against the previous behaviour,
  then passed. Persistence uses temporary/isolated local records, WooCommerce is
  mocked, PDF checks passed and Chrome passed at 320/768/1024/1440px for all
  three code copies. No live-store calls, order writes or Teams messages occurred.
  `./bin/brew lgtm` is unavailable because this workspace has no `bin/brew`.
- The repeat-safe new table migration was applied and rerun on the local Admin database.
- Shared code/tests/docs were synced from local, preserving environment settings,
  uploaded assets and independent histories. Deployment: no hosting upload or
  sandbox/production migration. Apply the new SQL before uploading runtime files;
  edit approved customer-specific terms in each target Admin after deployment.

## 2026-12-16: Add Microsoft Teams technical-error reporting

- Added `includes/error-reporter.php`, `js/error-reporter.js`,
  `api/report-client-error.php` and `ERROR_REPORTING.md`. Auth/config bootstrap,
  caught exceptions, technical log-only failures and HTML page heads now use
  the reporter. Classified existing input validation as expected failures.
- Reports include server-derived Admin identity, relative file/line, redacted
  error, environment, time and request ID. Uses direct HTTPS, bounded timeouts,
  duplicate suppression, per-environment limits and private hash-only state.
  Browser reports require login, same origin, CSRF and bounded input.
- Added four reporter tests and optional Teams settings in `.env.example`;
  linked setup from `README.md`. Shared changes were synced across all three
  Admin copies with independent histories and existing environment settings.
  At the user's request, sandbox/production modes were restored and their
  selected Teams settings reuse the separately configured local webhook URL.
  Example files contain blank webhook placeholders only.
- Checks: unit/handler, browser-JS and localhost endpoint security tests passed,
  along with existing API, order-note, invoice/PDF, batch and routing fixtures.
  Syntax and source parity checks passed. No Teams message or live-store
  request was sent. `./bin/brew lgtm` is unavailable: no `bin/brew` exists here.
- Deployment: none. All three copies now select their correct environment and
  have the requested shared webhook configured. Optionally configure Admin-scoped
  auto-prepend and verify one controlled notification. Full inventory and rollout
  are documented in
  `ERROR_REPORTING_DEPLOYMENT_20261216.md` at the workspace root.

## 2026-12-16: Decode HTML entities in displayed order notes

- Updated `sale-order.php` to decode WooCommerce note entities before escaping
  display output, fixing literal `&rarr;` text in stock notes. Formatting tags are
  stripped and decoded markup stays escaped; stored notes are not modified.
- Added `tests/sale_order_notes_test.php` and documented the behaviour in
  `README.md`. Actual-template regression failed before the local fix, then
  passed for named/numeric entities, Unicode, safe markup and line breaks.
- Checks: template regressions and PHP syntax passed in local, sandbox and
  production copies. `./bin/brew lgtm` is unavailable: no `bin/brew` exists here.
- Synced this change with local as source of truth; environment settings and
  independent histories were preserved. Deployment: none. Upload this
  environment's `sale-order.php` to the target `/admin/sale-order.php`, clear
  OPcache and verify an existing stock note. No plugin or SQL update is needed.

## 2026-12-16: Synchronise local shared code and tests

- Propagated current Admin shared code into `sbx/admin_sbx/` and `prod/admin/`:
  manual-sale creation and inventory warnings, mobile catalogue/Quick Add updates,
  custom invoice logo controls and current documentation/tests. Local runtime
  files were unchanged. Per-file actions are in `SYNC_REPORT_20261216.json`.
- Verified copied code against local source, preserving configuration, credentials,
  environment instructions, uploaded assets and production error suppression.
- Checks: 654 PHP/JS syntax checks and copied API, batch, invoice-PDF and routing
  fixtures passed. Browser checks cover both environments at 320/768/1024/1440px;
  full outcomes and file hashes are in the sync report. No live/database checks
  were run. `./bin/brew lgtm` is unavailable because there is no `bin/brew`.
- Deployment: none. Existing ZIPs were not rebuilt. See
  `SYNC_DEPLOYMENT_20261216.md` at the workspace root for upload order and checks.

## 2026-12-15: Show the requested insufficient inventory message

- Updated `js/sale-create.js` to display "inventory not available to do this sale"
  inline and as quantity validation when requested quantity exceeds availability.
  Correcting/removing the line clears the warning; submission stays blocked while
  stock is insufficient. Live announcements support assistive technology.
- Updated `api/manual-sale.php` to display the same message for server-side stock
  rejections, preserving other conflict messages and retry handling.
- Updated `tests/manual_sale_browser_test.cjs`, `tests/manual_sale_api_test.php`
  and `README.md`. Both regression tests failed before the fix and passed after;
  browser coverage includes typed quantities, repeated additions and correction
  at 320, 768, 1024 and 1440px. PHP/JS syntax checks passed.
- `./bin/brew lgtm` is unavailable because this workspace has no `bin/brew`.
- Deployment: none. Upload the changed JS and API files to the matching hosted
  `/admin/` paths and refresh browser caches. No plugin, schema or configuration
  changes are needed for this update. Environment copies were not changed.

## 2026-12-15: Create manual sales from the dashboard

- Added `sale-create.php`, `css/sale-create.css`, `js/sale-create.js` and
  `api/manual-sale.php`; linked Make a Sale from `sale-dashboard.php`.
- Added reactive product/SKU search, tier presets, order-only editable prices,
  quantities, totals, billing, Sale Rep and paid/unpaid selection. The shared
  plugin allocates oldest stock first. CSRF and operation fingerprints protect
  creation and retries. The existing order page shows the confirmed result.
- Added `tests/manual_sale_api_test.php` and `tests/manual_sale_browser_test.cjs`.
  API checks and browser behaviour/layout at 320, 768, 1024 and 1440px passed;
  browser profile cleanup required a harness correction. PHP/JS syntax and
  existing Admin batch and Sales sale regression checks passed.
- `./bin/brew lgtm` cannot run because this workspace has no `bin/brew`.
- Deployment: none. Install the updated shared plugin on the configured store
  before using the form. Sandbox and production app copies were not changed.

## 2026-12-15: Initialise persistent task history

- Added `AGENTS.md` and `CHANGELOG.md` so future sessions load this app's
  context and record changes here.
- Application code, configuration and pre-existing changes were preserved.
- Validation: documentation links and six-app coverage checked.
  `./bin/brew lgtm` is unavailable because the workspace has no `bin/brew`.
- Deployment: none. This entry records local documentation changes only.
