# Implementation Plan: Front-end modernization (Vite, Tailwind 4, Livewire 4)

## Overview

The work follows the staged commit plan in the design, on the branch `feature/frontend-tailwind4-livewire`. Each stage ends with a commit task, and PHPUnit passes with `phpunit.xml` and `phpunit.github.xml` on PHP 8.5 and PHP 8.6 at every commit. The implementation language is PHP (Laravel 13, Livewire 4) with JavaScript and CSS for the Vite build.

Stage order: (1) Livewire components, (2) Vite and Tailwind 4, (3) animations and Font Awesome, (4) test rewrite, (5) BrowserKit and Dusk removal, (6) CI and Dockerfile. The Livewire stage comes first so that no temporary Vue-on-Vite wiring is needed. Between the Vite stage and the animation stage the bell animation is absent, which no test covers.

Do not stage the `.kiro/` directory in any commit. Stage files by name rather than with `git add -A`.

Running PHPUnit on both PHP versions: use the project's `phpunit.Dockerfile` (`docker build --build-arg PHP_VERSION=8.5 ...` and `8.6`), or the `php:8.5-cli` and `php:8.6-cli` images as in `bitbucket-pipelines.yml`, with the same extension setup. Run both `-c phpunit.xml` and `-c phpunit.github.xml`.

## Tasks

- [x] 1. Create the branch and record a baseline
  - [x] 1.1 Create the branch from the correct base
    - Run `git fetch origin`. Check whether the `refactor/replace-guzzler` pull request is merged: `git merge-base --is-ancestor 833980a origin/master` (exit 0 means the commit is in master).
    - If merged, run `git switch -c feature/frontend-tailwind4-livewire origin/master`. Otherwise run `git switch -c feature/frontend-tailwind4-livewire refactor/replace-guzzler` (commit 833980a).
    - Record which base was used, for the final report.
    - _Requirements: 12.1_

  - [x] 1.2 Record the baseline test results
    - Run PHPUnit with both config files on PHP 8.5 and 8.6 and note the results.
    - Run `vendor/bin/phpstan analyse --memory-limit=1G --no-progress` and note the result.
    - If the baseline is not green, stop and report to the user before changing code.
    - _Requirements: 11.1, 11.2, 12.3_

- [x] 2. Stage 1: Replace the Vue components with Livewire components
  - [x] 2.1 Implement the `JobList` component
    - Create `app/Http/Livewire/JobList.php` and `resources/views/livewire/job-list.blade.php` as in the design: locked `source` and `subjectId`, public `filter`, `baseJobs()` with per-source authorization re-checked on every request, computed `jobs` using `str_contains($job->name, $this->filter)`.
    - Follow how `TemplateList` is registered and mounted.
    - Port the `JobList.vue` template: same columns, the inline SVG status icons, `Owner`/`Team` columns when `source=all`, `URI` column otherwise, `wire:key` per row. The filter input uses `wire:model.live.debounce.300ms="filter"`.
    - Read `Cronjob` to find how `show_url`, `is_awol`, `last_run_diff`, `user_url`, `username`, `teamname` and `uri` were produced for `@json`, and render the same values.
    - Read `UserController`, `ProfileController`, `TeamController` and `routes/web.php`, and reuse their existing authorization for the `user` and `team` sources.
    - Use the existing Tailwind 0.6 class names for now; they are migrated in stage 2.
    - _Requirements: 4.1, 4.2, 4.4, 4.6, 13.1, 13.2, 13.3, 13.4, 13.5_

  - [x] 2.2 Implement the `JobTabs` component
    - Create `app/Http/Livewire/JobTabs.php` and `resources/views/livewire/job-tabs.blade.php`: `activeTab` property, `selectTab()`, the two tab headers with the ids and active/inactive border classes from `JobTabs.vue`, and one nested `job-list` per tab (`mine` and `team-jobs`) with distinct keys.
    - _Requirements: 4.1, 4.2, 4.3, 4.6_

  - [x] 2.3 Implement the `ApiKeyToggle` component
    - Create `app/Http/Livewire/ApiKeyToggle.php` and `resources/views/livewire/api-key-toggle.blade.php` as in the design. The component reads `auth()->user()->api_key` itself and takes no key as input.
    - Match the markup and button labels of `ApiKeyToggle.vue`.
    - _Requirements: 5.1, 5.2, 5.3, 5.4_

  - [x] 2.4 Swap the mount points and delete the Vue code
    - Replace `<job-tabs ...>` in `home.blade.php` with `@livewire('job-tabs')`.
    - Replace `<job-list>` in `job/admin/index.blade.php` with `@livewire('job-list', ['source' => 'all'])`, and update `CronjobController::index` so it no longer loads jobs the view does not use.
    - Reduce `job/partials/index.blade.php` to the `job-list` call and change its includers (`job/index.blade.php` twice, `user/show.blade.php`, `profile/show.blade.php`, `team/show.blade.php`) to pass a source and id instead of `$jobs`.
    - Replace `<api-key-toggle>` in `user/partials/profile.blade.php` with `@livewire('api-key-toggle')`.
    - Delete `resources/js/components/{JobTabs,JobList,ApiKeyToggle}.vue` and remove the Vue bootstrap and component registrations from `resources/js/app.js`.
    - _Requirements: 4.5, 4.7, 5.1_

  - [x] 2.5 Write the example tests for the new components
    - `tests/Feature/JobListTest.php`: `source=all` lists every job for an admin; a substring filter leaves only matching jobs; an empty filter lists all; the filter is case-sensitive and matches `name` only (a schedule or owner name matches nothing); a non-admin mounting `source=all` gets 403; `mine` and `team-jobs` show only the right jobs; a tampered locked `source` is rejected; a GET of the admin all-jobs route as admin shows the filter input and `assertSeeLivewire('job-list')`.
    - `tests/Feature/JobTabsTest.php`: initial tab is "Your jobs" and shows only the user's own job; selecting "Team jobs" shows only the team job; an unknown tab falls back to "Your jobs".
    - `tests/Feature/ApiKeyToggleTest.php`: hidden by default, shown after one toggle, hidden after two; another user's key never appears.
    - _Requirements: 4.1, 4.3, 4.4, 5.1, 5.2, 5.3, 5.4, 8.9, 13.1, 13.2, 13.3, 13.4, 13.5_

  - [ ]* 2.6 Write property test for tab selection
    - **Property 1: Tab selection shows only the selected tab's jobs**
    - **Validates: Requirements 4.3, 4.5**

  - [ ]* 2.7 Write property test for job authorization
    - **Property 2: Job_List only ever displays jobs the authenticated user is authorized to view**
    - **Validates: Requirements 4.4, 13.5**

  - [ ]* 2.8 Write property test for the job filter
    - **Property 5: Job filter returns exactly the jobs whose name contains the filter text**
    - **Validates: Requirements 13.3, 13.4**

  - [ ]* 2.9 Write property test for API key visibility
    - **Property 3: API key visibility follows toggle-count parity**
    - **Validates: Requirements 5.1, 5.2, 5.3**

  - [ ]* 2.10 Write property test for API key isolation
    - **Property 4: API key isolation between users**
    - **Validates: Requirements 5.4**

  - [x] 2.11 Verify and commit stage 1
    - Run PHPUnit (both configs, PHP 8.5 and 8.6) and `vendor/bin/phpstan analyse` on the new components.
    - Commit the stage with a message such as "Replace Vue components with Livewire components".
    - _Requirements: 12.2, 12.3_

- [x] 3. Stage 2: Migrate to Vite and Tailwind CSS 4
  - [x] 3.1 Set up Vite, Tailwind 4 and `resources/css/app.css`
    - Add `vite.config.js` as in the design. Install `vite`, `laravel-vite-plugin`, `tailwindcss` and `@tailwindcss/vite` at their latest majors with `npm install -D <pkg>@latest`, so versions come from the registry and are locked in `package-lock.json`.
    - Create `resources/css/app.css` with `@import "tailwindcss"`, `@source "../views"`, the `@theme` tokens that reproduce `tailwind.js` (read `tailwind.js` and `resources/css/cronmon.css` for the real values), and the `.label`, `.input`, `.button`, `.button-danger` component classes. Resolve the default border color so bare `border` utilities keep the old light gray.
    - Update `package.json` scripts to `dev` (`vite`) and `build` (`vite build`). Remove `laravel-mix`, `laravel-mix-purgecss`, `vue`, `vue-template-compiler`, `jquery`, `cross-env`, `glob-all` and `tailwindcss@0.6`. Keep `resources/js/app.js` as a near-empty entry point.
    - Add `public/build` to `.gitignore`.
    - _Requirements: 1.1, 1.4, 1.5, 1.6, 2.1, 2.2, 3.1_

  - [x] 3.2 Switch the layout to `@vite` and make tests build-free
    - In `resources/views/layouts/app.blade.php`, replace the `cronmon.css` link and the `app.js` script with `@vite(['resources/css/app.css', 'resources/js/app.js'])`. Leave the `animate.css` link for stage 3.
    - Call `$this->withoutVite()` in `tests/TestCase.php` `setUp()` (or an equivalent that the existing `CreatesApplication` setup supports).
    - _Requirements: 1.2, 3.7_

  - [x] 3.3 Migrate Tailwind 0.6 classes in all views
    - Apply the class mapping table in the design to every file under `resources/views` (`grey*` to `gray*`, the orange and red scales, `pin-*`, `list-reset`, and explicit border colors for bare `border` utilities), including the views added in stage 1.
    - After the change, grep for `grey`, `pin-`, `list-reset` and the old orange/red names to confirm none remain.
    - _Requirements: 2.2, 2.3, 2.4, 2.5_

  - [x] 3.4 Replace Bootstrap 3 and Bulma classes
    - Rebuild `auth/register.blade.php` on the layout of `auth/login.blade.php`.
    - Replace the Bulma classes in the other files per the Legacy_Class table in the design (`columns`, `column`, `title is-*`, `subtitle`, `control`, `is-primary`, `is-outlined`, `notification`, `is-pulled-right`, `is-unstyled`, `icon`, `is-active`, `is-right`).
    - Grep to find any Legacy_Class the table does not list and replace it the same way.
    - _Requirements: 2.6, 2.7_

  - [x] 3.5 Add a view class guard test
    - Create `tests/Feature/ViewClassesTest.php`, which scans `resources/views` and fails if it finds Tailwind 0.6 or Legacy_Classes (`grey`, `pin-`, `list-reset`, `form-group`, `col-md-`, `panel`, `is-primary`, `notification`, `columns`, and the others listed in the design). Exclude the standalone `errors/503.blade.php` and `welcome.blade.php` pages.
    - _Requirements: 2.3, 2.6_

  - [x] 3.6 Remove the Mix build and committed build output
    - `git rm` `webpack.mix.js`, `tailwind.js`, `resources/css/cronmon.css`, `public/js/app.js`, `public/css/cronmon.css`, `public/mix-manifest.json`, and `gulpfile.js` and `yarn.lock` if they only serve the old build.
    - Keep `resources/css/animate.css` and `public/css/animate.css` until task 4.1, which copies the `flip` and `tada` keyframes and then deletes both files and the layout link.
    - _Requirements: 1.3, 3.2_

  - [x] 3.7 Verify and commit stage 2
    - Run `npm ci && npm run build` and confirm `public/build/manifest.json` exists.
    - Run `npm audit --audit-level=high` and resolve any high or critical finding by upgrading the dependency.
    - Run PHPUnit (both configs, PHP 8.5 and 8.6).
    - Commit with a message such as "Migrate front-end build to Vite and Tailwind CSS 4".
    - _Requirements: 1.5, 11.1, 11.6, 12.2, 12.3_

- [x] 4. Stage 3: Bell animations and Font Awesome
  - [x] 4.1 Move the bell animations into `app.css`
    - Add the `flip` and `tada` keyframes and the `.animated`, `.infinite`, `.flip` and `.tada` classes to `resources/css/app.css`, in no more than 60 lines of CSS.
    - Remove the `animate.css` link from `layouts/app.blade.php` and `git rm` `resources/css/animate.css` and `public/css/animate.css`.
    - _Requirements: 6.1, 6.2, 6.3, 6.4, 6.5_

  - [x] 4.2 Bundle Font Awesome from npm
    - Check the latest major with `npm view @fortawesome/fontawesome-free version` and install it with `npm install -D @fortawesome/fontawesome-free@latest`.
    - Add the `@import` lines for `fontawesome.css`, `solid.css` and `regular.css` to `resources/css/app.css`. Check the installed package's `css/` directory and adjust file names if the layout differs.
    - Run `npm run build` and confirm the `.woff2` files for the solid and regular styles are in `public/build/assets` and in `manifest.json`.
    - _Requirements: 7.1, 7.2, 7.3, 7.5_

  - [x] 4.3 Update the icon classes in the views
    - Apply the mapping table in the design to `job/partials/status.blade.php`, `job/show.blade.php`, `partials/navbar.blade.php` and `user/index.blade.php` (`fa fa-bell-o` to `fa-regular fa-bell`, `fa fa-bell` to `fa-solid fa-bell`, `fa fa-check` to `fa-solid fa-check`, keeping the animation classes and attributes).
    - Re-grep `resources/` for `\bfa\b` and `fa-` to confirm no FA4 names remain.
    - _Requirements: 7.4_

  - [x] 4.4 Add the icon build check and the FA4 class check
    - Create `tests/Feature/BuildAssetsTest.php`: read `public/build/manifest.json`, find the CSS entry, assert it contains `.fa-solid`, `.fa-regular`, `.fa-bell`, `.fa-check` and an `@font-face` rule, and assert the manifest lists a `.woff2` file for solid and for regular. Skip with a clear message if the manifest does not exist.
    - Add a test (in the same file or `ViewClassesTest`) that fails when any view still contains an FA4 class (`fa fa-`, or an `-o` suffix icon name) or a `cdnjs`/`fontawesome` CDN URL.
    - _Requirements: 7.4, 7.5, 7.7_

  - [x] 4.5 Document Font Awesome loading
    - Add a short section to `readme.md` that states Font Awesome Free is installed from npm as `@fortawesome/fontawesome-free` (give the installed major version), imported in `resources/css/app.css`, and emitted by `npm run build` into `public/build`.
    - _Requirements: 7.6_

  - [x] 4.6 Verify and commit stage 3
    - Run `npm run build`, then PHPUnit including `BuildAssetsTest` against the real build, then PHPUnit again with `public/build` removed to confirm that the build test skips and everything else passes (both configs, PHP 8.5 and 8.6).
    - Commit with a message such as "Move bell animations into app.css and bundle Font Awesome 7".
    - _Requirements: 12.2, 12.3_

- [x] 5. Checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [x] 6. Stage 4: Port the BrowserKit tests to feature tests
  - [x] 6.1 Write `tests/Feature/JobTest.php`
    - Port the job tests from `tests/BrowserKit/UiTest.php` per the mapping table in the design: see own jobs, create, edit, view, delete, admin sees all jobs, duplicate name rejected, same name for different users allowed, UUID regeneration, admin changes owner, ping history, 403 for another user's job, non-admin redirected from admin routes, job notes.
    - Replace BrowserKit's `visit`/`click`/`type`/`press` calls with `actingAs()`, `get()`, `post()`/`put()`/`delete()` calls against the real routes (read `routes/web.php`), `assertSee`, `assertForbidden`, `assertRedirect` and database assertions.
    - _Requirements: 8.1, 8.8_

  - [x] 6.2 Write `tests/Feature/UserTest.php`
    - Port: admin adds a user, admin deletes a user, admin generates a password reset (keep `Notification::fake()`).
    - _Requirements: 8.2, 8.8_

  - [x] 6.3 Write `tests/Feature/ProfileTest.php`
    - Port: user edits their account, silences their account, generates an API key.
    - _Requirements: 8.3, 8.4, 8.5, 8.8_

  - [x] 6.4 Write `tests/Feature/AuthTest.php`
    - Port: login with an email address and login with a username.
    - _Requirements: 8.6, 8.8_

  - [x] 6.5 Write `tests/Feature/TeamTest.php`
    - Port the tests from `tests/BrowserKit/UiTest.php` and `BrowserKitTeamTest.php` for teams: associate a job with a team, team member edits a team job, add and remove members, non-member cannot alter a team, admin views all teams.
    - Walk the full list of 26 + 5 BrowserKit tests and confirm each flow is covered by some new test, or record why it is no longer valid for the current UI.
    - _Requirements: 8.7, 8.8_

  - [x] 6.6 Verify and commit stage 4
    - Run PHPUnit (both configs, PHP 8.5 and 8.6).
    - Commit with a message such as "Port BrowserKit UI tests to feature tests".
    - _Requirements: 12.2, 12.3_

- [x] 7. Stage 5: Remove BrowserKit and Dusk
  - [x] 7.1 Delete the test layers
    - `git rm -r` `tests/BrowserKit`, `tests/BrowserKitTest.php`, `tests/Browser`, `tests/DuskTestCase.php` and `.env.dusk.local`.
    - _Requirements: 9.3, 10.1_

  - [x] 7.2 Remove the packages and the Dusk provider registration
    - Run `composer remove --dev laravel/browser-kit-testing laravel/dusk` (run it on a PHP version the lock file supports) and keep `composer.lock` consistent.
    - Remove the `DuskServiceProvider` registration from `app/Providers/AppServiceProvider.php` and any other Dusk reference under `app` and `config`.
    - _Requirements: 9.4, 10.2, 10.6_

  - [x] 7.3 Move `ApiTest` and clean the PHPUnit configs
    - Change `tests/ApiTest.php` to extend `Tests\TestCase`.
    - Remove the BrowserKit and Dusk `<exclude>` entries and comments from `phpunit.xml` and `phpunit.github.xml`.
    - _Requirements: 9.1, 9.2, 9.5, 10.3_

  - [x] 7.4 Verify and commit stage 5
    - Run `grep -ri dusk` and `grep -ri browserkit` over the repository (excluding `vendor`, `node_modules`, `.git`, `.kiro`) and fix leftovers in CI configs, the Dockerfile and docs that belong to this stage.
    - Run `composer validate --strict` and PHPUnit (both configs, PHP 8.5 and 8.6).
    - Commit with a message such as "Remove BrowserKit and Dusk".
    - _Requirements: 9.2, 10.1, 10.3, 10.6, 12.2, 12.3_

- [x] 8. Stage 6: Dockerfile and CI updates
  - [x] 8.1 Update the Dockerfile and `.dockerignore`
    - Replace the `frontend` stage with the current Node LTS (check the Active LTS version when implementing) running `npm ci && npm run build`. Copy `package*.json`, `vite.config.js`, `resources/js`, `resources/css` and `resources/views` into it, and drop the Mix `ln -s` workaround.
    - In the `prod` stage copy `public/build` from the frontend stage instead of `public/js`, `public/css` and `mix-manifest.json`.
    - Add `public/build` to `.dockerignore` so a local build cannot overwrite the image's build, and remove the entries for the deleted Mix output.
    - Remove any Dusk reference.
    - _Requirements: 3.3, 3.4, 3.5, 10.5_

  - [x] 8.2 Update `bitbucket-pipelines.yml`
    - Add Node setup, `npm ci && npm run build`, `npm audit --audit-level=high` and the `BuildAssetsTest` run to the PHP 8.5 and 8.6 test steps, before PHPUnit. Keep the `phpstan` step. Remove Dusk references.
    - _Requirements: 3.6, 10.4, 11.7_

  - [x] 8.3 Update `.github/workflows/main.yml`
    - Same changes as task 8.2 for the GitHub Actions jobs (use the setup-node action with the Node LTS version).
    - _Requirements: 3.6, 10.4, 11.7_

  - [x] 8.4 Update `.gitlab-ci.yml`
    - Same changes as task 8.2 for the GitLab jobs.
    - _Requirements: 3.6, 10.4, 11.7_

  - [x] 8.5 Update `.travis.yml`
    - Same changes as task 8.2 for the Travis configuration.
    - _Requirements: 3.6, 10.4, 11.7_

  - [x] 8.6 Verify and commit stage 6
    - Check that each CI file is valid YAML and that no Dusk reference remains.
    - Run `npm ci && npm run build`, `npm audit --audit-level=high` and PHPUnit (both configs, PHP 8.5 and 8.6).
    - Commit with a message such as "Update Dockerfile and CI for Vite build".
    - _Requirements: 12.2, 12.3_

- [x] 9. Checkpoint - Quality gates
  - Run all quality gates on the final commit: PHPUnit with `phpunit.xml` and `phpunit.github.xml` on PHP 8.5 and 8.6, `vendor/bin/phpstan analyse --memory-limit=1G --no-progress` with zero errors, `composer validate --strict`, `composer outdated --direct --major-only` with no output, `npm outdated` to confirm each npm dependency is at its latest major, `npm ci && npm run build`, and `npm audit --audit-level=high`.
  - Fix any failure in a new commit on the matching stage topic. Do not rewrite the earlier commits.
  - Ensure all tests pass, ask the user if questions arise.
  - _Requirements: 11.1, 11.2, 11.3, 11.4, 11.5, 11.6_

- [x] 10. Docker verification
  - [x] 10.1 Build the `ci` and `prod` targets and run the tests in the `ci` image
    - Run `docker build --target prod -t cronmon:prod .` and `docker build --target ci -t cronmon:ci .` from the repository root, for the default PHP version (8.5) and again with `--build-arg PHP_VERSION=8.6`.
    - Run PHPUnit inside each `ci` image (with whatever database the existing compose files use, such as `phpunit-compose.yml`), including `BuildAssetsTest`, which must run rather than skip because the image contains `public/build`.
    - If Docker is unavailable, stop and report that to the user.
    - _Requirements: 3.3, 3.4, 3.5, 11.1_

  - [x] 10.2 Check the build output in the `prod` image
    - Run `docker run --rm --entrypoint ls cronmon:prod -l /var/www/html/public/build` and confirm that `manifest.json` and the `assets` directory with the `.woff2` files exist.
    - Confirm that no `mix-manifest.json` or `public/css`/`public/js` build files are in the image.
    - _Requirements: 3.5, 7.3_

- [x] 11. Collect material for the manual visual check
  - [x] 11.1 Prepare a local SQLite instance with sample data
    - Create a temporary `.env` override (not committed) that uses SQLite, run `npm run build`, run migrations, and seed an admin user, a regular user, a team, an OK job, an AWOL alerting job, an AWOL silenced job and a job with ping history.
    - Make sure no `.env` file or database file is staged for commit.
    - _Requirements: 12.3_

  - [x] 11.2 Serve the app and capture the key pages
    - Start `php artisan serve` as a background process, log in as admin and as the regular user, and save the HTML (with `curl` and a cookie jar) and, if a headless browser is available, screenshots of: login, register, home (both tabs), admin all-jobs (with a filter applied), job show (AWOL alerting and silenced), job create and edit, profile (API key shown and hidden), user index, team show, and template index.
    - Save the files under `.kiro/specs/frontend-tailwind4-livewire/visual-check/` and list them for the user. Do not judge visual correctness; the user checks it.
    - Stop the server when done.
    - _Requirements: 2.2, 4.2, 7.1_

- [x] 12. Push the branch and report the pull request link
  - [x] 12.1 Push `feature/frontend-tailwind4-livewire` to `origin`
    - Confirm the working tree is clean apart from `.kiro/`, then run `git push -u origin feature/frontend-tailwind4-livewire`. Do not merge and do not create a tag.
    - Report the Bitbucket pull request link: `https://bitbucket.org/gizmocraft/cronmon/pull-requests/new?source=feature/frontend-tailwind4-livewire` (use the link that the push output prints if it differs), the base branch used, the commit list, the quality gate results and the location of the visual check files.
    - _Requirements: 12.1, 12.4_

## Notes

- Tasks marked with `*` are optional and can be skipped for a faster MVP. Only the property-based tests that go beyond the rewritten BrowserKit flows are optional.
- Each task references the requirements it covers.
- The `BuildAssetsTest` skips when `public/build/manifest.json` is absent, so PHP-only jobs pass without Node, and it runs for real wherever the build ran.

## Task Dependency Graph

```json
{
  "waves": [
    { "id": 0, "tasks": ["1.1"] },
    { "id": 1, "tasks": ["1.2"] },
    { "id": 2, "tasks": ["2.1", "2.3"] },
    { "id": 3, "tasks": ["2.2"] },
    { "id": 4, "tasks": ["2.4"] },
    { "id": 5, "tasks": ["2.5"] },
    { "id": 6, "tasks": ["2.6", "2.7", "2.8", "2.9", "2.10"] },
    { "id": 7, "tasks": ["2.11"] },
    { "id": 8, "tasks": ["3.1"] },
    { "id": 9, "tasks": ["3.2", "3.6"] },
    { "id": 10, "tasks": ["3.3"] },
    { "id": 11, "tasks": ["3.4"] },
    { "id": 12, "tasks": ["3.5"] },
    { "id": 13, "tasks": ["3.7"] },
    { "id": 14, "tasks": ["4.1", "4.3"] },
    { "id": 15, "tasks": ["4.2"] },
    { "id": 16, "tasks": ["4.4", "4.5"] },
    { "id": 17, "tasks": ["4.6"] },
    { "id": 18, "tasks": ["5"] },
    { "id": 19, "tasks": ["6.1", "6.2", "6.3", "6.4", "6.5"] },
    { "id": 20, "tasks": ["6.6"] },
    { "id": 21, "tasks": ["7.1", "7.2", "7.3"] },
    { "id": 22, "tasks": ["7.4"] },
    { "id": 23, "tasks": ["8.1", "8.2", "8.3", "8.4", "8.5"] },
    { "id": 24, "tasks": ["8.6"] },
    { "id": 25, "tasks": ["9"] },
    { "id": 26, "tasks": ["10.1"] },
    { "id": 27, "tasks": ["10.2"] },
    { "id": 28, "tasks": ["11.1"] },
    { "id": 29, "tasks": ["11.2"] },
    { "id": 30, "tasks": ["12.1"] }
  ]
}
```
