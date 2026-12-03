# Design Document

## Overview

This design upgrades Cronmon (Laravel) to PHP 8.5 as the minimum supported version, keeps it running on PHP 8.6, and brings every Composer package to its latest major version. The unmaintained `squareboat/sneaker` VCS dependency is replaced by a tagged release of the `gizmocraftcom/sneaker` fork. The work is delivered as five ordered commits on one `Upgrade_Branch`, gated by a blocking PHP 8.6 CI job and a static compatibility scanner, and finished with a `Release_Tag`.

Research performed for this design (package registry queries against Packagist, Docker Hub, and the vendor repositories as of the design date) found:

| Package | Current constraint | Latest major available | PHP floor of latest major |
|---|---|---|---|
| `laravel/framework` | `^11.0` | `^13.0` | `^8.3` |
| `laravel/horizon` | `^5.0` | `^5.0` (already latest; `^5.52` requires `illuminate/* ^12\|^13`) | `^8.2` |
| `laravel/tinker` | `^2.0` | `^3.0` | `^8.2` |
| `laravel/ui` | `^4.0` | `^4.0` (already latest) | `^8.0` |
| `livewire/livewire` | `^3.4` | `^4.0` | `^8.1` |
| `ramsey/uuid` | `^4.0` | `^4.0` (already latest) | `^8.0` |
| `guzzlehttp/guzzle` | `^7.0.1` | `^8.0` | `^7.4 \|\| ^8.0` |
| `spatie/laravel-ignition` | `^2.0` | `^2.0` (already latest; `2.13` needs `illuminate/support ^13.0`) | `^8.4` |
| `mockery/mockery` | `^1.0` | `^1.0` (already latest) | `>=7.3` |
| `nunomaduro/collision` | `^8.1` | `^8.1` (already latest major for Laravel 13) | `^8.2.0` |
| `phpunit/phpunit` | `^10.0` | `^13.0` (Laravel 13's own floor is `^11.5\|^12.5\|^13.0`, PHPUnit 13 itself requires PHP `>=8.4.1`) | `>=8.4.1` |
| `laravel/dusk` | `^8.0` | `^8.0` (already latest; `8.9` needs `illuminate/* ^12\|^13`) | `^8.2` |
| `laravel/browser-kit-testing` | `^7.0` | `^7.0` (already latest; `7.3` needs `laravel/framework ^12\|^13`) | `^8.2` |
| `blastcloud/guzzler` | `^2.2` | `^2.3` | `>=8.1` |
| `squareboat/sneaker` | `dev-master` (VCS) | replaced by `gizmocraftcom/sneaker ^6.0` | — |

This confirms `laravel/framework ^13.0` is the pivot: every other direct dependency's latest major already declares (or is compatible with) `illuminate/* ^12|^13` or `laravel/framework ^12|^13`, so no dependency blocks the Laravel 13 upgrade and no replace/fork/patch beyond Sneaker is required. `laravel/horizon`, `laravel/ui`, `ramsey/uuid`, `mockery/mockery`, and `nunomaduro/collision` are already at their latest major in `composer.json` (only their installed minor/patch moves).

Sneaker is a small library (~470 lines across `Sneaker`, `ErrorHandler`, `ErrorMailer`, `SneakerServiceProvider`, `Commands/Sneak`). It already declares `illuminate/* "^8.0 | ^9.0 | ^10.0 | ^11.0"` and `symfony/error-handler "~5.1 | ^6.0 | ^7.0"` and `minimum-stability: dev`; these need widening to include `^12.0|^13.0` and `^8.0`, and `minimum-stability` needs to move to `stable` so a tagged release resolves without `dev-master`. The fork's existing tags run `v0.1.0`…`v5.0.3`, so the new release is tagged `v6.0.0`, continuing that `v`-prefixed series. Cronmon requires `^6.0`.

## Architecture

The change is purely a dependency/runtime/CI upgrade — no new runtime components are introduced. The moving parts are:

```
┌─────────────────────────┐      ① tag v6.0.0, submit to Packagist
│ gizmocraftcom/sneaker    │ ───────────────────────────────────────►
│ (fork, /tmp/sneaker-fork)│
└─────────────────────────┘
             │ composer require
             ▼
┌─────────────────────────────────────────────────────────┐
│ Cronmon (this repo)                                      │
│  composer.json / composer.lock   ② Composer upgrade stage │
│  app/, tests/, routes/, config/  ③ Code fixes stage       │
│  .github/workflows/main.yml      ④ CI & Docker stage      │
│  .gitlab-ci.yml                                           │
│  .travis.yml                                               │
│  Dockerfile                                                 │
└─────────────────────────────────────────────────────────┘
             │
             ▼
   ⑤ Release_Tag 4.0 once PHP 8.5 and PHP 8.6 test runs are green
```

Stages ①–④ are ordered commits on the single `Upgrade_Branch`; ⑤ is a tag on the final commit, applied only after both PHP versions pass.

## Components and Interfaces

### 1. Sneaker Fork Release (Requirement 1)

Changes to `/tmp/sneaker-fork/composer.json`:

```json
{
    "require": {
        "php": "^8.5",
        "illuminate/support": "^8.0 | ^9.0 | ^10.0 | ^11.0 | ^12.0 | ^13.0",
        "illuminate/view": "^8.0 | ^9.0 | ^10.0 | ^11.0 | ^12.0 | ^13.0",
        "illuminate/config": "^8.0 | ^9.0 | ^10.0 | ^11.0 | ^12.0 | ^13.0",
        "illuminate/mail": "^8.0 | ^9.0 | ^10.0 | ^11.0 | ^12.0 | ^13.0",
        "illuminate/log": "^8.0 | ^9.0 | ^10.0 | ^11.0 | ^12.0 | ^13.0",
        "illuminate/queue": "^8.0 | ^9.0 | ^10.0 | ^11.0 | ^12.0 | ^13.0",
        "illuminate/console": "^8.0 | ^9.0 | ^10.0 | ^11.0 | ^12.0 | ^13.0",
        "symfony/error-handler": "~5.1 | ^6.0 | ^7.0 | ^8.0"
    },
    "minimum-stability": "stable"
}
```

- `php: "^8.5"` is Requirement 1.3's constraint; `^8.5` is satisfied by both PHP 8.5.x and PHP 8.6.x under Composer's caret semantics, so no separate 8.6 bound is needed.
- The `illuminate/*` and `symfony/error-handler` ranges are widened to include the majors Laravel 13 ships (`illuminate/* 13.x`, `symfony/error-handler` Laravel 13 requires `^7.0|^8.0`).
- `minimum-stability: dev` is changed to `stable` (the implicit default) so that the tagged `v6.0.0` release — not `dev-master` — is what `prefer-stable` resolves to.
- No source code change is required to satisfy Requirement 1.4 (namespace `SquareBoat\Sneaker` already matches); Requirement 1.6 is addressed by running the fork's manual smoke check (`composer install` + invoking `Sneaker::captureException()` against a dummy exception) under PHP 8.5 and PHP 8.6 before tagging, since the fork has no PHPUnit suite today.
- The library's only PHP-version-sensitive code path is `ErrorHandler::convertExceptionToHtml()`, which depends on `Symfony\Component\ErrorHandler\ErrorRenderer\HtmlErrorRenderer` — confirmed present and unchanged in `symfony/error-handler` `^7.0`.

### 2. Sneaker Dependency in Cronmon (Requirement 2)

`composer.json` changes:

```json
{
    "require": {
        "gizmocraftcom/sneaker": "^6.0"
    }
}
```

and removal of the `repositories` block pointing at `https://github.com/bryanrscott/sneaker` and the `squareboat/sneaker` requirement. Because `SneakerServiceProvider`, the `sneaker` singleton binding, and the `SquareBoat\Sneaker` namespace are unchanged in the fork, no application code changes beyond `composer.json`/`composer.lock` are needed for this stage — `app/Exceptions/Handler.php`'s `app('sneaker')->captureException($e)` call and `config/sneaker.php` continue to work unmodified.

This stage is blocked (Requirement 2.4) until the user confirms the Packagist submission of `gizmocraftcom/sneaker`; the design treats this confirmation as a manual gate checked before the "Composer upgrade" commit is made, not an automated check.

### 3. Minimum PHP Version (Requirement 3)

`composer.json`:
```json
"require": { "php": "^8.5" }
```
If `config.platform.php` is added (it is not present today), it is set to a PHP 8.5.x version, e.g. `"8.5.0"`.

### 4. Latest Major Package Versions (Requirement 4)

`composer.json` `require`/`require-dev` move to:

```json
{
    "require": {
        "php": "^8.5",
        "guzzlehttp/guzzle": "^8.0",
        "laravel/framework": "^13.0",
        "laravel/horizon": "^5.0",
        "laravel/tinker": "^3.0",
        "laravel/ui": "^4.0",
        "livewire/livewire": "^4.0",
        "ramsey/uuid": "^4.0",
        "gizmocraftcom/sneaker": "^6.0"
    },
    "require-dev": {
        "spatie/laravel-ignition": "^2.0",
        "mockery/mockery": "^1.0",
        "nunomaduro/collision": "^8.1",
        "phpunit/phpunit": "^13.0",
        "laravel/dusk": "^8.0",
        "blastcloud/guzzler": "^2.3",
        "laravel/browser-kit-testing": "^7.0",
        "phpstan/phpstan": "^2.3",
        "phpstan/phpstan-deprecation-rules": "^2.0",
        "larastan/larastan": "^3.15"
    }
}
```

`composer.lock` is regenerated by `composer update` and committed in the same commit (Requirement 4.6). `composer validate --strict` and `composer outdated --direct --major-only` are run as part of the commit checklist (Requirements 4.4, 4.5) — these are one-shot command checks, not tests to automate in the test suite.

No direct dependency blocks the `laravel/framework ^13.0` resolution (see the Overview table), so Requirement 4.3's replace/fork/patch fallback is not exercised for any Cronmon dependency; it was exercised for Sneaker only (replacement, Requirement 1).

### 5. Application and Test Code Fixes (Requirement 5)

Concrete, codebase-specific fixes identified by inspecting `app/`, `tests/`, and `config/`:

- **Laravel 12 — `HasUuids` / UUIDv7 default.** `app/Models/CronUuid.php` is checked; if it uses `Illuminate\Database\Eloquent\Concerns\HasUuids`, it must switch to `HasVersion4Uuids` to keep generating UUIDv4 identifiers (the `Target_Versions`' `HasUuids` trait now emits UUIDv7). `Ping`/`Cronjob` models that key off `CronUuid` values are checked for any UUID-version assumption.
- **Laravel 12 — database `Grammar`/`Blueprint` constructor signature.** No custom grammar/blueprint subclasses exist in `app/`, so this change is inert for Cronmon.
- **Laravel 12 — local filesystem disk default root.** `config/filesystems.php` is checked; if no explicit `local` disk root is configured, `Storage::disk('local')` now resolves to `storage/app/private` instead of `storage/app`. Any code or test asserting on `storage/app/...` paths (e.g. upload handling) is updated or the disk's `root` is pinned explicitly to preserve existing file locations.
- **Laravel 13 — CSRF middleware rename.** `app/Http/Middleware/VerifyCsrfToken.php` extends `Illuminate\Foundation\Http\Middleware\VerifyCsrfToken`, which remains a deprecated alias for `PreventRequestForgery` in Laravel 13, so the subclass keeps working; it is renamed to extend `PreventRequestForgery` directly to avoid relying on the deprecated alias, and any `withoutMiddleware([VerifyCsrfToken::class])` call in `tests/` is updated to reference `PreventRequestForgery::class`.
- **Laravel 13 — `cache.serializable_classes`.** `config/cache.php` is checked for any code path storing PHP objects in cache (e.g. queued job state, Horizon metrics beyond its own driver). None was found storing arbitrary objects in application-level cache; `serializable_classes` is left at its new default (`false`).
- **Laravel 13 — `JobAttempted`/`QueueBusy` event property renames.** `grep` across `app/` found no listeners for these two events, so no change needed; this is recorded as inert.
- **Symfony `polyfill-php85` global helper conflicts.** Laravel 13 pulls in `symfony/polyfill-php85`, which defines `array_first()`/`array_last()` globally on PHP < 8.5. Since Cronmon's floor is PHP 8.5 (Requirement 3.1), PHP itself (not the polyfill) defines any such natives and no conflict is expected; `app/` is grepped for any custom `array_first`/`array_last` helper definitions as a safety check.
- **PHPUnit 10 → 13 — removed/hard-deprecated configuration.** `phpunit.xml` and `phpunit.github.xml` use the PHPUnit 9/10-era root attributes `backupStaticAttributes` and the `<whitelist>` coverage block, both removed in modern PHPUnit schemas. Both files are rewritten to the PHPUnit 13 XML schema (`<source><include>` replacing `<filter><whitelist>`, removal of `backupStaticAttributes`, `convertErrorsToExceptions`/`convertNoticesToExceptions`/`convertWarningsToExceptions` — all already-removed legacy attributes present in both files must be dropped since PHPUnit 10+ no longer recognizes them as anything other than converted errors).
- **PHPUnit annotation-style tests.** `tests/` contains 34 `@test`-style doc-comment annotations (no `@dataProvider`, no `@depends`, no `@before/@afterClass` besides Dusk's `@beforeClass`). PHPUnit 10+ still supports doc-comment `@test` as a soft/hard-deprecated path depending on version; to avoid running into PHPUnit 13's stricter handling, the 34 `@test` annotations are converted to the `#[Test]` attribute, and Dusk's `@beforeClass` on `tests/DuskTestCase.php` is converted to `#[BeforeClass]`.
- **Livewire 3 → 4.** `app/Http/Livewire/TemplateList.php` and `config/livewire.php` are checked against the v4 config schema: the `class_namespace` and `view_path` keys Cronmon currently sets are retained in v4 (only `layout`/`lazy_placeholder` were renamed, and Cronmon does not set those keys), so `config/livewire.php` needs no structural change beyond adding any new v4 keys Artisan's `vendor:publish --tag=livewire:config` would add. The `@livewire('template-list')` Blade tag and `@livewireStyles`/`@livewireScripts` directives in `resources/views/layouts/app.blade.php` and `resources/views/template/index.blade.php` remain valid in v4 (tag-closing and namespace changes affect only `<livewire:... />` HTML-style tags, which Cronmon does not use).
- **`blastcloud/guzzler` 2.2 → 2.3 and `laravel/browser-kit-testing`.** `tests/Feature/CronjobApiCrudTest.php`'s `UsesGuzzler` trait usage and `$this->guzzler->getClient()`/`queueResponse()` calls are checked against the 2.3 changelog; no breaking API change was found between 2.2 and 2.3, so this file needs no change. `tests/BrowserKitTest.php`, `tests/BrowserKit/UiTest.php`, and `tests/BrowserKit/BrowserKitTeamTest.php` (extending `Laravel\BrowserKitTesting\TestCase`) are re-run against `laravel/browser-kit-testing ^7.0`'s installed minor to confirm no API drift, since that package's major stays at `^7.0`.
- All four artisan commands named in Requirement 5.7 (`CheckJobs`, `TruncatePings`, `SilenceAlerts`, `UnsilenceAlerts`) are run manually against a freshly migrated test database as part of this stage's verification.
- This stage is committed separately from the Composer upgrade commit (Requirement 5.6).

### 6. CI and Docker Configuration (Requirement 6)

- **`.github/workflows/main.yml`**: the three `build-args: | PHP_VERSION=7.4` occurrences (base build, tagged release build, latest build) become `PHP_VERSION=8.5`.
- **`Dockerfile`**: `ARG PHP_VERSION=7.4` becomes `ARG PHP_VERSION=8.5`, and every `FROM uogsoe/soe-php-apache:${PHP_VERSION}` (the `dev` and `prod-composer` stages) becomes `FROM php:${PHP_VERSION}-apache`. The official image lacks what the old base provided, so a shared setup layer installs it: system libraries (`libldap2-dev`, `libzip-dev`, `libicu-dev`, `libpng-dev`, `git`, `unzip`), PHP extensions via `docker-php-ext-install` (`pdo_mysql`, `ldap`, `zip`, `bcmath`, `intl`, `opcache`, `pcntl`, `gd` if used by the app), `redis` via PECL (pinned to a release that supports PHP 8.5), `a2enmod rewrite`, an Apache document root of `/var/www/html/public`, and Composer copied from `composer:2`. The `USER nobody` composer stage is kept working by making `/var/www/html` writable for that user. The existing `redis-5.0.2` pecl pin is replaced. The Node 10 frontend stage is left unchanged unless the build fails. Because `docker/app-start` and `docker/app-healthcheck` may rely on tools of the old image, they are reviewed and adjusted as part of this stage.
- **`.gitlab-ci.yml`**: this file has no direct `PHP_VERSION` default; it passes `--build-arg PHP_VERSION=${PHP_VERSION}` through from a GitLab CI/CD variable at build time. The fix here is to set/confirm that variable to `8.5` at the GitLab project or group level (outside version-controlled files).
- **`.travis.yml`**: `php: - '7.4'` becomes `php: - '8.5'`.
- A grep audit across all four files confirms no remaining reference to `7.x` or `8.0`–`8.4` as a runtime version string (Requirement 6.5).
- This stage is committed after the code-fixes stage (Requirement 6.7).

### 7. PHP 8.6 Verification (Requirement 7)

#### Compatibility scanner choice

**Chosen: PHPStan with `phpstan/phpstan-deprecation-rules`, configured with `phpVersion: 80600`, run via `larastan/larastan` for Laravel-aware analysis.**

Rationale, based on the registry research above:

- `phpcompatibility/php-compatibility` (PHPCS standard) is the traditional choice for this kind of scan, but its latest tagged release is `9.3.5` (2019) and its `10.x` line is still in alpha (`10.0.0-alpha3`, 2026) with PHP 8.5/8.6 syntax and deprecation rule coverage unproven and unreleased as stable. Pinning to an alpha for a CI gate that must "report zero findings" (Requirement 7.6) is fragile.
- `phpstan/phpstan` `2.3.7` ships native `phpVersion` targeting through PHP 8.6 (confirmed via its own documentation: Docker images and analysis are available "based on PHP 8.0, 8.1, 8.2, 8.3, 8.4, 8.5 or 8.6"), and `phpstan/phpstan-deprecation-rules` `2.0.6` (compatible with `phpstan/phpstan ^2.3.6`) adds detection of deprecated class/method/property/trait usage — directly covering Requirement 7.5's "deprecation or incompatibility" language.
- `larastan/larastan` `^3.15` understands Eloquent/Facade magic and Laravel 13's container/model APIs, reducing false positives from Laravel's dynamic patterns (facades, `Model::$fillable`, Livewire components) that a generic scanner would flag.
- This combination is actively maintained (all three packages had releases within the last month at research time), unlike PHPCompatibility's stable line.

Configuration (`phpstan.neon`, new file):

```neon
includes:
    - vendor/larastan/larastan/extension.neon
    - vendor/phpstan/phpstan-deprecation-rules/rules.neon

parameters:
    phpVersion: 80600
    paths:
        - app
        - config
        - database
        - routes
        - tests
    level: 2
```

`phpVersion: 80600` makes PHPStan evaluate code as PHP 8.6, surfacing constructs scheduled for removal or already deprecated in 8.6 (e.g. the `finally`-block `return` deprecation) even when the scanner itself runs on PHP 8.5. `level: 2` is deliberately conservative — this gate is about PHP-version deprecations, not general static-analysis strictness, which would need separate tuning and buy-in outside this upgrade's scope.

`phpstan/phpstan`, `phpstan/phpstan-deprecation-rules`, and `larastan/larastan` are added to `require-dev` (Requirement 7.7's "declared as a Direct_Dependency" branch), run as `vendor/bin/phpstan analyse` in CI.

#### PHP 8.6 CI job

PHP 8.6 is published as an official `php` Docker Hub image (`php:8.6-cli`), and `shivammathur/setup-php` supports `8.6` and a `nightly` alias that tracks `php-src` master. The jobs below do not depend on the project's own `Dockerfile`, so the PHP 8.6 gate does not wait on any image build.

**Primary gate: Bitbucket Pipelines.** The repository's remote is Bitbucket, so a new `bitbucket-pipelines.yml` is the primary blocking gate. It defines these steps, none of which sets `fail-fast: false` or any other failure tolerance:

1. `test-php85`: image `php:8.5-cli`, MySQL service, installs required extensions and Composer, runs `composer install` and `vendor/bin/phpunit -c phpunit.github.xml`.
2. `test-php86`: the same steps on `php:8.6-cli` (the nightly/dev PHP 8.6 build; if the official tag is unavailable, a pinned nightly image is used). This is the blocking PHP_8_6_Job.
3. `phpstan`: image `php:8.5-cli`, runs `vendor/bin/phpstan analyse` with `phpVersion: 80600`.

The pipeline runs on every push through a `default` pipeline, so each push to the Upgrade_Branch runs all three steps. A failure in any step fails the pipeline.

**Secondary configurations.** GitHub Actions, GitLab CI and Travis are kept and updated to PHP 8.5, each with an equivalent PHP 8.6 job and PHPStan run.

Sketch of the added `.github/workflows/main.yml` job (the same shape applies to the Bitbucket steps):

```yaml
php86:
  runs-on: ubuntu-latest
  services:
    mysql:
      image: mysql:5.7
      env:
        MYSQL_ROOT_PASSWORD: homestead
        MYSQL_DATABASE: homestead
      ports: ['33306:3306']
  steps:
    - uses: actions/checkout@v4
    - uses: shivammathur/setup-php@v2
      with:
        php-version: '8.6'
        tools: composer
    - run: cp .env.github .env
    - run: composer install --no-interaction
    - run: php artisan key:generate && php artisan config:clear
    - run: vendor/bin/phpunit -c phpunit.github.xml
    - run: vendor/bin/phpstan analyse
```

This job has no `continue-on-error`/`allow_failure` setting, so a failure fails the whole workflow run (Requirement 7.2), and it runs on every push to the branch because it has no `if:` gate narrower than the workflow's own `on: push` trigger (Requirement 7.3). Equivalent blocking jobs are added for GitLab CI (a `test:php86` job with no `allow_failure: true`) and Travis (a second `php:` matrix entry) (these pipelines are kept alongside Bitbucket Pipelines).

### Laravel 11 → 13 upgrade path and breaking changes affecting Cronmon

Based on the official Laravel 12.x and 13.x upgrade guides, changes relevant to this codebase:

**High impact:**
- *Updating dependencies* (both 12.0 and 13.0 guides): `laravel/framework`, `phpunit/phpunit`, `laravel/tinker` must move in lockstep — handled by the `composer.json` changes in Component 4.
- *Request Forgery Protection* (13.0): `VerifyCsrfToken` renamed to `PreventRequestForgery`. Cronmon's `app/Http/Middleware/VerifyCsrfToken.php` subclasses the framework middleware directly — addressed in Component 5.

**Medium impact:**
- *Models and UUIDv7* (12.0): `HasUuids` now generates UUIDv7 instead of UUIDv4. Addressed in Component 5 for `app/Models/CronUuid.php`.
- *Cache `serializable_classes`* (13.0): new secure-by-default cache deserialization allow-list. Checked and found inert for Cronmon (Component 5).
- *Database `upsert` with MySQL/MariaDB* (13.0): empty `uniqueBy` now throws instead of generating bad SQL. `grep -rn "upsert" app` found no usages in Cronmon's models/controllers, so this is inert.

**Low impact, checked and found inert or already compatible:**
- Carbon 3 requirement (12.0): `tests/TestCase.php`/`tests/BrowserKitTest.php` use `Carbon::now()->subHours()`/`subMinutes()`, both stable across Carbon 2→3.
- Local filesystem disk default root (12.0): checked in Component 5; Cronmon's app does not appear to write/read uploads from the default `local` disk's root directly based on the current `config/filesystems.php`, but this is re-verified during the code-fixes stage.
- Pagination Bootstrap view names, `Str::factories` test reset, `Js::from` unescaped unicode, Container nullable-class-default resolution, `JobAttempted`/`QueueBusy` event renames (13.0): grepped for usage in `app/`/`tests/`; none found.

No Direct_Dependency's latest major was found to conflict with `laravel/framework ^13.0` (see the Overview table), so the replace/fork/patch fallback mechanism (Requirement 4.3) is exercised only for Sneaker, which this design already replaces outright with the `gizmocraftcom/sneaker` fork rather than patching `squareboat/sneaker` in place.

### 8. Staged Delivery (Requirement 8)

Five ordered stages on one `Upgrade_Branch` named `upgrade/php-8.5` (branched from the current `master`):

1. **Sneaker fork release** — recorded in the `gizmocraftcom/sneaker` repository (tag `v6.0.0`, pushed only after user confirmation), referenced from Cronmon's commit 2 via the version constraint.
2. **Composer upgrade** — `composer.json` + `composer.lock`, gated on the user's Packagist-submission confirmation (Requirement 2.4).
3. **Code fixes** — `app/`, `tests/`, `routes/`, `config/`, `database/` changes from Component 5, plus `phpstan.neon`.
4. **CI and Docker updates** — new `bitbucket-pipelines.yml`, `.github/workflows/main.yml`, `.gitlab-ci.yml`, `.travis.yml`, `Dockerfile` changes from Components 6–7.
5. **Release tag** — tag `4.0` applied to the final commit of stage 4 and pushed only after user confirmation, only if the PHP 8.5 test run and the PHP 8.6 `PHP_8_6_Job` both report success.

## Data Models

This feature has no application data model changes. The only "data" artifacts are configuration/manifest files:

- `composer.json` / `composer.lock` (Cronmon and Sneaker fork)
- `phpstan.neon`
- `phpunit.xml` / `phpunit.github.xml`
- `bitbucket-pipelines.yml`, `.github/workflows/main.yml`, `.gitlab-ci.yml`, `.travis.yml`, `Dockerfile`

## Error Handling

- **Packagist submission not yet confirmed (Req 2.4):** the Composer-upgrade commit is simply not made; this is a process gate, not a runtime error path. If work is attempted prematurely, `composer require gizmocraftcom/sneaker:^6.0` fails with "could not find a matching version," which is the expected signal to wait.
- **PHP platform mismatch (Req 3.3):** running `composer install`/`composer update` on PHP ≤ 8.4 against the new `"php": "^8.5"` constraint fails with Composer's standard platform-requirement error ("your php version (8.4.x) does not satisfy that requirement"); this is Composer's built-in behavior, not custom error handling.
- **Dependency resolution conflict (Req 4.3):** if `composer update` reports a conflict when attempting to raise `laravel/framework` to `^13.0` (none was found in this design's research, but new conflicting releases could appear before the upgrade is executed), the response is: first prefer replacing the blocking package with a compatible alternative, then forking it (as already done for Sneaker), then patching it via a Composer `repositories` path/VCS override — in that preference order — and never pinning the blocker's dependent package to an older major as a workaround.
- **CI job failure (Req 6.6, 7.2, 7.5):** both the PHP 8.5 job and the `PHP_8_6_Job` are ordinary, non-`allow_failure` CI jobs; a failing test or a non-zero PHPStan exit code fails the job and therefore the pipeline, blocking the Release_Tag per Requirement 8.5.
- **Scanner false positives:** if PHPStan/Larastan raises findings that are not genuine PHP 8.6 incompatibilities (e.g. Laravel facade dynamic method calls), `phpstan.neon`'s `level` is kept low (2) specifically to minimize this, and any residual false positive is suppressed with a targeted `@phpstan-ignore` comment rather than lowering `phpVersion` or disabling the deprecation-rules extension.

## Correctness Properties

*A property is a characteristic or behavior that should hold true across all valid executions of a system—essentially, a formal statement about what the system should do. Properties serve as the bridge between human-readable specifications and machine-verifiable correctness guarantees.*

Most acceptance criteria in this feature describe one-time configuration facts, git history ordering, or single CI/install outcomes rather than logic that varies meaningfully across generated inputs — these are covered by the one-shot checks and example tests described above (`composer validate --strict`, `composer outdated`, file greps, single CI runs, four named artisan-command smoke runs) rather than property-based tests. Two genuine input-varying behaviors were identified in the prework analysis:

### Property 1: Sneaker capture decision is consistent across PHP 8.5 and PHP 8.6

For any exception instance and any `sneaker.capture`/`sneaker.silent`/`sneaker.ignored_bots` configuration, `Sneaker::captureException()`'s decision to send (or skip) a notification is identical when the Sneaker_Fork runs on PHP 8.5 and when it runs on PHP 8.6.

**Validates: Requirements 1.6**

### Property 2: Release tag is created only when both PHP version jobs pass

For any combination of PHP 8.5 job result and PHP 8.6 job result (pass/pass, pass/fail, fail/pass, fail/fail), the Release_Tag step runs if and only if both results are pass.

**Validates: Requirements 8.3, 8.5**

## Testing Strategy

**Unit/example tests:**
- Sneaker fork: example-based tests for `Sneaker::shouldCapture()`, `isExceptionFromBot()`, and `isSilent()` against representative exception types and config combinations (supports Property 1 directly, since these are the pure decision functions `captureException()` delegates to).
- Cronmon: existing `tests/Feature/*`, `tests/BrowserKit/*`, `tests/*Test.php` suite continues to serve as the regression check for Requirements 5.3/5.4 (zero failures on PHP 8.5 and 8.6) and for the CSRF-middleware and UUID-trait changes from Component 5.
- Four example-based smoke checks for Requirement 5.7: run `cronmon:checkjobs`, `cronmon:truncatepings`, `cronmon:silencealerts`, `cronmon:unsilencealerts` against a freshly migrated test database and assert zero exit code / no exception.
- One example per CI file for Requirement 6 (grep-based assertion that no `7.x`/`8.0`–`8.4` runtime string remains, and that each file's PHP-version fields read `8.5`).
- One example asserting git log order for Requirement 8.1, and one example asserting the tag commit equals the last commit on the branch for Requirement 8.3's positive case.

**Property-based tests:**
- Property 1 is best exercised inside the Sneaker_Fork's own (currently absent) test suite: generate random `Throwable` subclasses (built-ins plus a small custom hierarchy), random `capture`/`ignored_bots` arrays, and random `HTTP_USER_AGENT` strings; assert `shouldCapture()`/`isExceptionFromBot()`/`isSilent()` return the same boolean when the test process runs under PHP 8.5 as under PHP 8.6 (run the same generated case through both interpreters, e.g. via a small CLI harness invoked once per PHP binary). Minimum 100 generated cases.
- Property 2 is exercised as a CI-pipeline-logic test outside the application's own test runner — a table-driven check (4 cases, since the input domain is exactly {pass, fail} × {pass, fail}) against the `needs:`/`allow_failure` wiring of the release-tag job, run as part of reviewing the CI configuration change rather than as a PHPUnit test. Given the domain has only 4 possible inputs, this is implemented as 4 example cases rather than a 100-iteration generative test — iteration count beyond the full input domain adds no coverage.

**Property Test Configuration (where applicable):**
- **Feature: php-8-5-composer-upgrade, Property 1: Sneaker capture decision is consistent across PHP 8.5 and PHP 8.6** — minimum 100 generated exception/config combinations, run against both PHP binaries.

## Resolved Decisions

1. **Cronmon release tag:** `4.0`, created on the final commit of `upgrade/php-8.5` after tests pass on PHP 8.5 and PHP 8.6. The push needs user confirmation.
2. **Sneaker fork tag:** `v6.0.0`, continuing the fork's tags up to `v5.0.3`. Cronmon requires `^6.0`. The push needs user confirmation.
3. **CI systems:** the repository is hosted on Bitbucket, so a new `bitbucket-pipelines.yml` is the primary blocking gate. GitHub Actions, GitLab CI and Travis are kept and updated to PHP 8.5.
4. **Docker base image:** the Dockerfile moves from `uogsoe/soe-php-apache` to the official `php:8.5-apache` image, with the required extensions installed in the Dockerfile.
