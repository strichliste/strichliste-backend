# Strichliste2 Documentation

Strichliste is a single Symfony application that serves both:

- The **server-rendered Twig UI** at user-facing routes (`/`, `/user/active`,
  `/articles/active`, `/split-invoice`, `/metrics`, `/search-results`,
  `/settings`). The UI is operable without JavaScript. JS layers (Stimulus
  controllers + Turbo) are progressive enhancement only.
- The **REST API** at `/api/*` for third-party clients. The API contract is
  frozen — see the generated OpenAPI spec at `/api/doc` (Swagger UI) or
  `/api/doc.json` for the JSON shape.

## Database

Default development setup is **Postgres via docker-compose** at the
repository root. SQLite is the alternative for quick local hacks without
Docker. Tests always use SQLite (configured via `.env.test`).

See `.env` for the active `DATABASE_URL` and the SQLite fallback comment.

## Configuration

Application settings are `STRICHLISTE_*` environment variables (currency, idle
timeout, deposit/dispense step buttons, account boundaries, PayPal, etc.).

See [OVERVIEW.md](../OVERVIEW.md#configuration-reference) for the reference.

## Commands

The commands for user status, account cleanup and transaction retention
live under `src/Command/`. See [Commands.md](Commands.md) for usage.
