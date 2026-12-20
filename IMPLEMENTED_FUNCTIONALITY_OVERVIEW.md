# Dardini System Functionality Overview

## 1. Record Sale

Sales representatives can record a sale directly from a product’s details page.

The form:

- Uses the pricing matrix to determine pricing.
- Collects customer information.
- Defaults the customer country to the United States.
- Records the responsible sales representative.
- Creates a WooCommerce order.
- Saves the order note as a private WooCommerce note.

```mermaid
flowchart LR
    A[Open Product] --> B[Record Sale]
    B --> C[Load Pricing Matrix]
    C --> D[Enter Customer and Sale Details]
    D --> E[Create WooCommerce Order]
    E --> F[Save Sale Rep and Private Note]
```

## 2. Sales Dashboard

The Admin area includes a Sales Dashboard that displays WooCommerce orders.

Administrators can:

- Search by order number, customer, or price.
- Filter orders by date range.
- View customer, product, payment, and sales representative details.
- Edit or update orders.
- Delete orders.
- Export order information as CSV.
- Open a complete order-management screen.

WooCommerce remains the main source for order information.

## 3. Sales Analytics

WooCommerce analytics are available on a separate page instead of appearing on the main Sales Dashboard.

Analytics include:

- Sales totals.
- Order counts.
- Monthly comparisons.
- Top-selling products.
- Product quantities and revenue.
- Currency-based totals.

```mermaid
flowchart TD
    A[WooCommerce Orders] --> B[Sales Dashboard]
    A --> C[Analytics Page]
    B --> D[Search, Edit and Export Orders]
    C --> E[Sales Trends and Product Performance]
```

## 4. DIMS and WooCommerce Inventory Sync

DIMS and WooCommerce now share product and inventory information in both directions.

### DIMS to WooCommerce

When a DIMS product is synchronized:

- DIMS landed cost becomes the WooCommerce regular price.
- Available DIMS quantity becomes WooCommerce stock quantity.
- The product name and description are transferred.
- Newly created WooCommerce products are hidden from the public gallery.
- A permanent link is created between the DIMS item and WooCommerce product.

### WooCommerce to DIMS

When a linked WooCommerce product is changed:

- Product name and description can update DIMS.
- Price updates the DIMS landed cost.
- Stock quantity updates DIMS inventory.
- Signed webhooks protect incoming updates.

```mermaid
flowchart LR
    A[DIMS Inventory] -->|Product and stock updates| B[WooCommerce]
    B -->|Signed product updates| A
    C[Admin Product Editor] --> B
    B --> D[Admin and Sales Dashboards]
```

## 5. Inventory Synchronization Controls

The DIMS inventory page includes several synchronization tools:

- **Sync Product:** Checks and synchronizes one specific product.
- **Sync WooCommerce Products:** Imports WooCommerce products missing from DIMS.
- **Run Sync Worker:** Processes pending or previously failed synchronization jobs.
- **DIMS Sync:** Opens a reconciliation screen for reviewing product links and errors.

Before creating a WooCommerce product, the system checks:

1. Its linked WooCommerce product ID.
2. Its generated DIMS SKU.
3. Its original SKU, when unique.
4. If no match exists, it creates a new WooCommerce product.

```mermaid
flowchart TD
    A[Click Sync Product] --> B{Linked WooCommerce ID exists?}
    B -->|Yes| C[Update Existing Product]
    B -->|No| D{Matching SKU exists?}
    D -->|Yes| E[Link and Update Product]
    D -->|No| F[Create Hidden WooCommerce Product]
    C --> G[Sync Complete]
    E --> G
    F --> G
```

## 6. Reliable Synchronization

Product changes are placed in a synchronization queue.

The sync worker:

- Processes pending product changes.
- Retries temporary failures.
- Records successful and failed attempts.
- Prevents inventory changes from being lost during network or WooCommerce outages.

```mermaid
flowchart LR
    A[DIMS Change] --> B[Sync Queue]
    B --> C[Sync Worker]
    C -->|Success| D[WooCommerce Updated]
    C -->|Failure| E[Retry Later]
    E --> C
```

## 7. Product Dashboard Improvements

The Admin product dashboard now:

- Displays WooCommerce stock quantity.
- Allows quantity editing.
- Sends linked quantity changes back to DIMS.
- Places visible, in-stock products first.
- Places visible, out-of-stock products below them.
- Places hidden products at the bottom.
- Includes shortcuts for Sales, Pricing, Leads, DIMS synchronization, and the DIMS application.

The Sales product dashboard follows the same product-priority ordering.

## 8. Admin Security

The shared Admin login now:

- Expires after eight hours of inactivity.
- Is tied to the IP address used during login.
- Requires another login if the IP address changes.
- Applies authentication checks to live product filtering.
- Leaves the separate Sales login behavior unchanged.

```mermaid
flowchart TD
    A[Admin Login] --> B[Record Login IP and Activity]
    B --> C{Request within 8 hours?}
    C -->|No| D[Require Login]
    C -->|Yes| E{IP Address Matches?}
    E -->|No| D
    E -->|Yes| F[Allow Admin Access]
    F --> B
```
