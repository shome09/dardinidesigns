# DIMS audit trail

Business row mutations are recorded by database triggers in `activity_logs`.
The audit insert and its business statement participate in the same transaction:
an audit failure rejects the business statement, including autocommit statements.
Existing multi-statement transaction boundaries are preserved. An explicit
rollback removes both the business changes and their row audit records.

The application connection supplies the session user, API user or system actor
before each query or prepared-statement execution. One operation ID groups a
request or CLI invocation. SQL run outside DIMS is labelled `database` / system
unless connection audit context is explicitly supplied.

## Coverage

| Module | Audited tables and paths | Verification |
| --- | --- | --- |
| Inventory | `stock`, including add/edit, adjustments, bulk import, Quick Add and freight insertion | Database test: create, prepared update, no-op, rollback, audit failure |
| Sales | `sales`, including sale edits, restocks and project sales | Insert/update/delete triggers installed and enumerated |
| Freight | `shipping_freight`, products, suppliers, product notes, product specification values and documents | All save APIs, legacy pages and deletes use the audited connection; trigger coverage enumerated |
| Customers | `customers`, including quick customer creation and deactivation | Insert/update/delete triggers enumerated |
| Suppliers | `suppliers`, `supplier_documents`, including legacy supplier editors | Insert/update/delete triggers enumerated |
| Projects | `projects` and their `sales` associations | Insert/update/delete triggers enumerated |
| Taxonomy | `categories`, `subcategories`, custom field definitions and product custom values | Insert/update/delete triggers enumerated |
| Pricing | Stock/category margins, locks and freight cost allocations | Changes recorded on their business rows |
| Quick Add | `quick_add_items` and resulting stock mutations | Insert/update/delete triggers enumerated |
| Tracking | Actual tracking updates and expected events, including FindTEU replacement | Row events grouped with initiating user and request |
| Users/security | `users`, `api_tokens`, `two_factor_auth` | Database test: secret redaction and user-deletion preservation |
| WooCommerce | Stock and taxonomy maps, signed webhook updates, imports and CLI workers | Named webhook actor; Woo writes have external intent/result events |
| External operations | Woo write requests and FindTEU fetches | Independent connection persists intent before the request |
| Audit CSV | Export request, filters and fixed ID cutoff | CSV tests: filters, multiple batches, sorting, cutoff and formula neutralisation |

Specialised history tables, sync queues, delivery deduplication, sync archives,
OTP values, login timestamps and lock heartbeats are excluded to avoid recording
credentials or duplicate operational noise. Reads and login attempts are not
audited. Audit records are never audited recursively.

Deletes capture related business rows referenced by foreign keys before removal.
The `related_before_delete_*` snapshots identify the prior relationship and do
not imply that every child was deleted: the foreign key may instead set it null.
The old specialised business histories keep their existing retention rules.

## Values and credentials

Update entries contain changed fields only; creates/deletes contain snapshots.
Passwords, tokens, hashes, OTPs and credential fields are redacted. Changes to
these fields still produce an event. Signed query parameters are stripped from
URL/link/path fields. Arbitrary notes should not contain credentials.
The existing logger accepts arrays and legacy JSON strings without double
encoding. Historical records remain as originally recorded, with actor names
backfilled where the user still exists. No historical edits are reconstructed.

## Admin viewer and CSV

Open `logs.php` as an administrator. Filter by user, action, module/table, record
ID, actor type, source, outcome, operation ID, dates or search text. Timestamps
are UTC. Details are rendered as text rather than HTML.

Export CSV downloads every matching record in the current sort order, not just
the visible page. The export uses a fixed maximum audit ID and a repeatable-read
snapshot. Rows are fetched in keyset batches. UTF-8 BOM, standard CSV quoting and
formula-prefix neutralisation support opening the file in spreadsheets safely.
JSON before/after/context values remain within quoted cells. An empty export
contains only headers. No export is stored on the web server.

An `external_request` with `pending` outcome is an intent. Its matching
`external_result` is correlated by `external_operation_id` in related context.
A pending intent without a result may represent an interrupted or completed
remote operation whose result could not be persisted. Verify the provider state
before any manual retry; remote changes cannot be undone by SQL rollback.
Use outcome `unresolved` in the viewer/export to find intents with no matching
result. File upload and document-delete operations use the same intent/result
pattern; file contents are never copied into audit history.

## Deployment

Back up the database and current code. Stage and test on the production MariaDB
version, then use a maintenance window with application writers and workers
paused. Do not install/drop triggers while application writes are active.

```sh
php run_migrations.php --only=20261120_activity_audit.sql
php install_audit.php
```

The installer requires CREATE/DROP TRIGGER privileges and installs 75 triggers
across 25 business tables. It must finish successfully before reopening writes.
Use the intended production trigger-definer account, not a local `root` definer.
The SQL migration runs once; the trigger installer can be rerun during maintenance.
Reinstall after adding business columns so the audit definitions include them.

Deploy these files together:

```text
config.php
includes/audit.php
includes/audit_schema.php
includes/audit_query.php
includes/audit_retention.php
logs.php
export_audit.php
install_audit.php
purge_audit.php
api/api/auth.php
api/woocommerce_webhook.php
woocommerce_sync.php
tracking/includes/findteu.php
image_helpers.php
api/upload_freight_documents.php
add_supplier.php
edit_supplier.php
edit_freight.php
edit_freight_new.php
migrations/20261120_activity_audit.sql
```

Do not deploy the test scripts or local credentials. Verify admin and non-admin
CSV access, one manual edit, one API edit, one integration change and a rollback
on staging. Retain the prior application and database backups as a matched
rollback point. This audit is not tamper-proof against privileged database users.

## Retention

No cron is required. Administrators can use **Purge logs older than 3 years**
on the Audit Logs page. The page shows the eligible count and UTC cutoff; the
button is disabled when no records qualify. Confirmation is required, and the
POST is protected by a session CSRF token. Filters do not limit the purge.

Only entries strictly older than three calendar years are removed, in batches
of 1,000. Each batch and its purge audit event commit together. A failure rolls
back that batch; earlier committed batches remain deleted. The result reports
the actual deletion count, and the cutoff is fixed to the page preview.

The CLI remains available for troubleshooting: preview with `php purge_audit.php`
and apply with `php purge_audit.php --apply`. No schedule needs to be configured.

## Tests

`php tests/audit_database_test.php` creates and removes an isolated database. It
tests installation, row snapshots, prepared-statement identity, no-op suppression,
transaction rollback, a forced audit-insert failure, credential redaction, deleted
users and CSV pagination/cutoff behaviour. Other tests can still run against
the migrated local schema. Homebrew's `./bin/brew` runner is not present here.
