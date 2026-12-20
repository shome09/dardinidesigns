# GitHub source setup

Repository: `https://github.com/shome09/dardinidesigns.git`
Development branch: `local-development`.

## Clone and configure

```sh
git clone --branch local-development https://github.com/shome09/dardinidesigns.git
cd dardinidesigns
cp admin/.env.example admin/.env
cp admin/wp_media_config.example.php admin/wp_media_config.php
cp sales/wc_sales_config.example.php sales/wc_sales_config.php
cp dims/.env.example dims/.env
```

Edit these local files with the intended environment's credentials and endpoints.
The configured media/Sales files are ignored because the existing application
loads them directly. `.env` files are also ignored. Never force-add credentials.
Existing local configured files were preserved during the initial import.
For legacy Admin database settings, use an ignored `admin/config.ini` rather
than committing private configuration. Refer to `admin/config.php` for keys.

Serve this repository as a document root with sibling `/admin/`, `/sales/`,
`/dims/` and `/styles/` paths. Configure PHP/MySQL, Azure redirect URLs, database
permissions and writable upload paths for your environment. Bundled Admin PDF
dependencies are included; no Composer install is introduced by this import.
Restore uploaded assets separately from an authorised backup if needed.

Read [the repository map](REPOSITORY_MAP.md), [Admin setup](admin/README.md),
[batch setup](PRODUCT_BATCH_SETUP.md) and [invoice editing](admin/INVOICE_EDITING.md)
before enabling workers or applying migrations. Local Admin can target a remote
WooCommerce store; do not assume local mode prevents remote mutations.

## Source boundary

Included: current local app files, tests, schema migrations, bundled PDF runtime,
shared styles, product-batch plugin source and workspace Markdown documentation.

Excluded: sandbox/production copies, credential-bearing configurations, `.env`,
uploads, DIMS asset documents, logs, caches, archives, databases and known SQL
data snapshots. Existing historical application PHP files remain source unless
they contain a credential backup. No existing local source was deleted.

Sandbox/production still exist locally and keep their independent histories.
Credential-free examples were synced there; DIMS has no such counterparts.
Their histories are not published in this development-only repository.

## Checks and deployment

The import checks staged paths/content for credentials and data snapshots,
validates PHP examples, verifies copied examples match, and runs Git whitespace
checks. All 267 application PHP syntax checks passed, as did invoice amount,
PDF and Sales batch fixture tests. Four copied configuration examples match local.
Git whitespace checks reported pre-existing issues in the imported source; they
were retained to avoid unrelated edits. The task-added files pass whitespace
checks. The import changes no application behaviour. `./bin/brew lgtm` is
unavailable because this workspace has no `bin/brew`.

A Git push publishes source only. There is no deployment workflow in this import.
To deploy, back up target runtime/configuration and database, prepare a matching
environment configuration, review pending migrations and apply only those needed
by the target, then upload the selected app source to `/admin/`, `/sales/` and
`/dims/` with shared styles at `/styles/`. Install/update the batch plugin on the
configured WordPress store as described in `PRODUCT_BATCH_SETUP.md`.
Preserve uploaded assets and credentials. Smoke-test login, catalogue, inventory,
manual sale and invoice preview/PDF in sandbox before production.

See [deployment prerequisites and ordering](DEPLOYMENT_README.md) and
[the invoice migration guide](INVOICE_EDITING_DEPLOYMENT_20261218.md). Hosting
paths and remote database migration status must be checked before deployment.
Rollback uses the target's backup/release, retaining configuration and data;
review feature-specific rollback rules before reverting invoice code.

## Files changed for this import task

Existing source is imported without claiming it as newly implemented work.
No source files were removed or renamed. Git metadata is local to `.git/`.

| Action | Workspace-relative file | Purpose |
| --- | --- | --- |
| Added | `.gitignore` | Local-source scope and private/data exclusions |
| Added | `README.md` | Repository entry point |
| Added | `GITHUB_SOURCE_SETUP.md` | Configuration, publication and deployment guidance |
| Modified | `AGENTS.md` | Workspace documentation history |
| Modified | `REPOSITORY_MAP.md` | Dedicated Git repository context |
| Added | `admin/wp_media_config.example.php` | Credential-free media configuration |
| Added | `sbx/admin_sbx/wp_media_config.example.php` | Matching sandbox example |
| Added | `prod/admin/wp_media_config.example.php` | Matching production example |
| Added | `sales/wc_sales_config.example.php` | Credential-free Sales configuration |
| Added | `sbx/sales_sbx/wc_sales_config.example.php` | Matching sandbox example |
| Added | `prod/sales/wc_sales_config.example.php` | Matching production example |
| Modified | `admin/CHANGELOG.md` | Local Admin task history |
| Modified | `sales/CHANGELOG.md` | Local Sales task history |
| Modified | `dims/CHANGELOG.md` | DIMS task history |
| Modified | `sbx/admin_sbx/CHANGELOG.md` | Independent sandbox Admin history |
| Modified | `sbx/sales_sbx/CHANGELOG.md` | Independent sandbox Sales history |
| Modified | `prod/admin/CHANGELOG.md` | Independent production Admin history |
| Modified | `prod/sales/CHANGELOG.md` | Independent production Sales history |
