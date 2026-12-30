# Countertops CRUD Management System

## Error notifications

Admin technical failures can notify a Microsoft Teams chat in local, sandbox
and production. See [Teams error reporting](ERROR_REPORTING.md) for per-environment
webhook settings, optional early PHP capture, privacy controls, tests and rollout.
Delivery stays disabled until that environment's real webhook URL is configured.

## WooCommerce Admin Database Selection

The WooCommerce-backed admin pages load their direct MySQL connection from
`admin/.env`. Set `ADMIN_ENV=local`, `sandbox` or `production` to use the
`LOCAL_*`, `SBX_*` or `PROD_*` values respectively. Copy `.env.example` when
setting up a new environment and never commit the populated `.env` file.

The minimal local database can be created with
`db_dump/local_admin_minimal.sql`. It contains only the `dd_contact_entries`
table and a synthetic contact used to exercise the leads workflow. Product,
category and order data continues to come from the configured WooCommerce REST
API.

For the synced Quick Add and newsletter features, also apply
`db_migrations/20261123_local_admin_features.sql` to the local admin database.
It creates the two missing tables with their indexes and leaves existing
tables and data unchanged. It does not import production data.

## Separate product batch prices

Quick Add can receive separately priced batches of an existing product without
changing its older stock or public product price. See
[Product batch setup](../PRODUCT_BATCH_SETUP.md) for the plugin ZIP, required
migrations, Sales behaviour, deployment order and complete file inventory.

## Manual sale inventory validation

In **Sale Dashboard → Make a Sale**, requesting more than the available quantity
shows "inventory not available to do this sale" beside the affected product and
blocks submission. This applies to typed quantities and repeated product
additions. Correct the quantity or remove the line to clear the warning. If stock
changes before submission, the server rejection displays the same message.

## Invoice amounts and customer terms

Invoice product totals, discount, fees, shipping and tax can be edited; the grand
total is calculated automatically
without changing WooCommerce. The breakdown must balance to the calculated invoice total
before saving or downloading. A separate confirmed action optionally copies the
full financial breakdown to paid/unpaid orders, excluding cancelled/refunded ones.
Builder, Fabricator and Homeowner terms templates can be maintained separately and customised per invoice. See
[Invoice editing](INVOICE_EDITING.md) for the new migration and workflow.

## Order note text

The order editor displays WooCommerce HTML entities as readable text, such as
`2&rarr;0` becoming `2→0`. Formatting tags are removed and decoded text is escaped
before display, so encoded markup cannot execute as HTML. Existing stored notes
are unchanged.

## DIMS container lookup

Quick Add offers DIMS container suggestions in both its create and edit forms.
The dropdown spans the input width and shows colour-coded status badges.
Tap a suggestion on touch devices, or use the arrow keys and Enter to select.
Escape dismisses the suggestions. Touch scrolling does not select a container;
a tap completes on release even if the input loses focus before a click.
The picker script URL includes its file version so browsers fetch updates.
Container numbers can still be entered manually, including when DIMS is
unavailable. Existing saved values and WooCommerce metadata remain compatible:
the `container_id` field stores a container number, not the DIMS numeric ID.

### Setup

1. Open DIMS API token management (`dims/admin_tokens.php`) as a DIMS admin.
   Create a named integration token for the intended DIMS user and leave its
   expiry date blank. The token will work until revoked or its user is removed.
   Existing DIMS tokens are user credentials for other bearer-authenticated
   endpoints too; this release does not introduce endpoint-specific scopes.
2. Add the appropriate pair of settings to `admin/.env`:
   `LOCAL_DIMS_API_URL` and `LOCAL_DIMS_API_TOKEN`, `SBX_DIMS_API_URL` and
   `SBX_DIMS_API_TOKEN` or `PROD_DIMS_API_URL` and `PROD_DIMS_API_TOKEN`.
   Admin selects the pair using `ADMIN_ENV`; existing settings need no changes.
3. Set the URL to the full DIMS endpoint, for example
   `https://dardinidesigns.com/dims/api/containers.php`. HTTPS is required except
   for localhost HTTP in the local environment. Keep the token in `.env` and
   never put it in JavaScript or a request URL.

For PHP's single-worker development server, run DIMS on a separate local port
from Admin and point `LOCAL_DIMS_API_URL` there. An HTTP request from a server
back into the same worker cannot complete. PHP-FPM and servers with multiple
workers can serve both applications on the same host.

For example, from the workspace root run `php -S localhost:8003 -t .` in a
separate terminal and set the local API URL to
`http://localhost:8003/dims/api/containers.php`.

### Shared GET endpoint

Admin calls its session-authenticated proxy at `/admin/api/dims-containers.php`.
The proxy sends the bearer token to `GET /dims/api/containers.php` on the server.
Sales or another server-side consumer can call DIMS directly with its own
configured token; no Sales UI is changed by this release.

Example request (substitute your server-side token):

```http
GET /dims/api/containers.php?q=India&page=1&limit=50
Authorization: Bearer <token>
Accept: application/json
```

The optional `q` parameter searches container number and origin fields as a
literal substring, up to 255 characters. `page` defaults to 1 and `limit` to 50
(maximum 100). Results include every status and sort by container number, then
numeric ID. Search or paginate to retrieve additional matches.

```json
{
  "success": true,
  "data": [{
    "id": 12,
    "container_number": "EXAMPLE-001",
    "container_type": "40 ft",
    "container_code": null,
    "status": "in_transit",
    "origin_country": "India",
    "origin_port": "Mumbai",
    "country_port_origin": null,
    "order_date": "2026-11-01",
    "ship_date": "2026-11-10",
    "eta": "2026-12-01"
  }],
  "pagination": {"page": 1, "limit": 50, "total": 1}
}
```

Nullable values remain JSON `null`; dates use `YYYY-MM-DD`. No matches returns
an empty `data` list. Costs, payments, documents and vendor information are
excluded. The legacy origin field remains available for older records without
split country and port values.

Errors use `{"success":false,"error":"..."}` with HTTP 400 for invalid query
parameters, 401 for missing, invalid, revoked or expired credentials, 405 for
non-GET methods (`Allow: GET`) and 500 for DIMS database failures. The Admin
proxy returns 401 for an unauthenticated Admin session, 503 when unconfigured
and 502 for upstream failures, including an invalid integration token. Its
connection and total timeouts are five and ten seconds respectively. API
responses are not cached and integration credentials are never returned.

### Verification

```sh
php dims/tests/containers_test.php
php dims/tests/containers_test.php --database
php dims/tests/containers_http_test.php http://localhost:8001/dims/api/containers.php
php admin/tests/dims_containers_proxy_test.php
node --test admin/tests/dims-containers.test.cjs
```

Database tests require local development settings and roll back their freight
fixtures. HTTP tests require a running local DIMS server and an existing DIMS
user; they create temporary tokens and delete them afterwards. Proxy and picker
tests use local fixtures. No schema migration or production data import is
needed.

## Printable sales invoices

Use the green **Print** action in the sales dashboard to preview an invoice,
save a text draft and download a branded PDF. Financial data remains sourced
from WooCommerce and no order is modified. The PDF runtime is bundled, so
production does not need Composer. See [sales invoice setup](../SALE_INVOICE_SETUP.md)
for deployment files, the draft-table migration and verification commands.

## Overview

This PHP application includes SQLite-backed countertop CRUD screens and
WooCommerce-backed administration tools. Invoice PDFs use a bundled standalone
runtime; no Composer installation is needed on production.

## Features

- **Bundled PDF Runtime**: Invoice downloads need no production package installation
- **No Layout Changes**: The existing website layout remains unchanged
- **Server-Side Rendering**: All content is generated server-side for SEO benefits
- **Easy Product Management**: Add, edit, and delete countertop products from the admin panel
- **Image Management**: Multiple images per product with flexible organization
- **Specifications**: Add custom specifications for each product
- **Data Migration**: Bulk migrate existing HTML product data to the database

## File Structure

```
public_html/
├── admin/
│   ├── config.php          # Database configuration and initialization
│   ├── db.php              # Database class with CRUD methods
│   ├── index.php           # Admin dashboard (list all products)
│   ├── add.php             # Add new product form
│   ├── edit.php            # Edit existing product form
│   ├── migrate.php         # Data migration tool
│   └── README.md           # This file
├── includes/
│   └── countertops-loader.php   # Helper functions for product rendering
├── countertops-gallery.php      # Gallery page (PHP version)
├── countertop-detail.php        # Detail page (PHP version)
├── db/
│   └── countertops.db      # SQLite database (auto-created)
└── ... (existing files)
```

## Getting Started

### 1. Initial Setup

The database will be automatically created on first access. Simply visit any of these URLs:

```
http://yoursite.com/admin/index.php
http://yoursite.com/countertops-gallery.php
http://yoursite.com/countertop-detail.php
```

### 2. Migrate Existing Data

If you have existing product data in HTML files:

1. Go to `http://yoursite.com/admin/migrate.php`
2. Click "Migrate All Products"
3. All products will be imported into the database

### 3. Access Admin Dashboard

Visit `http://yoursite.com/admin/` to manage products:

- **Dashboard**: View all products
- **Add**: Create new product
- **Edit**: Modify existing product
- **Delete**: Remove a product

## Admin Interface

### Dashboard (index.php)

Shows a table of all products with:
- Product image thumbnail
- Name
- Category (badge)
- Price
- Stock status
- Date added
- Edit/Delete actions

### Add Product (add.php)

Form fields for creating a new product:
- **Product Name** (required) - Unique product name
- **Category** - Select from: Marble, Granite, Quartzite
- **Price** - Optional decimal price
- **Badge** - Display label (e.g., "In Stock", "New Arrival")
- **Product Category Label** - Technical category (e.g., "Natural Marble")
- **Short Description** - Brief description (used in gallery cards)
- **Full Description** - Detailed description (used on detail page)
- **Main Image** (required) - Path to main product image
- **Additional Images** - Multiple image paths (one per line)
- **In Stock** - Checkbox to mark availability
- **Specifications** - Add custom spec labels and values

### Edit Product (edit.php)

Same fields as Add Product, with ability to:
- Modify all product information
- View existing images
- Update or add new specifications

### Migrate (migrate.php)

Tool for importing products from HTML to database:
- Shows list of products to be migrated
- One-click migration button
- Confirmation on success

## Database Schema

### countertops table

```sql
id                      - Primary key
name                    - Product name (unique)
slug                    - URL-friendly slug (unique, auto-generated)
category                - Product category (Marble, Granite, Quartzite)
price                   - Product price (decimal)
description             - Full product description
short_description       - Brief description for gallery cards
main_image              - Path to main product image
product_category_label  - Display label for product type
badge                   - Status badge (In Stock, New Arrival, etc.)
in_stock                - Boolean availability status
created_at              - Timestamp of creation
updated_at              - Timestamp of last update
```

### countertop_images table

```sql
id                 - Primary key
countertop_id      - Foreign key to countertops
image_path         - Path to image file
alt_text           - Alternative text for image
display_order      - Order for thumbnail gallery
```

### countertop_specifications table

```sql
id                 - Primary key
countertop_id      - Foreign key to countertops
spec_label         - Specification label (e.g., "Material")
spec_value         - Specification value (e.g., "Natural Marble")
display_order      - Order for specifications display
```

## Frontend Integration

### Gallery Page (countertops-gallery.php)

The gallery page automatically:
- Loads products from the database
- Filters by category
- Renders product cards with database data
- Links to detail pages using product slugs

URL: `http://yoursite.com/countertops-gallery.php`

Query parameters:
- `?category=marble` - Filter by category

### Detail Page (countertop-detail.php)

The detail page shows:
- Product images gallery
- Product information (name, badge, category)
- Full description
- Specifications (if added)
- Contact/estimate buttons
- Link back to gallery

URL: `http://yoursite.com/countertop-detail.php?product=product-slug`

## Helper Functions

The `includes/countertops-loader.php` file provides these functions:

### getCountertops($category = null, $orderBy = 'created_at DESC')

Returns all products, optionally filtered by category.

```php
$products = getCountertops(); // All products
$marbles = getCountertops('Marble'); // Only marble products
```

### getCountertopBySlug($slug)

Returns a single product by its URL slug.

```php
$product = getCountertopBySlug('calcatta-viola');
```

### getCountertopById($id)

Returns a product by database ID.

```php
$product = getCountertopById(1);
```

### renderProductCard($product)

Renders a product card for gallery display.

```php
renderProductCard($product);
```

### getProductCategories()

Returns array of all unique categories.

```php
$categories = getProductCategories();
```

### esc($text)

Escapes output for safe HTML rendering.

```php
echo esc($product['name']);
```

## Security Features

- **SQL Injection Protection**: Uses prepared statements with PDO
- **XSS Prevention**: HTML escaping with `htmlspecialchars()`
- **Input Validation**: Required fields and type checking
- **CSRF Protection**: Built into form handling
- **Error Handling**: Exceptions handled gracefully

## Image Management

Product images should be stored in:
```
public_html/assets/marbles/
public_html/assets/granite/
public_html/assets/quartzite/
```

Example image paths:
```
assets/marbles/Calcatta_Viola/image.jpg
assets/granite/Black_Galaxy/image.jpg
assets/quartzite/Taj_Mahal/image.jpg
```

## Database Backup

The SQLite database is located at:
```
public_html/db/countertops.db
```

To backup:
1. Download the `countertops.db` file from your server
2. Keep it in a safe location
3. Upload to restore

## Troubleshooting

### Database not created
- Check write permissions on `public_html/db/` directory
- Directory will be created automatically if it doesn't exist

### Admin pages not loading
- Check PHP version (requires PHP 5.3.6+ for PDO SQLite)
- Verify SQLite extension is enabled: `php -m | grep -i sqlite`

### Images not showing
- Verify image paths are correct and relative to website root
- Check image files exist at specified paths
- Ensure proper file permissions (readable by web server)

### Products not showing on gallery/detail pages
- Check that products are migrated or created in admin panel
- Verify database file permissions
- Check PHP error logs for database errors

## Converting Back to HTML

If you want to convert back to static HTML:

1. Export all products from database
2. Generate static HTML files for each product
3. Update links accordingly

For assistance, refer to the included admin interface or SQL exports.

## Support

For issues or questions:
1. Check the admin interface help sections
2. Review error messages in browser console
3. Check PHP error logs
4. Verify database file exists and is writable

## Future Enhancements

Potential improvements to consider:
- Image upload instead of path specification
- Product search functionality
- Advanced filtering and sorting
- Product ratings/reviews
- Inventory tracking
- Export/backup functionality
- User authentication for admin panel
- Audit logging
- Multi-language support

---

**Last Updated**: 2026
**Version**: 1.0

Save/PDF prompt when the calculated total differs from WooCommerce. Only a confirmed
overwrite adds a private order note; choosing Keep original performs invoice-only
completion. See [invoice editing](INVOICE_EDITING.md).
