# Laravel API Blueprint

[![Quality and docs](https://github.com/zlatanstajic/laravel-api-blueprint/actions/workflows/docs.yml/badge.svg?branch=master)](https://github.com/zlatanstajic/laravel-api-blueprint/actions/workflows/docs.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE.md)
[![Coverage required: 100%](https://img.shields.io/badge/Coverage%20required-100%25-brightgreen.svg)](composer.json)
[![PHP 8.5](https://img.shields.io/badge/PHP-8.5-blue.svg)](https://www.php.net/)
[![Laravel 13](https://img.shields.io/badge/Laravel-13-red.svg)](https://laravel.com/)

> Get things done, one request at a time.

A token-authenticated Laravel REST API for managing personal todo items. Laravel API Blueprint is a compact reference implementation of a layered Laravel service: resource controllers, a service and repository layer, API resources, Sanctum tokens, and per-user data scoping.

<img src="assets/img/og-image.png" alt="Laravel API Blueprint social preview" width="100%">

## Table of Contents

- [Features](#features)
- [Tech Stack](#tech-stack)
- [Install](#install)
  - [Requirements](#requirements)
  - [Local Setup](#local-setup)
- [Usage](#usage)
- [API Deployment](#api-deployment)
- [API](#api)
  - [Endpoints](#endpoints)
  - [Todo Fields](#todo-fields)
  - [Examples](#examples)
- [Postman Collection](#postman-collection)
- [API Documentation](#api-documentation)
- [Database Schema Viewer](#database-schema-viewer)
- [Testing](#testing)
  - [Git Hooks](#git-hooks)
- [Open Graph Image](#open-graph-image)
- [Contributing](#contributing)
- [License](#license)

---

## Features

- **Token authentication:** Exchange credentials for a Laravel Sanctum personal access token and call protected endpoints with a bearer header.
- **Todo resource:** Create, list, read, update, and delete todos through a conventional `apiResource` route set.
- **Per-user scoping:** Protected todo routes combine `auth:sanctum` with a `UserScope` global scope to constrain queries to the authenticated user. The scope throws when no user is authenticated; trusted console or job code opts out with `withoutGlobalScope(UserScope::class)`.
- **Layered design:** Controllers delegate to services, services delegate to repositories, and only repositories touch Eloquent.
- **Typed domain errors:** Dedicated exceptions carry translated messages and HTTP status codes into the JSON error response.
- **Consistent envelopes:** API resources emit a stable `type` / `id` / `attributes` shape; the base controller wraps success in `data` and failure in `error`. Invalid input returns a 422 with Laravel's `message` and `errors` fields. Unexpected controller failures return a generic translated 500 response without internal exception details. Error logs record only exception type and source file/line, excluding exception messages, request data, and traces.
- **Soft deletes:** Deleted todos are retained in the database rather than destroyed.
- **Rate limiting:** Global throttling on the API group with a stricter limit on token issuance.
- **Localized messages:** Response strings resolve through translation files for English and Serbian.
- **Generated documentation:** Scramble derives an OpenAPI document straight from the application code.

[⬆ back to top](#table-of-contents)

---

## Tech Stack

- **Backend:** PHP 8.5 and Laravel 13
- **Authentication:** Laravel Sanctum personal access tokens
- **Database:** SQLite by default; any Laravel-supported driver via `.env`
- **Testing:** PHPUnit with a required minimum coverage of 100%
- **Quality:** Rector, Peck, Laravel Pint, PHPStan/Larastan (level 8), and Sloppy
- **Documentation:** Scramble (OpenAPI) and Laravel Boost

[⬆ back to top](#table-of-contents)

---

## Install

### Requirements

- PHP 8.5.x only, with the extensions required by [`composer.json`](composer.json), for both the CLI and web server
- PDO SQLite for the default database and isolated integration tests, plus PCOV or Xdebug with coverage enabled for the mandatory coverage check
- Composer 2.9.5 (the version verified with this project's audit exception configuration)
- Node.js 22.12.0 or newer with npm, for Husky Git hooks, Postman generation, and the concurrent local server processes; `package.json` declares this minimum and CI uses Node.js 22
- Aspell with an English dictionary for Peck's spelling check
- Python 3 with [Pillow](https://pypi.org/project/pillow/), only to regenerate the [Open Graph image](#open-graph-image)

Before setup, verify the development tools:

```bash
php --version
composer --version
composer check-platform-reqs --lock
php --ri pdo_sqlite
php --ri pcov
aspell --version
aspell dump dicts
node --version
npm --version
```

If using Xdebug instead of PCOV, check it with `php --ri xdebug` and enable its coverage mode when running the suite (`XDEBUG_MODE=coverage composer test`). The Aspell dictionary list must include `en`. Both dependency audits need access to their package registries. `composer setup` finishes by running the complete quality suite, so these development prerequisites are required during setup too.

### Local Setup

Clone the repository and create the local environment file:

```bash
git clone https://github.com/zlatanstajic/laravel-api-blueprint.git
cd laravel-api-blueprint
cp .env.example .env
```

Configure the database and the default admin account in `.env`, then run:

```bash
composer setup
```

The setup script installs PHP and Node.js dependencies, creates the SQLite database file, generates the application key, recreates and seeds the database, refreshes the IDE helper files, and runs the complete quality suite. Because it runs `migrate:fresh`, it deletes existing data in the configured development database.

The seeders create an admin account for local development from these `.env` values. Supply your own admin email:

| Variable | Configuration | Description |
|---|---|---|
| `ADMIN_NAME` | `Admin` | Display name of the seeded admin |
| `ADMIN_EMAIL` | `<your-admin-email>` | Login email for token requests |
| `ADMIN_PASSWORD` | `secret` | Login password for token requests |

Change these values before using the application in any non-local environment.

[⬆ back to top](#table-of-contents)

---

## Usage

Start the local application, queue listener, and log viewer with:

```bash
composer run serve
```

The application is available at `http://localhost:8000` by default. To start only the HTTP server:

```bash
php artisan serve
```

[⬆ back to top](#table-of-contents)

---

## API Deployment

This repository is a reference application. Its GitHub Actions workflow deploys the static documentation to GitHub Pages; hosting the PHP API requires a separate deployment process.

### Runtime and release preparation

1. Validate the release with `composer test` in a development or CI environment containing development dependencies, Node.js, a coverage driver, and spelling tools.
2. Serve the API with PHP 8.5.x and the required Composer extensions. Configure the web server's document root as `public/` and allow the application user to write to `storage/` and `bootstrap/cache/`. Use durable database storage; SQLite is the default, and its file and parent directory must be writable by the application user.
3. Supply private runtime configuration through the hosting environment: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, a securely generated `APP_KEY`, and the database settings (`DB_CONNECTION`, `DB_DATABASE`, and any credentials required by the chosen driver). Preserve the application key across releases. Review `CACHE_STORE`, `SESSION_DRIVER`, and `QUEUE_CONNECTION`; their defaults use database tables created by migrations. Keep credentials outside version control.
4. Back up the database before migrations. From the release's project root, install the locked production dependencies, apply migrations, and cache the release configuration:

   ```bash
   composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
   php artisan migrate --force --no-interaction
   php artisan optimize --no-interaction
   ```

   Configure the environment before caching it. Use `composer setup` only for disposable local data: it recreates and seeds the configured database. Provision deployed users through a separately reviewed process rather than the local demo seeders.

### Scheduler and workers

Configure the hosting scheduler to run `php artisan schedule:run` every minute from the active release's project root, using PHP 8.5 and the application's runtime environment. The daily task in [`routes/console.php`](routes/console.php) runs `sanctum:prune-expired --hours=24`, removing token records that have been expired for more than 24 hours. Authentication rejects expired tokens even before cleanup runs. Verify the configured schedule with `php artisan schedule:list`.

The current API has no application jobs to process, so it does not require a queue worker. The queue listener launched by `composer serve` is part of the local development command. If queued work is added, configure a supervised worker and restart it during releases.

### Verification and rollback

After switching to a release, check `/up` for successful application boot and `/api/` for the expected JSON welcome message. The health route does not prove database connectivity. Verify login and a protected todo request with a dedicated account to exercise authentication and persistence; keep todo routes behind `auth:sanctum`.

Retain the previous release and database backup. Roll back application code only when it remains compatible with the migrated schema, and regenerate its caches with its runtime configuration. Review each migration before deciding whether to reverse it or restore a database backup; restoring a backup discards writes made after that backup. This repository provides no automated API rollback process.

[⬆ back to top](#table-of-contents)

---

## API

All routes are throttled to 60 requests per minute. Token issuance is throttled to 3 requests per minute per IP address and to 5 requests per minute per email address. The email limit applies across IP addresses and ignores letter case, and every attempt counts, successful or not. The throttles use separate counters: token attempts also count once toward the global limit, while other API requests do not consume the token allowance. Todo routes require the `auth:sanctum` middleware and operate exclusively on the authenticated user's records.

### Endpoints

| Method | Path | Auth | Description |
|---|---|---|---|
| `GET` | `/api/` | Public | Welcome message |
| `POST` | `/api/tokens` | Public | Exchange `email` and `password` for a bearer token |
| `DELETE` | `/api/tokens/current` | Bearer | Revoke the token used for this request |
| `GET` | `/api/todos` | Bearer | List one page of the authenticated user's todos |
| `POST` | `/api/todos` | Bearer | Create a todo |
| `GET` | `/api/todos/{id}` | Bearer | Read a single todo |
| `PUT`/`PATCH` | `/api/todos/{id}` | Bearer | Update a todo |
| `DELETE` | `/api/todos/{id}` | Bearer | Soft delete a todo |

Unknown email addresses and incorrect passwords both return `401` with `{"error":"Invalid credentials"}` in English. Since API version 1.1.0, an unknown email no longer returns a distinct 404 response. Unknown-email attempts also perform password hashing with the configured algorithm and cost to avoid the fast rejection path. This reduces timing differences; it does not guarantee identical response times, especially when existing password hashes use older costs.

Todo listing accepts optional `page` and `per_page` query parameters. Both must be positive integers; `per_page` is capped at 100, and `page` is capped at 10,001 to limit the SQL offset to one million rows. Defaults are page 1 and 50 todos per page. Results are ordered by ascending ID, and, since API version 2.0.0, the response uses Laravel's paginated resource format: the Todo resources are in `data`, the `first`, `last`, `prev` and `next` URLs (each carrying `per_page`) are in `links`, and `current_page`, `from`, `last_page`, `links`, `path`, `per_page`, `to` and `total` are in `meta`.

### Todo Fields

Every todo in a response has `type` (always `todos`), `id` and `attributes`. The table lists the attributes.

| Field | Type | Notes |
|---|---|---|
| `user_id` | integer | Owner; set from the authenticated user, never from the request body |
| `title` | string | Required on create, `max:255` |
| `description` | string \| null | Optional free text |
| `completed` | boolean | Defaults to `false` |
| `created_at` | string | ISO 8601 with a UTC offset, such as `2026-01-02T03:04:05+00:00` |
| `updated_at` | string | ISO 8601 with a UTC offset, such as `2026-01-02T03:04:05+00:00` |

Sample `GET /api/todos/{id}` response:

```json
{
    "data": {
        "type": "todos",
        "id": 1,
        "attributes": {
            "user_id": 1,
            "title": "Write report",
            "description": null,
            "completed": false,
            "created_at": "2026-01-02T03:04:05+00:00",
            "updated_at": "2026-01-02T03:04:05+00:00"
        }
    }
}
```

API version 2.0.0 replaced the PHP class name in `type` with `todos`, added the timezone offset to timestamps, and removed `deleted_at`, because deleted todos are never returned.

### Examples

Exchange credentials for a token. The credentials come from your environment (`ADMIN_EMAIL` and `ADMIN_PASSWORD`):

```bash
curl -X POST http://localhost:8000/api/tokens \
    -H "Content-Type: application/json" \
    -d '{"email":"<your-admin-email>","password":"secret"}'
```

Tokens expire after 24 hours. Sanctum rejects expired or revoked tokens, invalid secrets, and tokens belonging to deleted users. Revoking a token returns `204` with no body and leaves the user's other tokens valid.

Use the returned bearer token to call protected endpoints:

```bash
curl http://localhost:8000/api/todos \
    -H "Authorization: Bearer <token>"
```

Request a later page with a smaller page size:

```bash
curl 'http://localhost:8000/api/todos?page=2&per_page=20' \
    -H "Authorization: Bearer <token>"
```

Create a todo:

```bash
curl -X POST http://localhost:8000/api/todos \
    -H "Authorization: Bearer <token>" \
    -H "Content-Type: application/json" \
    -d '{"title":"Write the README","completed":false}'
```

[⬆ back to top](#table-of-contents)

---

## Postman Collection

A ready-to-use Postman collection and environment live in the [`postman`](postman) directory.

- **Collection:** [`laravel-api-blueprint.postman_collection.json`](postman/laravel-api-blueprint.postman_collection.json) contains requests for authentication, the welcome message, and every Todo operation.
- **Environment:** [`laravel-api-blueprint-development.postman_environment.json`](postman/laravel-api-blueprint-development.postman_environment.json) is pre-configured with the base API URL. Fill in `ADMIN_EMAIL` and `ADMIN_PASSWORD` with the values from your `.env`; the token request stores the returned token in `ACCESS_TOKEN`.

The collection is generated from Scramble's OpenAPI document with a dependency-free Node.js exporter. After changing routes or validation, regenerate it with:

```bash
composer docs:postman
```

This builds the documentation against your migrated development database and rewrites the collection. It preserves the `BASE_URL`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`, and `ACCESS_TOKEN` variable names. Set `TODO_ID` to a todo belonging to your account before using an item request. The token request clears a previous token when login fails; credentials are supplied only through your private Postman environment.

The exporter supports the JSON request schemas used by this API, including local schema references. It fails explicitly on unsupported schemas or remote references rather than generating misleading requests.

To verify an existing documentation build without rewriting the collection:

```bash
npm run test:postman
npm run postman:check
```

The CI quality gate runs the exporter tests through `composer test`, and the documentation build runs `npm run postman:check` after generating the OpenAPI document and fails if the committed collection is stale. Change the generator at [`scripts/gen-postman-collection.mjs`](scripts/gen-postman-collection.mjs), never the generated collection by hand. Response documentation remains in the OpenAPI site; the collection contains requests without generated response examples.

[⬆ back to top](#table-of-contents)

---

## API Documentation

The published documentation lives at **<https://zlatanstajic.github.io/laravel-api-blueprint/>**.

The `dedoc/scramble` development dependency generates an OpenAPI document from the application code, so the docs never drift from the routes. Title, description, version, and server list are configured in [`config/scramble.php`](config/scramble.php).

### While developing

Scramble serves the document on two routes:

- `/docs/api` — interactive documentation viewer
- `/docs/api.json` — the OpenAPI JSON document, usable with any tool that accepts OpenAPI/Swagger

Scramble exposes these routes in the `local` environment only. To reach them elsewhere, configure the `viewApiDocs` gate as described in the [Scramble documentation](https://scramble.dedoc.co/usage/getting-started#docs-authorization).

### Static build

```bash
php artisan docs:build
```

This writes a static site into the git-ignored `build/docs` directory:

- `index.html` — the same Stoplight Elements viewer Scramble serves, with the specification inlined, so it works from any host and any sub-path
- `api.json` — the OpenAPI document
- `favicon.svg` — the documentation favicon

The specification is embedded in the viewer, but its Stoplight Elements JavaScript and CSS load from `unpkg.com`. The viewer requires network access to that CDN; the build is not an offline bundle.

Pass `--path=` to build somewhere else.

Scramble reads the configured database schema to infer model attributes. Apply the project's migrations to your development database before building the documentation. CI creates and migrates a temporary SQLite database for this step.

### Deployment

[`.github/workflows/docs.yml`](.github/workflows/docs.yml) runs the complete Composer quality gate and builds the documentation for pull requests into `master` and pushes to `master` or `issues/**`. Only successful runs on `master` upload the Pages artifact and deploy it to GitHub Pages. Deployments share a concurrency group to prevent overlapping publication. It needs **Settings → Pages → Source: GitHub Actions** enabled once on the repository; the workflow can also be started by hand from the Actions tab on `master`.

[⬆ back to top](#table-of-contents)

---

## Database Schema Viewer

[Laravel Truss](https://github.com/albertoarena/laravel-truss) is installed as a development dependency. With `APP_ENV=local` and the database migrated, open `/truss` on your local application to inspect tables, columns, and foreign keys. It reads schema structure, not application rows.

The viewer and its schema endpoint return 404 outside the local environment. [`config/truss.php`](config/truss.php) also disables schema baseline files and the optional MCP server. No application provider depends on Truss, so production installs with `composer install --no-dev` can boot without it. Truss does not change migrations or application data.

[⬆ back to top](#table-of-contents)

---

## Testing

Run the complete quality suite:

```bash
composer run test
```

This first runs Composer and npm dependency audits, then the Postman exporter tests, Rector, Peck, Pint, PHPStan, Sloppy, and PHPUnit in that order. Both audits include development dependencies and fail on any reported vulnerability, including low severity. Composer also fails on abandoned packages except the documented Rector dependency exception in `composer.json`. Registry access is required: audit network failures also block the gate. Run `composer test:audit` to check both lockfiles without running the remaining checks. Run `composer test:postman` to run only the dependency-free exporter tests. Sloppy blocks on medium, high, or critical findings. PHPUnit enforces 100% coverage, so a new code path without a test fails the suite. PHPUnit runs tests in random order and fails on warnings, risky tests, and deprecations. Auto-fix what can be fixed with:

```bash
composer run fix
```

The test command uses array cache, and feature tests generate a temporary application key. Ownership and token integration tests configure an in-memory SQLite database and run migrations automatically; they never use your configured application database. The suite requires the PDO SQLite extension but no local database or application key.

GitHub Actions runs the same `composer test` gate for pull requests into `master` and pushes to `master` or `issues/**`. CI uses PHP 8.5 with coverage and spelling tools plus Node.js 22 for npm auditing, installs locked dependencies with Composer scripts disabled, and supplies a temporary application key and array cache. Ownership tests create their own in-memory SQLite schema. Rector excludes Laravel's generated `bootstrap/cache` files; application source remains checked.

During development, run the smallest relevant test first:

```bash
php artisan test --compact tests/Unit/TodoServiceTest.php

# Or filter by test method name
php artisan test --compact --filter=test_name
```

Individual gate steps are available as `composer test:audit`, `composer test:postman`, `composer test:rector`, `composer test:peck`, `composer test:pint`, `composer test:phpstan`, `composer test:sloppy`, and `composer test:phpunit`.

### Git Hooks

The Husky hook at [`.husky/pre-commit`](.husky/pre-commit) runs `composer run test`, including both dependency audits and Sloppy, before each commit. Husky is installed by npm's `prepare` script when dependencies are installed. To install or refresh it explicitly, run:

```bash
npm run prepare
```

A failing check aborts the commit. Run `composer run test` or `composer run test:sloppy` directly to reproduce the failure. Bypass the hook for a single commit only when necessary with:

```bash
git commit --no-verify
```

[⬆ back to top](#table-of-contents)

---

## Open Graph Image

The social preview at [`assets/img/og-image.png`](assets/img/og-image.png) is generated, not hand-drawn. Regenerate it after changing the project name or tagline:

```bash
python3 scripts/gen-og-image.py
```

The script requires Pillow and a bold DejaVu or Liberation TrueType font. It contains no randomness and no timestamps, so the same inputs produce a byte-identical PNG on every run; if no suitable font is installed it fails loudly rather than falling back to a low-resolution default.

[⬆ back to top](#table-of-contents)

---

## Contributing

Contributions are welcome. Open an issue to discuss a change, then submit a pull request that keeps `composer run test` green, including the 100% coverage requirement.

Please follow the [Code of Conduct](CODE_OF_CONDUCT.md) when participating in project spaces.

Report suspected vulnerabilities privately using the instructions in [SECURITY.md](SECURITY.md).

[⬆ back to top](#table-of-contents)

---

## License

This project is licensed under the MIT License. See the [LICENSE](LICENSE.md) file for details.

[⬆ back to top](#table-of-contents)
