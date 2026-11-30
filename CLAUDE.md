# Kirjuri

A web app for tracking digital forensic examination requests (cases), their devices and media.
PHP 8.1+, Twig 3 templates, Bootstrap 3.4, jQuery 3.7, Font Awesome 4.6, TinyMCE 7, MariaDB or MySQL.
Labs often run it on networks without internet access, so the app loads nothing from outside:
no web fonts, no CDNs.

## Layout

- `*.php` at the root are the pages; `submit.php` dispatches form posts to `actions/*.php`.
- `lib/` holds all shared functions and every SQL query. `lib/migrations.php` has the versioned
  schema changes, applied automatically. `include_functions.php` bootstraps each page.
- `views/*.twig` are the templates. `views/base.twig` has the layout, the sidebar and the shared
  scripts, including the `data-validate` required-field check. `views/device_fields.twig` holds the
  fields shared by the add device and add media dialogs.
- `views/css/kirjuri.css` is the theme, loaded after Bootstrap. Colours, radii and shadows are CSS
  variables on `:root`.
- `conf/lang_*.JSON` are the five languages (EN, DE, ES, FI, PT_BR). `conf/settings.conf` has the
  default settings.
- `bin/kirjuri` is the command line tool (doctor, migrate, user management, logs, the audit log, cache).
- `tests/Unit` and `tests/Integration` hold the PHPUnit tests. `tests/browser` holds the
  Playwright tests.

## Checks

Run all of these before every push. CI runs them on PHP 8.1 and 8.4 against MariaDB 10.11 and
MySQL 8.0, plus the Docker image and the browser tests.

    cd tests
    composer install
    KIRJURI_TEST_DB_HOST=127.0.0.1 KIRJURI_TEST_DB_USER=root KIRJURI_TEST_DB_PASSWORD=... vendor/bin/phpunit
    vendor/bin/phpstan analyse --memory-limit=1G     # level 5, must be clean

In Claude Code on the web, `.claude/hooks/session-start.sh` does the setup when a session starts:
it installs and starts MariaDB, sets the three `KIRJURI_TEST_DB_*` variables, and installs the
packages in `tests/` and `tests/browser`. If the container restarts mid-session and MariaDB is down,
run the hook again.

The integration tests install a throwaway copy of the app into a new database and serve it with
`php -S`. The database user needs to be able to create and drop databases.

For UI changes, also run the browser tests against a test installation. They add cases and
devices, so never point them at a real one. See `tests/browser/README.md`:

    docker compose up -d
    cd tests/browser && npm ci && npx playwright test

## Conventions

The tests in `tests/Unit/SourceTest.php` enforce most of these.

- SQL only in `lib/`.
- CSRF and case tokens go in POST bodies, never in URLs.
- `|raw` only on trusted values. User-written HTML goes through `|purify`. Values inside inline
  `<script>` need `|e('js')`.
- Redirect back to a page with `kirjuri_redirect_back()`.
- A change to a case, a device, a user or the settings is saved with its audit log entry in one transaction:
  `kirjuri_audited()` in `lib/logging.php`, which refuses the change when the entry can not be written. Everything one
  request changes goes in one closure (a user edit with its two-factor reset and the examiner rename), never in two
  calls; the closure returns null when nothing changed, and then nothing is recorded. Work outside the database (ending
  sessions, writing case log files) comes after the call. For a change outside the database (a file), `kirjuri_audit()`
  writes the entry first. `submit.php` catches `KirjuriAuditException`; a page it does not dispatch (`upload.php`,
  `import_krf.php`) calls `kirjuri_audit_refused()` itself, and `api.php` answers 500. Fields named for a password are
  left out of entries; a request holding a code or a secret is never recorded (pass what to record instead), and
  neither is an address holding one (`api.php` takes its key out of `REQUEST_URI` first). What the server adds to a
  recorded request goes in with `array_replace($_POST, ...)`, never `$_POST + ...`, so a form can not choose it.
  Entries are written only by `lib/audit.php`; see `docs/audit-log-design.md`.
- Every `lang.*` key a template or PHP file uses must exist in all five language files, with keys
  kept in sorted order. Each file keeps its own encoding: DE uses CRLF line endings and `\u`
  escapes, ES and FI use `\u` escapes, EN and PT_BR are raw UTF-8. Custom language files get
  missing strings from English at load time; the language editor sees the raw file.
  `php tests/tools/add_lang_strings.php strings.json` adds new strings to all five files that way,
  from a JSON object of language code to `{key: text}`.
- Strings written without a native speaker go to translators on the review page in `docs/ROADMAP.md`
  (Translations). `php tests/tools/translation_review.php page.html` builds it from the language files;
  add a new string to a group in that file (settings and `two_factor_*` strings are collected by
  name), then publish the page to the same artifact URL, which keeps the answers already given.
- Every `<label for>` points at an `id` in the same template. When a partial is included more than
  once, prefix its ids so they stay unique.
- Passwords need at least 8 characters.
- Every bug fix gets a test that fails on the old code, and every change gets a line in `CHANGELOG.md`.

## Design

- Use the CSS variables in `kirjuri.css` (`--k-primary`, `--k-danger`, `--k-border` and so on)
  instead of hard-coded colours or inline `style=` colours.
- Dark mode follows the operating system. Every colour variable gets a dark value in the
  `prefers-color-scheme: dark` block. The accents (`--k-primary` and so on) are fills with white text
  on them; coloured text uses the `-text` variants (`--k-primary-text`), which dark mode lightens.
  Printouts and the case report (`<html class="paper">`) stay light.
- Charts take series colours from `--k-chart-1` to `--k-chart-8` in that order, never cycled, and
  name their series in a legend or labels. Counts per category are labelled bars in one colour, not
  pie charts.
- Pages must not scroll sideways at 390px wide. Wide tables scroll inside their own box. The
  browser tests check this.
- Forms: labels go above the fields in a `.field-grid` of `.field` elements. Required fields get
  `required` and a `<span class="req">*</span>`, and the form gets `data-validate novalidate`.
- Keep text in the language files, not in templates, including `aria-label` and `confirm()` text.

## Roadmap

`docs/ROADMAP.md` says where development stands, what is still open (translations, an outside
review), the testing stage plan, the security assessment and go-live checklist, and the plans for
native installs and installers on Windows and macOS. Read it before planning new work, and update it when an item moves.

## Git and pull requests

- Before merging a PR, wait for every CI check and read every review comment. Codex reviews pull
  requests in this repository. Fix real findings (with a test), reply on each thread, then merge
  with a merge commit.
- After a PR merges, start new work from a fresh `origin/master`.

## Working with the owner

- At the start of every session, and whenever you suggest the next piece of work, say which effort
  level to set for it:
  - **Medium** for routine work: merging a green PR, checking CI, applying translators' answers, small
    text or CHANGELOG edits.
  - **High** (the default) for most features and bug fixes, which touch PHP, templates, the five
    language files and the tests together.
  - **xhigh** for work where a mistake is costly or hard to spot: security work (two-factor sign-in,
    the audit log), the installers, and large refactors such as splitting `edit_request.twig`.
  - Not **low**: even small changes here usually need a test and edits in several language files.
- Write to the owner in plain paragraphs, without jargon, and give the reason for a recommendation.
