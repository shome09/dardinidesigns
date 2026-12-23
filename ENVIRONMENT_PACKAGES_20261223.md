# Verified environment packages: 2026-12-23

All four existing Admin/Sales ZIPs have been rebuilt and replaced. These are
**local prepared deployment artifacts**, not live deployments and not backups.
The browser reporter/session-close fix is present in both Admin ZIPs; their
`auth.php` and `includes/error-reporter.php` match local source exactly.

## Current packages

Each ZIP has a single app root (`admin/` or `sales/`). File counts exclude
explicit directory entries. SHA-256 covers the complete ZIP bytes.

| Package | Files | Bytes | SHA-256 |
| --- | ---: | ---: | --- |
| `sbx/admin.zip` | 437 | 4687268 | `1d343ef2069d3a674b2be796d8f8ca8c659c89ad43e086af41c683e3ab1277a3` |
| `sbx/sales.zip` | 22 | 44177 | `f79047e1363eb1e7cd726c45b8ba6fca981f97891c7ec2613a18a34c381beadf` |
| `prod/admin.zip` | 431 | 4618065 | `32d67a200a27ed0f7b17918789f692baa998bb4e2681c32cb1d97dfafb229c50` |
| `prod/sales.zip` | 21 | 40264 | `8c1c4b4a3c17a5d2c17e4a8a87ce04a0c9582314f834c635e7370251ce55c9ba` |

## Build and verification

`package_environments.py` reads existing environment copies only, builds all
selected candidates, checks their exact membership/CRC/source hashes, then
atomically replaces each ZIP. If a candidate fails before replacement, old ZIPs
remain unchanged. Every replaced ZIP is verified again. Select only affected apps
on future app tasks; root-only change tasks refresh all four existing packages
under the standing user instruction. This task refreshed all four.

```sh
python3 package_environments.py --app admin --app sales
python3 package_environments.py --app admin --app sales --verify-only
```

The script does not synchronise source by itself: first complete the task-related
local-to-environment sync under `AGENTS.md`, including independent logs, then
package. It refuses missing counterparts instead of inventing directories.

Included: app runtime, bundled PDF/vendor dependencies, shipped invoice emblem,
operator documentation, independent change history and schema/migration source.
Excluded: `.env`/private environment variants, `config.ini`, `.user.ini`, configured
`wp_media_config.php` and `wc_sales_config.php`, uploads/custom logo state, logs,
caches, dumps/snapshot SQL, tests, nested archives, symlinks and macOS metadata.
Credential-free example files remain available. Do not assume these ZIPs contain
private settings or uploaded business documents; retain those on the target.

Existing ZIPs previously included `.env` and/or macOS metadata. Their replacements
omit those entries; original configured files remain untouched in the app folders.
Packages reflect each environment's actual current source, including preserved
production safeguards. Unrelated catalogue/pricing-leads drift recorded in
`INVOICE_ORDER_TOTAL_DEPLOYMENT_20261223.md` was not silently overwritten.

Verification completed:

- Fixture build retained runtime/dependencies while excluding private/data files.
- Verification rejected a stale archive after a fixture source change.
- A missing fixture counterpart failed without replacing an existing old ZIP.
- All four real ZIPs passed CRC, membership and every included content hash.
- Both Admin ZIPs contain the session-close auth/reporter fix and Pacific timestamps.
- Post-build `--verify-only` matched all four recorded ZIP hashes/counts.
- `./bin/brew lgtm` was attempted but no `bin/brew` exists in this workspace.

No runtime code, environment credentials or uploaded data changed in this task;
only package tooling/policy, documentation, environment histories and ZIPs changed.
ZIPs and environment copies remain excluded from Git.

## Deployment and rollback

No live host upload occurred. Back up target runtime/configuration first, extract
the selected environment ZIP into staging and review it before deployment.
Deploy to the site's sibling `/admin/` and `/sales/` paths. Confirm actual hosting
filesystem paths; do not mirror-delete target files absent from these packages.
Preserve/provision `.env`, private media/Sales settings, server `.user.ini` and
uploads separately. A fresh installation needs these configured from examples.
Do not blindly run SQL files just because they are in the package.

For the reporter fix, deploy `includes/error-reporter.php` before `auth.php` (or
use an atomic release), clear OPcache and reload the invoice/terms main pages.
Check `typeof window.adminReportError` is `function`, then verify normal invoice
preview/PDF and Sales access. A live Teams smoke test is separate from a type check.
The optional invoice/order overwrite also needs plugin 1.2.0 on the WooCommerce
store; the shared plugin and root styles are not included in these app-only ZIPs.

Test sandbox before production and record actual release/smoke evidence. This
packaging task requires no SQL or plugin update by itself. If rollback is needed,
restore the matching target backup/verified release without replacing credentials
or data. Code rollback does not reverse earlier financial order changes; follow
the invoice release guide for those. To undo packaging only, rebuild a reviewed
older source; no live runtime rollback is needed because none was deployed here.

## Complete task file inventory

No app runtime was edited; no files were deleted or renamed.

| Action | Workspace-relative file | Purpose |
| --- | --- | --- |
| Modified | `.gitignore` | Track the package tool; keep ZIPs/environment copies ignored |
| Modified | `AGENTS.md` | Persistent per-task package-refresh rule and workspace history |
| Modified | `REPOSITORY_MAP.md` | Package command, locations and verification reference |
| Added | `package_environments.py` | Safe candidate build, validation and replacement tool |
| Added | `ENVIRONMENT_PACKAGES_20261223.md` | This inventory, hashes, checks and deployment guide |
| Modified | `sbx/admin/CHANGELOG.md` | Independent package history/current scope path |
| Modified | `sbx/sales/CHANGELOG.md` | Independent package history/current scope path |
| Modified | `prod/admin/CHANGELOG.md` | Independent package history |
| Modified | `prod/sales/CHANGELOG.md` | Independent package history |
| Replaced | `sbx/admin.zip` | Verified sandbox Admin deployment package |
| Replaced | `sbx/sales.zip` | Verified sandbox Sales deployment package |
| Replaced | `prod/admin.zip` | Verified production Admin deployment package |
| Replaced | `prod/sales.zip` | Verified production Sales deployment package |
