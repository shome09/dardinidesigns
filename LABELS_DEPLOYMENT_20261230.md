# Offline product labels — 2026-12-30

## Result and verification

Added Products → Print Labels, product-name/SKU lookup, label-only values,
form/ZPL design, PNG preview, PDF copies and browser printing. Shared templates
are isolated by configured store and use revision checks. No product/order/stock
writes, external rendering service, permanent print history or new plugin.

Bundled/pinned renderer 0.2.0, barcode 2.18.1 and colour 3.3.1 with fonts/licences.
The renderer has limited glyph/ZPL support: see admin/LABELS.md and editor help.

Checks passed: offline PNG/PDF, UTF-8 hex escaping and accented text, injection
protection, dimensions/rotation/copies and resource bounds (including parsed QR orientation and
box dimension checks at all four rotations); PDF text extraction
and physical 4×2 page size (printer-dot rounding within 0.2 pt); independent ZXing
Code 128 and QR decoding; all nine render/temporary-table, real localhost auth/CSRF
HTTP and synthetic browser suites across local/sandbox/production. Browser widths:
320/768/1024/1440. All dependency/application PHP and JS syntax checks passed;
shared module/dependency byte parity and package CRC/hash/membership verified.
First-party staged whitespace checks passed; bundled upstream files retain their
original whitespace (Composer/licence/README warnings). Composer reported no
security advisories on installation. Tests use fixtures and
fake product/template browser transport, with no live WooCommerce/Teams calls.
`./bin/brew lgtm` was attempted; there is no bin/brew in this PHP workspace.

Existing sandbox/production products.php copies lack the local desktop styling
refresh and have formatting differences in reporter calls. This task adds only
the Print Labels navigation to those files; unrelated differences are retained.
Private configuration, credentials and uploaded content were not edited or copied.

## Deployment and rollback

**Local:** migration applied and rerun successfully; no template data seeded.
**Prepared copies:** shared module, dependencies, tests, migration and docs are in
sbx/admin and prod/admin with independent histories. Packages replaced below.
**Live:** no sandbox/production upload, SQL or physical printer test occurred.

1. Back up each target Admin code/database. Confirm PHP 8.3+, MBString, Zlib, GD,
   MySQLi and an authenticated Admin session. Confirm the store URL/currency and
   actual hosting document root; public destination is /admin/, physical hosting
   paths remain unverified. No new credentials, service or plugin are needed.
2. On sandbox apply admin/db_migrations/20261230_label_templates.sql to its Admin
   database (repeat-safe). Keep target-private config and uploads. Never copy
   template data from another environment. No production database changes yet.
3. Extract sbx/admin.zip into staging, preserve /admin/ archive root, and install
   the complete label module including lib/labels and its fonts/dependencies,
   then the product navigation. Prefer atomic replacement; clear OPcache/assets.
   Tests/private configuration/uploads are intentionally excluded from packages.
4. Check login and CSRF protection; product name/SKU lookup against the configured
   store; Unicode validation; form/advanced transitions; templates across two Admin
   users; stale-template conflicts; PDF copies and actual page dimensions.
   Print at actual size on approved label stock and scan both barcode types.
   Verify label-only price edits leave WooCommerce untouched. Browser PDF viewers
   may require clicking their own Print control; allow the print popup.
5. Following sandbox acceptance and explicit deployment authorisation, repeat SQL,
   upload and smoke checks using prod/admin.zip and production settings. No blanket
   mirror/delete of protected or unrelated hosting files. Root styles remain shared.

Rollback: restore previous matched Admin files and clear OPcache/assets. Keep the
new template table/data so saved designs survive rollback; remove the navigation
with the runtime. No financial/stock restoration is needed. Drop the new table only
with separate authorisation after backing up designs and checking later usage.

## Prepared packages

| Package | Files | Bytes | SHA-256 |
| --- | ---: | ---: | --- |
| `sbx/admin.zip` | 687 | 5608987 | `76fcb56001d619d6f286d5742b171794dec8e8c5af917dce7419817997d63251` |
| `prod/admin.zip` | 681 | 5539781 | `0957033273936f62d56d769935297f04526627394276697c4639337204e7b029` |

## Complete task file inventory

No deletions or renames. Dependencies are listed individually for reproducibility.
Environment copies and packages are ignored by Git.

| Workspace-relative file | Change |
| --- | --- |
| `AGENTS.md` | Updated documentation, deployment inventory or independent task history |
| `LABELS_DEPLOYMENT_20261230.md` | Updated documentation, deployment inventory or independent task history |
| `REPOSITORY_MAP.md` | Updated documentation, deployment inventory or independent task history |
| `admin/CHANGELOG.md` | Updated documentation, deployment inventory or independent task history |
| `admin/LABELS.md` | Updated documentation, deployment inventory or independent task history |
| `admin/api/labels.php` | Added authenticated lookup/render/template interfaces and CSRF checks |
| `admin/css/print-labels.css` | Added responsive label workspace styling |
| `admin/db_migrations/20261230_label_templates.sql` | Added repeat-safe shared-template table migration |
| `admin/includes/labels.php` | Added validation, escaping, rendering and revision-aware template persistence |
| `admin/js/print-labels.js` | Added product search, editor state, templates and printing workflow |
| `admin/lib/labels/composer.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/composer.lock` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/autoload.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/bin/zpl` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/composer/ClassLoader.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/composer/InstalledVersions.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/composer/LICENSE` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/composer/autoload_classmap.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/composer/autoload_namespaces.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/composer/autoload_psr4.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/composer/autoload_real.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/composer/autoload_static.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/composer/installed.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/composer/installed.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/composer/platform_check.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/LICENSE.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/README.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/bin/zpl` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/composer.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/composer.lock` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/LICENSE-RobotoCondensed.txt` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/LICENSE-RobotoMono.txt` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/RobotoCondensed-Bold.ttf` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/RobotoMono-Bold.ttf` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/RobotoMono-Regular.ttf` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Barcode/BarcodeFactory.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Barcode/BarcodeMatrix.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Barcode/Code128.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Barcode/Code128Mode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Cli.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Exceptions/ParseException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Exceptions/RenderException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Exceptions/UnsupportedException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Exceptions/ZplException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/Encoding.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/ResolvedFont.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/TrueTypeFont.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/Typeface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/ZebraFont.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/Bitmap.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/GraphicDecoder.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/GraphicStore.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/PngDecoder.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/PngEncoder.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/Silencer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/BarcodeElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/BoxElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/CircleElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/DiagonalElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/Element.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/EllipseElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/FieldBlock.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/FontSpec.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/ImageElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/Justification.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/Label.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/Orientation.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/TextElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/TextJustification.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Options.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/OptionsImmutable.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Parser/Command.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Parser/FieldState.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Parser/Interpreter.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Parser/Tokenizer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Pdf/Document.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/BarcodeLayout.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/GlyphRaster.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Line.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Matrix.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Path.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/PdfRenderer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Placement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/PngRenderer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Shapes.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/SvgRenderer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/TextLayout.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/stilling/zpl-renderer/src/ZplRenderer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/LICENSE` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/README.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/SECURITY.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/VERSION` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/composer.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/context7.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Barcode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/BarcodeType.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Exception.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Math.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Model.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Convert.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/GsOneElementString.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Hibc.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/HibcPayload.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/AustraliaPost.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Codabar.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeFourNine.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeFourNine/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeNineThree.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneOne.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneSixK.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight/CodeOneTwoEightA.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight/CodeOneTwoEightB.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight/CodeOneTwoEightC.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight/Process.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeNine.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeNineCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeNineExt.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeNineExtCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeTwo.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/DatalogicTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/DeutschePost.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/EanEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/EanFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/EanOneThree.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/EanTwo.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/FixedLengthCheckDigit.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/FourState.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBar.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBar/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBar/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBar/Encodation.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarExpanded.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarExpandedStacked.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarLimited.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarOmni.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarStacked.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarStackedOmni.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarTruncated.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneOneFour.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneOneTwoEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/HibcOneTwoEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/HibcThreeNine.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/IataTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Identcode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Imb.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/ImbPre.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/InterleavedTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/InterleavedTwoOfFiveCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/ItfOneFour.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/JapanPost.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/KlantIndex.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Leitcode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Logmars.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Mailmark.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Mailmark/PostCode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/MatrixTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Msi.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/MsiCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Pharma.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/PharmaTwoTracks.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Planet.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Plessey.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Postnet.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Pzn.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Raw.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/RoyalMailFourCc.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/SsccOneEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/StandardTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/StandardTwoOfFiveCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Telepen.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/UpcA.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/UpcE.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Raw.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/ReedSolomon.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/AztecHint.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/AztecRange.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Bitstream.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Codeword.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Layers.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Rune.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/AztecRune.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/DatamatrixEncoding.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/DatamatrixShape.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/EncodeTxt.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/ErrorCorrection.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Modes.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Placement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Steps.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Dmre.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Dmre/DmreSize.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/Geometry.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/HanXinEccLevel.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HibcAztec.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HibcDatamatrix.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HibcQrCode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/MicroQrEccLevel.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/MicroQrEncodingMode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSeven.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSeven/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSeven/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSeven/Sequence.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSevenCompact.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/Geometry.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/QrEccLevel.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/QrEncodingMode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Raw.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/LICENSE` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/README.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/SECURITY.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/VERSION` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/codecov.yml` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/composer.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/ColorModelType.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/ColorParserInterface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/ComponentNormalizer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Css.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Exception.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/ExceptionInterface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Cmyk.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Gray.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Hsl.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Lab.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Rgb.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Template.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Pdf.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/PdfColorWriterInterface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Spot.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/SpotRegistryInterface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/UnknownComponentException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Web.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `admin/print-labels.php` | Added authenticated builder/editor UI |
| `admin/products.php` | Added Print Labels navigation; retained existing surrounding code |
| `admin/tests/labels_browser_test.cjs` | Added rendering/persistence, HTTP or responsive browser regression checks |
| `admin/tests/labels_http_test.py` | Added rendering/persistence, HTTP or responsive browser regression checks |
| `admin/tests/labels_test.php` | Added rendering/persistence, HTTP or responsive browser regression checks |
| `prod/admin.zip` | 681 | 5539781 | `0957033273936f62d56d769935297f04526627394276697c4639337204e7b029` |
| `prod/admin/CHANGELOG.md` | Updated documentation, deployment inventory or independent task history |
| `prod/admin/LABELS.md` | Updated documentation, deployment inventory or independent task history |
| `prod/admin/api/labels.php` | Added authenticated lookup/render/template interfaces and CSRF checks |
| `prod/admin/css/print-labels.css` | Added responsive label workspace styling |
| `prod/admin/db_migrations/20261230_label_templates.sql` | Added repeat-safe shared-template table migration |
| `prod/admin/includes/labels.php` | Added validation, escaping, rendering and revision-aware template persistence |
| `prod/admin/js/print-labels.js` | Added product search, editor state, templates and printing workflow |
| `prod/admin/lib/labels/composer.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/composer.lock` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/autoload.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/bin/zpl` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/composer/ClassLoader.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/composer/InstalledVersions.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/composer/LICENSE` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/composer/autoload_classmap.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/composer/autoload_namespaces.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/composer/autoload_psr4.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/composer/autoload_real.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/composer/autoload_static.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/composer/installed.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/composer/installed.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/composer/platform_check.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/LICENSE.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/README.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/bin/zpl` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/composer.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/composer.lock` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/LICENSE-RobotoCondensed.txt` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/LICENSE-RobotoMono.txt` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/RobotoCondensed-Bold.ttf` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/RobotoMono-Bold.ttf` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/RobotoMono-Regular.ttf` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Barcode/BarcodeFactory.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Barcode/BarcodeMatrix.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Barcode/Code128.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Barcode/Code128Mode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Cli.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Exceptions/ParseException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Exceptions/RenderException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Exceptions/UnsupportedException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Exceptions/ZplException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/Encoding.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/ResolvedFont.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/TrueTypeFont.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/Typeface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/ZebraFont.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/Bitmap.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/GraphicDecoder.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/GraphicStore.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/PngDecoder.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/PngEncoder.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/Silencer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/BarcodeElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/BoxElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/CircleElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/DiagonalElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/Element.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/EllipseElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/FieldBlock.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/FontSpec.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/ImageElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/Justification.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/Label.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/Orientation.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/TextElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/TextJustification.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Options.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/OptionsImmutable.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Parser/Command.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Parser/FieldState.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Parser/Interpreter.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Parser/Tokenizer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Pdf/Document.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/BarcodeLayout.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/GlyphRaster.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Line.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Matrix.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Path.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/PdfRenderer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Placement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/PngRenderer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Shapes.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/SvgRenderer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/TextLayout.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/stilling/zpl-renderer/src/ZplRenderer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/LICENSE` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/README.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/SECURITY.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/VERSION` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/composer.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/context7.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Barcode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/BarcodeType.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Exception.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Math.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Model.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Convert.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/GsOneElementString.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Hibc.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/HibcPayload.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/AustraliaPost.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Codabar.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeFourNine.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeFourNine/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeNineThree.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneOne.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneSixK.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight/CodeOneTwoEightA.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight/CodeOneTwoEightB.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight/CodeOneTwoEightC.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight/Process.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeNine.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeNineCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeNineExt.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeNineExtCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeTwo.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/DatalogicTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/DeutschePost.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/EanEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/EanFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/EanOneThree.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/EanTwo.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/FixedLengthCheckDigit.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/FourState.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBar.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBar/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBar/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBar/Encodation.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarExpanded.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarExpandedStacked.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarLimited.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarOmni.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarStacked.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarStackedOmni.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarTruncated.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneOneFour.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneOneTwoEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/HibcOneTwoEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/HibcThreeNine.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/IataTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Identcode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Imb.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/ImbPre.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/InterleavedTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/InterleavedTwoOfFiveCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/ItfOneFour.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/JapanPost.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/KlantIndex.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Leitcode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Logmars.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Mailmark.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Mailmark/PostCode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/MatrixTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Msi.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/MsiCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Pharma.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/PharmaTwoTracks.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Planet.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Plessey.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Postnet.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Pzn.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Raw.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/RoyalMailFourCc.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/SsccOneEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/StandardTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/StandardTwoOfFiveCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Telepen.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/UpcA.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/UpcE.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Raw.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/ReedSolomon.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/AztecHint.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/AztecRange.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Bitstream.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Codeword.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Layers.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Rune.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/AztecRune.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/DatamatrixEncoding.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/DatamatrixShape.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/EncodeTxt.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/ErrorCorrection.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Modes.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Placement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Steps.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Dmre.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Dmre/DmreSize.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/Geometry.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/HanXinEccLevel.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HibcAztec.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HibcDatamatrix.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HibcQrCode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/MicroQrEccLevel.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/MicroQrEncodingMode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSeven.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSeven/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSeven/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSeven/Sequence.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSevenCompact.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/Geometry.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/QrEccLevel.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/QrEncodingMode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Raw.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/LICENSE` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/README.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/SECURITY.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/VERSION` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/codecov.yml` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/composer.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/ColorModelType.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/ColorParserInterface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/ComponentNormalizer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Css.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Exception.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/ExceptionInterface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Cmyk.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Gray.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Hsl.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Lab.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Rgb.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Template.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Pdf.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/PdfColorWriterInterface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Spot.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/SpotRegistryInterface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/UnknownComponentException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Web.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `prod/admin/print-labels.php` | Added authenticated builder/editor UI |
| `prod/admin/products.php` | Added Print Labels navigation; retained existing surrounding code |
| `prod/admin/tests/labels_browser_test.cjs` | Added rendering/persistence, HTTP or responsive browser regression checks |
| `prod/admin/tests/labels_http_test.py` | Added rendering/persistence, HTTP or responsive browser regression checks |
| `prod/admin/tests/labels_test.php` | Added rendering/persistence, HTTP or responsive browser regression checks |
| `sbx/admin.zip` | 687 | 5608987 | `76fcb56001d619d6f286d5742b171794dec8e8c5af917dce7419817997d63251` |
| `sbx/admin/CHANGELOG.md` | Updated documentation, deployment inventory or independent task history |
| `sbx/admin/LABELS.md` | Updated documentation, deployment inventory or independent task history |
| `sbx/admin/api/labels.php` | Added authenticated lookup/render/template interfaces and CSRF checks |
| `sbx/admin/css/print-labels.css` | Added responsive label workspace styling |
| `sbx/admin/db_migrations/20261230_label_templates.sql` | Added repeat-safe shared-template table migration |
| `sbx/admin/includes/labels.php` | Added validation, escaping, rendering and revision-aware template persistence |
| `sbx/admin/js/print-labels.js` | Added product search, editor state, templates and printing workflow |
| `sbx/admin/lib/labels/composer.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/composer.lock` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/autoload.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/bin/zpl` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/composer/ClassLoader.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/composer/InstalledVersions.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/composer/LICENSE` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/composer/autoload_classmap.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/composer/autoload_namespaces.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/composer/autoload_psr4.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/composer/autoload_real.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/composer/autoload_static.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/composer/installed.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/composer/installed.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/composer/platform_check.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/LICENSE.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/README.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/bin/zpl` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/composer.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/composer.lock` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/LICENSE-RobotoCondensed.txt` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/LICENSE-RobotoMono.txt` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/RobotoCondensed-Bold.ttf` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/RobotoMono-Bold.ttf` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/resources/fonts/RobotoMono-Regular.ttf` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Barcode/BarcodeFactory.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Barcode/BarcodeMatrix.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Barcode/Code128.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Barcode/Code128Mode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Cli.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Exceptions/ParseException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Exceptions/RenderException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Exceptions/UnsupportedException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Exceptions/ZplException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/Encoding.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/ResolvedFont.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/TrueTypeFont.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/Typeface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Font/ZebraFont.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/Bitmap.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/GraphicDecoder.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/GraphicStore.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/PngDecoder.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/PngEncoder.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Graphics/Silencer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/BarcodeElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/BoxElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/CircleElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/DiagonalElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/Element.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/EllipseElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/FieldBlock.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/FontSpec.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/ImageElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/Justification.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/Label.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/Orientation.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/TextElement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Model/TextJustification.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Options.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/OptionsImmutable.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Parser/Command.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Parser/FieldState.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Parser/Interpreter.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Parser/Tokenizer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Pdf/Document.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/BarcodeLayout.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/GlyphRaster.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Line.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Matrix.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Path.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/PdfRenderer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Placement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/PngRenderer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/Shapes.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/SvgRenderer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/Renderer/TextLayout.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/stilling/zpl-renderer/src/ZplRenderer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/LICENSE` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/README.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/SECURITY.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/VERSION` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/composer.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/context7.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Barcode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/BarcodeType.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Exception.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Math.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Model.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Convert.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/GsOneElementString.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Hibc.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/HibcPayload.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/AustraliaPost.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Codabar.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeFourNine.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeFourNine/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeNineThree.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneOne.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneSixK.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight/CodeOneTwoEightA.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight/CodeOneTwoEightB.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight/CodeOneTwoEightC.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeOneTwoEight/Process.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeNine.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeNineCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeNineExt.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeNineExtCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/CodeThreeTwo.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/DatalogicTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/DeutschePost.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/EanEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/EanFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/EanOneThree.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/EanTwo.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/FixedLengthCheckDigit.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/FourState.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBar.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBar/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBar/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBar/Encodation.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarExpanded.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarExpandedStacked.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarLimited.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarOmni.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarStacked.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarStackedOmni.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneDataBarTruncated.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneOneFour.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/GsOneOneTwoEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/HibcOneTwoEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/HibcThreeNine.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/IataTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Identcode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Imb.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/ImbPre.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/InterleavedTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/InterleavedTwoOfFiveCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/ItfOneFour.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/JapanPost.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/KlantIndex.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Leitcode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Logmars.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Mailmark.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Mailmark/PostCode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/MatrixTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Msi.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/MsiCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Pharma.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/PharmaTwoTracks.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Planet.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Plessey.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Postnet.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Pzn.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Raw.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/RoyalMailFourCc.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/SsccOneEight.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/StandardTwoOfFive.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/StandardTwoOfFiveCheck.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/Telepen.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/UpcA.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Linear/UpcE.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Raw.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/ReedSolomon.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/AztecHint.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/AztecRange.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Bitstream.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Codeword.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Layers.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Aztec/Rune.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/AztecRune.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/DatamatrixEncoding.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/DatamatrixShape.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/EncodeTxt.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/ErrorCorrection.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Modes.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Placement.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Datamatrix/Steps.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Dmre.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Dmre/DmreSize.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/Geometry.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HanXin/HanXinEccLevel.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HibcAztec.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HibcDatamatrix.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/HibcQrCode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/MicroQrEccLevel.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/MicroQrCode/MicroQrEncodingMode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSeven.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSeven/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSeven/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSeven/Sequence.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/PdfFourOneSevenCompact.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/Compaction.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/Data.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/Encode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/Geometry.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/QrEccLevel.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/QrCode/QrEncodingMode.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-barcode/src/Type/Square/Raw.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/LICENSE` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/README.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/SECURITY.md` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/VERSION` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/codecov.yml` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/composer.json` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/ColorModelType.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/ColorParserInterface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/ComponentNormalizer.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Css.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Exception.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/ExceptionInterface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Cmyk.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Gray.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Hsl.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Lab.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Rgb.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Model/Template.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Pdf.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/PdfColorWriterInterface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Spot.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/SpotRegistryInterface.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/UnknownComponentException.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/lib/labels/vendor/tecnickcom/tc-lib-color/src/Web.php` | Added pinned offline renderer dependency, font, licence or Composer metadata |
| `sbx/admin/print-labels.php` | Added authenticated builder/editor UI |
| `sbx/admin/products.php` | Added Print Labels navigation; retained existing surrounding code |
| `sbx/admin/tests/labels_browser_test.cjs` | Added rendering/persistence, HTTP or responsive browser regression checks |
| `sbx/admin/tests/labels_http_test.py` | Added rendering/persistence, HTTP or responsive browser regression checks |
| `sbx/admin/tests/labels_test.php` | Added rendering/persistence, HTTP or responsive browser regression checks |
