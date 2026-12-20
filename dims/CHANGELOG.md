# DIMS change log

Scope: `dims/`. Read at the start of each task involving this app.
See the [workspace map](../REPOSITORY_MAP.md) and
[logging instructions](../AGENTS.md). Newest entries first; dates use
Asia/Kolkata. This log starts on 2026-12-15 and does not reconstruct earlier work.

## 2026-12-20: Prepare local source for GitHub

- Recorded local-source import preparation; runtime, credentials and databases are unchanged.
- Local Admin/Sales examples were synced to existing environment copies without
  copying secrets. DIMS has no sandbox/production counterpart.
- Git import excludes credentials, uploads, database dumps and runtime files;
  shared styles and the product-batch plugin source are included as dependencies.
- Checks: 267 local-source PHP syntax checks and invoice/PDF/Sales fixtures
  passed; staged credential exclusions and four copied examples verified.
  Import retains pre-existing whitespace issues. `./bin/brew lgtm` is unavailable
  because this workspace has no `bin/brew`.
- Deployment: none. GitHub source publication is separate from hosting or SQL
  deployment; see root `GITHUB_SOURCE_SETUP.md` for clone and configuration steps.

## 2026-12-15: Initialise persistent task history

- Added `AGENTS.md` and `CHANGELOG.md` so future sessions load DIMS context
  and record changes here. Linked DIMS history and navigation from the workspace.
- Application code, configuration, databases and pre-existing changes were
  preserved.
- Validation: documentation links and seven-app coverage checked.
  `./bin/brew lgtm` is unavailable because the workspace has no `bin/brew`.
- Deployment: none. This entry records local documentation changes only.

