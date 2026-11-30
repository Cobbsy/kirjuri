<?php

namespace Kirjuri\Tests\Integration;

use PDO;

/** The audit log chain as the pages write it: through the test installation's web server. */
final class AuditTest extends IntegrationTestCase
{
    use AuditEntries;

    private const AUDIT_FAILED = 'Not saved: the change could not be recorded in the audit log. Tell an administrator.';
    private const SEALED = 'Audit log entry %s: sealed, in sequence and unchanged.';
    private const MISMATCH = 'This entry does not match the audit log\'s record of it: it was changed, replaced or sealed with another key.';
    private const OLD_UNRECORDED = 'An old entry that was not there when the audit log was chained. It may have been added since.';
    private const NOT_INDEXED = 'This entry is not in the audit log\'s record. Its change may have failed, or the record was cut.';

    private function requestDetails(string $name): array
    {
        return array(
            'case_name' => $name, 'case_file_number' => '1', 'case_crime' => 'Fraud', 'classification' => 'Public',
            'case_suspect' => 'Doe', 'case_investigation_lead' => 'Lead', 'case_investigator' => 'Inv',
            'forensic_investigator' => 'Administrator', 'phone_investigator' => '', 'case_investigator_tel' => '1',
            'case_investigator_unit' => 'Unit 1', 'case_request_description' => 'x', 'case_confiscation_date' => '2026-01-15',
            'case_contains_mob_dev' => '1', 'case_urgency' => '1',
        );
    }


    public function testChangesWriteChainedEntries(): void
    {
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Chained '));
        $deviceId = $this->addDevice($admin, $caseId, $this->uniqueName('Chained device '));
        $admin->post('submit.php?type=change_device_location&uid=' . $deviceId, array('token' => $this->token($admin),
            'ct' => $this->caseToken($admin, $caseId), 'device_location' => 'Evidence locker 3'));

        $rows = $this->newestRows(3);
        $this->assertSame(array_fill(0, 3, (string) $caseId), array_column($rows, 'case_id'));
        foreach ($rows as $i => $row) {
            if ($i > 0) {
                $this->assertSame((int) $rows[$i - 1]['entry'] + 1, (int) $row['entry']);
                $this->assertSame($rows[$i - 1]['fingerprint'], $row['previous']);
            }
            $payload = $this->open($row)['payload'];
            $this->assertNotNull($payload, 'Entry ' . $row['entry'] . ' opens with the installation\'s key.');
            $this->assertSame($caseId, $payload['case']);
            $this->assertSame('admin', $payload['user']['username']);
            $this->assertSame($this->caseLogDescription($caseId, $row['file']), $payload['event']['description'], 'The entry holds its case log line.');
        }
        $this->assertSame('Changed device UID' . $deviceId . ' location to Evidence locker 3. ', $payload['event']['description']);
        $this->assertSame('Evidence locker 3', $payload['request_contents']['device_location']);
    }

    public function testRemovingACaseRecordsItsForm(): void
    {
        // The removal recorded $_GET, which holds only the action's name: the form was not in the audit log.
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Removed '));
        $admin->post('submit.php?type=set_removed_case', array('token' => $this->token($admin), 'ct' => $this->caseToken($admin, $caseId),
            'remove_exam_request' => (string) $caseId));

        $row = $this->newestRows(1)[0];
        $this->assertSame((string) $caseId, $row['case_id']);
        $this->assertSame((string) $caseId, $this->open($row)['payload']['request_contents']['remove_exam_request']);
    }

    public function testChangeIsRefusedWhenItCanNotBeRecorded(): void
    {
        $this->expectLoggedError('the audit log could not be written');
        $admin = $this->admin();
        $name = $this->uniqueName('Kept name ');
        $caseId = $this->createCase($admin, $name);
        $deviceId = $this->addDevice($admin, $caseId, $this->uniqueName('Kept status '));
        $token = $this->token($admin);
        $ct = $this->caseToken($admin, $caseId);
        $before = $this->chainLength();

        $this->withoutAuditFolder(function () use ($admin, $caseId, $deviceId, $token, $ct, $name, $before) {
            $response = $admin->post('submit.php?type=case_update&uid=' . $caseId, array('token' => $token, 'ct' => $ct) + $this->requestDetails('Changed name'));
            $this->assertSame($name, $this->row($caseId)['case_name'], 'The change is not saved without its entry.');
            $this->assertSame($before, $this->chainLength());
            $this->assertNotNull($response->location());
            $this->assertStringContainsString(self::AUDIT_FAILED, $admin->get($response->location())->body);

            $status = $admin->post('submit.php?type=change_device_status&uid=' . $deviceId, array('token' => $token, 'ct' => $ct, 'device_action' => '5'));
            $this->assertSame(array('saved' => false), json_decode($status->body, true));
            $this->assertSame('1', $this->row($deviceId)['device_action']);
        });

        $admin->post('submit.php?type=case_update&uid=' . $caseId, array('token' => $token, 'ct' => $ct) + $this->requestDetails('Changed name'));
        $this->assertSame('Changed name', $this->row($caseId)['case_name'], 'Saved once the audit log can be written again.');
    }

    /** $text as a template prints it. */
    private function assertPageSays(string $text, string $body): void
    {
        $this->assertStringContainsString(htmlspecialchars($text, ENT_QUOTES), $body);
    }

    public function testViewerSaysAnEntryIsSealed(): void
    {
        $admin = $this->admin();
        $this->createCase($admin, $this->uniqueName('Viewed '));
        $row = $this->newestRows(1)[0];

        $page = $admin->get('auditor.php?view=' . $row['file']);

        $this->assertSame(200, $page->status);
        $this->assertPageSays(sprintf(self::SEALED, $row['entry']), $page->body);
        $this->assertStringContainsString('alert-success', $page->body);
    }

    public function testViewerSaysAChangedEntryDoesNotMatch(): void
    {
        $admin = $this->admin();
        $this->createCase($admin, $this->uniqueName('Changed and viewed '));
        $row = $this->newestRows(1)[0];
        $path = kirjuri_audit_entry_path($row['file'], $this->server->dir . '/logs/audit');
        $contents = file_get_contents($path);
        $changed = $contents;
        $changed[strlen($changed) - 3] = ($changed[strlen($changed) - 3] === 'A') ? 'B' : 'A';
        try {
            file_put_contents($path, $changed);
            $page = $admin->get('auditor.php?view=' . $row['file']);
            $this->assertSame(200, $page->status);
            $this->assertPageSays(self::MISMATCH, $page->body);
            $this->assertStringContainsString('alert-danger', $page->body);
        } finally {
            file_put_contents($path, $contents);
        }
    }

    public function testViewerSaysAnOldEntryWasNotRecorded(): void
    {
        $admin = $this->admin();
        $this->createCase($admin, $this->uniqueName('Before the old entry ')); // So that there is a chain.
        $path = $this->server->dir . '/logs/audit/170000/1700000000_OLD2.log';
        @mkdir(dirname($path));
        try {
            file_put_contents($path, encrypt(json_encode(array('request_contents' => array('case_name' => 'An old case'))), $this->auditKey()));
            $page = $admin->get('auditor.php?view=1700000000_OLD2.log');
            $this->assertSame(200, $page->status);
            $this->assertPageSays(self::OLD_UNRECORDED, $page->body);
            $this->assertStringContainsString('An old case', $page->body);
        } finally {
            unlink($path);
            rmdir(dirname($path));
        }
    }

    public function testViewerSaysAnEntryIsNotInTheIndex(): void
    {
        $admin = $this->admin();
        $this->createCase($admin, $this->uniqueName('Before the stray entry '));
        $row = $this->newestRows(1)[0];
        $file = '1700000001_STRAY.log';
        $path = $this->server->dir . '/logs/audit/170000/' . $file;
        @mkdir(dirname($path));
        try {
            file_put_contents($path, kirjuri_audit_seal_entry((int) $row['entry'] + 1, $row['fingerprint'], $file, array('entry' => (int) $row['entry'] + 1), $this->auditKey()));
            $page = $admin->get('auditor.php?view=' . $file);
            $this->assertSame(200, $page->status);
            $this->assertPageSays(self::NOT_INDEXED, $page->body);
        } finally {
            unlink($path);
            rmdir(dirname($path));
        }
    }

    private function head(): array
    {
        return $this->server->pdo()->query('SELECT entry, fingerprint FROM audit_head WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    }

    public function testCaseReportCarriesTheCheckpoint(): void
    {
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Reported '));
        $head = $this->head();
        $before = $this->chainLength();

        $report = $admin->get('case_report.php?case=' . $caseId);

        $this->assertSame(200, $report->status);
        $this->assertStringContainsString('Audit log when this report was made: entry ' . $head['entry'] . ', ', $report->body);
        $this->assertStringContainsString('fingerprint ' . kirjuri_audit_short_fingerprint($head['fingerprint']), $report->body);
        $this->assertSame($before, $this->chainLength(), 'Opening a report writes no entry.');
    }

    public function testBackupStartsWithTheCheckpoint(): void
    {
        $admin = $this->admin();
        $defaults = parse_ini_file(KIRJURI_ROOT . '/conf/settings.conf', true);
        $working = $this->server->dir . '/cache/checkpoint-mysqldump';
        file_put_contents($working, "#!/bin/sh\necho '-- dump of' \"\$5\"\n");
        chmod($working, 0755);
        try {
            $admin->post('submit.php?type=save_settings', array('token' => $this->token($admin),
                'settings' => array('mysqldump_location' => $working) + $defaults['settings'],
                'inv_units' => implode(', ', $defaults['inv_units'])));
            $head = $this->head();

            $response = $admin->get('backup.php');

            $lines = explode("\n", $response->body);
            $this->assertStringStartsWith('-- Kirjuri audit log checkpoint: entry ' . $head['entry'] . ', ', $lines[0]);
            $this->assertStringEndsWith(kirjuri_audit_short_fingerprint($head['fingerprint']), $lines[0]);
            $this->assertStringStartsWith('-- dump of', $lines[1]);
            $this->assertSame((string) strlen($response->body), $response->header('Content-Length'));
        } finally {
            $admin->post('submit.php?type=reset_default_settings', array('token' => $this->token($admin)));
        }
    }

    /** Save the default settings, so that conf/settings.local exists. */
    private function saveDefaultSettings(HttpClient $admin): void
    {
        $defaults = parse_ini_file(KIRJURI_ROOT . '/conf/settings.conf', true);
        $admin->post('submit.php?type=save_settings', array('token' => $this->token($admin), 'settings' => $defaults['settings'],
            'inv_units' => implode(', ', $defaults['inv_units'])));
        $this->assertFileExists($this->server->dir . '/conf/settings.local');
    }

    public function testRestoringTheDefaultSettingsWritesAnEntry(): void
    {
        // Restoring the defaults, which can turn off required two-factor sign-in and the HTTPS settings, removed
        // conf/settings.local with an event log line only.
        $admin = $this->admin();
        $this->saveDefaultSettings($admin);
        $before = $this->newestEntry();

        $admin->post('submit.php?type=reset_default_settings', array('token' => $this->token($admin)));

        $this->assertFileDoesNotExist($this->server->dir . '/conf/settings.local');
        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows);
        $this->assertNull($rows[0]['case_id']);
        $this->assertSame(array('level' => 'Admin', 'description' => 'Default settings restored.'), $this->payload($rows[0])['event']);
    }

    public function testDefaultSettingsAreNotRestoredWhenThatCanNotBeRecorded(): void
    {
        $this->expectLoggedError('the audit log could not be written');
        $admin = $this->admin();
        $this->saveDefaultSettings($admin);
        $token = $this->token($admin);
        try {
            $this->withoutAuditFolder(function () use ($admin, $token) {
                $admin->post('submit.php?type=reset_default_settings', array('token' => $token));
                $this->assertFileExists($this->server->dir . '/conf/settings.local', 'Not restored without its entry.');
            });
        } finally {
            $admin->post('submit.php?type=reset_default_settings', array('token' => $this->token($admin)));
        }
    }

    public function testRefusedMemoWritesNoEntry(): void
    {
        $this->expectLoggedError('which is not in this case');
        $admin = $this->admin();
        $caseId = $this->createCase($admin, $this->uniqueName('Memo case '));
        $otherCase = $this->createCase($admin, $this->uniqueName('Other memo case '));
        $otherDevice = $this->addDevice($admin, $otherCase, $this->uniqueName('Other device '));
        $files = $this->entryFiles();

        $admin->post('submit.php?type=devicememo&returnid=' . $otherDevice, array(
            'token' => $this->token($admin), 'ct' => $this->caseToken($admin, $caseId), 'parent_id' => (string) $caseId,
            'id' => (string) $otherDevice, 'report_notes' => '', 'template_report_notes' => '', 'examiners_notes' => '',
            'device_type' => 'Smartphone', 'device_manuf' => 'Acme', 'device_model' => 'Moved', 'device_size_in_gb' => '1',
            'device_owner' => '', 'device_os' => '', 'device_time_deviation' => '', 'case_request_description' => '',
            'device_item_number' => '1', 'device_document' => '', 'device_identifier' => '', 'device_include_in_report' => '1',
            'device_contains_evidence' => '0'));

        $this->assertSame($files, $this->entryFiles(), 'A refused memo writes no audit entry.');
    }
}
