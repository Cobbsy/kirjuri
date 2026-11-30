<?php
// Examination requests: creating, editing, access groups, notes, status and attachments.
// Included by submit.php, which prepares $_POST and $action; never requested directly.

if (!defined('KIRJURI_ACTION')) {
    http_response_code(404);
    exit;
}

switch ($action) {

case 'case_access':
    $id = filter_numbers($_GET['id']);
    ksess_verify(1);
    ksess_validate($_POST['token']);
    csrf_case_validate($_POST['ct'], $id);
    verify_case_ownership($id);
    if ( (isset($_POST['access']['all_users'])) || (!isset($_POST['access']))) {
        $accessgroup = "";
    }
    elseif (isset($_POST['access']['admin_only'])) {
        $accessgroup = "admin";
    }
    else {
        $accessgroup = implode(";", $_POST['access']);
    }
    kirjuri_audited($kirjuri_database, function () use ($kirjuri_database, $id, $accessgroup) {
        kirjuri_set_case_access_group($kirjuri_database, $id, $accessgroup);
        return array($id, 'Access', 'Access group updated: ' . str_replace(";", ", ", $accessgroup) . ". ");
    }, $_POST);
    header('Location: edit_request.php?case=' . $id . '&tab=access');
    die;

case 'examination_request':
    // Create an examination request.
    ksess_verify(3);
    ksess_validate($_POST['token']);
    if (empty($_POST['case_file_number']) || empty($_POST['case_investigator']) || empty($_POST['case_investigator_unit']) || empty($_POST['case_investigator_tel']) || empty($_POST['case_investigation_lead']) || empty($_POST['case_confiscation_date']) || empty($_POST['case_crime']) || empty($_POST['case_suspect']) || empty($_POST['case_request_description']) || empty($_POST['case_urgency']) || empty($_POST['case_requested_action'])) {
        message('error', 'Fill all required fields.');
        header('Location: add_case.php');
        die;
    }
    $new_case = null;
    kirjuri_audited($kirjuri_database, function () use ($kirjuri_database, &$new_case) {
        $new_case = kirjuri_create_case($kirjuri_database, array(
                'case_name' => $_POST['case_name'],
                'case_file_number' => $_POST['case_file_number'],
                'case_investigator' => $_POST['case_investigator'],
                'case_investigator_unit' => $_POST['case_investigator_unit'],
                'case_investigator_tel' => $_POST['case_investigator_tel'],
                'case_investigation_lead' => $_POST['case_investigation_lead'],
                'case_confiscation_date' => $_POST['case_confiscation_date'],
                'case_crime' => $_POST['case_crime'],
                'classification' => $_POST['classification'],
                'case_suspect' => $_POST['case_suspect'],
                'case_request_description' => $_POST['case_request_description'],
                'case_urgency' => $_POST['case_urgency'],
                'case_urg_justification' => $_POST['case_urg_justification'],
                'case_requested_action' => $_POST['case_requested_action'],
                'case_contains_mob_dev' => $_POST['case_contains_mob_dev'],
                'examiners_notes' => "<b>" . $_SESSION['lang']['passwords'] . "</b>: " . $_POST['examiners_notes'],
            ));
        return array($new_case['id'], 'Add', 'Added examination request ' . $new_case['case_id'] . ' / ' . $_POST['case_name'] . ".");
    }, $_POST);
    $case_id = $new_case['case_id'];
    $new_uid = array('id' => $new_case['id']);
    if (!file_exists('logs/cases/')) {
        mkdir('logs/cases');
    }
    if (!file_exists('logs/cases/uid'. $new_uid['id'])) {
        mkdir('logs/cases/uid'. $new_uid['id']);
    }
    $_SESSION['post_cache'] = '';
    echo kirjuri_render('thankyou.twig', array(
            'case_id' => $case_id,
            'id' => $new_uid['id']
        ));
    die;

case 'case_update':
    // Update examination request.
    ksess_verify(1);
    ksess_validate($_POST['token']);
    $_GET['uid'] = filter_numbers($_GET['uid']);
    csrf_case_validate(posted_case_token(), $_GET['uid']);
    verify_case_ownership($_GET['uid']);
    if (!isset($_POST['phone_investigator'])) {
        $_POST['phone_investigator'] = "-";
    }
    kirjuri_audited($kirjuri_database, function () use ($kirjuri_database) {
        $current_case = kirjuri_find_case($kirjuri_database, $_GET['uid']);
        // Assigning a forensic examiner starts the case; a finished case stays finished.
        $case_status = kirjuri_status_for_examiners($current_case === null ? '1' : $current_case['case_status'], $_POST['forensic_investigator']);
        kirjuri_update_case($kirjuri_database, $_GET['uid'], array(
                'case_name' => $_POST['case_name'],
                'case_file_number' => $_POST['case_file_number'],
                'case_crime' => $_POST['case_crime'],
                'classification' => $_POST['classification'],
                'case_suspect' => $_POST['case_suspect'],
                'case_investigation_lead' => $_POST['case_investigation_lead'],
                'case_investigator' => $_POST['case_investigator'],
                'forensic_investigator' => $_POST['forensic_investigator'],
                'phone_investigator' => $_POST['phone_investigator'],
                'case_investigator_tel' => $_POST['case_investigator_tel'],
                'case_investigator_unit' => $_POST['case_investigator_unit'],
                'case_request_description' => $_POST['case_request_description'],
                'case_confiscation_date' => $_POST['case_confiscation_date'],
                'case_contains_mob_dev' => $_POST['case_contains_mob_dev'],
                'case_status' => $case_status,
                'case_urgency' => $_POST['case_urgency'],
            ));
        return array($_GET['uid'], 'Update', 'Updated request ' . $_POST['case_name'] . ". ");
    }, $_POST);
    $_POST['returnid'] = $_GET['uid'];
    $_SESSION['post_cache'] = '';
    show_saved_succesfully();
    header('Location: edit_request.php?case=' . $_POST['returnid']);
    die;

case 'assign_examiners':
    // The examiners of a new request, from the card on its page. Only they change: the card may have been open
    // while someone else edited the request's details.
    $id = filter_numbers(isset($_GET['uid']) ? $_GET['uid'] : '');
    ksess_verify(1);
    ksess_validate(posted_token());
    csrf_case_validate(posted_case_token(), $id);
    verify_case_ownership($id);
    $forensic = isset($_POST['forensic_investigator']) ? (string) $_POST['forensic_investigator'] : '';
    $phone = isset($_POST['phone_investigator']) ? (string) $_POST['phone_investigator'] : '-'; // submit.php turns an empty one into "-".
    $assigned = kirjuri_audited($kirjuri_database, function () use ($kirjuri_database, $id, $forensic, $phone) {
        if (!kirjuri_assign_examiners($kirjuri_database, $id, $forensic, $phone)) {
            return null;
        }
        return array($id, 'Update', 'Assigned examiners: ' . $forensic . ', ' . $phone . '. ');
    }, $_POST);
    if ($assigned !== null) {
        show_saved_succesfully();
    }
    $_SESSION['post_cache'] = '';
    header('Location: edit_request.php?case=' . $id);
    die;

case 'report_notes':
    // Save case report notes.
    ksess_verify(1);
    ksess_validate($_POST['token']);
    csrf_case_validate($_POST['ct'], $_POST['returnid']);
    verify_case_ownership($_POST['returnid']);
    kirjuri_audited($kirjuri_database, function () use ($kirjuri_database) {
        kirjuri_update_case_notes($kirjuri_database, $_POST['returnid'], 'report_notes', filter_html($_POST['report_notes']));
        return array($_POST['returnid'], 'Update', 'Updated report notes. ');
    }, $_POST);
    $_SESSION['post_cache'] = '';
    message('info', $_SESSION['lang']['report_notes_saved']);
    $_SESSION['message_set'] = true;
    header('Location: edit_request.php?case=' . $_POST['returnid'] . '&tab=report_notes');
    die;

case 'examiners_notes':
    // Save examiners private notes
    ksess_verify(1);
    ksess_validate($_POST['token']);
    csrf_case_validate($_POST['ct'], $_POST['returnid']);
    verify_case_ownership($_POST['returnid']);
    kirjuri_audited($kirjuri_database, function () use ($kirjuri_database) {
        kirjuri_update_case_notes($kirjuri_database, $_POST['returnid'], 'examiners_notes', $_POST['examiners_notes']); // Sanitised by submit.php.
        return array($_POST['returnid'], 'Update', 'Updated examiners notes. ');
    }, $_POST);
    $_SESSION['post_cache'] = '';
    message('info', $_SESSION['lang']['exam_notes_saved']);
    header('Location: edit_request.php?case=' . $_POST['returnid'] . '&tab=examiners_notes');
    die;

case 'set_removed_case':
    // Remove case
    $id = filter_numbers($_POST['remove_exam_request']);
    ksess_verify(1);
    ksess_validate($_POST['token']);
    csrf_case_validate($_POST['ct'], $id);
    verify_case_ownership($id);
    kirjuri_audited($kirjuri_database, function () use ($kirjuri_database, $id) {
        kirjuri_remove_case($kirjuri_database, $id);
        return array($id, 'Remove', 'Removed case UID' . $id . ". ");
    }, $_POST);
    $_SESSION['post_cache'] = '';
    message('info', $_SESSION['lang']['case_removed']);
    header('Location: index.php');
    die;

case 'update_request_status':
    // Set case status
    $id = filter_numbers($_POST['returnid']);
    ksess_verify(1);
    ksess_validate($_POST['token']);
    csrf_case_validate($_POST['ct'], $id);
    verify_case_ownership($id);
    // The page shows the close button only once every device is done; the server holds to that too.
    $steps = $prefs['settings']['device_action_count'] ?? 9;
    if ((string) $_POST['case_status'] === '3' && !kirjuri_case_progress($kirjuri_database, $id, $steps)['all_done']) {
        message('error', $_SESSION['lang']['close_request_devices_not_done']);
        header('Location: edit_request.php?case=' . $id);
        die;
    }
    kirjuri_audited($kirjuri_database, function () use ($kirjuri_database, $id) {
        kirjuri_set_case_status($kirjuri_database, $id, $_POST['case_status']);
        return array($id, 'Update', 'Changed request ' . $id . ' status: ' . $_POST['case_status'] . '. ');
    }, $_POST);
    $_SESSION['post_cache'] = '';
    show_saved_succesfully();
    header('Location: edit_request.php?case=' . $id);
    die;

case 'remove_attachment':
    ksess_verify(1);
    ksess_validate(posted_token());
    $file = kirjuri_find_attachment($kirjuri_database, filter_numbers($_GET['file']));
    if ($file === null) {
        header('Location: index.php');
        die;
    }
    csrf_case_validate(posted_case_token(), $file['request_id']);
    verify_case_ownership($file['request_id']);
    // An entry of its own, which names the upload's entry: the event line used to link to the upload's.
    kirjuri_audited($kirjuri_database, function () use ($kirjuri_database, $file) {
        if (!kirjuri_delete_attachment($kirjuri_database, $file['id'])) {
            return null; // Removed by another request in the meantime.
        }
        return array($file['request_id'], 'Remove', 'Attachment removed: ' . $file['name'] . ', file sha256: ' . $file['hash']);
    }, array_replace($_POST, array('removed_attachment' => array('id' => (int) $file['id'], 'name' => $file['name'], 'size' => (int) $file['size'],
        'sha256' => $file['hash'], 'upload_entry' => $file['attr_1'])))); // Not a posted field of the same name.
    header('Location: edit_request.php?case=' . $file['request_id']);
    die;
}
