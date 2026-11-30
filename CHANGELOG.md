CHANGELOG
------------

Unreleased

* Kirjuri now runs on PHP 8.1 and newer (tested on PHP 8.4 with MariaDB 10.11). It no longer runs on PHP 7.
* Added a test suite in tests/ (PHPUnit unit tests and HTTP integration tests against a real database), run by GitHub Actions. See the README.
* Added bin/kirjuri, a command line tool: doctor (environment and configuration checks), migrate, user management and password resets, error and event log viewers, audit log decryption and cache clearing. See the README.
* Added browser tests in tests/browser/ (Playwright, desktop and phone widths): logging in, adding a request with and without its required fields, adding a device, changing its status and editing it, the case tabs and phone menu, and every main page for JavaScript errors and sideways scrolling. They run in GitHub Actions against the Docker setup. See tests/browser/README.md.
* Added CLAUDE.md: the layout, checks and conventions for contributors and coding assistants.
* Claude Code on the web sessions set up their own test environment (.claude/hooks/session-start.sh): MariaDB, the test database settings, and the PHP and browser test packages, fetched from git where the network refuses GitHub's downloads.
* Added docs/ROADMAP.md: where development stands, the open items, the testing stage plan, a security assessment with a go-live checklist, and the plans for installing Kirjuri on Windows and macOS without Docker.
* Database changes are now versioned migrations (lib/migrations.php), applied automatically after an upgrade. Rerunning install.php is no longer needed. New indexes speed up case, device, attachment and message lookups.
* Errors are logged to logs/error.log with a stack trace and a request ID, which is shown on the error page and sent in the X-Request-Id header. Database errors are no longer shown to visitors. PHP's own error display is switched off, so a fatal error no longer prints its message and file path above the error page (display_errors is on without a php.ini, as in the Docker image), and the page is sent with status 500.
* Restructured the code: shared functions moved from include_functions.php into lib/, and submit.php's actions into actions/. PHPStan (level 5) runs in CI.
* New look: a dark sidebar with grouped navigation, cards for panels and device lists, clearer tables and forms, visible keyboard focus and one colour palette for buttons, labels and case statuses (views/css/kirjuri.css). Text uses the operating system's own font at 15px, so nothing is loaded from the internet. The tiled background image is gone.
* Dark mode: Kirjuri follows the operating system's light or dark setting, including the text editor, the statistics charts, the tools calendar and the case timeline. Printouts and the case report stay light. The faint grey used for dashes and zero counts is a little darker, so it can be read on every background.
* The theme is one stylesheet: the old dashboard.css and the unused grey background image are gone. The colours that templates set inline (status icons, check marks, message bodies, the tools calendar, the case timeline, the device memo) are now classes in kirjuri.css built on its colour variables, and the timeline and audit pages load the theme too.
* The language editor uses the card and field layout, with a box to find a string by its name, its English text or its current value. When the file is not the English one, each field shows the English text under it, missing strings have their own card, and the save button stays in view. Labels now lead to their fields.
* Statistics: the four pie charts at the top are gone. Case status, classification and unit are lists of labelled bars with their counts, longest first, and the share of requests with phones is a meter; classification had eleven slices in random pale colours that could not be told apart. The line, bar and radar charts take a fixed colour palette from kirjuri.css, checked for colour-blind readers and with its own dark mode values, name their series in the page language (some were in Finnish) and draw straight lines between months. The statistics chart colours setting is gone: saved values are ignored.
* Settings, user management, tools and messages use the same cards and labelled fields as the add request form. Settings are a grid with Yes/No choices and a save bar that stays in view; tools get a labelled reservation form; messages are cards, and an opened message no longer sits inside another table row. Texts that were only in English (the backup button, Yes/No, a user's sessions, the message subject placeholder) are in the language files. Reservations on the tools calendar get pale colours with dark text; they had white text on mid-tone colours that were hard to read.
* The tools calendar could show no reservations and raise a JavaScript error: FullCalendar 3.1 builds its events with self-closing <div/> tags, which jQuery 3.5 and later no longer expands. FullCalendar is now 3.10.5, which fixes this, with moment.js 2.30.1. The unused copies of jQuery, jQuery UI and its theme that came with FullCalendar are gone.
* The tools calendar shows short month names for August to December too; it showed the full names. Language strings inside the calendar, statistics chart and case timeline scripts are escaped for JavaScript, so an apostrophe or an ampersand in a custom language no longer shows as &#039; or &amp;.
* Statistics: the monthly tables and charts counted requests and devices added on 1 to 3 March in February too, and those added on the 1st of May, July, October and December in the month before as well: every month was taken to end on its 31st.
* User management: after Clear in the add user dialog, Save waits for your password again; it stayed enabled with the password field empty.
* Front page: devices found by a search follow their case through the "assigned to me" and stalled filters; those filters left them out.
* Settings: the language list selects only the current language (a custom PT was selected along with PT_BR), and a Yes/No setting saved as neither 0 nor 1 shows as No, as Kirjuri reads it, instead of with no choice made, which dropped it on the next save.
* Messages: Copy to new keeps the recipient of the copied message.
* Editing a request's details no longer moves its start date to today: the report's "examination started" date changed with every correction. The date is set when the request goes from new to open. A finished request also stays finished when its details are saved from a page opened before it was finished.
* Front page: the examiner columns no longer hold an empty link when there is no examiner, and a click on an examiner's name searches for the whole name, also when it has an ampersand or a hash sign.
* Messages: a note to yourself can be replied to; the reply was refused for having no recipient.
* Statistics: a media type without any media hid the device type of the same name instead of its own row.
* The message after adding a device is in the page language; it was always "Changes saved." in English.
* Pages name their language (`<html lang>`), so screen readers use the right voice. Dialog titles, examiner lists and the two note editors of a device have ids of their own; several were used twice on a page, so labels and dialog titles pointed at the wrong element. Icon-only links (the case log, the statistics years) have names, and decorative images are marked as such.
* The event log page (log.php) has the Kirjuri layout and a link from the settings page, shows the newest 2,000 lines, and scrolls long lines inside its box; it was a bare page wider than the screen. The case report's heading and the case log table fit a phone screen.
* Kirjuri has a browser tab icon. Opening case_report.php without a case no longer logs a PHP warning, and the tools page no longer logs a deprecation warning for each tool without reservations (seen where PHP reports deprecations, as in the Docker image).
* The integration tests report every PHP error level, deprecations included, as the Docker image does. The fatal error test declares a function twice instead of running out of memory, which crashed PHP 8.1's built-in server on GitHub's runners. The session start hook sets the test database password on a new server: it took a refused login for a working one. The browser tests can use a Chromium other than Playwright's own (KIRJURI_CHROMIUM).
* Added tests/tools/add_lang_strings.php, which adds new strings to the five language files at their sorted places, keeping each file's line endings and escapes, and refuses a key a file already has.
* Added tests/tools/translation_review.php, which builds the translation review page from the language files: the strings written without a native speaker, grouped by where they appear, with their text in each language. The settings and two-factor strings are collected by name, so new ones reach the page without editing the tool.
* The help page is a short user guide in each language (adding a request, devices and media, statuses, the report, searching, access levels, messages) instead of the developer README, which opened with a 2021 notice that the project is not developed. The licences moved to their own page, which reads each library's licence file and lists every bundled component with its version; jQuery, Chart.js and Font Awesome gained licence files. The Finnish language file's newest keys are back in sorted order.
* Search covers every year, not only the year on screen, and lists the years its results come from; a found device counts in its request's year. A word also finds longer words that start with it ("phone" finds "phones"), while a phrase in quotes stays exact. How the search reads words is explained under the box in each language, replacing an English-only tooltip. The API's search is unchanged.
* Saving a request's details needs the case access token, like the other case actions; it checked the session token only, so the details could be saved without opening the case.
* Devices keep their request's status: saving the request's details (assigning an examiner opens it) changed the request alone, and devices added to an open request or moved to another kept the status they had. The CSV export and KRF files carry it. A migration brings existing devices in step.
* Statistics for a year without requests show the page with a note instead of sending you to the front page with an error. The year arrows lead to the nearest years that have requests, and an arrow with nowhere to go is hidden.
* Tool reservations: a reservation that has already ended is refused, and the form's default times move to tomorrow once today's have passed. Reservations store the username, so renaming a user keeps their reservations, shown under their new name, and they can still drop them; a migration adds the username to existing reservations whose name matches exactly one user.
* Search leaves out cases the user may not open, and their devices, and does not count them. It listed them by case name and file number, so a search for a suspect, or for a word in a case's notes, told someone outside the case's access group whether the case held it; with word beginnings it could be read a prefix at a time. In the year list such cases show their number, status, examiners and dates but no longer their name (or, for a case without a name, its suspect), file number, investigator or urgency justification, and nothing in the row links into the case. Sorting the list by one of those columns puts them last.
* Devices of a removed request are no longer found by the front page search or the API's find: removing a request marks the request itself, and the search checked each found device on its own.
* Front page: changing a device's status or location, or attaching or detaching it, counts as work on its request, so a request worked on only through its devices is no longer marked stalled.
* Detaching a device needs the case access token, like attaching it and the other case actions.
* Search shows at most 500 rows and says so when there were more; it covers every year, and a short word finds many.
* The event log page and `bin/kirjuri log` read only the end of the log file; they read all of it, which on an old installation could run out of memory.
* Statistics: the monthly device counts and data sizes go by the month each device was added, so the months add up to the year's total; devices were counted in the month of their request, so one added later went to the wrong month or year. A year with requests but no devices shows its months as 0, where its cells were empty and its charts had no data. A device type with a bracket, a slash or a quote in a custom language no longer breaks the script that hides empty rows.
* User management: a username with a dot or an @ (j.smith, an e-mail address) shows whether the user is online; its status never loaded.
* The device page has the layout of the other forms: a summary card with the device's status and location, then its details, report notes and private notes in cards, with one save bar that stays in view. The edit form was opened inside a table cell and closed after the table, with save buttons above and below the notes. On phones the save bar shows Return and Print sticker as icons, so it fits on one row. The device menu has a name for screen readers, and is left out when the request has one device.
* The request details dialog uses the add request form's layout, labels above fields, and marks and checks the same required fields before saving. Two of its labels led to the offence field, and its warning for a confiscation over four months old never showed: the setting was compared with " 1 ".
* A device's status and location menus say whether they saved ("Changes saved.", or "Not saved" with a hint to reload), and a status change updates the device's progress bars, the request's progress and its close button at once. The request's progress needed "Reload page" before, and the close button for a request whose last device was done only showed after a reload. The menus no longer save through hidden frames, and progress_bar_static.php is gone.
* Leaving the device page, a request's report or private notes, or the add request form with changes that were not saved asks first; the text was lost without a word. Saving, clearing the form and the self-saving status menus do not ask. On the device page, Enter in the last field now sends the form through the same checks as the save button.
* A new request asks for its examiners in a card under its title, with Start investigation, instead of a dialog that opened over the page every time until an examiner was assigned. The card saves only the examiners; the dialog saved the whole request from copies of its fields taken when the page was opened, so a correction made meanwhile was written over.
* Two-factor sign-in with an authenticator app (TOTP). Each user turns it on under Two-factor sign-in in the menu, from a QR code that Kirjuri draws itself (nothing is fetched from the internet) or a key to type in. After the password, signing in then asks for the six-digit code: codes from 30 seconds either side are accepted, and each works once. Ten one-time recovery codes, stored hashed, sign in when the phone is lost. A wrong code counts as a failed sign-in in the login throttle, and after 30 wrong codes in a row codes from the app are refused until an administrator resets two-factor sign-in or runs `bin/kirjuri user:unlock` (recovery codes still work); the next sign-in says how many wrong codes were entered. The two_factor_required setting makes it required for administrators or for everyone, who then set it up at their next sign-in; the anonymous sign-in and API keys are not affected. LDAP accounts get the code step too. Administrators see who uses it on the users page and can reset it there, and `bin/kirjuri user:two-factor-reset <username>` resets it from a shell. Setting up, codes used, wrong codes, blocks and resets go to the event log and the audit log, never with a code or a secret. Secrets are encrypted with AES-256-GCM under conf/two_factor_key.php, which has to be backed up with the database. Migration 009 adds the tables. New dependency: bacon/bacon-qr-code 3.1 (BSD-2-Clause, with dasprid/enum), which needs PHP's iconv extension; `bin/kirjuri doctor` checks for it and for the key file, and shows the server time the codes depend on.
* With a user open for editing on the user management page, the add user dialog shared its field ids with the edit form: its labels moved the focus into the edit form, and its Save button was enabled without the admin's password (the page's check only reached the edit form). The dialog and the form now have their own fields and each checks its own password.
* Front page: the status filters are a row of chips above the list (all, new, open, assigned to me, stalled, ready), each with the number of cases it holds; they replace the colour legend and the filter links under the table. Assigned to me and stalled are new filters. A stalled case (open, with no update for the stalled_case setting's time) says so in its row, with the date of its last update, where it had a small moon icon. On wide screens the list's header stays in view while the page scrolls.
* The front page's list header was one cell short when an icon column was hidden (the notes column is hidden by default), so the header did not reach across the table. A hidden icon column now leaves out its cells too.
* The front page marks each case's status with a coloured stripe and explains the colours in a legend above the list. The login page is a centred sign-in form.
* On phones the sidebar folds into a Menu button, and wide tables scroll inside their own box instead of making the whole page scroll sideways.
* Case page: a header with the case number, status, urgency and access chips and the examination progress; the request details as a two-column card with the dates beside them; the actions grouped (edit, print, export) with the next status step as the main button; attachments, device progress and notes as cards. Device cards drop the repeated table header and heavy shadow, use normal dropdowns for status and location, and stack into one column on phones.
* Forms: the add request form is split into sections (case, investigation, evidence and request, urgency) with labels above the fields and a save bar that stays in view. The add device and add media dialogs share one set of labelled fields in a grid, and the device page's edit form uses the same layout. Required fields are checked before sending: the missing ones are marked with a message and the first one gets focus, where before the save button stayed disabled without saying why, and only woke up when you left a field.
* Several form labels pointed at the wrong field or at none (head of investigation, unit, passwords and the mobile devices checkbox on the add request form, and labels on the settings, users, tools, language editor and auditor pages), so clicking them or using a screen reader went to the wrong place. The add media dialog had two value attributes on the owner and item number fields, so the host device's item number was never filled in. Device fields had made-up input types, and the remove device confirmation was always in English.
* A custom or older language file (one saved with the language editor, or an .conf file) printed every string added in a later release as blank. Missing strings now come from English; the language editor still lists them as missing.
* The front page footer left open cases assigned to you out of its "open" count. Sorting a column in descending order showed Finnish words or database column names ("Rikosnimike", "case_name") in the header. Typing in the search box raised a JavaScript error on every key press.
* Security fixes:
* - import_krf.php required no login and built SQL from unchecked keys in the uploaded file. It now requires a login and a CSRF token, and every key is validated before anything is written.
* - A KRF import checked device and attachment rows against the columns of both tables together, so a device row with an attachment column passed the check and the import failed after creating the case. Each row is now checked against its own table.
* - A KRF import stored each attachment with the SHA-256 hash and size the file stated, so an edited export showed altered content under the original hash. A file whose attachments do not match their hash and size is now refused before anything is imported.
* - print_sticker.php, request.php and progress_bar_static.php showed case data without a login.
* - Adding a case, changing device status/location and message actions now check the logged in user.
* - LDAP: an empty password is refused (it caused an unauthenticated bind), and the username is escaped in the search filter.
* - Password hashes are no longer stored in every session's user list, and API keys are compared in constant time.
* - The API respects case access groups and can no longer move items between cases or change access groups. Its listings look up every access group with one query rather than one per case and device.
* - The API's update skipped id, parent_id and case_owner only in lower case. MySQL column names ignore case, so PARENT_ID moved a device into another case and Case_Owner changed a case's access group. Column names are now lower-cased first.
* - The API ignored IP allow and deny lists: a key worked from any address. The account's and the global lists now apply as they do to web sessions.
* - The API ignored the account's access level: with an API key a view-only account could change cases, and an add-only account could read every case. Each operation now needs the level its web page does.
* - Attachment uploads check the CSRF and case tokens and the case access group.
* - Failed logins are throttled per username (10 failures in 15 minutes). The old block file was deleted in the same request and did nothing.
* - The throttle counted each spelling of a username separately, while the database compares usernames without regard to accents, so "ádmin" and "admín" logged in as admin with 10 fresh attempts each. Failures now count against the account.
* - Each failed login now expires 15 minutes after it happened. Before, a successful login from an address moved the address's last failure time forward, so its older failures never expired while people kept logging in. Throttle files with nothing counted are deleted from time to time and when the cache is cleared; before, one was kept for every username and address ever tried.
* - Clearing the cache on the settings page deleted the failed login counts, giving an attacker fresh attempts; `bin/kirjuri cache:clear` kept them. Both now share one function that keeps them.
* - Logins sent at the same time got past the throttle: the count was checked before the password and written after it, without a lock, so parallel attempts were all checked and overwrote each other's counts. Each attempt is now counted under a lock before the password is checked, and given back when it succeeds.
* - Failed logins are also limited per IP address: 50 in 15 minutes, whichever usernames were tried, so that trying a few passwords on each of many accounts is limited too. A successful login does not reset the count. `php bin/kirjuri user:unlock --ip <address>` clears it. The limit is the login_max_failures_per_ip setting; set it to 0 behind a reverse proxy, where every user has the proxy's address and one person's failures would lock out everyone. A blank or non-numeric value means the default of 50, not 0.
* - Session cookies are HttpOnly and SameSite=Lax, and the session ID is regenerated at login.
* - Admin session handling, the backup, settings and audit viewer no longer accept path or shell metacharacters.
* - conf/, logs/ and cache/ include .htaccess files denying direct web access on Apache.
* - Attachments that old versions stored as files in attachments/<case UID>/ were linked from the case page and served by the web server to anyone with the link, with no login or access group check. They are now downloaded through get_file.php with the same checks as other attachments, with the file name encoded in the link so that names with ' or ; still work, and attachments/ has a deny-all .htaccess (add it to the nginx rule in the README on other servers).
* - Notes stored through the API or a KRF import could hold scripts that ran for everyone who opened the case. Notes, messages and the message of the day are now purified as they are printed, which also covers rows already in the database.
* - user_status.php (the online indicator on the users page) took a folder path from the URL and deleted files older than three days in it. Loading it as an administrator, for example through an image in a message or case note, could delete conf/mysql_credentials.php and reopen the installer. It now only accepts existing usernames.
* - user_status.php also trusted the access level kept in the PHP session, which outlives an ended Kirjuri session, so an administrator removed or logged out could keep using it. It now needs a live session.
* - upload_IMEI.php, which replaces the IMEI list, did not check the CSRF token.
* - The global IP allow and deny lists in conf/access_list.php did nothing for accounts without lists of their own, which is the default: their stored empty entry came first and switched both checks off.
* - An IP allow or deny list entry ending in a slash ("10.0.0.1/") was accepted and matched every address, and an empty first entry switched the allow list off. Entries are now validated in one place, and ip_in_range() refuses an empty netmask.
* - Changes to an account (access level, inactive flag, IP lists) took effect only at its next login, so a demoted or deactivated user kept their access until they logged out. Open sessions now follow the account on every request, and end when it is removed, made inactive or its IP lists exclude the address.
* - Sessions now end after the session_idle_timeout setting (default 60 minutes) with no Kirjuri page open. Before, a session lasted until its file was removed.
* - Changing a password, by the user, by an administrator or with `bin/kirjuri user:password`, left the account's other sessions logged in, so whoever knew the old password stayed in. A password change now ends all of the account's sessions.
* - The CSV export let case values starting with =, +, - or @ run as formulas when opened in a spreadsheet. They are now prefixed with an apostrophe.
* - Error redirects (bad CSRF or case token, insufficient access, invalid HTML) went to whatever Referer header the request carried, so a link from another site could bounce users back to it. They now only return to pages of the same site.
* - A local login for an unknown username skipped the password hash check and answered faster, revealing which accounts exist. Password hashes made with older or weaker settings are now upgraded at login (PHP 8.4 raised the default bcrypt cost), except for accounts with API access, whose API key is derived from the hash.
* - The users page created an account whose name differed from an existing one only by accents or letter case ("ádmin"), although the database treats both as one name; editing it then rewrote the other account too. Such names are refused, as on the command line, and accounts are updated by ID.
* - Passwords set from the web (new accounts, password changes, the installer's admin password) must be at least 8 characters, as on the command line. New accounts could be created without a password.
* - Pages send X-Frame-Options, a frame-ancestors policy, X-Content-Type-Options and Referrer-Policy, so other sites can not frame Kirjuri for clickjacking.
* - Every submitted form was kept in the session to refill it after an error, so session files held the plaintext password of each login, failed login, password change and account created by an administrator. Password fields are no longer kept.
* Bug fixes:
* - The CSV export turned apostrophes into double quotes, dropped backslashes and replaced semicolons with commas. It now writes values unchanged with proper CSV quoting, and sends a text/csv content type instead of an invalid one.
* - Messages could be sent to usernames that did not exist; an account created later with that name received them.
* - A tool reservation comment containing a line break broke the tools calendar for every user, as values in page scripts were HTML-escaped but not JavaScript-escaped. The calendar, statistics and timeline scripts now escape them for JavaScript, and a test parses the pages' inline scripts.
* - A single IP address without a netmask in an account's allow or deny list logged a PHP warning, and an invalid deny list entry showed an undefined message.
* - The mobile examiner column header on the front page was blank in one sort order, and the case report and statistics used an undefined "device" string. A unit test now checks that every language string in use exists in every language file.
* - The front page crashed with "Invalid parameter number" on current PHP/MySQL versions.
* - Installer: on PHP 8.1+ an existing database aborted the install halfway and left a credentials file behind, which blocked rerunning it. The credentials file is now written last, so an install that fails while creating the tables or the admin account can be run again.
* - PHP 8.1 returns integer columns as ints, which broke every access level check (admins were not treated as admins and add-only users saw the case list).
* - api.php crashed after every add/update (undefined logline()) and used a two digit year for its date range.
* - Deleting a user never protected the built-in accounts, and reported success when nothing was deleted.
* - Uploading an empty attachment crashed with a division by zero, and upload errors were not reported.
* - The login form's auth type check was never evaluated because of a misplaced parenthesis.
* - The message subject prefill always showed "1".
* - The case timeline page loaded jQuery from a path that does not exist.
* - log.php could not redirect unauthenticated users, and the language editor was open to all access levels.
* - delete_directory() followed symbolic links and deleted their targets' contents.
* - Logging in without a User-Agent header, editing a user without ticking every flag and force logging out without a Referer header logged PHP warnings.
* - Twig deprecation notices from index.twig were shown to users as error messages.
* - Tool reservations with missing dates were saved, as the empty-field check tested strings that always contained a space.
* - Importing a KRF file when no cases existed yet that year raised a PHP deprecation shown to the user.
* - upload.php passed its 16MB limit to file_get_contents() as the include path flag. The max_attachment_size check before it is what enforces the limit.
* - Saving a language file in the language editor added empty flag1 to flag4 entries to it.
* - A failed database backup (for example mysqldump denied access) downloaded as an empty or partial .sql file and was logged as a successful backup. The dump now goes to a temporary file first; a failure is reported on the settings page with mysqldump's error, and only a completed dump is downloaded, with a valid content type.
* - The settings page showed any setting whose value was 0 or 1 as Yes/No buttons, so a number such as session_idle_timeout or login_max_failures_per_ip, once set to 0, could not be set to another number again. Yes/No buttons now follow the setting's default.
* - Removed demo PHP scripts bundled with the vis and FullCalendar libraries, which could be requested without logging in.
* - Two cases created at the same moment could get the same case number. Case creation (web form, API and KRF import) now shares one locked function.
* - The front page recounted and rewrote every case's device count on every view. Counts are now kept up to date where devices change; a migration corrects existing counts once.
* - Moving a device to another case from its memo did not check access to the target case, or that the target was a case at all, and left both device counts wrong.
* - A medium moved to another case on its own kept pointing at its host in the old case, so the new case did not list it. It is now detached when moved.
* - A new device could name a device of another case, restricted ones included, as its host. Its memo then showed that device, and that device's memo listed the new one. Hosts must now be in the same case, and memos leave out hosts and media of other cases, which also covers rows stored that way before.
* - A KRF import kept host UIDs that were not in the file, linking devices to whatever device has that UID here, and remapped hosts one UID at a time, so a file from another installation could attach media to the wrong device or to itself. Hosts are now remapped in one step and unknown ones dropped.
* - Imported cases showed 0 devices until the front page was opened.
* - The device form lost its input after a validation error.
* - A user's "modified at" note used the month where the minutes belong.
* - Front page search results listed the type, make, model, identifier and owner of matching devices in cases the user may not open. Those devices are now left out.
* - The front page showed the crime and suspect of cases restricted to users whose names contain the viewer's name (bob saw cases restricted to bobby).
* - verify_case_ownership() checked the access group of the row it was given, so a device UID was checked against the device's empty group instead of its case's.
* - The case page never showed its warning about other requests with the same case file number.
* - The statistics page ran one query per case per unit; it now uses a few grouped queries. Units still match as the database compares them, ignoring letter case and trailing spaces.
* - A case with no status (an old row, or a KRF file that left it empty) made the statistics page log a PHP warning.
* - The sender of a message could archive or delete the recipient's copy, and the recipient the sender's.
* - Session files stored the language strings and every user's record: about 26 KB each, now about 450 bytes. After a fatal error they still did, as the error page ended the request before the cleanup ran.
* - Saving an emoji or another character outside the Basic Multilingual Plane (common in text pasted from phones) failed with an error page, as MySQL's "utf8" holds only three bytes a character. Tables and the connection now use utf8mb4, converted by a migration.
* - Passwords typed in web forms went through the HTML purifier, which stored "&" as "&amp;" and changed or removed < and >. Such passwords did not match the same password set by the installer or bin/kirjuri, and failed against LDAP. Passwords are now used as typed; hashes stored the old way still match and are replaced at the next login (except for accounts with API access, whose key derives from the hash).
* - The case page, timeline, CSV and KRF exports and attachment uploads cut the case UID to five digits. Cases and devices share UIDs, so once they passed 99999 these pages opened, exported or attached files to the wrong case, or to none.
* Attachment download links no longer carry the CSRF and case tokens in the URL; a download changes nothing, and the login and case access checks protect it. A unit test keeps tokens out of template URLs.
* The report template editor can only save templates Kirjuri ships; any other name wrote conf/<name>.local, settings.local included.
* Actions that change data are sent as POST, with no CSRF or case token in the URL, and logout needs the token. The logged in user's password hash is no longer kept in the session.
* The API's add operation returns the new case's UID and case number.
* Settings added in a new release get their default value when conf/settings.local predates them, as the settings file always promised.
* Removed rest_api.php, an unfinished API whose opening comment was never closed, so it never ran. api.php is the API.
* Added a Docker setup (docker compose up) that installs itself, and `php bin/kirjuri install` for installing without a browser.
* Added deny rules for .git/, tests/, docker/ and build files (composer.json, Dockerfile, docker-compose.yml), so a git checkout in the web root does not expose the repository.
* Database connections no longer allow several SQL statements in one query.
* exam_requests moved from MyISAM to InnoDB (migration 006), which gives it crash recovery and transactions. Searches now find words of three letters and common words such as "who", which MyISAM left out. Search terms are rewritten into full text syntax InnoDB accepts: an e-mail address or an IMEI written with dashes is searched as a phrase, + and - before a term and * after a word keep their meaning, and other operators (~ < > and parentheses) are ignored. The API's device search also covers device descriptions.
* All SQL moved into lib/ (a unit test keeps it there). The messages, tools, users, API, settings and installer pages, the unread counter and the bootstrap now call lib functions; the installer uses PDO and no longer needs the mysqli extension.
* Updated the following dependencies:
* - twig/twig (v2.4.6 => v3.29.0)
* - ezyang/htmlpurifier (v4.10.0 => v4.19.1)
* - picqer/php-barcode-generator (v0.2.2 => v2.4.2)
* - tinymce/tinymce (4.7.9 => 7.9.3). TinyMCE 7 is licensed under GPLv2+.
* - twbs/bootstrap (v3.3.7 => v3.4.1)
* - jQuery (3.1.1 => 3.7.1) and jQuery UI (1.12.1 => 1.13.3)
* TinyMCE stays at 7.9.3. Advisory GHSA-mf2p-h6hf-fcwm (CVE-2026-116675), a stored XSS in TinyMCE's media plugin, does not reach Kirjuri, whose editors load no TinyMCE plugins, and its 7.x fix (7.9.4) is not publicly released. A unit test fails if an editor loads the media plugin. The reasoning, and the licence question for TinyMCE 8, are under Security in docs/ROADMAP.md.
* A new install starts safe for real data: show_errors ships off, so pages no longer show PHP warnings and notices (which can include file paths) and the error page no longer shows administrators the details, and session_idle_timeout ships at 60 minutes instead of 12 hours, so a login on a shared machine ends after an hour with no Kirjuri page open. An install that has saved its settings keeps its own values; one that never has gets the new defaults.
* Spanish device statuses: "DATOS ENTEGADOS" is "DATOS ENTREGADOS", "Vacio" is "Vacío" and "copiado en servidor" starts with a capital like the others. Devices keep the status text they were saved with until their status is changed.
* Settings page: each setting has a readable name and a line of help under it, in the five languages ("Sign-out after inactivity" instead of "Session idle timeout", "Compact front page table" instead of "Index table condensed"). A setting left from an older release is still named after its key. The unused progress_bar_size setting is gone; a saved value is ignored. The two-factor requirement's label and hint follow the same names (setting_two_factor_required and setting_two_factor_required_help, formerly two_factor_required_setting and two_factor_required_hint), so a custom language file that translated the old ones shows them in English until it is updated.
* Front page: a confiscation over 4 months old got the yellow 3-month icon, because the 3-month test came first, so the red icon never showed. It shows now.
* The audit log is tamper-evident, for chain of custody. Each entry is sealed with AES-256-GCM and chained to the entry before it by that entry's SHA-256, and the database keeps an index of the entries (migration 010), so an edited, removed, reordered or added entry shows. `php bin/kirjuri audit:verify` checks the whole log and ends with a checkpoint (entry, time, fingerprint); `--since` checks the log against a checkpoint kept elsewhere. Every case report ends with the checkpoint of the moment it was made and every database backup starts with one: kept outside the server, they are what shows a log rewritten on the server itself. Each entry holds the event in words and its case as well as the request. Older entries stay as they are; the first new entry fingerprints them all, so a later change to one shows too. The audit viewer says above each entry whether it is sealed, in sequence and unchanged, and `audit:show` prints the same. `doctor` checks the audit log's key, its folder and the newest 50 entries, and `migrate` starts the chain. See docs/audit-log-design.md.
* A change is no longer saved when its audit log entry can not be written. The page says "Not saved: the change could not be recorded in the audit log. Tell an administrator." and the event log says why; until now the change was saved and its entry stamped "Audit file failure.". Two-factor sign-in stops in the same way.
* The audit log's encryption used 24 of the 64 hex characters of its key (96 bits rather than 256), because encrypt() base64-encoded the key and OpenSSL cut it to 32 characters, and its IV was 16 hex characters (64 bits); nothing authenticated an entry. New entries use all of the key through HKDF, a random 96-bit nonce and GCM's authentication. The key file is read as text instead of being run as PHP.
* A missing or replaced audit log key is recorded in the log, and `doctor` reports it, instead of a new key being made without a word.
* Removing a case or a device recorded only the action's name in the audit log, not its form. A device memo for a device of another case wrote an audit entry before it was refused.
* The audit viewer scrolled the whole page sideways on a phone; its table now scrolls in its own box.
* Case log: on screens 992 pixels and wider, the table of events was squeezed to nothing and covered by the page, so administrators could not click its AUDIT links. A grid column used as a spacer floated across the page and the table's scroll box shrank beside it. The spacer is a margin now, and the page no longer uses grid columns for its layout.
* An open request showed its "Close ready request" button while its devices were still being examined, and closing it worked: the button was hidden with the hidden attribute, which the button's own style overrode, and the server closed a request whenever asked. Hidden elements now stay hidden, and the server refuses to close a request until every device is done ("Not closed: some of the request's devices are not done yet.").
* HTTPS settings. "HTTPS address" moves pages opened over plain HTTP to Kirjuri's HTTPS address, before any session cookie is sent, and "Remember HTTPS (HSTS)" tells browsers to keep to HTTPS for 5 minutes or a year. Both are off by default and can only be turned on from the settings page opened over HTTPS, the address only when it is the one the page is open at, so a typo or a missing certificate can not lock everyone out; `bin/kirjuri doctor` reports both. API clients that use plain HTTP must move to the HTTPS address once it is set. A browser still sends the first request of a visit over plain HTTP, and whatever it carries, until HSTS is on; doctor warns about that. A session that comes over HTTPS with a cookie set over plain HTTP gets a new ID in a Secure cookie, once, so the old cookie stops travelling with plain http:// links.
* Behind a proxy that ends HTTPS in front of Kirjuri and sends `X-Forwarded-Proto: https`, the session cookie is now marked Secure; it was only when PHP itself saw HTTPS, so the cookie could be sent back over plain HTTP.
* Fixes from Codex's review of everything since #5 (#21 and #39): a task row from an older Kirjuri no longer keeps a request from being closed after its last device is done; a broad search no longer lets matches in requests the user may not open use up its 500 results, which could leave a user with fewer of their own matches or none (it now looks through at most 5,000 matches, then asks for a narrower search); settings that could not be written to conf/settings.local are no longer reported as saved, nor recorded in the audit log as saved; and editing a user while resetting their two-factor sign-in no longer saves the rest of the form when the reset can not be recorded.
* A request closed before its devices were done, which the close button allowed until it was hidden properly, could not be reopened: the reopen button showed only once every device was done, and a closed request's device menus are locked. Every closed request can now be reopened.
* The changes that wrote no audit log entry now write one, and are refused like the others when it can not be written: updates and cases added through the API (which then answers 500), KRF imports (the entry records the file's name, size and SHA-256, never its contents), removing an attachment (an entry of its own, which names the upload's entry; the case log line linked to the upload's), attaching and detaching devices (with case log lines, which they did not write either), restoring the default settings, and creating, changing and deleting user accounts and changing passwords, on the users and settings pages, with `bin/kirjuri user:create` and `user:password`, and for an LDAP account made at its first sign-in. No entry holds a password. API updates are in the case log as well as the event log now.
* An edit on the users page is one change, saved with one audit log entry or not at all: the edit, a new password, a two-factor reset and the examiner's new name in the cases, which the entry names. The reset was saved in a transaction of its own before the rest.
* A sign-in refused because its audit log entry could not be written no longer uses up its code: a recovery code was deleted, and a code from the app marked as used, before the entry was written. A right code is now used up, and a wrong one counted, only together with the entry that records it.
* Detaching a device that is not attached, removing an attachment that another request removed first, or an API update of a UID that does not exist, changes nothing and is no longer logged as done.
* The API key, which the API takes in its address, is no longer written to the event log, logs/error.log or the audit log: every one of them records the address of the request, and it is shown as key=[removed] now.

2018-03 Version 0.9.2

* A few fixes as requested and notified by the users of Kirjuri.
* Merged good work on the LDAP authentication parts from the good people of Missouri S&T
* Added a Spanish language file courtesy of QuiQue CiBeRs, thanks!
* Fixed a bug causing the statistics page to ignore the last day of the year.
* Updated the following dependencies:
* - picqer/php-barcode-generator (v0.2.1 => v0.2.2)
* - ezyang/htmlpurifier (v4.9.0 => v4.10.0)
* - symfony/polyfill-mbstring (v1.3.0 => v1.7.0)
* - twig/twig (v2.1.0 => v2.4.6)
* - tinymce/tinymce (4.5.2 => 4.7.9)

2017-09

* Fixed a few bugs
* Last release, I will no longer actively develop this project as I don't have time for it anymore. If you are interested in taking the lead in developing this project, please contact me at antti.kurittu@gmail.com.

2017-01    Version 0.9.1

* Made some tweaks to the user interface on user settings.
* Added a language file editor to easily localize Kirjuri. You can access it from settings -> lang -> click the "Lang"-title link. Language files are stored as JSON files. Older .conf files will be loaded if no .JSON file is present, but saved as JSON on first edit.
* Added a reservation calendar for the tools.
* Branched the Kirjuri git project to "develop" and "master", "develop" contains the bleeding edge changes which are still untested. These changes will be merged to master after enough testing has been done to make sure nothing breaks.
* Some bugfixes.

2017-01-22 Version 0.9.0:

* Dropped support for PHP5 - dependencies require this. Upgrade to PHP7.
* Updated dependencies: Twig v2.1.0, HTMLPurifier v4.8.0, php-barcode-generator v0.2.1., TinyMCE v4.5.2
* Greatly improved logging - Kirjuri logs events to logs/kirjuri.log and case events to case folders in the logs/-folder. Logging to database is deprecated, all logs now go to log files.
* Case timeline - A neat visualization of case events.
* Audit trail. All POST and GET requests that contain changes to requests or devices are saved locally. This enables auditing changes to requests and in some cases, restoring data to the database from previous POST requests. Audit logs are encrypted with a auto-generated key. You can change this key manually. You can access the audit logs and case timeline by clicking the green calendar icon in the case log.
* You can now export and import individual cases in the form of .krf files. These files include the examination request, all devices and all attachments. The file is a JSON object compressed with gzencode(), so importing and exporting large cases might take a while.
* LDAP authentication support, currently supports authenticating against Active Directory with the ldap_bind()-function. AD authentication creates a local account on first login. Authentication to this account is only allowed over LDAP. You can still use local accounts as usual, and disable this feature from the settings. If the feature is enabled, domain authentication is the default setting.
* A cool new background image from Subtle Patterns! https://subtlepatterns.com/
* Files are now uploaded to the database to simplify backup, to enable auditing file uploads & downloads and mitigate file inclusion vulnerabilities. If you have local files stored at the attachments/ subfolders, you can still access these, but uploading or removing local files is now deprecated. File size is limited to 16MB by database design to keep the database size reasonable, and files are compressed prior to writing to the database. Kirjuri is not designed to be used as a file storage, so this functionality is offered mainly for storing forensic reports, documents, images or other small files related to the case. Large files like drive images should be stored elsewhere.
* Started working on a RESTful API. The rest_api.php script is disabled by default, as it can only read information for now.
* Moved from incrementing release numbers to versioning.
* Renamed views/\*.html files to .twig
* A lot of small bugfixes.

2017-01-01 Release 133:

* Made the user session management a bit more sane.
* Handed the task of checking for a valid session to unreadcounter.php
* Added checking for session timestamp to determine whether session is online or not.
* Other tweaks and fixes.
* Fixed a typo in the Finnish language file that made the setting fail.

2016-12-29 Release 132:

* Made handling settings better - instead of editing a text file, fields are presented and settings file parsed from that.
* More tweaks, bugfixes and other betterments.
* Gave an input form to set the admin password on install time instead of defaulting to "admin".
* Removed adding extra examiners from settings file. Create users for this.
* Switched some glyphicons to Font Awesome icons. Gotta finish this.
* Ending an users session will force-logout after a while.

2016-12-27 release 131:

* Enhanced the request front page with a more concise layout.
* Added session information and administrator ability to terminate single sessions for users.
* Global black/whitelists for login IP addresses, configurable in conf/access_list.php.
* Tweaks, bugfixes, etc.

2016-12-25 release 130:

* Enhanced user management - force logout, delete user permanently
* Enhanced security features with per-user IP black/whitelisting. This will not restrict existing sessions but sets limits to new sessions.
* Bugfixes and performance tweaks.

2016-12-22 release 129:

* Big feature update!
* You can now set which index page columns are shown or not. The file to configure this behaviour is conf/index_columns.conf.
* Per-case, per user access control added. Users can restrict access to examination requests and users are not able to view or edit requests where they don't belong to the access group. Administrators can see and set any case access group. Access groups are independent of user privilege level.
* Case event logging; log files are now written for each case, and they are displayed on the examination request page to keep track of the investigation. Non-case related logs are written to kirjuri_case_0.log and errors to error.log. The logs are stored in kirjuri_errors.log and kirjuri_events.log when stored & cleared. All log events are also written to the database for audit purposes.
* CSRF protection enhanced, now works as per-session to enable a tabbed workflow.
* Implemented internal protections with case access tokens.
* User passwords are now stored with the standard password_hash() function, not sha256 (what was I even thinking?)
*

2016-12-18 release 128:

* Added CSRF protection to all pages, even though you shouldn't deploy Kirjuri on a network where this is an issue.
* Updated the German language file with the new language directives. Translation courtesy of Dennis Schreiber, thank you very much!
* Shuffled the message buttons around so that the tooltip doesn't cover the essential buttons.
* Added a possibility to create a device memo report template, so that you can add your own "fields" to it. Currently it has rows for imaging details. You can edit this file at conf/report_notes.template. HTML is allowed, the file is sanitized before presentation. You can copy the file to report_notes.local to preserver your local changes through updates.
* The "add-only" user now only sees the "Add a new request"-page.
* Message of the day will be shown at the login screen.

2016-12-08 release 127:

* Added a passwords field to the "new request"-page. The investigator can now add all known passwords to the request at the time of submission, and they will be displayed in the private notes section. Fixed a few minor annoyances.
* Statistics page will not load if no cases present.
* This update does not alter database structures.

2016-11-15:

* Fixed an error on newest MySQL (at least Ver 14.14 Distrib 5.7.16) where inserting a value of '' no longer populates an INT field with "0" but instead fails. Some dirty workarounds on submit.php to fix this. No need to update if your version works fine.

2016-10-11:

* Added two new data graphs to the statistics; amount of data per requesting unit and amount of devices per requesting unit.
* Small bugfixes.

2016-09-30:

* Added HTMLPurifier processing for strings presented as raw to prevent XSS.

2016-09-29:

* Upgraded the included TinyMCE from 4.2.7 to 4.4.3

2016-09-28:

* Implemented a simple internal messaging system. This update requires running ```install.php``` to create the necessary tables.

2016-09-27:

* THIS RELEASE CREATES AN ADDITIONAL DATABASE TABLE. RE-RUN ```install.php``` to auto-create the necessary tables. Back up your database before making any changes to your existing installation.
* Added support for managing your forensic tools and adding them to the case via a tool registry. The tool registry can be used to keep track of software and hardware versions in use complete with a version / update history. You can add information about used tools to a device by using the "Add a tool..."-dropdown in the device memo and saving the data. This will add a line to the examiners notes about the tools used. This information will not be printed to the report.
* Added support for using an IMEI database to automatically look up device details based on the TAC identified in the IMEI code. The database is not shared but you can request a copy from GSMA if you are eligible for one. The database format is as follows: "TAC|Marketing Name|Internal Model Name|Manufacturer|Bands|Allocation Date|Country Code|Fixed Code|Manufacturer Code|Radio Interface|Brand Name|Model Name|Operating System|NFC|Bluetooth|WLAN|Device Type". The administrator can upload an IMEI database via the settings or move it manually to ```conf/imei.txt```.

2016-09-23:

* Added support for printing and reading barcodes. Device and case stickers now have a barcode, which you can read to the "Search" box and jump straight to that device. The label printer has been tested with a Dymo LabelWriter 450. Support for barcodes has been built with https://github.com/picqer/php-barcode-generator
* Some visual changes to better handle limited screen real estate, stacked the action / status droplists on top of each other to make room for device information.
* Changed how enter behaves when filling forms from saving form to jumping to next field.
* Started working on an API. This is still very heavily a work in progress, and is at this time undocumented. I'm still including it in this update so that it can be tried out. Do not expect it to remain unchanged over future updates!
* Added a warning after three months if confiscation date is nearing +4 months (if this option is turned on, default off)
* Removed the timeout for open browser windows logging the user out.
* Added the ability to dump the database into a file for backing up from the browser. The link is under settings, available to admin accounts. Set your mysqldump binary location in the source if it doesn't work right away.
* Fixed some coding standards which jumbled a lot of the files around.
* Fixed a few minor bugs.


2016-09-14:

* Updated Twig to version 1.24.3 (https://github.com/twigphp/Twig)
* Updated Font Awesome to version 4.6.3 (http://fontawesome.io/)

2016-09-09:

* Big update!
* Implemented user management.
  * Passwords are saved as simple sha256 hashes, which should be enough for this use case and don't require dependencies
  * Users are stored in the database
* Simplified installation with an install script.
  * Run /install.php to rebuild database and add user tables
* Improved error / info message system.
* Removed clumsiness and utilized the session variable more.
* Streamlined template rendering a bit.
* Added comments to the code.
* Please notify me of any bugs you find, I've tested the new version but some might have slipped by.

2016-09-01:

* Fixed some finnish variable names. Tested Kirjuri with PHP7, seems to work fine.

2016-09-01:

* Streamlined the handling of settings - settings now take effect right away on any pageload.
* Kirjuri refuses to accept a device is type, action status and location have not been set.
* Slight tweaks here and there.
* Kirjuri triggers an error if default settings gets a new directive that is not found in the local settings in either /conf/settings.local or /etc/kirjuri/settings.local
* Added some comments to the code.

2016-08-31:

* Cleaned up submit.php and got rid of the clumsy return.php.
* Created a custom error handler that shows and/or logs errors. You can set the error level from your php.ini.
* Fixed a bunch of undefined indexes that created unnecessary notices and errors.
* Split up help.php to settings.php and help.php, so that access to settings can be limited with basic HTTP auth
* Made some small adjustments here and there.

2016-08-28:

* German translation added, thank you Dennis Schreiber for the language file!

2016-08-26:

* Added support for attaching files to examination requests. Script upload is prevented by renaming text files not ending in ```.txt```.

2016-08-25:

* Fixed page titles.
* Added removed items to CSV download.
* Fixed the statistics page counting removed items and cases.
* Slight UI enhancements.

2016-08-24:

* Changed licensing to the simpler MIT license.
* More elegant handling of mysql credentials, you can use an optional ignored file which will allow pulling/pushing changes.
* Made the device action and device location jump lists dynamic - choosing a value automatically saves it. This works in both device memo and devices overview.
* Added examiners private notes as an editable field in the device memo

2016-08-23:

* Moved the listings from settings to the language files where they belong.
* Translated some finnish named variables to english.
* Made it possible to copy ```settings.conf``` to ```settings.local``` and added it to gitignore so that pulling changes doesn't reset settings.

2016-08-22:

* Fixed the language file to use natural language variables for more readable code.
* Moved the MySQL credentials from the config file to source code.
* Cleaned up the inconsistent use of Twig brackets.
* Fixed page titles.
* Removed unused files.
* Added an icon to stalled cases (counting from latest update), stall threshold can be set from settings.
* Added possibility to download case data as a CSV file.
* Made the device listing droplists dynamic - no need to save one by one, changes effect immediately.
* Other small bugfixes.
