<?php
/* Commands for bin/kirjuri. Each command function takes the argument list and returns an exit code. */

function cli_out($line = '') {
    fwrite(STDOUT, $line . "\n");
}


function cli_err($line) {
    fwrite(STDERR, $line . "\n");
}


function cli_commands() {
    return array(
        'install' => array('cli_install', 'Install without a browser; settings from KIRJURI_DB_HOST, KIRJURI_DB_NAME, KIRJURI_DB_USER, KIRJURI_DB_PASSWORD and KIRJURI_ADMIN_PASSWORD'),
        'doctor' => array('cli_doctor', 'Check the PHP environment, folders, configuration and database'),
        'migrate' => array('cli_migrate', 'Apply pending database migrations (--status to only list them)'),
        'user:list' => array('cli_user_list', 'List user accounts'),
        'user:create' => array('cli_user_create', 'user:create <username> <name> <access 0-3> [--api]; reads the password from stdin'),
        'user:password' => array('cli_user_password', 'user:password <username>; reads the new password from stdin and unlocks the account'),
        'user:unlock' => array('cli_user_unlock', 'user:unlock <username> | --ip <address>; clear the failed login counter of an account or an IP address, and an account\'s wrong two-factor codes'),
        'user:two-factor-reset' => array('cli_user_two_factor_reset', 'user:two-factor-reset <username>; turn off two-factor sign-in for a lost phone, so the password alone signs in'),
        'cache:clear' => array('cli_cache_clear', 'Delete compiled templates and other caches (sessions are kept)'),
        'errors' => array('cli_errors', 'errors [--id <request id>] [--last <n>]; show logs/error.log'),
        'log' => array('cli_log', 'log [--last <n>] [--case <uid>]; show the event log'),
        'audit:show' => array('cli_audit_show', 'audit:show <audit file name>; decrypt and print an audit log entry'),
        'audit:verify' => array('cli_audit_verify', 'audit:verify [--since <checkpoint>]; check that no audit log entry was changed, removed or added, and print a checkpoint'),
    );
}


function cli_main($argv) {
    $command = isset($argv[1]) ? $argv[1] : 'help';
    $args = array_slice($argv, 2);
    $commands = cli_commands();
    if (!isset($commands[$command])) {
        cli_out('Usage: php bin/kirjuri <command> [arguments]');
        cli_out();
        foreach ($commands as $name => $definition) {
            cli_out(sprintf('  %-21s %s', $name, $definition[1]));
        }
        return ($command === 'help' || $command === '--help') ? 0 : 1;
    }
    try {
        return call_user_func($commands[$command][0], $args);
    } catch (RuntimeException $e) {
        // Expected problems such as a missing user or a short password. Anything else, including
        // database errors (PDOException extends RuntimeException), goes to the exception handler,
        // which logs it to logs/error.log.
        if ($e instanceof PDOException) {
            throw $e;
        }
        cli_err($e->getMessage());
        return 1;
    }
}


function cli_option($args, $name, $default = null) {
    $position = array_search($name, $args, true);
    return ($position !== false && isset($args[$position + 1])) ? $args[$position + 1] : $default;
}


function cli_positional($args) {
    // Arguments that are neither --options nor the values following them.
    $positional = array();
    for ($i = 0; $i < count($args); $i++) {
        if (substr($args[$i], 0, 2) === '--') {
            if (in_array($args[$i], array('--id', '--last', '--case', '--ip', '--since'), true)) {
                $i++;
            }
            continue;
        }
        $positional[] = $args[$i];
    }
    return $positional;
}


function cli_database() {
    global $mysql_config, $kirjuri_database;
    $mysql_config = kirjuri_mysql_config();
    if ($mysql_config === null) {
        throw new RuntimeException('Kirjuri is not installed: conf/mysql_credentials.php is missing. Open install.php in a browser first.');
    }
    $kirjuri_database = connect_database('kirjuri-database');
    return $kirjuri_database;
}


function cli_read_password() {
    // Read a password from stdin without echoing it on a terminal.
    $interactive = function_exists('posix_isatty') && posix_isatty(STDIN);
    if ($interactive) {
        fwrite(STDOUT, 'Password: ');
        shell_exec('stty -echo');
    }
    $password = rtrim((string) fgets(STDIN), "\r\n");
    if ($interactive) {
        shell_exec('stty echo');
        fwrite(STDOUT, "\n");
    }
    if (strlen($password) < KIRJURI_MIN_PASSWORD_LENGTH) {
        throw new RuntimeException('The password must be at least ' . KIRJURI_MIN_PASSWORD_LENGTH . ' characters long.');
    }
    return $password;
}


function cli_install($args) {
    // Everything comes from the environment, so passwords stay out of the shell history and process list.
    if (kirjuri_mysql_config() !== null) {
        cli_err('Kirjuri is already installed (conf/mysql_credentials.php exists). Use "migrate" to update the database.');
        return 1;
    }
    $env = function ($name, $default = null) {
        $value = getenv($name);
        if ($value === false || $value === '') {
            if ($default === null) {
                throw new RuntimeException('Set ' . $name . ' in the environment.');
            }
            return $default;
        }
        return $value;
    };
    $config = array(
        'mysql_server' => $env('KIRJURI_DB_HOST', 'localhost'),
        'mysql_username' => $env('KIRJURI_DB_USER'),
        'mysql_password' => $env('KIRJURI_DB_PASSWORD'),
        'mysql_database' => kirjuri_validate_database_name($env('KIRJURI_DB_NAME', 'kirjuri')),
    );
    $admin_password = $env('KIRJURI_ADMIN_PASSWORD');
    if (strlen($admin_password) < KIRJURI_MIN_PASSWORD_LENGTH) {
        throw new RuntimeException('KIRJURI_ADMIN_PASSWORD must be at least ' . KIRJURI_MIN_PASSWORD_LENGTH . ' characters long.');
    }

    if (kirjuri_create_database(kirjuri_connect_server($config), $config['mysql_database'])) {
        cli_out('Created database ' . $config['mysql_database'] . '.');
    }

    global $mysql_config;
    $mysql_config = $config;
    $db = connect_database('kirjuri-database');
    kirjuri_migrate($db, null, 'cli_out');
    kirjuri_write_mysql_credentials($config);
    $ids = array_keys(kirjuri_migrations());
    @file_put_contents('cache/schema_version', end($ids));
    cli_out('Created ' . kirjuri_create_default_users($db, $admin_password) . ' built-in account(s). Log in as "admin".');
    event_log_write('0', 'Admin', 'Installed from the command line.');
    return 0;
}


function cli_doctor($args) {
    $failures = 0;
    $report = function ($status, $message) use (&$failures) {
        $labels = array('ok' => '[ OK ]', 'warn' => '[WARN]', 'fail' => '[FAIL]');
        if ($status === 'fail') {
            $failures++;
        }
        cli_out($labels[$status] . ' ' . $message);
    };

    $report(version_compare(PHP_VERSION, '8.1.0') >= 0 ? 'ok' : 'fail', 'PHP ' . PHP_VERSION . ' (8.1 or newer required)');
    foreach (array('pdo_mysql', 'mbstring', 'openssl', 'zlib', 'json', 'session', 'iconv') as $extension) {
        $report(extension_loaded($extension) ? 'ok' : 'fail', 'PHP extension ' . $extension);
    }
    $report(file_exists('vendor/autoload.php') ? 'ok' : 'fail', 'Dependencies in vendor/');

    foreach (array('conf', 'logs', 'cache') as $folder) {
        $owner = function_exists('posix_getpwuid') && file_exists($folder) ? posix_getpwuid(fileowner($folder))['name'] : '?';
        $report(is_writable($folder) ? 'ok' : 'fail', $folder . '/ is writable by ' . (function_exists('posix_geteuid') ? posix_getpwuid(posix_geteuid())['name'] : 'this user') . ' (owner: ' . $owner . '). The web server user must be able to write here too.');
        $report(file_exists($folder . '/.htaccess') ? 'ok' : 'warn', $folder . '/.htaccess denies direct web access (Apache only; configure other servers yourself)');
    }

    $settings_file = kirjuri_settings_file();
    $prefs = null;
    if ($settings_file === null) {
        $report('fail', 'No settings file (conf/settings.conf is missing)');
    } else {
        try {
            $prefs = kirjuri_load_settings($settings_file);
            $report('ok', 'Settings read from ' . $settings_file);
        } catch (RuntimeException $e) {
            $report('fail', $e->getMessage());
        }
    }
    if ($prefs !== null) {
        try {
            kirjuri_load_language($prefs);
            $report('ok', 'Language file ' . kirjuri_language_file($prefs));
        } catch (RuntimeException $e) {
            $report('fail', $e->getMessage());
        }
        $timezone = isset($prefs['settings']['timezone']) ? $prefs['settings']['timezone'] : '';
        $report(in_array($timezone, timezone_identifiers_list(), true) ? 'ok' : 'fail', 'Time zone "' . $timezone . '"');
        if (isset($prefs['settings']['show_errors']) && $prefs['settings']['show_errors'] === '1') {
            $report('warn', 'show_errors is on: PHP warnings are shown to users. Turn it off in production.');
        }
        if (isset($prefs['settings']['enable_ldap_authentication']) && $prefs['settings']['enable_ldap_authentication'] === '1') {
            $report(extension_loaded('ldap') ? 'ok' : 'fail', 'LDAP authentication is enabled; PHP extension ldap');
        }
        $required = isset($prefs['settings']['two_factor_required']) ? trim((string) $prefs['settings']['two_factor_required']) : '0';
        if (!in_array(strtolower($required), array('0', 'admins', 'everyone'), true)) {
            $report('warn', 'two_factor_required is "' . $required . '", which Kirjuri reads as "0" (not required). Use "0", "admins" or "everyone".');
        }
        $address = trim((string) ($prefs['settings']['https_address'] ?? ''));
        if ($address === '') {
            $report('warn', 'Pages opened over plain HTTP stay on HTTP: https_address is empty. Set it from the settings page once Kirjuri has a certificate, unless a web server or proxy in front of Kirjuri already moves HTTP to HTTPS.');
        } elseif (kirjuri_valid_https_address($address) === null) {
            $report('warn', 'https_address "' . $address . '" is not an address like https://kirjuri.example.org, so pages opened over plain HTTP stay on HTTP.');
        } else {
            $report('ok', 'Pages opened over plain HTTP move to ' . kirjuri_valid_https_address($address));
        }
        $hsts = trim((string) ($prefs['settings']['hsts_max_age'] ?? '0'));
        if (!ctype_digit($hsts)) {
            $report('warn', 'hsts_max_age "' . $hsts . '" is not a number of seconds, so browsers are not told to keep to HTTPS.');
        } elseif ((int) $hsts > 0) {
            $report('ok', 'Browsers are told to use only HTTPS for Kirjuri for ' . (int) $hsts . ' seconds (HSTS). They will not open it while HTTPS is broken.');
        } elseif (kirjuri_valid_https_address($address) !== null) {
            $report('warn', 'Browsers still send the first request of a visit over plain HTTP, with what it carries, before Kirjuri moves it to HTTPS. Turn on "Remember HTTPS (HSTS)" (hsts_max_age) once HTTPS works: then they do not.');
        }
        $mysqldump = isset($prefs['settings']['mysqldump_location']) ? $prefs['settings']['mysqldump_location'] : '';
        $report(is_executable($mysqldump) ? 'ok' : 'warn', 'mysqldump at "' . $mysqldump . '" for database backups from the settings page');
    }
    $report(is_dir(KIRJURI_AUDIT_DIR) && is_writable(KIRJURI_AUDIT_DIR) ? 'ok' : 'fail',
        'Audit log folder ' . KIRJURI_AUDIT_DIR . '/ is writable (a change whose entry can not be written is not saved)');

    if (kirjuri_mysql_config() === null) {
        $report('fail', 'conf/mysql_credentials.php is missing. Run install.php.');
    } else {
        try {
            $db = cli_database();
            $version = $db->query('SELECT VERSION()')->fetchColumn();
            $report('ok', 'Connected to the database (server ' . $version . ')');
            $pending = kirjuri_pending_migrations($db);
            $report(empty($pending) ? 'ok' : 'warn', empty($pending) ? 'Database schema is up to date' : 'Pending migrations: ' . implode(', ', array_keys($pending)) . '. Run "php bin/kirjuri migrate".');
            $admins = (int) $db->query("SELECT COUNT(*) FROM users WHERE access = 0 AND (flags IS NULL OR flags NOT LIKE '%I%')")->fetchColumn();
            $report($admins > 0 ? 'ok' : 'fail', $admins . ' active admin account(s)');
            if (empty($pending)) {
                cli_doctor_audit_log($db, $report);
                $two_factor = count(kirjuri_two_factor_status($db));
                if ($two_factor > 0) {
                    $report(kirjuri_two_factor_key() !== null ? 'ok' : 'fail', 'Two-factor sign-in key ' . TWO_FACTOR_KEY_FILE . ' for the ' . $two_factor
                        . ' account(s) that use two-factor sign-in. Without it their authenticator apps stop working; back it up with the database.');
                }
            }
        } catch (PDOException $e) {
            $report('fail', 'Can not connect to the database: ' . $e->getMessage());
        }
    }

    // Codes from authenticator apps depend on the clock: compare this with the time on a phone.
    $report('ok', 'Server time ' . gmdate('Y-m-d H:i:s') . ' UTC. Two-factor codes are refused when it is more than 30 seconds off.');

    cli_out();
    cli_out($failures === 0 ? 'No problems found.' : $failures . ' problem(s) found.');
    return $failures === 0 ? 0 : 1;
}


function cli_migrate($args) {
    $db = cli_database();
    if (in_array('--status', $args, true)) {
        $applied = kirjuri_applied_migrations($db);
        foreach (kirjuri_migrations() as $id => $migration) {
            cli_out((in_array($id, $applied, true) ? '[applied] ' : '[pending] ') . $id . ': ' . $migration['description']);
        }
        return 0;
    }
    $applied = kirjuri_migrate($db, null, 'cli_out');
    foreach ($applied as $id) {
        event_log_write('0', 'Admin', 'Applied database migration ' . $id . '.');
    }
    $ids = array_keys(kirjuri_migrations());
    @file_put_contents('cache/schema_version', end($ids));
    cli_out(empty($applied) ? 'Nothing to migrate, the database is up to date.' : count($applied) . ' migration(s) applied.');
    // Start the audit log chain now, so that fingerprinting the old entries is not left to someone's first change.
    $started = kirjuri_audit_start($db, kirjuri_audit_user());
    if ($started !== null) {
        $message = 'Audit log chain started; ' . $started . ' earlier ' . ($started === 1 ? 'entry' : 'entries') . ' fingerprinted.';
        event_log_write('0', 'Audit', $message);
        cli_out($message);
    }
    return 0;
}


/** bin/kirjuri doctor's checks of the audit log (kirjuri_audit_doctor()). */
function cli_doctor_audit_log(PDO $db, callable $report) {
    foreach (kirjuri_audit_doctor($db) as [$status, $message]) {
        $report($status, $message);
    }
}


/** Whether migration 009 has made the two-factor tables. Unlike a page load, bin/kirjuri does not migrate by itself. */
function cli_two_factor_ready($db) {
    return kirjuri_table_exists($db, 'two_factor') && kirjuri_table_exists($db, 'two_factor_recovery_codes');
}


function cli_find_user($db, $username) {
    $query = $db->prepare('SELECT * FROM users WHERE username = :username');
    $query->execute(array(':username' => filter_username($username)));
    $user = $query->fetch(PDO::FETCH_ASSOC);
    if ($user === false) {
        throw new RuntimeException('No user "' . $username . '".');
    }
    return $user;
}


function cli_user_list($args) {
    $db = cli_database();
    $levels = array('0' => 'admin', '1' => 'user', '2' => 'view only', '3' => 'add only');
    $two_factor = cli_two_factor_ready($db) ? kirjuri_two_factor_status($db) : array();
    cli_out(sprintf('%-4s %-20s %-28s %-10s %-8s %s', 'ID', 'Username', 'Name', 'Access', '2FA', 'Flags'));
    foreach ($db->query('SELECT id, username, name, access, flags FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $user) {
        $level = isset($levels[$user['access']]) ? $levels[$user['access']] : $user['access'];
        $status = isset($two_factor[$user['id']]) ? ($two_factor[$user['id']]['wrong_codes'] >= TWO_FACTOR_MAX_WRONG ? 'blocked' : 'on') : 'off';
        cli_out(sprintf('%-4s %-20s %-28s %-10s %-8s %s', $user['id'], $user['username'], $user['name'], $level, $status, $user['flags']));
    }
    return 0;
}


function cli_user_create($args) {
    $positional = cli_positional($args);
    if (count($positional) !== 3 || !in_array($positional[2], array('0', '1', '2', '3'), true)) {
        cli_err('Usage: php bin/kirjuri user:create <username> <name> <access 0-3> [--api]');
        cli_err('Access levels: 0 admin, 1 user, 2 view only, 3 add only.');
        return 1;
    }
    list($username, $name, $access) = $positional;
    $username = filter_username($username);
    $db = cli_database();
    if (kirjuri_username_exists($db, $username)) {
        cli_err('User "' . $username . '" already exists. Use user:password to change the password.');
        return 1;
    }
    $password = cli_read_password();
    // The entry records the command and its arguments: the password is read from the terminal, not given as one.
    kirjuri_audited($db, function () use ($db, $username, $name, $access, $password, $args) {
        kirjuri_create_user($db, array(
                'username' => $username,
                'name' => $name,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'access' => $access,
                'flags' => in_array('--api', $args, true) ? 'A' : '',
                'note' => 'User created from the command line at ' . date('Y-m-d H:i'),
            ));
        return array(null, 'Add', 'User created from the command line: ' . $username . ', access level ' . $access . '.');
    }, array('command' => 'user:create', 'arguments' => array_values($args)));
    cli_out('Created user "' . $username . '".');
    return 0;
}


function cli_user_password($args) {
    $positional = cli_positional($args);
    if (count($positional) !== 1) {
        cli_err('Usage: php bin/kirjuri user:password <username>');
        return 1;
    }
    $db = cli_database();
    $user = cli_find_user($db, $positional[0]);
    if ($user['attr_3'] === 'LDAP_AUTH_ONLY') {
        cli_err('"' . $user['username'] . '" signs in with LDAP; change the password in the directory instead.');
        return 1;
    }
    $password = cli_read_password();
    kirjuri_audited($db, function () use ($db, $user, $password) {
        kirjuri_set_password($db, $user['id'], $user['username'], password_hash($password, PASSWORD_DEFAULT));
        return array(null, 'Update', 'Password changed from the command line for user ' . $user['username'] . '.');
    }, array('command' => 'user:password', 'arguments' => array_values($args)));
    login_throttle_clear($user['username']);
    kirjuri_end_user_sessions($user['username']); // As on the web: whoever knew the old password is logged out.
    cli_out('Password changed for "' . $user['username'] . '". Their sessions have ended and their API key has changed.');
    return 0;
}


function cli_user_unlock($args) {
    $positional = cli_positional($args);
    $ip = cli_option($args, '--ip');
    if ($ip !== null && count($positional) === 0) {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            cli_err('Not an IP address: ' . $ip);
            return 1;
        }
        login_throttle_clear(login_throttle_ip_key($ip));
        event_log_write('0', 'Auth', 'Login throttle cleared from the command line for ' . $ip);
        cli_out('Cleared failed logins from ' . $ip . '.');
        return 0;
    }
    if (count($positional) !== 1 || $ip !== null) {
        cli_err('Usage: php bin/kirjuri user:unlock <username> | --ip <address>');
        return 1;
    }
    $username = filter_username($positional[0]);
    login_throttle_clear($username);
    event_log_write('0', 'Auth', 'Login throttle cleared from the command line for ' . $username);
    cli_out('Cleared failed logins for "' . $username . '".');
    // Wrong two-factor codes are counted in the database, for accounts that exist.
    $db = cli_database();
    $query = $db->prepare('SELECT id, username FROM users WHERE username = :username');
    $query->execute(array(':username' => $username));
    $user = $query->fetch(PDO::FETCH_ASSOC);
    if ($user !== false && cli_two_factor_ready($db) && kirjuri_two_factor_audited($db, fn () => kirjuri_two_factor_unlock($db, $user['id']),
            'Wrong two-factor codes cleared from the command line for ' . $user['username'] . '.', 'unlocked', $user['username'], array('by' => 'bin/kirjuri'))) {
        cli_out('Cleared wrong two-factor codes for "' . $user['username'] . '"; codes from the authenticator app work again.');
    }
    return 0;
}


function cli_user_two_factor_reset($args) {
    $positional = cli_positional($args);
    if (count($positional) !== 1) {
        cli_err('Usage: php bin/kirjuri user:two-factor-reset <username>');
        return 1;
    }
    $db = cli_database();
    $user = cli_find_user($db, $positional[0]);
    if (!cli_two_factor_ready($db)) {
        cli_err('The database has no two-factor sign-in yet. Run "php bin/kirjuri migrate" first.');
        return 1;
    }
    if (!kirjuri_two_factor_audited($db, fn () => kirjuri_two_factor_remove($db, $user['id']),
            'Two-factor sign-in reset from the command line for ' . $user['username'] . '. Their sessions ended.', 'reset', $user['username'], array('by' => 'bin/kirjuri'))) {
        cli_out('"' . $user['username'] . '" does not use two-factor sign-in. Nothing to reset.');
        return 0;
    }
    kirjuri_end_user_sessions($user['username']); // As on the web: whoever has the lost phone may have a session.
    cli_out('Two-factor sign-in is off for "' . $user['username'] . '": the password alone signs in, and their sessions have ended.');
    cli_out('If two-factor sign-in is required for them (the two_factor_required setting), they set it up again at their next sign-in.');
    return 0;
}


function cli_cache_clear($args) {
    $removed = kirjuri_clear_cache();
    cli_out('Removed ' . $removed . ' cache entr' . ($removed === 1 ? 'y' : 'ies') . '.');
    return 0;
}


function cli_errors($args) {
    $file = kirjuri_error_log_path();
    if (!file_exists($file)) {
        cli_out('No errors logged (' . $file . ' does not exist).');
        return 0;
    }
    $id = cli_option($args, '--id');
    $entries = array();
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        $entry = json_decode($line, true);
        if (is_array($entry) && ($id === null || $entry['request_id'] === $id)) {
            $entries[] = $entry;
        }
    }
    if ($id === null) {
        $entries = array_slice($entries, -(int) cli_option($args, '--last', '10'));
    }
    if (empty($entries)) {
        cli_out($id === null ? 'No errors logged.' : 'No errors with request ID ' . $id . '.');
        return $id === null ? 0 : 1;
    }
    foreach ($entries as $entry) {
        cli_out(str_repeat('-', 72));
        cli_out($entry['time'] . '  request ' . $entry['request_id'] . '  user ' . ($entry['user'] ?: '-') . '  ' . $entry['method'] . ' ' . $entry['uri']);
        cli_out($entry['type'] . ': ' . $entry['message']);
        cli_out('  at ' . $entry['file'] . ':' . $entry['line']);
        foreach ((array) $entry['trace'] as $frame) {
            cli_out('  ' . $frame);
        }
    }
    return 0;
}


function cli_log($args) {
    $case = cli_option($args, '--case');
    $file = $case === null ? 'logs/kirjuri.log' : 'logs/cases/uid' . filter_numbers($case) . '/events.log';
    if (!file_exists($file)) {
        cli_out('No log at ' . $file . '.');
        return $case === null ? 0 : 1;
    }
    foreach (kirjuri_last_lines($file, (int) cli_option($args, '--last', '20')) as $line) {
        cli_out($line);
    }
    return 0;
}


function cli_audit_verify($args) {
    $since = null;
    if (in_array('--since', $args, true)) {
        $since = kirjuri_audit_parse_checkpoint((string) cli_option($args, '--since', ''));
        if ($since === null) {
            cli_err('Usage: php bin/kirjuri audit:verify [--since <checkpoint>], for example --since 48213:9f3c1a2b77de0c415e9a');
            return 1;
        }
    }
    if (count(cli_positional($args)) > 0) {
        cli_err('Usage: php bin/kirjuri audit:verify [--since <checkpoint>]');
        return 1;
    }
    $db = cli_database();
    $key_string = kirjuri_audit_key_string();
    // One snapshot of the index, and changes saved while the files are read are not taken for problems.
    $result = kirjuri_audit_verify($db, KIRJURI_AUDIT_DIR, $key_string, $since);
    $head = $result['head'];
    if ($head === null && $result['entries'] === 0 && empty($result['findings'])) {
        cli_out('There is no audit log chain yet. It starts with the first change, or with php bin/kirjuri migrate, and then fingerprints the '
            . $result['waiting'] . ' ' . ($result['waiting'] === 1 ? 'entry' : 'entries') . ' from before it.');
        return 0;
    }
    $problems = count($result['findings']);
    foreach ($result['findings'] as $finding) {
        if ($finding['entry'] !== null) {
            $where = 'Entry ' . $finding['entry'] . ($finding['file'] !== null ? ' (' . $finding['file'] . ')' : '') . ': ';
        } else {
            $where = ($finding['file'] !== null) ? $finding['file'] . ': ' : '';
        }
        cli_out($where . $finding['text']);
    }
    if ($key_string === null && $result['entries'] > 0) {
        cli_out('The audit log key ' . KIRJURI_AUDIT_KEY_FILE . ' is missing or can not be read, so no seal was opened.');
        $problems++;
    }
    cli_out('Checked ' . $result['entries'] . ' entries and ' . $result['old'] . ' old entries: '
        . ($problems === 0 ? 'no problems found.' : $problems . ' problem(s) found.'));
    if ($result['checkpoint'] !== null) {
        cli_out('Checkpoint: ' . $result['checkpoint']);
    }
    return ($problems === 0) ? 0 : 1;
}


function cli_audit_show($args) {
    $positional = cli_positional($args);
    if (count($positional) !== 1 || !preg_match('/^(\d{10})_[A-Za-z0-9]+\.log$/', basename($positional[0]), $match)) {
        cli_err('Usage: php bin/kirjuri audit:show <audit file name, e.g. 1790201586_AE66.log>');
        return 1;
    }
    $file = 'logs/audit/' . substr($match[1], 0, 6) . '/' . basename($positional[0]);
    if (!file_exists($file)) {
        cli_err('No audit file ' . $file . '.');
        return 1;
    }
    $contents = (string) file_get_contents($file);
    $key_string = kirjuri_audit_key_string();
    $opened = kirjuri_audit_open_entry($contents, basename($positional[0]), $key_string);
    $db = (kirjuri_mysql_config() !== null) ? cli_database() : null;
    $status = ($db !== null && kirjuri_table_exists($db, 'audit_head')) ? kirjuri_audit_entry_status($db, basename($positional[0]), KIRJURI_AUDIT_DIR, $key_string) : null;
    if ($status !== null) {
        cli_out('Status: ' . kirjuri_audit_status_text($status, (array) json_decode((string) file_get_contents('conf/lang_EN.JSON'), true)));
    }
    if ($opened['payload'] === null) {
        cli_err(($opened['format'] !== 'plain' && $key_string === null)
            ? 'The audit file is encrypted and ' . KIRJURI_AUDIT_KEY_FILE . ' is missing.'
            : 'Could not decrypt or parse ' . $file . '.');
        return 1;
    }
    cli_out(json_encode($opened['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    cli_out('fingerprint: ' . kirjuri_audit_fingerprint($contents));
    return 0;
}
