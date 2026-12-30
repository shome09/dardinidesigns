# Dardini unified Laravel platform: 2027 migration guide

| Field | Value |
| --- | --- |
| Document revision | 0.2, updated 2026-12-23, Asia/Kolkata |
| Plan status | **AWAITING EXPLICIT USER APPROVAL** |
| Application implementation | **NOT AUTHORISED BY THIS DOCUMENT'S CREATION** |
| Scope | Unified Admin, Sales and DIMS business platform |
| Target duration | Approximately 3–4 months after approval |
| Planning capacity | 4 hours/day × 5 working days/week = 20 hours/week |
| Delivery baseline | 16 weeks / 320 hours; week 17 provides 20 hours of reserve |
| Start date | Unset; week 1 begins after explicit migration-plan approval |
| Participants | User: business owner/reviewer; assistant: implementation and verification |

This is the shared project plan and technical handoff reference. The user can
review the scope, schedule and acceptance gates; future development sessions can
use the module registry, contracts and runbooks to resume safely.

Creating, committing or merging this documentation does not authorise Laravel
scaffolding, Docker installation, migrations or application implementation.
The user's instruction to implement the documentation plan is not recorded as
approval to start the application migration. Approval must explicitly identify
the migration plan/revision. Live deployments and production data changes remain
separately authorised actions.

## Contents

1. [Goals and scope](#1-goals-and-scope)
2. [Decisions, assumptions and evidence](#2-decisions-assumptions-and-evidence)
3. [Target architecture](#3-target-architecture)
4. [Module and source registry](#4-module-and-source-registry)
5. [Business rules and interface contracts](#5-business-rules-and-interface-contracts)
6. [OrbStack development runbook](#6-orbstack-development-runbook)
7. [Data migration strategy](#7-data-migration-strategy)
8. [Timeline and weekly deliverables](#8-timeline-and-weekly-deliverables)
9. [Verification and acceptance](#9-verification-and-acceptance)
10. [Cutover and rollback](#10-cutover-and-rollback)
11. [Risk and decision register](#11-risk-and-decision-register)
12. [Working process and session handoff](#12-working-process-and-session-handoff)
13. [Approval and completion records](#13-approval-and-completion-records)
14. [References and document delivery](#14-references-and-document-delivery)

## 1. Goals and scope

### Success criteria

- One Laravel application provides the active business workflows currently
  spread across Admin, Sales and DIMS, with consistent navigation and access.
- Existing behaviour, data relationships, financial precision, inventory
  ownership and audit guarantees survive the migration.
- WooCommerce remains the storefront and commerce system. Its batch plugin
  continues allocating and restoring batch stock.
- Each legacy workflow remains available until its replacement is tested,
  accepted and deliberately enabled. There is one writer for a business area
  at a time; users cannot mutate it through both old and new screens.
- A developer can reproduce local development through OrbStack/Compose and run
  the documented checks without using production credentials or business data.
- Completed features have traceable PRs, test evidence, reconciliation results
  and an operational owner. Source publication is not counted as deployment.

### Included work

All active modules listed in section 4 are in scope, including configuration,
permissions, operational workers, file access and compatibility endpoints needed
to operate them. Include applicable legacy countertop workflows after confirming
their usage. Shared UI components replace duplicated infrastructure; preserving
behaviour does not require a pixel-for-pixel copy of every old page.

Legacy code and the WordPress plugin remain in the repository during transition.
The goal is unified business capability, not an immediate physical merger of all
databases or a rewrite of the storefront.

### Exclusions

- Replacing WordPress/WooCommerce, public checkout or batch ledger algorithms.
- Native mobile apps, microservices, a separate React SPA or multi-company SaaS.
- New accounting, manufacturing, ERP or customer-portal features not already in
  the current applications.
- A full visual redesign, mass data cleanup or renaming all legacy tables.
- Migrating obsolete prototypes merely because their files exist.
- Automatically running production SQL, rotating credentials, uploading hosting
  files, merging PRs or retiring old applications as part of this document task.

Anything newly requested goes into a scope-change record with hours and dates
affected. Do not silently remove existing capabilities to meet the deadline.

## 2. Decisions, assumptions and evidence

### Confirmed by the user

| Decision | Baseline |
| --- | --- |
| Commerce | Keep WooCommerce and integrate Laravel with it |
| Transition | Gradual migration with the existing applications available |
| Frontend | Blade and Livewire |
| Development runtime | Docker containers through OrbStack rather than Docker Desktop |
| Effort | Approximately 4 hours per day |
| Desired duration | Approximately 3–4 months |
| Schedule origin | Relative weeks after approval, not a fixed January start |
| Code gate | No application coding before the user approves the migration plan |

### Planning assumptions

Five working days per week is an explicit assumption, not a user-confirmed
weekend commitment. At 20 hours/week, a 13–17 week window supplies 260–340 hours.
The 16-week target uses 320 hours; the optional seventeenth week adds 20 hours.
If the user means seven days/week, record that change before increasing capacity.
Do not count assistant runtime as a separate full-time engineer or assume work
continues outside active sessions.

The earlier 40–52 week estimate at 10–15 hours/week is superseded as the user's
desired schedule. A shorter target is not evidence that the effort has shrunk:
the old 400–600 hour baseline would still take 20–30 weeks at the new capacity.
The 16-week plan is therefore aggressive and conditional on discovery, reuse of
proven behaviour, stable scope and quick review feedback.

Budget each 20-hour week approximately as 12 hours implementation, 4 hours
verification, 2 hours review/UAT and 2 hours documentation/integration. Discovery
and release weeks redistribute this allocation. The schedule includes testing;
testing is not work to be added after week 16.

### Repository evidence, observed 2026-12-21

- Current applications are PHP/JavaScript, not Laravel. There is no Laravel
  scaffold or Compose project in the active source directories.
- Admin/Sales use Microsoft identity helpers; DIMS has separate user/password,
  role, session, API-token and OTP functionality.
- Admin has its feature database and a separate legacy database access path;
  DIMS has its own schema. WooCommerce has its own database and batch ledger.
- DIMS synchronization has direct REST calls plus a retry worker. DIMS audit
  writes use database triggers and connection actor context.
- Docker CLI/Compose are present. The observed context is `desktop-linux`;
  Docker Desktop exists under `/Applications`. OrbStack was not found there.
  This does not establish whether it exists elsewhere or which daemon is running.
- Sandbox/production copies exist for Admin/Sales only. No DIMS counterpart or
  Laravel environment copy has been identified in this workspace.
- Repository SQL files and deployment notes do not establish current live
  schemas, traffic, credentials, record counts or hosting capabilities.

## 3. Target architecture

Use one modular Laravel application, proposed under `platform/`, beside the
existing apps. Do not scaffold it during documentation work. When it is created,
add its own task instructions/change log and update the root Git allowlist.
Do not invent sandbox/production directories before their deployment model is
approved.

```mermaid
flowchart TD
    Staff[Staff browser] --> UI[Blade and Livewire interface]
    UI --> Access[Shared identity and permission policies]
    Access --> Domains[Catalogue / CRM / Inventory / Sales / Freight / Invoices]
    Domains --> Data[Explicit platform and legacy data connections]
    Domains --> Audit[Transactional audit and actor context]
    Domains --> Jobs[Queued jobs and scheduled commands]
    Domains --> Adapters[External integration adapters]
    Jobs --> Adapters
    Adapters --> Woo[WooCommerce REST API and batch plugin]
    Adapters --> Providers[Microsoft / FindTEU / mail and OTP / Teams]
    Woo --> Inbox[Verified webhook intake and deduplication]
    Inbox --> Jobs
    Legacy[Existing Admin / Sales / DIMS] --> Switch[Controlled module routing]
    Switch --> UI
```

### Layers and technical baseline

- Domain groups: Identity, Catalogue, Pricing, CRM, Inventory, Freight, Tracking,
  Sales, Invoicing, Integrations and Audit/Operations.
- Controllers/Livewire components handle HTTP and UI state; application services
  own workflows. Policies enforce permissions server-side. Shared Blade
  components provide navigation, tables, search, forms and feedback.
- External adapters isolate WooCommerce/batches, Microsoft, FindTEU, OTP/mail and
  Teams. Jobs use bounded retries and persist operation state where needed.
- Laravel migrations manage new platform-owned tables. Existing schemas are
  mapped explicitly before any change; avoid default pluralisation assumptions.
- Laravel 13 / PHP 8.5 is the planning baseline, subject to support and dependency
  verification at kickoff. Pin dependencies in lockfiles when implementation
  starts. Do not invent a future Laravel release number for 2027.
- Start with the database family/version needed for current MariaDB/MySQL
  behaviour, especially triggers/views/JSON. Pin the verified image during week 1.
- Use Redis for queues/cache and a local mail sink. Retain Dompdf behaviour for
  invoice parity; evaluate a maintained compatible package during foundation.
- Share identities and policies, but do not automatically join DIMS and Microsoft
  accounts by matching email. Preserve both login paths until identity mappings
  and administrator recovery have been tested and accepted.

## 4. Module and source registry

All modules below are **Not started**. Source locations establish inspection
entry points; they are not assertions that every file is active or deployed.
At discovery, expand each row into atomic tasks and confirm tables from schema
metadata and current queries, without copying row data into this document.

### Current implementation and dependencies

| ID | Capability and current source entry points | Storage/integration to verify |
| --- | --- | --- |
| M01 | Identity: `admin/auth.php`, `admin/azure-auth.php`, `dims/auth.php`, `dims/login.php`, `dims/users.php`, `dims/admin_2fa.php`, `dims/admin_tokens.php` | Microsoft allowlists/identity claims; DIMS users, API tokens and 2FA; cross-module permissions |
| M02 | Catalogue/search: `admin/products.php`, `admin/ajax/get_products.php`, `sales/products.php`, `sales/product-details.php` | Woo products, paging/filtering, media, role-dependent display |
| M03 | Product writes/media: `admin/add-product.php`, `admin/edit-product.php`, `admin/import-products.php`, `admin/api/upload-image.php` | Woo product/media API; upload storage; visibility and stock ownership |
| M04 | Taxonomy/specifications: `admin/product-categories.php`, `dims/manage_categories.php`, `dims/includes/woo_taxonomy.php` | Recursive categories, custom fields, legacy category map, Woo taxonomy maps |
| M05 | Pricing: `admin/pricing-matrix.php`, `admin/wp-pricing-matrix.php`, `dims/pricing_helpers.php`, `dims/api_lock_category_margins.php` | Admin pricing matrix, role prices, category inheritance, margins and locks |
| M06 | Quick Add/batch publication: `admin/quick_add.php`, `admin/api/quick-add-items.php`, `admin/api/add-to-woocommerce.php`, `dims/quick_add_inventory.php` | Admin `dd_quick_add_items` versus DIMS `quick_add_items`; batch receipt operation IDs |
| M07 | Manual/Admin sales: `admin/sale-create.php`, `admin/api/manual-sale.php`, `admin/js/sale-create.js` | FIFO/manual-order plugin endpoint; order-only line pricing; paid/unpaid state |
| M08 | Sales portal order entry: `sales/record-sale.php`, `sales/includes/product-batches.php` | Explicit batch selection, role/custom prices, Woo order creation and retry state |
| M09 | Order administration/analytics: `admin/sale-dashboard.php`, `admin/sale-order.php`, `admin/sale-analytics.php` | Woo orders, notes, statuses, totals and reporting filters |
| M10 | Invoice editing/PDF: `admin/sale-invoice.php`, `admin/includes/sale-invoice.php`, `admin/templates/sale-invoice.php` | `dd_sale_invoice_drafts`, store/order keys, JSON overrides, Dompdf, logos |
| M11 | Customer terms: `admin/sale-invoice-terms.php`, `admin/INVOICE_EDITING.md` | `dd_sale_invoice_terms_templates`; Builder/Fabricator/Homeowner/custom snapshots |
| M12 | Leads/contact/newsletter: `admin/leads.php`, `admin/pricing-leads.php`, `admin/api/contact-entries-api.php`, `admin/api/newsletter-subscribers-api.php` | Local/remote route ownership; `dd_contact_entries`, `dd_dardini_newsletter`, legacy leads where used |
| M13 | Legacy countertops: `admin/index.php`, `admin/add.php`, `admin/edit.php`, `sales/index.php`, `sales/view.php` | `countertops`, slab categories, images/specifications, pricing matrix; PDO/SQLite fallback |
| M14 | Inventory: `dims/inventory.php`, `dims/add_stock.php`, `dims/edit_stock.php`, `dims/adjust_stock.php`, `dims/bulk_upload.php` | `stock`, stock history, specifications, quantities, files and batch-ownership guard |
| M15 | DIMS sales/projects: `dims/manage_stock_sales.php`, `dims/projects.php`, `dims/api/update_sale.php` | DIMS `sales` and `projects`, linked customers and inventory; distinct from Woo orders |
| M16 | Customers/suppliers: `dims/customers.php`, `dims/suppliers.php`, `dims/customer_table.php`, corresponding edit/create pages | Customers, suppliers, supplier documents, deactivation and history |
| M17 | Freight/landed costs: `dims/shipping_freight.php`, `dims/freight_product_helpers.php`, `dims/api/save_freight_costs.php`, `dims/api/api/container_cost_allocation.php` | Freight headers/products/suppliers/specifications; cost allocation, margins, notes and documents |
| M18 | Containers/receipt: `dims/api/containers.php`, `dims/includes/containers.php`, `dims/api/insert_freight_to_inventory.php`, `admin/api/dims-containers.php` | Container-number versus numeric-ID semantics; bearer clients, receipt and stock effects |
| M19 | Tracking/FindTEU: `dims/tracking/`, `dims/FREIGHT_TRACKING_DASHBOARD.md` | Tracking events, latest view, expected events, sync runs and archived timelines |
| M20 | Woo product sync/reconciliation: `dims/woocommerce_sync.php`, `dims/woo_reconciliation.php`, `dims/sync_worker.php`, `dims/api/woocommerce_webhook.php` | Product links/SKUs, queues, delivery deduplication, revisions, webhook signatures and taxonomy maps |
| M21 | Audit/export: `dims/includes/audit.php`, `dims/includes/audit_schema.php`, `dims/logs.php`, `dims/export_audit.php` | `activity_logs`, triggers, actor context, external intents/results, retention and safe CSV |
| M22 | Notifications/OTP/errors: `admin/includes/error-reporter.php`, `admin/ERROR_REPORTING.md`, `dims/otp_service.php` | Teams workflows, limiter state, local mail sink and OTP providers; no values copied here |
| M23 | Concurrency/operations: `dims/api/acquire_lock.php`, `dims/api/refresh_lock.php`, `dims/api/release_lock.php`, `dims/deploy/` | Edit locks, retry worker scheduling, audit purge and migration history |
| M24 | Batch engine/shared dependencies: `wordpress-plugins/dardini-product-batches/`, `styles/` | WordPress ledger/operations; standard/fixed batches, public checkout restrictions and shared assets |

### Target behaviour and acceptance map

| IDs | Target behaviour / minimum acceptance | Dependencies | Target weeks |
| --- | --- | --- | --- |
| M01, M21–M23 | Role-aware shell, actor propagation, safe errors, permitted login methods and worker lifecycle; denied actions stay denied | Verified permissions/schema; provider configuration | 1–2; maintained throughout |
| M02 | Search, filtering, paging and product detail agree with fixtures/legacy results | Woo read adapter, roles | 3 |
| M15–M16 | Customer/supplier/project records and DIMS sales associations retain identity/history; file access remains authorised | M01, M21 | 4, 7, 9 |
| M03–M04 | Product/media writes, recursive categories and specifications retain mappings, visibility and inheritance | M02, M21, M24 contract | 5–6 |
| M05 | Representative pricing cases and margin locks match legacy calculation outcomes at required precision | M04, confirmed formulas | 6, 8 |
| M14 | Add/edit/adjust/import reject forbidden ownership changes and preserve quantities/history on failure | M04–M05, M21, M24 | 7 |
| M17–M18 | Freight costs, containers and receipts reconcile to source; repeat receipt cannot duplicate stock | M14, audit, receipt/batch contracts | 8 |
| M19 | Manual/FindTEU tracking preserves archives, time zones and current data on provider failure | Freight identifiers, provider fixtures | 9 |
| M20, M23 | Reconciliation, sync retries, webhook validation and lock recovery survive duplicate/out-of-order work | Stable ownership and transaction boundaries | 10; adapters start week 2 |
| M06–M08, M24 | Quick Add, FIFO/manual orders, explicit Sales batches, pricing and safe retries agree with plugin behaviour | Inventory ownership, verified plugin/API | 11 |
| M09–M11 | Orders and invoice output match expected totals/notes; draft isolation, terms snapshots and PDF failure protection pass | Woo reads, invoice draft schema | 12–13 |
| M12–M13 | Active leads/newsletter/legacy workflows are covered or have an explicitly approved retirement decision | Usage evidence and remote endpoint ownership | 13 |
| All | Browser, contract, data and operational checks pass; owner accepts module before routing/cutover | All required modules and release runbooks | 14–17 |

For each atomic task, add: owner, status, estimate/actual hours, source evidence,
target route/service, data owner, acceptance test IDs, PR, deployment state and
next action. Status vocabulary: Not started → In progress → Implemented →
Verified → User accepted → Live → Legacy retired. Never skip states by inference.

## 5. Business rules and interface contracts

### Stock, batch pricing and sales

- WooCommerce's batch plugin owns tracked stock allocation, FIFO, cancellation
  and refund/restocking. Laravel uses its established endpoints; it must not
  directly edit the WordPress batch ledger or replicate allocation mathematics.
- DIMS may manage independently owned stock. For batch-managed linked products,
  preserve its guard against local stock/price writes and its revision checks.
- Preserve standard versus fixed-price batches and public-checkout restrictions.
  Sales selection and Admin automatic FIFO are different supported workflows.
- Preserve the exact overselling feedback: `inventory not available to do this sale`.
  Backend availability checks remain authoritative despite reactive UI previews.
- Order-only pricing must not change catalogue/batch prices. Preserve paid/unpaid
  behaviour and uncertain-result retries using the original operation identifier.

### Finance, invoices and record identity

- Do not equate DIMS local sales with Woo orders or a DIMS customer with a Woo
  customer without an explicit mapping. Preserve all source identifiers.
- Keep currency-aware decimal/minor-unit calculations; do not introduce binary
  floating-point rounding into persisted financial reconciliation.
- Invoice equation: product totals − discount + fees + shipping + tax = calculated
  invoice total. Grand total is read-only; Save/PDF prompt when it differs from WooCommerce;
  Keep original writes neither order financials nor notes; preserve the
  separate confirmed full-breakdown overwrite for paid/unpaid orders, excluding
  cancelled/refunded orders, with conflict checks, audit snapshots and safe retries. Fees may be signed. Keep currency/quantity/line checks,
  read-only refunds, preview/save differences and previous-draft preservation.
- Preserve invoice store/order isolation and older JSON drafts. Terms selection
  copies a snapshot; subsequent shared-template changes cannot rewrite it.
- Retain logo uploads/selection, escaping, multi-line terms and PDF layout checks.

### Integration contracts and compatibility

Before changing an existing endpoint, record its method/path, auth, payload,
identifiers, validation/errors, consumers, side effects, idempotency and tests.
Do not invent a new wire format merely because Laravel can provide one.

| Boundary | Compatibility requirement |
| --- | --- |
| WooCommerce REST and plugin API | Preserve request meaning, batch semantics, operation identifiers and failure handling; no direct Woo database writes |
| DIMS container lookup | Keep bearer-authenticated clients working; preserve container number versus numeric-ID interpretation |
| Woo webhooks | Verify signatures, acknowledge safely, deduplicate deliveries and reject stale revisions; avoid sync feedback loops |
| Microsoft sign-in | Preserve tenant/access restrictions, callback security and permission mappings through an established library |
| FindTEU | Adapter/parser fixtures; failed fetch/parse leaves current tracking unchanged; keep expected versus completed events separate |
| Teams errors | Server-derived actor, relative source, environment, redaction and bounded rate-limited delivery; no webhook values in browsers |
| Files/media | Preserve URLs or provide authorised redirects/adapters; local images must not be assumed reachable by remote WooCommerce |

Use compatibility routes under the old paths until callers are verified migrated.
During coexistence use an explicit route/feature switch; do not route by random
traffic splitting for write workflows. New internal APIs can use normal Laravel
contracts, but externally visible replacements need a documented compatibility
or versioning decision first.

### Audit, workers and permissions

Retain database-trigger audit semantics on reused schemas. Supply actor and
operation context for HTTP, queues, CLI and webhooks on every relevant connection;
reset context between jobs to avoid leaking the previous actor. Verify that a
business rollback removes row-audit writes and that audit failure rejects the
business write. Model observers alone are not an equivalent replacement.

External request intent/result records are separate from row history. A timeout
does not prove the provider made no change. Retry only with established operation
identity or after provider reconciliation. Never retry an uncertain mutation
blindly. Do not run legacy and Laravel workers over the same work simultaneously.

Authorisation lives in backend policies as well as navigation. Builder,
Fabricator and Homeowner invoice templates are customer-document choices, not
administrator access roles. Preserve that distinction.

## 6. OrbStack development runbook

These are future steps after plan approval; no install/context switch or service
startup occurred while preparing this guide.

1. Record existing Docker contexts, active projects, mapped ports and volume
   locations. Back up needed Docker Desktop volumes before changing runtimes.
   Switching contexts does not migrate volumes and does not replace a backup.
2. Install/start OrbStack using its documented process. Inspect contexts, then
   select the verified OrbStack context. Do not delete Docker Desktop, volumes,
   host databases or existing services as part of setup.
3. Confirm ARM64-compatible images on Apple Silicon, Compose availability,
   available memory/storage and port conflicts with Homebrew/Herd services.
4. After version checks, scaffold `platform/` and add Sail/Compose services for
   Laravel, the verified database engine, Redis, local mail, queue worker and
   scheduler. Use the same PHP runtime for HTTP/CLI/worker and pin dependencies.
5. Bind-mount source; keep database data in named volumes. Use host ports 8080
   for the app and 5173 for Vite if free; document alternatives before use.
   Keep database/Redis unexposed to the host unless a tool needs loopback access.
6. Copy placeholder-only examples to ignored local environment files, generate
   application secrets locally and provision isolated databases. No production
   secrets, dumps or uploaded customer/supplier documents enter the repository.
7. Default adapters to fixtures/local sinks. External writes, real OTP, Teams
   and sync workers remain disabled until specifically configured for testing.
8. Validate host/container DNS and callback URLs. Use `host.docker.internal` for
   a necessary host service; containers use Compose service DNS for each other.
   Register/test Microsoft callbacks only for the intended dev host.
9. Run smoke checks: health, login callback, DB/Redis connection, job execution,
   scheduler tick, frontend hot reload, file storage and local mail receipt.
10. Add a tested clean-clone setup/backup/restore guide and CI equivalent. Never
    recommend `docker compose down -v` as an ordinary stop/restart command.

Example commands for an approved, already configured project (not executed now):

```sh
docker context ls
docker context show
cd platform
docker compose config --quiet
./vendor/bin/sail up -d
./vendor/bin/sail artisan about
./vendor/bin/sail artisan test
./vendor/bin/sail npm run dev
./vendor/bin/sail stop
```

Compose supplies separate worker/scheduler lifecycles; do not accidentally start
duplicates manually. Record exact service names and ports after scaffolding.
Avoid printing rendered Compose environment values into shared logs.

Production is a separate topology: verified hosting must support the required
PHP runtime, HTTPS/public document root, persistent workers, scheduler, storage,
backups and required database privileges. Sail is not a production deployment
specification. Validate the hosting fit by the end of week 2.

## 7. Data migration strategy

### Ownership and connections

Maintain a platform metadata database for new framework/identity/operational
records, with explicit connections to the existing Admin/DIMS data as necessary.
Initially mapping an existing table is acceptable if audit/access guarantees
are preserved. Unifying the interface does not require moving every table first.

For each domain, record read owner, write owner, connection and transition point.
Only the enabled application writes that domain. Disable the legacy mutation
routes and corresponding workers when Laravel takes ownership, not just their
navigation links. Cross-domain old/new links must be deliberate and authorised.

### Repeatable import and reconciliation

1. Inspect real schema metadata with authorised read-only access: versions,
   tables, columns, indexes, constraints, triggers/views, collations and migration
   history. Record evidence, not private row values. Do not run old SQL bundles
   indiscriminately or assume a local migration exists in production.
2. Define source/store/entity/ID mappings and preserve external Woo references.
   Keep namespaces separate for identically named tables or overlapping IDs.
3. Implement imports with preview/dry-run, checkpoints and repeat-safe updates
   where possible. Record deterministic handling of missing/duplicate mappings.
4. Rehearse against isolated, sanitised data. Check required relationships,
   record counts, stock totals, monetary values, dates and representative history.
5. Copy files through an access-controlled process with a source-to-target
   manifest, size/hash checks and missing-file report; preserve URLs or map them.
6. Establish a final write-freeze/sync boundary for actual moves. If old schemas
   remain in use, verify no second writer has been introduced instead of making
   unnecessary copies. Account for queued jobs and external pending operations.
7. Stop cutover on unexplained discrepancies. Capture results and user acceptance
   before enabling writes. Retain a verified backup and legacy ID mapping.

Use additive schema changes during coexistence where possible. Reinstall/update
audit triggers deliberately after audited columns change, with required
privileges and a write pause. Rehearse reversibility; do not claim every schema
or data migration is safely reversible through a generated `down()` method.

Never infer that DB rollback reverses provider requests, uploaded files or
messages. Reconcile external effects separately and preserve their operation IDs.

## 8. Timeline and weekly deliverables

The table is a target work breakdown, not evidence that each large module fits
20 hours. The first two weeks must produce task-level estimates and a complete
backlog. A viable 16-week forecast needs that backlog to fit the remaining
capacity including review/testing. The user decides any change to hours, scope
or finish date; no module is silently postponed or dropped.

| Week | Hours | Deliverable | Exit evidence |
| --- | --- | --- | --- |
| 1 | 20 | Discovery: active route/feature inventory, schema/access evidence, module boundaries, permission matrix, integration and credential remediation prerequisites | Every registry row has tasks/owner/estimate; unresolved facts have named gates |
| 2 | 20 | OrbStack/Laravel foundation, role-aware shell, adapters, actor context, CI, database/hosting decision and first vertical slice | Clean-clone local smoke test; permission/audit probe; capacity forecast approved |
| 3 | 20 | Read-only catalogue/product detail and baseline dashboards | Legacy/fixture result comparison; browser search/filter/paging and role checks |
| 4 | 20 | Customers, suppliers and project records with authorised document foundations | CRUD/history/relationship checks and first user acceptance session |
| 5 | 20 | Product creation/edit/import, media and Quick Add data forms | Woo/media contract tests; mapped IDs and visibility preserved |
| 6 | 20 | Recursive taxonomy, specifications, role pricing, margins and locks | Golden calculation cases, hierarchy mapping and denied-write tests |
| 7 | 20 | Stock editing/adjustment/import, DIMS local sales/project links | Quantity/history reconciliation; batch-ownership and concurrency tests |
| 8 | 20 | Freight products/costs, containers, receipt and cost allocation | Repeat receipt protection; cost/stock totals and audit tests |
| 9 | 20 | Freight tracking/FindTEU, document workflows and remaining record pages | Timeline/archive preservation, provider failures and file authorisation |
| 10 | 20 | Complete sync/reconciliation, webhook intake, retries, workers and lock recovery | Duplicate/out-of-order/retry scenarios; no double workers or sync loops |
| 11 | 20 | Quick Add publication, Admin manual sale and Sales batch order entry | FIFO/explicit selection, availability, paid/unpaid and uncertain-result tests |
| 12 | 20 | Order views, invoice editor, terms templates, logo and PDF parity | Financial/snapshot/PDF regression evidence; user invoice review |
| 13 | 20 | Leads/contact/newsletter, active legacy countertop features, analytics and uncovered registry tasks | All active capabilities mapped to implementation or user-approved retirement |
| 14 | 20 | Full-system integration/UAT, migration and rollback rehearsal | Permission, inventory, finance, audit and file reconciliation pass |
| 15 | 20 | Sandbox operational rehearsal, approved module releases, worker/storage/monitoring checks | User accepts release candidates; operational runbook demonstrated |
| 16 | 20 | Approved production cutovers, smoke tests, handoff and stabilisation | Release evidence and reconciliation; legacy retirement only where safe |
| 17, reserve | 20 | Unplanned defects or final stabilisation within approximately four months | Reserve use recorded; unresolved gaps explicitly rescheduled |

Month-level goals: month 1 foundation/pilot; month 2 catalogue/inventory/freight;
month 3 sync/sales/invoices; month 4 complete acceptance and controlled cutovers.
Week 12 is an ambitious pilot milestone, not a promise of whole-platform release.

### Forecast and stop points

- End of week 1: publish itemised estimates and high-risk spikes. Identify scope
  that cannot be estimated until schema/hosting/identity facts are available.
- End of week 2: compare remaining task hours with 280 baseline hours (or 300
  including week 17). If they do not fit, present a revised forecast before
  proceeding on a knowingly unachievable schedule.
- End of weeks 4, 8 and 12: compare actuals with estimates, defects, acceptance
  backlog and remaining capacity. Reforecast dates and record user decisions.
- Week 14: if migration, audit or stock tests fail, keep legacy paths available;
  a calendar deadline never grants a release exception.
- No guaranteed whole-platform completion date until discovery confirms scope.
  More hours, phased business milestones or a later finish require user choice.

## 9. Verification and acceptance

### Test layers

- Domain tests for pricing, quantity/stock rules, invoice arithmetic, inheritance
  and validation. Keep representative legacy fixtures as comparison evidence.
- Laravel feature/contract tests for policies, CSRF, APIs, forms, webhooks and
  adapters. Real database tests use the verified engine, not SQLite substitutes
  for trigger/locking behaviour.
- Browser tests for reactive search, errors, keyboard navigation, responsive
  pages, forms, batch selection and printable/exported output.
- Integration rehearsals use isolated datasets and explicit sandbox services.
  Mocked tests do not count as live provider verification.
- Reconciliation tests for source identities, relationships, row counts, stock,
  money, audit events and uploaded files.

### Required acceptance scenarios

| Test group | Required scenarios |
| --- | --- |
| Access | Each existing role/portal can perform permitted operations and is denied others; logout/expiry/callback/OTP and API-token handling work |
| Inventory | Simultaneous sales cannot oversell; stale UI is rejected server-side; local DIMS writes cannot bypass Woo batch ownership |
| Batches/orders | Standard/fixed pricing, FIFO versus explicit selection, paid/unpaid orders, cancellation/refund/restock and retry identity |
| Sync | Failed remote call preserves local commit and retry state; duplicate/out-of-order webhook cannot regress inventory; workers recover safely |
| Pricing | Currency precision, role/custom prices, inherited fields/margins, locks and landed-cost allocation agree with golden cases |
| Invoices | Fixed total, signed fees, reconciliation, stale lines/currency/quantities, old drafts, custom terms snapshots, escaping, logos and PDF failures |
| Freight/tracking | Receipt retry, stock/cost reconciliation, historical time zones, archive/expected events and failed provider response |
| Audit | HTTP/queue/CLI/webhook actors; rollback removes row events; audit failure blocks write; external intent/result correlation and safe CSV |
| Files | Authorised read/upload/delete, blocked unauthorised access, migrated file checks and preserved links |
| Operations | Worker restart, scheduler, cache/config change, provider timeout, redacted Teams errors, backups and rollback rehearsal |

Existing regression entry points include:

```text
admin/tests/manual_sale_api_test.php
admin/tests/sale_invoice_amounts_test.php
admin/tests/sale_invoice_test.php
admin/tests/sale_invoice_http_test.php
admin/tests/sale_invoice_browser_test.cjs
sales/tests/record_sale_batches_test.php
dims/tests/audit_database_test.php
dims/tests/category_tree_database_test.php
dims/tests/batch_inventory_test.php
wordpress-plugins/dardini-product-batches/tests/
```

Inspect setup before executing any existing test: some need services or mutate
fixtures. Use isolated test databases and fake providers; do not execute migration
runners or sync workers on the live store as part of routine verification.

A module is complete only when its functionality, permissions, tests, data/file
reconciliation, user acceptance, release instructions and rollback requirements
are recorded. Every known gap has an owner and disposition. Retire a legacy
route only after its replacement is accepted and the data/writer transition is
safe. Audit and security controls cannot be waived merely to finish on time.

## 10. Cutover and rollback

### Prerequisites before any live release

Confirm target hosting, verified release commit, runtime/database compatibility,
secret provisioning, public document root, writable storage, worker/scheduler
supervision, backup restore evidence and the authorised maintenance window.
Define module switches, redirects, smoke checks, support owner and rollback
triggers. Exact server paths/commands are intentionally not guessed here; record
and rehearse them once hosting is selected.

### Per-module deployment order

1. Accept the sandbox release and its reconciliation report. Obtain live change
   authorisation; PR approval alone is not production deployment approval.
2. Back up relevant database, files and runtime; verify the matching release and
   a restoration path. Preserve target-specific secrets, uploads and safeguards.
3. Pause affected legacy writers/workers and drain or checkpoint pending jobs.
   Record the last processed identifiers and unresolved provider operations.
4. Apply only reviewed migrations/imports with the required privileges and audit
   maintenance. Verify data/files and triggers before reopening writes.
5. Deploy the verified application, configure secrets/caches and start the one
   intended worker/scheduler set. Enable the selected module routing switch.
6. Smoke-test login/denials, representative reads and approved writes, stock,
   finance, audit, jobs, document access and notification handling.
7. Monitor errors/failed jobs, sync backlog, provider failures and reconciliation.
   Record time, commit, migration results, acceptance and observed limitations.

### Rollback decision

Stop new writes when stock, money, permissions, audit or data integrity differs
from acceptance. Determine whether Laravel has made new local or provider writes.
If no write/schema boundary was crossed, revert the module routing and matching
runtime/configuration as rehearsed. If writes occurred, reconcile/export those
changes first and use a tested compatible rollback or forward fix. Never restore
a stale DB backup over valid new orders or assume remote Woo writes disappear.

Restore legacy code and schema as a compatible set where required. Retain new
invoice override/snapshot data: older invoice code ignores those fields, so do
not issue/resave customised invoices with incompatible old code. Legacy taxonomy
and audit schema changes also have version-specific rollback constraints.

## 11. Risk and decision register

| ID | Risk or unknown | Required resolution / owner | Gate |
| --- | --- | --- | --- |
| R01 | 320-hour target is materially smaller than the original effort estimate | Assistant itemises tasks/actuals; user decides capacity/scope/date tradeoff | End of weeks 1–2 |
| R02 | Actual production schema/privileges and data volume unknown | Verify metadata, trigger/view compatibility and sample migration duration with authorised access | Week 1; no live SQL assumed |
| R03 | Hosting may not support persistent workers or required PHP/DB | User supplies intended hosting; assistant demonstrates a compatible deployment model | End of week 2 |
| R04 | Different identity/role models across portals | Approve permission matrix and deliberate account mapping/recovery; no email-only auto-linking | Before access cutover |
| R05 | Two inventory/sync writers cause divergence or duplicate receipts | Domain writer matrix, idempotency, worker transition and reconciliation | Before any write-module release |
| R06 | External timeouts leave uncertain mutations | Keep operation identity and external intent/result tracking; provider reconciliation before retry | Adapter acceptance |
| R07 | FindTEU public HTML changes | Parser fixtures, bounded failure and preservation of old data | Tracking acceptance |
| R08 | Files, undocumented routes or legacy features missing | Usage/source inventory plus file manifest; user-approved retirement decisions | Week 1 and final parity review |
| R09 | Hardcoded OTP-provider tokens exist in DIMS source | User rotates/revokes exposed values; authorised implementation moves config to secrets/env and adds generic credential checks; never reproduce values here | Before enabling provider or production parity |
| R10 | Business owner review/access delays consume target capacity | Record blocked hours, provide reviewable PRs and revise forecast | Weekly |
| R11 | Database consolidation expands scope | Map existing tables first; separately approve structural moves not required for unified workflows | Schema decision |

R09 is an observed source issue that earlier Git import checks missed; this
documentation does not claim that rotation, history cleanup or remediation has
already occurred. Revocation/rotation is required even if code is later removed.

Decisions to record during discovery: exact PHP/Laravel/package pins, database
engine/version, hosting/runtime paths, identity mapping, target URL/routing,
retained external clients, file-storage location, production access procedure
and measured acceptance performance on representative datasets. These are
explicit gates, not permission to improvise changes against live systems.

## 12. Working process and session handoff

### Responsibilities and collaboration

The user owns business priorities, missing workflow clarification, access,
acceptance and approvals. The assistant owns scoped implementation proposals,
code/checks, source comparisons, documentation and honest reporting. Work is
performed in active sessions; this is not an autonomous background schedule.

For each week: select bounded tasks, estimate them, implement after approval,
verify, open review PRs, record acceptance/actual hours and reforecast. Keep
business-as-usual defects separate so they do not disappear into migration hours.

### Mandatory source-control workflow

Follow [AGENTS.md](AGENTS.md) and [GitHub setup](GITHUB_SOURCE_SETUP.md). Before a
new date branch, verify previous work is merged, warn/stop if it is not, and
fast-forward pull the integration branch before edits. Use dated CDX branches,
scope-only staging, per-command author/committer email overrides, checked pushes
and review PRs. No Git email configuration edits, automatic merges or deployment.

Preserve current local → sandbox/production synchronisation rules when existing
Admin/Sales shared code changes. Read destination instructions/history first.
The new platform has no environment counterparts yet; report this rather than
creating them as a side effect. Root-only planning docs do not need app copies.

### Start every migration session

1. Read workspace instructions, this guide and the relevant current source/logs.
2. Check section 13 for explicit approval; if pending, do documentation only.
3. Check working tree, prior PR status and required branch/pull preflight.
4. Read the last handoff, selected module tasks, ownership contract and blockers.
5. Implement only the next bounded approved task; include its meaningful checks.
6. Update status/evidence, logs, environment copies where applicable and handoff.
7. Commit/push/open or update the PR; return files, checks, blockers and deployment
   status. Do not claim deployment, migration or acceptance without evidence.

### Current handoff

| Field | Current value |
| --- | --- |
| Programme phase | Documentation and approval |
| Approved migration revision | None |
| Application work completed | None |
| Modules M01–M24 | All Not started |
| Containers installed/switched by this task | None |
| Databases migrated by this task | None |
| Live deployments by this task | None |
| Capacity baseline | 20 h/week; five working days assumed |
| Next action | User reviews this guide and explicitly approves or requests revisions |
| First implementation task after approval | Week 1 discovery, permission/schema inventory and itemised capacity forecast |

Append a dated handoff after each working session: revision/phase, module/tasks,
branch/PR/commit, actual hours, tests and results, migrations/deployments with
evidence, remaining gaps, blocked decisions and the exact next task.

## 13. Approval and completion records

### Migration-plan approval

| Field | Value |
| --- | --- |
| Status | Awaiting explicit user approval |
| Revision presented | 0.2 |
| User approval statement/reference | Not received |
| Approval date/time | Not set |
| Week 1 start | Not set |
| Approved capacity/schedule assumptions | Pending acceptance of five-day, 20 h/week forecast |
| Approved exceptions/scope changes | None |

Do not fill approval fields by inference from a documentation commit/merge or
from a request to revise the plan. Record the actual user approval statement
and revision before starting application code. Once explicitly approved, do not
repeatedly ask permission for routine in-scope implementation; deployment and
separate destructive actions still follow their applicable approval boundaries.

### Module acceptance record template

```text
Module/task IDs:
Scope and source evidence:
PR and verified release commit:
Test/reconciliation evidence:
User acceptance reference and date:
Data/writer transition and pending external operations:
Target environment and deployment authorisation:
Migration/backup/rollback evidence:
Live smoke checks and monitoring results:
Known gaps, owner and resolution date:
Legacy routes/workers retired, or reason retained:
```

Scope-change records must state request, affected modules, added/removed work,
estimated hours, schedule impact and user approval. Completion means all active
registry items are accepted/live or explicitly retired by the user, with safe
data continuity and operational handoff. Week 16 alone is not completion.

## 14. References and document delivery

### Repository references

- [Workspace map](REPOSITORY_MAP.md) and [instructions](AGENTS.md).
- [Admin setup](admin/README.md), [batch workflow](PRODUCT_BATCH_SETUP.md) and
  [container API](CONTAINER_API_SETUP.md).
- [Invoice rules](admin/INVOICE_EDITING.md) and
  [invoice migration/rollback](INVOICE_EDITING_DEPLOYMENT_20261218.md).
- [DIMS synchronization](dims/WOOCOMMERCE_SYNC.md),
  [audit guarantees](dims/AUDIT_TRAIL.md) and
  [freight tracking](dims/FREIGHT_TRACKING_DASHBOARD.md).
- [Teams errors](admin/ERROR_REPORTING.md) and
  [existing deployment context](DEPLOYMENT_README.md).

### Official tooling references

References checked 2026-12-21; recheck compatibility before scaffolding.

- [Laravel releases and support](https://laravel.com/php/docs/releases): framework
  support cadence and version requirements.
- [Laravel Sail](https://laravel.com/php/docs/sail): Compose-based local runtime
  and supported PHP versions, including the PHP 8.5 planning baseline.
- [Laravel starter kits](https://laravel.com/php/docs/starter-kits): Blade/Livewire
  foundation; confirm exact package versions during implementation.
- [OrbStack Docker/Compose](https://docs.orbstack.dev/docker/): compatible Compose
  commands, bind mounts and named volumes.
- [OrbStack networking](https://docs.orbstack.dev/docker/network): container DNS,
  port forwarding and host connectivity.

### This documentation release

Changed files: added `LARAVEL_MIGRATION_2027.md`; updated `REPOSITORY_MAP.md` with
its entry point; updated `AGENTS.md` with the persistent approval guard/history.
No app runtime, app history, environment settings/copies, Docker state, secrets,
database or uploaded file is changed by this release. No files are removed.

Validation: module/source path and internal-link checks, timeline arithmetic,
approval-gate review, secret-pattern review and `git diff --check` before commit.
`./bin/brew lgtm` must be attempted; it is unavailable in this PHP workspace
because there is no `bin/brew`. No application tests are claimed by a document
review. Documentation-only changes do not require app environment synchronisation.

Publication process: verify prior PR merges, fast-forward pull integration,
create the dated branch, commit only these three documents using the requested
command-scoped identity, push and open a review PR. Leave it open for the user.
No hosting upload, migration or deployment is required. Rollback is a reviewed
documentation revert; preserve the pending implementation approval gate.

### Revision history

| Revision | Date | Change |
| --- | --- | --- |
| 0.2 | 2026-12-23 | Update invoice parity rules for editable total and explicit order overwrite; Laravel implementation approval remains pending |
| 0.1 | 2026-12-21 | Initial detailed guide; user-confirmed Woo/gradual/Livewire decisions; revised 3–4 month target at 4 h/day; implementation remains pending approval |
