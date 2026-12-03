# Design Document

## Overview

This design replaces Cronmon's Laravel Mix 4 / Tailwind CSS 0.6 / Vue 2 front-end with Vite, Tailwind CSS 4 and Livewire 4, and replaces the BrowserKit/Dusk test layers with Laravel HTTP feature tests and `Livewire::test`. The visible UI is unchanged: this is a mechanical class migration and a 1:1 behavioural port of two Vue components to Livewire, not a redesign.

Current state, confirmed by inspection:

- **Build**: `webpack.mix.js` compiles `resources/js/app.js` (Vue 2, registers `job-list`, `job-tabs`, `api-key-toggle`) and `resources/css/cronmon.css` (Tailwind 0.6, config in `tailwind.js`) plus a vendored `resources/css/animate.css` (animate.css 3.5.1). Output is committed under `public/js/app.js`, `public/css/{cronmon,animate}.css`, `public/mix-manifest.json`.
- **Views**: 42 Blade files under `resources/views`. Most use Tailwind 0.6 utilities (`text-grey-dark`, `bg-orange-lightest`, `-mx-8`, etc.). `resources/views/auth/register.blade.php` uses Bootstrap 3 classes (`form-group`, `col-md-*`, `panel`, `btn-primary`). About 8 files use Bulma classes (`column`, `is-primary`, `is-outlined`, `control`, `title is-3`, `notification is-danger`, `icon is-small`, `is-pulled-right`, `is-unstyled`, `is-active`, `is-right`). `resources/views/errors/503.blade.php` and `welcome.blade.php` are standalone pages with inline `<style>`/Google Fonts and are out of scope for the Tailwind migration (no Tailwind classes, not part of the authenticated app shell).
- **Vue components**: `JobTabs.vue` (tab switching between "Your jobs"/"Team jobs"), `JobList.vue` (job table with a client-side name filter box; rows show inline heroicon SVGs for status, not Font Awesome; used with `admin=true` by `job/admin/index.blade.php`, and nested inside `JobTabs.vue` for the two tabs), `ApiKeyToggle.vue` (show/hide a passed-in API key string). Mount points: `resources/views/home.blade.php` (`<job-tabs>`), `resources/views/job/admin/index.blade.php` and `resources/views/job/partials/index.blade.php` (`<job-list>`; the partial is included from `job/index.blade.php` (twice, own and team jobs), `user/show.blade.php`, `profile/show.blade.php` and `team/show.blade.php`), `resources/views/user/partials/profile.blade.php` (`<api-key-toggle>`).
- **Existing Livewire 4 component**: `app/Http/Livewire/TemplateList.php` + `resources/views/livewire/template-list.blade.php`, mounted with `@livewire('template-list')` in `resources/views/template/index.blade.php`. This is the convention to follow: `App\Http\Livewire\{Name}` class, `resources/views/livewire/{kebab-name}.blade.php` view, `wire:model.live` / `wire:click` for interactivity, `wire:key` on loop items.
- **Font Awesome**: Font Awesome 4 class names (`fa fa-bell-o`, `fa fa-bell`, `fa fa-check`) appear in four views (`job/partials/status.blade.php`, `job/show.blade.php`, `partials/navbar.blade.php`, `user/index.blade.php`; full table below). No Font Awesome CSS, script or webfont is loaded anywhere today, so these icons currently render as empty elements. This migration bundles Font Awesome Free from npm through Vite and updates the class names.
- **Tests to replace**: `tests/BrowserKit/UiTest.php` (26 tests) and `tests/BrowserKit/BrowserKitTeamTest.php` (5 tests), both extending `Tests\BrowserKitTest` (`Laravel\BrowserKitTesting\TestCase`). `tests/ApiTest.php` also extends `Tests\BrowserKitTest` but uses only `get()`/`assertResponseOk()` — no BrowserKit-specific DOM assertions — so it only needs a parent class change. `tests/DuskTestCase.php` + `tests/Browser/*` are unused by CI (not referenced in any pipeline) and are deleted outright.
- **CI**: four systems (Bitbucket `bitbucket-pipelines.yml`, GitHub Actions `.github/workflows/main.yml`, GitLab `.gitlab-ci.yml`, Travis `.travis.yml`) all run PHP-only `vendor/bin/phpunit` (no `npm` step anywhere today) plus `phpstan analyse`. None currently builds front-end assets before running tests.
- **Dockerfile**: `frontend` stage is `FROM node:10` running `npm run production` (Mix), and the `prod` stage copies `public/js`, `public/css`, `mix-manifest.json` from it.

## Architecture

### Target file layout

```
vite.config.js                      # Vite config: laravel-vite-plugin + @tailwindcss/vite
resources/
  css/
    app.css                         # @import "tailwindcss"; Font Awesome CSS imports; @theme {...}; @source directives; custom component classes; animations
  js/
    app.js                          # Alpine/vanilla glue only if needed; no Vue
package.json                        # vite, laravel-vite-plugin, tailwindcss, @tailwindcss/vite; no laravel-mix/vue/jquery
app/Http/Livewire/
  JobTabs.php                       # replaces JobTabs.vue (tab state only)
  JobList.php                       # replaces JobList.vue (server-side name filter)
  ApiKeyToggle.php                  # replaces ApiKeyToggle.vue
  TemplateList.php                  # unchanged
resources/views/livewire/
  job-tabs.blade.php
  job-list.blade.php                # JobList table + filter box
  api-key-toggle.blade.php
  template-list.blade.php           # unchanged
```

Decision: **`JobList.vue` becomes its own Livewire component, `JobList`**, mounted at every place `<job-list>` is used today, and `JobTabs` becomes a small component that only owns the active tab and renders a `JobList` per tab. Rationale: `JobList.vue` has a filter box on every list (home tabs, admin all-jobs, user, profile and team pages), and the user decided to keep it, including on the admin page, as a server-side search. A single component that owns the filter state and resolves its own job set on the server gives one implementation of the filter and one authorization point. Switching tabs remounts the `JobList`, so the filter resets on tab change, which matches the Vue behaviour (`v-if` destroyed the old `JobList`).

The component takes a locked `source` (`all`, `mine`, `team-jobs`, `user`, `team`) and an optional locked `subjectId`, never a list of jobs, so the browser cannot choose which jobs are rendered. The job set is resolved on the server on every request.

### Vite / Tailwind 4 setup

`vite.config.js`:

```js
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
```

`resources/css/app.css` (CSS-first Tailwind 4 config, no `tailwind.config.js`):

```css
@import "tailwindcss";

@source "../views";

@theme {
  /* Tailwind 0.6 color palette, carried forward verbatim so every
     existing utility (text-orange-dark, bg-grey-lightest, ...) renders
     identically. Tailwind 4 requires "gray", not "grey". */
  --color-gray-50: #f8fafc;   /* grey-lightest */
  --color-gray-100: #f1f5f8;  /* grey-lighter */
  --color-gray-200: #dae1e7;  /* grey-light */
  --color-gray-400: #b8c2cc;  /* grey */
  --color-gray-500: #8795a1;  /* grey-dark */
  --color-gray-600: #606f7b;  /* grey-darker */
  --color-gray-800: #3d4852;  /* grey-darkest */

  --color-orange-50: #fff5eb;
  --color-orange-100: #fcd9b6;
  --color-orange-300: #faad63;
  --color-orange-500: #f6993f;
  --color-orange-600: #de751f;
  --color-orange-800: #613b1f;
  --color-orange-900: #462a16;

  --color-red-500: #e3342f;
  --color-red-600: #cc1f1a;

  --font-sans: system-ui, BlinkMacSystemFont, -apple-system, "Segoe UI",
    Roboto, Oxygen, Ubuntu, Cantarell, "Fira Sans", "Droid Sans",
    "Helvetica Neue", sans-serif;

  --shadow-default: 0 2px 4px 0 rgb(0 0 0 / 0.1);
  --radius-default: 0.25rem;
}

@layer components {
  .label { @apply block text-gray-600 text-sm font-bold mb-2; }
  .input { @apply shadow appearance-none border rounded w-full py-2 px-3 text-gray-600 leading-tight; }
  .input:focus { @apply border-gray-500; }
  .button { @apply border border-orange-500 text-orange-600 font-bold py-2 px-4 rounded; }
  .button:hover { @apply bg-orange-500 text-white; }
  .button:focus { @apply bg-orange-500; }
  .button-danger { @apply border border-red-500 text-red-600 font-bold py-2 px-4 rounded; }
  .button-danger:hover { @apply bg-red-500 text-white; }
  .button-danger:focus { @apply bg-red-500; }
  a { @apply no-underline; }
}

/* Bell animation (Requirement 6) — see "Bell animation" section below. */
```

`@source "../views"` tells Tailwind 4's automatic content detection to scan `resources/views` (Tailwind 4 auto-detects project files, but Blade files one level outside the default heuristic are declared explicitly for certainty). `laravel-vite-plugin` and `@tailwindcss/vite` are each used at their current major (`laravel-vite-plugin` v2 for Vite 7/laravel-vite-plugin's Laravel 13 support — version is pinned via `npm install -D`, not hand-typed, see Tasks), Vite 7.x, Tailwind CSS 4.x. The frontend Docker stage and local dev both pin exact versions from `package.json`/`package-lock.json`; this document does not hardcode patch numbers that will drift.

`resources/js/app.js` no longer boots Vue. Livewire 4 ships its own JS runtime via `@livewireScripts`; `app.js` is kept only as a Vite entry point for any future vanilla JS and currently contains no code (or a one-line comment), satisfying Requirement 1.1's "JavaScript entry file" while Requirement 4.6 ("no Vue imports in `resources/js`") holds trivially.

### Blade changes

`resources/views/layouts/app.blade.php`:
- Replace `<link href="{{ asset('css/animate.css') }}">` and `<link href="{{ asset('css/cronmon.css') }}">` with `@vite(['resources/css/app.css', 'resources/js/app.js'])`.
- Remove `<script src="{{ asset('/js/app.js') }}"></script>` (superseded by `@vite`).
- Font Awesome is not linked here. It is imported by `resources/css/app.css` (see "Font Awesome" below).
- `bg-grey-lightest` → `bg-gray-50`.

Every other view gets the mechanical class substitutions from the mapping table below, applied file-by-file; Legacy_Classes (Bootstrap 3 in `auth/register.blade.php`, Bulma in the ~8 files listed above) are replaced with the Tailwind 4 utility combinations that reproduce today's rendered appearance (documented per-file in the Tailwind migration table).

### Tailwind 0.6 → Tailwind 4 class mapping

Built from the actual class usage in `resources/views` (grepped counts in parentheses where ambiguity matters).

| Tailwind 0.6 / legacy class | Tailwind 4 equivalent | Notes |
|---|---|---|
| `grey`, `grey-dark`, `grey-darker`, `grey-darkest`, `grey-light`, `grey-lighter`, `grey-lightest` (all `text-`/`bg-`/`border-`/`hover:`/`focus:` variants) | `gray`, `gray-500`, `gray-600`, `gray-800`, `gray-200`, `gray-100`, `gray-50` | Tailwind 4 spells the color `gray`; `@theme` above pins each shade to the exact Tailwind 0.6 hex so appearance is pixel-identical (Req 2.3). |
| `orange`, `orange-dark`, `orange-darker`, `orange-light`, `orange-lighter`, `orange-lightest` | `orange-500`, `orange-600`, `orange-800`, `orange-300`, `orange-100`, `orange-50` | Tailwind 0.6 named scale mapped onto Tailwind 4's numeric scale via custom `@theme` tokens, not Tailwind 4's default orange palette (which has different hex values). |
| `red`, `red-dark` | `red-500`, `red-600` | Same custom-token approach. |
| `text-xs`…`text-5xl`, `font-light`/`font-semibold`/`font-bold`/`font-black`, `leading-tight` | unchanged | Tailwind 4 keeps these utility names. |
| `rounded`, `shadow`, `border`, `border-2`, `border-b-2` | unchanged | Tailwind 4 keeps these; default border color changed (see below). |
| `p-*`, `px-*`, `py-*`, `m-*`, `mx-*`, `my-*`, `-mx-8`, `-mt-8`, `w-*`, `h-*`, `flex*`, `justify-*`, `items-*`, `text-center`/`text-right`/`text-left`, `block`, `inline-block`, `hidden`, `relative`, `absolute`, `pointer-events-none` | unchanged | No renames between 0.6 and 4 for these. |
| `md:flex`, `md:flex-row`, `md:hidden`, `md:w-1/4`, `md:shadow-none`, `md:mb-0`, `md:items-center`, `md:border-none`, `md:flex-grow` | unchanged | Responsive prefix syntax unchanged. |
| `appearance-none` | unchanged | |
| `fill-current` | unchanged | |
| `pin-y`, `pin-r` (Tailwind 0.6 absolute-position helpers) | `inset-y-0 right-0` | Tailwind 0.6's `pin-*` utilities were removed; Tailwind 2 renamed them to `inset-*`/`top-*`/`right-*`/`bottom-*`/`left-*`, carried through to 4. |
| `list-reset` (Tailwind 0.6) | `list-none` | Renamed in Tailwind 1.x, unchanged since. |
| `truncate`/n-a | n/a | not used in this codebase, listed for completeness only if found — none found. |
| Default border color (no explicit `border-*` color class, e.g. bare `border`) | explicit `border-gray-200` or `@theme --color-border` default override | Tailwind changed the default border/ring color from gray to `currentColor` between v1 and v3, and Tailwind 4 keeps the v3 default (`currentColor`); since Cronmon's 0.6 default was `grey-light` (`#dae1e7`), every bare `border`/`border-b-2`/`border-t` that relied on the implicit default now needs an explicit `border-gray-200` (or equivalent) utility added, or a `@theme` override of `--default-border-color`, to avoid a visual regression (text-colored borders instead of light gray). |
| Ring width / `shadow-outline` (Tailwind 0.6 focus ring via `shadows.outline`) | Not used in current views (`focus:` is only applied to `border-*`/`bg-*` in this codebase) | No `ring`/`shadow-outline` utility appears in the 42 views; nothing to migrate here, called out because it's a commonly-cited v3→v4 change that does not apply to this app. |

Legacy_Class replacements (Requirement 2.6, 2.7), each chosen to reproduce current rendered output with Tailwind 4 utilities and the `.button`/`.input`/`.label` component classes already defined in `app.css`:

| Legacy class(es) | File(s) | Tailwind 4 replacement |
|---|---|---|
| `columns`, `column` | `auth/passwords/email.blade.php`, `auth/passwords/reset.blade.php` | `flex`, `flex-1` |
| `title is-2`, `title is-3`, `title is-4` | multiple | `text-2xl font-light text-gray-600` / `text-xl ...` / `text-lg ...` (match existing `.title` component class sizing already used elsewhere, e.g. `job/show.blade.php`'s `text-grey-dark text-xl font-light`) |
| `subtitle` | `job/show.blade.php`, `profile/show.blade.php` | `text-gray-500 text-lg font-light` (mirrors the hand-written `.title` style already in `cronmon.css`) |
| `control`, `p.control` | `*/partials/form.blade.php` (job, team, template) | `mb-2` wrapper div (purely a spacing wrapper in Bulma; no visual payload beyond margin) |
| `button is-primary is-outlined` | create/edit forms | `.button` (already defined, identical outlined-button look) |
| `button-danger`/`is-danger` combinations, `notification is-danger is-outlined` | `partials/errors.blade.php` | `bg-red-50 border border-red-500 text-red-600 rounded p-4` |
| `is-pulled-right` | `job/index.blade.php`, `auth/login.blade.php` | `ml-auto` (flex) or `text-right` (block context, matches existing usage pattern elsewhere in the same files) |
| `is-unstyled` | `partials/errors.blade.php`, `job/show.blade.php` | `list-none` |
| `is-active` | `job/index.blade.php` (tab state) | superseded entirely: tab active-state is now driven by `Job_Tabs`'s Livewire state, not a static Bulma class (see Job_Tabs design). |
| `is-right` | `job/index.blade.php` | `flex justify-end` on the parent `<ul>` wrapper, or dropped (superseded by Job_Tabs markup). |
| `icon`, `icon is-small` | `partials/navbar.blade.php`, `job/partials/status.blade.php`, `user/index.blade.php` | `inline-block w-4 h-4` wrapper (Bulma's `icon` was a sizing-only wrapper) |
| `form-group`, `form-control`, `control-label`, `has-error`, `help-block`, `col-md-*`, `col-md-offset-*`, `panel`, `panel-default`, `panel-heading`, `panel-body`, `btn`, `btn-primary`, `form-horizontal`, `row` | `auth/register.blade.php` | Rebuilt with Tailwind 4 utilities mirroring `auth/login.blade.php`'s already-migrated layout (`flex items-center justify-center`, `shadow p-8 bg-white w-1/2`, `.label`, `.input`, `.button`) so the register page matches the login page's current Tailwind look instead of its stray Bootstrap 3 look — the two pages visually diverge today only because register was never migrated past Bootstrap 3 in the original 0.6 rollout. |

### Bell animation (Requirement 6)

`resources/css/app.css` gets a dedicated block, kept to the required ≤60 lines by only including the two keyframes actually used (`flip`, `tada`) instead of vendoring all of animate.css's ~60 animations:

```css
@keyframes flip {
  from { transform: perspective(400px) rotate3d(0, 1, 0, -360deg); }
  40%  { transform: perspective(400px) translate3d(0, 0, 150px) rotate3d(0, 1, 0, -190deg); }
  50%  { transform: perspective(400px) translate3d(0, 0, 150px) rotate3d(0, 1, 0, -170deg); }
  80%  { transform: perspective(400px) scale3d(.95, .95, .95); }
  to   { transform: perspective(400px); }
}

@keyframes tada {
  from          { transform: scale3d(1, 1, 1); }
  10%, 20%      { transform: scale3d(.9, .9, .9) rotate3d(0, 0, 1, -3deg); }
  30%, 50%, 70%, 90% { transform: scale3d(1.1, 1.1, 1.1) rotate3d(0, 0, 1, 3deg); }
  40%, 60%, 80% { transform: scale3d(1.1, 1.1, 1.1) rotate3d(0, 0, 1, -3deg); }
  to            { transform: scale3d(1, 1, 1); }
}

.animated { animation-duration: 1s; animation-fill-mode: both; }
.animated.infinite { animation-iteration-count: infinite; }
.flip { animation-name: flip; }
.tada { animation-name: tada; }
```

`job/partials/status.blade.php` keeps `class="fa fa-bell animated infinite flip"` unchanged — only the CSS source of those class definitions moves, the Blade markup doesn't change. `layouts/app.blade.php` no longer links `animate.css`.

### Font Awesome (Requirement 7)

Font Awesome Free is bundled from npm, not loaded from a CDN. The latest major of `@fortawesome/fontawesome-free` on npm is 7 (7.3.1 verified when this spec was written); `npm install -D @fortawesome/fontawesome-free@latest` pins whatever is current at implementation time.

`resources/css/app.css` imports only the styles Cronmon needs, so that only the solid and regular font files are emitted (not brands):

```css
@import "tailwindcss";
@import "@fortawesome/fontawesome-free/css/fontawesome.css";
@import "@fortawesome/fontawesome-free/css/solid.css";
@import "@fortawesome/fontawesome-free/css/regular.css";
```

Those stylesheets reference `../webfonts/fa-*.woff2` with relative `url()`. Vite resolves those URLs, hashes the font files into `public/build/assets/`, and rewrites the CSS, so the fonts are emitted by `npm run build` and listed in `public/build/manifest.json`. The implementer confirms the exact file names in the installed package (`node_modules/@fortawesome/fontawesome-free/css`) and, if FA 7's file layout differs, imports the equivalent style files.

Class mapping, from a grep of every `fa`/`fa-` usage in `resources/` (`animated`, `infinite`, `flip`, `tada`, `aria-hidden` and `title` attributes stay unchanged):

| File | FA4 classes today | Current Font Awesome classes | Icon |
|---|---|---|---|
| `job/partials/status.blade.php` (silenced AWOL) | `fa fa-bell-o` | `fa-regular fa-bell` | outline bell |
| `job/partials/status.blade.php` (alerting AWOL) | `fa fa-bell animated infinite flip` | `fa-solid fa-bell animated infinite flip` | solid bell |
| `job/partials/status.blade.php` (OK) | `fa fa-check` | `fa-solid fa-check` | check |
| `job/show.blade.php` (silenced AWOL) | `fa fa-bell-o animated infinite tada` | `fa-regular fa-bell animated infinite tada` | outline bell |
| `job/show.blade.php` (alerting AWOL) | `fa fa-bell animated infinite tada` | `fa-solid fa-bell animated infinite tada` | solid bell |
| `partials/navbar.blade.php` (account silenced) | `fa fa-bell-o` | `fa-regular fa-bell` | outline bell |
| `user/index.blade.php` (user silenced) | `fa fa-bell-o` | `fa-regular fa-bell` | outline bell |

General rule used for the table: FA4 `fa fa-X` becomes `fa-solid fa-X`, and FA4 `fa fa-X-o` becomes `fa-regular fa-X`. The implementer re-runs `grep -rnE "\bfa\b|fa-" resources/` after the change to confirm that no FA4 class names remain and that every `fa-*` name exists in FA 7 Free (the regular style must contain `bell`).

The job table rows (`JobList`) keep their inline heroicon SVGs, so they are unaffected by this mapping.

Icon CSS check (Requirement 7.7): `tests/Feature/BuildAssetsTest.php` reads `public/build/manifest.json`, finds the CSS entry, and asserts that the built CSS contains the rules `.fa-solid`, `.fa-regular`, `.fa-bell` and `.fa-check` and an `@font-face` rule, and that the manifest lists at least one `.woff2` file for each of the solid and regular styles. The test is skipped with an explanatory message when `public/build/manifest.json` does not exist, so PHP-only jobs without Node still pass. Jobs that run `npm run build` first, and the `ci` Docker image, run it for real. A second test greps the Views and fails if an FA4 class (`fa fa-` or `-o` suffix) is found.

Font loading failure (Requirement 7.8) needs no code: the icons are `<i>` elements with no text content, so a missing font file leaves empty elements and the rest of the page is unaffected.

## Components and Interfaces

### Job_List Livewire component

Replaces `JobList.vue`. `app/Http/Livewire/JobList.php`:

```php
namespace App\Http\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class JobList extends Component
{
    #[Locked] public string $source;        // all | mine | team-jobs | user | team
    #[Locked] public ?int $subjectId = null; // user id or team id for 'user' / 'team'
    public string $filter = '';

    public function mount(string $source, ?int $subjectId = null): void
    {
        $this->source = $source;
        $this->subjectId = $subjectId;
        $this->baseJobs(); // authorizes, aborts 403/404 when not allowed
    }

    /** Jobs the authenticated user may see for this source, before filtering. */
    protected function baseJobs(): Collection { /* switch on $this->source */ }

    #[Computed]
    public function jobs(): Collection
    {
        return $this->baseJobs()
            ->filter(fn ($job) => str_contains($job->name, $this->filter))
            ->values();
    }

    public function render() { return view('livewire.job-list', ['admin' => $this->source === 'all']); }
}
```

Source resolution, which reproduces what each page passed to `<job-list>` before:

| Source | Job set | Authorization |
|---|---|---|
| `all` | `Cronjob::orderBy('name')->with('user', 'team')->get()` (as `CronjobController::index`) | `auth()->user()->is_admin`, otherwise `abort(403)` (same test as `AdminOnly`) |
| `mine` | `auth()->user()->getAvailableJobs()` | authenticated user only |
| `team-jobs` | `auth()->user()->getTeamJobs()` | authenticated user only |
| `user` | `User::findOrFail($subjectId)->getAvailableJobs()` | the same gate that `user/show` and `profile/show` pages already apply; the implementer reads `UserController`, `ProfileController` and `routes/web.php` and reuses it |
| `team` | `Team::findOrFail($subjectId)->jobs` | the same gate that `team/show` already applies |

`baseJobs()` re-checks authorization on every request, because Livewire re-hydrates components on each update, and `#[Locked]` stops the browser from changing `source` or `subjectId`.

Filter semantics match `JobList.vue`: `job.name.includes(filter)` is a case-sensitive substring test on the job `name` only, and an empty filter matches everything. `str_contains($job->name, $this->filter)` has the same behaviour (including for the empty string).

`resources/views/livewire/job-list.blade.php` is the Blade port of the `JobList.vue` template with the same markup and the same inline SVG status icons. It has the filter input `<input wire:model.live.debounce.300ms="filter" placeholder="Filter..." type="text" ...>`, the header row, and a `@foreach ($this->jobs as $job)` loop with `wire:key="job-{{ $job->id }}"`. Columns `Owner` and `Team` render only when `$admin` is true, and the `URI` column only when it is false, as in the Vue template. Each cell takes the same values as the serialized fields the Vue component read (`show_url`, `is_awol`, `is_silenced`, `name`, `schedule`, `last_run`, `last_run_diff`, `user_url`, `username`, `teamname`, `uri`). The implementer reads how `Cronjob` produces those fields for `@json` today and renders the same values.

Mount points:

- `job/admin/index.blade.php`: `@livewire('job-list', ['source' => 'all'])`. `CronjobController::index` no longer needs to load the jobs for the view, but the route and its `AdminOnly` middleware are unchanged.
- `job/partials/index.blade.php` is included from four pages with an explicit `$jobs` argument today. Each include is changed to pass a source instead: `job/index.blade.php` uses `mine` and `team-jobs`, `user/show.blade.php` and `profile/show.blade.php` use `user` with the user id, and `team/show.blade.php` uses `team` with the team id. The partial itself is reduced to the `@livewire('job-list', ...)` call.

### Job_Tabs Livewire component

Replaces `JobTabs.vue`. It owns only the active tab; each tab renders a `JobList`.

`app/Http/Livewire/JobTabs.php`:

```php
namespace App\Http\Livewire;

use Livewire\Component;

class JobTabs extends Component
{
    public string $activeTab = 'user';

    public function selectTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['user', 'team'], true) ? $tab : 'user';
    }

    public function render()
    {
        return view('livewire.job-tabs');
    }
}
```

`resources/views/livewire/job-tabs.blade.php`: the two tab headers ("Your jobs" with `id="yourjobs"`, "Team jobs" with `id="teamjobs"` and the `teamjobstab` list item, as in `JobTabs.vue`), each with `wire:click.prevent="selectTab(...)"`, and the active-tab border classes chosen from `$activeTab`. Below, `@if ($activeTab === 'user') @livewire('job-list', ['source' => 'mine'], key('jobs-user')) @else @livewire('job-list', ['source' => 'team-jobs'], key('jobs-team')) @endif`.

`home.blade.php` switches from `<job-tabs :userjobs=... :teamjobs=...>` to `@livewire('job-tabs')`. The full job collections are no longer serialized into the page HTML.

**Status refresh (Requirement 4.6)**: the Vue components did not poll (status is server-rendered once per page load). No `wire:poll` is added. If live polling is wanted, it is a separate feature.

**Authorization (Requirement 4.4)**: `JobList` takes no job or user data from the browser (see the locked properties and the authorization table above).

### Api_Key_Toggle Livewire component

`app/Http/Livewire/ApiKeyToggle.php`:

```php
namespace App\Http\Livewire;

use Livewire\Component;

class ApiKeyToggle extends Component
{
    public bool $visible = false;

    public function toggle(): void
    {
        $this->visible = ! $this->visible;
    }

    public function render()
    {
        return view('livewire.api-key-toggle', [
            'apiKey' => auth()->user()->api_key,
        ]);
    }
}
```

`resources/views/livewire/api-key-toggle.blade.php`:

```blade
<div>
    @if ($visible)
        <span>{{ $apiKey }}</span>
    @endif
    <button type="button" wire:click="toggle" class="button text-base">
        {{ $visible ? 'Hide' : 'Show' }}
    </button>
</div>
```

`resources/views/user/partials/profile.blade.php` switches from `<api-key-toggle apikey="{{ $user->api_key }}">` to `@livewire('api-key-toggle')`. The component reads `auth()->user()->api_key` itself rather than accepting it as a prop, which both matches the `JobTabs` pattern above and makes Requirement 5.4 ("only the authenticated user's own key") structurally guaranteed rather than dependent on the caller passing the right value — `user/partials/profile.blade.php` is only ever rendered for `Auth::user()` itself (confirmed: no admin "view as" mode renders this partial for another user's profile; `user/show.blade.php`, the admin view-other-user page, doesn't include this partial).

## Data Models

No database schema changes. No new Eloquent models. `Job_Tabs`, `Job_List` and `Api_Key_Toggle` are presentation-only components over existing `Cronjob`/`User`/`Team` models; `JobList`'s computed `jobs` property returns the same `Illuminate\Support\Collection` of `Cronjob` instances that `getAvailableJobs()`/`getTeamJobs()`/`Team::jobs` and the admin query already produce today.

## Error Handling

- **Font Awesome font file fails to load**: the `<i>` elements stay empty and the page remains usable. No code is needed. Fonts are served from the app's own `public/build/assets`, so there is no third-party dependency.
- **Unauthorized or unknown source**: `JobList` aborts with 403 (not admin, or not allowed to see that user/team) or 404 (unknown user/team id), the same outcomes the pages gave before. An unknown `source` value throws an `InvalidArgumentException` (a programming error, not user input, because `source` is locked).
- **Livewire component exceptions** (e.g. `auth()->user()` null in an edge case): all components are only ever rendered behind the `auth` middleware group (confirmed in `routes/web.php` — `home`, `template.index` and the profile routes are inside `Route::group(['middleware' => 'auth'], ...)`), so `auth()->user()` is never null when these components render; no additional null handling is added beyond what Laravel's auth middleware already guarantees.
- **Empty job lists and filters with no match**: the `@foreach` renders the table header with no rows, matching `JobList.vue`'s existing behaviour for an empty `jobs` prop (no empty-state message existed before; none is added now, to avoid a visible change).
- **Asset build failures in CI**: `npm ci && npm run build` runs as a separate CI step before `vendor/bin/phpunit` in pipelines that render Blade views with `@vite` without `withoutVite()`; a failed build fails the pipeline before PHP tests run, matching the "Quality_Gates" definition (Test_Suite pass is itself gated on a successful build in those pipelines). PHP-only CI steps (PHPStan, `composer validate`) never invoke Vite and are unaffected either way.

## Testing Strategy

### Vite-in-tests policy

`tests/TestCase.php` calls `$this->withoutVite();` in `setUp()` (Laravel's built-in helper, registers a no-op Vite container binding) for all HTTP feature tests that render a Blade view containing `@vite(...)`. This means:
- No PHP-only CI job needs Node.js installed or an asset build step to pass the Test_Suite (Requirement 3.7).
- CI jobs that *do* build assets (to catch Vite/Tailwind config breakage itself) run `npm ci && npm run build` once, as a smoke check independent of PHPUnit, not as a prerequisite for every test run.

### BrowserKit → Feature/Livewire test mapping

All 26 tests in `UiTest.php` and 5 in `BrowserKitTeamTest.php` are ported. None are dropped — inspection found every one still exercises UI/flows that exist unchanged after migration (job CRUD, user CRUD, team membership, silence/API-key/profile edit, login variants, admin authorization checks). BrowserKit's fluent `visit()->click()->type()->press()->see()` DSL is replaced with Laravel's HTTP test methods (`get()`/`post()`/`assertSee()`/`assertStatus()`) since the app has no client-side routing — every "click" in the old tests just followed a server-rendered `<a href>` or submitted a form, both directly reachable as a `post()`/`get()` call.

| BrowserKit test | New test file | New test name | Approach |
|---|---|---|---|
| `test_a_user_can_see_their_jobs` | `tests/Feature/JobTest.php` | `test_a_user_can_see_their_jobs` | `get(route('job.index'))->assertSee(...)` |
| `test_a_user_can_create_a_valid_job` | `JobTest.php` | same | `post(route('job.store'), [...])->assertRedirect(...)`, then assert DB row |
| `test_a_user_can_edit_an_existing_job` | `JobTest.php` | same | `post(route('job.update', $job), [...])` + assertions |
| `test_an_admin_can_add_a_new_user` | `tests/Feature/UserTest.php` | `test_an_admin_can_add_a_new_user` | `actingAs($admin)->post(route('user.store'), [...])`, `Notification::fake()` kept |
| `test_a_user_can_view_a_job` | `JobTest.php` | same | `get(route('job.show', $job))->assertSee(...)` |
| `test_a_user_can_delete_a_job` | `JobTest.php` | same | `post(route('job.destroy', $job))` |
| `test_admin_can_see_all_jobs` | `JobTest.php` | same | `actingAs($admin)->get(route('job.index'))` (admin-only route) |
| `test_an_admin_can_delete_another_user` | `UserTest.php` | same | `post(route('user.destroy', $user))` |
| `test_a_user_can_edit_their_account` | `tests/Feature/ProfileTest.php` | same | `post(route('profile.update'), [...])` |
| `test_a_user_can_silence_their_account` | `ProfileTest.php` | same | `post(route('profile.update'), ['is_silenced' => true])` + assertSee |
| `test_a_user_can_generate_an_api_key` | `ProfileTest.php` | same | `post(route('profile.update'), ['new_api_key' => true])` + assert `api_key` changed |
| `test_a_user_can_login_with_email_or_password` | `tests/Feature/AuthTest.php` | same | `post('/login', ['login' => $username, ...])` and again with `$email` |
| `test_user_cannot_create_two_jobs_with_the_same_name` | `JobTest.php` | same | `assertSessionHasErrors` or `assertSee('already been taken')` |
| `test_different_users_can_create_jobs_with_the_same_name_as_another_user` | `JobTest.php` | same | as-is |
| `test_user_can_regenerate_a_uuid` | `JobTest.php` | same | `post(route('job.update', $job), ['regenerate_uuid' => true])` |
| `test_an_admin_can_change_job_owner` | `JobTest.php` | same | admin `post(route('job.update', $job), ['user_id' => $other->id])` |
| `test_an_admin_can_generate_a_password_reset_for_a_user` | `UserTest.php` | same | `Notification::fake()` kept |
| `test_a_job_which_is_set_to_log_runs_shows_its_ping_history` | `JobTest.php` | same | `get(route('job.show', $job))->assertSee($ping->created_at->format(...))` |
| `test_a_regular_user_cannot_view_or_edit_another_users_job` | `JobTest.php` | same | `assertForbidden()` (maps from `seeStatusCode(403)`) |
| `test_a_regular_user_cannot_access_admin_routes` | `JobTest.php` | same | `assertStatus(302)` (unchanged behaviour) |
| `test_a_user_can_add_notes_to_a_cronjob` | `JobTest.php` | same | `post(route('job.update', $job), ['notes' => ...])` |
| `test_a_user_can_associate_a_job_with_a_team` | `tests/Feature/TeamTest.php` | same | `post(route('job.update', $job), ['team_id' => $team->id])` |
| `test_a_user_can_edit_a_job_which_is_allocated_to_one_of_their_teams` | `TeamTest.php` | same | as-is |
| `test_a_user_can_add_and_remove_members_to_a_team` | `TeamTest.php` | same | `post(route('teammember.update', $team), ['remove' => [...], 'add' => ...])` |
| `test_a_user_cant_alter_a_team_they_are_not_on` | `TeamTest.php` | same | `assertForbidden()` |
| `test_an_admin_can_view_all_teams` | `TeamTest.php` | same | `get(route('team.index'))->assertSee(...)` |

`tests/Unit/TeamTest.php` and `tests/Unit/CronjobTest.php` already exist and are untouched (they don't touch BrowserKit).

New `Livewire::test` coverage (Requirement 8.9), in addition to the Feature tests above:

- `tests/Feature/JobTabsTest.php` — mounts `JobTabs`, asserts tab switching (see Correctness Properties).
- `tests/Feature/JobListTest.php` — mounts `JobList` for each source. Example tests: the admin page (`source=all`) lists every job; setting `filter` to a substring of one job name leaves only matching jobs; an empty filter lists all; the filter is case-sensitive and matches on `name` only (a filter equal to a job's schedule or owner name matches nothing); a non-admin mounting `source=all` gets 403; a user cannot see another user's jobs via `source=user` unless the existing page gate allows it; changing the locked `source` from the client is rejected. A feature test also GETs `route('job.admin.index')` (the admin all-jobs route; the implementer uses the real route name) as admin and asserts the filter input (`wire:model.live.debounce`) and `assertSeeLivewire('job-list')` are present.
- `tests/Feature/BuildAssetsTest.php` — the icon CSS build check described under "Font Awesome".
- `tests/Feature/ApiKeyToggleTest.php` — mounts `ApiKeyToggle`, asserts visibility toggling and per-user isolation.

`tests/ApiTest.php` changes its `extends` from `Tests\BrowserKitTest` to `Tests\TestCase` (Requirement 9.1); its three tests use only `get()`/`assertOk()`-style assertions already compatible with the standard `TestCase`, so no test body changes.

### Removal list

- `webpack.mix.js`, `tailwind.js`.
- `resources/js/app.js`'s Vue bootstrap code (file itself is kept, emptied — see above); `resources/js/components/{JobTabs,JobList,ApiKeyToggle}.vue`.
- `resources/css/cronmon.css`, `resources/css/animate.css` (content migrated into `resources/css/app.css`).
- `public/js/app.js`, `public/css/cronmon.css`, `public/css/animate.css`, `public/mix-manifest.json` (git-removed; `public/build` added to `.gitignore` instead).
- `tests/BrowserKit/` (both files), `tests/BrowserKitTest.php`, `laravel/browser-kit-testing` from `composer.json`.
- `tests/Browser/`, `tests/DuskTestCase.php`, `laravel/dusk` from `composer.json`, the `DuskServiceProvider` registration in `app/Providers/AppServiceProvider.php` (lines ~47-50), `.env.dusk.local`.
- `laravel-mix`, `laravel-mix-purgecss`, `vue`, `vue-template-compiler`, `cross-env`, `glob-all`, `tailwindcss@^0.6.1` from `package.json` devDependencies/dependencies (Tailwind CSS 4 replaces the 0.6 entry).
- `phpunit.xml`'s `<exclude>./tests/BrowserKit</exclude>`, `<exclude>./tests/Browser</exclude>`, `<exclude>./tests/BrowserKitTest.php</exclude>` lines (nothing left to exclude).

## Docker and CI Changes

### Dockerfile

`frontend` stage moves from `node:10` to the current Node.js LTS (`node:22-alpine` at design time; pin whatever is Active LTS when this is implemented, via `.nvmrc`/the Dockerfile `ARG`, so the choice doesn't silently go stale):

```dockerfile
### Build JS/css assets
FROM node:22-alpine AS frontend
WORKDIR /home/node
COPY package*.json vite.config.js /home/node/
COPY resources/js /home/node/resources/js
COPY resources/css /home/node/resources/css
COPY resources/views /home/node/resources/views
RUN npm ci && npm run build
```

(`resources/views` is copied in because Tailwind 4's content scan — via `@source`/automatic detection — needs the Blade files present at build time to generate the right utility classes; Tailwind 0.6's PurgeCSS step needed the same, confirmed by the old `COPY resources/js* resources/css*` pattern already present, extended to include `views`.)

The `prod` stage copies `public/build` instead of `public/js`/`public/css`/`mix-manifest.json`:

```dockerfile
COPY --from=frontend /home/node/public/build /var/www/html/public/build
```

No `ln -s /home/node/public /public` workaround is needed (that was a Mix-specific `mix.version()` bug workaround); Vite's manifest-based asset resolution doesn't have this issue.

### CI pipelines

All four pipelines (Bitbucket, GitHub Actions, GitLab, Travis) add an asset-build step using the pinned Node LTS, run once per job, before PHPUnit, **except** where `withoutVite()` coverage makes it unnecessary. Since `tests/TestCase.php` calls `withoutVite()` globally, **no PHP-only CI job strictly needs the Node step to pass PHPUnit** — the asset build is kept in CI anyway, as a required step, purely to catch Tailwind/Vite config regressions themselves (Requirement 3.6 is satisfied literally: any pipeline job that would render a `@vite` view without `withoutVite()` must build first; since none does, after this migration every pipeline still runs the build as a quality gate on the pipeline itself, not as a test dependency). Pipelines that do build also run `tests/Feature/BuildAssetsTest.php` against the real build output, and one step runs `npm audit --audit-level=high`.

Example addition (Bitbucket `test-php85`/`test-php86` shared script, GitHub Actions `build-and-test`/`php86` jobs, GitLab `test`/`test:php86` jobs, Travis `before_script`), inserted before the PHPUnit invocation:

```
- curl -fsSL https://deb.nodesource.com/setup_22.x | bash -   # or equivalent for the image's package manager
- apt-get install -y nodejs
- npm ci
- npm run build
```

PHPStan-only jobs (Bitbucket `phpstan` step, GitLab `phpstan` job) are untouched — they never render views or need built assets.

## Staged Commit Plan

Each commit leaves `vendor/bin/phpunit -c phpunit.xml` and `vendor/bin/phpunit -c phpunit.github.xml` green on PHP 8.5 and 8.6 (Requirement 12.3). PHPStan passes at the final commit at least.

The work is done on `feature/frontend-tailwind4-livewire`, created from `refactor/replace-guzzler` (833980a), or from `origin/master` if that pull request has been merged by then.

Order. The Livewire replacement comes first, while the old Mix build is still in place, so that no throwaway Vue-on-Vite wiring is needed. The views that the Livewire stage adds use the old Tailwind 0.6 class names and are migrated mechanically in the next stage.

1. **Livewire component replacement**: add `JobList`, `JobTabs` and `ApiKeyToggle` components and views, swap the mount points (`home.blade.php`, `job/admin/index.blade.php`, `job/partials/index.blade.php` and its four includers, `user/partials/profile.blade.php`), delete the three `.vue` files and the Vue registration in `app.js`, and add `JobTabsTest`, `JobListTest` and `ApiKeyToggleTest`. Mix still builds (the `vue` package is removed with Mix in stage 2).
2. **Vite + Tailwind 4 migration**: add `vite.config.js` and `resources/css/app.css`, migrate all Blade classes per the mapping tables (including the stage 1 views), switch the layout to `@vite`, remove `webpack.mix.js`, `tailwind.js`, the old CSS and the committed `public/css`, `public/js` and `mix-manifest.json`, update `package.json` and `.gitignore`, and add `withoutVite()` to `tests/TestCase.php` so tests that render the layout need no build.
3. **Animation and icon changes**: move the `flip`/`tada` keyframes into `app.css`, remove the `animate.css` link, bundle Font Awesome from npm, update the icon classes, add `BuildAssetsTest`, and add the documentation note.
4. **Test rewrite**: add `tests/Feature/{JobTest,UserTest,ProfileTest,AuthTest,TeamTest}.php` per the mapping table.
5. **BrowserKit and Dusk removal**: delete `tests/BrowserKit/`, `tests/BrowserKitTest.php`, `tests/Browser/`, `tests/DuskTestCase.php`, `.env.dusk.local`; remove `laravel/browser-kit-testing` and `laravel/dusk` from `composer.json`; remove the `DuskServiceProvider` registration; change `ApiTest`'s parent class; clean up the `phpunit.xml` exclusions.
6. **CI and Dockerfile updates**: new `frontend` stage on current Node LTS with `npm ci && npm run build`, copy `public/build` into the image, and add the build, `BuildAssetsTest` and `npm audit` steps to all four CI configs.

Between stages 2 and 6 the Dockerfile still calls the removed Mix build, so no Docker image is built until stage 6. The Docker verification (build `ci` and `prod`, run PHPUnit in the `ci` image, check `public/build/manifest.json` in the `prod` image) runs after stage 6.

The old BrowserKit and Dusk suites target the previous Bulma UI and are already excluded in `phpunit.xml`, so they do not affect any stage.

## Correctness Properties

*A property is a characteristic or behavior that should hold true across all valid executions of a system — essentially, a formal statement about what the system should do. Properties serve as the bridge between human-readable specifications and machine-verifiable correctness guarantees.*

### Property 1: Tab selection shows only the selected tab's jobs

For any authenticated user, any set of that user's own jobs, and any set of that user's team jobs, selecting the "Your jobs" tab on `Job_Tabs` SHALL render exactly the user's own jobs and none of the team jobs, and selecting the "Team jobs" tab SHALL render exactly the team jobs and none of the user's own jobs.

**Validates: Requirements 4.3, 4.5**

### Property 2: Job_List only ever displays jobs the authenticated user is authorized to view

For any authenticated user, any source, any filter string, and any collection of `Cronjob` records (some owned by that user, some owned by members of the user's teams, some owned by unrelated users), the jobs rendered by `Job_List` SHALL be a subset of the jobs the existing page authorization allows that user to see for that source. In particular, `source=mine` shows only the user's own jobs, `source=team-jobs` shows only jobs of the user's teams, and `source=all` is refused for non-admins.

**Validates: Requirements 4.4, 13.5**

### Property 3: API key visibility follows toggle-count parity

For any authenticated user with any API key value, and any number of times `n` the `Api_Key_Toggle` component's toggle action is invoked starting from mount, the API key value SHALL be rendered visibly if and only if `n` is odd; in particular, before any toggle (`n = 0`) the key SHALL NOT be rendered visibly.

**Validates: Requirements 5.1, 5.2, 5.3**

### Property 4: API key isolation between users

For any two distinct authenticated users with distinct API key values, rendering one user's `Api_Key_Toggle` component (in either visibility state) SHALL never include the other user's API key value in its output.

**Validates: Requirements 5.4**

### Property 5: Job filter returns exactly the jobs whose name contains the filter text

For any set of jobs the authenticated user may see and any filter string `f`, `Job_List` SHALL render exactly the jobs whose `name` contains `f` as a case-sensitive substring, in the original order, and SHALL render every job when `f` is empty.

**Validates: Requirements 13.3, 13.4**

### Testing strategy for these properties

- **Property tests** (hand-rolled random data generation over user, team and job fixtures with a fixed number of iterations, or a PBT library if the project already has one; at least 100 iterations each): Property 1 uses `Livewire::test(JobTabs::class)`, Properties 2 and 5 use `Livewire::test(JobList::class, [...])` with random filter strings, and Properties 3 and 4 use `Livewire::test(ApiKeyToggle::class)`. Property 3 generates a random toggle count `n` and a random API key string. All property tests are optional tasks, because they go beyond the rewritten BrowserKit flows.
- **Example tests** (required, not optional): the `JobListTest` cases listed above (including the admin filter), `JobTabsTest`'s fixed-fixture case (one user job, one team job, initial tab is "Your jobs" and shows only the user job), and `ApiKeyToggleTest`'s show/hide example. These cover Requirements 4.1 to 4.5, 5.1 to 5.4 and 13.1 to 13.5 with concrete scenarios.
- **Tag format**: `Feature: frontend-tailwind4-livewire, Property 1: Tab selection shows only the selected tab's jobs` (and similarly for Properties 2-5), attached to each property test.

## Risks

- **Visual regression risk is the primary risk of this migration.** The Tailwind 0.6→4 color/spacing/border mapping in this document is derived from reading `tailwind.js`'s literal values and reproducing them as Tailwind 4 `@theme` tokens, and the Bulma/Bootstrap replacements are derived from visually equivalent utility combinations, not from an automated pixel-diff. **A manual side-by-side visual check against the current production/staging UI is required** before merging, covering at minimum: `home` (job tabs, both tabs, empty and populated), `job/show`, `job/create`/`edit` forms, `auth/login`, `auth/register` (Bootstrap→Tailwind rebuild, highest-risk page), `profile/show`/`edit` (API key toggle), `team/show`, `template/index` (existing Livewire component, should be unaffected but confirms Livewire 4 styling parity), and the AWOL bell animation on a job with an active alert.
- **Default border color change**: bare `border`/`border-b-2` utilities with no explicit color may render differently (`currentColor` vs. the old implicit light gray) unless each is given an explicit `border-gray-*` class or a `@theme` override is added; flagged explicitly in the mapping table, needs verification during the visual check above.
- **Font Awesome 7 file layout and class names**: the class mapping assumes that FA 7 Free ships `fontawesome.css`, `solid.css` and `regular.css` with `fa-solid`/`fa-regular` and a free regular `bell`. The icon CSS build check and the FA4-class grep test catch a wrong assumption at build time, not in the browser.
- **Server-side filter latency**: the filter now makes a request per debounced keystroke (300 ms), where the Vue filter was instant. The admin list loads all jobs on each request, which is acceptable for Cronmon's data size and matches what the page loaded before.
- **CI timing**: adding `npm ci && npm run build` to four CI systems increases pipeline duration; since `withoutVite()` means this isn't required for PHPUnit to pass, a future optimization could run the asset build as a separate, parallel CI job rather than a prerequisite step — left as a follow-up, not required for Requirement 3.6 which only requires the build to run before tests in jobs that don't use `withoutVite()` (none, after this migration, strictly require it, but the build is kept as its own gate per Quality_Gates).
