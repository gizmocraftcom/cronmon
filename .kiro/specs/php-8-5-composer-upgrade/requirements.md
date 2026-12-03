# Requirements Document

## Introduction

This feature upgrades the Cronmon Laravel application to require PHP 8.5 as its minimum version, keeps the application compatible with PHP 8.6, and updates every Composer package to its latest major version. The application code and test code are fixed as needed. The unmaintained `squareboat/sneaker` dependency, currently pulled from the `bryanrscott/sneaker` VCS repository at `dev-master`, is replaced by a tagged release of the `gizmocraftcom/sneaker` fork. The Dockerfile moves to the official `php:8.5-apache` base image. A new Bitbucket Pipelines configuration becomes the primary blocking CI gate, and the GitHub Actions, GitLab CI and Travis configurations are kept and moved to PHP 8.5. A blocking CI job on PHP 8.6 plus a static compatibility scan verify forward compatibility.

Changes are delivered as staged commits on one branch in this order: Sneaker fork release, Composer upgrade, code fixes, CI and Docker updates, release tag.

Out of scope (already done): the 3.1 tag, creation of the fork, and rename commit e881665.

## Glossary

- **Cronmon**: The Laravel application in the repository at `/Users/bernd/Sites/gizmocraft/cronmon/git`.
- **Composer_Manifest**: The `composer.json` file of Cronmon, together with `composer.lock`.
- **Sneaker_Fork**: The `gizmocraftcom/sneaker` repository (https://github.com/gizmocraftcom/sneaker), with PHP namespace `SquareBoat\Sneaker`, cloned locally at `/tmp/sneaker-fork`.
- **Sneaker_Manifest**: The `composer.json` file of the Sneaker_Fork.
- **Target_Versions**: The latest stable major version of each `illuminate/*` component and `symfony/error-handler` that is compatible with the latest Laravel major version resolved for Cronmon.
- **Latest_Major**: The highest stable major version of a Composer package available on Packagist when the upgrade is performed and installable together with all other packages.
- **Direct_Dependency**: A package listed in the `require` or `require-dev` section of the Composer_Manifest.
- **Test_Suite**: The phpunit tests in the `tests/` directory of Cronmon, including those that use `laravel/browser-kit-testing`, `laravel/dusk` and `blastcloud/guzzler`.
- **Bitbucket_Pipelines**: The new `bitbucket-pipelines.yml` file at the repository root. The repository is hosted on Bitbucket, so this is the primary blocking CI gate.
- **CI_Configuration**: The files `bitbucket-pipelines.yml`, `.github/workflows/main.yml`, `.gitlab-ci.yml` and `.travis.yml`.
- **Docker_Configuration**: The `Dockerfile` of Cronmon and any Docker build files it references. Its base image is the official `php:8.5-apache` image.
- **PHP_8_6_Job**: A blocking CI job that runs on a nightly or development build of PHP 8.6. In Bitbucket_Pipelines it is a step without failure tolerance.
- **Compatibility_Scanner**: A static analysis tool, chosen in the design, that reports PHP deprecations and version incompatibilities in source code.
- **Upgrade_Branch**: The single git branch `upgrade/php-8.5` that holds all staged commits of this feature.
- **Release_Tag**: The git tag `4.0` created on the final commit of the Upgrade_Branch after all other stages are complete and tests pass on PHP 8.5 and PHP 8.6.
- **Packagist_Submission**: The manual submission of the Sneaker_Fork to Packagist, performed by the user.

## Requirements

### Requirement 1: Sneaker Fork Release

**User Story:** As a maintainer, I want the Sneaker fork to support the latest Laravel and PHP versions, so that Cronmon can depend on a maintained package.

#### Acceptance Criteria

1. THE Sneaker_Manifest SHALL declare each `illuminate/*` constraint so that the Target_Versions satisfy the constraint.
2. THE Sneaker_Manifest SHALL declare the `symfony/error-handler` constraint so that the Target_Versions satisfy the constraint.
3. THE Sneaker_Manifest SHALL declare a `php` constraint that is satisfied by PHP 8.5 and PHP 8.6.
4. THE Sneaker_Fork SHALL retain the PHP namespace `SquareBoat\Sneaker`.
5. WHEN the Sneaker_Manifest changes are complete, THE Sneaker_Fork SHALL be tagged `v6.0.0`, and the tag SHALL be pushed to the `gizmocraftcom/sneaker` remote only after the user confirms the push. The tag name continues the fork's existing `v`-prefixed tags, which run up to `v5.0.3`.
6. IF the Sneaker_Fork source contains code that fails on PHP 8.5 or PHP 8.6, THEN THE Sneaker_Fork SHALL be corrected before the `v6.0.0` tag is created.

### Requirement 2: Sneaker Dependency in Cronmon

**User Story:** As a maintainer, I want Cronmon to consume the Sneaker fork as a tagged Packagist release, so that the build no longer depends on a personal VCS repository or a dev branch.

#### Acceptance Criteria

1. WHEN the Packagist_Submission is confirmed by the user, THE Composer_Manifest SHALL require `gizmocraftcom/sneaker` with the constraint `^6.0`, which resolves to the `v6.0.0` release.
2. THE Composer_Manifest SHALL contain no `repositories` entry for `https://github.com/bryanrscott/sneaker`.
3. THE Composer_Manifest SHALL contain no requirement on `squareboat/sneaker`.
4. WHILE the Packagist_Submission is not confirmed, THE Upgrade_Branch SHALL hold the Composer upgrade stage until the confirmation is received.
5. WHEN `composer install` runs on the Upgrade_Branch, THE Cronmon SHALL load the `SquareBoat\Sneaker` classes from the `gizmocraftcom/sneaker` package.

### Requirement 3: Minimum PHP Version

**User Story:** As a maintainer, I want the minimum PHP version set to 8.5, so that Cronmon uses current language features and supported runtimes.

#### Acceptance Criteria

1. THE Composer_Manifest SHALL declare the `php` constraint as `^8.5`.
2. WHERE the Composer_Manifest defines `config.platform.php`, THE Composer_Manifest SHALL set that value to a PHP 8.5 version.
3. WHEN `composer install` runs under PHP 8.4 or lower, THE Composer SHALL report a platform requirement error.
4. THE Composer_Manifest SHALL permit installation under PHP 8.6.

### Requirement 4: Latest Major Package Versions

**User Story:** As a maintainer, I want every Composer package at its latest major version, so that Cronmon receives current features and security fixes.

#### Acceptance Criteria

1. THE Composer_Manifest SHALL declare each Direct_Dependency with a constraint that resolves to the Latest_Major of that package.
2. THE Composer_Manifest SHALL include the Direct_Dependencies `laravel/framework`, `livewire/livewire`, `phpunit/phpunit`, `laravel/horizon`, `laravel/dusk`, `laravel/browser-kit-testing`, `blastcloud/guzzler`, `guzzlehttp/guzzle`, `laravel/tinker`, `laravel/ui`, `ramsey/uuid`, `spatie/laravel-ignition`, `mockery/mockery` and `nunomaduro/collision` at their Latest_Major.
3. IF a Direct_Dependency blocks installation of the Latest_Major of another package, THEN THE Upgrade_Branch SHALL resolve the block by replacing the blocking package, forking the blocking package, or patching the blocking package, and the Upgrade_Branch SHALL contain no pin to an older major version as a workaround.
4. WHEN the upgrade is complete, THE Composer_Manifest SHALL produce a `composer.lock` file that `composer validate --strict` accepts.
5. WHEN the upgrade is complete, `composer outdated --direct --major-only` SHALL report no Direct_Dependency with a newer major version.
6. THE `composer.lock` file SHALL be committed together with the Composer_Manifest in the Composer upgrade stage.

### Requirement 5: Application and Test Code Fixes

**User Story:** As a developer, I want application and test code fixed for the upgraded packages and PHP versions, so that Cronmon behaves as before.

#### Acceptance Criteria

1. WHEN the Composer upgrade stage is complete, THE Cronmon application code SHALL be updated to use the APIs of the upgraded package versions.
2. WHEN the Composer upgrade stage is complete, THE Test_Suite code SHALL be updated to use the APIs of the upgraded testing packages.
3. WHEN the Test_Suite runs on PHP 8.5, THE Test_Suite SHALL report zero failures and zero errors.
4. WHEN the Test_Suite runs on PHP 8.6, THE Test_Suite SHALL report zero failures and zero errors.
5. WHEN the Test_Suite runs on PHP 8.5, THE Test_Suite SHALL emit zero PHP deprecation notices originating from files in `app/`, `tests/`, `routes/`, `config/` or `database/`.
6. THE Cronmon application code changes SHALL be committed in a stage separate from the Composer upgrade stage.
7. WHEN the code fixes stage is complete, THE Cronmon artisan commands `CheckJobs`, `TruncatePings`, `SilenceAlerts` and `UnsilenceAlerts` SHALL run without error against a migrated test database.

### Requirement 6: CI and Docker Configuration

**User Story:** As a maintainer, I want CI and Docker configurations on PHP 8.5, so that the build environments match the supported runtime.

#### Acceptance Criteria

1. THE `.github/workflows/main.yml` file SHALL set PHP 8.5 in each of the three places that currently set `PHP_VERSION` to 7.4.
2. THE Dockerfile SHALL build an image that runs PHP 8.5 from the official `php:8.5-apache` base image instead of `uogsoe/soe-php-apache`, and SHALL install every PHP extension and system package that Cronmon needs, including `pdo_mysql`, `ldap`, `redis`, `zip`, `bcmath`, `intl`, `opcache` and Composer.
3. THE `.gitlab-ci.yml` file SHALL use PHP 8.5 for every job that runs PHP.
4. THE `.travis.yml` file SHALL use PHP 8.5 for every job that runs PHP.
5. THE CI_Configuration and Docker_Configuration SHALL contain no reference to PHP 7.x or PHP 8.0 through 8.4 as the runtime version, and the Dockerfile SHALL contain no reference to `uogsoe/soe-php-apache`.
6. WHEN the CI_Configuration runs on the Upgrade_Branch, THE CI_Configuration SHALL execute the Test_Suite on PHP 8.5 and report success.
7. THE CI and Docker updates SHALL be committed in a stage after the code fixes stage.

### Requirement 7: PHP 8.6 Verification

**User Story:** As a maintainer, I want automated PHP 8.6 verification, so that Cronmon stays compatible with the next PHP release.

#### Acceptance Criteria

1. THE Bitbucket_Pipelines file SHALL define a PHP 8.5 test step, the PHP_8_6_Job and a PHPStan step. THE CI_Configuration SHALL define the PHP_8_6_Job that installs dependencies and executes the Test_Suite on a nightly or development build of PHP 8.6.
2. THE PHP_8_6_Job SHALL be blocking, so that a failure of the PHP_8_6_Job marks the CI pipeline as failed. THE Bitbucket_Pipelines file SHALL be the primary blocking gate, and its steps SHALL NOT be marked as allowed to fail.
3. WHEN a commit is pushed to the Upgrade_Branch, THE CI_Configuration SHALL run the PHP_8_6_Job.
4. THE Compatibility_Scanner SHALL be PHPStan with Larastan and `phpstan-deprecation-rules`, configured with `phpVersion` 80600. THE Bitbucket_Pipelines file SHALL run it as a dedicated step, and the other CI_Configuration files SHALL run it as well. It SHALL run against the `app/`, `config/`, `database/`, `routes/` and `tests/` directories.
5. IF the Compatibility_Scanner reports a deprecation or incompatibility for PHP 8.6, THEN THE CI_Configuration SHALL mark the pipeline as failed.
6. WHEN the Compatibility_Scanner runs on the Upgrade_Branch after the code fixes stage, THE Compatibility_Scanner SHALL report zero findings.
7. THE Compatibility_Scanner SHALL be declared as a Direct_Dependency in `require-dev` or installed by a pinned CI step.

### Requirement 8: Staged Delivery

**User Story:** As a maintainer, I want the work delivered as ordered commits on one branch with a final tag, so that each stage can be reviewed and reverted independently.

#### Acceptance Criteria

1. THE Upgrade_Branch SHALL contain the commits in this order: Sneaker fork release, Composer upgrade, code fixes, CI and Docker updates.
2. THE Upgrade_Branch SHALL be a single branch that holds all Cronmon stages.
3. WHEN all stages are committed and the Test_Suite passes on PHP 8.5 and PHP 8.6, THE Upgrade_Branch SHALL receive the Release_Tag on its final commit, and the tag SHALL be pushed only after the user confirms the push.
4. THE Sneaker fork release stage SHALL be recorded in the Sneaker_Fork repository, and the Upgrade_Branch SHALL record the reference to the `v6.0.0` tag through the Composer upgrade commit.
5. IF the Test_Suite fails on PHP 8.5 or PHP 8.6, THEN THE Upgrade_Branch SHALL NOT receive the Release_Tag.
