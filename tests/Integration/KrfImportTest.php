<?php

namespace Kirjuri\Tests\Integration;

final class KrfImportTest extends IntegrationTestCase
{
    use AuditEntries;

    private function upload(HttpClient $client, string $contents, array $fields = array()): Response
    {
        $file = tempnam(sys_get_temp_dir(), 'krf');
        file_put_contents($file, $contents);
        try {
            return $client->post('import_krf.php', $fields + array(
                    'token' => $this->token($client),
                    'fileToUpload[0]' => new \CURLFile($file, 'application/x-gzip', 'case.krf'),
                ), true);
        } finally {
            unlink($file);
        }
    }

    private function exportCase(HttpClient $admin, string $name): array
    {
        $caseId = $this->createCase($admin, $name);
        $host = $this->addDevice($admin, $caseId, $this->uniqueName('Host'));
        $media = $this->addDevice($admin, $caseId, $this->uniqueName('Card'));
        $admin->post('submit.php?type=device_attach&uid=' . $media . '&returnid=' . $caseId,
            array('token' => $this->token($admin), 'ct' => $this->caseToken($admin, $caseId), 'isanta' => (string) $host));
        return json_decode(gzdecode($admin->get('download_krf.php?case=' . $caseId)->body), true);
    }

    private function rowCount(): int
    {
        return (int) $this->server->pdo()->query('SELECT (SELECT COUNT(*) FROM exam_requests) + (SELECT COUNT(*) FROM attachments)')->fetchColumn();
    }

    public function testExportedCaseCanBeImported(): void
    {
        $admin = $this->admin();
        $name = $this->uniqueName('Roundtrip ');
        $krf = $this->exportCase($admin, $name);

        $response = $this->upload($admin, gzencode(json_encode($krf)));
        $this->assertMatchesRegularExpression('/^edit_request\.php\?case=\d+$/', $response->location());
        $newId = (int) substr($response->location(), strlen('edit_request.php?case='));
        $this->assertNotSame((int) $krf['parent']['id'], $newId);

        $devices = $this->server->pdo()->query("SELECT id, device_host_id FROM exam_requests WHERE parent_id = $newId AND id != $newId ORDER BY id")->fetchAll(\PDO::FETCH_ASSOC);
        $this->assertCount(2, $devices);
        $this->assertSame($devices[0]['id'], $devices[1]['device_host_id'], 'Device associations point at the new UIDs.');
    }

    public function testImportedNotesCannotRunScripts(): void
    {
        $admin = $this->admin();
        $krf = $this->exportCase($admin, $this->uniqueName('Scripted '));
        $krf['parent']['report_notes'] = '<p>Imported text</p><script>alert("krf")</script>';
        $krf['parent']['examiners_notes'] = '<img src="x.png" onerror="alert(1)">';

        $newId = (int) substr($this->upload($admin, gzencode(json_encode($krf)))->location(), strlen('edit_request.php?case='));
        $this->assertGreaterThan(0, $newId);
        foreach (array('edit_request.php?case=' . $newId, 'case_report.php?case=' . $newId) as $page) {
            $body = $admin->get($page)->body;
            $this->assertStringContainsString('<p>Imported text</p>', $body, $page);
            $this->assertDoesNotMatchRegularExpression('/<script>alert|<img[^>]*onerror/i', $body, $page);
        }
    }

    public function testDeviceHostsAreMappedOnceAndStayInTheCase(): void
    {
        $admin = $this->admin();
        $krf = $this->exportCase($admin, $this->uniqueName('Remap '));
        $other = $this->addDevice($admin, $this->createCase($admin, $this->uniqueName('Other ')), $this->uniqueName('Elsewhere'));
        $pdo = $this->server->pdo();
        $next = (int) $pdo->query('SELECT MAX(id) FROM exam_requests')->fetchColumn() + 1000;
        $pdo->exec("ALTER TABLE exam_requests AUTO_INCREMENT = $next"); // The case gets $next, its devices the UIDs after it.

        // The card's old UID is the host's new one. Mapping one UID at a time moved the card onto itself.
        $template = $krf['children'][0];
        $host = array('id' => '1', 'device_host_id' => '0', 'device_model' => 'Host') + $template;
        $card = array('id' => (string) ($next + 1), 'device_host_id' => '1', 'device_model' => 'Card') + $template;
        // A host that is not in the file names a device of some other case on this installation.
        $stray = array('id' => '7', 'device_host_id' => (string) $other, 'device_model' => 'Stray') + $template;
        $krf['children'] = array($host, $card, $stray);

        $newId = (int) substr($this->upload($admin, gzencode(json_encode($krf)))->location(), strlen('edit_request.php?case='));
        $this->assertSame($next, $newId);
        $hosts = $pdo->query("SELECT device_model, id, device_host_id FROM exam_requests WHERE parent_id = $newId AND id != $newId")->fetchAll(\PDO::FETCH_UNIQUE);
        $this->assertSame('0', $hosts['Host']['device_host_id']);
        $this->assertSame($hosts['Host']['id'], $hosts['Card']['device_host_id']);
        $this->assertSame('0', $hosts['Stray']['device_host_id']);
    }

    public function testNotesThatPurifyToNothingStillLetTheCaseOpen(): void
    {
        $admin = $this->admin();
        $krf = $this->exportCase($admin, $this->uniqueName('Empty notes '));
        $krf['parent']['report_notes'] = '<script>alert("only")</script>';
        $newId = (int) substr($this->upload($admin, gzencode(json_encode($krf)))->location(), strlen('edit_request.php?case='));
        foreach (array('edit_request.php?case=' . $newId, 'case_report.php?case=' . $newId) as $page) {
            $response = $admin->get($page);
            // Printing notes used to redirect away, as for invalid input, when they purified to nothing.
            $this->assertSame(200, $response->status, $page);
            $this->assertNull($response->location(), $page);
        }
    }

    public function testInjectedColumnNameIsRejectedBeforeAnythingIsWritten(): void
    {
        $admin = $this->admin();
        $krf = $this->exportCase($admin, $this->uniqueName('Evil '));
        $krf['children'][0]['device_model) VALUES (1); DROP TABLE users; -- '] = 'x';
        $before = $this->rowCount();

        $response = $this->upload($admin, gzencode(json_encode($krf)));
        $this->assertStringContainsString('KEY INTEGRITY CHECK FAILURE', $response->body);
        $this->assertSame($before, $this->rowCount(), 'A rejected file must not leave a partial import.');
        $this->assertGreaterThan(0, (int) $this->server->pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
    }

    public function testColumnsOfTheOtherTableAreRejectedBeforeAnythingIsWritten(): void
    {
        // The check accepted any column of either table, so the insert failed after the case was created.
        $admin = $this->admin();
        $krf = $this->exportCase($admin, $this->uniqueName('Mixed '));
        $before = $this->rowCount();
        foreach (array(array('children', 0, 'hash'), array('files', 0, 'device_type')) as [$section, $row, $column]) {
            $mixed = $krf;
            $mixed[$section][$row] = array($column => 'x') + (isset($krf[$section][$row]) ? $krf[$section][$row] : array());
            $this->assertStringContainsString('KEY INTEGRITY CHECK FAILURE', $this->upload($admin, gzencode(json_encode($mixed)))->body, $column);
            $this->assertSame($before, $this->rowCount(), $column);
        }
    }

    public function testInjectedColumnNameInParentIsRejected(): void
    {
        $admin = $this->admin();
        $krf = $this->exportCase($admin, $this->uniqueName('Evil parent '));
        $krf['parent']['case_name, case_owner'] = 'x';
        $before = $this->rowCount();
        $this->assertStringContainsString('KEY INTEGRITY CHECK FAILURE', $this->upload($admin, gzencode(json_encode($krf)))->body);
        $this->assertSame($before, $this->rowCount());
    }

    public function testInvalidFilesAreRejected(): void
    {
        $this->expectLoggedError('Invalid KRF file');
        $admin = $this->admin();
        $before = $this->rowCount();
        foreach (array('not gzip at all', gzencode('not json'), gzencode('{"children": []}')) as $contents) {
            $this->assertSame('index.php', $this->upload($admin, $contents)->location());
        }
        $this->assertSame($before, $this->rowCount());
    }

    public function testAttachmentsMustMatchTheirHashes(): void
    {
        // Imported attachments were stored with whatever hash and size the file claimed, so an edited
        // export showed its forged content under the original SHA-256.
        $this->expectLoggedError('Invalid KRF file');
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Hashed '));
        $path = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($path, "original evidence\n");
        $admin->post('upload.php', array(
                'case' => (string) $caseId,
                'token' => $this->token($admin),
                'ct' => $this->caseToken($admin, $caseId),
                'fileToUpload[0]' => new \CURLFile($path, 'text/plain', 'evidence.txt'),
            ), true);
        unlink($path);
        $krf = json_decode(gzdecode($admin->get('download_krf.php?case=' . $caseId)->body), true);
        $this->assertCount(1, $krf['files']);

        $newId = (int) substr($this->upload($admin, gzencode(json_encode($krf)))->location(), strlen('edit_request.php?case='));
        $this->assertSame(hash('sha256', "original evidence\n"), $this->server->pdo()->query("SELECT hash FROM attachments WHERE request_id = $newId")->fetchColumn());

        $before = $this->rowCount();
        $forged = $krf;
        $forged['files'][0]['content'] = base64_encode(gzencode("forged evidence\n"));
        $this->assertSame('index.php', $this->upload($admin, gzencode(json_encode($forged)))->location());
        $unreadable = $krf;
        $unreadable['files'][0]['content'] = base64_encode('not compressed');
        $this->assertSame('index.php', $this->upload($admin, gzencode(json_encode($unreadable)))->location());
        $this->assertSame($before, $this->rowCount(), 'Nothing is imported from a file with a mismatching attachment.');
    }

    public function testImportWritesAnEntry(): void
    {
        // An import wrote an event log line only, with no audit log entry.
        $admin = $this->admin();
        $name = $this->uniqueName('Audited import ');
        $caseId = $this->createCase($admin, $name);
        $this->addDevice($admin, $caseId, $this->uniqueName('Imported device '));
        $evidence = 'imported evidence ' . generate_token(6) . "\n";
        $path = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($path, $evidence);
        $admin->post('upload.php', array('case' => (string) $caseId, 'token' => $this->token($admin), 'ct' => $this->caseToken($admin, $caseId),
            'fileToUpload[0]' => new \CURLFile($path, 'text/plain', 'evidence.txt')), true);
        unlink($path);
        $history = $this->server->dir . '/logs/cases/uid' . $caseId . '/events.log';
        $contents = $admin->get('download_krf.php?case=' . $caseId)->body;
        $before = $this->newestEntry();

        $newId = (int) substr($this->upload($admin, $contents)->location(), strlen('edit_request.php?case='));

        $this->assertGreaterThan(0, $newId);
        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows, 'One entry for the case with its device and attachment.');
        $this->assertSame((string) $newId, $rows[0]['case_id']);
        $payload = $this->payload($rows[0]);
        $this->assertSame(array('level' => 'Add', 'description' => 'Imported case from file: case.krf'), $payload['event']);
        $this->assertSame(array('name' => 'case.krf', 'size' => strlen($contents), 'sha256' => hash('sha256', $contents)), $payload['request_contents']['krf_file']);
        $recorded = json_encode($payload['request_contents']);
        $this->assertStringNotContainsString('"content"', $recorded, 'The file itself is not recorded.');
        $this->assertStringNotContainsString($name, $recorded);
        $this->assertStringNotContainsString(base64_encode(gzencode($evidence)), file_get_contents(kirjuri_audit_entry_path($rows[0]['file'], $this->server->dir . '/logs/audit')));

        // The imported case keeps the history it was exported with, and the import follows it.
        $this->assertSame('Imported case from file: case.krf', $this->caseLogDescription($newId, $rows[0]['file']));
        $imported = file($this->server->dir . '/logs/cases/uid' . $newId . '/events.log', FILE_IGNORE_NEW_LINES);
        $this->assertSame(file($history, FILE_IGNORE_NEW_LINES), array_slice($imported, 0, -1));
    }

    public function testTheEntryRecordsTheFileAsReceived(): void
    {
        // Posted fields took the place of what the server recorded about the file, so the importer chose its SHA-256.
        $admin = $this->admin();
        $contents = gzencode(json_encode($this->exportCase($admin, $this->uniqueName('Forged import '))));
        $before = $this->newestEntry();

        $this->upload($admin, $contents, array('krf_file[name]' => 'forged.krf', 'krf_file[size]' => '1', 'krf_file[sha256]' => str_repeat('0', 64)));

        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows);
        $this->assertSame(array('name' => 'case.krf', 'size' => strlen($contents), 'sha256' => hash('sha256', $contents)),
            $this->payload($rows[0])['request_contents']['krf_file']);
    }

    public function testImportIsRefusedWhenItCanNotBeRecorded(): void
    {
        $this->expectLoggedError('the audit log could not be written');
        $admin = $this->admin();
        $contents = gzencode(json_encode($this->exportCase($admin, $this->uniqueName('Refused import '))));
        $rows = $this->rowCount();

        $this->withoutAuditFolder(function () use ($admin, $contents, $rows) {
            $response = $this->upload($admin, $contents);
            $this->assertSame($rows, $this->rowCount(), 'Nothing is imported without its entry.');
            $this->assertNotNull($response->location());
            $this->assertStringContainsString('Not saved: the change could not be recorded in the audit log. Tell an administrator.', $admin->get($response->location())->body);
        });
    }

    public function testImportRequiresCsrfToken(): void
    {
        $this->expectLoggedError('CSRF token mismatch');
        $admin = $this->admin();
        $file = tempnam(sys_get_temp_dir(), 'krf');
        file_put_contents($file, gzencode('{}'));
        $response = $admin->post('import_krf.php', array('fileToUpload[0]' => new \CURLFile($file)), true);
        unlink($file);
        $this->assertSame('index.php', $response->location());
    }
}
