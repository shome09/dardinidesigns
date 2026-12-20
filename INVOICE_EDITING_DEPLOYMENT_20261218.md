# Invoice editing release: 2026-12-18

Local, sandbox and production **code copies** are synchronised. The repeat-safe
terms-template migration was applied and rerun on the **local Admin database
only**. No sandbox/production database migration or hosting upload occurred.
Existing environment settings, credentials and uploaded assets are unchanged.

## Behaviour

- Invoice product totals, discount, signed fees, shipping and tax are editable.
  Subtotal recalculates; quantities, currency, order total and refunds stay
  authoritative from WooCommerce. No WooCommerce write is made.
- Preview can show work in progress. Save/PDF require an exact balance to the
  fixed order total. Stale order lines/quantities/currency require review/reset;
  changed grand totals require reconciliation. Invalid input cannot overwrite a
  saved draft. Existing text-only drafts remain supported.
- Builder, Fabricator and Homeowner radios copy shared templates into editable
  invoice terms. Existing wording is the initial default, not new role-specific
  legal wording. Edit approved text through **Manage saved T&C templates**.
  Shared updates do not alter terms snapshots already saved on an invoice.
- Preview and PDF use the same financial model. Existing logo controls and
  document design are retained.

Full operator guidance: [admin/INVOICE_EDITING.md](admin/INVOICE_EDITING.md).

## Deploy sandbox first, then production

1. Back up the target Admin runtime files and database. Preserve `.env`, account
   credentials, environment configuration, uploaded invoice logos and logo mode.
2. In the target **Admin database**, apply
   `db_migrations/20261218_sale_invoice_terms_templates.sql`. It creates
   `dd_sale_invoice_terms_templates` without replacing existing rows. The existing
   `dd_sale_invoice_drafts` table is still required; its JSON column needs no
   alteration. The old 20261209 bundle does not include the new template table.
   The migration account needs CREATE privileges; runtime needs read/write access
   to the new table. Do not import a full database dump.
3. Use `sbx/admin_sbx/` as the source for the sandbox site's `/admin/`. Deploy:

   - `includes/sale-invoice.php`
   - `js/sale-invoice.js`
   - `sale-invoice-terms.php`
   - `sale-invoice.php`

   Upload helper/JS before the pages. Confirm the actual hosting filesystem path
   rather than creating `/admin_sbx/`. The shared PDF template and bundled library
   did not change and need no replacement for this incremental release.
4. Clear OPcache and browser/CDN caches. Open a designated test order's invoice.
   Edit a line total and confirm Save/PDF disable until a compensating adjustment
   balances it. Save/reopen and download; confirm the fixed total matches the
   WooCommerce order and that the order itself remains unchanged.
5. Edit approved shared Builder/Fabricator/Homeowner terms. Select a radio, make
   an invoice-only amendment, save/reopen and confirm the amendment persists.
   Update the shared template again and confirm that saved invoice is unchanged.
   Verify custom logo controls, multi-line terms, escaping and multi-page PDFs.
6. After sandbox passes, repeat using `prod/admin/` for production `/admin/` and
   the production Admin database. Do not copy local/sandbox template data, drafts
   or configuration over production. Record actual deployment time, backup
   reference, migration outcome and smoke checks in each environment's history.

No WordPress plugin update, WooCommerce migration, dependency installation or
new environment variable is needed. Do not upload `tests/`, old archives, dumps,
local configuration or temporary PDF/browser artifacts. Existing ZIPs were not
rebuilt. The local migration does not mean either hosted database is upgraded.

Rollback: pause invoice editing/export before reverting page/helper files as a
set. Retain the new table and existing draft JSON; do not drop tables or discard
saved overrides. Older code ignores the new amount fields, so do not use it to
issue or resave customised invoices until compatible code is restored. No
WordPress/order data rollback is needed because no orders were written.

## Verification

- Red/green amount-model and actual-controller HTTP regressions passed.
- 27 PHP/JS syntax checks passed across local and copied runtimes.
- Amount, reconciliation, signed fees, JPY/BHD precision, stale order-line/quantity,
  tampered total, terms selection and legacy draft checks passed in all copies.
- Template/draft persistence used temporary tables or isolated local records;
  store isolation, atomic validation and preserved invoice snapshots passed.
- HTTP authentication/CSRF, malformed input, save/reload, unbalanced preview/save,
  changed-total reconciliation, reset and PDF failure preservation passed.
- Synthetic Chrome checks passed at 320, 768, 1024 and 1440px for each code copy,
  including keyboard navigation, T&C overwrite cancellation and safe text display.
- WooCommerce is mocked in HTTP tests. No live-store call, order update or Teams
  notification was made by automated verification. Copied-runtime database tests
  used the local harness/database, not hosted sandbox or production databases.
- `./bin/brew lgtm` was attempted but the workspace has no `bin/brew`.

## Complete changed-file inventory

Paths are workspace-relative. App logs retain independent histories. No files
were deleted or renamed. The [JSON manifest](INVOICE_EDITING_CHANGES_20261218.json)
contains hashes and actual integration-test outcomes.

| Action | File | Purpose |
| --- | --- | --- |
| updated | `admin/CHANGELOG.md` | Independent change/deployment history |
| added | `admin/INVOICE_EDITING.md` | Operator/setup documentation |
| updated | `admin/README.md` | Operator/setup documentation |
| added | `admin/db_migrations/20261218_sale_invoice_terms_templates.sql` | Repeat-safe shared T&C table migration |
| updated | `admin/includes/sale-invoice.php` | Validation, financial model, snapshots and template persistence |
| added | `admin/js/sale-invoice.js` | Live reconciliation and T&C radio interaction |
| added | `admin/sale-invoice-terms.php` | Authenticated shared template management |
| updated | `admin/sale-invoice.php` | Invoice amount and customer-template controls |
| updated | `admin/tests/fixtures/sale-invoice-order.php` | Invoice fixtures/regression tests (not for hosting upload) |
| added | `admin/tests/sale_invoice_amounts_test.php` | Invoice fixtures/regression tests (not for hosting upload) |
| added | `admin/tests/sale_invoice_browser_test.cjs` | Invoice fixtures/regression tests (not for hosting upload) |
| updated | `admin/tests/sale_invoice_http_test.php` | Invoice fixtures/regression tests (not for hosting upload) |
| added | `admin/tests/sale_invoice_terms_test.php` | Invoice fixtures/regression tests (not for hosting upload) |
| updated | `sbx/admin_sbx/CHANGELOG.md` | Independent change/deployment history |
| added | `sbx/admin_sbx/INVOICE_EDITING.md` | Operator/setup documentation |
| updated | `sbx/admin_sbx/README.md` | Operator/setup documentation |
| added | `sbx/admin_sbx/db_migrations/20261218_sale_invoice_terms_templates.sql` | Repeat-safe shared T&C table migration |
| updated | `sbx/admin_sbx/includes/sale-invoice.php` | Validation, financial model, snapshots and template persistence |
| added | `sbx/admin_sbx/js/sale-invoice.js` | Live reconciliation and T&C radio interaction |
| added | `sbx/admin_sbx/sale-invoice-terms.php` | Authenticated shared template management |
| updated | `sbx/admin_sbx/sale-invoice.php` | Invoice amount and customer-template controls |
| updated | `sbx/admin_sbx/tests/fixtures/sale-invoice-order.php` | Invoice fixtures/regression tests (not for hosting upload) |
| added | `sbx/admin_sbx/tests/sale_invoice_amounts_test.php` | Invoice fixtures/regression tests (not for hosting upload) |
| added | `sbx/admin_sbx/tests/sale_invoice_browser_test.cjs` | Invoice fixtures/regression tests (not for hosting upload) |
| updated | `sbx/admin_sbx/tests/sale_invoice_http_test.php` | Invoice fixtures/regression tests (not for hosting upload) |
| added | `sbx/admin_sbx/tests/sale_invoice_terms_test.php` | Invoice fixtures/regression tests (not for hosting upload) |
| updated | `prod/admin/CHANGELOG.md` | Independent change/deployment history |
| added | `prod/admin/INVOICE_EDITING.md` | Operator/setup documentation |
| updated | `prod/admin/README.md` | Operator/setup documentation |
| added | `prod/admin/db_migrations/20261218_sale_invoice_terms_templates.sql` | Repeat-safe shared T&C table migration |
| updated | `prod/admin/includes/sale-invoice.php` | Validation, financial model, snapshots and template persistence |
| added | `prod/admin/js/sale-invoice.js` | Live reconciliation and T&C radio interaction |
| added | `prod/admin/sale-invoice-terms.php` | Authenticated shared template management |
| updated | `prod/admin/sale-invoice.php` | Invoice amount and customer-template controls |
| updated | `prod/admin/tests/fixtures/sale-invoice-order.php` | Invoice fixtures/regression tests (not for hosting upload) |
| added | `prod/admin/tests/sale_invoice_amounts_test.php` | Invoice fixtures/regression tests (not for hosting upload) |
| added | `prod/admin/tests/sale_invoice_browser_test.cjs` | Invoice fixtures/regression tests (not for hosting upload) |
| updated | `prod/admin/tests/sale_invoice_http_test.php` | Invoice fixtures/regression tests (not for hosting upload) |
| added | `prod/admin/tests/sale_invoice_terms_test.php` | Invoice fixtures/regression tests (not for hosting upload) |
| updated | `AGENTS.md` | Workspace navigation, instructions or release inventory |
| updated | `REPOSITORY_MAP.md` | Workspace navigation, instructions or release inventory |
| updated | `SALE_INVOICE_SETUP.md` | Workspace navigation, instructions or release inventory |
| added | `INVOICE_EDITING_DEPLOYMENT_20261218.md` | Workspace navigation, instructions or release inventory |
| added | `INVOICE_EDITING_CHANGES_20261218.json` | Workspace navigation, instructions or release inventory |
