# DIMS Container API Setup

Quick Add offers DIMS container suggestions in both its create and edit forms.
The dropdown spans the input width and shows colour-coded status badges.
Use the arrow keys and Enter to select, or Escape to dismiss the suggestions.
Container numbers can still be entered manually, including when DIMS is
unavailable. Existing saved values and WooCommerce metadata remain compatible:
the `container_id` field stores a container number, not the DIMS numeric ID.

## File changes

The container API implementation and setup export change 14 files:

| File | Status | Change |
|---|---|---|
| `dims/api/containers.php` | Added | Authenticated GET endpoint |
| `dims/includes/containers.php` | Added | Search, validation and database queries |
| `dims/api/api/auth.php` | Modified | Improved bearer-header parsing |
| `admin/api/dims-containers.php` | Added | Authenticated server-side proxy |
| `admin/includes/dims-containers.php` | Added | DIMS API client and configuration handling |
| `admin/js/dims-containers.js` | Added | Container suggestions and shipping details |
| `admin/quick_add.php` | Modified | Connected create and edit container inputs |
| `admin/.env.example` | Modified | DIMS URL and token setting examples |
| `admin/README.md` | Modified | Setup and API documentation |
| `CONTAINER_API_SETUP.md` | Added | Standalone setup instructions and file change list |
| `dims/tests/containers_test.php` | Added | Parameter and database tests |
| `dims/tests/containers_http_test.php` | Added | HTTP authentication tests |
| `admin/tests/dims_containers_proxy_test.php` | Added | Proxy and failure-response tests |
| `admin/tests/dims-containers.test.cjs` | Added | Picker behaviour tests |

The implementation leaves actual `.env` files, Sales files and database schemas
unchanged. Configure the new environment settings as described below to enable
container suggestions.

## Setup

1. Open DIMS API token management (`dims/admin_tokens.php`) as a DIMS admin.
   Create a named integration token for the intended DIMS user and leave its
   expiry date blank. The token will work until revoked or its user is removed.
   Existing DIMS tokens are user credentials for other bearer-authenticated
   endpoints too; this release does not introduce endpoint-specific scopes.
2. Add the appropriate pair of settings to `admin/.env`:
   `LOCAL_DIMS_API_URL` and `LOCAL_DIMS_API_TOKEN`, `SBX_DIMS_API_URL` and
   `SBX_DIMS_API_TOKEN` or `PROD_DIMS_API_URL` and `PROD_DIMS_API_TOKEN`.
   Admin selects the pair using `ADMIN_ENV`; existing settings need no changes.
3. Set the URL to the full DIMS endpoint, for example
   `https://dardinidesigns.com/dims/api/containers.php`. HTTPS is required except
   for localhost HTTP in the local environment. Keep the token in `.env` and
   never put it in JavaScript or a request URL.

For PHP's single-worker development server, run DIMS on a separate local port
from Admin and point `LOCAL_DIMS_API_URL` there. An HTTP request from a server
back into the same worker cannot complete. PHP-FPM and servers with multiple
workers can serve both applications on the same host.

For example, from the workspace root run `php -S localhost:8003 -t .` in a
separate terminal and set the local API URL to
`http://localhost:8003/dims/api/containers.php`.

## Shared GET endpoint

Admin calls its session-authenticated proxy at `/admin/api/dims-containers.php`.
The proxy sends the bearer token to `GET /dims/api/containers.php` on the server.
Sales or another server-side consumer can call DIMS directly with its own
configured token; no Sales UI is changed by this release.

Example request (substitute your server-side token):

```http
GET /dims/api/containers.php?q=India&page=1&limit=50
Authorization: Bearer <token>
Accept: application/json
```

The optional `q` parameter searches container number and origin fields as a
literal substring, up to 255 characters. `page` defaults to 1 and `limit` to 50
(maximum 100). Results include every status and sort by container number, then
numeric ID. Search or paginate to retrieve additional matches.

```json
{
  "success": true,
  "data": [{
    "id": 12,
    "container_number": "EXAMPLE-001",
    "container_type": "40 ft",
    "container_code": null,
    "status": "in_transit",
    "origin_country": "India",
    "origin_port": "Mumbai",
    "country_port_origin": null,
    "order_date": "2026-11-01",
    "ship_date": "2026-11-10",
    "eta": "2026-12-01"
  }],
  "pagination": {"page": 1, "limit": 50, "total": 1}
}
```

Nullable values remain JSON `null`; dates use `YYYY-MM-DD`. No matches returns
an empty `data` list. Costs, payments, documents and vendor information are
excluded. The legacy origin field remains available for older records without
split country and port values.

Errors use `{"success":false,"error":"..."}` with HTTP 400 for invalid query
parameters, 401 for missing, invalid, revoked or expired credentials, 405 for
non-GET methods (`Allow: GET`) and 500 for DIMS database failures. The Admin
proxy returns 401 for an unauthenticated Admin session, 503 when unconfigured
and 502 for upstream failures, including an invalid integration token. Its
connection and total timeouts are five and ten seconds respectively. API
responses are not cached and integration credentials are never returned.

## Verification

```sh
php dims/tests/containers_test.php
php dims/tests/containers_test.php --database
php dims/tests/containers_http_test.php http://localhost:8001/dims/api/containers.php
php admin/tests/dims_containers_proxy_test.php
node --test admin/tests/dims-containers.test.cjs
```

Database tests require local development settings and roll back their freight
fixtures. HTTP tests require a running local DIMS server and an existing DIMS
user; they create temporary tokens and delete them afterwards. Proxy and picker
tests use local fixtures. No schema migration or production data import is
needed.
