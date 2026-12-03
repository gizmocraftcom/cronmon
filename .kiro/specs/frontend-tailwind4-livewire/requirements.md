# Requirements Document

## Introduction

This feature modernizes the Cronmon front-end and its test tooling. The Laravel Mix 4 / Tailwind CSS 0.6 / Vue 2 stack is replaced with Vite, Tailwind CSS 4 and Livewire 4 components. Committed build output is removed. The obsolete BrowserKit and Dusk test layers are replaced with Laravel HTTP feature tests and Livewire component tests. The visual design stays the same: the Tailwind migration is a mechanical class migration, not a redesign.

Work is delivered as staged commits on a branch created from `refactor/replace-guzzler` (commit 833980a), or from `master` once that pull request is merged.

## Glossary

- **Cronmon**: The Laravel application in this repository, running PHP ^8.5 and 8.6, Laravel 13.45, Livewire 4.4, PHPUnit 13 and PHPStan level 2 (Larastan).
- **Asset_Pipeline**: The build system that compiles CSS and JavaScript for Cronmon.
- **Vite**: The front-end build tool, used with `laravel-vite-plugin` and the `@vite` Blade directive.
- **Tailwind_Entry**: The Tailwind CSS 4 CSS entry file under `resources/css` that holds theme configuration and custom styles.
- **Views**: The 42 Blade view files under `resources/views`.
- **Legacy_Classes**: CSS classes from Bootstrap 3 and Bulma that remain in the Views (Bootstrap 3 in the auth views, Bulma in about 11 files).
- **Vue_Components**: The three Vue 2 components `JobTabs.vue`, `JobList.vue` and `ApiKeyToggle.vue` in `resources/js`.
- **Livewire_Components**: The Livewire 4 components that replace the Vue_Components.
- **Job_Tabs**: The Livewire_Component replacing `JobTabs.vue`, which renders the "Your jobs" and "Team jobs" tabs, each containing a Job_List.
- **Api_Key_Toggle**: The Livewire_Component replacing `ApiKeyToggle.vue`.
- **Build_Output**: Generated files in `public/build` and the previously committed `public/css/cronmon.css`, `public/css/animate.css` and `public/js/app.js`.
- **Bell_Animation**: The flip and tada animations applied to bell icons in `job/partials/status.blade.php` and `job/show.blade.php`.
- **Branch**: The Git branch `feature/frontend-tailwind4-livewire`.
- **Font_Awesome**: The Font Awesome Free icon library (npm package `@fortawesome/fontawesome-free`), bundled through Vite.
- **Job_List**: The Livewire_Component replacing `JobList.vue`, which renders a filterable job table in every place `JobList.vue` was used (home tabs, admin all-jobs page, user, profile and team pages).
- **Job_Filter**: The text box above a Job_List that narrows the listed jobs by name.
- **BrowserKit_Suite**: `tests/BrowserKit`, `tests/BrowserKitTest.php` and the `laravel/browser-kit-testing` package.
- **Dusk_Suite**: `tests/Browser`, `tests/DuskTestCase.php`, `laravel/dusk`, `.env.dusk.local` and all Dusk references.
- **Test_Suite**: The PHPUnit tests defined in `phpunit.xml` and `phpunit.github.xml`.
- **CI_Pipelines**: The Bitbucket Pipelines (`test-php85`, `test-php86`, `phpstan`), GitHub Actions, GitLab CI and Travis configurations.
- **Dockerfile**: The root `Dockerfile` including its `frontend` build stage.
- **Quality_Gates**: Passing Test_Suite, PHPStan with zero errors, `composer validate --strict`, `composer outdated --direct --major-only` with no output, and `npm audit` with no high or critical findings.

## Requirements

### Requirement 1: Vite Asset Pipeline

**User Story:** As a developer, I want the front-end built with Vite, so that the asset pipeline uses a maintained toolchain.

#### Acceptance Criteria

1. THE Asset_Pipeline SHALL compile the Tailwind_Entry and the JavaScript entry file using Vite with `laravel-vite-plugin`.
2. THE Views SHALL load compiled assets using the `@vite` Blade directive.
3. THE Cronmon repository SHALL contain no `webpack.mix.js` file.
4. THE `package.json` file SHALL declare no dependency on `laravel-mix`, `laravel-mix-purgecss`, `vue` or `jquery`.
5. THE `package.json` file SHALL define an `npm run build` script that produces Build_Output in `public/build`.
6. THE `package.json` file SHALL define an `npm run dev` script that starts the Vite development server.

### Requirement 2: Tailwind CSS 4 Migration

**User Story:** As a developer, I want Tailwind CSS 4 with the existing design, so that styling is current without a visible redesign.

#### Acceptance Criteria

1. THE Asset_Pipeline SHALL use Tailwind CSS 4 configured in the Tailwind_Entry.
2. THE Tailwind_Entry SHALL define theme values so that each migrated Tailwind 0.6 utility renders the same color, spacing, font and size as before the migration.
3. THE Views SHALL use the class name `gray` wherever the class name `grey` was used before the migration.
4. THE Views SHALL use only Tailwind CSS 4 utility classes and classes defined in the Tailwind_Entry.
5. WHEN a Tailwind 0.6 utility has a renamed or changed equivalent in Tailwind 4, THE Views SHALL use the Tailwind 4 equivalent that produces the same rendered result.
6. THE Views SHALL contain no Legacy_Classes.
7. WHEN a Legacy_Class is removed from a View, THE View SHALL use Tailwind CSS 4 utilities that produce an equivalent appearance.

### Requirement 3: Build Output Excluded from Version Control

**User Story:** As a developer, I want build output excluded from version control, so that the repository holds only source files.

#### Acceptance Criteria

1. THE `.gitignore` file SHALL list `public/build`.
2. THE Cronmon repository SHALL contain no committed `public/css/cronmon.css`, `public/css/animate.css` or `public/js/app.js`.
3. THE Dockerfile frontend stage SHALL use a current Node.js LTS base image.
4. THE Dockerfile frontend stage SHALL run `npm ci` and `npm run build`.
5. THE Dockerfile final image SHALL include the Build_Output generated by the frontend stage.
6. WHERE a CI_Pipelines job renders a view containing the `@vite` directive, THE CI_Pipelines job SHALL run `npm ci && npm run build` before running tests.
7. WHERE a CI_Pipelines job does not build assets, THE Test_Suite SHALL call `withoutVite()` so that tests render views without Build_Output.

### Requirement 4: Job Tabs Livewire Component

**User Story:** As a user, I want the job list to behave as before, so that I can see my jobs grouped in tabs.

#### Acceptance Criteria

1. THE Job_Tabs and THE Job_List SHALL render on the server using Livewire 4.
2. THE Job_Tabs and THE Job_List SHALL present the same tabs, job grouping, labels, columns and status indicators as `JobTabs.vue` and `JobList.vue`.
3. WHEN a user selects a tab, THE Job_Tabs SHALL display the jobs belonging to the selected tab.
4. THE Job_List SHALL list only jobs that the authenticated user is authorized to view, and SHALL NOT accept job identifiers or a user identifier from the browser as an authorization input.
5. THE Job_List SHALL be used at every place where `<job-list>` was used: the home page tabs, the admin all-jobs page, and the job list on the user, profile and team pages.
6. THE Job_Tabs and THE Job_List SHALL NOT poll for status changes, because the Vue_Components did not poll.
7. THE Cronmon repository SHALL contain no Vue_Components and no Vue imports in `resources/js`.

### Requirement 5: API Key Toggle Livewire Component

**User Story:** As a user, I want to reveal and hide my API key, so that I can copy it when needed.

#### Acceptance Criteria

1. THE Api_Key_Toggle SHALL hide the API key by default.
2. WHEN a user activates the toggle while the API key is hidden, THE Api_Key_Toggle SHALL display the API key.
3. WHEN a user activates the toggle while the API key is displayed, THE Api_Key_Toggle SHALL hide the API key.
4. THE Api_Key_Toggle SHALL display only the API key of the authenticated user.

### Requirement 6: Bell Animations Without animate.css

**User Story:** As a user, I want animated bell icons to keep working without animate.css, so that status indicators look the same with less CSS.

#### Acceptance Criteria

1. THE Tailwind_Entry SHALL define `flip` and `tada` keyframes, and the `.animated` and `.infinite` helper classes.
2. WHEN an element has the classes `animated infinite flip`, THE Bell_Animation SHALL repeat the flip animation continuously.
3. WHEN an element has the classes `animated infinite tada`, THE Bell_Animation SHALL repeat the tada animation continuously.
4. THE `layouts/app.blade.php` view SHALL contain no link to `animate.css`.
5. THE Tailwind_Entry SHALL define the animations in no more than 60 lines of CSS.

### Requirement 7: Font Awesome Icons

**User Story:** As a developer, I want current Font Awesome icons bundled with the app, so that icons render without a third-party CDN.

#### Acceptance Criteria

1. THE `package.json` file SHALL declare `@fortawesome/fontawesome-free` at its latest major version (7.x at the time of writing).
2. THE Tailwind_Entry or the JavaScript entry file SHALL import the Font_Awesome CSS so that Vite bundles it.
3. WHEN `npm run build` runs, THE Asset_Pipeline SHALL emit the Font_Awesome font files into `public/build` and reference them from the built CSS.
4. THE Views SHALL use no Font Awesome 4 class names, and SHALL use the current Font_Awesome class names that render the same icons as before the migration.
5. THE Views SHALL NOT load Font_Awesome from a CDN.
6. THE Cronmon documentation SHALL describe how Font_Awesome is loaded, including its package name and version.
7. THE Test_Suite or a build check SHALL verify that the built CSS contains the icon rules for every icon class used in the Views, and that the manifest lists the font files.
8. IF a Font_Awesome font file cannot be loaded by the browser, THEN THE Views SHALL remain functional with the icon element empty.

### Requirement 8: Feature Tests Replace BrowserKit Tests

**User Story:** As a developer, I want the obsolete BrowserKit tests replaced with feature tests, so that the same user flows are covered by maintained tests.

#### Acceptance Criteria

1. THE Test_Suite SHALL contain Laravel HTTP feature tests or `Livewire::test` tests covering job create, job edit, job view, job delete and job list.
2. THE Test_Suite SHALL contain tests covering an administrator adding a user.
3. THE Test_Suite SHALL contain tests covering a user editing the user account.
4. THE Test_Suite SHALL contain tests covering silencing an account.
5. THE Test_Suite SHALL contain tests covering API key generation.
6. THE Test_Suite SHALL contain tests covering login with an email address and login with a username.
7. THE Test_Suite SHALL contain tests covering team member job editing.
8. THE Test_Suite SHALL cover each user flow tested by the 26 tests in `tests/BrowserKit/UiTest.php` and `tests/BrowserKit/BrowserKitTeamTest.php` that remains valid for the current UI.
9. THE Test_Suite SHALL contain tests for Job_Tabs, Job_List (including the Job_Filter on the admin all-jobs page) and Api_Key_Toggle using `Livewire::test`.

### Requirement 9: ApiTest on Standard TestCase

**User Story:** As a developer, I want ApiTest on the standard TestCase, so that BrowserKit can be removed.

#### Acceptance Criteria

1. THE `tests/ApiTest.php` file SHALL extend the standard Laravel `TestCase`.
2. WHEN `tests/ApiTest.php` runs, THE Test_Suite SHALL pass every test that passed before the port.
3. THE Cronmon repository SHALL contain no BrowserKit_Suite.
4. THE `composer.json` file SHALL declare no dependency on `laravel/browser-kit-testing`.
5. THE `phpunit.xml` file SHALL contain no exclusion entries for BrowserKit tests.

### Requirement 10: Dusk Removal

**User Story:** As a developer, I want Dusk removed, so that the repository carries no unused browser test tooling.

#### Acceptance Criteria

1. THE Cronmon repository SHALL contain no Dusk_Suite.
2. THE `composer.json` file SHALL declare no dependency on `laravel/dusk`.
3. THE `phpunit.xml` and `phpunit.github.xml` files SHALL contain no Dusk references.
4. THE CI_Pipelines SHALL contain no Dusk references.
5. THE Dockerfile SHALL contain no Dusk references.
6. THE `app` and `config` directories SHALL contain no references to Dusk, including service provider registration.

### Requirement 11: Quality Gates on PHP 8.5 and 8.6

**User Story:** As a maintainer, I want all quality gates green on PHP 8.5 and 8.6, so that the change is safe to merge.

#### Acceptance Criteria

1. WHEN the Test_Suite runs on PHP 8.5 and on PHP 8.6, THE Test_Suite SHALL pass with `phpunit.xml` and with `phpunit.github.xml`.
2. WHEN PHPStan runs at level 2 with `phpstan.neon`, THE Cronmon repository SHALL produce zero errors, including the new Livewire_Components.
3. WHEN `composer validate --strict` runs, THE Cronmon repository SHALL pass.
4. WHEN `composer outdated --direct --major-only` runs, THE Cronmon repository SHALL report no outdated direct dependencies.
5. THE `package.json` file SHALL declare each npm dependency at its latest major version.
6. WHEN `npm audit` runs, THE Cronmon repository SHALL report no high or critical vulnerabilities.
7. THE CI_Pipelines SHALL run the Test_Suite, PHPStan and the asset build against the new toolchain in each of Bitbucket Pipelines, GitHub Actions, GitLab CI and Travis.

### Requirement 12: Staged Delivery on a Branch

**User Story:** As a reviewer, I want the work delivered as staged commits on a branch, so that each step can be reviewed and reverted independently.

#### Acceptance Criteria

1. THE Cronmon repository SHALL contain the Branch, created from `refactor/replace-guzzler` (commit 833980a), or from `master` WHEN the `refactor/replace-guzzler` pull request has been merged.
2. THE Branch SHALL separate the work into commits for the Vite and Tailwind 4 migration, the Livewire component replacement, the animation and icon changes, the test rewrite, the BrowserKit and Dusk removal, and the CI and Dockerfile updates.
3. WHEN each commit is checked out, THE Test_Suite SHALL pass with `phpunit.xml` and `phpunit.github.xml` on PHP 8.5 and PHP 8.6.
4. WHEN the work is complete, THE Branch SHALL be pushed to `origin`, and the Bitbucket pull request link SHALL be reported to the user, without merging the Branch and without creating a tag.

### Requirement 13: Job Filter as Server-Side Search

**User Story:** As a user and as an administrator, I want to keep the job filter box, so that I can narrow a long job list by name.

#### Acceptance Criteria

1. THE Job_List SHALL display a Job_Filter above the table, including on the admin all-jobs page.
2. THE Job_Filter SHALL be bound with `wire:model.live` and a debounce, and SHALL filter on the server.
3. THE Job_Filter SHALL match a job when its `name` contains the filter text as a case-sensitive substring, which is the same field and comparison that `JobList.vue` used.
4. WHEN the filter text is empty, THE Job_List SHALL list all jobs the authenticated user is authorized to view.
5. THE Job_Filter SHALL NOT widen the set of jobs beyond what the authenticated user is authorized to view.
