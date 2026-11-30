<?php

namespace Kirjuri\Tests\Integration;

final class ApiTest extends IntegrationTestCase
{
    use AuditEntries;

    private function apiKey(string $username): string
    {
        $query = $this->server->pdo()->prepare('SELECT * FROM users WHERE username = :username');
        $query->execute(array(':username' => $username));
        return api_key_for($query->fetch(\PDO::FETCH_ASSOC));
    }

    private function apiUser(): string
    {
        $username = $this->uniqueName('api');
        $this->createUser($username, 'password1', 1, 'A');
        return $username;
    }

    public function testKeyRequiresTheApiFlag(): void
    {
        $username = $this->uniqueName('noapi');
        $this->createUser($username, 'password1', 1);
        $this->assertSame(403, $this->client()->get('api.php?operation=info&key=' . $this->apiKey($username))->status);
    }

    public function testGetReturnsTheCase(): void
    {
        $name = $this->uniqueName('Api get ');
        $caseId = $this->createCase($this->admin(), $name);
        $response = $this->client()->get('api.php?operation=get&id=' . $caseId . '&key=' . $this->apiKey($this->apiUser()));
        $this->assertSame(200, $response->status);
        $this->assertStringStartsWith('application/json', $response->header('Content-Type'));
        $this->assertSame($name, json_decode($response->body, true)[0]['case_name']);
    }

    public function testFindSearchesCasesAndDevices(): void
    {
        $admin = $this->admin();
        $word = 'Needle' . generate_token(6);
        $caseId = $this->createCase($admin, 'Api find ' . $word);
        $deviceId = $this->addDevice($admin, $caseId, 'Model ' . $word);
        $this->addDevice($admin, $caseId, 'Other model');

        $response = $this->client()->post('api.php?operation=find&key=' . $this->apiKey($this->apiUser()), array('find' => $word));
        $found = json_decode($response->body, true);
        $this->assertSame(array((string) $caseId), array_column($found['cases'], 'id'));
        $this->assertSame(array((string) $deviceId), array_column($found['devices'], 'id'));
    }

    public function testFindLeavesOutDevicesOfRemovedRequests(): void
    {
        // Removing a request marks its own row only, so its devices were still found.
        $admin = $this->admin();
        $word = 'Zr' . strtolower(generate_token(6));
        $caseId = $this->createCase($admin, $this->uniqueName('Api removed '));
        $deviceId = $this->addDevice($admin, $caseId, 'Model ' . $word);
        $admin->post('submit.php?type=set_removed_case', array('token' => $this->token($admin), 'ct' => $this->caseToken($admin, $caseId),
            'remove_exam_request' => (string) $caseId));

        $found = json_decode($this->client()->post('api.php?operation=find&key=' . $this->apiKey($this->apiUser()), array('find' => $word))->body, true);
        $this->assertNotContains((string) $deviceId, array_column($found['devices'] ?? array(), 'id'));
    }

    public function testFindMatchesIdentifiersShortWordsAndStopwords(): void
    {
        // exam_requests is InnoDB, with full text indexes built without stopwords and a three letter minimum;
        // MyISAM skipped words under four letters and common words, and read the dashes of an IMEI as operators.
        $admin = $this->admin();
        $imei = '35-' . random_int(100000, 999999) . '-' . random_int(100000, 999999) . '-7';
        $crime = 'Who ' . strtolower(generate_token(3));
        $caseId = $this->createCase($admin, $this->uniqueName('Api words '), array('case_crime' => $crime));
        $deviceId = $this->addDevice($admin, $caseId, $this->uniqueName('M'), array('device_identifier' => 'IMEI ' . $imei));
        $key = $this->apiKey($this->apiUser());

        $found = json_decode($this->client()->post('api.php?operation=find&key=' . $key, array('find' => $imei))->body, true);
        $this->assertSame(array((string) $deviceId), array_column($found['devices'], 'id'));
        $found = json_decode($this->client()->post('api.php?operation=find&key=' . $key, array('find' => '+' . str_replace(' ', ' +', $crime)))->body, true);
        $this->assertSame(array((string) $caseId), array_column($found['cases'], 'id'));
    }

    public function testFindAcceptsTermsWithFullTextOperators(): void
    {
        $user = 'zq' . generate_token(6);
        $caseId = $this->createCase($this->admin(), $this->uniqueName('Api mail '), array('case_suspect' => $user . '@example.com'));
        $response = $this->client()->post('api.php?operation=find&key=' . $this->apiKey($this->apiUser()), array('find' => $user . '@example.com'));
        $this->assertSame(200, $response->status);
        $this->assertContains((string) $caseId, array_column(json_decode($response->body, true)['cases'], 'id'));
    }

    public function testAddCreatesACaseInTheCurrentYear(): void
    {
        $name = $this->uniqueName('Api add ');
        $response = $this->client()->post('api.php?operation=add&key=' . $this->apiKey($this->apiUser()), array('case_name' => $name, 'case_suspect' => 'X'));
        $this->assertSame(200, $response->status);

        $row = $this->server->pdo()->query("SELECT * FROM exam_requests WHERE case_name = '$name'")->fetch(\PDO::FETCH_ASSOC);
        $this->assertNotFalse($row);
        $this->assertSame($row['id'], $row['parent_id']);
        $this->assertSame(date('Y'), substr($row['case_added_date'], 0, 4));
        $this->assertGreaterThan(0, (int) $row['case_id']);
    }

    public function testUpdateAppendsNotesAndCannotMoveItemsOrChangeAccess(): void
    {
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Api update '));
        $otherCase = $this->createCase($admin, $this->uniqueName('Api other '));
        $deviceId = $this->addDevice($admin, $caseId, $this->uniqueName('M'));

        $response = $this->client()->post('api.php?operation=update&id=' . $deviceId . '&key=' . $this->apiKey($this->apiUser()), array(
                'device_model' => 'Updated by API',
                'report_notes' => 'first',
                'parent_id' => (string) $otherCase,
                'case_owner' => 'nobody',
            ));
        $this->assertSame(200, $response->status);
        $this->client()->post('api.php?operation=update&id=' . $deviceId . '&key=' . $this->apiKey($this->apiUser()), array('report_notes' => 'second'));

        $row = $this->row($deviceId);
        $this->assertSame('Updated by API', $row['device_model']);
        $this->assertSame('<p>first</p><p>second</p>', $row['report_notes']);
        $this->assertSame((string) $caseId, $row['parent_id']);
        $this->assertNull($row['case_owner']);
    }

    public function testProtectedColumnsCannotBeReachedInAnotherLetterCase(): void
    {
        // Column names are case-insensitive in MySQL, but the skip list compared them exactly.
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Api case '));
        $otherCase = $this->createCase($admin, $this->uniqueName('Api target '));
        $deviceId = $this->addDevice($admin, $caseId, $this->uniqueName('M'));
        $key = $this->apiKey($this->apiUser());

        $this->client()->post("api.php?operation=update&id=$deviceId&key=$key", array('PARENT_ID' => (string) $otherCase, 'Case_Owner' => 'nobody', 'device_model' => 'Renamed'));
        $row = $this->row($deviceId);
        $this->assertSame('Renamed', $row['device_model']);
        $this->assertSame((string) $caseId, $row['parent_id']);
        $this->assertNull($row['case_owner']);
        $this->client()->post("api.php?operation=update&id=$caseId&key=$key", array('Case_Owner' => 'admin'));
        $this->assertNull($this->row($caseId)['case_owner']);
    }

    public function testNotesFromTheApiCannotRunScripts(): void
    {
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Api notes '));
        $this->client()->post('api.php?operation=update&id=' . $caseId . '&key=' . $this->apiKey($this->apiUser()), array(
                'report_notes' => 'Safe text<script>alert("report")</script><img src="x.png" onerror="alert(1)">',
                'examiners_notes' => '<a href="javascript:alert(2)">Link</a><script>alert("examiner")</script>',
            ));
        foreach (array('edit_request.php?case=' . $caseId, 'case_report.php?case=' . $caseId) as $page) {
            $body = $admin->get($page)->body;
            $this->assertStringContainsString('Safe text', $body, $page);
            $this->assertDoesNotMatchRegularExpression('/<script>alert|<img[^>]*onerror|href="javascript:/i', $body, $page);
        }
    }

    public function testUnknownColumnReturnsServerError(): void
    {
        $this->expectLoggedError('API update failed');
        $caseId = $this->createCase($this->admin(), $this->uniqueName('Api bad column '));
        $response = $this->client()->post('api.php?operation=update&id=' . $caseId . '&key=' . $this->apiKey($this->apiUser()), array('no_such_column' => 'x'));
        $this->assertSame(500, $response->status);
        $this->assertStringNotContainsString('SQLSTATE', $response->body, 'Database errors must not be shown to API clients.');
    }

    public function testAccessGroupsApplyToTheApi(): void
    {
        $admin = $this->admin();
        $restricted = $this->createCase($admin, $this->uniqueName('Api restricted '));
        $admin->post('submit.php?type=case_access&id=' . $restricted, array(
                'token' => $this->token($admin),
                'ct' => $this->caseToken($admin, $restricted),
                'access' => array('admin_only' => 'admin_only'),
            ));
        $key = $this->apiKey($this->apiUser());

        $this->assertSame(403, $this->client()->get("api.php?operation=get&id=$restricted&key=$key")->status);
        $this->assertSame(403, $this->client()->post("api.php?operation=update&id=$restricted&key=$key", array('case_name' => 'x'))->status);

        $info = json_decode($this->client()->get("api.php?operation=info&key=$key")->body, true);
        $this->assertNotContains((string) $restricted, array_column($info['cases'], 'id'));

        $adminInfo = json_decode($this->client()->get('api.php?operation=info&key=' . $this->apiKeyForAdmin())->body, true);
        $this->assertContains((string) $restricted, array_column($adminInfo['cases'], 'id'));
    }

    public function testAccessLevelsApplyToTheApi(): void
    {
        // The API ignored the account's access level: a view-only account could change cases and an
        // add-only account could read all of them, neither of which the pages allow.
        $admin = $this->admin();
        $name = $this->uniqueName('Api level ');
        $caseId = $this->createCase($admin, $name);

        $viewer = $this->uniqueName('apiviewer');
        $this->createUser($viewer, 'password1', 2, 'A');
        $key = $this->apiKey($viewer);
        $this->assertSame(200, $this->client()->get("api.php?operation=get&id=$caseId&key=$key")->status);
        $this->assertSame(403, $this->client()->post("api.php?operation=update&id=$caseId&key=$key", array('case_name' => 'Changed'))->status);
        $this->assertSame($name, $this->row($caseId)['case_name']);

        $adder = $this->uniqueName('apiadder');
        $this->createUser($adder, 'password1', 3, 'A');
        $key = $this->apiKey($adder);
        foreach (array("operation=get&id=$caseId", 'operation=info') as $query) {
            $response = $this->client()->get("api.php?$query&key=$key");
            $this->assertSame(403, $response->status, $query);
            $this->assertStringNotContainsString($name, $response->body);
        }
        $this->assertSame(403, $this->client()->post("api.php?operation=find&key=$key", array('find' => $name))->status);
        $added = $this->client()->post("api.php?operation=add&key=$key", array('case_name' => $this->uniqueName('Api added ')));
        $this->assertSame(200, $added->status);
        $this->assertArrayHasKey('case_id', json_decode($added->body, true));
    }

    public function testListingsCheckAccessWithoutAQueryPerRow(): void
    {
        // The access filter looked up each returned case and device's access group with its own query.
        $pdo = $this->server->pdo();
        $insert = $pdo->prepare('INSERT INTO exam_requests (parent_id, case_id, case_name, case_status, is_removed, case_added_date) VALUES (0, 0, :name, "3", 0, NOW())');
        for ($i = 0; $i < 50; $i++) {
            $insert->execute(array(':name' => $this->uniqueName('Bulk ')));
        }
        $pdo->exec('UPDATE exam_requests SET parent_id = id WHERE parent_id = 0');
        $key = $this->apiKey($this->apiUser());
        $selects = fn () => (int) $pdo->query("SHOW GLOBAL STATUS LIKE 'Com_select'")->fetch(\PDO::FETCH_NUM)[1];

        $before = $selects();
        $info = json_decode($this->client()->get("api.php?operation=info&key=$key")->body, true);
        $used = $selects() - $before;
        $this->assertGreaterThanOrEqual(50, count($info['cases']));
        $this->assertLessThan(20, $used, "operation=info ran $used SELECT statements.");
    }

    public function testIpListsApplyToTheApi(): void
    {
        // A key worked from any address, although the account's IP lists apply to its web sessions.
        $username = $this->apiUser();
        $key = $this->apiKey($username);
        $this->assertSame(200, $this->client()->get("api.php?operation=info&key=$key")->status);
        $this->server->pdo()->prepare('UPDATE users SET attr_2 = :lists WHERE username = :username')
            ->execute(array(':lists' => '{"allow":["10.0.0.0/8"],"deny":[""]}', ':username' => $username));
        $response = $this->client()->get("api.php?operation=info&key=$key");
        $this->assertSame(403, $response->status);
        $this->assertSame('', trim($response->body));
    }

    public function testApiUpdateWritesAnEntry(): void
    {
        // Updates through the API were in the event log only, with no audit log entry.
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Api audited '));
        $deviceId = $this->addDevice($admin, $caseId, $this->uniqueName('M'));
        $username = $this->apiUser();
        $before = $this->newestEntry();

        $response = $this->client()->post('api.php?operation=update&id=' . $deviceId . '&key=' . $this->apiKey($username), array('device_model' => 'Audited by API'));

        $this->assertSame(200, $response->status);
        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows);
        $this->assertSame((string) $caseId, $rows[0]['case_id'], 'A device\'s entry is about its case.');
        $this->assertSame($username, $rows[0]['username']);
        $payload = $this->payload($rows[0]);
        $this->assertSame(array('level' => 'API', 'description' => 'Updated UID' . $deviceId . ': device_model.'), $payload['event']);
        $this->assertSame($username, $payload['user']['username']);
        $this->assertSame('Audited by API', $payload['request_contents']['device_model']);
        $this->assertSame('Updated UID' . $deviceId . ': device_model.', $this->caseLogDescription($caseId, $rows[0]['file']), 'The case log links the entry.');
    }

    public function testApiAddWritesAnEntry(): void
    {
        $username = $this->apiUser();
        $name = $this->uniqueName('Api added ');
        $before = $this->newestEntry();

        $response = $this->client()->post('api.php?operation=add&key=' . $this->apiKey($username), array('case_name' => $name, 'case_suspect' => 'X'));

        $this->assertSame(200, $response->status);
        $added = json_decode($response->body, true);
        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows);
        $this->assertSame($added['id'], $rows[0]['case_id']);
        $this->assertSame($username, $rows[0]['username']);
        $payload = $this->payload($rows[0]);
        $description = 'Added examination request ' . $added['case_id'] . ' / ' . $name . ' through the API.';
        $this->assertSame(array('level' => 'API', 'description' => $description), $payload['event']);
        $this->assertSame($name, $payload['request_contents']['case_name']);
        $this->assertSame($description, $this->caseLogDescription((int) $added['id'], $rows[0]['file']));
    }

    public function testTheApiKeyIsKeptOutOfTheLogs(): void
    {
        // The key is sent in the address, which the event log, the case log and every audit log entry record: it was
        // sealed into the audit log for good, and the case log took it into KRF exports, which view-only users download.
        $caseId = $this->createCase($this->admin(), $this->uniqueName('Api key '));
        $key = $this->apiKey($this->apiUser());
        $events = count($this->server->eventLog());
        $errors = count($this->server->errorLog());
        $before = $this->newestEntry();

        $this->client()->post('api.php?operation=update&id=' . $caseId . '&key=' . $key, array('case_suspect' => 'First'));
        $this->client()->post('api.php?operation=update&id=' . $caseId . '&k%65y=' . $key, array('case_suspect' => 'Second')); // The same name to PHP.
        $this->assertSame(500, $this->client()->post('api.php?operation=update&id=' . $caseId . '&key=' . $key, array('no_such_column' => 'x'))->status);
        $this->expectLoggedError('API update failed');

        $this->assertSame('Second', $this->row($caseId)['case_suspect'], 'Both keys were accepted.');
        $rows = $this->rowsAfter($before);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertStringNotContainsString($key, json_encode($this->payload($row)));
            $this->assertStringContainsString('key=[removed]', $this->payload($row)['user']['request_uri']);
        }
        $this->assertStringNotContainsString($key, file_get_contents($this->server->dir . '/logs/cases/uid' . $caseId . '/events.log'));
        $this->assertStringNotContainsString($key, implode("\n", array_slice($this->server->eventLog(), $events)));
        $this->assertStringNotContainsString($key, implode("\n", array_slice($this->server->errorLog(), $errors)));
    }

    public function testUpdatingAnItemThatDoesNotExistWritesNoEntry(): void
    {
        $key = $this->apiKey($this->apiUser());
        $missing = (int) $this->server->pdo()->query('SELECT MAX(id) FROM exam_requests')->fetchColumn() + 1000;
        $before = $this->newestEntry();

        $this->client()->post('api.php?operation=update&id=' . $missing . '&key=' . $key, array('case_suspect' => 'Nobody'));

        $this->assertSame(array(), $this->rowsAfter($before), 'Nothing changed, so nothing is recorded.');
    }

    public function testApiChangesAreRefusedWhenTheyCanNotBeRecorded(): void
    {
        $this->expectLoggedError('the audit log could not be written');
        $name = $this->uniqueName('Api kept ');
        $caseId = $this->createCase($this->admin(), $name);
        $key = $this->apiKey($this->apiUser());
        $notAdded = $this->uniqueName('Api not added ');

        $this->withoutAuditFolder(function () use ($caseId, $key, $name, $notAdded) {
            $update = $this->client()->post('api.php?operation=update&id=' . $caseId . '&key=' . $key, array('case_name' => 'Changed by the API'));
            $this->assertSame(500, $update->status);
            $this->assertSame($name, $this->row($caseId)['case_name'], 'Not saved without its entry.');

            $add = $this->client()->post('api.php?operation=add&key=' . $key, array('case_name' => $notAdded));
            $this->assertSame(500, $add->status);
            $query = $this->server->pdo()->prepare('SELECT COUNT(*) FROM exam_requests WHERE case_name = :name');
            $query->execute(array(':name' => $notAdded));
            $this->assertSame(0, (int) $query->fetchColumn(), 'Not added without its entry.');
        });
    }

    private function apiKeyForAdmin(): string
    {
        $this->server->pdo()->exec("UPDATE users SET flags = CONCAT(IFNULL(flags, ''), 'A') WHERE username = 'admin' AND (flags IS NULL OR flags NOT LIKE '%A%')");
        return $this->apiKey('admin');
    }
}
