# Admin and Sales deployment README

Prepared: **2026-12-09 16:25:37 IST (UTC+05:30)**  
Time zone: **Asia/Kolkata**  
Status: local source and environment folders synchronised; **not deployed to hosting**.

Schema review updated: **2026-12-09 17:12:48 IST (UTC+05:30)**.
The newly supplied exports were compared with the actual local schema. See
[SCHEMA_SYNC_README.md](SCHEMA_SYNC_README.md) for exact per-environment imports.

## Current incremental sync: 2026-12-16

The newer local-source sync is documented in
[SYNC_DEPLOYMENT_20261216.md](SYNC_DEPLOYMENT_20261216.md), with exact file actions
and hashes in [SYNC_REPORT_20261216.json](SYNC_REPORT_20261216.json).
Use that guide for manual sales, inventory warnings, mobile catalogue updates
and custom invoice logos. The counts and package instructions below describe
the older 9 December release. No existing ZIP was rebuilt by the newer sync.

## Release contents and destinations

| Source | Prepared SBX folder | Prepared production folder | Live URL path |
| --- | --- | --- | --- |
| `admin/` | `sbx/admin_sbx/` | `prod/admin/` | `/admin/` |
| `sales/` | `sbx/sales_sbx/` | `prod/sales/` | `/sales/` |

SBX is configured for `https://devtest.dardinidesigns.com`; production is configured
for `https://dardinidesigns.com`. The `_sbx` names identify local copies: upload
contents into the existing `/admin` and `/sales` directories in the corresponding
site's document root. Do not create public `/admin_sbx`, `/sales_sbx`, `/sbx` or
`/prod` paths; the existing login redirects and asset/API paths use `/admin` and
`/sales`.

This sync includes separately priced product batches and batch details in Edit
Product, Sales batch selection, the iPhone container selection fix, invoice
preview/download/drafts with a complete bundled PDF runtime, newsletter status
updates and current product filtering. Pricing-lead actions, follow-up status
updates and media uploads now derive their WordPress endpoint from the existing
`WC_STORE_URL` configuration in every environment.

| Prepared folder | Added files | Updated files | Already matched |
| --- | ---: | ---: | ---: |
| `sbx/admin_sbx` | 333 | 8 | 61 |
| `sbx/sales_sbx` | 0 | 0 | 14 |
| `prod/admin` | 337 | 15 | 50 |
| `prod/sales` | 1 | 7 | 6 |

Most added Admin files are the bundled PDF library and fonts (325 files per
Admin copy). The library includes its internal `vendor` dependencies and licences;
**do not run Composer on the server or omit those dependencies**. SBX Sales
already matched the local runtime and did not need changes.

The complete file inventory, hashes, changed paths and exclusions are in
[DEPLOYMENT_SYNC_REPORT.json](DEPLOYMENT_SYNC_REPORT.json). `managed_files` lists
the release runtime, documentation and schema files. `added` and `updated` list
changes relative to the imported environment copies, not relative to a live
server inspection.

## Preserved configuration and exclusions

The sync verified all 34 protected configuration/archive hashes without changing
them. Preserve each environment's existing `.env`, `.env.example`, `.htaccess`,
`db.php`, `config.php`, `wc_admin_config.php`, `wp_media_config.php` and
`wc_sales_config.php` wherever present. In particular, retain `ADMIN_ENV=sandbox`
in SBX and `ADMIN_ENV=production` in production, along with their existing
Azure/OAuth settings, database credentials, WooCommerce/media credentials and
DIMS URL/token settings. Local remains `ADMIN_ENV=local`.

Historical `admin 2/` and `sales (1)/` copies were not changed.

Production Sales explicitly disables browser error output in `index.php`,
`products.php` and `product-details.php`; these are intentional differences from
local/SBX. Other managed runtime files match local exactly. Existing environment
configuration remains outside the parity comparison.

Do not upload database dumps, `db_dump/`, `mysql-schema.sql`, credential backups,
`*.bak*`, `*-old*`, `*-messed*`, alternate Quick Add prototypes, `.DS_Store`,
diagnostic `test-*` PHP pages, test directories, uploads, logs, caches or archives.
Tests remain in the local source tree. Existing excluded and destination-only
files were preserved on disk; this sync did not delete them.

**Existing ZIP files were not rebuilt.** This includes the root Admin/Sales ZIPs
and `prod/admin.zip` / `prod/sales.zip`. They are not deployment packages for this
sync. Deploy from the updated folders and the changed-file inventory.

## Deployment steps: SBX first, then production

1. Back up the target site's Admin/Sales directories, configuration, Admin
   database, WordPress database and any connected DIMS database. Record the
   backup location. Deploy during a quiet period; pause stock sync workers while
   installing dependencies and schema changes.
2. Confirm PHP 8.1 or later with MySQLi, cURL, DOM and MBString. GD is recommended
   for PDF images. Confirm WooCommerce 9.1 or later, InnoDB tables and the native
   product data store for batch products. Batch products must be simple products
   with managed whole-number stock.
3. Confirm DIMS is already batch-aware before enabling batch receipts or Sales
   batch orders. This Admin/Sales sync does **not** deploy or alter DIMS. If it
   needs upgrading, follow the DIMS code and schema steps in
   [PRODUCT_BATCH_SETUP.md](PRODUCT_BATCH_SETUP.md) as a separate prerequisite.
   For hosted MariaDB, use the new delimiter-independent
   [DIMS import](dims/migrations/manual/20261209_batch_inventory_mariadb.sql)
   linked there, rather than submitting a truncated trigger body. Keep the existing product
   webhooks and DIMS API tokens configured for the same environment.
4. In the target WordPress site, upload
   [Dardini Product Batches 1.0.1](dist/dardini-product-batches-1.0.1.zip) and
   activate it, or choose **Replace current with uploaded** if replacing 1.0.0.
   Version 1.0.1 fixes the product-page backorders crash. Do not remove batch
   metadata or ledger tables. Keep the plugin active for tracked listings.
5. In phpMyAdmin or the MySQL client, select the **Admin database for the target
   environment**, run `SELECT DATABASE();` to verify the selection and take its
   backup before importing the target Admin folder's complete
   `db_migrations/20261209_sync_admin_schema.sql` bundle. This replaces the four
   separately listed earlier feature migrations and can be rerun safely.

   The supplied SBX schema already has newsletter status and the three Quick Add
   batch fields; its only missing Admin structure is `dd_sale_invoice_drafts`.
   Production needs those four fields and the invoice table. Production also
   lacks the three WordPress batch ledger tables: normal plugin activation in
   step 4 creates them, or import
   [20261209_create_wordpress_batch_tables.sql](prod/db_migrations/20261209_create_wordpress_batch_tables.sql)
   into the production WordPress database before activation. This SQL does not
   activate the plugin or receive stock. SBX already has these three tables.

   The supplied exports use a shared Admin/WordPress database and prefix `dd_`.
   Follow [SCHEMA_SYNC_README.md](SCHEMA_SYNC_README.md) for exact database names,
   verification queries and separate-database guidance. Do not import the full
   schema exports over the live database or run unrelated migration scripts.
   These files were tested locally, **not applied to SBX or production**.
6. Upload the `added` and `updated` files listed for the selected environment in
   the sync report, preserving their paths relative to its Admin/Sales folder.
   SBX Admin goes into the SBX site's `/admin`; production Admin goes into the
   production site's `/admin`; Sales goes into that site's `/sales`.
   Include the entire newly supplied `admin/lib/` tree, invoice template/emblem,
   batch helpers and JavaScript. Do not overwrite the protected configuration
   files or the server's live data. Do not use a destructive mirror/delete option.
7. Confirm Admin and Sales use the same environment's WooCommerce site. Verify
   Admin's existing media credentials apply to that site. The new routing uses
   the selected configuration, not a hardcoded development hostname. Verify the
   selected DIMS API URL/token are configured; tokens remain server-side.
8. Clear PHP OPcache/reload PHP through the hosting control panel as appropriate.
   Purge any page/CDN caches for the changed Admin/Sales pages. Quick Add's
   container script has a file-version query parameter to refresh phone caches.
9. Resume workers and perform the smoke tests below on SBX. Only repeat these
   steps for production after SBX checks pass. Record the actual deployment time,
   target and backup reference separately; the timestamp above is preparation
   time, not evidence of a live deployment.

## Smoke tests after each deployment

Use designated test records and record their IDs for cleanup.

- Sign in to Admin and Sales through Azure, follow the return redirects, reload
  an authenticated page and log out. Verify the site's host remains correct.
- Browse product groups and category filters in Admin and Sales. Confirm the
  active product group remains selected while filtering.
- Open pricing leads, update a follow-up status and change a newsletter status.
  Confirm requests use the target site's host and the status persists on reload.
- Upload a test image and confirm it is created in the target WordPress media
  library, not the other environment.
- In both Quick Add create and edit forms, tap a container on an iPhone, scroll
  the suggestions without selecting accidentally and check keyboard selection
  on desktop. Confirm the saved container number and details.
- Receive a separate batch of a designated product at a different price. Verify
  the original price remains unchanged, Edit Product shows each batch's price
  and quantities, and the combined quantity is a shaded read-only text field without spinner
  controls. Saving product details must not change batch-managed stock. Retry the same pending
  item after an uncertain result rather than creating another receipt.
- In Sales, choose the new batch and confirm its fixed price. Standard stock
  should retain role/custom price choices. Cancel the test order or issue a
  restocking refund and confirm only the original batch is restored.
- Confirm public checkout offers only standard stock, even when private batches
  remain. Confirm DIMS mirrors aggregate stock without pushing a price/quantity
  overwrite back to WooCommerce.
- Open the green Print action, update the invoice preview, save and reload its
  draft and download a valid PDF. Confirm quantities, currency, totals and layout.
- Check PHP and WooCommerce logs for errors, failed webhooks or failed sync jobs.

## Verification performed locally

The checks use fixtures and synthetic browser pages; they do not contact live
SBX/production services, log in to their sites or execute their configurations.
The shared local test harness can target each copied runtime through
`DARDINI_ADMIN_TEST_ROOT` and `DARDINI_SALES_TEST_ROOT`.

- Syntax checks passed for **582 managed PHP files** and **24 JavaScript files**
  across the target copies.
- Environment routing checks for server/browser pricing actions, follow-up
  updates and media uploads, including a WordPress installation in a subdirectory.
- Batch validation, Edit Product display/outage/save handling, Sales price and
  retry handling, container touch/cancel/reset/keyboard behaviour and PDF generation
  against local, SBX and production copies.
- Browser touch selection and scrolling in both Quick Add forms, batch controls
  and layouts at 320, 768, 1024 and 1440 pixels for all three copies.
- The newsletter migration was exercised against an isolated fixture table in
  the **local** database, including an older schema, repeat execution and record
  preservation; the fixture table was removed.
- Configuration/archive hashes and managed-file parity verified after copying.

Example checks against the production **folder copy**, without live requests:

```sh
php admin/tests/environment_endpoints_test.php prod/admin
DARDINI_ADMIN_TEST_ROOT="$PWD/prod/admin" node --test admin/tests/environment-endpoints.test.cjs admin/tests/dims-containers.test.cjs admin/tests/quick-add-batches.test.cjs
DARDINI_ADMIN_TEST_ROOT="$PWD/prod/admin" php admin/tests/edit_product_batches_test.php
DARDINI_ADMIN_TEST_ROOT="$PWD/prod/admin" php admin/tests/sale_invoice_test.php --pdf
DARDINI_SALES_TEST_ROOT="$PWD/prod/sales" php sales/tests/record_sale_batches_test.php
DARDINI_ADMIN_TEST_ROOT="$PWD/prod/admin" DARDINI_SALES_TEST_ROOT="$PWD/prod/sales" node admin/tests/product_batches_browser_test.cjs
```

For SBX, substitute `sbx/admin_sbx` and `sbx/sales_sbx`. Chrome is required only
for browser checks. The supplied Homebrew command `./bin/brew lgtm` is unavailable
because this PHP workspace has no `bin/brew`; the PHP/JavaScript and fixture checks
above provide the applicable verification.

## Rollback

Restore the previous application files from the backup while keeping the target
configuration in place. Do not remove batch metadata, operation IDs or ledger
records, and do not deactivate/delete the batch plugin to bypass an error.
Deactivation deliberately pauses tracked product listings. If new batch sales or
receipts occurred, reconcile them before attempting a coordinated database
restore; do not restore an old database over new orders. Additive Admin schema
fields/tables can remain during a code rollback. Do not drop them automatically.

## Changed-file inventory

Paths below are relative to each prepared folder. The JSON report contains all
325 bundled library paths and their hashes; they are grouped here for readability.

### `sbx/admin_sbx`

Updated:

- `edit-product.php`
- `README.md`
- `api/upload-image.php`
- `auth.php`
- `js/pricing-lead-filters.js`
- `oauth-callback.php`
- `pricing-leads.php`
- `sale-dashboard.php`

Added:

- `assets/invoice-emblem.svg`
- `db_migrations/20261123_local_admin_features.sql`
- `db_migrations/20261202_sale_invoice_drafts.sql`
- `db_migrations/20261203_product_batches.sql`
- `db_migrations/20261209_newsletter_status.sql`
- `db_migrations/20261209_sync_admin_schema.sql`
- `sale-invoice.php`
- `templates/sale-invoice.php`

Added bundled runtime: `lib/` (325 files, including fonts, licences and internal dependencies).


### `sbx/sales_sbx`

Already matched; no application files changed.

### `prod/admin`

Updated:

- `README.md`
- `api/add-to-woocommerce.php`
- `api/newsletter-subscribers-api.php`
- `api/quick-add-items.php`
- `api/quick-add-product.php`
- `api/upload-image.php`
- `auth.php`
- `edit-product.php`
- `js/dims-containers.js`
- `js/pricing-lead-filters.js`
- `oauth-callback.php`
- `pricing-leads.php`
- `products.php`
- `quick_add.php`
- `sale-dashboard.php`

Added:

- `api/product-batches.php`
- `assets/invoice-emblem.svg`
- `db_migrations/20261123_local_admin_features.sql`
- `db_migrations/20261202_sale_invoice_drafts.sql`
- `db_migrations/20261203_product_batches.sql`
- `db_migrations/20261209_newsletter_status.sql`
- `db_migrations/20261209_sync_admin_schema.sql`
- `includes/product-batches.php`
- `includes/sale-invoice.php`
- `js/quick-add-batches.js`
- `sale-invoice.php`
- `templates/sale-invoice.php`

Added bundled runtime: `lib/` (325 files, including fonts, licences and internal dependencies).


Preserved destination-only legacy files: `js/product-categories-old.js`, `wc_admin_api-old.php`. They are outside the release manifest.

### `prod/sales`

Updated:

- `ajax/get_products.php`
- `includes/product-row.php`
- `index.php`
- `login.php`
- `product-details.php`
- `products.php`
- `record-sale.php`

Added:

- `includes/product-batches.php`


### Shared local source changes

`admin/pricing-leads.php`, `admin/js/pricing-lead-filters.js` and
`admin/api/upload-image.php` now derive environment URLs instead of using a fixed
host. `admin/db_migrations/20261209_newsletter_status.sql` is the additive schema
upgrade. Fixture tests were added for these changes, and the existing local test
harness was adapted to verify each environment copy without loading its secrets.
The test harness changes are not copied into deployment runtime folders.

### Schema follow-up files

- `admin/db_migrations/20261209_sync_admin_schema.sql` and identical copies in
  both prepared Admin folders: one repeat-safe Admin convergence bundle.
- `prod/db_migrations/20261209_create_wordpress_batch_tables.sql`: the missing
  production WordPress-owned ledger tables; plugin activation remains required.
- `SCHEMA_SYNC_README.md` and `SCHEMA_SYNC_REPORT.json`: exact export comparison,
  import instructions and isolated local migration test results.
- `admin/tests/schema_sync_test.php`: tests both complete supplied schema snapshots
  in disposable local databases without contacting remote environments.
