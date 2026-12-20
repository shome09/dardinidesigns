# Invoice-only amounts and T&C templates

Open **Sales dashboard → Print** for an order. Invoice text and financial
adjustments are saved in its Admin draft, isolated by WooCommerce store and
order. These controls never update WooCommerce products, prices, stock or orders.

## Editing the breakdown

Each product line has an editable invoice total. Descriptions and quantities
remain from the current order. Edit Discount, Fees, Shipping and Tax separately;
Subtotal is calculated from the product totals. **Order total stays locked to
the current WooCommerce order total.** Refunded amounts remain read-only.

The required balance is:

```text
sum of product totals - discount + fees + shipping + tax = order total
```

The form displays the difference as you edit. Update preview may show an
unfinished breakdown, but Save draft and Download PDF require an exact match,
validated again on the server. For example, lowering a product total by USD 5
requires a matching increase elsewhere or reduction of discount to retain the
same order total. Fees may be negative; other edited amounts are non-negative.
Use plain decimal amounts without grouping commas, currency symbols or exponent
notation, with the order currency's precision. Zero amounts are allowed.

Save draft stores the amounts; Download PDF first renders successfully, then
saves the draft. A validation or PDF failure preserves the previous draft.
Preview and PDF use the same overridden financial model. The current order's
amount always wins over a submitted total field.

If the order's currency, line IDs or quantities change, use **Reset amounts from
order**, review the new breakdown and save. If the order total changes, reconcile
against the new locked total. Reset does not save until you choose Save draft.
Older drafts without financial overrides start from the current order amounts.

## Customer terms

Choose Current / Custom, Builder, Fabricator or Homeowner. Selecting a saved
role template fills the Terms textarea. You can edit that wording for just the
issuing invoice. Replacing customised text asks for confirmation; Current /
Custom keeps the text as-is. The chosen key and actual text are saved as a
snapshot, so later shared-template edits never rewrite saved invoice wording.
No WordPress customer role or Admin permission is changed by this selection.

**Manage saved T&C templates** opens a separate page. Any authenticated Admin
can edit the three templates for the configured WooCommerce store. They start
with the existing terms wording; replace each with your approved wording before
using different customer-specific clauses. Saving templates is separate from
saving an invoice. Refresh an open invoice editor to load newly saved templates,
first saving any invoice work you need to keep. Template edits do not change
saved invoice snapshots or already downloaded PDFs.

Templates are plain UTF-8 text, required and limited to 4000 characters per role.
Markup is escaped in the editor, preview and PDF. Authentication and CSRF checks
protect both editing pages. Shared template storage is independent in each
configured Admin database and keyed by the WooCommerce store hash.

## Schema and deployment

Apply `db_migrations/20261218_sale_invoice_terms_templates.sql` to the target
**Admin database** before uploading the new template UI. It creates only
`dd_sale_invoice_terms_templates`, is repeat-safe and preserves existing rows.
The existing invoice draft table is still required; its JSON field stores the
new amounts and terms selection without a draft-table schema change. The older
20261209 schema bundle does not include this new table.

The new migration was applied and rerun on the local Admin database during
implementation. It has not been applied to sandbox or production databases.
Copied migration files on disk are not database deployments. Do not copy local
saved templates, drafts, `.env` values, credentials or uploaded logos into
another environment. Existing logo upload/selection controls are retained.

The workspace rollout guide `INVOICE_EDITING_DEPLOYMENT_20261218.md` lists the
complete changed-file inventory, upload order, checks and rollback steps.

## Verification

Use the local test harness for database/HTTP tests even when targeting copied
runtime code. These require a local database; they must not target live stores.

```sh
php admin/tests/sale_invoice_amounts_test.php
php admin/tests/sale_invoice_test.php --pdf
php admin/tests/sale_invoice_terms_test.php
php admin/tests/sale_invoice_database_test.php
php admin/tests/sale_invoice_http_test.php
node admin/tests/sale_invoice_browser_test.cjs
```

`DARDINI_ADMIN_TEST_ROOT` lets the amount, template, HTTP and browser tests inspect
a sandbox/production copy using local fixtures. The HTTP suite stubs WooCommerce,
uses a temporary localhost server and deletes its isolated store records. The
terms suite uses temporary tables which shadow the real tables for its own
connection. Browser tests use synthetic HTML/orders and no remote services.
