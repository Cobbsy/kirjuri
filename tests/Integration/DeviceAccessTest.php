<?php

namespace Kirjuri\Tests\Integration;

/**
 * Device actions check access to one case and then act on device UIDs from the request. These
 * pair the user's own case with a device of a case restricted to admins.
 */
final class DeviceAccessTest extends IntegrationTestCase
{
    use AuditEntries;

    private HttpClient $user;
    private int $ownCase;
    private int $ownDevice;
    private int $restrictedCase;
    private int $restrictedDevice;

    protected function setUp(): void
    {
        parent::setUp();
        $username = $this->uniqueName('devuser');
        $this->createUser($username, 'password1', 1);
        $admin = $this->admin();
        $this->ownCase = $this->createCase($admin, $this->uniqueName('Own '));
        $this->ownDevice = $this->addDevice($admin, $this->ownCase, $this->uniqueName('Mine'));
        $this->restrictedCase = $this->createCase($admin, $this->uniqueName('Restricted '), array('case_suspect' => 'Secret'));
        $this->restrictedDevice = $this->addDevice($admin, $this->restrictedCase, $this->uniqueName('Theirs'));
        $admin->post('submit.php?type=case_access&id=' . $this->restrictedCase, array('token' => $this->token($admin),
            'ct' => $this->caseToken($admin, $this->restrictedCase), 'access' => array('admin_only' => 'admin_only')));
        $this->user = $this->login($username, 'password1');
    }

    private function ownTokens(): array
    {
        return array('token' => $this->token($this->user), 'ct' => $this->caseToken($this->user, $this->ownCase));
    }

    public function testDeviceMemoCanNotEditADeviceOfAnotherCase(): void
    {
        $this->expectLoggedError('which is not in this case');
        $this->user->post('submit.php?type=devicememo&returnid=' . $this->restrictedDevice, $this->ownTokens() + array(
                'parent_id' => (string) $this->ownCase, 'id' => (string) $this->restrictedDevice,
                'new_parent_id' => (string) $this->ownCase,
                'report_notes' => '<p>Tampered</p>', 'template_report_notes' => '', 'examiners_notes' => '', 'device_type' => 'Tampered',
                'device_manuf' => '', 'device_model' => '', 'device_size_in_gb' => '1', 'device_owner' => '', 'device_os' => '',
                'device_time_deviation' => '', 'case_request_description' => '', 'device_item_number' => '1', 'device_document' => '',
                'device_identifier' => '', 'device_include_in_report' => '1', 'device_contains_evidence' => '0',
            ));
        $row = $this->row($this->restrictedDevice);
        $this->assertSame('Smartphone', $row['device_type']);
        $this->assertSame((string) $this->restrictedCase, $row['parent_id'], 'The device must not be moved into the attacker\'s case.');
    }

    public function testNewDevicesCanNotBeAttachedToADeviceOfAnotherCase(): void
    {
        // The host UID of a new device was stored unchecked. Its memo then showed the other case's
        // device, and that device's memo listed the new one as its media.
        $theirs = $this->row($this->restrictedDevice)['device_model'];
        $model = $this->uniqueName('Planted');
        $this->user->post('submit.php?type=device', $this->ownTokens() + array(
                'parent_id' => (string) $this->ownCase, 'device_host_id' => (string) $this->restrictedDevice,
                'device_type' => 'Memory card', 'device_manuf' => 'Acme', 'device_model' => $model, 'device_identifier' => '',
                'device_location' => 'Locker', 'device_item_number' => '1', 'device_document' => '', 'device_time_deviation' => '',
                'device_os' => '', 'device_size_in_gb' => '1', 'device_owner' => '', 'case_request_description' => '',
                'device_action' => '1', 'is_removed' => '0',
            ));
        $query = $this->server->pdo()->prepare('SELECT id FROM exam_requests WHERE device_host_id = :host');
        $query->execute(array(':host' => $this->restrictedDevice));
        $this->assertSame(array(), $query->fetchAll(\PDO::FETCH_COLUMN));
        $this->assertSame(1, (int) $this->row($this->ownCase)['case_devicecount'], 'No device was added.');

        // Rows stored that way before, or by an import, are not shown across cases either.
        $this->server->pdo()->exec('UPDATE exam_requests SET device_host_id = ' . $this->restrictedDevice . ' WHERE id = ' . $this->ownDevice);
        $this->assertStringNotContainsString($theirs, $this->user->get('device_memo.php?uid=' . $this->ownDevice)->body);
        $mine = $this->row($this->ownDevice)['device_model'];
        $this->assertStringNotContainsString($mine, $this->admin()->get('device_memo.php?uid=' . $this->restrictedDevice)->body);
    }

    public function testSearchLeavesOutDevicesOfRestrictedCases(): void
    {
        // The search box repeats the term; the device row is what must not appear.
        $model = $this->row($this->restrictedDevice)['device_model'];
        $admin = $this->admin()->get('index.php?search=' . urlencode($model))->body;
        $this->assertStringContainsString('device_memo.php?uid=' . $this->restrictedDevice . '"', $admin);
        $this->assertStringContainsString('SN-' . $model, $admin);
        $user = $this->user->get('index.php?search=' . urlencode($model))->body;
        $this->assertStringNotContainsString('device_memo.php?uid=' . $this->restrictedDevice . '"', $user);
        $this->assertStringNotContainsString('SN-' . $model, $user);
    }

    public function testDetachAndAttachStayWithinTheCase(): void
    {
        $this->server->pdo()->exec('UPDATE exam_requests SET device_host_id = 42 WHERE id = ' . $this->restrictedDevice);
        $this->user->post('submit.php?type=device_detach&uid=' . $this->restrictedDevice . '&returnid=' . $this->ownCase, $this->ownTokens());
        $this->assertSame('42', $this->row($this->restrictedDevice)['device_host_id']);

        $this->user->post('submit.php?type=device_attach&uid=' . $this->ownDevice . '&returnid=' . $this->ownCase, $this->ownTokens() + array('isanta' => (string) $this->restrictedDevice));
        $this->assertSame('0', $this->row($this->ownDevice)['device_host_id'], 'The host must be a device of the same case.');
    }

    public function testAttachingAndDetachingWriteEntries(): void
    {
        // Neither wrote an audit log entry or a case log line.
        $media = $this->addDevice($this->admin(), $this->ownCase, $this->uniqueName('Media'));
        $attach = 'submit.php?type=device_attach&uid=' . $media . '&returnid=' . $this->ownCase;
        $detach = 'submit.php?type=device_detach&uid=' . $media . '&returnid=' . $this->ownCase;
        $before = $this->newestEntry();

        $this->user->post($attach, $this->ownTokens() + array('isanta' => (string) $this->ownDevice));
        $this->assertSame((string) $this->ownDevice, $this->row($media)['device_host_id']);
        $this->user->post($detach, $this->ownTokens());
        $this->assertSame('0', $this->row($media)['device_host_id']);
        // Not attached: nothing changes, so nothing is recorded. (An older update time, so that only the device's host
        // decides whether the row changes.)
        $this->server->pdo()->exec("UPDATE exam_requests SET last_updated = '2020-01-01 00:00:00' WHERE id = " . $media);
        $this->user->post($detach, $this->ownTokens());

        $rows = $this->rowsAfter($before);
        $this->assertSame(array((string) $this->ownCase, (string) $this->ownCase), array_column($rows, 'case_id'));
        $attached = 'Attached device UID' . $media . ' to UID' . $this->ownDevice . '.';
        $detached = 'Detached device UID' . $media . '.';
        $this->assertSame(array('level' => 'Update', 'description' => $attached), $this->payload($rows[0])['event']);
        $this->assertSame(array('level' => 'Update', 'description' => $detached), $this->payload($rows[1])['event']);
        $this->assertSame($attached, $this->caseLogDescription($this->ownCase, $rows[0]['file']));
        $this->assertSame($detached, $this->caseLogDescription($this->ownCase, $rows[1]['file']));
    }

    public function testAttachingIsRefusedWhenItCanNotBeRecorded(): void
    {
        $this->expectLoggedError('the audit log could not be written');
        $media = $this->addDevice($this->admin(), $this->ownCase, $this->uniqueName('Media'));
        $tokens = $this->ownTokens();

        $this->withoutAuditFolder(function () use ($media, $tokens) {
            $this->user->post('submit.php?type=device_attach&uid=' . $media . '&returnid=' . $this->ownCase, $tokens + array('isanta' => (string) $this->ownDevice));
            $this->assertSame('0', $this->row($media)['device_host_id'], 'Not attached without its entry.');
        });
    }

    public function testRemovingAndStatusChangesStayWithinTheCase(): void
    {
        $this->expectLoggedError('out-of-bounds POST request');
        $this->expectLoggedError('Case access token mismatch');
        $this->user->post('submit.php?type=set_removed&uid=' . $this->restrictedDevice . '&returnid=' . $this->ownCase, $this->ownTokens());
        $this->assertSame('0', $this->row($this->restrictedDevice)['is_removed']);
        $this->user->post('submit.php?type=change_device_status&uid=' . $this->restrictedDevice, $this->ownTokens() + array('device_action' => '9'));
        $this->assertSame('1', $this->row($this->restrictedDevice)['device_action']);
    }

    public function testReadOnlyPagesRespectAccessGroups(): void
    {
        $this->expectLoggedError('out-of-bounds POST request');
        // The "move to case" list on the device page listed restricted cases, with their suspects.
        $page = $this->user->get('device_memo.php?uid=' . $this->ownDevice)->body;
        $this->assertStringContainsString('value="' . $this->ownCase . '"', $page);
        $this->assertStringNotContainsString('value="' . $this->restrictedCase . '"', $page);
    }
}
