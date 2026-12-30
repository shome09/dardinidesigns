# Calculated invoice totals: 2026-12-30

No live deployment occurred. Local and both Admin environment copies are prepared.

## Behaviour

Invoice total is a read-only calculated display: product totals minus discount
plus fees, shipping and tax. Browser and server calculate it using currency minor
units. Submitted/previously stored manual totals are ignored. Invalid, negative,
out-of-range or stale-order data blocks Save/PDF. Draft JSON stores the derived
total; old drafts derive their total from their breakdown without schema changes.

Save and Download PDF show one old/new decision when the calculated total differs
from the current WooCommerce total. Keep original finishes the original Save/PDF
without changing order financials or writing a note. Confirm overwrite applies the
full financial breakdown via the existing transaction/conflict/retry safeguards,
then finishes the requested action. Paid/unpaid orders remain supported; cancelled
or refunded orders cannot be overwritten. Unavailable/ineligible overwrite offers
invoice-only completion with an explanation; confirmation is disabled.

PDF generation succeeds before draft persistence/order mutation. The draft is
saved before preparing the decision, matching the established save-first flow.
A download is rendered again before its confirmed operation; a render failure at
that point performs no order write. Uncertain writes retain their operation ID:
retry the same confirmation; do not blindly create a replacement. Existing pending
confirmations must be resolved before preparing another. Matching totals do not
prompt. The existing explicit overwrite action remains available for deliberately
copying a changed breakdown whose grand total happens to match.

Plugin 1.2.1 accepts optional validated invoice_number (old callers still work).
Only a successful confirmed overwrite records a private/internal note containing
invoice number, acting Admin, currency, old/new totals and operation ID. Replays
return the original result without another note. No customer note/notification,
payment collection/refund, quantity, stock, allocation or status change is requested.
The note and financial mutation remain in the same transaction.

## Verification

- Calculated-total/tampered-input regression failed before the change and passed.
- All 15 calculation, PDF, temporary-table persistence, localhost HTTP and synthetic
  browser runs passed across local, sandbox and production copies; browser widths
  320/768/1024/1440 include the decision table.
- HTTP checks include Save/PDF decisions, keep-original without a write, confirmed
  download resumption, missing-plugin fallback, tampered total, PDF failure,
  invalid confirmation and uncertain response/retry.
- Isolated WordPress legacy and HPOS suites passed: private-note identity/count,
  replay, concurrent/stale requests, rollback, coupon replacement, cancelled/
  refunded exclusion, currency precision and unchanged tracked FIFO allocations.
- Copied source parity, protected settings and PHP/JS/CJS syntax checks passed.
- Tests use local isolated fixtures/fake transports: no live Teams/store requests.
- ./bin/brew lgtm is unavailable because this workspace has no bin/brew.

## Deployment, smoke checks and rollback

Back up target code/database and resolve any uncertain pending order operation
before changing runtime. Deploy plugin 1.2.1 to the configured sandbox Woo store
first: replace `includes/invoice-financials.php`, then `dardini-product-batches.php`
(or deploy the compatible plugin directory atomically). No new schema is required.
The shared plugin has no environment counterpart directory; existing plugin ZIPs
were not rebuilt and must not be assumed current.

Use the refreshed sandbox Admin ZIP below, extract into staging and preserve live
.env, private configuration, uploaded logos/files and operational state. Deploy
`includes/sale-invoice.php` and `includes/invoice-order.php` before the matching
`js/sale-invoice.js` and `sale-invoice.php`, preferably atomically with invoice writes
paused. Clear OPcache/browser/CDN assets. No SQL migration or secret change.

Verify read-only automatic totals, live line/fee/tax edits, original order display,
matching-total Save/PDF, changed-total Yes/No for both Save/PDF, unavailable overwrite,
PDF failure protection and declined-operation note absence. On an approved test
order, verify one successful overwrite/private note and retry without duplicate
notes. Verify no stock/status/payment changes. Repeat in production only after
sandbox acceptance and explicit deployment authorisation, using prod/admin.zip
and the production store. Exact hosting paths must be confirmed; URL path is /admin/.

ZIPs omit secrets, uploads, tests and metadata; retain target-private files and do
not mirror-delete them. Root styles and the shared Woo plugin are separate.
Rollback: pause invoice writes, resolve uncertain operations, restore the matching
Admin/plugin release, clear caches and preserve drafts/operation history. Code
rollback does not reverse previously committed order financials; reconcile before/
after snapshots and subsequent activity before an authorised financial restoration.

## Prepared Admin packages

| Package | Files | Bytes | SHA-256 |
| --- | ---: | ---: | --- |
| `sbx/admin.zip` | 437 | 4688765 | `e1025c726bda6f628ff89ea0da6d83ed3dac160be3415fa1cef845a3cb90809a` |
| `prod/admin.zip` | 431 | 4619560 | `02ba81a1da94570bb632cc87d4432b19f19d8cc4a60cb45356be7457e6ad5c6e` |

## Complete changed-file inventory

No files deleted or renamed. Environment files/ZIPs are prepared locally and ignored by Git.

| Workspace-relative file | Change |
| --- | --- |
| `AGENTS.md` | Documentation / independent history |
| `INVOICE_CALCULATED_TOTAL_20261230.md` | Documentation / independent history |
| `LARAVEL_MIGRATION_2027.md` | Documentation / independent history |
| `REPOSITORY_MAP.md` | Documentation / independent history |
| `SALE_INVOICE_SETUP.md` | Documentation / independent history |
| `admin/CHANGELOG.md` | Documentation / independent history |
| `admin/INVOICE_EDITING.md` | Documentation / independent history |
| `admin/README.md` | Documentation / independent history |
| `admin/includes/invoice-order.php` | Calculated total / confirmation runtime |
| `admin/includes/sale-invoice.php` | Calculated total / confirmation runtime |
| `admin/js/sale-invoice.js` | Calculated total / confirmation runtime |
| `admin/sale-invoice.php` | Calculated total / confirmation runtime |
| `admin/tests/sale_invoice_amounts_test.php` | Tests/verification |
| `admin/tests/sale_invoice_browser_test.cjs` | Tests/verification |
| `admin/tests/sale_invoice_http_test.php` | Tests/verification |
| `admin/tests/sale_invoice_terms_test.php` | Tests/verification |
| `admin/tests/sale_invoice_test.php` | Tests/verification |
| `prod/admin.zip` | Replaced verified deployment package |
| `prod/admin/CHANGELOG.md` | Documentation / independent history |
| `prod/admin/INVOICE_EDITING.md` | Documentation / independent history |
| `prod/admin/README.md` | Documentation / independent history |
| `prod/admin/includes/invoice-order.php` | Calculated total / confirmation runtime |
| `prod/admin/includes/sale-invoice.php` | Calculated total / confirmation runtime |
| `prod/admin/js/sale-invoice.js` | Calculated total / confirmation runtime |
| `prod/admin/sale-invoice.php` | Calculated total / confirmation runtime |
| `prod/admin/tests/sale_invoice_amounts_test.php` | Tests/verification |
| `prod/admin/tests/sale_invoice_browser_test.cjs` | Tests/verification |
| `prod/admin/tests/sale_invoice_http_test.php` | Tests/verification |
| `prod/admin/tests/sale_invoice_terms_test.php` | Tests/verification |
| `prod/admin/tests/sale_invoice_test.php` | Tests/verification |
| `sbx/admin.zip` | Replaced verified deployment package |
| `sbx/admin/CHANGELOG.md` | Documentation / independent history |
| `sbx/admin/INVOICE_EDITING.md` | Documentation / independent history |
| `sbx/admin/README.md` | Documentation / independent history |
| `sbx/admin/includes/invoice-order.php` | Calculated total / confirmation runtime |
| `sbx/admin/includes/sale-invoice.php` | Calculated total / confirmation runtime |
| `sbx/admin/js/sale-invoice.js` | Calculated total / confirmation runtime |
| `sbx/admin/sale-invoice.php` | Calculated total / confirmation runtime |
| `sbx/admin/tests/sale_invoice_amounts_test.php` | Tests/verification |
| `sbx/admin/tests/sale_invoice_browser_test.cjs` | Tests/verification |
| `sbx/admin/tests/sale_invoice_http_test.php` | Tests/verification |
| `sbx/admin/tests/sale_invoice_terms_test.php` | Tests/verification |
| `sbx/admin/tests/sale_invoice_test.php` | Tests/verification |
| `wordpress-plugins/dardini-product-batches/CHANGELOG.md` | Documentation / independent history |
| `wordpress-plugins/dardini-product-batches/dardini-product-batches.php` | Calculated total / confirmation runtime |
| `wordpress-plugins/dardini-product-batches/includes/invoice-financials.php` | Calculated total / confirmation runtime |
| `wordpress-plugins/dardini-product-batches/tests/invoice_financials_test.php` | Tests/verification |
