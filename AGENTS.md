# Laravel API Blueprint Project Rules

The single source of project guidance for any coding agent working in this repository. [`CLAUDE.md`](CLAUDE.md) imports this file; add shared rules here.

## Overview

Laravel API Blueprint is a Laravel 13 / PHP 8.5.x JSON API for personal todo items, authenticated with Laravel Sanctum personal access tokens. There is no meaningful frontend: `resources/views` holds a single welcome page, and `package.json` installs Husky and the OpenAPI-to-Postman documentation tool. Every todo belongs to exactly one user, and that ownership is enforced by a global Eloquent scope rather than by per-query `where` clauses.

## Commands

This is not a Sail or Docker project; run everything directly on the host.

```bash
composer test        # Full gate: Composer + npm audits → Postman exporter tests → rector (dry-run) → peck → pint --test → phpstan → sloppy → phpunit --coverage --min=100
composer fix         # Auto-fix: rector process + pint (run before committing)
composer serve       # Runs server + queue listener + pail logs concurrently
composer setup       # Fresh install: deps, key, migrate:fresh --seed, ide-helper, npm install, test

php artisan docs:build   # Static OpenAPI site into build/docs (git-ignored); what CI deploys to Pages
```

Individual gate steps are `composer test:audit`, `composer test:postman`, `composer test:rector`, `composer test:peck`, `composer test:pint`, `composer test:phpstan`, `composer test:sloppy`, and `composer test:phpunit`. Dependency audits include development dependencies and block on any reported vulnerability or registry failure; Composer also blocks abandoned packages except its documented Rector dependency exception. The Postman exporter tests run through the existing npm script. Sloppy blocks medium, high, and critical findings. Husky runs the full gate before commits through the pre-commit hook. The application, development dependencies, and CI require PHP 8.5.x only. Run the smallest relevant test before finalizing:

```bash
php artisan test --compact tests/Unit/TodoServiceTest.php
php artisan test --compact --filter=test_name
```

## Coverage is 100%, not a target

- `composer test:phpunit` runs `php artisan test --coverage --min=100`. A single uncovered branch fails the gate, and the Husky pre-commit hook runs the same gate, so uncovered code cannot be committed without `--no-verify`.
- Every new conditional, `catch` block, or early return needs a test in the same change. Do not add speculative code paths "for later": they have to be covered now.
- Do not remove or weaken existing tests to make the gate pass, and do not lower `--min`.

## Ownership is a global scope, and it fails closed when nobody is authenticated

- `Todo::booted()` adds `App\Models\Scopes\UserScope`, which appends `where user_id = Auth::id()` when `Auth::check()` is true and otherwise throws `UserNotAuthenticatedException` when the query runs. Every Eloquent read, mass update or mass delete of `Todo` without an authenticated user therefore fails, including tinker, console commands, queued jobs and routes outside `auth:sanctum`; inside a controller's `try` it falls to the generic 500 through `serverErrorResponse()`. Trusted code that must read all users' todos opts out per query with `Todo::withoutGlobalScope(UserScope::class)`, never `withoutGlobalScopes()`, which also drops the `SoftDeletes` scope.
- That means ownership is not enforced at the repository or service layer at all. `TodoRepository::getPage()` applies ID ordering, offset, and limit to a model query; item operations use `findOrFail()` and `destroy()`. All rely on the model's global scope for ownership, so correctness depends on the request being authenticated by `auth:sanctum`. Never expose a todo route outside that middleware group: the repository called from an unauthenticated context (console command, queued job) throws instead of returning unscoped data.
- `user_id` is assigned in `TodoController::store()` from `$request->user()->id` after validation. It is deliberately absent from the validation rules: do not add it, or a client could create todos for another user.
- `TodoSeeder` and `TodoFactory` only insert, and inserts go through `Model::save()`, which applies no global scopes, so they need no opt-out. The factory assigns `user_id` with `numberBetween(1, 2)`, which only lines up because `UserSeeder` creates exactly two users. Change one and you must change the other.

## Layering: Controller to Service to Repository to Model

- Controllers validate input, delegate to a constructor-injected service, and shape the response. They never touch Eloquent.
- Services hold business logic and delegate persistence to a repository. Repositories are the only layer that talks to the model.
- `App\Http\Controllers\Controller` is an abstract base providing `successResponse()` (wraps the payload in `data`) and `errorResponse()` (wraps the message in `error`). Extend it; do not build ad-hoc `response()->json()` envelopes in a controller. `TodoController::index()` returns `TodoResource::collection(...)->response($request)` so the framework adds `links` and `meta`, and is the only exception to `successResponse()`.
- API output goes through `App\Http\Resources\TodoResource`, which emits a fixed `type` / `id` / `attributes` shape. Adding a column to the todos table does not expose it: add it to the resource too.

## Error responses: validate before the `try`, and expose only expected domain failures

- Controllers validate before their `try` block, so invalid input reaches Laravel's handler as a 422 with `message` and `errors`. Never move validation inside the `try`.
- `bootstrap/app.php` renders API exceptions as JSON and avoids guest redirects; missing authentication remains a JSON 401 without an Accept header.
- Controllers handle expected domain failures in specific catch blocks. Only `TodoNotFoundException` (404), `TodoDeleteFailedException` (409), and `UserInvalidCredentialsException` (401) may expose their translated domain messages and status codes. Every other `Throwable` returns the translated generic 500 response through `serverErrorResponse()`, regardless of its message or code. Never trust an arbitrary exception's `getCode()` as an HTTP status. Pass the caught failure to `serverErrorResponse()`; it logs only the exception type and source file/line, never the message, exception object, trace, or request data.
- Token authentication uses `UserInvalidCredentialsException` for both unknown email addresses and incorrect passwords. Do not reveal account existence through different response statuses or messages. Unknown-email attempts perform a discarded hash with the configured algorithm and cost; keep that work independent of the submitted password.
- Domain exceptions extend `Exception`, resolve messages from translation keys, and use `Symfony\Component\HttpFoundation\Response` constants as their codes. Catch domain exceptions explicitly at the controller operations that expect them.
- `tests/Feature/ApiExceptionTest.php`, `ApiAuthenticationTest.php`, `ApiValidationTest.php`, and `TokenAuthenticationTest.php` guard these response boundaries.

## Unit tests are stub-based and do not boot the database

- `tests/Unit` extends `PHPUnit\Framework\TestCase` directly (not `Tests\TestCase`) and drives repositories through hand-written subclasses such as `TodoStub`, which override `findOrFail()`, `create()`, and `destroy()` with static fixtures. Service tests mock repository methods, including `getPage()`. There is no `RefreshDatabase` or migration run; some tests bind a minimal container for framework helpers.
- Follow that pattern for new unit tests rather than reaching for a database. Reset the stub's static properties in `setUp()`; leftover state leaks between tests.
- Tests run in random order (`phpunit.xml`). A plain-PHPUnit unit test swaps a fresh mock into a facade in `setUp()` (`Hash::swap`, `Log::swap`, `Auth::swap`) before calling `shouldReceive`, and closes Mockery in `tearDown()` (or uses `MockeryPHPUnitIntegration`), because a preceding feature test leaves the facade bound to a flushed application.
- `tests/Feature` extends `Tests\TestCase`. `TodoOwnershipTest` and `TokenAuthenticationTest` use real database records and `RefreshDatabase`, explicitly setting SQLite `:memory:` and clearing the connection URL before migrations. Other feature tests can use stubs or mocks without a database. Keep database integration tests isolated from the configured application database, and do not convert the existing stub-based unit tests to them.

## User-facing strings live in translation files

- Response and exception messages resolve through `__('messages.*')`, with `resources/lang/en/messages.php` and `resources/lang/sr/messages.php`. Add every new key to **both** files; a missing Serbian key renders the raw key string.
- Peck spell-checks the codebase (`composer test:peck`). Project-specific vocabulary belongs in the `ignore.words` list in [`peck.json`](peck.json), not in an inline suppression.

## Conventions

- Every PHP file starts with `declare(strict_types=1);`. Rector's PHP sets and the Laravel set list run in the gate, so hand-written code that Rector would rewrite fails `composer test:rector`; run `composer fix` first.
- PHPStan runs at level 8 over `app`, `database` and `routes` with Larastan. Do not add `ignoreErrors` entries or a baseline; fix the type instead.
- Formatting is Laravel Pint with the custom rules in [`pint.json`](pint.json). Classes and public methods carry short docblocks — match the surrounding density rather than stripping them.
- Routes live in `routes/api.php` under a `throttle:60,1,api:` group, with a stricter `throttle:3,1,tokens:` on `POST /api/tokens`, plus the `tokens-email` named limiter registered in `AppServiceProvider`, which counts every attempt per lowercased email address across IPs. Keep the key prefixes distinct so the counters cannot collide. Named routes follow `resource.action`.
- The default database is SQLite at `database/database.sqlite`, created by `composer setup`. `composer setup` runs `migrate:fresh` and destroys existing local data.
- Branch names are kebab-case, off `master`, prefixed by the issue they close: `issues/12-short-description`. Do not use snake_case or camelCase in a branch name.
- Never read or write `.env`, and never commit credentials. The seeded admin account is configured through `ADMIN_NAME`, `ADMIN_EMAIL`, and `ADMIN_PASSWORD`, which `config/app.php` exposes as `app.admin`; `UserFactory::admin()` reads that config. Call `env()` only inside `config/`: once the configuration is cached, `env()` elsewhere returns its fallback.
- Do not run `git add` or `git commit` on your own initiative.

## API documentation is generated, never hand-written

- Scramble derives the OpenAPI document from controllers, validation rules, and route names at build time. There is no committed spec to update: change the code and the document follows. Run `php artisan scramble:analyze` to confirm it still generates cleanly.
- Document metadata (title, description, version, server list) lives in [`config/scramble.php`](config/scramble.php). Bump `info.version` there when the API surface changes.
- `php artisan docs:build` (defined in [`routes/console.php`](routes/console.php)) renders Scramble's own Blade view to a static `index.html` with the spec inlined, plus `api.json`. Do not hand-write a viewer page; the command reuses the package view so the static site and `/docs/api` cannot diverge.
- `dedoc/scramble` is a **dev** dependency. Keep every reference to it out of `app/` and out of service providers, or a `composer install --no-dev` deploy breaks at boot. `routes/console.php` is safe because it is only loaded in the console.
- [`.github/workflows/docs.yml`](.github/workflows/docs.yml) runs `composer test` on pull requests into `master` and pushes to `master` or `issues/**`; successful validation gates a documentation build for every triggered run, with artifact upload and deployment restricted to `master`. Pages deployments share a concurrency group. Only the deployment job has Pages and OIDC write permissions.

## Development schema viewer

- Truss is a development dependency. `config/truss.php` enables its viewer only when `APP_ENV=local`, disables baseline-file writes, and disables its optional MCP server. Keep package references out of application providers so no-dev installs remain bootable.
- `/truss` and `/truss/api/schema` expose schema structure locally; never enable them for public environments. `tests/Feature/SchemaViewerTest.php` verifies local access and non-local denial.

## Generated assets

- [`assets/img/og-image.png`](assets/img/og-image.png) is produced by [`scripts/gen-og-image.py`](scripts/gen-og-image.py) (Pillow, deterministic output). Edit the script and rerun `python3 scripts/gen-og-image.py`; never hand-edit the PNG.
- The Postman collection is generated by `scripts/gen-postman-collection.mjs` from Scramble OpenAPI. Run `composer docs:postman` after API changes; `composer test` includes the generator tests through `composer test:postman`. Run `npm run postman:check` after building docs to detect drift. Never hand-edit the collection or embed credentials. CI checks it during the documentation build.
- `_ide_helper.php`, `_ide_helper_models.php`, and `.phpstorm.meta.php` are generated by `composer artisan:ide-helper` and are git-ignored.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Node tooling

- This API has no frontend bundler or build/dev scripts. Node.js 22.12.0 or newer runs the Husky hooks, Postman exporter, and the concurrent processes started by `composer serve`. Use the scripts declared in `package.json` and `composer.json`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

This repository is a reference API. Its GitHub Actions workflow deploys the static documentation to GitHub Pages; hosting the PHP API requires a separate deployment process. See [API Deployment](README.md#api-deployment) for the documented runtime and release guidance.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== laravel/v13 rules ===

# Laravel 13

- Use `search-docs` for version-specific Laravel documentation and code examples before changes that depend on Laravel APIs or behavior.
- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.

## Database

- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.

- Laravel allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models

- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== albertoarena/laravel-truss/truss rules ===

# Laravel Truss

Truss reads this application's live database structure: tables, columns, types,
indexes, and foreign keys. It is read only and never queries a row.

Structure only, never data.

Ground a schema task in the real structure instead of reading migration files:

    php artisan truss:export --format=llm --compact

On a large schema, take one table and its foreign-key neighbourhood instead of
the whole thing:

    php artisan truss:export --format=llm --focus=users --depth=1

Before writing a migration, check the structure for problems (missing primary
keys, unindexed foreign keys, risky column types):

    php artisan truss:doctor

After running one, confirm what it actually changed:

    php artisan truss:diff

Tables and columns may carry business meaning, declared in config or read from
database comments. That meaning is included in exports by default.

Narrow any export with `--connection=`, `--tables=`, `--exclude=`.

If you can run tinker but not shell commands:
`Truss::snapshot()->focus('users')->compact()->toLlm()`.

Truss never returns row data. Do not reach for it to inspect records.

=== dedoc/scramble/core rules ===

## Scramble

This project uses `dedoc/scramble` to generate OpenAPI documentation from application code. Prefer inference over redundant annotations.

Follow the `scramble-development` skill when changing API endpoints or the resources, FormRequests, shared types, and authentication they use, or when configuring or troubleshooting Scramble documentation.

</laravel-boost-guidelines>
