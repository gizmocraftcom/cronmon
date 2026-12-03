# Implementation Plan: PHP 8.5 and Composer Upgrade

## Overview

The implementation language is PHP. Work follows the staged delivery order: Sneaker fork release, Composer upgrade, code fixes, CI and Docker updates, release tag. All Cronmon stages are commits on the single branch `upgrade/php-8.5`. Each stage ends with a commit. The Sneaker fork work happens in `/tmp/sneaker-fork`. Two points need the user: the Packagist submission confirmation (task 2) and the confirmation before each tag push (tasks 1.5 and 9.3).

## Tasks

- [x] 1. Stage 1: Sneaker fork release (in `/tmp/sneaker-fork`)
  - [x] 1.1 Update the Sneaker_Manifest
    - In `/tmp/sneaker-fork/composer.json`, set `php` to `^8.5`
    - Widen every `illuminate/*` constraint (support, view, config, mail, log, queue, console) to include `^12.0 | ^13.0`
    - Widen `symfony/error-handler` to include `^8.0`
    - Change `minimum-stability` from `dev` to `stable`
    - Keep the `SquareBoat\Sneaker` namespace and autoload mapping unchanged
    - _Requirements: 1.1, 1.2, 1.3, 1.4_

  - [x] 1.2 Verify the fork source on PHP 8.5 and PHP 8.6 and fix failures
    - Run `composer install` in the fork, then call `Sneaker::captureException()` with a dummy exception under PHP 8.5 and under PHP 8.6
    - Fix any deprecation or error found in `Sneaker`, `ErrorHandler`, `ErrorMailer`, `SneakerServiceProvider` or `Commands/Sneak`
    - Check `ErrorHandler::convertExceptionToHtml()` against the installed `symfony/error-handler`
    - _Requirements: 1.6_

  - [ ]* 1.3 Write property test for the Sneaker capture decision
    - Add PHPUnit as a `require-dev` dependency of the fork and a `phpunit.xml`
    - Generate at least 100 combinations of exception types, `sneaker.capture`, `sneaker.silent` and `sneaker.ignored_bots` values, and user agent strings
    - Assert that `shouldCapture()`, `isExceptionFromBot()` and `isSilent()` return the same result on PHP 8.5 and PHP 8.6 by running the same cases through both PHP binaries
    - **Property 1: Sneaker capture decision is consistent across PHP 8.5 and PHP 8.6**
    - **Validates: Requirements 1.6**

  - [x] 1.4 Commit the fork changes and create the local tag `v6.0.0`
    - Commit the changes in the fork repository
    - Create the annotated tag `v6.0.0` locally and do not push it yet
    - _Requirements: 1.5, 8.4_

  - [x] 1.5 Push `v6.0.0` after user confirmation
    - Ask the user to confirm the push of the commit and of the tag `v6.0.0` to the `gizmocraftcom/sneaker` remote
    - Push only after the user confirms. If the user declines, stop and report.
    - _Requirements: 1.5_

- [x] 2. Gate: wait for the user to confirm the Packagist submission
  - Stop all execution here and tell the user to submit `gizmocraftcom/sneaker` to Packagist (Packagist_Submission) and check that `v6.0.0` appears
  - Wait for the user to confirm that the package and the `v6.0.0` release are visible on Packagist
  - Do not start task 3 and do not add the `gizmocraftcom/sneaker` requirement to Cronmon before this confirmation
  - _Requirements: 2.1, 2.4_

- [x] 3. Stage 2: Composer upgrade (in the Cronmon repository)
  - [x] 3.1 Create the Upgrade_Branch
    - Run `git checkout -b upgrade/php-8.5` from the current `master`, and keep all later Cronmon commits on this branch
    - Confirm the local PHP CLI is 8.5 or newer, otherwise report that `composer update` cannot run
    - _Requirements: 8.2_

  - [x] 3.2 Update `composer.json` and regenerate `composer.lock`
    - Set `php` to `^8.5` and add no `config.platform.php` lower than 8.5
    - Remove the `repositories` entry for `https://github.com/bryanrscott/sneaker` and the `squareboat/sneaker` requirement
    - Require `gizmocraftcom/sneaker` at `^6.0`
    - Set the constraints from the design: `laravel/framework ^13.0`, `livewire/livewire ^4.0`, `guzzlehttp/guzzle ^8.0`, `laravel/tinker ^3.0`, `phpunit/phpunit ^13.0`, `blastcloud/guzzler ^2.3`, and keep `laravel/horizon`, `laravel/ui`, `ramsey/uuid`, `spatie/laravel-ignition`, `mockery/mockery`, `nunomaduro/collision`, `laravel/dusk` and `laravel/browser-kit-testing` at their latest major
    - Add `phpstan/phpstan`, `phpstan/phpstan-deprecation-rules` and `larastan/larastan` to `require-dev`
    - Run `composer update`. If a package blocks resolution, replace, fork or patch it and do not pin an older major.
    - _Requirements: 2.1, 2.2, 2.3, 2.5, 3.1, 3.2, 3.4, 4.1, 4.2, 4.3, 7.7_

  - [x] 3.3 Validate the Composer result
    - Run `composer validate --strict` and fix any reported problem
    - Run `composer outdated --direct --major-only` and confirm that no direct dependency has a newer major version
    - Confirm that `SquareBoat\Sneaker\SneakerServiceProvider` loads from `vendor/gizmocraftcom/sneaker`
    - _Requirements: 2.5, 4.4, 4.5_

  - [x] 3.4 Commit the Composer upgrade stage
    - Commit `composer.json` and `composer.lock` together in one commit on `upgrade/php-8.5`
    - _Requirements: 4.6, 8.1_

- [x] 4. Checkpoint - Composer upgrade stage
  - Ensure `composer validate --strict` passes and the branch has the Composer upgrade commit, ask the user if questions arise.

- [x] 5. Stage 3: Application and test code fixes
  - [x] 5.1 Rewrite the PHPUnit configuration files for PHPUnit 13
    - Update `phpunit.xml` and `phpunit.github.xml` to the PHPUnit 13 schema
    - Replace `<filter><whitelist>` with `<source><include>` and remove `backupStaticAttributes`, `convertErrorsToExceptions`, `convertNoticesToExceptions` and `convertWarningsToExceptions`
    - _Requirements: 5.2, 5.3_

  - [x] 5.2 Convert PHPUnit doc-comment annotations to attributes
    - In `tests/`, replace the `@test` annotations with `#[Test]` and the `@beforeClass` annotation in `tests/DuskTestCase.php` with `#[BeforeClass]`
    - Add the matching `use PHPUnit\Framework\Attributes\...` imports
    - _Requirements: 5.2, 5.3, 5.5_

  - [x] 5.3 Apply the Laravel 12 and 13 application fixes
    - In `app/Models/CronUuid.php`, switch `HasUuids` to `HasVersion4Uuids` if the trait is used, and check `Ping` and `Cronjob` for UUID version assumptions
    - Make `app/Http/Middleware/VerifyCsrfToken.php` extend `PreventRequestForgery` and update `withoutMiddleware` references in `tests/`
    - Check `config/filesystems.php` and pin the `local` disk root if code or tests rely on `storage/app`
    - Check `config/cache.php` for cached objects, and `app/` for custom `array_first` or `array_last` helpers
    - _Requirements: 5.1, 5.2, 5.3, 5.5_

  - [x] 5.4 Fix Livewire, Guzzler and BrowserKit usage and get the Test_Suite green
    - Check `app/Http/Livewire/TemplateList.php`, `config/livewire.php` and the Blade views against Livewire 4
    - Check `tests/Feature/CronjobApiCrudTest.php` against `blastcloud/guzzler` 2.3, and `tests/BrowserKitTest.php`, `tests/BrowserKit/UiTest.php` and `tests/BrowserKit/BrowserKitTeamTest.php` against `laravel/browser-kit-testing`
    - Run `vendor/bin/phpunit` on PHP 8.5, fix every failure, error and deprecation notice from `app/`, `tests/`, `routes/`, `config/` and `database/`
    - _Requirements: 5.1, 5.2, 5.3, 5.5_

  - [x] 5.5 Add the PHPStan configuration and fix its findings
    - Create `phpstan.neon` with the Larastan and `phpstan-deprecation-rules` includes, `phpVersion: 80600`, level 2 and the paths `app`, `config`, `database`, `routes` and `tests`
    - Run `vendor/bin/phpstan analyse` and fix every finding. Use a targeted `@phpstan-ignore` comment only for a false positive.
    - _Requirements: 5.4, 7.4, 7.6_

  - [ ]* 5.6 Write feature tests for the four artisan commands
    - Add tests in `tests/` that run `CheckJobs`, `TruncatePings`, `SilenceAlerts` and `UnsilenceAlerts` against a migrated test database and assert that each exits without error
    - _Requirements: 5.7_

  - [x] 5.7 Commit the code fixes stage
    - Commit all changes from tasks 5.1 to 5.6 in one commit on `upgrade/php-8.5`, separate from the Composer upgrade commit
    - _Requirements: 5.6, 8.1_

- [x] 6. Checkpoint - Code fixes stage
  - Ensure all tests pass on PHP 8.5, ask the user if questions arise.

- [x] 7. Stage 4: CI and Docker updates
  - [x] 7.1 Switch the Dockerfile to the official `php:8.5-apache` image
    - Set `ARG PHP_VERSION=8.5` and replace each `FROM uogsoe/soe-php-apache:${PHP_VERSION}` with `FROM php:${PHP_VERSION}-apache`
    - Add a shared setup layer that installs the system libraries and PHP extensions Cronmon needs (`pdo_mysql`, `ldap`, `zip`, `bcmath`, `intl`, `opcache`, `pcntl`, and `redis` from PECL), enables `mod_rewrite`, sets the Apache document root to `/var/www/html/public` and copies Composer from `composer:2`
    - Replace the `redis-5.0.2` PECL pin with a release that supports PHP 8.5, and keep the `USER nobody` Composer stage working
    - Review `docker/app-start` and `docker/app-healthcheck` for tools the old image provided
    - _Requirements: 6.2, 6.5_

  - [x] 7.2 Create `bitbucket-pipelines.yml`
    - Define a `default` pipeline with three blocking steps and no failure tolerance: `test-php85` on `php:8.5-cli`, `test-php86` on a PHP 8.6 nightly or dev image, and `phpstan`
    - Each test step starts the MySQL service, installs extensions and Composer, runs `composer install` and `vendor/bin/phpunit -c phpunit.github.xml`
    - The `phpstan` step runs `vendor/bin/phpstan analyse`
    - _Requirements: 6.6, 7.1, 7.2, 7.3, 7.4, 7.5_

  - [x] 7.3 Update `.github/workflows/main.yml`
    - Set `PHP_VERSION=8.5` in the three `build-args` places
    - Add a blocking `php86` job using `shivammathur/setup-php` with PHP 8.6 and a PHPStan run
    - _Requirements: 6.1, 6.6, 7.1, 7.2, 7.3, 7.4, 7.5_

  - [x] 7.4 Update `.gitlab-ci.yml`
    - Set PHP 8.5 for every job that runs PHP and for the `PHP_VERSION` build argument
    - Add a `test:php86` job without `allow_failure` and a PHPStan job
    - _Requirements: 6.3, 7.1, 7.2, 7.3, 7.4, 7.5_

  - [x] 7.5 Update `.travis.yml`
    - Set `php` to `8.5`, add a PHP 8.6 matrix entry without `allow_failures`, and add a PHPStan run
    - _Requirements: 6.4, 7.1, 7.2, 7.3, 7.4, 7.5_

  - [x] 7.6 Audit the CI and Docker files for old PHP versions
    - Search `bitbucket-pipelines.yml`, `.github/workflows/main.yml`, `.gitlab-ci.yml`, `.travis.yml` and `Dockerfile` for PHP 7.x and 8.0 to 8.4 runtime references and for `uogsoe/soe-php-apache`, and fix every hit
    - _Requirements: 6.5_

  - [x] 7.7 Create the release gate script `scripts/release-tag.sh`
    - Accept the PHP 8.5 result, the PHP 8.6 result and a tag name, and create the git tag only when both results are `pass`
    - Exit with a non-zero status and create no tag in every other case
    - Do not push the tag in this script
    - _Requirements: 8.3, 8.5_

  - [ ]* 7.8 Write the table-driven test for the release gate
    - Cover the four combinations of PHP 8.5 and PHP 8.6 results (pass/pass, pass/fail, fail/pass, fail/fail) against a temporary git repository and assert that a tag exists only for pass/pass
    - **Property 2: Release tag is created only when both PHP version jobs pass**
    - **Validates: Requirements 8.3, 8.5**

  - [x] 7.9 Commit the CI and Docker stage
    - Commit the files from tasks 7.1 to 7.8 in one commit on `upgrade/php-8.5`, after the code fixes commit
    - _Requirements: 6.7, 8.1_

- [x] 8. Checkpoint - CI and Docker stage
  - Ensure all tests pass, and that the Dockerfile builds if Docker is available, ask the user if questions arise.

- [x] 9. Stage 5: Release tag
  - [x] 9.1 Run the final verification on PHP 8.5 and PHP 8.6
    - Run `vendor/bin/phpunit` on PHP 8.5 and on PHP 8.6, and run `vendor/bin/phpstan analyse`
    - If a PHP 8.6 binary is not available locally, use the Bitbucket Pipelines result of the last commit
    - If any run fails, fix the cause in a new commit and do not create the tag
    - _Requirements: 5.3, 5.4, 6.6, 7.6, 8.3, 8.5_

  - [x] 9.2 Create the local tag `4.0` on the final commit
    - Run `scripts/release-tag.sh` with the results from task 9.1 to create the tag `4.0` on the last commit of `upgrade/php-8.5`
    - Do not push the tag yet
    - _Requirements: 8.3, 8.5_

  - [x] 9.3 Push the branch and tag `4.0` after user confirmation
    - Ask the user to confirm the push of `upgrade/php-8.5` and of the tag `4.0`
    - Push only after the user confirms. If the user declines, stop and report.
    - _Requirements: 8.3_

## Notes

- Tasks marked with `*` are optional and can be skipped for a faster MVP
- Each task references specific requirements for traceability
- Task 2 is a hard stop: nothing in Cronmon may require `gizmocraftcom/sneaker` before the user confirms the Packagist submission
- Pushing the tags `v6.0.0` (task 1.5) and `4.0` (task 9.3) requires explicit user confirmation
- Property tests validate the correctness properties from the design. Unit and feature tests validate specific examples.

## Task Dependency Graph

```json
{
  "waves": [
    { "id": 0, "tasks": ["1.1"] },
    { "id": 1, "tasks": ["1.2"] },
    { "id": 2, "tasks": ["1.3"] },
    { "id": 3, "tasks": ["1.4"] },
    { "id": 4, "tasks": ["1.5"] },
    { "id": 5, "tasks": ["2"] },
    { "id": 6, "tasks": ["3.1"] },
    { "id": 7, "tasks": ["3.2"] },
    { "id": 8, "tasks": ["3.3"] },
    { "id": 9, "tasks": ["3.4"] },
    { "id": 10, "tasks": ["4"] },
    { "id": 11, "tasks": ["5.1", "5.2"] },
    { "id": 12, "tasks": ["5.3"] },
    { "id": 13, "tasks": ["5.4"] },
    { "id": 14, "tasks": ["5.5"] },
    { "id": 15, "tasks": ["5.6"] },
    { "id": 16, "tasks": ["5.7"] },
    { "id": 17, "tasks": ["6"] },
    { "id": 18, "tasks": ["7.1", "7.2", "7.3", "7.4", "7.5", "7.7"] },
    { "id": 19, "tasks": ["7.6", "7.8"] },
    { "id": 20, "tasks": ["7.9"] },
    { "id": 21, "tasks": ["8"] },
    { "id": 22, "tasks": ["9.1"] },
    { "id": 23, "tasks": ["9.2"] },
    { "id": 24, "tasks": ["9.3"] }
  ]
}
```
