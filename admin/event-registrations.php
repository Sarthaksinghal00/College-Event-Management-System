<?php
require_once '../includes/config.php';
require_once '../includes/student_api.php';
require_once '../includes/fest_context.php';
require_once '../includes/participant_id_helper.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../admin-access.php");
    exit();
}
ensureFestContextTables($conn);
$currentFest = currentEventFest($conn);
$currentFestId = currentEventFestId($conn);
participantIdsEnsureTables($conn);
participantBackfillSubmissionCodes($conn);

$adminRegistrationMessage = (string) ($_SESSION['admin_registration_flash_message'] ?? '');
$adminRegistrationError = (string) ($_SESSION['admin_registration_flash_error'] ?? '');
unset($_SESSION['admin_registration_flash_message'], $_SESSION['admin_registration_flash_error']);

$branchOptions = [
    'Computer Science & Engineering (CSE)',
    'CSE (AI & ML)',
    'CSE (Data Science)',
    'Information Technology (IT)',
    'Electronics & Communication Engineering (ECE)',
    'Electrical & Electronics Engineering (EEE)',
    'Mechanical Engineering (ME)',
    'B.Pharm (Pharmacy)',
    'BCA (Computer Applications)',
    'MCA',
    'BBA',
    'MBA',
];

$collegeOptions = [
    'SRMS CET',
    'SRMS CETR',
    'SRMS IMS',
    'SRMS Nursing',
    'SRMS Allied Health',
];

function adminRegistrationClean(mixed $value, int $maxLength = 180): string
{
    $value = trim(preg_replace('/\s+/', ' ', (string) $value) ?? '');
    return substr($value, 0, $maxLength);
}

function adminRegistrationOptionValue(mixed $value, array $allowedOptions, int $maxLength = 180): string
{
    $value = adminRegistrationClean($value, $maxLength);
    return in_array($value, $allowedOptions, true) ? $value : '';
}

function getEventMetaMap(mysqli $conn): array
{
    $map = [];
    $festId = currentEventFestId($conn);
    $result = $conn->query("SELECT id, event_id_unique, event_name, event_type, start_date FROM events WHERE fest_id = " . (int) $festId);

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $map[strtoupper(trim((string) $row['event_name']))] = $row;
        }
    }

    return $map;
}

function adminRegistrationEvents(mysqli $conn): array
{
    $events = [];
    $festId = currentEventFestId($conn);
    if ($festId <= 0 || !tableExists($conn, 'events')) {
        return $events;
    }

    $result = $conn->query(
        "SELECT id, event_id_unique, event_name, event_type, team_size
         FROM events
         WHERE fest_id = " . (int) $festId . "
         ORDER BY start_date ASC, id DESC"
    );

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $events[] = $row;
        }
    }

    return $events;
}

function buildApiRegistrations(array $eventMap): array
{
    $registrations = [];
    $counter = 1;

    foreach (getStudentApiStudents() as $student) {
        $eventKey = strtoupper(trim((string) ($student['event_name'] ?? '')));
        $event = $eventMap[$eventKey] ?? null;
        if (!$event) {
            continue;
        }
        $registrations[] = [
            'id' => $counter++,
            'event_id_unique' => $event['event_id_unique'] ?? '',
            'event_name' => $student['event_name'] ?? '',
            'event_type' => $event['event_type'] ?? 'single',
            'student_id_unique' => $student['student_id_unique'] ?? '',
            'full_name' => $student['full_name'] ?? '',
            'email' => $student['email'] ?? '',
            'mobile' => $student['phone'] ?? '',
            'roll_number' => $student['roll_number'] ?? '',
            'college_name' => '',
            'department' => $student['department'] ?? '',
            'team_name' => '',
            'team_members' => '',
            'registration_date' => date('Y-m-d H:i:s'),
            'status' => 'registered',
            'source' => 'API',
        ];
    }

    foreach (fetchApiJson(defined('TEAM_API_URL') ? TEAM_API_URL : '') as $team) {
        if (!is_array($team) || !isset($team['members']) || !is_array($team['members'])) {
            continue;
        }

        $eventName = trim((string) ($team['event'] ?? ''));
        $eventKey = strtoupper($eventName);
        $event = $eventMap[$eventKey] ?? null;
        if (!$event) {
            continue;
        }
        $teamId = trim((string) ($team['team_id'] ?? ''));

        foreach ($team['members'] as $member) {
            if (!is_array($member)) {
                continue;
            }

            $student = normalizeStudentApiRecord($member);
            $registrations[] = [
                'id' => $counter++,
                'event_id_unique' => $event['event_id_unique'] ?? '',
                'event_name' => $eventName,
                'event_type' => $event['event_type'] ?? 'team',
                'student_id_unique' => $student['student_id_unique'] ?? '',
                'full_name' => $student['full_name'] ?? '',
                'email' => $student['email'] ?? '',
                'mobile' => $student['phone'] ?? '',
                'roll_number' => $student['roll_number'] ?? '',
                'college_name' => '',
                'department' => $student['department'] ?? '',
                'team_name' => $teamId,
                'team_members' => '',
                'registration_date' => date('Y-m-d H:i:s'),
                'status' => 'registered',
                'source' => 'API',
            ];
        }
    }

    return $registrations;
}

function buildFormRegistrations(mysqli $conn): array
{
    if (!tableExists($conn, 'registration_submissions')) {
        return [];
    }

    $registrations = [];
    $festId = currentEventFestId($conn);
    $result = $conn->query(
        "SELECT rs.*, e.event_id_unique
         FROM registration_submissions rs
         LEFT JOIN events e ON e.id = rs.event_id
         WHERE e.fest_id = " . (int) $festId . "
         ORDER BY rs.id DESC"
    );

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $registrations[] = [
                'id' => (int) ($row['id'] ?? 0),
                'event_id_unique' => $row['event_id_unique'] ?? '',
                'event_name' => $row['event_name'] ?? '',
                'event_type' => $row['event_type'] ?? 'single',
                'student_id_unique' => ($row['participant_code'] ?? '') !== '' ? $row['participant_code'] : ($row['roll_number'] ?? ''),
                'full_name' => $row['full_name'] ?? '',
                'email' => $row['email'] ?? '',
                'mobile' => $row['mobile'] ?? '',
                'roll_number' => $row['roll_number'] ?? '',
                'college_name' => $row['college_name'] ?? '',
                'department' => $row['branch'] ?? '',
                'team_name' => $row['team_name'] ?? '',
                'team_members' => $row['team_members'] ?? '',
                'registration_date' => $row['created_at'] ?? '',
                'status' => $row['status'] ?? 'registered',
                'source' => (int) ($row['form_id'] ?? 0) === 0 ? 'Admin' : 'Form',
            ];
        }
    }

    return $registrations;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_register_student'])) {
    $adminEvents = adminRegistrationEvents($conn);
    $selectedEventId = (int) ($_POST['event_id'] ?? 0);
    $selectedEvent = null;
    foreach ($adminEvents as $eventOption) {
        if ((int) ($eventOption['id'] ?? 0) === $selectedEventId) {
            $selectedEvent = $eventOption;
            break;
        }
    }

    $fullName = adminRegistrationClean($_POST['full_name'] ?? '', 150);
    $branch = adminRegistrationOptionValue($_POST['branch'] ?? '', $branchOptions, 120);
    $mobile = adminRegistrationClean($_POST['mobile'] ?? '', 30);
    $rollNumber = adminRegistrationClean($_POST['roll_number'] ?? '', 80);
    $email = strtolower(adminRegistrationClean($_POST['email'] ?? '', 150));
    $collegeName = adminRegistrationOptionValue($_POST['college_name'] ?? '', $collegeOptions, 180);

    $eventId = (int) ($selectedEvent['id'] ?? 0);
    $eventName = (string) ($selectedEvent['event_name'] ?? '');
    $eventType = (string) ($selectedEvent['event_type'] ?? 'single');
    $teamSize = max(1, (int) ($selectedEvent['team_size'] ?? 1));
    $isTeamEvent = strtolower($eventType) === 'team';
    $teamMemberCount = max(0, $teamSize - 1);
    $teamMemberInputs = [];

    for ($i = 1; $i <= $teamMemberCount; $i++) {
        $teamMemberInputs[] = [
            'name' => adminRegistrationClean($_POST['team_member_name_' . $i] ?? '', 150),
            'email' => strtolower(adminRegistrationClean($_POST['team_member_email_' . $i] ?? '', 150)),
            'mobile' => adminRegistrationClean($_POST['team_member_mobile_' . $i] ?? '', 30),
            'roll_number' => adminRegistrationClean($_POST['team_member_roll_number_' . $i] ?? '', 80),
        ];
    }

    $teamMemberSummary = [];
    foreach ($teamMemberInputs as $index => $teamMemberInput) {
        if (
            $teamMemberInput['name'] === ''
            && $teamMemberInput['email'] === ''
            && $teamMemberInput['mobile'] === ''
            && $teamMemberInput['roll_number'] === ''
        ) {
            continue;
        }

        $teamMemberSummary[] = 'Member ' . ($index + 1)
            . ': ' . $teamMemberInput['name']
            . ' | Roll: ' . $teamMemberInput['roll_number']
            . ' | Mobile: ' . $teamMemberInput['mobile']
            . ' | Email: ' . $teamMemberInput['email'];
    }
    $teamMembers = implode("\n", $teamMemberSummary);

    if ($currentFestId <= 0) {
        $_SESSION['admin_registration_flash_error'] = 'Please select a fest first.';
    } elseif ($fullName === '' || $branch === '' || $mobile === '' || $rollNumber === '' || $email === '' || $collegeName === '') {
        $_SESSION['admin_registration_flash_error'] = 'Please fill all required student fields.';
    } elseif ($eventId <= 0) {
        $_SESSION['admin_registration_flash_error'] = 'Please select an event.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['admin_registration_flash_error'] = 'Please enter a valid email address.';
    } elseif ($isTeamEvent) {
        foreach ($teamMemberInputs as $teamMemberInput) {
            if (
                $teamMemberInput['name'] === ''
                || $teamMemberInput['email'] === ''
                || $teamMemberInput['mobile'] === ''
                || $teamMemberInput['roll_number'] === ''
            ) {
                $_SESSION['admin_registration_flash_error'] = 'Please fill all team member details for this team event.';
                break;
            }
            if (!filter_var($teamMemberInput['email'], FILTER_VALIDATE_EMAIL)) {
                $_SESSION['admin_registration_flash_error'] = 'Please enter valid team member email addresses.';
                break;
            }
        }
    }

    if (!isset($_SESSION['admin_registration_flash_error']) || $_SESSION['admin_registration_flash_error'] === '') {
        $checkStmt = $conn->prepare(
            "SELECT id
             FROM registration_submissions
             WHERE event_id = ? AND (email = ? OR mobile = ? OR roll_number = ?)
             LIMIT 1"
        );

        if ($checkStmt) {
            $checkStmt->bind_param("isss", $eventId, $email, $mobile, $rollNumber);
            if ($checkStmt->execute()) {
                $checkResult = $checkStmt->get_result();
                if ($checkResult instanceof mysqli_result && $checkResult->num_rows > 0) {
                    $_SESSION['admin_registration_flash_error'] = 'This student is already registered for the selected event.';
                }
            } else {
                $_SESSION['admin_registration_flash_error'] = 'Registration duplicate check failed. Please try again.';
            }
            $checkStmt->close();
        } else {
            $_SESSION['admin_registration_flash_error'] = 'Registration duplicate check is not available right now.';
        }
    }

    if (!isset($_SESSION['admin_registration_flash_error']) || $_SESSION['admin_registration_flash_error'] === '') {
        $participantCode = participantResolveCode($conn, $currentFestId, $eventType, $email, $mobile, $rollNumber);
        $teamName = $isTeamEvent ? 'Team of ' . $fullName : '';
        $status = 'registered';
        $formId = 0;

        $stmt = $conn->prepare(
            "INSERT INTO registration_submissions
             (form_id, event_id, event_name, event_type, participant_code, full_name, branch, mobile, roll_number, email, college_name, team_name, team_members, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        if ($stmt) {
            $stmt->bind_param(
                "iissssssssssss",
                $formId,
                $eventId,
                $eventName,
                $eventType,
                $participantCode,
                $fullName,
                $branch,
                $mobile,
                $rollNumber,
                $email,
                $collegeName,
                $teamName,
                $teamMembers,
                $status
            );

            if ($stmt->execute()) {
                $updateStmt = $conn->prepare("UPDATE events SET registered_count = registered_count + 1 WHERE id = ?");
                if ($updateStmt) {
                    $updateStmt->bind_param("i", $eventId);
                    $updateStmt->execute();
                    $updateStmt->close();
                }
                $_SESSION['admin_registration_flash_message'] = 'Student registered successfully.' . ($participantCode !== '' ? ' Student ID: ' . $participantCode : '');
            } else {
                $_SESSION['admin_registration_flash_error'] = 'Student registration could not be saved.';
            }
            $stmt->close();
        } else {
            $_SESSION['admin_registration_flash_error'] = 'Admin registration form is not available right now.';
        }
    }

    header('Location: event-registrations.php');
    exit();
}

$eventMap = getEventMetaMap($conn);
$adminEvents = adminRegistrationEvents($conn);
$registrations = array_merge(buildFormRegistrations($conn), buildApiRegistrations($eventMap));
$total_registrations = count($registrations);
$active_registrations = count(array_filter($registrations, static fn(array $row): bool => $row['status'] === 'registered'));
$cancelled_registrations = count(array_filter($registrations, static fn(array $row): bool => $row['status'] === 'cancelled'));
$unique_events = count(array_unique(array_filter(array_map(static fn(array $row): string => $row['event_name'], $registrations))));

if (isset($_GET['download']) && $_GET['download'] === 'excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename=event-registrations-' . date('Y-m-d') . '.xls');
    echo "\xEF\xBB\xBF";
    ?>
    <html>
    <head>
        <meta charset="UTF-8">
        <style>
            body { font-family: Arial, sans-serif; }
            table { border-collapse: collapse; width: 100%; }
            th, td { border: 1px solid #cbd5e1; padding: 10px; text-align: left; vertical-align: top; }
            th { background: #5b67d8; color: #ffffff; font-weight: bold; }
            tr:nth-child(even) td { background: #f8faff; }
            .title { font-size: 20px; font-weight: bold; margin-bottom: 8px; }
            .meta { margin-bottom: 16px; color: #334155; }
        </style>
    </head>
    <body>
        <div class="title">Event Registrations</div>
        <div class="meta">Fest: <?php echo htmlspecialchars($currentFest ? festLabel($currentFest) : 'No fest selected'); ?> | Exported: <?php echo date('Y-m-d H:i:s'); ?></div>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Event ID</th>
                    <th>Event Name</th>
                    <th>Type</th>
                    <th>Student ID</th>
                    <th>Student Name</th>
                    <th>Branch</th>
                    <th>Mobile</th>
                    <th>Roll Number</th>
                    <th>Email</th>
                    <th>College</th>
                    <th>Team Name</th>
                    <th>Team Members</th>
                    <th>Registered</th>
                    <th>Status</th>
                    <th>Source</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($registrations as $index => $reg): ?>
                    <tr>
                        <td><?php echo (int) ($index + 1); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['event_id_unique'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['event_name'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['event_type'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['student_id_unique'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['full_name'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['department'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['mobile'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['roll_number'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['email'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['college_name'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['team_name'] ?? '')); ?></td>
                        <td><?php echo nl2br(htmlspecialchars((string) ($reg['team_members'] ?? ''))); ?></td>
                        <td><?php echo htmlspecialchars(trim((string) ($reg['registration_date'] ?? '')) !== '' ? date('M d, Y', strtotime((string) $reg['registration_date'])) : '-'); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['status'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string) ($reg['source'] ?? '')); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Registrations - Admin Panel</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/searchable-select.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        .event-registrations-page {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }

        .event-registrations-page .navbar,
        .event-registrations-page .container {
            max-width: none;
            width: 100%;
        }

        .event-registrations-page {
            overflow-x: hidden;
        }

        .event-registrations-page .navbar {
            padding: 0 32px;
        }

        .event-registrations-page .container {
            padding: 20px 32px;
        }

        .event-registrations-page .dashboard {
            align-items: flex-start;
            width: 100%;
        }

        .event-registrations-page .sidebar {
            flex: 0 0 250px;
        }

        .event-registrations-page .main-content {
            flex: 1 1 0;
            min-width: 0;
            width: auto;
            overflow: hidden;
        }

        .header, .filter-bar, .table-container, .breadcrumb, .stat-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        .breadcrumb, .header, .filter-bar { padding: 20px; margin-bottom: 20px; }
        .breadcrumb a { color: #667eea; text-decoration: none; }
        .header h1 { color: #333; margin-bottom: 10px; }
        .header p { color: #666; }
        .header-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .header-actions {
            display: flex;
            justify-content: flex-end;
            align-items: center;
        }
        .header-action-btn {
            padding: 10px 18px;
            background: #4f46e5;
            color: #fff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            text-decoration: none;
            display: inline-block;
        }
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .stat-card { padding: 20px; text-align: center; }
        .number { font-size: 2.5em; font-weight: bold; color: #667eea; margin-bottom: 5px; }
        .label { color: #666; font-size: 0.9em; }
        .filter-bar {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .filter-bar input, .filter-bar select {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 0.95em;
        }
        .admin-register-panel {
            display: none;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            padding: 20px;
            margin-bottom: 20px;
        }
        .admin-register-panel.open {
            display: block;
        }
        .admin-register-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(220px, 1fr));
            gap: 14px;
        }
        .admin-register-grid .full {
            grid-column: 1 / -1;
        }
        .admin-register-panel input,
        .admin-register-panel select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #d7dcf3;
            border-radius: 8px;
            font-size: 0.95em;
        }
        .admin-register-panel label {
            display: block;
            color: #334155;
            font-weight: 600;
            margin-bottom: 6px;
        }
        .admin-register-actions {
            margin-top: 16px;
        }
        .admin-register-submit {
            padding: 10px 18px;
            background: #16a34a;
            color: #fff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
        }
        .admin-team-member-card {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px;
            background: #f8faff;
            margin-bottom: 12px;
        }
        .admin-team-member-card h4 {
            margin-bottom: 12px;
            color: #334155;
        }
        .admin-team-member-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(220px, 1fr));
            gap: 12px;
        }
        .filter-bar input { flex: 1; min-width: 200px; }
        .filter-bar button {
            padding: 8px 20px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }
        .filter-link-btn {
            padding: 8px 20px;
            background: #667eea;
            color: white;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.95em; }
        thead { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #eee; }
        tbody tr:hover { background: #f9f9f9; }
        .event-id, .student-id { font-weight: bold; font-family: 'Courier New', monospace; font-size: 0.85em; }
        .event-id { color: #667eea; }
        .student-id { color: #764ba2; }
        .event-type-badge, .status-badge, .department-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 15px;
            font-size: 0.85em;
            font-weight: 500;
        }
        .event-type-badge.team { background: #e8f5e9; color: #2e7d32; }
        .event-type-badge.single { background: #f3e5f5; color: #6a1b9a; }
        .status-badge.registered { background: #d4edda; color: #155724; }
        .status-badge.cancelled { background: #f8d7da; color: #721c24; }
        .department-badge { background: #e3f2fd; color: #1976d2; }
        .team-name { font-style: italic; color: #555; }
        .no-team-name { color: #999; font-size: 0.9em; }
        .btn-back {
            background: #6c757d;
            color: white;
            padding: 10px 20px;
            display: inline-block;
            margin-top: 30px;
            text-decoration: none;
            border-radius: 5px;
        }
        .empty-state { text-align: center; padding: 40px; color: #666; }
        .team-members-trigger {
            border: none;
            border-radius: 999px;
            background: #eef2ff;
            color: #4f46e5;
            cursor: pointer;
            font-size: 0.85em;
            font-weight: 600;
            padding: 7px 12px;
        }
        .team-members-trigger:hover {
            background: #dfe7ff;
        }
        .team-members-modal {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            z-index: 1000;
        }
        .team-members-modal.open {
            display: flex;
        }
        .team-members-dialog {
            width: min(680px, 100%);
            max-height: 85vh;
            overflow: auto;
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 20px 48px rgba(15, 23, 42, 0.28);
            padding: 22px;
        }
        .team-members-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
        }
        .team-members-header h3 {
            color: #1f2937;
            font-size: 1.1rem;
        }
        .team-members-close {
            border: none;
            background: #f1f5f9;
            color: #334155;
            border-radius: 999px;
            cursor: pointer;
            font-size: 0.9em;
            font-weight: 700;
            padding: 8px 12px;
        }
        .team-members-content {
            color: #334155;
            line-height: 1.6;
            white-space: pre-wrap;
            word-break: break-word;
            background: #f8faff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px;
        }
        @media (max-width: 768px) {
            .event-registrations-page .container {
                padding: 16px;
            }

            .event-registrations-page .dashboard {
                flex-direction: column;
            }

            .event-registrations-page .sidebar {
                flex: 1 1 auto;
                width: 100%;
            }

            .event-registrations-page .main-content {
                width: 100%;
            }

            .filter-bar { flex-direction: column; }
            table { font-size: 0.85em; }
            th, td { padding: 8px 10px; }
            .admin-register-grid,
            .admin-team-member-grid { grid-template-columns: 1fr; }
            .header-actions { width: 100%; justify-content: flex-start; }
        }
    </style>
</head>
<body class="admin-panel-page event-registrations-page">
    <header>
        <div class="navbar">
            <div class="brand">Event Management System</div>
            <div style="display: flex; gap: 20px; align-items: center;">
                <?php echo adminFestBadge($conn); ?>
                <span>Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                <a href="../includes/logout.php" class="logout-btn">Logout</a>
            </div>
        </div>
    </header>

    <div class="container">
        <div class="dashboard">
            <aside class="sidebar">
                <h3>Menu</h3>
                <ul>
                    <li><a href="dashboard.php">Dashboard</a></li>

                    <li><hr style="margin: 15px 0; border: none; border-top: 1px solid #ddd;"></li>

                    <li><strong style="padding: 10px 0; display: block; color: #667eea;">Events</strong></li>
                    <li><a href="events-v2.php">Event List</a></li>

                    <li><hr style="margin: 15px 0; border: none; border-top: 1px solid #ddd;"></li>

                    <li><strong style="padding: 10px 0; display: block; color: #667eea;">Registrations</strong></li>
                    <li><a href="event-registrations.php" class="active">All Event Registrations</a></li>
                    <li><a href="registration-form.php">Create Registration Form</a></li>

                    <li><hr style="margin: 15px 0; border: none; border-top: 1px solid #ddd;"></li>

                    <li><strong style="padding: 10px 0; display: block; color: #667eea;">Users</strong></li>
                    <li><a href="faculty.php">Manage Faculty</a></li>
                    <li><a href="faculty-involvement.php">Faculty Involvement</a></li>
                    <li><a href="hod.php">HOD List</a></li>
                    <li><a href="students-list.php">All Students</a></li>

                    <li><hr style="margin: 15px 0; border: none; border-top: 1px solid #ddd;"></li>

                    <li><strong style="padding: 10px 0; display: block; color: #667eea;">Other</strong></li>
                    <li><a href="judges-list.php">Judges List</a></li>
                    <li><a href="judgments.php">Judgment List</a></li>
                    <li><a href="evaluation-results.php">Evaluation Results</a></li>
                    <li><a href="contact.php">Contact Messages</a></li>
                </ul>
            </aside>

            <main class="main-content">
                <div class="breadcrumb">
                    <a href="dashboard.php">Admin Dashboard</a> / Event Registrations
                </div>

                <div class="header">
                    <div class="header-top">
                        <div>
                            <h1>Event Registrations</h1>
                            <p style="display:inline-block;margin:0 0 10px;padding:7px 12px;border-radius:999px;background:#eef2ff;color:#4f46e5;font-weight:700;">
                                Current Fest: <?php echo htmlspecialchars($currentFest ? festLabel($currentFest) : 'No fest selected'); ?>
                            </p>
                        </div>
                        <div class="header-actions">
                            <button type="button" id="openAdminRegisterBtn" class="header-action-btn">Admin Register Student</button>
                        </div>
                    </div>
                </div>

                <?php if ($adminRegistrationMessage !== ''): ?>
                    <div class="header" style="margin-bottom:20px; border-left:4px solid #16a34a;">
                        <p style="color:#166534; font-weight:600;"><?php echo htmlspecialchars($adminRegistrationMessage); ?></p>
                    </div>
                <?php endif; ?>

                <?php if ($adminRegistrationError !== ''): ?>
                    <div class="header" style="margin-bottom:20px; border-left:4px solid #dc2626;">
                        <p style="color:#991b1b; font-weight:600;"><?php echo htmlspecialchars($adminRegistrationError); ?></p>
                    </div>
                <?php endif; ?>

                <div id="adminRegisterPanel" class="admin-register-panel">
                    <h3 style="margin-bottom:16px; color:#1f2937;">Register Student By Admin</h3>
                    <form method="POST">
                        <input type="hidden" name="admin_register_student" value="1">
                        <div class="admin-register-grid">
                            <div>
                                <label for="admin_full_name">Student Name *</label>
                                <input type="text" id="admin_full_name" name="full_name" required>
                            </div>
                            <div>
                                <label for="admin_branch">Branch *</label>
                                <select id="admin_branch" name="branch" required>
                                    <option value="">Select Branch</option>
                                    <?php foreach ($branchOptions as $branchOption): ?>
                                        <option value="<?php echo htmlspecialchars($branchOption); ?>"><?php echo htmlspecialchars($branchOption); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="admin_mobile">Mobile *</label>
                                <input type="text" id="admin_mobile" name="mobile" required>
                            </div>
                            <div>
                                <label for="admin_roll_number">Roll Number *</label>
                                <input type="text" id="admin_roll_number" name="roll_number" required>
                            </div>
                            <div>
                                <label for="admin_email">Email *</label>
                                <input type="email" id="admin_email" name="email" required>
                            </div>
                            <div>
                                <label for="admin_college_name">College Name *</label>
                                <select id="admin_college_name" name="college_name" required>
                                    <option value="">Select College</option>
                                    <?php foreach ($collegeOptions as $collegeOption): ?>
                                        <option value="<?php echo htmlspecialchars($collegeOption); ?>"><?php echo htmlspecialchars($collegeOption); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="full">
                                <label for="admin_event_id">Event *</label>
                                <select id="admin_event_id" name="event_id" required>
                                    <option value="">Select Event</option>
                                    <?php foreach ($adminEvents as $eventOption): ?>
                                        <option
                                            value="<?php echo (int) ($eventOption['id'] ?? 0); ?>"
                                            data-event-type="<?php echo htmlspecialchars((string) ($eventOption['event_type'] ?? 'single')); ?>"
                                            data-team-size="<?php echo max(1, (int) ($eventOption['team_size'] ?? 1)); ?>"
                                        >
                                            <?php echo htmlspecialchars(trim((string) (($eventOption['event_id_unique'] ?? '') . ' - ' . ($eventOption['event_name'] ?? '') . ' (' . ($eventOption['event_type'] ?? 'single') . ')'))); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="full" id="adminTeamMembersWrap" style="display:none;">
                                <label>Team Member Details *</label>
                                <div id="adminTeamMemberInputs"></div>
                            </div>
                        </div>
                        <div class="admin-register-actions">
                            <button type="submit" class="admin-register-submit">Register Student</button>
                        </div>
                    </form>
                </div>

                <div class="stats">
                    <div class="stat-card">
                        <div class="number"><?php echo $total_registrations; ?></div>
                        <div class="label">Total Registrations</div>
                    </div>
                    <div class="stat-card">
                        <div class="number"><?php echo $active_registrations; ?></div>
                        <div class="label">Active Registrations</div>
                    </div>
                    <div class="stat-card">
                        <div class="number"><?php echo $cancelled_registrations; ?></div>
                        <div class="label">Cancelled</div>
                    </div>
                    <div class="stat-card">
                        <div class="number"><?php echo $unique_events; ?></div>
                        <div class="label">Events</div>
                    </div>
                </div>

                <?php if ($total_registrations > 0): ?>
                    <div class="filter-bar">
                        <input type="text" id="searchInput" placeholder="Search by event, name, mobile, roll number, email, or college..." onkeyup="filterTable()">
                        <select id="statusFilter" onchange="filterTable()" data-searchable data-search-placeholder="Search statuses...">
                            <option value="">All Statuses</option>
                            <option value="registered">Registered</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                        <select id="typeFilter" onchange="filterTable()" data-searchable data-search-placeholder="Search event types...">
                            <option value="">All Types</option>
                            <option value="team">Team Event</option>
                            <option value="single">Single Event</option>
                        </select>
                        <a href="event-registrations.php?download=excel" class="filter-link-btn">Export Excel</a>
                    </div>

                    <div class="table-container">
                        <table id="registrationTable">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Event ID</th>
                                    <th>Event Name</th>
                                    <th>Type</th>
                                    <th>Student ID</th>
                                    <th>Student Name</th>
                                    <th>Branch</th>
                                    <th>Mobile</th>
                                    <th>Roll Number</th>
                                    <th>Email</th>
                                    <th>College</th>
                                    <th>Team Name</th>
                                    <th>Team Members</th>
                                    <th>Registered</th>
                                    <th>Status</th>
                                    <th>Source</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $counter = 1; foreach ($registrations as $reg): ?>
                                    <tr>
                                        <td><?php echo $counter++; ?></td>
                                        <td><span class="event-id"><?php echo htmlspecialchars($reg['event_id_unique']); ?></span></td>
                                        <td><strong><?php echo htmlspecialchars($reg['event_name']); ?></strong></td>
                                        <td>
                                            <span class="event-type-badge <?php echo htmlspecialchars($reg['event_type']); ?>">
                                                <?php echo $reg['event_type'] === 'team' ? 'Team' : 'Single'; ?>
                                            </span>
                                        </td>
                                        <td><span class="student-id"><?php echo htmlspecialchars($reg['student_id_unique']); ?></span></td>
                                        <td><strong><?php echo htmlspecialchars($reg['full_name']); ?></strong></td>
                                        <td><span class="department-badge"><?php echo htmlspecialchars($reg['department']); ?></span></td>
                                        <td><?php echo htmlspecialchars($reg['mobile'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($reg['roll_number'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($reg['email'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($reg['college_name'] ?? ''); ?></td>
                                        <td>
                                            <?php if ($reg['event_type'] === 'team' && $reg['team_name'] !== ''): ?>
                                                <span class="team-name"><?php echo htmlspecialchars($reg['team_name']); ?></span>
                                            <?php else: ?>
                                                <span class="no-team-name">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php $teamMembersText = trim((string) ($reg['team_members'] ?? '')); ?>
                                            <?php if ($teamMembersText !== ''): ?>
                                                <button
                                                    type="button"
                                                    class="team-members-trigger"
                                                    data-team-title="<?php echo htmlspecialchars((string) ($reg['team_name'] !== '' ? $reg['team_name'] : $reg['full_name'] . ' Team')); ?>"
                                                    data-team-members="<?php echo htmlspecialchars($teamMembersText); ?>"
                                                >
                                                    View Details
                                                </button>
                                            <?php else: ?>
                                                <span class="no-team-name">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars(trim((string) ($reg['registration_date'] ?? '')) !== '' ? date('M d, Y', strtotime((string) $reg['registration_date'])) : '-'); ?></td>
                                        <td>
                                            <span class="status-badge <?php echo htmlspecialchars($reg['status']); ?>">
                                                <?php echo htmlspecialchars(ucfirst($reg['status'])); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($reg['source'] ?? ''); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <div class="empty-state">
                            <p>No event registrations found yet.</p>
                        </div>
                    </div>
                <?php endif; ?>

                <a href="dashboard.php" class="btn-back">Back to Dashboard</a>
            </main>
        </div>
    </div>

    <div id="teamMembersModal" class="team-members-modal" aria-hidden="true">
        <div class="team-members-dialog">
            <div class="team-members-header">
                <h3 id="teamMembersTitle">Team Members</h3>
                <button type="button" class="team-members-close" id="teamMembersClose">Close</button>
            </div>
            <div id="teamMembersContent" class="team-members-content"></div>
        </div>
    </div>

    <script src="../assets/js/searchable-select.js"></script>
    <script>
        const teamMembersModal = document.getElementById('teamMembersModal');
        const teamMembersTitle = document.getElementById('teamMembersTitle');
        const teamMembersContent = document.getElementById('teamMembersContent');
        const teamMembersClose = document.getElementById('teamMembersClose');
        const openAdminRegisterBtn = document.getElementById('openAdminRegisterBtn');
        const adminRegisterPanel = document.getElementById('adminRegisterPanel');
        const adminEventSelect = document.getElementById('admin_event_id');
        const adminTeamMembersWrap = document.getElementById('adminTeamMembersWrap');
        const adminTeamMemberInputs = document.getElementById('adminTeamMemberInputs');

        function openTeamMembersModal(title, content) {
            if (!teamMembersModal || !teamMembersTitle || !teamMembersContent) {
                return;
            }

            teamMembersTitle.textContent = title || 'Team Members';
            teamMembersContent.textContent = content || '-';
            teamMembersModal.classList.add('open');
            teamMembersModal.setAttribute('aria-hidden', 'false');
        }

        function closeTeamMembersModal() {
            if (!teamMembersModal) {
                return;
            }

            teamMembersModal.classList.remove('open');
            teamMembersModal.setAttribute('aria-hidden', 'true');
        }

        function renderAdminTeamMembers() {
            if (!adminEventSelect || !adminTeamMembersWrap || !adminTeamMemberInputs) {
                return;
            }

            const selectedOption = adminEventSelect.options[adminEventSelect.selectedIndex];
            const eventType = selectedOption ? (selectedOption.getAttribute('data-event-type') || 'single') : 'single';
            const teamSize = selectedOption ? parseInt(selectedOption.getAttribute('data-team-size') || '1', 10) : 1;

            if (eventType !== 'team') {
                adminTeamMembersWrap.style.display = 'none';
                adminTeamMemberInputs.innerHTML = '';
                return;
            }

            adminTeamMembersWrap.style.display = '';
            const memberCount = Math.max(0, (teamSize || 1) - 1);
            let html = '';

            for (let i = 1; i <= memberCount; i++) {
                html += '<div class="admin-team-member-card">';
                html += '<h4>Team Member ' + i + '</h4>';
                html += '<div class="admin-team-member-grid">';
                html += '<input type="text" name="team_member_name_' + i + '" placeholder="Name" required>';
                html += '<input type="email" name="team_member_email_' + i + '" placeholder="Email" required>';
                html += '<input type="text" name="team_member_mobile_' + i + '" placeholder="Mobile Number" required>';
                html += '<input type="text" name="team_member_roll_number_' + i + '" placeholder="Roll Number" required>';
                html += '</div>';
                html += '</div>';
            }

            adminTeamMemberInputs.innerHTML = html;
        }

        function filterTable() {
            const searchInput = document.getElementById('searchInput');
            const statusFilter = document.getElementById('statusFilter');
            const typeFilter = document.getElementById('typeFilter');
            const filter = searchInput.value.toLowerCase();
            const statusVal = statusFilter.value.toLowerCase();
            const typeVal = typeFilter.value.toLowerCase();
            const table = document.getElementById('registrationTable');
            const rows = table.getElementsByTagName('tr');

            for (let i = 1; i < rows.length; i++) {
                const rowText = rows[i].textContent.toLowerCase();
                const status = rows[i].getElementsByTagName('td')[14].textContent.toLowerCase();
                const typeCell = rows[i].getElementsByTagName('td')[3].textContent.toLowerCase();

                const matchesSearch = rowText.includes(filter);
                const matchesStatus = statusVal === '' || status.includes(statusVal);
                const matchesType = typeVal === '' || typeCell.includes(typeVal);

                rows[i].style.display = matchesSearch && matchesStatus && matchesType ? '' : 'none';
            }
        }

        document.addEventListener('click', function (event) {
            const trigger = event.target.closest('.team-members-trigger');
            if (trigger) {
                openTeamMembersModal(
                    trigger.getAttribute('data-team-title') || 'Team Members',
                    trigger.getAttribute('data-team-members') || '-'
                );
                return;
            }

            if (event.target === teamMembersModal || event.target === teamMembersClose) {
                closeTeamMembersModal();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeTeamMembersModal();
            }
        });

        if (openAdminRegisterBtn && adminRegisterPanel) {
            openAdminRegisterBtn.addEventListener('click', function () {
                adminRegisterPanel.classList.toggle('open');
            });
        }

        if (adminEventSelect) {
            adminEventSelect.addEventListener('change', renderAdminTeamMembers);
            renderAdminTeamMembers();
        }
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
