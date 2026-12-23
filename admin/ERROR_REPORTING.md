# Admin errors to Microsoft Teams

Technical errors can notify a Teams chat from local, sandbox and production.
Cards contain the authenticated Admin user's name/email, relative file and line,
concise error, severity, environment, US Pacific time (`America/Los_Angeles`: PST in winter, PDT in summer) and request identifier.
Expected validation such as invalid form input, unknown products and insufficient
inventory is excluded. No database table, queue or scheduled worker is required.

## Teams setup

1. In Teams, open **Workflows** and select **Send webhook alerts to a chat**.
   Choose the chat, save the workflow and copy its webhook URL. Use the template
   that allows server webhook access (the **Anyone** trigger option). The PHP
   application does not attach a delegated Microsoft access token. Treat this
   URL as a credential. A tenant policy may require an administrator to enable
   this workflow; authenticated-only workflows need a separate token integration.
2. Assign a co-owner so the workflow survives changes to its original owner.
3. Add the URL to the matching Admin `.env` on each environment:

   ```ini
   # Local admin/.env
   LOCAL_TEAMS_ERROR_WEBHOOK_URL="https://your-generated-workflow-url"

   # Sandbox admin/.env
   SBX_TEAMS_ERROR_WEBHOOK_URL="https://your-generated-workflow-url"

   # Production admin/.env
   PROD_TEAMS_ERROR_WEBHOOK_URL="https://your-generated-workflow-url"
   ```

   `ADMIN_ENV` selects the setting. URLs may be shared or point to different
   chats; each card prominently labels its environment. A missing or blank URL
   disables delivery and browser instrumentation. No real webhook URL is shipped
   in code or example files. Never put the real URL in JavaScript or example files.

Microsoft references:
[workflow setup](https://support.microsoft.com/en-gb/workflows/send-messages-in-teams-using-incoming-webhooks),
[workflow ownership and supported cards](https://learn.microsoft.com/en-us/microsoftteams/platform/webhooks-and-connectors/how-to/add-incoming-webhook).

## PHP and browser capture

The authentication/configuration bootstrap loads `includes/error-reporter.php`.
It registers warning/notice, uncaught-exception and fatal-shutdown handlers while
preserving existing error-handler behaviour and normal logging. Deprecations and
suppressed errors are excluded. Caught technical exceptions explicitly call the
same reporter. Existing technical log-only failures also use the reporter,
while informational log entries retain their normal behaviour. Database exceptions use a generic description and error code;
SQL statements and connection details are not copied to Teams.

Authenticated HTML pages load `js/error-reporter.js` before page scripts.
`requireLogin()` prepares and persists the browser CSRF token while the session
is writable. The script loader reuses that token after `session_write_close()`,
including on the invoice and terms pages, without reopening sessions after HTML
output. A closed session without a persisted token is not instrumented; do not
create a browser-only token that the server cannot validate. Reporting still
requires an enabled webhook, Admin scope and authenticated identity. It
captures JavaScript errors and unhandled promise rejections, strips script query
strings and sends reports through `api/report-client-error.php`. The endpoint
requires Admin login, a same-origin request and a session CSRF token. It derives
identity on the server, limits report size and never returns the webhook URL.
The reporter is scoped by the executing script's Admin directory, excluding
Sales, tests and third-party library entrypoints. Shared auth calls from Sales
therefore do not send Admin alerts.

For PHP failures before the normal bootstrap, configure **Admin-scoped**
`auto_prepend_file` through the hosting PHP settings, or create a private server
`.user.ini` under the hosted `/admin/` directory with the actual absolute path:

```ini
auto_prepend_file="/actual/server/document-root/admin/includes/error-reporter.php"
```

Confirm PHP-FPM/CGI supports per-directory settings and that `/admin/api/`
inherits this value. Preserve an existing auto-prepend chain by having its
existing bootstrap require this file; do not replace another application's
bootstrap blindly. Do not configure it globally for WordPress or Sales.
Clear OPcache/reload PHP and allow the hosting user-INI cache to refresh.

For the local PHP development server, run from the workspace root:

```sh
php -d auto_prepend_file="$PWD/admin/includes/error-reporter.php" -S localhost:8000 -t .
```

The reporter ignores non-Admin entrypoints even though this development server
also exposes sibling applications. Without auto-prepend, normal bootstrap and
explicit catches still report errors, but a syntax failure in the main file
before its first include cannot be reported. Failures before session startup
use **Identity unavailable**; requests with an active unauthenticated session
use **Unauthenticated**. Reports after successful Admin login use its name/email.

## Delivery and limits

- Each HTTPS POST has a one-second connection timeout and a two-second total
  timeout, with TLS verification and redirects disabled. Delivery uses no retry
  inside the user's request. A returned 2xx acknowledges workflow acceptance;
  check workflow run history if the Teams posting action later fails.
- Identical user/file/error/severity reports are suppressed for five minutes.
  Each environment permits ten delivery attempts per clock minute. Suppressed
  events remain in server logs; notification errors cannot recursively alert.
- State contains only hashes, counters and times in a private system-temp
  directory. It is separated by app path and environment. For persistent hosting
  storage, set the matching `LOCAL_TEAMS_ERROR_STATE_DIR`,
  `SBX_TEAMS_ERROR_STATE_DIR` or `PROD_TEAMS_ERROR_STATE_DIR` to an absolute writable
  private directory outside the document root. No shared database is needed.
  Keep this path stable per host; limits are per host if multiple hosts serve Admin.
- Messages redact configured secrets, credential assignments, authorization
  headers, URLs and incidental email addresses. Structured JSON and HTML response
  payloads are omitted. No request body, cookies, stack
  arguments or stack trace is attached. The explicitly requested user's identity
  is included separately. Existing application/server logs retain their existing
  behaviour and should remain access-controlled.
- Direct delivery adds up to two seconds per attempted alert and can lose Teams
  notifications during outages. Check local error logs for the fallback record;
  this design deliberately has no durable queue or automatic replay.
- The browser caps ten reports per page. Caught browser failures must explicitly
  call `window.adminReportError(message, file, line)` if they need reporting;
  no browser hook can automatically observe every deliberately handled exception.
- A web-server/PHP startup outage, process termination or an incorrect visual
  result without a raised error cannot be guaranteed to produce a notification.

## Verification and deployment

The automated tests use injected transports and synthetic identities. They do
not send messages to Teams:

```sh
php admin/tests/error_reporter_test.php
php admin/tests/error_reporter_handlers_test.php
php admin/tests/error_reporter_endpoint_test.php
node --test admin/tests/error_reporter_browser.test.cjs
```

The endpoint test starts a temporary localhost PHP server. PHP requires cURL,
MBString and JSON; the limiter needs writable private temporary storage.

Deploy the files listed in the task's completion manifest, preserving relative
paths and target `.env` settings. Deploy the shared reporter and browser endpoint
before the changed page/bootstrap files. Do not publish `tests/`. Configure the
local URL and verify one controlled local error, then test sandbox before
production. For a controlled test, use a temporary authenticated PHP page that
loads `auth.php`, calls `requireLogin()` and executes
`trigger_error('Teams deployment smoke test', E_USER_WARNING)`. Confirm the user,
file, message and environment in Teams, then remove the temporary page. Do not
leave a public diagnostic endpoint or intentionally fail a sale to test delivery.

Browser verification: on an authenticated Admin page, execute
`window.adminReportError('Teams browser smoke test')` in its developer console.
Confirm the server-side identity is used. Repeat a report to verify duplicate
suppression and check a normal sale/invoice still works if delivery is disabled.

Rollback/disable: blank the selected environment's webhook URL. Reload PHP if
OPcache retains bootstrap code. If reverting files, remove the hosting
`auto_prepend_file` reference before removing the reporter. Restore application
files as a set; no database rollback is needed. Code synchronisation does not
configure a real webhook, run a smoke test or deploy to a live host.
