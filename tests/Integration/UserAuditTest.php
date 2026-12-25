<?php

namespace Kirjuri\Tests\Integration;

/**
 * Changes to user accounts, on the users and settings pages and from bin/kirjuri, are saved together with their audit
 * log entry or not at all, and no entry holds a password.
 */
final class UserAuditTest extends IntegrationTestCase
{
    use AuditEntries;

    private function userId(string $username): string
    {
        $query = $this->server->pdo()->prepare('SELECT id FROM users WHERE username = :username');
        $query->execute(array(':username' => $username));
        return (string) $query->fetchColumn();
    }

    private function account(string $username): array
    {
        $query = $this->server->pdo()->prepare('SELECT * FROM users WHERE username = :username');
        $query->execute(array(':username' => $username));
        $row = $query->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($row, 'No user ' . $username);
        return $row;
    }

    /** The users page's form for an existing account, saved by $admin, with $fields in place of its defaults. */
    private function saveUser(HttpClient $admin, string $username, array $fields): Response
    {
        return $admin->post('submit.php?type=create_user', $fields + array('user_id' => $this->userId($username)) + $this->userForm($admin, $username));
    }

    /** The users page's form for a new account. */
    private function userForm(HttpClient $admin, string $username): array
    {
        return array('token' => $this->token($admin), 'username' => $username, 'name' => $username, 'access' => '1', 'password' => '',
            'current_password' => KirjuriServer::ADMIN_PASSWORD, 'flag1' => '', 'flag2' => '', 'ip_whitelist' => '', 'ip_blacklist' => '',
            'user_id' => '');
    }

    /** What the entries after entry $before record: case, user, level and description of each. */
    private function events(int $before): array
    {
        return array_map(function (array $row) {
            $payload = $this->payload($row);
            return array($row['case_id'], $row['username'], $payload['event']['level'], $payload['event']['description']);
        }, $this->rowsAfter($before));
    }

    public function testUserChangesWriteEntries(): void
    {
        // Creating, changing and deleting accounts wrote event log lines only.
        $username = $this->uniqueName('audited');
        $before = $this->newestEntry();

        $this->createUser($username, 'password1', 1);
        $admin = $this->admin();
        $this->saveUser($admin, $username, array('access' => '2'));
        $this->assertSame('2', $this->account($username)['access']);
        $this->saveUser($admin, $username, array('delete_user' => 'delete'));

        $this->assertSame('', $this->userId($username), 'Deleted.');
        $this->assertSame(array(
            array(null, 'admin', 'Add', 'User created: ' . $username . ', access level 1.'),
            array(null, 'admin', 'Update', 'User modified: ' . $username . ', access level 2.'),
            array(null, 'admin', 'Remove', 'User deleted permanently: ' . $username . '.'),
        ), $this->events($before));
    }

    public function testNoPasswordReachesTheAuditLog(): void
    {
        $username = $this->uniqueName('secretive');
        $passwords = array('first-' . generate_token(8), 'second-' . generate_token(8), 'third-' . generate_token(8), 'fourth-' . generate_token(8));
        $before = $this->newestEntry();

        $this->createUser($username, $passwords[0], 1);
        $this->saveUser($this->admin(), $username, array('password' => $passwords[1])); // An administrator's change.
        $user = $this->login($username, $passwords[1]);
        $response = $user->post('submit.php?type=update_password', array('token' => $this->token($user), 'current_password' => $passwords[1], 'new_password' => $passwords[2]));
        $this->assertSame('login.php', $response->location());
        [$status, , $err] = $this->server->cli(array('user:password', $username), $passwords[3] . "\n");
        $this->assertSame(0, $status, $err);
        $this->login($username, $passwords[3]);

        $this->assertSame(array(
            array(null, 'admin', 'Add', 'User created: ' . $username . ', access level 1.'),
            array(null, 'admin', 'Update', 'User modified: ' . $username . ', access level 1. Password changed for user ' . $username . '.'),
            array(null, $username, 'Update', 'User ' . $username . ' changed their password.'),
            array(null, 'cli', 'Update', 'Password changed from the command line for user ' . $username . '.'),
        ), $this->events($before));
        foreach ($this->rowsAfter($before) as $row) {
            $opened = json_encode($this->payload($row));
            foreach (array_merge($passwords, array(KirjuriServer::ADMIN_PASSWORD)) as $password) {
                $this->assertStringNotContainsString($password, $opened, 'Entry ' . $row['entry'] . ' holds no password.');
            }
        }
    }

    public function testCommandLineUserCreationWritesAnEntry(): void
    {
        $username = $this->uniqueName('cliaudited');
        $before = $this->newestEntry();

        [$status, , $err] = $this->server->cli(array('user:create', $username, 'Cli Audited', '2', '--api'), "cli-password-1\n");

        $this->assertSame(0, $status, $err);
        $this->assertSame(array(array(null, 'cli', 'Add', 'User created from the command line: ' . $username . ', access level 2.')), $this->events($before));
        $this->assertSame(array('command' => 'user:create', 'arguments' => array($username, 'Cli Audited', '2', '--api')),
            $this->payload($this->rowsAfter($before)[0])['request_contents']);
    }

    public function testUserChangesAreRefusedWhenTheyCanNotBeRecorded(): void
    {
        $this->expectLoggedError('the audit log could not be written');
        $username = $this->uniqueName('kept');
        $this->createUser($username, 'password1', 1);
        $user = $this->login($username, 'password1');
        $userToken = $this->token($user);
        $admin = $this->admin();
        $newcomer = $this->uniqueName('refused');
        $fromTheCommandLine = $this->uniqueName('refusedcli');

        $this->withoutAuditFolder(function () use ($admin, $user, $userToken, $username, $newcomer, $fromTheCommandLine) {
            $admin->post('submit.php?type=create_user', array('password' => 'password1') + $this->userForm($admin, $newcomer));
            $this->assertSame('', $this->userId($newcomer), 'Not created without its entry.');

            $this->saveUser($admin, $username, array('access' => '2', 'name' => 'Renamed', 'password' => 'password2'));
            $this->assertSame('1', $this->account($username)['access'], 'Not changed without its entry.');
            $this->assertNotSame('Renamed', $this->account($username)['name']);

            $this->saveUser($admin, $username, array('delete_user' => 'delete'));
            $this->assertNotSame('', $this->userId($username), 'Not deleted without its entry.');

            $user->post('submit.php?type=update_password', array('token' => $userToken, 'current_password' => 'password1', 'new_password' => 'password3'));

            [$status, , $err] = $this->server->cli(array('user:create', $fromTheCommandLine, 'Refused', '1'), "password1\n");
            $this->assertSame(1, $status);
            $this->assertStringContainsString('audit log', $err);
            $this->assertSame('', $this->userId($fromTheCommandLine));
            [$status] = $this->server->cli(array('user:password', $username), "password4\n");
            $this->assertSame(1, $status);
        });

        $this->assertSame(200, $user->get('index.php')->status, 'Still signed in: no password changed.');
        $this->login($username, 'password1');
    }
}
