<?php
// User accounts and passwords.
// Included by submit.php, which prepares $_POST and $action; never requested directly.

if (!defined('KIRJURI_ACTION')) {
    http_response_code(404);
    exit;
}

switch ($action) {

case 'create_user':
    ksess_verify(0);
    ksess_validate($_POST['token']);
    kirjuri_default_checkboxes(array('flag1', 'flag2', 'flag3', 'flag4'));
    foreach (array('allow' => 'ip_whitelist', 'deny' => 'ip_blacklist') as $list => $field) {
        try {
            $ip_access_control[$list] = kirjuri_parse_ip_list($_POST[$field]);
        } catch (InvalidArgumentException $e) {
            $error = ($list === 'allow') ? 'whitelist_not_a_valid_ip' : 'blacklist_not_a_valid_ip';
            message('error', $_SESSION['lang'][$error] . ": " . $e->getMessage());
            header('Location: users.php?populate=' . filter_numbers($_POST['user_id']));
            die;
        }
    }
    if (isset($_POST['password']) && $_POST['password'] !== '' && strlen($_POST['password']) < KIRJURI_MIN_PASSWORD_LENGTH) {
        message('error', sprintf($_SESSION['lang']['password_too_short'], KIRJURI_MIN_PASSWORD_LENGTH));
        header('Location: users.php?populate=' . filter_numbers($_POST['user_id']));
        die;
    }

    $ip_json = json_encode($ip_access_control);
    $username_input = filter_username($_POST['username']);

    if (
        !empty($username_input) &&
        !empty($_POST['name']) &&
        !empty($_POST['access']) &&
        password_verify($_POST['current_password'], kirjuri_session_user_credentials()['password'])
    ) {
        if (isset($_POST['delete_user']) && $_POST['delete_user'] === "delete" && $_SESSION['user']['access'] === "0") {
            $delete = function () use ($kirjuri_database, $username_input) {
                // Never delete the built-in anonymous (1) and admin (2) accounts.
                if (!kirjuri_delete_user($kirjuri_database, $_POST['user_id'], $_POST['username'])) {
                    return null;
                }
                return array(null, 'Remove', 'User deleted permanently: ' . $username_input . '.');
            };
            if (kirjuri_audited($kirjuri_database, $delete, $_POST) === null) {
                message('error', $_SESSION['lang']['create_error']);
                header('Location: users.php?populate=' . filter_numbers($_POST['user_id']));
                die;
            }
            message('info', $_SESSION['lang']['user_deleted']);
            kirjuri_end_user_sessions($username_input); // Not empty, checked above.
            header('Location: users.php');
            die;
        }
        foreach (get_users_with_credentials() as $user) {
            if ($user['username'] === $username_input) {
                $returnid = $user['id'];
                $reset = isset($_POST['reset_two_factor']) && $_POST['reset_two_factor'] === 'reset';
                $new_password = !empty($_POST['password']);
                $was_reset = false;
                // The edit, a new password, a two-factor reset and the examiner's new name in the cases are saved together
                // with one audit log entry, or not at all.
                kirjuri_audited($kirjuri_database, function () use ($kirjuri_database, $user, $username_input, $ip_json, $reset, $new_password, &$was_reset) {
                    $description = 'User modified: ' . $username_input . ', access level ' . substr($_POST['access'], 0, 1) . '.';
                    if ($new_password) {
                        $description .= ' Password changed for user ' . $user['username'] . '.';
                    }
                    if ($reset && kirjuri_two_factor_remove($kirjuri_database, $user['id'])) {
                        $was_reset = true;
                        $description .= ' Two-factor sign-in reset for ' . $user['username'] . ' by ' . $_SESSION['user']['username'] . '. Their sessions ended.';
                    }
                    $new_name = ucwords(trim(substr($_POST['name'], 0, 256)));
                    kirjuri_update_user($kirjuri_database, $user['id'], array(
                            'name' => $new_name,
                            'password_hash' => $new_password ? password_hash($_POST['password'], PASSWORD_DEFAULT) : $user['password'],
                            'flags' => $_POST['flag1'] . $_POST['flag2'] . $_POST['flag3'] . $_POST['flag4'],
                            'access' => str_replace("A", "0", substr($_POST['access'], 0, 1)),
                            'note' => 'User modified by ' . $_SESSION['user']['username'] . ' at ' . date('Y-m-d H:i'),
                            'ip_access' => $ip_json,
                        ));
                    $renamed_in = kirjuri_rename_examiner($kirjuri_database, $user['name'], $new_name);
                    if ($renamed_in !== array()) {
                        $description .= ' Examiner ' . $user['name'] . ' renamed to ' . $new_name . ' in ' . count($renamed_in) . ' '
                            . (count($renamed_in) === 1 ? 'case' : 'cases') . '.';
                    }
                    // The cases are named in the entry, as they are not about one case.
                    return array(null, 'Update', $description, array_replace($_POST, array('examiner_renamed_in' => $renamed_in)));
                }, $_POST);
                if ($was_reset) {
                    // A lost phone: the account signs in with its password alone until it sets two-factor sign-in up again,
                    // at its next sign-in if it is required. Its sessions end, as whoever has the phone may have one.
                    if ((string) $user['id'] === (string) $_SESSION['user']['id']) {
                        kirjuri_end_other_sessions();
                    } else {
                        kirjuri_end_user_sessions($user['username']);
                    }
                }
                if ($new_password) {
                    // After the new hash is stored, so a login with the old password can not slip in between.
                    kirjuri_end_user_sessions($user['username']); // Whoever knew the old password is logged out.
                }
                message('info', $_SESSION['lang']['user_modified']);
                header('Location: users.php?populate=' . $returnid . '#u');
                die;
            }
        }

        if (kirjuri_username_exists($kirjuri_database, $username_input)) {
            // Not the exact name of an account, but the database compares names without accents or case,
            // so it would be the same name to logins and to every lookup. bin/kirjuri refuses it too.
            message('error', $_SESSION['lang']['create_error']);
            header('Location: users.php');
            die;
        }
        if (strlen($_POST['password']) < KIRJURI_MIN_PASSWORD_LENGTH) { // A new account needs a password.
            message('error', sprintf($_SESSION['lang']['password_too_short'], KIRJURI_MIN_PASSWORD_LENGTH));
            header('Location: users.php');
            die;
        }
        kirjuri_audited($kirjuri_database, function () use ($kirjuri_database, $username_input, $ip_access_control) {
            kirjuri_create_user($kirjuri_database, array(
                    'username' => $username_input,
                    'name' => $_POST['name'],
                    'password_hash' => password_hash($_POST['password'], PASSWORD_DEFAULT),
                    'flags' => $_POST['flag1'] . $_POST['flag2'],
                    'access' => str_replace("A", "0", substr($_POST['access'], 0, 1)),
                    'note' => 'User created by ' . $_SESSION['user']['username'] . ' at ' . date('Y-m-d H:i'),
                    'ip_access' => $ip_access_control,
                ));
            return array(null, 'Add', 'User created: ' . $username_input . ', access level ' . substr($_POST['access'], 0, 1) . '.');
        }, $_POST);
        message('info', $_SESSION['lang']['user_created']);
        header('Location: users.php');
    }
    else {
        message('error', $_SESSION['lang']['create_error']);
        $_SESSION['message_set'] = true;
        header('Location: users.php');
    }
    die;

case 'update_password':
    ksess_verify(1);
    ksess_validate($_POST['token']);
    if (!empty($_POST['new_password']) && strlen($_POST['new_password']) < KIRJURI_MIN_PASSWORD_LENGTH) {
        message('error', sprintf($_SESSION['lang']['password_too_short'], KIRJURI_MIN_PASSWORD_LENGTH));
        header('Location: settings.php');
        die;
    }
    if ((!empty($_POST['new_password'])) && (password_verify($_POST['current_password'], kirjuri_session_user_credentials()['password']))) {
        kirjuri_audited($kirjuri_database, function () use ($kirjuri_database) {
            kirjuri_set_password($kirjuri_database, $_SESSION['user']['id'], $_SESSION['user']['username'], password_hash($_POST['new_password'], PASSWORD_DEFAULT));
            return array(null, 'Update', 'User ' . $_SESSION['user']['username'] . ' changed their password.');
        }, $_POST); // kirjuri_audit_write() leaves out every field named for a password.
        kirjuri_end_user_sessions($_SESSION['user']['username']); // This one and any others, as above.
        $_SESSION['user'] = array();
        session_destroy();
        header('Location: login.php');
    }
    else {
        message('error', $_SESSION['lang']['bad_password']);
        header('Location: settings.php');
    }
    die;
}
