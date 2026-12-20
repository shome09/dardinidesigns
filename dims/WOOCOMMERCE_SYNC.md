# DIMS and WooCommerce product sync

Configure these values in `dims/.env`:

```dotenv
WC_STORE_URL=https://store.example.com
WC_CONSUMER_KEY=ck_...
WC_CONSUMER_SECRET=cs_...
WC_WEBHOOK_SECRET=use-a-long-random-secret
DIMS_WEBHOOK_URL=https://inventory.example.com/dims/api/woocommerce_webhook.php
DIMS_PUBLIC_URL=https://inventory.example.com/dims
```

The WooCommerce REST key must be able to read and write products and webhooks.
Open **DIMS Sync** from the admin product dashboard and use **Register Webhook**
once. The created `product.updated` webhook uses `WC_WEBHOOK_SECRET` to sign
requests.

New DIMS products are created in WooCommerce with SKU `DIMS-{stock_id}`, landed
cost as regular price, managed stock equal to available DIMS inventory, and
hidden catalog/gallery visibility. A DIMS inventory image is sent to WooCommerce
using `DIMS_PUBLIC_URL`; the image must be publicly reachable by WooCommerce.
Later visibility changes made in WooCommerce are preserved.

Run the retry worker every minute so transient failures are retried:

```cron
* * * * * /usr/bin/php /absolute/path/to/dims/sync_worker.php
```

For this macOS installation, load the included LaunchAgent instead:

```sh
launchctl bootstrap "gui/$(id -u)" /opt/homebrew/var/www/dardini_work/dims/deploy/com.dardini.dims-woocommerce-sync.plist
```

Editing a DIMS inventory product, adding a freight product to inventory, and the
per-product **DIMS → Woo** action perform a direct REST synchronization and
report any WooCommerce failure without undoing the local DIMS save. The queue is
retained as a retry path for transient failures.

Before deploying this version, run the migration runner once:

```sh
php /absolute/path/to/dims/run_migrations.php
```

The reconciliation page can create missing WooCommerce products, link a known
WooCommerce product ID, or match a product when its existing SKU is unique.
WooCommerce-only products are ignored unless explicitly linked.

## Category hierarchy

Back up the database and deploy the recursive-category code with its migration
in a maintenance window. Apply only the new migration with:

```sh
php run_migrations.php --only=20261111_recursive_category_tree.sql
```

The legacy subcategory tables and migration map are retained for compatibility
and recovery. Do not run older application code after this migration. Restore
the database backup and matching application version together to roll back.
The migration runner records successful execution; do not apply this SQL twice.

Run **Sync Woo Hierarchy** from Category Hierarchy after migrations. DIMS mirrors
WooCommerce categories at their exact depth and records the Woo parent for every
node. Renames and moves are applied to Woo-managed nodes; mapped nodes removed
from WooCommerce are deactivated rather than deleted so inventory history remains
intact. Local-only DIMS trees are kept separate.

The same synchroniser supports command-line preview and apply:

```sh
php sync_category_tree.php --preview
php sync_category_tree.php --apply --reassign
```

Category import commits and verifies the hierarchy independently of product
fetching. A later product-fetch failure leaves the category tree saved and is
reported separately. `--reassign` updates only existing linked inventory and
freight records, preserving their specification values; it does not import new
products. Without `--apply`, no hierarchy or assignment changes are written.

Inventory stores one selected category node. When WooCommerce assigns both a
parent and a descendant, DIMS uses the most-specific assignment. If a product is
assigned to multiple branches, the first most-specific branch in the WooCommerce
payload is used. Category assignments remain inbound-only and are not sent in
DIMS-to-Woo product updates.

Specification fields and pricing settings inherit down the tree. A definition or
non-blank pricing value on the nearest ancestor takes precedence.
