# MoneyPlugin standalone development runtime

This is an isolated process/database smoke-test scaffold with the Core delegation boundary wired in. It is not yet the completed financial application API.

## Start

```sh
CORE_API_BASE_URL=https://core.example.com docker compose -f docker-compose.dev.yml up --build -d
curl http://127.0.0.1:8082/healthz
```

The app container is a separate PHP process and PostgreSQL runs in its own named volume. No Core database connection is configured or mounted. Set `CORE_API_BASE_URL` to the HTTPS origin of Core; the runtime verifies TLS and introspects every delegated request with Core.

## Current REST contract

- `POST /api/v1/core/shortcodes/render` requires the `shortcodes.render` delegation scope.
- `POST /api/v1/core/filters/apply` requires the `filters.apply` delegation scope.
- Both operations verify the opaque bearer credential against `POST /api/v1/plugins/moneyplugin/introspect`.
- The credential is audience-bound to `moneyplugin`; the runtime rejects other audiences and missing scopes.
- Both business operations currently return `503 business_handler_not_ready`. Account, ledger, balance and payment handlers remain disabled.

Health readiness proves process/database connectivity only. It does not attest financial API readiness. Keep Core's MoneyPlugin instance disabled until financial handlers, payment signature verification, replay protection, idempotent settlement and end-to-end tests are complete. Never pass a browser's personal Core bearer token to this container.

## Stop

```sh
docker compose -f docker-compose.dev.yml down
```

Add `-v` only when intentionally deleting the local development database.
