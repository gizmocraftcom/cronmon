# Visual check (task 11.2)

Captured from `php artisan serve` on http://127.0.0.1:38090 against the seeded SQLite DB from task 11.1
(`/tmp/cronmon-visual`). The DB was re-seeded just before capture, so AWOL states match the seed description.

- `html/` holds the server-rendered HTML fetched with curl and a cookie jar, logged in as the user named in the file name.
  Asset URLs are absolute (`http://127.0.0.1:38090/build/...`), so the HTML only renders styled while that server runs.
- `screenshots/` holds Firefox headless PNGs (1400x1200, top of page only) of the files in `html/`, loaded via `file://`.
  Firefox ignored injected session cookies, so screenshots are taken from the saved HTML instead of live authenticated pages.
  They are static: the bell animation on AWOL jobs, hover states and Livewire interactivity are not visible. Open
  the pages in a browser while logged in to check those.
- `*-team-jobs-tab`, `*-filter-report` and `*-api-key-shown` are composites. The real Livewire update endpoint
  (`/livewire-9e86c7ec/update`) was called with the action (selectTab / filter update / toggle), and its returned
  component HTML (kept as `*.fragment.html`) was spliced into the initial page. For the filter page the input's
  `value="report"` was also set in the copy so the box shows the term.

Seed data: alice owns report-mailer (team, AWOL alerting), legacy-sync (AWOL, silenced) and heartbeat (logging, 5 pings, OK).
admin owns nightly-backup (team "Ops team", OK). alice has a demo API key set for the profile pages.

| File (html/ and screenshots/) | Page | User | What to look at |
|---|---|---|---|
| login | /login | guest | Form inputs, orange "Log in" button, forgot-password link |
| register | /register | guest | Register page rebuilt from Bootstrap to Tailwind: card, labels, inputs, button |
| alice-home | / (Your jobs tab) | alice | Tabs and active underline, filter box, Font Awesome icons (heart for OK, bell/bullhorn for AWOL), bell animation on AWOL rows (live only), "Add job" button |
| alice-home-team-jobs-tab | / (Team jobs tab, composite) | alice | Active tab switched to "Team jobs", team job list |
| admin-home | / | admin | Same as alice-home for admin, admin nav links |
| admin-all-jobs | /admin/job | admin | All-jobs table, filter box, icons per state |
| admin-all-jobs-filter-report | /admin/job, filter "report" (composite) | admin | Filter box with text, list reduced to matching job |
| alice-job-show-awol-alerting | /job/2 report-mailer | alice | AWOL alerting status, bell icon and animation (live only), buttons |
| alice-job-show-awol-silenced | /job/3 legacy-sync | alice | "Awol - silenced" status and its icon |
| alice-job-show-ok-logging | /job/4 heartbeat | alice | OK status, ping log table |
| alice-job-create | /job/create | alice | Form layout, inputs, selects, checkboxes, buttons |
| alice-job-edit | /job/4/edit | alice | Same form pre-filled, delete button |
| alice-profile-api-key-hidden | /profile | alice | API key hidden with "Show" button, teams and jobs lists |
| alice-profile-api-key-shown | /profile, after Show (composite) | alice | API key visible with "Hide" button |
| alice-profile-edit | /profile/edit | alice | Profile form, "Generate a new API key?" checkbox |
| admin-user-index | /admin/users | admin | Users table, buttons |
| admin-team-show | /team/1 Ops team | admin | Team details, members, team jobs list |
| admin-team-index | /admin/team | admin | Teams table |
| alice-template-index | /template | alice | Template list (Livewire), buttons |
| admin-template-index | /template | admin | Template list as admin |

Helper scripts used (outside the repo): `/tmp/cronmon-visual/capture.sh` (re-seed + curl), `lw.py` (Livewire
actions), `compose.py` (composites + screenshots), `serve.sh` (server with the visual env).
