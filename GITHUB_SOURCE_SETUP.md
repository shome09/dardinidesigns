# GitHub source setup

Repository: `https://github.com/shome09/dardinidesigns.git`
Development branch: `local-development`.

## Required workflow for future sessions

Every change session must commit and push its task changes to this repository
and open a PR for the user's verification and approval. The persistent rules are
in [AGENTS.md](AGENTS.md#github-workflow-for-every-change-session).

Before starting a branch for a new date, fetch and verify on GitHub that earlier
CDX work has been merged into `local-development` (or the current integration
branch if it changes). A closed-but-unmerged PR or unpublished prior work still
blocks progress. Warn with the blocking branch/PR and stop before changing files
or starting the new date branch if earlier work is unmerged or cannot be verified.
Do not bypass the check with a numbered branch.

Once clear, with a clean working tree, check out the integration branch and pull
its matching remote branch with `git pull --ff-only`. Create `CDX-YYYY-MM-DD`
from that updated base using the session's Asia/Kolkata date, such as
`CDX-2026-12-20`. Stop on divergence or conflicts; preserve unrelated user work.
Do not commit directly to the integration branch.

This merge gate and pull apply only when starting a branch for a new date.
Continue the same task/PR on its existing date branch without requiring its PR
to be merged or automatically pulling the integration branch into it. Separate
tasks on the same date use `CDX-YYYY-MM-DD-2`, then `-3`.

Finish checks, logs and authorised local sandbox/production synchronisation,
review/stage only task files, commit, push the dated branch and create its PR.
Describe the behaviour, validation, copied files and deployment requirements in
the PR. Return its link with the branch and commit. Leave it open for the user;
do not merge, enable auto-merge or deploy without separate authorisation.
Ignored environment copies remain local and credentials stay outside Git.

Use `debjit.shome99@gmail.com` for the author and committer email on every future
agent-created commit. Apply it per command, for example
`git -c user.email=debjit.shome99@gmail.com commit ...`; do not change local,
global or system Git email configuration. Account for any inherited author or
committer environment overrides and verify the resulting commit identities.
Do not rewrite previous commits unless the user explicitly requests it.

This workflow is authorised for future sessions; only required tool approvals
or concrete authentication/access blockers should interrupt publication.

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
