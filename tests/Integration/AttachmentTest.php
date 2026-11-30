<?php

namespace Kirjuri\Tests\Integration;

final class AttachmentTest extends IntegrationTestCase
{
    use AuditEntries;

    private array $tempFiles = array();

    protected function tearDown(): void
    {
        array_map('unlink', $this->tempFiles);
    }

    private function file(string $name, string $contents): \CURLFile
    {
        $path = sys_get_temp_dir() . '/' . generate_token(8) . '_' . $name;
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;
        return new \CURLFile($path, 'application/octet-stream', $name);
    }

    private function attachments(int $caseId): array
    {
        return $this->server->pdo()->query("SELECT id, name, size FROM attachments WHERE request_id = $caseId ORDER BY id")->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function testUploadDownloadAndRemove(): void
    {
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Attach '));
        $token = $this->token($admin);
        $ct = $this->caseToken($admin, $caseId);

        $response = $admin->post('upload.php', array(
                'case' => (string) $caseId,
                'token' => $token,
                'ct' => $ct,
                'fileToUpload[0]' => $this->file('notes.txt', "hello world\n"),
                // Empty files used to crash with a division by zero.
                'fileToUpload[1]' => $this->file('empty.txt', ''),
            ), true);
        $this->assertSame('edit_request.php?case=' . $caseId, $response->location());
        $files = $this->attachments($caseId);
        $this->assertSame(array('notes.txt', 'empty.txt'), array_column($files, 'name'));

        $download = $admin->get("get_file.php?file={$files[0]['id']}"); // No tokens in the URL.
        $this->assertSame("hello world\n", $download->body);
        $this->assertStringContainsString('filename="notes.txt"', $download->header('Content-Disposition'));
        $this->assertSame('nosniff', $download->header('X-Content-Type-Options'));

        $admin->post("submit.php?type=remove_attachment&file={$files[0]['id']}", array('token' => $token, 'ct' => $ct));
        $this->assertSame(array('empty.txt'), array_column($this->attachments($caseId), 'name'));
    }

    /** Upload $name to a new case and return the case's UID, the attachment's ID and the tokens to remove it with. */
    private function caseWithAttachment(HttpClient $admin, string $name, string $contents): array
    {
        $caseId = $this->createCase($admin, $this->uniqueName('Attachment entries '));
        $tokens = array('token' => $this->token($admin), 'ct' => $this->caseToken($admin, $caseId));
        $admin->post('upload.php', array('case' => (string) $caseId, 'fileToUpload[0]' => $this->file($name, $contents)) + $tokens, true);
        $files = $this->attachments($caseId);
        $this->assertCount(1, $files);
        return array($caseId, (int) $files[0]['id'], $tokens);
    }

    public function testRemovingAnAttachmentWritesItsOwnEntry(): void
    {
        // The removal wrote no audit log entry, and its case log line linked the upload's entry.
        $admin = $this->admin();
        $contents = 'to be removed ' . generate_token(6) . "\n";
        [$caseId, $fileId, $tokens] = $this->caseWithAttachment($admin, 'removed.txt', $contents);
        $uploadEntry = (string) $this->server->pdo()->query('SELECT attr_1 FROM attachments WHERE id = ' . $fileId)->fetchColumn();
        $before = $this->newestEntry();

        // Fields of the same name in the form do not take the place of what the server records.
        $admin->post('submit.php?type=remove_attachment&file=' . $fileId, $tokens + array('removed_attachment' => array('sha256' => 'forged', 'upload_entry' => 'forged.log')));

        $this->assertSame(array(), $this->attachments($caseId));
        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows);
        $this->assertNotSame($uploadEntry, $rows[0]['file']);
        $this->assertSame((string) $caseId, $rows[0]['case_id']);
        $description = 'Attachment removed: removed.txt, file sha256: ' . hash('sha256', $contents);
        $payload = $this->payload($rows[0]);
        $this->assertSame(array('level' => 'Remove', 'description' => $description), $payload['event']);
        $this->assertSame(array('id' => $fileId, 'name' => 'removed.txt', 'size' => strlen($contents), 'sha256' => hash('sha256', $contents),
            'upload_entry' => $uploadEntry), $payload['request_contents']['removed_attachment']);
        $this->assertSame($description, $this->caseLogDescription($caseId, $rows[0]['file']), 'The removal\'s case log line links its own entry.');
    }

    public function testAnAttachmentStaysWhenItsRemovalCanNotBeRecorded(): void
    {
        $this->expectLoggedError('the audit log could not be written');
        $admin = $this->admin();
        [$caseId, $fileId, $tokens] = $this->caseWithAttachment($admin, 'kept.txt', "kept\n");

        $this->withoutAuditFolder(function () use ($admin, $caseId, $fileId, $tokens) {
            $admin->post('submit.php?type=remove_attachment&file=' . $fileId, $tokens);
            $this->assertSame(array('kept.txt'), array_column($this->attachments($caseId), 'name'), 'Not removed without its entry.');
        });
    }

    public function testDuplicateUploadIsSkipped(): void
    {
        $this->expectLoggedError('Upload failed (file exists)');
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Duplicate '));
        $fields = array('case' => (string) $caseId, 'token' => $this->token($admin), 'ct' => $this->caseToken($admin, $caseId));
        $admin->post('upload.php', $fields + array('fileToUpload[0]' => $this->file('a.txt', 'same')), true);
        $admin->post('upload.php', $fields + array('fileToUpload[0]' => $this->file('b.txt', 'same')), true);
        $this->assertCount(1, $this->attachments($caseId));
    }

    public function testUploadToACaseWithALongUid(): void
    {
        $admin = $this->admin();
        $uid = $this->renumberCase($this->createCase($admin, $this->uniqueName('Long UID ')));
        $response = $admin->post('upload.php', array(
                'case' => (string) $uid,
                'token' => $this->token($admin),
                'ct' => $this->caseToken($admin, $uid),
                'fileToUpload[0]' => $this->file('long.txt', 'long uid'),
            ), true);
        $this->assertSame('edit_request.php?case=' . $uid, $response->location());
        $this->assertSame(array('long.txt'), array_column($this->attachments($uid), 'name'));
    }

    public function testFilesFromOldVersionsNeedTheCaseAccessChecks(): void
    {
        // Old versions stored attachments in attachments/<case UID>/, and the case page linked to them
        // there, where the web server hands them to anyone. get_file.php now serves them.
        $this->expectLoggedError('not in access group');
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Legacy '));
        $folder = $this->server->dir . '/attachments/' . $caseId;
        mkdir($folder, 0777, true);
        // The name is passed encoded: the GET filter strips ' and ; which file names may contain.
        $name = "O'Brien; old report.txt";
        file_put_contents($folder . '/' . $name, "legacy evidence\n");
        $url = 'get_file.php?case=' . $caseId . '&legacy=' . kirjuri_legacy_attachment_token($name);

        $page = $admin->get('edit_request.php?case=' . $caseId)->body;
        $this->assertStringContainsString($url, $page);
        $this->assertStringNotContainsString('href="attachments/', $page);
        $download = $admin->get($url);
        $this->assertSame("legacy evidence\n", $download->body);
        $this->assertStringContainsString('attachment;', $download->header('Content-Disposition'));

        foreach (array('../../conf/mysql_credentials.php', '.htaccess', '..', '') as $other) {
            $this->assertSame('File not found.', $admin->get('get_file.php?case=' . $caseId . '&legacy=' . kirjuri_legacy_attachment_token($other))->body, $other);
        }
        $this->assertSame('File not found.', $admin->get('get_file.php?case=' . $caseId . '&legacy=%%%')->body, 'Not base64.');
        $this->assertSame('login.php', $this->client()->get($url)->location());

        $admin->post('submit.php?type=case_access&id=' . $caseId, array('token' => $this->token($admin), 'ct' => $this->caseToken($admin, $caseId), 'access' => array('admin_only' => 'admin_only')));
        $username = $this->uniqueName('legacyuser');
        $this->createUser($username, 'password1', 1);
        $response = $this->login($username, 'password1')->get($url);
        $this->assertStringNotContainsString('legacy evidence', $response->body);
        $this->assertSame('index.php', $response->location());
    }

    public function testUploadRequiresTheCaseToken(): void
    {
        $this->expectLoggedError('Case access token missing');
        $username = $this->uniqueName('uploader');
        $this->createUser($username, 'password1', 1);
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('No token '));

        $user = $this->login($username, 'password1');
        $user->post('upload.php', array('case' => (string) $caseId, 'token' => $this->token($user), 'fileToUpload[0]' => $this->file('x.txt', 'x')), true);
        $this->assertCount(0, $this->attachments($caseId));
    }

    public function testAttachmentsOfRestrictedCasesCannotBeDownloaded(): void
    {
        $this->expectLoggedError('not in access group');
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Secret files '));
        $admin->post('upload.php', array('case' => (string) $caseId, 'token' => $this->token($admin), 'ct' => $this->caseToken($admin, $caseId),
                'fileToUpload[0]' => $this->file('secret.txt', 'classified')), true);
        $admin->post('submit.php?type=case_access&id=' . $caseId, array('token' => $this->token($admin), 'ct' => $this->caseToken($admin, $caseId), 'access' => array('admin_only' => 'admin_only')));
        $fileId = $this->attachments($caseId)[0]['id'];

        $username = $this->uniqueName('outsider');
        $this->createUser($username, 'password1', 1);
        $response = $this->login($username, 'password1')->get('get_file.php?file=' . $fileId);
        $this->assertStringNotContainsString('classified', $response->body);
        $this->assertSame('index.php', $response->location());
        $this->assertStringNotContainsString('classified', $this->client()->get('get_file.php?file=' . $fileId)->body);
    }
}
