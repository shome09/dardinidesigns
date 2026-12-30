# Dardini Product Batches change log

This log begins on 2026-12-15; existing manual-sale/FIFO code predates this entry.

## 2026-12-30: Include invoice identity in confirmed overwrite notes (1.2.1)

- Optional validated `invoice_number` labels the existing private old/new total
  note. Notes remain transactional and replay-safe, with no customer notification.
- Existing callers remain compatible; no schema or stock/payment changes.
  Isolated legacy/HPOS note-content and retry-count regressions passed.
- Deployment: none; shared plugin has no environment counterpart. Deploy 1.2.1
  before matching Admin runtime. `./bin/brew lgtm` is unavailable.

## 2026-12-23: Apply confirmed invoice financial breakdowns (1.2.0)

- Added `includes/invoice-financials.php` and registered a permission-checked
  GET/POST financial endpoint: transactional Woo CRUD, locked snapshot comparison,
  deterministic discount/tax allocation, coupon removal, signed fees/shipping,
  before/after audit and operation replay. Paid/unpaid supported; cancelled/refunded
  rejected. No stock, payment or status transitions are requested.
- Added `tests/invoice_financials_test.php` and `tests/concurrent_invoice.php`;
  extended the isolated WordPress suite. Checks cover paid/unpaid, confirmation
  contracts, duplicate/stale/concurrent requests, coupons, signed fees, failed-save
  rollback and unchanged tracked FIFO allocations in legacy and HPOS storage.
- No new schema: existing operation tables and transactional order/audit tables
  are prerequisites. `./bin/brew lgtm` is unavailable in this workspace.
- Deployment: none. This shared plugin has no sandbox/production directory copies.
  Deploy runtime on each configured Woo store before the new Admin overwrite UI.
  Root `INVOICE_ORDER_TOTAL_DEPLOYMENT_20261223.md` records rollout and rollback.

## 2026-12-18: Finish recovery verification and startup reference

- Added `AGENTS.md` to load the plugin history, workspace map and stock workflow
  when starting future tasks. Existing runtime and later user edits were preserved.
- Recovery checks: manual-sale API fixtures passed in local, sandbox and
  production; FIFO validation and existing Sales recording fixtures passed.
  Seven manual-sale files match across the three Admin copies; 22 PHP syntax
  checks and the sale form's JavaScript syntax check passed.
- Browser and isolated WooCommerce reruns were blocked by Chrome startup and
  local WordPress settings/connection failures. Earlier successful integration
  results remain recorded below; they are not claimed as fresh checks.
- `./bin/brew lgtm` remains unavailable because no `bin/brew` exists here.
- Deployment: none. No plugin counterpart exists under `sbx/` or `prod/`;
  install shared plugin runtime on each target store before using manual sales.

## 2026-12-15: Support Admin sale pricing and payment selection

- Extended `includes/manual-sale.php` to expose selling tiers in product search
  and accept boolean `paid` on manual orders. Unpaid orders use On hold; omitted
  payment retains existing paid behaviour. Payment is part of explicit retries'
  fingerprint. Saved product and batch prices remain unchanged.
- Updated `includes/integration.php` to suppress on-hold notifications until
  creation commits, avoiding duplicate mail. Existing FIFO allocation, Sales
  batch pricing and operation ownership were preserved.
- Extended manual validation and isolated order tests; added
  `tests/concurrent_manual_sale.php` for competing order creation.
- Checks: unit validation and isolated WooCommerce integration passed, including
  unpaid-to-paid stock handling, retries, tier exposure, concurrent overselling
  prevention, quantity edits, cancellations and restocking refunds. Fixtures used
  temporary local tables with external mail/webhooks blocked. PHP syntax passed.
  `./bin/brew lgtm` is unavailable because the workspace has no `bin/brew`.
- Deployment: none. The configured store still needs the updated plugin source;
  no schema changes or deployment archive were produced in this task.
