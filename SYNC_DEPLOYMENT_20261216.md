# Local-source sync and deployment: 2026-12-16

Status: sandbox and production **directories on disk** are synchronised. Nothing
was uploaded to hosting, no migrations were applied and existing ZIPs were not
rebuilt. This report records propagation of existing local changes, not new
implementation of the earlier features.

## Prepared copies

| Local source | Destination | Added | Updated | Already matched |
| --- | --- | ---: | ---: | ---: |
| `admin/` | `sbx/admin_sbx/` | 22 | 9 | 396 |
| `admin/` | `prod/admin/` | 22 | 9 | 396 |
| `sales/` | `sbx/sales_sbx/` | 0 | 2 | 14 |
| `sales/` | `prod/sales/` | 2 | 0 | 14 |

The Admin updates include manual sale creation, pricing tiers and custom order
prices, FIFO stock, the exact message "inventory not available to do this sale",
mobile catalogue/Quick Add controls and custom invoice logo upload/selection.
Sales runtime already matched; its current batch/retry tests were synchronised.

## Deploy sandbox first, then production

1. Back up the target Admin files, installed batch plugin and WordPress database.
   Confirm existing batch setup/schema and DIMS compatibility from
   [PRODUCT_BATCH_SETUP.md](PRODUCT_BATCH_SETUP.md). This incremental sync needs
   no additional SQL migration or environment variable.
2. Install the complete current runtime from
   `wordpress-plugins/dardini-product-batches/` into the target WordPress site's
   `wp-content/plugins/dardini-product-batches/`: the main PHP file and all PHP
   files under `includes/`. Keep the plugin active and preserve ledger tables.
   The older 1.0.0/1.0.1 ZIPs lack the manual-sale implementation. No replacement
   ZIP was produced by this sync. Plugin runtime paths/hashes are in the manifest.
3. Use `sbx/admin_sbx/` for `devtest.dardinidesigns.com/admin/`; after sandbox
   checks pass, use `prod/admin/` for `dardinidesigns.com/admin/`. Actual server
   document-root filesystem paths must be confirmed on hosting. Upload these
   runtime files relative to the selected Admin directory:

   - `api/manual-sale.php`
   - `css/filters.css`
   - `css/sale-create.css`
   - `includes/sale-invoice.php`
   - `js/sale-create.js`
   - `js/wc-admin-filters.js`
   - `products.php`
   - `quick_add.php`
   - `sale-create.php`
   - `sale-dashboard.php`
   - `sale-invoice.php`
   - `templates/sale-invoice.php`

4. Preserve all target `.env`, configuration, credentials, uploads and saved
   logo/selection files under `admin/assets/`. Ensure that directory is writable
   by PHP for logo upload/selection. Do not upload `tests/`, dumps, logs,
   historical/prototype files, backups or the entire local Admin directory.
   No hosted Sales upload is needed for this sync: its changed files are tests.
5. Clear PHP OPcache and relevant browser/CDN caches. Check a phone and desktop:
   product search/filter controls, Quick Add date fields, manual-sale pricing,
   multiple products, the stock warning and correction, paid/unpaid status,
   unchanged saved catalogue/batch prices, FIFO consumption and cancellation.
   Verify invoice logo upload/selection, preview and PDF; use designated test
   records and review PHP/WooCommerce logs. On-hold sales consume stock; paying
   later must not deduct stock again. Retrying an uncertain sale must recover
   the existing order.
6. Repeat for production only after sandbox verification, then record the actual
   deployment time, target, backup reference and smoke-test results.

Rollback: hide the Make a Sale entry point or restore backed-up Admin files.
If new manual orders exist, retain the compatible plugin until their allocations
are reconciled. Do not delete ledger data or restore an old database over newer
orders. Restore other UI files from the file backup if needed.

Shared `styles/` and the WordPress plugin remain single workspace dependencies;
no separate plugin or DIMS copies exist under `sbx/` or `prod/`. DIMS code and
configuration were not changed by this sync.

## Verification and preserved differences

- 654 managed PHP/JS syntax checks passed.
- API authentication/CSRF, stock messages, retry protection, Admin/Sales batch
  behaviour, environment routing, invoice calculations and PDF fixtures passed
  against both copied environments (16 test commands).
- Four synthetic Chrome suites passed: manual sales and Quick Add/Edit Product/
  Sales controls in each environment at 320, 768, 1024 and 1440 pixels, including
  touch selection/scrolling and the exact insufficient-inventory warning.
- Shared files match local source except adjusted workspace README links and
  production Sales error suppression. Protected environment/configuration and
  data hashes were verified unchanged. Independent log entries preserve history.
- No live-store HTTP, database or migration tests were run during this sync.
  Database fixtures must be run only against their documented local services;
  tests referring to sibling apps or workspace resources use the local harness.
- `./bin/brew lgtm` was attempted but this workspace has no `bin/brew`.

## Complete changed-file inventory

Paths below are relative to the workspace. Tests are retained for local
verification and excluded from hosted uploads. No files were deleted or renamed.
The [JSON manifest](SYNC_REPORT_20261216.json) includes hashes for all managed
files and preserved files, plus exact command outcomes. Older sync manifests
remain historical.

| Action | File | Purpose |
| --- | --- | --- |
| added | `sbx/admin_sbx/.gitignore` | Ignore local environment credentials |
| added | `sbx/admin_sbx/api/manual-sale.php` | Current local shared runtime |
| added | `sbx/admin_sbx/css/sale-create.css` | Current local shared runtime |
| added | `sbx/admin_sbx/js/sale-create.js` | Current local shared runtime |
| added | `sbx/admin_sbx/sale-create.php` | Current local shared runtime |
| added | `sbx/admin_sbx/tests/dims-containers.test.cjs` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/dims_containers_proxy_test.php` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/edit_product_batches_test.php` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/environment-endpoints.test.cjs` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/environment_endpoints_test.php` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/fixtures/sale-invoice-order.php` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/manual_sale_api_test.php` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/manual_sale_browser_test.cjs` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/newsletter_status_migration_test.php` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/product_batches_browser_test.cjs` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/product_batches_database_test.php` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/product_batches_test.php` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/quick-add-batches.test.cjs` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/sale_invoice_database_test.php` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/sale_invoice_http_test.php` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/sale_invoice_test.php` | Local verification tests/fixtures |
| added | `sbx/admin_sbx/tests/schema_sync_test.php` | Local verification tests/fixtures |
| updated | `sbx/admin_sbx/README.md` | Current app documentation with environment-relative workspace links |
| updated | `sbx/admin_sbx/css/filters.css` | Current local shared runtime |
| updated | `sbx/admin_sbx/includes/sale-invoice.php` | Current local shared runtime |
| updated | `sbx/admin_sbx/js/wc-admin-filters.js` | Current local shared runtime |
| updated | `sbx/admin_sbx/products.php` | Current local shared runtime |
| updated | `sbx/admin_sbx/quick_add.php` | Current local shared runtime |
| updated | `sbx/admin_sbx/sale-dashboard.php` | Current local shared runtime |
| updated | `sbx/admin_sbx/sale-invoice.php` | Current local shared runtime |
| updated | `sbx/admin_sbx/templates/sale-invoice.php` | Current local shared runtime |
| added | `prod/admin/.gitignore` | Ignore local environment credentials |
| added | `prod/admin/api/manual-sale.php` | Current local shared runtime |
| added | `prod/admin/css/sale-create.css` | Current local shared runtime |
| added | `prod/admin/js/sale-create.js` | Current local shared runtime |
| added | `prod/admin/sale-create.php` | Current local shared runtime |
| added | `prod/admin/tests/dims-containers.test.cjs` | Local verification tests/fixtures |
| added | `prod/admin/tests/dims_containers_proxy_test.php` | Local verification tests/fixtures |
| added | `prod/admin/tests/edit_product_batches_test.php` | Local verification tests/fixtures |
| added | `prod/admin/tests/environment-endpoints.test.cjs` | Local verification tests/fixtures |
| added | `prod/admin/tests/environment_endpoints_test.php` | Local verification tests/fixtures |
| added | `prod/admin/tests/fixtures/sale-invoice-order.php` | Local verification tests/fixtures |
| added | `prod/admin/tests/manual_sale_api_test.php` | Local verification tests/fixtures |
| added | `prod/admin/tests/manual_sale_browser_test.cjs` | Local verification tests/fixtures |
| added | `prod/admin/tests/newsletter_status_migration_test.php` | Local verification tests/fixtures |
| added | `prod/admin/tests/product_batches_browser_test.cjs` | Local verification tests/fixtures |
| added | `prod/admin/tests/product_batches_database_test.php` | Local verification tests/fixtures |
| added | `prod/admin/tests/product_batches_test.php` | Local verification tests/fixtures |
| added | `prod/admin/tests/quick-add-batches.test.cjs` | Local verification tests/fixtures |
| added | `prod/admin/tests/sale_invoice_database_test.php` | Local verification tests/fixtures |
| added | `prod/admin/tests/sale_invoice_http_test.php` | Local verification tests/fixtures |
| added | `prod/admin/tests/sale_invoice_test.php` | Local verification tests/fixtures |
| added | `prod/admin/tests/schema_sync_test.php` | Local verification tests/fixtures |
| updated | `prod/admin/README.md` | Current app documentation with environment-relative workspace links |
| updated | `prod/admin/css/filters.css` | Current local shared runtime |
| updated | `prod/admin/includes/sale-invoice.php` | Current local shared runtime |
| updated | `prod/admin/js/wc-admin-filters.js` | Current local shared runtime |
| updated | `prod/admin/products.php` | Current local shared runtime |
| updated | `prod/admin/quick_add.php` | Current local shared runtime |
| updated | `prod/admin/sale-dashboard.php` | Current local shared runtime |
| updated | `prod/admin/sale-invoice.php` | Current local shared runtime |
| updated | `prod/admin/templates/sale-invoice.php` | Current local shared runtime |
| updated | `sbx/sales_sbx/tests/product_batches_test.php` | Local verification tests/fixtures |
| updated | `sbx/sales_sbx/tests/record_sale_batches_test.php` | Local verification tests/fixtures |
| added | `prod/sales/tests/product_batches_test.php` | Local verification tests/fixtures |
| added | `prod/sales/tests/record_sale_batches_test.php` | Local verification tests/fixtures |
| updated | `admin/CHANGELOG.md` | Independent sync history |
| updated | `sales/CHANGELOG.md` | Independent sync history |
| updated | `sbx/admin_sbx/CHANGELOG.md` | Independent sync history |
| updated | `sbx/sales_sbx/CHANGELOG.md` | Independent sync history |
| updated | `prod/admin/CHANGELOG.md` | Independent sync history |
| updated | `prod/sales/CHANGELOG.md` | Independent sync history |
| updated | `AGENTS.md` | Workspace sync history/instructions |
| updated | `REPOSITORY_MAP.md` | Current environment map |
| updated | `DEPLOYMENT_README.md` | Link to current incremental deployment |
| added | `SYNC_DEPLOYMENT_20261216.md` | Deployment procedure and complete changed-file inventory |
| added | `SYNC_REPORT_20261216.json` | Exact inventory, hashes and verification outcomes |
