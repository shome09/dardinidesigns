# Quick Add Deployment Guide

## Changed files

The complete feature release contains the following files.

### Admin countertop changes

- `admin/add-product.php`: stock quantity, container ID and default slab
  specifications.
- `admin/products.php`: product ordering and display changes.
- `admin/wc_admin_api.php`: product prioritisation support.

### DIMS filters and navigation

- `dims/includes/container_filter.php`: shared searchable container selector.
- `dims/inventory.php`: container filtering and missing-product notice.
- `dims/shipping_freight.php`: freight container filter.
- `dims/tracking/dashboard.php`: tracking container filter.
- `dims/tracking/includes/functions.php`: tracking filter query support.
- `dims/dashboard.php`: Quick Add dashboard link.
- `dims/includes/navigation.php`: Quick Add navigation entry.

### Quick Add workflow

- `dims/quick_add_inventory.php`: responsive interface, tabs, searching,
  pagination and inventory insertion.
- `dims/api/quick_add_inventory.php`: create, edit, delete and inventory
  insertion API.
- `dims/migrations/20261028_mobile_inventory_quick_add.sql`: original Quick
  Add schema.
- `dims/migrations/20261030_redesign_quick_add_inventory.sql`: redesigned
  staging workflow and data migration.

The latest visual, search and pagination changes only affect
`dims/quick_add_inventory.php`.

## Deployment procedure

1. Put the application into maintenance mode or deploy during a quiet period.

2. Back up:

   - The production database.
   - The currently deployed `admin/` and `dims/` directories.

3. Upload the files listed above, preserving their relative paths. Do not
   overwrite:

   - `dims/.env`
   - Upload directories
   - Log directories
   - Production credentials or configuration files

4. Run both migrations in order using the production PHP CLI:

   ```sh
   cd /absolute/path/to/dardini_work

   php dims/run_migrations.php \
     --only=20261028_mobile_inventory_quick_add.sql

   php dims/run_migrations.php \
     --only=20261030_redesign_quick_add_inventory.sql
   ```

   An already-applied migration will report `SKIP`. Both commands should
   finish with zero failures.

5. If PHP OPcache is enabled, reload PHP-FPM or clear OPcache using the
   server's normal deployment process.

6. Smoke-test production:

   - Log in as an administrator or manager.
   - Open Quick Add from the navigation.
   - Save an item without a category, container or cost.
   - Confirm it appears under Added Items.
   - Edit it and verify reactive search and pagination.
   - Delete the test item.
   - Check both Insert into Inventory toggle tabs.
   - Verify the inventory, tracking and freight container filters.
   - Verify the admin Add Countertop stock, container and specification
     fields.

## Rollback

Restore both the previous application files and the database backup. The
redesign migration converts the Quick Add data and removes the old table, so
restoring only the application files is not sufficient.
