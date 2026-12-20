# Admin Teams error reporting: deployment and file inventory

Prepared 2026-12-16 (Asia/Kolkata). Code and tests are synchronised on disk for
local, sandbox and production. **Nothing was deployed to live hosting. Automated
tests did not send Teams messages.**

The user supplied a local webhook during implementation. At their explicit
request, sandbox and production now reuse that webhook in their selected
settings, with `ADMIN_ENV=sandbox` and `ADMIN_ENV=production` restored. Local
remains `ADMIN_ENV=local`. Other configuration values were preserved as found.
No webhook URL or other credential appears in this report or the code inventory.

## Activation and hosting rollout

1. The existing local webhook is configured; test a controlled local notification
   using [the app setup guide](admin/ERROR_REPORTING.md). Sign into Admin and
   execute `window.adminReportError('Teams browser smoke test')` in the browser
   console. For PHP capture, use the temporary authenticated smoke-test example
   in that guide, then remove the temporary page. Do not deliberately break a
   real sale. Verify the user, file/line, error and **Local** label in Teams.
2. For PHP failures before the normal auth/config bootstrap, start the local
   development server from the workspace root with:

   ```sh
   php -d auto_prepend_file="$PWD/admin/includes/error-reporter.php" -S localhost:8000 -t .
   ```

3. Back up the target hosted Admin files and configuration. Use `sbx/admin_sbx/`
   for the sandbox site's `/admin/`, then `prod/admin/` for production `/admin/`
   after sandbox checks pass. Confirm the actual hosting filesystem paths first.
4. Upload `includes/error-reporter.php`, `api/report-client-error.php` and
   `js/error-reporter.js` first, then changed runtime PHP files in the inventory
   below, preserving relative paths. Bootstrap/configuration PHP such as
   `config.php` and `wc_admin_config.php` may contain hosting customisations:
   merge the reporter additions into those versions and retain their credentials.
5. Keep hosted `.env` values, credentials and other site settings. Set only the
   matching `SBX_TEAMS_ERROR_WEBHOOK_URL` or `PROD_TEAMS_ERROR_WEBHOOK_URL` from the
   approved shared webhook. Keep the target `ADMIN_ENV` correct. Never upload
   local `.env` wholesale. The directories on disk are prepared, but their
   configuration has not been applied to live hosts by this task.
6. Optionally configure Admin-only `auto_prepend_file` in hosting PHP settings or
   supported `.user.ini` using the real absolute path to
   `admin/includes/error-reporter.php`. Preserve existing prepend chains and
   verify the API subdirectory inherits this setting. Do not apply it globally
   to WordPress or Sales. Clear OPcache/reload PHP and refresh browser caches.
7. Verify a controlled sandbox notification, expected-validation exclusion,
   duplicate suppression, normal sales/notes/invoices and unchanged Sales
   behaviour. Then repeat for production and record the real deployment time,
   backup reference and smoke-test results. A workflow 2xx means acceptance;
   inspect Teams Workflow run history if posting to the chat subsequently fails.

No database migration, WordPress plugin update, DIMS update or cron job is
required. PHP needs cURL, MBString and JSON. The limiter stores hashes/counters
in a private temporary directory. For persistent hosting storage, optionally set
its prefixed `*_TEAMS_ERROR_STATE_DIR` to an absolute writable path outside the
web document root. Each report has a one-second connection/two-second total
HTTPS timeout, no redirects and no retry inside the user's request. Five-minute
deduplication and ten attempts per environment/host/minute prevent floods.

The webhook is configured using the Teams **Send webhook alerts to a chat**
workflow with an **Anyone** trigger; no delegated Microsoft token is attached by
this implementation. Add a workflow co-owner for continuity. The app guide has
full setup links, failure handling, privacy controls and coverage limits.

Do not publish `tests/`, private state/log data or local configuration. Existing
ZIPs were not rebuilt. Technical JSON/HTML response payloads, secrets and
incidental email addresses are omitted/redacted before transmission; the
explicitly requested authenticated user's name/email is included separately.

Rollback: blank the selected environment's webhook URL to disable delivery.
Remove hosting auto-prepend before deleting or reverting the reporter, then
restore application files as a set. No database rollback is necessary.

## Verification

- 177 changed PHP/JS syntax checks passed, plus final targeted checks after
  hardening. Shared code/tests match across all three Admin copies, with
  independent histories, environment configuration and README link depths.
- Reporter tests passed for user/file attribution, environment selection,
  redaction, log-only errors, deduplication, rate limits, PHP warnings/uncaught
  exceptions/parse/fatal errors, previous handlers and delivery-failure isolation.
- Browser JavaScript tests passed for errors, promise stack locations, query
  stripping, CSRF headers and loop/flood prevention. Local HTTP endpoint tests
  passed in all copies for login, origin, CSRF, size, method, root paths, traversal,
  invalid lines and server-derived user identity.
- Existing manual-sale API, note rendering, invoice/PDF, Admin/Sales batch and
  environment-routing fixtures passed. No live-store HTTP or database mutations
  were performed. The configured real webhook was not used by automated tests.
- `./bin/brew lgtm` was attempted but this workspace has no `bin/brew`.

## Complete changed-file inventory

Runtime pages gained reporter bootstrap, early browser loading, caught-error/log
hooks or expected-validation classification. All paths are workspace-relative.
No files were deleted or renamed. The [JSON manifest](ADMIN_ERROR_REPORTING_CHANGES_20261216.json)
contains hashes and command outcomes, without webhook values or credentials.
`admin/.env` was edited separately by the user and is not attributed to this task.
Sandbox/production `.env` changes are the explicitly requested mode/webhook edits.

| Action | File | Purpose |
| --- | --- | --- |
| updated | `admin/.env.example` | Optional webhook/state placeholders, without credentials |
| updated | `admin/CHANGELOG.md` | Independent task history |
| added | `admin/ERROR_REPORTING.md` | Setup, coverage and rollback documentation |
| updated | `admin/README.md` | Link to error-reporting setup |
| updated | `admin/add-hidden-column.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/add-product.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/add-specs.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/add.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/api/add-to-woocommerce.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/api/dims-containers.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/api/manual-sale.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/api/newsletter-subscribers-api.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/api/product-batches.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/api/quick-add-items.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/api/quick-add-product.php` | Bootstrap, caught-error/log hooks or validation classification |
| added | `admin/api/report-client-error.php` | Authenticated browser error ingestion |
| updated | `admin/api/woocommerce-categories.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/api/woocommerce-products.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/auth.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/azure-auth.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/categories.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/config.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/db-factory.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/db.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/edit-product.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/edit.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/fix-images-main.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/fix-null-hidden.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/fresh-migration.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/import-images-from-folders.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/import-products.php` | Bootstrap, caught-error/log hooks or validation classification |
| added | `admin/includes/error-reporter.php` | PHP handlers, redaction, limiter and Teams transport |
| updated | `admin/includes/product-batches.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/includes/sale-invoice.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/index.php` | Bootstrap, caught-error/log hooks or validation classification |
| added | `admin/js/error-reporter.js` | JavaScript and promise-error capture |
| updated | `admin/leads.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/migrate-images-to-slabs.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/migrate-images-videos.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/migrate.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/oauth-callback.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/oauth-login.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/pricing-leads.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/pricing-matrix.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/product-categories.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/products.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/quick_add.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/reorder-gallery.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/reorganize-images.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/restore-missing-products.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/sale-analytics.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/sale-create.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/sale-dashboard.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/sale-invoice.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/sale-order.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/schema-manager.php` | Bootstrap, caught-error/log hooks or validation classification |
| added | `admin/tests/error_reporter_browser.test.cjs` | Isolated reporter verification (do not upload) |
| added | `admin/tests/error_reporter_endpoint_test.php` | Isolated reporter verification (do not upload) |
| added | `admin/tests/error_reporter_handlers_test.php` | Isolated reporter verification (do not upload) |
| added | `admin/tests/error_reporter_test.php` | Isolated reporter verification (do not upload) |
| updated | `admin/wc_admin_api.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/wc_admin_config.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `admin/wp-pricing-matrix.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/.env` | Requested environment mode and shared webhook setting; other values preserved |
| updated | `sbx/admin_sbx/.env.example` | Optional webhook/state placeholders, without credentials |
| updated | `sbx/admin_sbx/CHANGELOG.md` | Independent task history |
| added | `sbx/admin_sbx/ERROR_REPORTING.md` | Setup, coverage and rollback documentation |
| updated | `sbx/admin_sbx/README.md` | Link to error-reporting setup |
| updated | `sbx/admin_sbx/add-hidden-column.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/add-product.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/add-specs.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/add.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/api/add-to-woocommerce.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/api/dims-containers.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/api/manual-sale.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/api/newsletter-subscribers-api.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/api/product-batches.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/api/quick-add-items.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/api/quick-add-product.php` | Bootstrap, caught-error/log hooks or validation classification |
| added | `sbx/admin_sbx/api/report-client-error.php` | Authenticated browser error ingestion |
| updated | `sbx/admin_sbx/api/woocommerce-categories.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/api/woocommerce-products.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/auth.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/azure-auth.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/categories.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/config.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/db-factory.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/db.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/edit-product.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/edit.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/fix-images-main.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/fix-null-hidden.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/fresh-migration.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/import-images-from-folders.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/import-products.php` | Bootstrap, caught-error/log hooks or validation classification |
| added | `sbx/admin_sbx/includes/error-reporter.php` | PHP handlers, redaction, limiter and Teams transport |
| updated | `sbx/admin_sbx/includes/product-batches.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/includes/sale-invoice.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/index.php` | Bootstrap, caught-error/log hooks or validation classification |
| added | `sbx/admin_sbx/js/error-reporter.js` | JavaScript and promise-error capture |
| updated | `sbx/admin_sbx/leads.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/migrate-images-to-slabs.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/migrate-images-videos.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/migrate.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/oauth-callback.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/oauth-login.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/pricing-leads.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/pricing-matrix.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/product-categories.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/products.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/quick_add.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/reorder-gallery.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/reorganize-images.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/restore-missing-products.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/sale-analytics.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/sale-create.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/sale-dashboard.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/sale-invoice.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/sale-order.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/schema-manager.php` | Bootstrap, caught-error/log hooks or validation classification |
| added | `sbx/admin_sbx/tests/error_reporter_browser.test.cjs` | Isolated reporter verification (do not upload) |
| added | `sbx/admin_sbx/tests/error_reporter_endpoint_test.php` | Isolated reporter verification (do not upload) |
| added | `sbx/admin_sbx/tests/error_reporter_handlers_test.php` | Isolated reporter verification (do not upload) |
| added | `sbx/admin_sbx/tests/error_reporter_test.php` | Isolated reporter verification (do not upload) |
| updated | `sbx/admin_sbx/wc_admin_api.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/wc_admin_config.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `sbx/admin_sbx/wp-pricing-matrix.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/.env` | Requested environment mode and shared webhook setting; other values preserved |
| updated | `prod/admin/.env.example` | Optional webhook/state placeholders, without credentials |
| updated | `prod/admin/CHANGELOG.md` | Independent task history |
| added | `prod/admin/ERROR_REPORTING.md` | Setup, coverage and rollback documentation |
| updated | `prod/admin/README.md` | Link to error-reporting setup |
| updated | `prod/admin/add-hidden-column.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/add-product.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/add-specs.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/add.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/api/add-to-woocommerce.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/api/dims-containers.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/api/manual-sale.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/api/newsletter-subscribers-api.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/api/product-batches.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/api/quick-add-items.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/api/quick-add-product.php` | Bootstrap, caught-error/log hooks or validation classification |
| added | `prod/admin/api/report-client-error.php` | Authenticated browser error ingestion |
| updated | `prod/admin/api/woocommerce-categories.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/api/woocommerce-products.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/auth.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/azure-auth.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/categories.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/config.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/db-factory.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/db.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/edit-product.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/edit.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/fix-images-main.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/fix-null-hidden.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/fresh-migration.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/import-images-from-folders.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/import-products.php` | Bootstrap, caught-error/log hooks or validation classification |
| added | `prod/admin/includes/error-reporter.php` | PHP handlers, redaction, limiter and Teams transport |
| updated | `prod/admin/includes/product-batches.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/includes/sale-invoice.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/index.php` | Bootstrap, caught-error/log hooks or validation classification |
| added | `prod/admin/js/error-reporter.js` | JavaScript and promise-error capture |
| updated | `prod/admin/leads.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/migrate-images-to-slabs.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/migrate-images-videos.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/migrate.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/oauth-callback.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/oauth-login.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/pricing-leads.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/pricing-matrix.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/product-categories.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/products.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/quick_add.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/reorder-gallery.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/reorganize-images.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/restore-missing-products.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/sale-analytics.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/sale-create.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/sale-dashboard.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/sale-invoice.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/sale-order.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/schema-manager.php` | Bootstrap, caught-error/log hooks or validation classification |
| added | `prod/admin/tests/error_reporter_browser.test.cjs` | Isolated reporter verification (do not upload) |
| added | `prod/admin/tests/error_reporter_endpoint_test.php` | Isolated reporter verification (do not upload) |
| added | `prod/admin/tests/error_reporter_handlers_test.php` | Isolated reporter verification (do not upload) |
| added | `prod/admin/tests/error_reporter_test.php` | Isolated reporter verification (do not upload) |
| updated | `prod/admin/wc_admin_api.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/wc_admin_config.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `prod/admin/wp-pricing-matrix.php` | Bootstrap, caught-error/log hooks or validation classification |
| updated | `AGENTS.md` | Workspace history, navigation or task inventory |
| updated | `REPOSITORY_MAP.md` | Workspace history, navigation or task inventory |
| added | `ERROR_REPORTING_DEPLOYMENT_20261216.md` | Workspace history, navigation or task inventory |
| added | `ADMIN_ERROR_REPORTING_CHANGES_20261216.json` | Workspace history, navigation or task inventory |
