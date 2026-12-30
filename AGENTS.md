# Admin, Sales and DIMS workspace instructions

## Start every session and task

- Read `REPOSITORY_MAP.md` before working on Admin, Sales or DIMS.
- Read `CHANGELOG.md` in every app directory involved in the task before editing.
  The seven tracked app directories are `admin/`, `sales/`, `dims/`,
  `sbx/admin/`, `sbx/sales/`, `prod/admin/` and `prod/sales/`.
- Re-read the relevant source files and any more specific `AGENTS.md` files.
  Preserve user edits and comments. Logs provide context; current files establish
  actual behaviour. Do not assume environment copies match or are deployed.

## Laravel migration approval gate

- Before Laravel migration work, read [the migration guide](LARAVEL_MIGRATION_2027.md).
  It covers Admin/Sales/DIMS, the 3–4 month target and the current approval record.
- Creating, publishing or merging the planning documentation does not authorise
  application implementation. Until the user explicitly approves the migration
  plan/revision, do documentation only: no scaffold, container installation,
  application code or database changes. Record actual approval before starting.
- After approval, keep scope, capacity, module status, tests and handoff current.
  Do not silently omit modules or acceptance checks to meet the target date.
  Live deployments and production data changes remain separately authorised.

## Record changes

- Update each affected app's own `CHANGELOG.md` in the same task as its changes,
  including documentation, configuration and test changes. For a newly added
  app outside these seven directories, create its own log when first editing it.
- Add dated entries at the top of the history using Asia/Kolkata dates. Record
  the task, affected paths, what changed and why, checks and outcomes, remaining
  work and whether deployment occurred. Record blocked or unrun checks honestly.
- Keep entries concise. Never include credentials, tokens or personal data.
  Do not invent history or attribute pre-existing changes to the current task.
- Log sandbox and production changes separately. A copy on disk is not a live
  deployment. Do not copy one environment's log over another's.
- Update `REPOSITORY_MAP.md` when paths, dependencies or environment routing
  change. For workspace-only documentation changes, update its history below.
- Follow the user's verification requirements. Run `./bin/brew lgtm` before
  finishing edits; if unavailable here, report that limitation. Select other
  checks appropriate to the actual files changed.

## GitHub workflow for every change session

- This is a standing instruction for all future sessions in this workspace,
  including code, configuration, documentation and test changes. Commit and push
  task changes to `https://github.com/shome09/dardinidesigns.git` and open a pull
  request before completing the task. Do not stop at uncommitted local changes.
- Before editing, inspect the working tree. Use `CDX-YYYY-MM-DD` with the session's
  Asia/Kolkata date, for example `CDX-2026-12-20`. Do not commit directly to the
  default/integration branch, currently `local-development`.
- Before starting a branch for a new date, fetch GitHub and check whether earlier
  CDX work has been merged into the current integration branch. Verify PR merge
  status on GitHub; a closed-but-unmerged PR is not merged. Check for unpublished
  prior work too. If any earlier work remains unmerged, warn the user with the
  blocking branch/PR and stop before editing, pulling into the working branch,
  or creating the new date branch. Do not bypass the gate with a numbered branch.
  If status cannot be verified, stop and report that blocker.
- Once the new-date merge check passes and the working tree is clean, check out
  the integration branch and run `git pull --ff-only` from its matching origin
  branch, then create the dated task branch from that updated base before making
  changes. Stop on divergence or conflicts rather than resetting or auto-merging.
- The new-date merge gate and integration-branch pull apply only when starting
  a branch for a new date. Continuing the same task on its existing date branch
  may update its open PR without requiring it to be merged first. Do not pull
  the integration branch into that task branch automatically.
- Reuse a dated branch for continuing the same task/PR. For a separate task on
  the same date, use `CDX-YYYY-MM-DD-2`, then `-3`, rather than mixing unrelated
  changes or reusing a merged branch. Preserve existing user work; do not reset,
  stash, overwrite or commit unrelated changes automatically.
- Complete the task, relevant checks, app logs and authorised sandbox/production
  file synchronisation before committing. Keep credentials, uploaded content,
  runtime state and ignored environment copies out of Git. Stage task files
  explicitly and review the staged diff for scope and secrets.
- For every agent-created commit, use `debjit.shome99@gmail.com` as both author
  and committer email through a command-scoped override, for example
  `git -c user.email=debjit.shome99@gmail.com commit ...`. Do not write this
  preference to local, global or system Git configuration files. Check for
  inherited `GIT_AUTHOR_EMAIL`/`GIT_COMMITTER_EMAIL` overrides and verify the
  resulting commit identities. Do not rewrite existing commits unless requested.
- Push the task branch and create a PR against the current integration branch.
  Include the behaviour change, checks and their outcomes, synced files,
  deployment/migration requirements and remaining work. Use the repository's PR
  template if present. Report the branch, commit and PR link on completion.
- Leave the PR open for the user's verification and approval. Do not approve,
  merge, enable auto-merge or deploy it without a separate explicit instruction.
  The standing request authorises routine commits, pushes and PR creation;
  do not ask for that permission again except for required tool approvals.
- If authentication, connectivity, branch state or permissions block publication,
  preserve completed work and report the exact blocker. Never claim a push or
  PR succeeded without checking the remote result. Never request tokens in chat
  or store credentials in repository files or remote URLs.

## Synchronise environment copies before completion

- Treat the local app as the source of truth for shared code. Before completing
  any local app task, propagate its added, modified, renamed and removed files
  to the matching sandbox and production directories in the same task. This
  synchronisation is authorised by default; do not ask for permission again.
- Use `admin/` as the source for `sbx/admin/` and `prod/admin/`, and `sales/`
  as the source for `sbx/sales/` and `prod/sales/`. For other apps, discover
  existing counterparts before syncing. If none exist, report that limitation;
  do not invent environment paths or create a new environment as part of a sync.
- Read the destination instructions, logs and current files before changing them.
  Carry shared behaviour and comments from local source into each counterpart,
  retaining environment-specific configuration, credentials, routing and runtime
  safeguards such as production error-display settings. For configuration work,
  apply the equivalent setting or structure without copying local secret values.
- Include task-related documentation and tests where applicable. Preserve each
  environment's own `AGENTS.md` context and `CHANGELOG.md` history; add a separate
  dated log entry for each affected app rather than copying the local log.
- Keep the sync scoped to the completed task and its dependencies. Do not use a
  blanket destructive mirror or overwrite uploads, databases, logs, caches,
  backups or unrelated destination files. Review counterparts for drift and
  report material differences outside the task instead of silently discarding
  them. Propagate task-related removals only to the corresponding managed files.
- Verify the resulting shared files match local source, allowing documented
  environment differences, and run appropriate checks against the copied code.
  List synced files, verification results and any blocked sync in the completion
  report. Updating directories under `sbx/` and `prod/` is local preparation;
  uploading to live hosts or applying database migrations is a separate action.

## Refresh deployment ZIPs before completion

- After every task, sync affected local app changes into existing sandbox and
  production copies, then rebuild and replace the affected app ZIPs in those
  folders. This packaging is authorised by default. For root-only change tasks
  with no affected app package, refresh all four existing Admin/Sales ZIPs.
- Use `python3 package_environments.py --app admin` and/or `--app sales` after
  checks and independent app logs are complete. Existing targets are
  `sbx/admin.zip`, `prod/admin.zip`, `sbx/sales.zip` and `prod/sales.zip`.
  Only package actual existing counterparts; report missing ones.
- Preserve the `admin/` or `sales/` ZIP root. Exclude credentials/configuration
  secrets, uploaded data, logs, caches, dumps, nested archives and macOS metadata.
  Include bundled runtime dependencies and shipped assets. Keep target-private
  configuration and uploads on the host; these are deployment ZIPs, not backups.
- Verify candidate contents/CRC/source hashes before replacing previous ZIPs.
  Run `--verify-only` afterwards, record file counts and SHA-256 hashes, and link
  the refreshed packages in the completion report. Keep ZIPs out of Git.
- If an affected shared plugin has no environment counterpart, explain its
  separate deployment requirement. Packaging does not authorise live deployment.

## Completion reports

- When completing a task, include the outcome, verification results and any
  remaining work in the final response.
- Display every file added, modified, deleted or renamed during the task, using
  workspace-relative paths and a brief description of the change. Group files
  by app or environment where helpful. Include documentation and test files;
  do not claim pre-existing changes as part of the task. Link files when possible.
- Include the deployment status and the concrete deployment process for the
  completed change: source files or verified package, target environment and
  destination paths, prerequisites, deployment order, required migrations or
  configuration changes and post-deployment smoke checks. Include rollback steps
  where relevant. Preserve environment-specific settings and credentials.
- Distinguish local changes, prepared environment copies, packaged artefacts and
  confirmed live deployments. Do not describe an older ZIP as containing the
  change without checking its contents. Identify missing deployment information
  explicitly rather than guessing.
- If deployment is unnecessary, state that and explain why. If it remains to be
  done, provide actionable steps without implying that it occurred. Reporting
  deployment steps does not itself authorise a live deployment.

## Workspace documentation history

### 2026-12-30: Add offline Admin product labels

- Added locally rendered form/ZPL product labels and shared templates; updated
  the repository map. Synced task code/dependencies/tests/docs to both Admin
  counterparts and prepared refreshed ZIPs. No hosted deployment authorised.
- Verification, changed-file inventory, SQL prerequisites and rollback are in
  `LABELS_DEPLOYMENT_20261230.md`. `./bin/brew lgtm` is unavailable.


### 2026-12-30: Calculate invoice totals and confirm original-order changes

- Invoice total derives from editable components; Save/PDF prompt on a changed
  total and resume either invoice-only or confirmed full order overwrite.
  Private notes are written only for successful confirmed operations.
- Synced shared Admin changes, independently logged and rebuilt Admin ZIPs.
  Updated plugin note identity, docs and Laravel parity rules without authorising
  migration implementation. Full inventory: `INVOICE_CALCULATED_TOTAL_20261230.md`.
- Validation: calculation red/green, HTTP/PDF/decision/browser/persistence and
  isolated legacy/HPOS note/retry tests. `./bin/brew lgtm` is unavailable.
- Deployment: none; plugin 1.2.1 first, then matched Admin runtime. No new SQL.


### 2026-12-23: Require refreshed environment ZIPs after tasks

- Added persistent affected-app packaging rules and `package_environments.py`;
  allowlisted the script in `.gitignore` and linked it from `REPOSITORY_MAP.md`.
  Refreshed all four existing Admin/Sales environment ZIPs with independent logs.
- Packages exclude private settings/data and preserve target configuration/uploads.
  Validation covers fixture failure/unchanged-old-package, candidate CRC, exact
  source membership/content and post-replacement hashes. Full inventory and
  deployment prerequisites: `ENVIRONMENT_PACKAGES_20261223.md`.
- Deployment: none. ZIPs are local prepared artifacts, ignored by Git. No runtime
  code or credentials changed. `./bin/brew lgtm` is unavailable in this workspace.


### 2026-12-23: Fix browser reporter session-close coverage

- Auth now persists browser-reporting CSRF before session close; helper can emit
  its script after release. Updated tests/docs and copied task files to existing
  environments. Root `BROWSER_REPORTER_SESSION_FIX_20261223.md` records all files.
- Updated active sandbox mappings to the observed `sbx/admin/` and `sbx/sales/`
  directories; historical records retain their original path names.
- Validation: closed-session red/green, reporter/handler/browser and endpoint
  security regressions, syntax and copy parity. `./bin/brew lgtm` is unavailable.
- Deployment: none. Helper-first then auth; no SQL/plugin/settings changes.


### 2026-12-23: Editable invoice total and confirmed order financial overwrite

- Updated invoice/setup, repository-map and Laravel parity documentation; added
  `INVOICE_ORDER_TOTAL_DEPLOYMENT_20261223.md` with all changed paths and rollout.
  Teams alerts use Pacific PST/PDT. App/plugin logs retain independent histories.
- Validation: amount red/green, invoice/PDF/HTTP/browser, reporter and isolated
  legacy/HPOS transactional/concurrency/FIFO checks; copied-file parity and syntax.
  `./bin/brew lgtm` is unavailable because there is no `bin/brew` here.
- Deployment: none. Task files copied to existing Admin environments; shared
  plugin runtime must reach each store first. No new SQL or environment setting.
  Laravel implementation remains unapproved; its guide only updates parity rules.


### 2026-12-21: Plan the unified Laravel migration

- Added `LARAVEL_MIGRATION_2027.md` with scope, source/module registry, ownership
  contracts, OrbStack setup, data/test/cutover runbooks and an approval gate.
  Revised the schedule to the user's 3–4 month target at 4 h/day: 16 weeks plus
  one reserve week, assuming five working days and requiring an early forecast.
- Linked the guide from `REPOSITORY_MAP.md`; added the persistent approval rule
  here. Application implementation remains pending explicit plan approval.
- Validation: source/link coverage, schedule arithmetic, approval/secret review
  and Git whitespace checks. `./bin/brew lgtm` is unavailable: no `bin/brew` here.
- Deployment: unnecessary; workspace documentation only. No app/environment
  copies, containers, credentials, uploads or databases changed.

### 2026-12-20: Persist command-scoped commit email preference

- Updated `AGENTS.md` and `GITHUB_SOURCE_SETUP.md` to require the user-selected
  author/committer email for future commits without changing Git email settings.
  Existing commit history is preserved.
- Validation: documentation diff/whitespace and resulting commit identities;
  `./bin/brew lgtm` is unavailable because this workspace has no `bin/brew`.
- Deployment: unnecessary; contributor instructions only. No application or
  sandbox/production files, credentials, hosting runtime or databases changed.

### 2026-12-20: Require merged prior work before a new date branch

- Updated `AGENTS.md` and `GITHUB_SOURCE_SETUP.md` to check earlier PR merge
  status, stop with a warning on unmerged work, and fast-forward pull the
  integration branch before starting changes on a new date branch.
- The gate applies to new dates. PR #1 was merged during this follow-up without
  these changes; moved the follow-up onto `CDX-2026-12-20-2` from the updated
  integration branch for a separate review PR.
- Validation: reviewed the two-file diff and whitespace; `./bin/brew lgtm`
  is unavailable because this workspace has no `bin/brew`.
- Deployment: unnecessary; instructions only. No app or environment files,
  configuration, hosting runtime or databases were changed.

### 2026-12-20: Require dated branches and pull requests

- Added the standing per-session GitHub workflow here and documented it in
  `GITHUB_SOURCE_SETUP.md`: dated CDX branches, commits, pushes and review PRs.
  Same-day separate tasks receive numbered suffixes; user approval precedes merge.
- Validation: reviewed the two-file diff and whitespace; `./bin/brew lgtm`
  is unavailable because this workspace has no `bin/brew`.
- Deployment: unnecessary; this changes contributor instructions only. No app
  code, environment configuration, hosting files or databases were changed.

### 2026-12-20: Prepare dedicated GitHub source repository

- Added root `.gitignore`, `README.md` and `GITHUB_SOURCE_SETUP.md`; updated
  `REPOSITORY_MAP.md` for the dedicated local-source Git boundary and branch.
  Credential-free examples and independent app log entries were synced locally.
- Validation: staged source review, configuration exclusion and example parity;
  `./bin/brew lgtm` is unavailable because this workspace has no `bin/brew`.
- Deployment: none. Publishing source does not upload hosting files or apply SQL.


### 2026-12-18: Document invoice financial editing and terms templates

- Updated `SALE_INVOICE_SETUP.md` and `REPOSITORY_MAP.md`; added
  `INVOICE_EDITING_DEPLOYMENT_20261218.md` and
  `INVOICE_EDITING_CHANGES_20261218.json` for the complete file inventory, migration
  order, validation and rollback. App histories are recorded independently.
- Validation: local/copied runtime unit, persistence, HTTP/PDF and browser tests;
  shared code parity and protected configuration checked. `./bin/brew lgtm`
  is unavailable because the workspace has no `bin/brew`.
- Deployment: the repeat-safe template-table migration was applied and rerun in
  the local Admin database only. No hosting upload or sandbox/production SQL
  migration was performed. Shared template data was not copied across databases.

### 2026-12-16: Document Admin Teams error reporting

- Updated `REPOSITORY_MAP.md` for the reporter, Teams Workflow dependency and
  private limiter state. Added `ERROR_REPORTING_DEPLOYMENT_20261216.md` and
  `ADMIN_ERROR_REPORTING_CHANGES_20261216.json` for the complete changed-file
  inventory, checks, activation and rollback process.
- Validation: three-environment parity, PHP/JS syntax and isolated reporter and
  existing fixture tests. `./bin/brew lgtm` is unavailable in this workspace.
- Deployment: none. Reused the user-configured local webhook in sandbox and
  production at their request and restored correct environment selection.
  Controlled live delivery verification remains an environment setup step.

### 2026-12-16: Synchronise existing sandbox and production app copies

- Synced current local Admin/Sales shared code and tests, preserving each
  environment's settings, safeguards, data and independent histories. Updated
  `REPOSITORY_MAP.md` and `DEPLOYMENT_README.md`; added the complete file/hash
  manifest `SYNC_REPORT_20261216.json` and `SYNC_DEPLOYMENT_20261216.md`.
- Validation: 654 PHP/JS syntax checks, copied-runtime fixture tests and browser
  checks; exact outcomes are recorded in the new manifest. `./bin/brew lgtm`
  is unavailable because this workspace has no `bin/brew`.
- Deployment: none. Shared plugin/DIMS have no environment counterparts here;
  the deployment guide explains installing the plugin on the configured store.

### 2026-12-16: Require automatic sandbox and production synchronisation

- Updated `AGENTS.md` to make local source authoritative for task-related shared
  changes and require syncing existing sandbox/production counterparts before
  completion. Added mappings, verification and independent logging requirements.
- Preserve environment settings, credentials, runtime safeguards and destination
  data. Missing counterparts and unrelated drift must be reported explicitly.
- Validation: reviewed the sync policy and seven app references. `./bin/brew lgtm`
  is unavailable because this workspace has no `bin/brew`.
- Deployment: none required; this task updates shared local instructions only.

### 2026-12-15: Require file and deployment completion reports

- Updated `AGENTS.md` to require a changed-file inventory and concrete deployment
  instructions, status, checks and remaining work in task completion responses.
- Validation: checked the reporting rules and confirmed all seven app instruction
  files link to these workspace instructions. `./bin/brew lgtm` is unavailable
  because this workspace has no `bin/brew`.
- Deployment: none required; this changes local agent instructions only.

### 2026-12-15: Map Admin manual sales

- Linked the new Admin sale form, proxy and shared plugin in `REPOSITORY_MAP.md`.
  Added the workflow and endpoint contract to `PRODUCT_BATCH_SETUP.md`.
- Validation: local PHP, API, browser and isolated WooCommerce checks are recorded
  in the affected app logs. `./bin/brew lgtm` is unavailable here.
- Deployment: none.

### 2026-12-15: Add DIMS task context and history

- Added `dims/AGENTS.md` and `dims/CHANGELOG.md`. Extended the startup workflow
  and `REPOSITORY_MAP.md` with DIMS navigation and references.
- Validation: documentation links and seven-app coverage checked.
  `./bin/brew lgtm` could not run because this workspace has no `bin/brew`.
- Deployment: none. DIMS runtime, configuration and databases were not changed.

### 2026-12-15: Navigation and persistent change history

- Created `REPOSITORY_MAP.md` for Admin/Sales architecture, environment paths,
  source differences and verification references.
- Added this startup workflow, app-level `AGENTS.md` files and six independent
  `CHANGELOG.md` files. Linked the logs from the map.
- Validation: checked documentation paths and log coverage. `./bin/brew lgtm`
  could not run because this workspace has no `bin/brew`.
- Deployment: none. Application runtime and configuration were not changed.
