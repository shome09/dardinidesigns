# Admin, Sales and DIMS workspace map

Inspected on 2026-12-16. Start here for future Admin/Sales/DIMS tasks, then re-read
the relevant source files before editing. Paths are relative to this directory.
This is a map of files on disk, not a verification of live hosting or databases.
No credentials are reproduced here.

## Planned unified Laravel platform

Read [the detailed 2027 migration guide](LARAVEL_MIGRATION_2027.md) for scope,
module/source mappings, architecture, OrbStack development, acceptance and
cutover runbooks. The user targets approximately 3–4 months at 4 h/day; the guide
uses 16 weeks plus one reserve week with a five-day working-week assumption and
an early capacity checkpoint. It supersedes the earlier 40–52 week proposal.
Application implementation is **pending explicit migration-plan approval**.
Publishing this documentation does not authorise scaffolding or database work.

## Session startup and change history

Read the [workspace instructions](AGENTS.md) and the relevant app logs at the
start of every session and task. Each app also has an `AGENTS.md` pointing here.
Record new changes in each affected app's own log during the same task; preserve
the independent histories when synchronising environment copies.

| Environment | Admin history | Sales history |
| --- | --- | --- |
| Local | [admin/CHANGELOG.md](admin/CHANGELOG.md) | [sales/CHANGELOG.md](sales/CHANGELOG.md) |
| Sandbox | [sbx/admin/CHANGELOG.md](sbx/admin/CHANGELOG.md) | [sbx/sales/CHANGELOG.md](sbx/sales/CHANGELOG.md) |
| Production | [prod/admin/CHANGELOG.md](prod/admin/CHANGELOG.md) | [prod/sales/CHANGELOG.md](prod/sales/CHANGELOG.md) |

DIMS history: [dims/CHANGELOG.md](dims/CHANGELOG.md). Its startup instructions
are in [dims/AGENTS.md](dims/AGENTS.md). Only the `dims/` working directory is
present; no DIMS app copy was found under `sbx/` or `prod/` during this review.

Logs begin on 2026-12-15. Earlier source differences are documented below as
observations, not retrospectively claimed changes. Workspace documentation
history is kept in the root `AGENTS.md`.

## Environment and directory map

| Role | Admin directory | Sales directory | Configured WooCommerce host |
| --- | --- | --- | --- |
| Local working source | `admin/` | `sales/` | `devtest.dardinidesigns.com` |
| Sandbox copy | `sbx/admin/` | `sbx/sales/` | `devtest.dardinidesigns.com` |
| Production copy | `prod/admin/` | `prod/sales/` | `dardinidesigns.com` |

These are plain PHP applications with JavaScript and CSS, rather than separate
Ruby projects. A dedicated workspace Git repository was created on 2026-12-20
for `https://github.com/shome09/dardinidesigns.git`, on `local-development`.
It tracks local Admin, Sales and DIMS source plus shared styles/plugin source.
Sandbox/production copies, secrets, uploaded content and data dumps are excluded.
See [GitHub source setup](GITHUB_SOURCE_SETUP.md) before cloning or deploying.

The hosted URL paths remain `/admin/` and `/sales/` in both environments.
Upload the contents of the selected environment directories into those paths;
historical `_sbx` names were local folder names, not public URLs.

Sales loads `../admin/auth.php` and, on legacy pages, `../admin/db.php`.
The current sandbox directories are sibling `sbx/admin/` and `sbx/sales/`, renamed
from `admin_sbx`/`sales_sbx` as observed on 2026-12-23. Use these existing
counterparts; do not recreate the old names. Serve their parent as the document
root for `/admin/` and `/sales/`, with the required `/styles/` assets available.
Historical inventories retain the paths present when they were recorded.

Browser error reporting prepares a persisted token during `requireLogin()` and
can load after a page releases its session lock, including invoice/terms pages.
See [the session-close fix and deployment inventory](BROWSER_REPORTER_SESSION_FIX_20261223.md).

## Current deployment ZIPs

After syncing task-related app changes, use
`python3 package_environments.py --app admin --app sales` (select only affected
apps for routine tasks), then repeat with `--verify-only`. Existing targets are
`sbx/admin.zip`, `sbx/sales.zip`, `prod/admin.zip` and `prod/sales.zip`.
The current [package verification report](ENVIRONMENT_PACKAGES_20261223.md)
records contents, SHA-256 hashes, exclusions and deployment prerequisites.
Private configuration and uploads are deliberately omitted; these are deployment
packages, not backups. They are ignored by Git and do not imply live deployment.

## Runtime graph

```mermaid
flowchart TD
    Browser[Admin or Sales browser] --> Auth[Admin auth.php and Azure OIDC]
    Auth --> Azure[Microsoft identity service]
    Browser --> Admin[Admin PHP pages and API routes]
    Browser --> Sales[Sales PHP pages]
    Sales --> Auth
    Admin --> AdminClient[wc_admin_api.php]
    Sales --> SalesClient[wc_sales_api.php]
    AdminClient --> WC[Configured WordPress and WooCommerce REST API]
    SalesClient --> WC
    Admin --> SQL[Admin MySQL tables via wc_admin_config.php]
    Admin --> Legacy[Legacy CountertopsDB via db.php and config.php]
    Sales --> Legacy
    Legacy --> PDO[PDO MySQL with optional SQLite fallback]
    Admin --> Proxy[api/dims-containers.php]
    Proxy --> DIMS[DIMS bearer-authenticated container API]
    WC --> Batches[Dardini Product Batches WordPress plugin]
    Batches --> Ledger[WordPress batch stock, allocations and operations]
    DIMS -. batch inventory synchronisation .-> WC
    Admin --> Errors[Admin error reporter]
    Errors --> Teams[Configured Microsoft Teams Workflow chat]
    Admin --> Invoice[Invoice helpers and template]
    Invoice --> PDF[Bundled Dompdf runtime]
    Invoice --> SQL
```

## DIMS navigation

DIMS is the neighbouring PHP inventory and freight application in `dims/`.
Its `config.php` loads environment settings and uses its own database setup;
its `auth.php` provides session and role checks independently of Admin's Azure
helpers. Do not infer DIMS's target environment from Admin's `ADMIN_ENV`.

| Area | Start with |
| --- | --- |
| Login and access | `dims/login.php`, `dims/auth.php`, `dims/admin_2fa.php`, `dims/admin_tokens.php` |
| Inventory and stock changes | `dims/inventory.php`, `dims/add_stock.php`, `dims/edit_stock.php`, `dims/adjust_stock.php`, `dims/manage_stock_sales.php` |
| Quick Add inventory | `dims/quick_add_inventory.php`, `dims/api/quick_add_inventory.php`, `dims/includes/quick_add_products.php` |
| Freight and containers | `dims/shipping_freight.php`, `dims/edit_freight.php`, `dims/freight_product_helpers.php`, `dims/api/`, `dims/includes/containers.php` |
| Freight tracking and FindTEU | `dims/tracking/`, [tracking documentation](dims/FREIGHT_TRACKING_DASHBOARD.md) |
| Customers, suppliers and projects | `dims/customers.php`, `dims/suppliers.php`, `dims/projects.php`, corresponding `dims/api/` routes |
| WooCommerce sync and taxonomy | `dims/woocommerce_sync.php`, `dims/sync_worker.php`, `dims/api/woocommerce_webhook.php`, `dims/includes/woo_taxonomy.php`, [sync documentation](dims/WOOCOMMERCE_SYNC.md) |
| Batch stock ownership | `dims/includes/batch_inventory.php`, [shared batch setup](PRODUCT_BATCH_SETUP.md) |
| Audit history | `dims/logs.php`, `dims/export_audit.php`, `dims/includes/audit.php`, [audit documentation](dims/AUDIT_TRAIL.md) |
| Schema and migrations | `dims/migrations/`, `dims/run_migrations.php`, `dims/database_migration_manager.php` |
| Tests | `dims/tests/`, `dims/tracking/tests/` |

Read a test's setup before execution: database, HTTP and sync paths may require
services or perform mutations. Running workers, migrations or sync commands is
separate from reading documentation. Preserve batch stock ownership and retry
semantics when changing DIMS alongside Admin or Sales.

## Where to look for a task

Paths below use local working source. Use the same relative path inside the
selected sandbox or production app unless a difference is noted below.

| Area | Start with | Supporting files |
| --- | --- | --- |
| Sign-in, sessions and access | `admin/auth.php`, `admin/azure-auth.php` | `admin/login.php`, `admin/oauth-login.php`, `admin/oauth-callback.php`, `sales/login.php` |
| Admin product catalogue and filters | `admin/products.php`, `admin/ajax/get_products.php` | `admin/wc_admin_api.php`, `admin/wc_admin_helpers.php`, `admin/includes/product-row.php`, `admin/js/wc-admin-filters.js`, `admin/js/product-sort.js`, `admin/css/filters.css` |
| Product create/edit/import | `admin/add-product.php`, `admin/edit-product.php`, `admin/import-products.php` | `admin/delete-product.php`, `admin/api/woocommerce-products.php`, `admin/api/quick-add-product.php`, `admin/api/product-batches.php` |
| Product categories | `admin/product-categories.php` | `admin/api/woocommerce-categories.php`, `admin/js/product-categories.js` |
| Quick Add pending items | `admin/quick_add.php`, `admin/api/quick-add-items.php` | `admin/api/add-to-woocommerce.php`, `admin/includes/product-batches.php`, `admin/js/quick-add-batches.js` |
| Container autocomplete | `admin/js/dims-containers.js`, `admin/api/dims-containers.php` | `admin/includes/dims-containers.php`, `dims/api/containers.php`, `dims/includes/containers.php` |
| Sales catalogue and details | `sales/products.php`, `sales/product-details.php` | `sales/ajax/get_products.php`, `sales/wc_sales_api.php`, `sales/wc_sales_helpers.php`, `sales/includes/product-row.php`, `sales/js/wc-sales-filters.js` |
| Record a sale and select a batch | `sales/record-sale.php`, `sales/includes/product-batches.php` | Form and browser behaviour in `sales/product-details.php`; authoritative batch order endpoint in the WordPress plugin |
| Admin error notifications | `admin/includes/error-reporter.php`, `admin/js/error-reporter.js`, `admin/api/report-client-error.php` | [Setup and coverage](admin/ERROR_REPORTING.md); per-environment webhook URLs; private temporary rate-limit state; no database dependency |
| Admin manual sale creation | `admin/sale-create.php`, `admin/js/sale-create.js`, `admin/api/manual-sale.php` | Shared plugin `includes/manual-sale.php`; automatic FIFO and order-only pricing; see [setup](PRODUCT_BATCH_SETUP.md#admin-manual-sales) |
| Orders and analytics | `admin/sale-dashboard.php`, `admin/sale-order.php`, `admin/sale-analytics.php` | `admin/sale-dashboard-helpers.php`, `admin/wc_admin_api.php` |
| Invoice amounts and customer T&C templates | `admin/sale-invoice.php`, `admin/sale-invoice-terms.php`, `admin/js/sale-invoice.js` | [Invoice editing](admin/INVOICE_EDITING.md), `admin/db_migrations/20261218_sale_invoice_terms_templates.sql`; invoice-only JSON overrides and separate store-specific shared templates |
| Invoice preview, drafts and PDF | `admin/sale-invoice.php`, `admin/includes/sale-invoice.php` | `admin/templates/sale-invoice.php`, `admin/assets/`, `admin/lib/dompdf/` |
| Pricing leads, contact entries and newsletter | `admin/pricing-leads.php`, `admin/leads.php` | `admin/api/contact-entries-api.php`, `admin/api/contact-entry-view.php`, `admin/api/newsletter-subscribers-api.php`, `admin/js/pricing-lead-filters.js`, `admin/js/lead-filters.js` |
| Pricing settings | `admin/pricing-matrix.php`, `admin/wp-pricing-matrix.php` | `admin/db.php`, `admin/js/pricing-calculator.js`; check each page's storage path |
| Legacy countertop CRUD | `admin/index.php`, `admin/add.php`, `admin/edit.php` | `admin/db.php`, `admin/config.php`, `admin/db-factory.php`, `admin/schema-manager.php`, `sales/index.php`, `sales/view.php` |
| WordPress batch implementation | `wordpress-plugins/dardini-product-batches/` | `includes/api.php`, `includes/store.php`, `includes/integration.php`, `includes/product-data-store.php`, `includes/validation.php` |

## Configuration and storage

- `admin/wc_admin_config.php` parses its adjacent `.env`. `ADMIN_ENV` selects
  `LOCAL_*`, `SBX_*` or `PROD_*` settings for URLs, WooCommerce credentials and
  direct MySQL access. Current modes are `local`, `sandbox` and `production`
  respectively in the three Admin copies.
- Local mode does **not** imply a local WooCommerce service: both local apps
  currently target the sandbox store. Running normal pages or mutation scripts
  can therefore reach that store.
- `sales/wc_sales_config.php` configures Sales independently. It does not select
  its WooCommerce settings from Admin's `ADMIN_ENV`. Keep the two apps' target
  stores consistent when preparing an environment.
- Azure configuration is read by `admin/azure-auth.php` from the adjacent Admin
  `.env`. Admin and Sales maintain separate login state through shared helpers.
  Sessions check the client IP and an eight-hour idle timeout.
- `admin/wp_media_config.php` supplies WordPress media credentials. Media and
  pricing-lead requests derive their target URL from `WC_STORE_URL`.
- There are two database paths: WooCommerce-backed Admin uses MySQLi from
  `wc_admin_config.php`; legacy countertop screens use `CountertopsDB` and PDO
  through `config.php` and `db-factory.php`, with optional SQLite fallback.
  Do not assume changing one config changes both paths.
- Admin feature tables include `dd_contact_entries`, `dd_dardini_newsletter`,
  `dd_quick_add_items`, `dd_sale_invoice_drafts` and
  `dd_sale_invoice_terms_templates`. Products and orders are
  primarily accessed through WooCommerce. Batch ledger tables belong to the
  WordPress database, not necessarily the Admin database.
- DIMS lookup uses the environment-prefixed `DIMS_API_URL` and `DIMS_API_TOKEN`
  settings through a server-side proxy. The Quick Add `container_id` value is
  the container number, not the numeric DIMS ID.

## Batch workflow to preserve

1. Quick Add saves a pending item in `dd_quick_add_items`.
2. Publication receives standard stock or a separately priced batch through
   the plugin under `/wp-json/wc/v3/dardini-batches/`.
3. Sales explicitly selects a batch for a tracked product. A fixed batch uses
   its saved price; standard stock retains role/custom price choices.
4. The plugin owns stock allocation, cancellation and restocking refunds.
   Public checkout can consume standard stock only.
5. DIMS mirrors aggregate stock for tracked products; it must not overwrite
   their authoritative WooCommerce stock or prices.

Operation IDs make uncertain receipts and orders retryable. Retry the same
pending item or preserved Sales form rather than creating a replacement.
Tracked-product sales stop when the batch service is unavailable. Combined
batch stock is read-only in Admin's Edit Product page.

## Calculated invoice totals (2026-12-30)

The invoice total is now calculated/read-only. Save/PDF ask about applying a
changed total to the order; only confirmed overwrite adds a private note.
See [current files/packages and rollout](INVOICE_CALCULATED_TOTAL_20261230.md).

## Invoice totals and Pacific alerts prepared on 2026-12-23

Invoice total is editable and persisted independently. A separate confirmed action
can copy the full financial breakdown to paid/unpaid WooCommerce orders, excluding
cancelled/refunded orders. New helpers: `admin/includes/invoice-order.php` and
`wordpress-plugins/dardini-product-batches/includes/invoice-financials.php`.
Teams timestamps use US Pacific time (PST/PDT). See the
[release inventory and deployment guide](INVOICE_ORDER_TOTAL_DEPLOYMENT_20261223.md).
Deploy plugin 1.2.0 before Admin. No live deployment or new SQL migration occurred.

## Invoice editing prepared on 2026-12-18

Local, sandbox and production Admin code now supports invoice-only financial
amounts and saved customer T&C templates. See the
[rollout and changed-file inventory](INVOICE_EDITING_DEPLOYMENT_20261218.md).
The new template-table migration was applied locally only; sandbox/production
SQL and hosting upload remain deployment steps. Existing invoice JSON drafts
need no schema alteration. Shared template data remains environment-specific.

## Error reporting prepared on 2026-12-16

The [Teams error-reporting inventory and rollout](ERROR_REPORTING_DEPLOYMENT_20261216.md)
records newer changes than the general sync snapshot below. All three Admin
copies include the reporter; local, sandbox and production now select their correct
environment and share the user-configured webhook URL. Live Teams delivery was
not tested by this task. The local webhook was reused in the selected sandbox/production settings at the
user's explicit request. No webhook credential is sent to the browser. Early PHP capture can use
Admin-scoped auto-prepend; no live deployment was performed.

## Synchronisation verified on 2026-12-16

Local shared Admin and Sales source has been synchronised into both existing
sandbox and production copies. See [the current file manifest](SYNC_REPORT_20261216.json)
and [incremental deployment guide](SYNC_DEPLOYMENT_20261216.md). Earlier sync
reports and ZIPs remain historical and do not contain this release's additions.

| Comparison | Current result |
| --- | --- |
| Admin shared code | Matches local in both environments, including manual sales, inventory warnings, mobile catalogue/Quick Add controls and custom invoice logos |
| Admin README | Same content with workspace documentation links adjusted for the environment folder depth |
| Sales shared code | Matches local; production retains suppressed browser errors in `index.php`, `products.php` and `product-details.php` |
| Configuration and data | Environment credentials/settings, uploaded assets, archives, database snapshots and historical/prototype files are preserved |
| Tests | Current Admin and Sales tests are present in both copies; use local harnesses for tests needing workspace-wide paths and local-only database fixtures |
| Change history | Each of the six app logs records its own sync; environment instructions and prior histories are preserved |
| Shared dependencies | `wordpress-plugins/` and `styles/` remain shared; no DIMS or plugin counterparts exist under `sbx/` or `prod/` |

All 654 managed PHP/JavaScript syntax checks passed, with API, invoice PDF,
batch, routing and synthetic browser checks against copied code. No live hosts
or databases were modified or verified during this sync. Custom invoice logo
uploads require writable target `admin/assets/`; saved logo files and selection
state must remain environment-specific. Recompare before later deployments.

## Existing deployment and schema references

| Reference | Use |
| --- | --- |
| [DEPLOYMENT_README.md](DEPLOYMENT_README.md) | Environment destinations, protected files, deployment sequence and smoke tests |
| [DEPLOYMENT_SYNC_REPORT.json](DEPLOYMENT_SYNC_REPORT.json) | Historical managed-file inventory and hashes; not a current parity guarantee |
| [SCHEMA_SYNC_README.md](SCHEMA_SYNC_README.md) | Supplied export differences and per-environment schema instructions |
| [SCHEMA_SYNC_REPORT.json](SCHEMA_SYNC_REPORT.json) | Historical schema comparison details |
| [PRODUCT_BATCH_SETUP.md](PRODUCT_BATCH_SETUP.md) | Batch ownership, plugin API, DIMS prerequisites and retry semantics |
| [SALE_INVOICE_SETUP.md](SALE_INVOICE_SETUP.md) | Invoice drafts and bundled PDF runtime; predates local custom-logo changes |
| [CONTAINER_API_SETUP.md](CONTAINER_API_SETUP.md) | DIMS authentication, endpoint contract and proxy behaviour |
| [admin/README.md](admin/README.md) | Admin setup and legacy countertop application |

Admin schema bundle: `admin/db_migrations/20261209_sync_admin_schema.sql`, also
present under both environment Admin folders. Production WordPress batch-table
SQL: `prod/db_migrations/20261209_create_wordpress_batch_tables.sql`.
DIMS has separate migrations under `dims/migrations/`; Admin/Sales copying
alone does not upgrade it. These are references, not instructions to apply SQL
as part of a documentation task.

The existing deployment notes record local preparation without live deployment.
No live deployment status was checked during this mapping. Treat existing ZIPs
as unverified snapshots; later timestamps alone do not prove their contents.

## Verification entry points for future code tasks

Run commands from this workspace. The following PHP validation tests and Node
tests use fixtures; review a test before running it after subsequent changes.

```sh
php admin/tests/product_batches_test.php
php admin/tests/edit_product_batches_test.php
php admin/tests/dims_containers_proxy_test.php
php admin/tests/environment_endpoints_test.php admin
php admin/tests/sale_invoice_test.php --pdf
php sales/tests/product_batches_test.php
php sales/tests/record_sale_batches_test.php
node --test admin/tests/environment-endpoints.test.cjs admin/tests/dims-containers.test.cjs admin/tests/quick-add-batches.test.cjs
```

Target a copied runtime through the local harness, for example:

```sh
DARDINI_ADMIN_TEST_ROOT="$PWD/prod/admin" php admin/tests/edit_product_batches_test.php
DARDINI_SALES_TEST_ROOT="$PWD/prod/sales" php sales/tests/record_sale_batches_test.php
php admin/tests/environment_endpoints_test.php sbx/admin
```

`admin/tests/product_batches_browser_test.cjs` uses installed Chrome and synthetic
pages. Database/HTTP tests such as `sale_invoice_database_test.php`,
`sale_invoice_http_test.php`, `product_batches_database_test.php` and
`newsletter_status_migration_test.php` have additional local-service or fixture
requirements. Inspect their setup before execution. Plugin tests are in
`wordpress-plugins/dardini-product-batches/tests/`; some require WordPress.

The supplied Homebrew instructions require `./bin/brew lgtm`. This workspace has
no `./bin/brew`; do not confuse its PHP checks with the enclosing Homebrew
repository's checks or use the system Ruby.

## Files outside the active app copies

`admin 2/`, `sales (1)/`, `*-old*`, `*-messed*`, alternative Quick Add prototypes
and credential backups are historical or alternate files. Use the current page
includes and requests to establish active code before changing them.
`db_dump/`, supplied SQL exports, ZIPs and `prod/prod_db_backup/` are snapshots,
not runtime source. `admin/lib/` is bundled third-party PDF code.
`styles/`, `dims/` and `wordpress-plugins/` are relevant neighbouring dependencies.

For the next task: locate the feature above, read its current source and tests,
identify the intended environment, compare counterpart files and verify the
smallest relevant change. Keep this map current if paths or dependencies change.

## Product labels (2026-12-30)

`admin/print-labels.php` provides form/ZPL product labels with local rendering in
`admin/lib/labels` and store-scoped `dd_label_templates`. Requires PHP 8.3+, GD,
MBString/Zlib and the new repeat-safe Admin template migration. See
[labels deployment and inventory](LABELS_DEPLOYMENT_20261230.md).
