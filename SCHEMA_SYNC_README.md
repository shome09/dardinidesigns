# SBX and production schema sync

Prepared: **2026-12-09 17:12:11 IST (UTC+05:30)**

The supplied exports were compared against the actual local Admin table
structure and the WordPress batch plugin 1.0.1 installation schema. These are
migration files to import, not full database replacements. Nothing was connected
to or applied on SBX/production.

## Confirmed differences

| Structure | Production export | SBX export | Result after migration |
| --- | --- | --- | --- |
| `dd_contact_entries` | Matches | Matches | Unchanged |
| `dd_dardini_newsletter.status` | Missing | Present | Present; historical production rows default to `new` |
| `dd_quick_add_items.batch_mode` | Missing | Present | Present; historical production rows default to `0` |
| `dd_quick_add_items.batch_id` | Missing | Present | Present; historical production rows default to `NULL` |
| `dd_quick_add_items.publish_operation_id` | Missing | Present | Present; historical production rows default to `NULL` |
| `dd_sale_invoice_drafts` | Missing | Missing | Created |
| `dd_dardini_batch_stock` | Missing | Matches plugin | Created in production; existing SBX ledger unchanged |
| `dd_dardini_batch_allocations` | Missing | Matches plugin | Created in production; existing SBX allocations unchanged |
| `dd_dardini_batch_operations` | Missing | Matches plugin | Created in production; existing SBX retry records unchanged |

The existing Quick Add/newsletter primary keys, auto-increment and indexes already
match the local requirements. The exports' legacy integer display widths do not
require storage changes. Shared WordPress table columns match between the
exports; plugin-specific Redirection/LiteSpeed tables differ by installed plugins
and are intentionally left alone. Sales has no additional direct SQL tables to
migrate: batch orders and allocations belong to the WooCommerce/WordPress site.

The local Admin database is a smaller application database, not a full WordPress
copy. Its four application tables are the reference for the Admin migration.
WordPress ledger tables are handled separately to avoid putting them into an
Admin-only database when the two databases are separate.

## SBX: import one Admin bundle

1. Back up the selected database before importing, even if earlier migrations
   have already run. In phpMyAdmin, select **`u248707046_kA70y`**, corresponding
   to the supplied SBX export and the configured `SBX_DB_NAME`.
2. Import this **complete file**:
   [20261209_sync_admin_schema.sql](sbx/admin_sbx/db_migrations/20261209_sync_admin_schema.sql).
3. For the supplied SBX schema, the only structural change is creating
   `dd_sale_invoice_drafts`. Existing newsletter status, batch fields, stock,
   allocations and operation IDs remain unchanged.
4. Keep Dardini Product Batches 1.0.1 active. SBX already has its three ledger
   tables; no separate WordPress table migration is needed there.
5. Run the verification queries below and the smoke tests in
   [DEPLOYMENT_README.md](DEPLOYMENT_README.md).

## Production: Admin bundle plus WordPress batch tables

1. Back up the database, pause stock sync workers and deploy during a quiet
   period. In phpMyAdmin, select **`u248707046_ddesigns_wp`**, corresponding to
   the supplied production export and the configured `PROD_DB_NAME`.
2. Import this **complete file**:
   [20261209_sync_admin_schema.sql](prod/admin/db_migrations/20261209_sync_admin_schema.sql).
   It creates invoice drafts and adds only the missing newsletter/Quick Add fields.
3. In the **WordPress database**, import
   [20261209_create_wordpress_batch_tables.sql](prod/db_migrations/20261209_create_wordpress_batch_tables.sql).
   For the supplied production setup, WordPress and Admin tables are in the same
   database, so keep that database selected. If the live site was reconfigured
   since export, verify its `wp-config.php` database and prefix first. This file
   targets the supplied WordPress prefix **`dd_`**.
4. Install/activate [Dardini Product Batches 1.0.1](dist/dardini-product-batches-1.0.1.zip)
   or replace the existing version through WordPress. SQL table creation does
   **not** register stock hooks, set WordPress plugin options, create batches or
   enable batch pricing. Plugin activation also creates/verifies these same
   tables, so step 3 is optional if normal activation completes successfully.
5. Run the verification queries below, resume workers after the application and
   DIMS prerequisites are in place, then perform the deployment smoke tests.

## Import behaviour

- The identical Admin bundle is also available in
  [the local migration folder](admin/db_migrations/20261209_sync_admin_schema.sql).
  It combines the four earlier feature migrations, so use this bundle **instead
  of** manually importing those four files. Running both is safe but unnecessary.
- Files use `CREATE TABLE IF NOT EXISTS` and information-schema checks before
  adding columns. They can be rerun after a partial import or an earlier release.
  No stored procedures or `DELIMITER` commands are needed.
- Existing invoice text, Quick Add items, newsletter values, batch quantities,
  prices, allocations and operation IDs are preserved. Missing columns receive
  their documented defaults. No product metadata, stock, orders or WordPress
  options are updated, and no business data is copied between environments.
- Existing tables are not rebuilt, renamed, dropped, converted to another engine
  or globally reindexed. DDL can commit independently; an SQL `ROLLBACK` cannot
  undo these changes. Restore from the backup only after reconciling any orders
  or stock movements recorded since that backup.
- These files were generated from the supplied exports. If an existing table
  has drifted since export, rerun the preflight/verification rather than forcing
  a destructive schema replacement. The supplied full exports remain unchanged.
- DIMS uses its own schema and is outside these exports. Its ownership migration
  and code prerequisites remain in [PRODUCT_BATCH_SETUP.md](PRODUCT_BATCH_SETUP.md).

## Verification queries

Run against the selected target database after migration:

```sql
SELECT DATABASE();

SHOW COLUMNS FROM dd_dardini_newsletter LIKE 'status';
SHOW COLUMNS FROM dd_quick_add_items LIKE 'batch_mode';
SHOW COLUMNS FROM dd_quick_add_items LIKE 'batch_id';
SHOW COLUMNS FROM dd_quick_add_items LIKE 'publish_operation_id';
SHOW CREATE TABLE dd_sale_invoice_drafts;

SHOW CREATE TABLE dd_dardini_batch_stock;
SHOW CREATE TABLE dd_dardini_batch_allocations;
SHOW CREATE TABLE dd_dardini_batch_operations;
```

Each of the first four `SHOW COLUMNS` queries must return one row. All seven
application/ledger tables must exist in the supplied shared database after the
WordPress migration/activation. Confirm the plugin is active in WordPress and
check batch receipt/sale/cancellation and invoice save/download using designated
test records. Preserve and compare existing row counts before and after import;
schema changes do not receive or sell inventory.

## Local test evidence

The test imported all **70 production tables** and all **67 SBX tables** into
separate disposable local databases. It then inserted synthetic pending items,
newsletters and existing SBX batch allocations/operations, applied the migrations
repeatedly and checked:

- All four Admin table column definitions match the actual local database.
- Existing test records and existing SBX ledger definitions/data stay intact.
- The production batch ledger schema and indexes match the existing SBX schema.
- Saved invoice drafts survive repeat migration execution.
- Unrelated WordPress/plugin table definitions remain unchanged.

The disposable databases were removed. The local Admin application's real data
was only read for schema comparison; its tables were not migrated by these tests.
No production or SBX service/database connections were made.

To repeat with the local database service running:

```sh
php admin/tests/schema_sync_test.php
```

[SCHEMA_SYNC_REPORT.json](SCHEMA_SYNC_REPORT.json) records source export hashes,
differences, migration hashes and validation results. The previously created
Admin/Sales ZIP archives remain unchanged and are still outdated; deploy the
updated folders and SQL files, not those archives.
