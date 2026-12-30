Current behaviour (2026-12-30): the invoice total is read-only and calculated from
its breakdown. Save/PDF ask whether to update the order when totals differ.
Only confirmed overwrite writes a private note. See
[the current rollout](INVOICE_CALCULATED_TOTAL_20261230.md); older editable-total
wording below describes the prior release.

# Sales invoice setup

Each order in `admin/sale-dashboard.php` has a green **Print** button below
Edit and Trash. Print opens an editable invoice preview. Administrators can
update the preview, save its text as a draft or download a PDF.

## Production installation without Composer

The PDF renderer is bundled in `admin/lib/dompdf/`. Upload that entire directory
with the application, including its internal runtime libraries, fonts and
licences. **Do not run Composer on production.** No package manager, browser
binary, external PDF service or runtime download is required.

Use PHP 8.1 or later with the existing MySQLi and cURL extensions, plus DOM and
MBString for PDF rendering. GD is recommended for image support. Intl is
optional; when available, it supplies currency-specific decimal precision.
The renderer uses its bundled fonts and the local invoice emblem.

Deploy these application files:

| File | Purpose |
|---|---|
| `admin/sale-dashboard.php` | Green Print action beneath Edit and Trash |
| `admin/sale-invoice.php` | Authenticated preview, text editing and PDF download |
| `admin/includes/sale-invoice.php` | Validation, amounts, rendering and draft storage |
| `admin/templates/sale-invoice.php` | Shared branded HTML/PDF layout |
| `admin/sale-invoice-terms.php` | Shared customer T&C template editor |
| `admin/js/sale-invoice.js` | Live reconciliation and terms radio controls |
| `admin/db_migrations/20261218_sale_invoice_terms_templates.sql` | Shared template table |
| `admin/assets/invoice-emblem.svg` | Local brand emblem |
| `admin/lib/` | Standalone PDF runtime and source/version notes |
| `admin/db_migrations/20261202_sale_invoice_drafts.sql` | Invoice draft table |

Keep existing `.env` files and WooCommerce credentials unchanged. The invoice
feature uses the existing Admin database and WooCommerce configuration.

## Database migration

Back up the configured Admin database, then import
`admin/db_migrations/20261202_sale_invoice_drafts.sql` into that database using
your hosting control panel, phpMyAdmin or another MySQL client.

The migration creates `dd_sale_invoice_drafts` and can be run again safely.
It does not import production data or change existing tables. Web requests do
not run schema migrations. Apply it in each environment where invoices are used.
The migration has already been applied to the local Admin database.

## Preview, drafts and downloads

- Open **Print** for an order to load its current WooCommerce data and saved
  invoice draft, if one exists.
- Edit invoice number/date, customer details, business address/contact, notes
  and terms, plus invoice-only financial amounts. **Update preview** refreshes
  the document without saving.
- **Save draft** retains text, financial overrides and terms snapshots for later visits. Drafts are shared by Admin
  users and isolated by WooCommerce store and order. The latest successful save
  takes precedence; the editor and save timestamp appear beside the form.
- **Download PDF** uses the submitted invoice text and balanced amounts, renders
  the document, saves the draft and downloads `invoice-<order_id>.pdf`.
- Product descriptions, quantities, currency and refunds are read-only. Product
  totals, discount, fees, shipping, tax and invoice total are editable; the
  breakdown must match the edited invoice total before Save or PDF. Normal actions
  are invoice-only. A separate confirmation can overwrite order financials. PDFs
  are generated in memory and are not retained on the server. If PDF rendering fails, the previously saved draft is preserved.

The invoice number defaults to the public WooCommerce order number, with the
order date as the initial invoice date. Numbers can be edited but are not
automatically sequenced or checked for uniqueness across different orders.

Amounts use the order currency. Item totals are before discounts; the summary
shows subtotal, discounts, fees, shipping, tax and the edited invoice total.
Refunds appear separately and do not replace the original order total. This
document does not calculate a new payment balance.

The US Letter portrait design follows the supplied reference, including its
warm grey paper, muted typography, ruled table, signature/date area and sage
footer. The emblem and wordmarks are local interpretations rather than original
logo artwork. The header reads **INVOICE**, not BOL. Business/contact defaults
and pickup terms come from the reference and can be edited in each draft.

## Invoice amounts and customer T&C templates

Subtotal recalculates from edited product totals. The editor shows any difference
from the edited invoice total and blocks saving/PDF export until it
balances. Preview can show work in progress. Changed order currency, product IDs
or quantities require a reset/review; legacy drafts retain current order defaults.

Builder, Fabricator and Homeowner radio options copy a shared template into the
editable Terms field. The invoice stores that text as a snapshot. Shared-template
edits cannot rewrite saved invoices. **Manage saved T&C templates** opens a
separate authenticated editor; initial wording matches the existing terms until
an Admin saves approved customer-specific text.

Apply `admin/db_migrations/20261218_sale_invoice_terms_templates.sql` before
uploading these features. It creates only the new shared template table; existing
draft JSON stores financial overrides without altering the draft table. The old
20261209 schema bundle does not include it. The new migration was applied and
rerun locally; sandbox/production databases have not been migrated by this task.

See [invoice editing details](admin/INVOICE_EDITING.md) and the
[18 December rollout/inventory](INVOICE_EDITING_DEPLOYMENT_20261218.md).

## Verification

From the workspace root:

```sh
php admin/tests/sale_invoice_test.php --pdf
php admin/tests/sale_invoice_database_test.php
php admin/tests/sale_invoice_http_test.php
```

Database and HTTP tests require local Admin settings. Database fixtures roll
back; HTTP fixtures use a temporary localhost server, mocked WooCommerce orders
and isolated draft records which are removed afterwards. HTTP tests create
sample PDFs under the system temporary directory for visual inspection.

After deployment, open Print for a known order, save a text draft, reopen it
and download the PDF. Confirm the quantities, currency, totals, terms and footer.
Also check an order with multiple pages. A missing draft table produces a setup
message; an unavailable WooCommerce order produces a recoverable error.

The bundled Dompdf release, download source and archive checksum are documented
in `admin/lib/README.md`. Retain its licences and deploy the complete replacement
directory when updating the library.

Current optional order-write workflow and rollout: [2026-12-23 release](INVOICE_ORDER_TOTAL_DEPLOYMENT_20261223.md).
