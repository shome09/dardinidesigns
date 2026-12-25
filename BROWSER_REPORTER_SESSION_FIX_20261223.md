# Browser reporter after session close: 2026-12-23

## Cause and correction

`sale-invoice.php` and `sale-invoice-terms.php` release their session lock before
rendering HTML. The browser script loader previously required an active session,
so it omitted `error-reporter.js` and `window.adminReportError` was undefined.

Successful Admin `requireLogin()` now prepares/persists the reporting CSRF token
while the session is writable. The script loader can reuse that token after
`session_write_close()` without reopening sessions after output. It will not
invent a token in a closed session: the endpoint must be able to validate the
same persisted value. Anonymous, disabled and out-of-scope instrumentation remain
excluded. Existing JavaScript, endpoint validation and webhook settings are unchanged.

The isolated handler loader now removes only the automatic boot call, preserving
helper definitions below it, including the Pacific timestamp formatter.

## Validation

- Closed-session regression failed before the fix and passed after it.
- Tests cover an existing token after close, first authenticated request followed
  by close, persistence after reopening, missing closed-session token and anonymity.
- PHP handler, reporter/PST/PDT, localhost endpoint security and mocked browser
  suites passed against local, sandbox and production code copies (12 suite runs).
- Nine PHP syntax checks, copied-file parity and protected setting hashes passed.
- Tests use synthetic identities, fake transports and temporary local services;
  no live Teams message or store request was made.
- `./bin/brew lgtm` was attempted but this workspace has no `bin/brew`.

## Deployment

No live deployment occurred. Source is updated locally and in the existing
`sbx/admin/` and `prod/admin/` copies. The sandbox directories have been renamed
to `admin`/`sales`; the repository map and active workspace instructions now use
those observed names. Historical reports retain their older paths. No directory
was created, renamed or deleted by this fix, and existing ZIPs were not rebuilt.

For sandbox first, then production after acceptance:

1. Back up the two target runtime files and preserve environment credentials.
2. Upload `includes/error-reporter.php` **first**, then `auth.php`, under the live
   site's `/admin/`. The new auth calls the new helper; do not upload auth first.
   Use `sbx/admin/` for sandbox and `prod/admin/` for production. Confirm actual
   hosting paths. An atomic matching-file deployment is also suitable.
3. Clear PHP OPcache and reload the main invoice page. No logout is normally
   needed: the next authenticated request prepares the token. Existing reporter
   JavaScript and `api/report-client-error.php` must already be deployed.
4. In the **main page/top-frame** developer console, check:

   ```js
   typeof window.adminReportError
   // Expected: "function"
   ```

5. Check the invoice-terms page too. If still undefined, inspect the page's
   script tag/request and confirm the selected environment has reporting enabled.
   Do not publish its webhook or session tokens while troubleshooting.
6. Any actual notification smoke test requires an intentionally controlled test;
   the type check itself sends no notification. Verify normal invoice/PDF actions.

No plugin release, database migration or environment-variable change is required
for this fix. PHP-side reporting remains available independently.

Rollback: restore the previous `auth.php` first, then the previous reporter helper
(or restore the pair atomically), clear OPcache and reload. No data rollback is
needed; the old closed-session browser coverage gap would return.

## Complete changed-file inventory

Eight source files are committed; ten additional files are prepared in ignored
environment copies. No files were deleted or renamed by this task.

| Action | Workspace-relative file | Change |
| --- | --- | --- |
| Modified | `AGENTS.md` | Current sandbox paths and independent workspace history |
| Modified | `REPOSITORY_MAP.md` | Current sandbox paths and reporter coverage reference |
| Added | `BROWSER_REPORTER_SESSION_FIX_20261223.md` | Inventory, checks, deployment and rollback |
| Modified | `admin/auth.php` | Prepare the reporting token after authentication |
| Modified | `admin/includes/error-reporter.php` | Reuse persisted tokens after session close |
| Modified | `admin/tests/error_reporter_handlers_test.php` | Closed-session/auth regressions and robust test loader |
| Modified | `admin/ERROR_REPORTING.md` | Explain token preparation and session-close behaviour |
| Modified | `admin/CHANGELOG.md` | Local task history |
| Modified | `sbx/admin/auth.php` | Synced auth preparation |
| Modified | `sbx/admin/includes/error-reporter.php` | Synced loader correction |
| Modified | `sbx/admin/tests/error_reporter_handlers_test.php` | Synced regressions |
| Modified | `sbx/admin/ERROR_REPORTING.md` | Synced operator guidance |
| Modified | `sbx/admin/CHANGELOG.md` | Independent sandbox history |
| Modified | `prod/admin/auth.php` | Synced auth preparation |
| Modified | `prod/admin/includes/error-reporter.php` | Synced loader correction |
| Modified | `prod/admin/tests/error_reporter_handlers_test.php` | Synced regressions |
| Modified | `prod/admin/ERROR_REPORTING.md` | Synced operator guidance |
| Modified | `prod/admin/CHANGELOG.md` | Independent production history |
