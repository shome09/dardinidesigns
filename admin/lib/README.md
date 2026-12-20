# Bundled invoice PDF runtime

This directory includes the official standalone Dompdf 3.1.6 release and its
runtime libraries, fonts and licences. Upload the entire `dompdf/` directory
with Admin. No Composer command, package manager or runtime download is needed.

Source: https://github.com/dompdf/dompdf/releases/tag/v3.1.6

Archive: `dompdf-3.1.6.zip`

SHA-256: `05df8ee4907325ed2e09a139de9784325f761b43a049297155499270163ac94d`

Application code loads `dompdf/autoload.inc.php` directly. Preserve the bundled
licences when deploying or updating this library. Remote resources, embedded
PHP and JavaScript are disabled by the invoice renderer.
