# Product label printing

Open **Products → Print Labels**. Search by name or SKU, select a product, then
edit label-only values. Catalogue prices, stock and orders are never written.
The price field contains the store currency and selling price; it may be hidden
by removing its text element. Products without an SKU need an explicit barcode
value or removal of that element. QR values are separate from barcode values.

The form supports text, Code 128, QR and boxes/lines, position/size in mm,
rotation and text alignment. Label dimensions can be entered in inches or mm.
Default is 4×2 inches at 8 dpmm (203 DPI); 12/24 dpmm are offered as 300/600 DPI.
These are thermal printer nominal densities. Maximum 40 elements, 200 mm per
side, 12 million dots, 64 KB ZPL and 100 copies. One label per PDF page.
Text must fit Windows-1252 glyph coverage; UTF-8 hex-escaped fields use ^CI28.
Code 128 uses printable ASCII without > invocation characters.

Advanced ZPL supports the commands listed in the editor. Unknown commands,
printer/download commands, additional labels and oversized numeric parameters
are rejected. Output dimensions are controlled by the form, not ^PW/^LL.
Product placeholders must follow ^FH_^FD, e.g. ^FH_^FD{{name}}^FS.
Form → advanced creates reusable placeholders, not selected product values.
Returning to the form asks before replacing advanced changes. Manual literal
text typed into advanced ZPL is part of the template; avoid storing private data.
Templates share layouts among logged-in Admin users for the configured store.
They do not save product field values or copies. Load a saved template to update
it; Save as new duplicates it. A concurrent edit/deletion returns a conflict.

Preview and PDF use the same bundled local renderer. No CDN or external rendering
service is contacted. Print opens the PDF viewer: use its Print control if needed,
100% / Actual size, correct paper size and disabled headers/footers. Preview does
not guarantee physical printer calibration; confirm using a test label and scanner.

## Installation

Requires PHP 8.3+, MBString, Zlib, GD and MySQLi; bundled fonts and dependencies
must be deployed with admin/lib/labels. No Composer installation on the host is
needed. Versions are locked by composer.lock; composer install --no-dev --no-scripts
--no-plugins in that directory reproduces dependencies. Renderer and fonts retain
upstream licences. No external service credentials or printer agent is required.

Apply db_migrations/20261230_label_templates.sql to each environment's **Admin**
database before using shared templates. It is repeat-safe. Template data is
store-scoped and must not be copied between environment databases. Rendering
works independently of template database availability.

Unexpected service failures use a generic Admin/Teams report that omits label
content. Browser reporter integration is retained. Rendering responses are private
and non-cached; PDFs/images are not saved to a permanent history.

## Tests

- php admin/tests/labels_test.php (offline rendering and bounds)
- php admin/tests/labels_test.php --database (local temporary tables only)
- python3 admin/tests/labels_http_test.py (localhost server, real auth/CSRF)
- node admin/tests/labels_browser_test.cjs (Chrome, fake product/template transport)

Set DARDINI_ADMIN_TEST_ROOT to a copied Admin directory to verify its runtime.
Tests never call WooCommerce/Teams. Physical scanner/print and hosted PHP version
checks remain deployment acceptance checks. See the root LABELS_DEPLOYMENT_20261230.md
for package hashes, inventory, rollout and rollback.
