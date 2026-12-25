# Invoice/order totals and Pacific alerts: 2026-12-23

Local source and the two Admin environment copies are prepared. **No live hosting
upload, store update or database migration occurred.** Shared plugin source has
no sandbox/production counterpart directory here. Existing ZIPs were not rebuilt.

## Behaviour and operator workflow

- Invoice grand total is editable, persisted in existing draft JSON and used in
  preview/PDF. Save/PDF require an exact breakdown match. Older drafts without an
  override still default to the current WooCommerce order total. Reset restores
  current order amounts. Normal invoice actions never write the order.
- **Overwrite WooCommerce order from invoice…** saves the draft, then shows a
  server-rendered old/new breakdown and status. Only **Confirm overwrite order**
  submits the write. Confirmation data, nonce and operation identifier are held
  server-side, so browser edits cannot change the pending financial payload.
- Paid/unpaid orders are supported; cancelled/trashed and any refunded order are
  rejected. Product IDs, quantities, batch metadata/allocations, stock, status
  and payment transaction records stay unchanged. No charge/refund is invoked.
- Product subtotals, aggregate discount, fees, shipping, tax and grand total are
  copied. Discount is manually allocated using exact largest remainders and must
  not exceed subtotal for an overwrite. Coupon-derived discounts are removed with
  WooCommerce's coupon mechanisms. Existing shipping methods/metadata are retained;
  fee/shipping aggregate amounts are distributed across existing records when present.
- Entered tax is authoritative. Existing rate/component proportions are retained;
  otherwise a labelled manual invoice-tax entry is used rather than an invented
  rate. Zero-/three-decimal currencies use a request-scoped precision override.
  Native Woo recalculation may later alter manual tax or negative fees: review it.
- Transactions, parent/item/refund locks, a financial snapshot comparison and
  operation replay protect writes. The existing operations table retains before/
  after snapshots; a private order note identifies actor and operation. The latest
  before snapshot is also stored under `_dardini_invoice_financial_audit`.
- An uncertain response does not prove failure. Retry the same confirmation.
  Before discarding an uncertain or expired (30-minute) confirmation, inspect the
  order note/operation result. Never blindly start a replacement operation.
- Teams facts now use `America/Los_Angeles`: PST in winter and PDT in summer.
  Application-wide time settings, webhook secrets, redaction and rate limits
  remain unchanged. Tests did not send Teams notifications.

## Endpoint and prerequisites

Plugin 1.2.0 adds authenticated GET/POST
`/wp-json/wc/v3/dardini-invoices/orders/{id}/financials` requiring
`edit_shop_orders`. Use the configured Woo REST account with read/write access.
GET returns `snapshot` and `version`. POST accepts `operation_id`, `version`,
server-derived Admin `actor`, and `amounts` containing currency, item subtotals,
quantity snapshot, discount, fees, shipping, tax and total. Successful responses
include order ID and before/after snapshots. Reusing an operation with different
input conflicts; a valid retry returns the recorded result.

No new SQL migration or environment variable is needed. Existing invoice draft/
terms tables and the plugin's operation table must already exist. Order, coupon,
item, audit-note and operation tables must be InnoDB; supported HPOS tables must
also be transactional. The endpoint fails closed rather than converting tables.
If the plugin endpoint is absent, invoice-only editing still works and the order
operation reports the missing deployment.

## Deployment order: sandbox, then production

1. Back up each target's runtime and database and record the release commit.
   Preserve its environment configuration, `.env`, API credentials, limiter state,
   uploads, logos and existing business data. Review API-account permissions and
   transactional-table prerequisites before enabling the feature.
2. Deploy the shared plugin to the configured **sandbox WooCommerce store**:
   upload `wordpress-plugins/dardini-product-batches/includes/invoice-financials.php`
   to the installed plugin's `includes/` first, then replace its
   `dardini-product-batches.php` entrypoint. Keep existing runtime dependencies.
   An atomic deployment of the verified plugin directory is also suitable; do not
   upload tests or an old ZIP. Confirm version 1.2.0 and the authenticated GET route.
3. Use `sbx/admin_sbx/` as the source for sandbox hosting `/admin/`. Deploy these
   runtime files, helpers before the controller:

   - `includes/sale-invoice.php`
   - `includes/invoice-order.php` (new)
   - `includes/error-reporter.php`
   - `js/sale-invoice.js`
   - `sale-invoice.php`

   Exact hosting filesystem paths must be confirmed; `_sbx` is not a URL path.
   Pause invoice writes while replacing the matching set and clear OPcache/CDN
   browser assets afterwards. No PDF template/library update is needed.
4. Smoke-test login, editable total, unbalanced Save/PDF rejection, saved-total
   reload, preview/PDF, logos/terms, reset and ordinary-save order immutability.
   On designated test orders, review and explicitly confirm one paid/unpaid full
   overwrite, confirm no payment/stock/status changes, inspect the private note
   and snapshots, then verify cancellation/refund rejection and stale confirmation.
   Verify a controlled error alert shows PST/PDT only when alert delivery testing
   has been authorised. Do not trigger arbitrary production errors.
5. After sandbox acceptance, repeat plugin-first using the production Woo store
   and `prod/admin/` source for production `/admin/`. Preserve production settings
   and data. Record actual deployment/migration-free outcome and smoke checks in
   the target's independent history. A directory copy here is not live deployment.

## Rollback and recovery

Disable new overwrite attempts/pause invoice writes first. Restore a compatible
Admin helper/controller/JS set and plugin runtime from the backup, keeping order
operation/audit history and draft JSON. Existing invoice overrides must not be
issued/resaved through older code that ignores the new total field.

A code rollback does **not** undo financial changes already committed to orders.
Inspect the recorded before/after snapshot, private note, actual payments and any
subsequent order/refund edits. Only after that review, perform a separately
approved WooCommerce financial restoration with an auditable recovery identifier,
including coupon-usage reconciliation where required. Do not restore a whole
stale database, move stock, refund money or blindly replay the old snapshot.

## Verification results

- Editable-total regression failed against old behaviour, then passed.
- 32 PHP/JavaScript/CJS syntax checks passed across shared runtime/test copies and
  plugin changes, including the executed browser harnesses.
- Invoice amount, PDF, temporary-table persistence, localhost HTTP confirmation/
  uncertain-response/retry and reporter suites passed for local, sandbox and
  production copies. Database/HTTP fixtures use the local harness, not hosted DBs.
- Synthetic Chrome tests passed at 320/768/1024/1440px for all three copies.
- Disposable WordPress suites passed with legacy order storage and HPOS: paid/
  unpaid/completed orders, coupon replacement, signed fees, replay, stale/conflicting
  requests, two simultaneous overwrites, injected-save rollback, cancelled/partial
  refund rejection, JPY/BHD precision and tracked FIFO allocation/stock preservation.
- Reporter tests cover winter PST, summer PDT, identity/redaction, deduplication
  and rate limits. Only synthetic notification delivery was used.
- Shared file parity and protected configuration hashes verified. The Admin README
  retains its environment-relative workspace links; histories remain independent.
- `./bin/brew lgtm` was attempted but no `bin/brew` exists in this workspace.

## Existing drift outside this task

Recent integration-branch edits to `admin/products.php` and
`admin/pricing-leads.php` were preserved and not mirrored into environment copies
as part of this invoice task. They need their own environment/deployment review.
No task-related counterpart drift existed before this sync. No DIMS/Sales runtime
was changed. Updating the Laravel guide only revises parity requirements; its
implementation approval remains pending.

## Complete changed-file inventory

No files were removed or renamed. Environment copies below are local preparation.

| Action | Workspace-relative path | Purpose |
| --- | --- | --- |
| updated | `AGENTS.md` | Independent task history / workspace context |
| added | `INVOICE_ORDER_TOTAL_DEPLOYMENT_20261223.md` | Operator/deployment documentation |
| updated | `LARAVEL_MIGRATION_2027.md` | Update invoice parity rules; retain approval gate |
| updated | `REPOSITORY_MAP.md` | Current workflow and release entry point |
| updated | `SALE_INVOICE_SETUP.md` | Operator/deployment documentation |
| updated | `admin/CHANGELOG.md` | Independent task history / workspace context |
| updated | `admin/ERROR_REPORTING.md` | Operator/deployment documentation |
| updated | `admin/INVOICE_EDITING.md` | Operator/deployment documentation |
| updated | `admin/README.md` | Operator/deployment documentation |
| updated | `admin/includes/error-reporter.php` | Pacific timestamp formatting |
| added | `admin/includes/invoice-order.php` | Server-side confirmation, conflict/error handling and retry identity |
| updated | `admin/includes/sale-invoice.php` | Validate and apply independent invoice total |
| updated | `admin/js/sale-invoice.js` | Reactive editable-total reconciliation |
| updated | `admin/sale-invoice.php` | Invoice input and explicit old/new order confirmation |
| updated | `admin/tests/error_reporter_test.php` | Regression, isolated integration or browser verification |
| updated | `admin/tests/sale_invoice_amounts_test.php` | Regression, isolated integration or browser verification |
| updated | `admin/tests/sale_invoice_browser_test.cjs` | Regression, isolated integration or browser verification |
| updated | `admin/tests/sale_invoice_http_test.php` | Regression, isolated integration or browser verification |
| updated | `prod/admin/CHANGELOG.md` | Independent task history / workspace context |
| updated | `prod/admin/ERROR_REPORTING.md` | Operator/deployment documentation |
| updated | `prod/admin/INVOICE_EDITING.md` | Operator/deployment documentation |
| updated | `prod/admin/README.md` | Operator/deployment documentation |
| updated | `prod/admin/includes/error-reporter.php` | Pacific timestamp formatting |
| added | `prod/admin/includes/invoice-order.php` | Server-side confirmation, conflict/error handling and retry identity |
| updated | `prod/admin/includes/sale-invoice.php` | Validate and apply independent invoice total |
| updated | `prod/admin/js/sale-invoice.js` | Reactive editable-total reconciliation |
| updated | `prod/admin/sale-invoice.php` | Invoice input and explicit old/new order confirmation |
| updated | `prod/admin/tests/error_reporter_test.php` | Regression, isolated integration or browser verification |
| updated | `prod/admin/tests/sale_invoice_amounts_test.php` | Regression, isolated integration or browser verification |
| updated | `prod/admin/tests/sale_invoice_browser_test.cjs` | Regression, isolated integration or browser verification |
| updated | `prod/admin/tests/sale_invoice_http_test.php` | Regression, isolated integration or browser verification |
| updated | `sbx/admin_sbx/CHANGELOG.md` | Independent task history / workspace context |
| updated | `sbx/admin_sbx/ERROR_REPORTING.md` | Operator/deployment documentation |
| updated | `sbx/admin_sbx/INVOICE_EDITING.md` | Operator/deployment documentation |
| updated | `sbx/admin_sbx/README.md` | Operator/deployment documentation |
| updated | `sbx/admin_sbx/includes/error-reporter.php` | Pacific timestamp formatting |
| added | `sbx/admin_sbx/includes/invoice-order.php` | Server-side confirmation, conflict/error handling and retry identity |
| updated | `sbx/admin_sbx/includes/sale-invoice.php` | Validate and apply independent invoice total |
| updated | `sbx/admin_sbx/js/sale-invoice.js` | Reactive editable-total reconciliation |
| updated | `sbx/admin_sbx/sale-invoice.php` | Invoice input and explicit old/new order confirmation |
| updated | `sbx/admin_sbx/tests/error_reporter_test.php` | Regression, isolated integration or browser verification |
| updated | `sbx/admin_sbx/tests/sale_invoice_amounts_test.php` | Regression, isolated integration or browser verification |
| updated | `sbx/admin_sbx/tests/sale_invoice_browser_test.cjs` | Regression, isolated integration or browser verification |
| updated | `sbx/admin_sbx/tests/sale_invoice_http_test.php` | Regression, isolated integration or browser verification |
| updated | `wordpress-plugins/dardini-product-batches/CHANGELOG.md` | Independent task history / workspace context |
| updated | `wordpress-plugins/dardini-product-batches/dardini-product-batches.php` | Register endpoint; plugin version 1.2.0 |
| added | `wordpress-plugins/dardini-product-batches/includes/invoice-financials.php` | Transactional Woo financial endpoint and validation |
| added | `wordpress-plugins/dardini-product-batches/tests/concurrent_invoice.php` | Regression, isolated integration or browser verification |
| added | `wordpress-plugins/dardini-product-batches/tests/invoice_financials_test.php` | Regression, isolated integration or browser verification |
| updated | `wordpress-plugins/dardini-product-batches/tests/wordpress_test.php` | Regression, isolated integration or browser verification |
