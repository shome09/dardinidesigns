# Product batch pricing

Admin Quick Add can receive a new batch of an existing WooCommerce product at
its own selling price. The original product ID, SKU, public price and older
stock remain intact. No Composer installation is required.

For example, a product with five units at $100 can receive three new units at
$120. Its standard stock remains five units and its new batch contains three
units at $120. Sales selects which batch to sell. The website can sell only the
five standard units at the existing product price.

## Admin manual sales

In local Admin, open **Sale Dashboard → Make a Sale**. Search by product name
or SKU, add products and choose a Homeowner, Designer, Builder or Fabricator
price when available. Each line also accepts a custom unit price. The edited
price belongs only to that order; catalogue prices and saved batch prices do
not change. Duplicate additions increase the existing product quantity.

Enter customer billing information and Sale Rep, then choose **Unpaid / On
hold** (the default) or **Paid / Processing**. Shipping copies the billing
address. No payment gateway is charged. The form shows a subtotal; the order
page shows WooCommerce's confirmed total and provides invoice access.

Stock is allocated automatically by oldest receipt date, then batch ID, spanning
batches if necessary. On-hold orders consume stock immediately; recording payment
later does not deduct it again. Cancellation and restocking refunds restore the
recorded allocations. The existing Sales portal retains its explicit batch
selection and saved fixed-batch prices.

Install the current `wordpress-plugins/dardini-product-batches/` source on the
configured store before using this form; older deployment ZIPs do not contain
these additions. No new schema migration or environment settings are needed.
The Admin proxy keeps WooCommerce credentials server-side and requires an Admin
login. Plugin access requires permission to edit products and orders.

`GET /wc/v3/dardini-batches/manual-products?search=…` returns products with
selling tiers, currency and combined availability. `POST
/wc/v3/dardini-batches/manual-orders` accepts product quantities and order-only
unit prices, billing, Sale Rep, note, operation identifier and a boolean `paid`.
Omitting `paid` retains the existing paid-order behaviour. After a connection
failure, use **Retry Same Sale**: the form preserves the original payload and
operation identifier so retries recover the order without duplicating it.

Local verification:

```sh
php admin/tests/manual_sale_api_test.php
node admin/tests/manual_sale_browser_test.cjs
php wordpress-plugins/dardini-product-batches/tests/manual_validation_test.php
python3 wordpress-plugins/dardini-product-batches/tests/isolated_wordpress_test.py /path/to/local/wordpress
```

The browser test uses synthetic data. The isolated WordPress suite requires a
local MySQL connection and WooCommerce; it creates temporary tables and blocks
outgoing email and webhooks.

## Deployment

Requirements: PHP 8.1 or later, WooCommerce 9.1 or later, InnoDB tables and
WooCommerce's native product data store. Both legacy order storage and HPOS are
supported. Only simple products with managed, known, non-negative whole-number
stock support batch receipts. Variable products and custom product data stores
are excluded.

1. Back up the WordPress, Admin and DIMS databases. Pause DIMS sync workers while
   deploying the changes. Do not receive the first batch until all three
   applications have been updated.
2. In the WordPress site used by Admin and Sales, open **Plugins → Add New Plugin
   → Upload Plugin**, upload
   [`dist/dardini-product-batches-1.0.1.zip`](dist/dardini-product-batches-1.0.1.zip)
   and activate **Dardini Product Batches**. Activation creates three tables using
   that site's configured WordPress table prefix. It does not reprice products
   or convert existing inventory until a batch is first received.
3. Apply [`admin/db_migrations/20261203_product_batches.sql`](admin/db_migrations/20261203_product_batches.sql)
   to the database selected by Admin's existing `ADMIN_ENV` configuration.
   The existing `dd_quick_add_items` table must already exist. This adds
   `batch_mode`, `batch_id` and `publish_operation_id` without changing saved
   pending items.
4. For hosted **MariaDB 10.6.2 or later**, import the complete
   [`dims/migrations/manual/20261209_batch_inventory_mariadb.sql`](dims/migrations/manual/20261209_batch_inventory_mariadb.sql)
   into the **DIMS database**, using phpMyAdmin Import or its SQL tab. This new
   file encodes each complete trigger definition before preparation, so internal
   semicolons cannot split it. It uses no `DELIMITER` commands and includes all
   five guards. The supplied hosting exports report MariaDB 12.3.4. It adds cached
   ownership/revision fields and prevents incompatible stock movements. Existing
   rows are preserved, and the complete file can be rerun after a partial import.
   The database account needs trigger-creation privileges.

   For **MySQL**, use the older delimiter-aware
   [`manual/20261203_batch_inventory.sql`](dims/migrations/manual/20261203_batch_inventory.sql)
   with a client that honours its delimiter commands. The new encoded import is
   MariaDB-specific. MariaDB's prepared-statement support is documented in its
   [PREPARE reference](https://mariadb.com/docs/server/reference/sql-statements/prepared-statements/prepare-statement).
5. Deploy the Admin, Sales and DIMS file changes listed below. Preserve existing
   `.env` files, WooCommerce credentials, database settings and authentication
   configuration. There are no new environment variables. Admin and Sales must
   use the same WooCommerce site. Their WooCommerce REST credentials need
   read/write access associated with a user allowed to edit products and orders.
6. Keep the existing WooCommerce product webhooks and DIMS sync workers enabled,
   then resume the workers. DIMS mirrors aggregate stock after webhook delivery
   or its existing WooCommerce import. Its cost/price fields remain bookkeeping
   references for tracked products.
7. Verify with a test product: receive a new batch, confirm the base product
   price is unchanged, record a sale from that batch and cancel the order.
   Confirm only the chosen batch was consumed and restored. Confirm the public
   storefront offers only standard stock.

The two SQL migrations were applied and rerun successfully against the local
Admin and DIMS databases during implementation. The deployment ZIP has been
prepared; it still needs uploading and activation in the configured WooCommerce
site. Existing local configuration values have been preserved.

## Product page fix in version 1.0.1

Version 1.0.0 incorrectly treated the second argument to WooCommerce's
`woocommerce_product_backorders_allowed` filter as a product object. WooCommerce
passes a numeric product ID there. Opening a batch-managed product page could
therefore fail with `Call to a member function get_id() on int` at
`includes/integration.php` line 251.

Upload `dist/dardini-product-batches-1.0.1.zip` through WordPress's plugin upload
screen and choose **Replace current with uploaded**. If using the hosting file
manager instead, replace the existing plugin's `includes/integration.php` with
`wordpress-plugins/dardini-product-batches/includes/integration.php` from this
workspace. The full ZIP also updates the displayed plugin/API version.
No SQL migration or inventory conversion is needed for this fix. Keep the batch
metadata, quantities, prices and operation records in place. Clear the hosting
PHP opcode cache if it continues executing the old file after replacement.

The regression test now calls the real WooCommerce backorders method and renders
the native product purchase form. It checks that public backorders remain blocked
for tracked products, the quantity limit uses standard stock and untracked/internal
product settings are preserved.

## Using Quick Add and Sales

- Select an existing product in **Admin → Quick Add**. Leave **New batch with
  separate price** unchecked to replenish standard stock at its existing price.
- Check it to unlock the price. Enter a positive price with up to two decimal
  places, a whole-number quantity, date and optional container number. Save the
  pending item, then click **Add to WooCommerce**. Each publication creates one
  separately priced batch under the same product. Editing a pending batch keeps
  its entered price; switching back to standard mode restores the product price.
- In **Admin → Edit Product**, the **Product Batches** table shows the batch
  price, container, received date and received/remaining/available quantities.
  The combined stock total is a shaded read-only text field without number
  controls for tracked products. Submitted changes to that total are ignored. The standard
  product price stays separate from fixed batch prices.
- In **Sales → Product details → Record Sale**, select a batch explicitly.
  Standard stock keeps the existing role/custom price options. A separate batch
  uses its saved selling price; custom/role price controls are disabled for it.
  Each order uses one batch. Use another order to sell from a second batch.
- WooCommerce order items retain their batch ID and unit price. Cancellation,
  quantity changes and restocking refunds affect the original allocation.
  Money-only refunds do not restore stock. Existing orders created before batch
  tracking restore to standard stock.
- Once tracked, aggregate stock cannot be edited directly. Use Quick Add for
  receipts or the **Batch-managed inventory** panel in WooCommerce's product
  inventory settings for a signed quantity adjustment with a reason. Batch
  prices are immutable; receive another batch for a different price.
- DIMS keeps descriptive fields and bookkeeping costs editable through its
  existing controls, but tracked quantities and sales must go through the
  batch-aware Admin/Sales workflow. SQL guards also protect legacy DIMS mutation
  paths. Old queued DIMS updates omit price, stock management, quantity and stock
  status when the live WooCommerce product is batch managed.

The new mode stays unavailable if the plugin cannot be reached. Tracked Sales
products fail closed during a batch service outage. Public checkout stock
reservations use standard stock, so private batches cannot be reserved at the
base product price.

## Retrying an uncertain result

If publication times out, retry **Add to WooCommerce on the same pending item**.
Its operation ID is saved before the request and reused. The item cannot be
edited or deleted after publication starts, so a retry can recover the original
receipt without receiving stock twice. Do not create a replacement pending item.

Likewise, if a Sales order cannot be confirmed, retry the preserved form with
the same values. It retains the operation ID and can recover a sale even if the
original request exhausted the batch. Changing the payload while reusing its
operation ID returns a conflict. A successful retry returns the existing order.

For an item that cannot be reconciled, inspect the saved operation ID and
WooCommerce batch operation record before making any manual database changes.
Do not clear operation IDs to bypass an unknown outcome.

## API

The plugin extends the authenticated WooCommerce REST API. It uses existing
WooCommerce REST authentication over HTTPS; credentials stay on the application
servers. Read requests require `edit_products`; writes also require
`edit_shop_orders`. These endpoints are not public storefront endpoints.

| Method | Path under `/wp-json/wc/v3/` | Purpose |
| --- | --- | --- |
| GET | `dardini-batches?product_ids=123,456` | Eligibility, prices and batch quantities; up to 100 product IDs |
| POST | `dardini-batches/receipts` | Receive `new_batch` or `standard` stock |
| POST | `dardini-batches/orders` | Create one batch sale with native WooCommerce order handling |
| POST | `dardini-batches/adjustments` | Adjust a chosen batch quantity with a reason |

Example receipt JSON:

```json
{
  "operation_id": "unique-receipt-operation-0001",
  "product_id": 123,
  "mode": "new_batch",
  "quantity": 3,
  "price": "120.00",
  "container": "CONTAINER-001",
  "added_date": "2026-12-03"
}
```

All writes require a stable operation ID. Repeating the same operation and
payload returns its original response. A different payload with the same ID
returns HTTP 409. Validation returns 400, insufficient stock/conflicts return
409 and an unavailable service returns 503. The order endpoint enforces a fixed
batch's saved price on the server regardless of submitted line amounts.

Authenticated product REST responses include `dardini_batches` for tracked
products. Product metadata stores `_dardini_batch_managed` and a monotonically
increasing `_dardini_batch_revision`. Do not edit these ownership fields by hand.
DIMS uses revisions to ignore older snapshots.

## Files changed

| Area | Files | Change |
| --- | --- | --- |
| WordPress plugin | `wordpress-plugins/dardini-product-batches/dardini-product-batches.php`, `includes/{validation,store,product-data-store,integration,api}.php` | Installation, batch ledger, REST endpoints, public stock isolation and native order lifecycle integration |
| Plugin tests | `wordpress-plugins/dardini-product-batches/tests/{validation_test,wordpress_test,concurrent_sale}.php`, `isolated_wordpress_test.py` | Validation, reservations, lifecycle, idempotency and concurrent sale tests |
| Admin interface | `admin/quick_add.php`, `admin/js/quick-add-batches.js`, `admin/edit-product.php` | Explicit batch mode, batch labels and live batch quantities/prices in the product editor |
| Admin services | `admin/includes/product-batches.php`, `admin/api/{product-batches,quick-add-items,add-to-woocommerce,quick-add-product}.php` | Validation, CSRF, plugin proxy, safe publication/retry and legacy route protection |
| Admin schema/docs/tests | `admin/db_migrations/20261203_product_batches.sql`, `admin/README.md`, `admin/tests/product_batches_test.php`, `product_batches_database_test.php`, `quick-add-batches.test.cjs`, `product_batches_browser_test.cjs`, `edit_product_batches_test.php` | Schema, deployment reference and regression checks |
| Sales | `sales/includes/product-batches.php`, `sales/includes/product-row.php`, `sales/product-details.php`, `sales/record-sale.php`, `sales/ajax/get_products.php` | Authenticated batch selection, fixed prices and retryable batch orders |
| Sales tests | `sales/tests/product_batches_test.php`, `sales/tests/record_sale_batches_test.php` | Selection, pricing, outages and retries |
| DIMS ownership | `dims/includes/batch_inventory.php`, `dims/config.php`, `dims/migrations/20261203_batch_inventory.sql` | Ownership cache, revision handling and SQL guards |
| DIMS sync | `dims/woocommerce_sync.php`, `dims/api/woocommerce_webhook.php`, `dims/sync_woocommerce_products.php` | Protect batch-owned prices/stock and mirror aggregate quantities |
| DIMS interface/mutations | `dims/{edit_stock,adjust_stock,mark_sold_stock,inventory}.php`, `dims/api/{update_sale,quick_add_inventory,insert_freight_to_inventory}.php` | Explain ownership and block incompatible stock movements |
| DIMS tests | `dims/tests/batch_inventory_test.php`, `dims/tests/batch_inventory_database_test.php` | Metadata, stale snapshots, SQL guards and outgoing payload tests |
| Manual SQL imports | `dims/migrations/manual/20261209_batch_inventory_mariadb.sql`, `dims/migrations/manual/20261203_batch_inventory.sql` | Encoded import for MariaDB and delimiter-aware fallback for MySQL |
| Deployment | `PRODUCT_BATCH_SETUP.md`, `dist/dardini-product-batches-1.0.1.zip` | Setup instructions and plugin upload package |

## Verification

From the workspace root:

```sh
php wordpress-plugins/dardini-product-batches/tests/validation_test.php
php admin/tests/product_batches_test.php
php admin/tests/edit_product_batches_test.php
php admin/tests/product_batches_database_test.php
node --test admin/tests/quick-add-batches.test.cjs
node admin/tests/product_batches_browser_test.cjs
php sales/tests/product_batches_test.php
php sales/tests/record_sale_batches_test.php
php dims/tests/batch_inventory_test.php
php dims/tests/batch_inventory_import_test.php
php dims/tests/batch_inventory_database_test.php
python3 wordpress-plugins/dardini-product-batches/tests/isolated_wordpress_test.py /path/to/local/wordpress
DARDINI_TEST_HPOS=yes python3 wordpress-plugins/dardini-product-batches/tests/isolated_wordpress_test.py /path/to/local/wordpress
```

Database checks require the local databases and applied migrations. Admin uses a
connection-local temporary table; DIMS rolls back its fixtures and uses a local
WooCommerce mock. Browser checks need installed Chrome and use synthetic pages,
without contacting WooCommerce. The WordPress wrapper creates a separate random
table prefix in the local database, exercises real WooCommerce and removes its
test tables afterwards. It does not activate plugins in the existing site.

The supplied Homebrew check `./bin/brew lgtm` is unavailable in this PHP
workspace because it has no `bin/brew` executable. Use PHP syntax checks and the
targeted checks above.

## Disabling or rolling back

Keep the plugin active while any tracked product remains for sale. Deactivating
it through WordPress deliberately sets tracked listings to draft; reactivation
restores their previous listing statuses. Do not delete the plugin files while
it is active or remove its metadata/tables. Doing so would bypass that protection.

Rolling back only the portal code does not merge batches back into standard
stock. Reconcile outstanding allocations and restore a database backup as a
coordinated maintenance operation if a complete rollback is needed. Preserve
batch and operation records for order reconciliation.

## MariaDB import recovery

If phpMyAdmin error 1064 shows a trigger ending immediately after `SIGNAL`, the
SQL client split an unfinished trigger body. Use the **new filename**
`20261209_batch_inventory_mariadb.sql` linked above. Import it in full into the
DIMS database. It carries all five original guard bodies as encoded statements
and creates/replaces their definitions without changing stock or sales records.
Check installation with:

```sql
SHOW TRIGGERS WHERE `Trigger` LIKE 'dims_batch_%';
```

The result should include stock update/delete and sales insert/update/delete.
The regression test reproduces error 1064 with the truncated statement, then
checks semicolon-split transport, exact decoded guard bodies, all five guards,
allowed bookkeeping/sync operations and repeat imports in a disposable local
database. On a MySQL test server it executes the decoded bodies directly because
MySQL does not support preparing `CREATE TRIGGER`; native MariaDB preparation is
exercised only when the test runs on MariaDB.
