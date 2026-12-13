<?php
require_once '../includes/config.php';
require_once '../includes/excel_export_helper.php';
require_once '../includes/event_coordinator_helper.php';
require_once '../includes/email_helper.php';
require_once '../includes/faculty_api.php';
require_once '../includes/fest_context.php';

requireAdmin();

$currentFest = currentEventFest($conn);
$currentFestId = currentEventFestId($conn);
$message = trim((string) ($_GET['message'] ?? ''));
$messageType = trim((string) ($_GET['type'] ?? 'success'));
ensureEventStudentCoordinatorTable($conn);

function judgesListRedirectWithMessage(string $message, string $type = 'success'): void
{
    header('Location: judges-list.php?message=' . urlencode($message) . '&type=' . urlencode($type));
    exit();
}

function judgesFacultyAssignmentsMap(mysqli $conn, int $festId): array
{
    $map = [];
    if ($festId <= 0) {
        return $map;
    }

    $result = $conn->query(
        "SELECT
            ef.faculty_id,
            COALESCE(NULLIF(u.full_name, ''), u.username, 'Faculty') AS faculty_name,
            COALESCE(NULLIF(u.department, ''), '') AS department,
            e.event_name,
            e.start_time,
            e.end_time,
            e.location,
            e.start_date
         FROM event_faculty ef
         JOIN users u ON u.id = ef.faculty_id
         JOIN events e ON e.id = ef.event_id
         WHERE u.role = 'faculty' AND e.fest_id = " . (int) $festId . "
         ORDER BY e.start_date ASC, e.start_time ASC, e.id ASC"
    );

    if (!$result instanceof mysqli_result) {
        return $map;
    }

    while ($row = $result->fetch_assoc()) {
        $facultyId = (int) ($row['faculty_id'] ?? 0);
        if ($facultyId <= 0) {
            continue;
        }

        $startTime = trim((string) ($row['start_time'] ?? ''));
        $endTime = trim((string) ($row['end_time'] ?? ''));
        $formattedStart = $startTime !== '' ? date('h:i A', strtotime($startTime)) : '';
        $formattedEnd = $endTime !== '' ? date('h:i A', strtotime($endTime)) : '';

        if ($formattedStart !== '' && $formattedEnd !== '') {
            $timing = $formattedStart === $formattedEnd
                ? $formattedStart . ' - ONWARDS'
                : $formattedStart . ' - ' . $formattedEnd;
        } elseif ($formattedStart !== '') {
            $timing = $formattedStart . ' - ONWARDS';
        } else {
            $timing = 'TBA';
        }

        $facultyName = trim((string) ($row['faculty_name'] ?? 'Faculty'));
        $department = trim((string) ($row['department'] ?? ''));
        $label = $facultyName . ($department !== '' ? ' (' . $department . ')' : '');

        if (!isset($map[$facultyId])) {
            $map[$facultyId] = [
                'label' => $label,
                'assignments' => [],
            ];
        }

        $map[$facultyId]['assignments'][] = [
            'event_name' => trim((string) ($row['event_name'] ?? '')),
            'timing' => $timing,
            'venue' => trim((string) ($row['location'] ?? '')) !== '' ? trim((string) $row['location']) : 'TBA',
        ];
    }

    return $map;
}

function judgesListTimeLabel(array $event): string
{
    $startTime = trim((string) ($event['start_time'] ?? ''));
    $endTime = trim((string) ($event['end_time'] ?? ''));

    if ($startTime === '' && $endTime === '') {
        return 'TBA';
    }

    $formattedStart = $startTime !== '' ? date('h:i A', strtotime($startTime)) : '';
    $formattedEnd = $endTime !== '' ? date('h:i A', strtotime($endTime)) : '';

    if ($formattedStart !== '' && $formattedEnd !== '') {
        if ($formattedStart === $formattedEnd) {
            return $formattedStart . ' - ONWARDS';
        }

        return $formattedStart . ' - ' . $formattedEnd;
    }

    if ($formattedStart !== '') {
        return $formattedStart . ' - ONWARDS';
    }

    return $formattedEnd;
}

function judgesCoordinatorMailCountsMap(mysqli $conn): array
{
    $counts = [];

    if (!tableExists($conn, 'faculty_email_logs')) {
        return $counts;
    }

    $result = $conn->query(
        "SELECT event_id, COUNT(*) AS total_sent
         FROM faculty_email_logs
         WHERE email_type = 'coordinator_details' AND status = 'sent'
         GROUP BY event_id"
    );

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $counts[(int) ($row['event_id'] ?? 0)] = (int) ($row['total_sent'] ?? 0);
        }
    }

    return $counts;
}

function judgesListEventById(mysqli $conn, int $eventId, int $festId): ?array
{
    $stmt = $conn->prepare(
        "SELECT id, event_name, start_date, start_time, end_time, location
         FROM events
         WHERE id = ? AND fest_id = ?
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("ii", $eventId, $festId);
    $stmt->execute();
    $result = $stmt->get_result();
    $event = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
    $stmt->close();

    return $event ?: null;
}

function sendCoordinatorDetailsToEventJudges(mysqli $conn, int $eventId, int $festId): array
{
    $event = judgesListEventById($conn, $eventId, $festId);
    if (!$event) {
        return ['success' => false, 'sent' => 0, 'failed' => 0, 'message' => 'Event not found.'];
    }

    $coordinator = eventStudentCoordinator($conn, $eventId);
    if (trim((string) ($coordinator['coordinator_name'] ?? '')) === '') {
        return ['success' => false, 'sent' => 0, 'failed' => 0, 'message' => 'Please add student coordinator details before sending email.'];
    }

    $event = eventWithStudentCoordinator($event, $coordinator);
    $stmt = $conn->prepare(
        "SELECT ef.id AS assignment_id, ef.faculty_id, u.id AS user_id, u.username, u.full_name, u.email, u.department, u.phone
         FROM event_faculty ef
         JOIN users u ON u.id = ef.faculty_id
         WHERE ef.event_id = ? AND LOWER(COALESCE(ef.role, '')) = 'judge'
         ORDER BY u.full_name ASC, u.username ASC"
    );
    if (!$stmt) {
        return ['success' => false, 'sent' => 0, 'failed' => 0, 'message' => 'Unable to load judges for this event.'];
    }

    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $result = $stmt->get_result();
    $judges = [];
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $judges[] = facultyApiDecorateUser($row);
        }
    }
    $stmt->close();

    if ($judges === []) {
        return ['success' => false, 'sent' => 0, 'failed' => 0, 'message' => 'No judges assigned for this event.'];
    }

    $eventName = trim((string) ($event['event_name'] ?? 'Event'));
    $eventDate = trim((string) ($event['start_date'] ?? ''));
    $eventDateLabel = $eventDate !== '' ? date('d-m-Y', strtotime($eventDate)) : 'TBA';
    $eventTimeLabel = judgesListTimeLabel($event);
    $venue = trim((string) ($event['location'] ?? '')) !== '' ? trim((string) $event['location']) : 'TBA';
    $subject = 'Event and student coordinator details - ' . $eventName;

    $sent = 0;
    $failed = 0;
    foreach ($judges as $judge) {
        $email = trim((string) ($judge['email'] ?? ''));
        $judgeName = trim((string) ($judge['full_name'] ?? $judge['username'] ?? 'Judge'));
        $assignmentId = (int) ($judge['assignment_id'] ?? 0);
        $facultyId = (int) ($judge['user_id'] ?? $judge['faculty_id'] ?? 0);

        if ($email === '') {
            $failed++;
            logFacultyEmailSend($conn, $facultyId, $eventId, $assignmentId, 'coordinator_details', '', $subject, 'failed');
            continue;
        }

        $htmlContent = ''
            . '<p>Dear ' . htmlspecialchars($judgeName, ENT_QUOTES) . ',</p>'
            . '<p>Please note the event and student coordinator details for your assigned judging duty.</p>'
            . '<p><strong>Event:</strong> ' . htmlspecialchars($eventName, ENT_QUOTES) . '<br>'
            . '<strong>Date:</strong> ' . htmlspecialchars($eventDateLabel, ENT_QUOTES) . '<br>'
            . '<strong>Time:</strong> ' . htmlspecialchars($eventTimeLabel, ENT_QUOTES) . '<br>'
            . '<strong>Venue:</strong> ' . htmlspecialchars($venue, ENT_QUOTES) . '</p>'
            . emailEventStudentCoordinatorHtml($event)
            . '<p>Regards,<br>' . htmlspecialchars((string) (defined('EMAIL_FROM_NAME') ? EMAIL_FROM_NAME : 'College Event Management'), ENT_QUOTES) . '</p>';

        $sendResult = sendSystemEmail($email, $judgeName, $subject, $htmlContent);
        $status = !empty($sendResult['success']) ? 'sent' : 'failed';
        logFacultyEmailSend($conn, $facultyId, $eventId, $assignmentId, 'coordinator_details', $email, $subject, $status);

        if ($status === 'sent') {
            $sent++;
        } else {
            $failed++;
        }
    }

    return [
        'success' => $sent > 0,
        'sent' => $sent,
        'failed' => $failed,
        'message' => "Coordinator details email sent to {$sent} judge(s)." . ($failed > 0 ? " Failed: {$failed}." : ''),
    ];
}

function judgesListRows(mysqli $conn, int $festId): array
{
    $rows = [];
    if ($festId <= 0) {
        return $rows;
    }

    $judgeMap = [];
    $facultyAssignments = judgesFacultyAssignmentsMap($conn, $festId);
    $coordinatorMap = eventStudentCoordinatorMap($conn);
    $coordinatorMailCounts = judgesCoordinatorMailCountsMap($conn);
    $hasAssignedDate = columnExists($conn, 'event_faculty', 'assigned_date');
    $judgeOrderParts = [
        'ef.event_id ASC',
        "CASE WHEN LOWER(COALESCE(ef.role, '')) = 'judge' THEN 0 ELSE 1 END",
    ];

    if ($hasAssignedDate) {
        $judgeOrderParts[] = 'ef.assigned_date DESC';
    }

    $judgeOrderParts[] = 'ef.id DESC';

    $judgeResult = $conn->query(
        "SELECT
            ef.faculty_id,
            ef.event_id,
            COALESCE(NULLIF(u.full_name, ''), u.username, 'Faculty') AS faculty_name,
            COALESCE(NULLIF(u.department, ''), '') AS department,
            COALESCE(NULLIF(ef.role, ''), 'judge') AS role,
            ef.id
         FROM event_faculty ef
         JOIN users u ON u.id = ef.faculty_id
         JOIN events e ON e.id = ef.event_id
         WHERE u.role = 'faculty' AND e.fest_id = " . (int) $festId . "
         ORDER BY " . implode(', ', $judgeOrderParts)
    );

    if ($judgeResult instanceof mysqli_result) {
        while ($judge = $judgeResult->fetch_assoc()) {
            $eventId = (int) ($judge['event_id'] ?? 0);
            $facultyId = (int) ($judge['faculty_id'] ?? 0);
            if ($eventId <= 0) {
                continue;
            }

            $facultyName = trim((string) ($judge['faculty_name'] ?? 'Faculty'));
            $department = trim((string) ($judge['department'] ?? ''));
            $role = trim((string) ($judge['role'] ?? 'judge'));
            $label = $facultyName;

            if ($department !== '') {
                $label .= ' (' . $department . ')';
            } elseif ($role !== '') {
                $label .= ' (' . ucfirst($role) . ')';
            }

            $judgeMap[$eventId][] = [
                'name' => $label,
                'faculty_id' => $facultyId,
                'assigned_count' => count($facultyAssignments[$facultyId]['assignments'] ?? []),
                'assignments' => $facultyAssignments[$facultyId]['assignments'] ?? [],
            ];
        }
    }

    $eventResult = $conn->query(
        "SELECT id, event_name, start_time, end_time, location, start_date
         FROM events
         WHERE fest_id = " . (int) $festId . "
         ORDER BY start_date ASC, start_time ASC, id ASC"
    );

    if ($eventResult instanceof mysqli_result) {
        $serial = 1;
        while ($event = $eventResult->fetch_assoc()) {
            $eventId = (int) ($event['id'] ?? 0);
            $assignedJudges = array_values($judgeMap[$eventId] ?? []);

            $rows[] = [
                'event_id' => $eventId,
                'serial' => $serial,
                'event_name' => trim((string) ($event['event_name'] ?? '')),
                'event_date' => formatUtcTimestampToAppTimezone((string) (($event['start_date'] ?? '') !== '' ? $event['start_date'] . ' 00:00:00' : ''), 'd-m-Y'),
                'timing' => judgesListTimeLabel($event),
                'venue' => trim((string) ($event['location'] ?? '')) !== '' ? trim((string) $event['location']) : 'TBA',
                'judges' => $assignedJudges,
                'student_coordinator' => $coordinatorMap[$eventId] ?? [
                    'coordinator_name' => '',
                    'branch' => '',
                    'mobile' => '',
                ],
                'coordinator_mail_sent_count' => $coordinatorMailCounts[$eventId] ?? 0,
            ];
            $serial++;
        }
    }

    return $rows;
}

function judgesListFacultyOptions(mysqli $conn): array
{
    $options = [];
    $result = $conn->query(
        "SELECT id, COALESCE(NULLIF(full_name, ''), username, 'Faculty') AS faculty_name, COALESCE(NULLIF(department, ''), '') AS department
         FROM users
         WHERE role = 'faculty' AND is_active = 1
         ORDER BY faculty_name ASC"
    );

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $label = trim((string) ($row['faculty_name'] ?? 'Faculty'));
            $department = trim((string) ($row['department'] ?? ''));
            if ($department !== '') {
                $label .= ' (' . $department . ')';
            }

            $options[] = [
                'id' => (int) ($row['id'] ?? 0),
                'label' => $label,
            ];
        }
    }

    return $options;
}

function downloadJudgesListXlsFallback(array $payload, string $fileName): void
{
    $xlsFileName = preg_replace('/\.xlsx$/i', '.xls', $fileName);
    if ($xlsFileName === $fileName) {
        $xlsFileName .= '.xls';
    }

    $judgeColumnCount = max(3, (int) ($payload['judge_column_count'] ?? 3));
    $headers = ['S.No.', 'Event List', 'Timing', 'Venue'];
    for ($index = 1; $index <= $judgeColumnCount; $index++) {
        $headers[] = 'Judge ' . $index;
    }

    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . basename($xlsFileName));

    echo "\xEF\xBB\xBF";
    echo '<!doctype html><html><head><meta charset="utf-8">';
    echo '<style>
        table{border-collapse:collapse;font-family:"Times New Roman",serif;}
        th,td{border:1px solid #111827;padding:10px;text-align:center;vertical-align:middle;mso-number-format:"\@";}
        th{background:#f8fafc;font-weight:bold;}
        .title{font-size:18pt;font-weight:bold;text-decoration:underline;text-transform:uppercase;}
        .subtitle{font-size:16pt;font-weight:bold;text-transform:uppercase;}
        .empty{background:#fff8b0;}
        .event-name{font-weight:bold;}
    </style></head><body>';
    echo '<table>';
    echo '<tr><td class="title" colspan="' . count($headers) . '">' . htmlspecialchars((string) ($payload['title'] ?? 'TECHVYOM'), ENT_QUOTES) . '</td></tr>';
    echo '<tr><td class="subtitle" colspan="' . count($headers) . '">' . htmlspecialchars((string) ($payload['subtitle'] ?? 'Judges List'), ENT_QUOTES) . '</td></tr>';
    echo '<tr><td colspan="' . count($headers) . '"></td></tr>';
    echo '<tr>';
    foreach ($headers as $header) {
        echo '<th>' . htmlspecialchars($header, ENT_QUOTES) . '</th>';
    }
    echo '</tr>';

    foreach (($payload['rows'] ?? []) as $row) {
        $line = [
            (string) ($row['serial'] ?? ''),
            (string) ($row['event_name'] ?? ''),
            (string) ($row['timing'] ?? ''),
            (string) ($row['venue'] ?? ''),
        ];

        $judges = is_array($row['judges'] ?? null) ? $row['judges'] : [];
        for ($index = 0; $index < $judgeColumnCount; $index++) {
            $line[] = (string) ($judges[$index] ?? '');
        }

        echo '<tr>';
        foreach ($line as $columnIndex => $value) {
            $isJudgeColumn = $columnIndex >= 4;
            $classes = [];
            if ($columnIndex === 1) {
                $classes[] = 'event-name';
            }
            if ($isJudgeColumn && trim((string) $value) === '') {
                $classes[] = 'empty';
            }
            $classAttribute = $classes ? ' class="' . implode(' ', $classes) . '"' : '';
            echo '<td' . $classAttribute . '>' . htmlspecialchars(trim((string) $value) !== '' ? (string) $value : '-', ENT_QUOTES) . '</td>';
        }
        echo '</tr>';
    }

    echo '</table></body></html>';
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_judges_list_event'])) {
    $eventId = (int) ($_POST['event_id'] ?? 0);
    $coordinatorName = trim((string) ($_POST['coordinator_name'] ?? ''));
    $coordinatorBranch = trim((string) ($_POST['coordinator_branch'] ?? ''));
    $coordinatorMobile = trim((string) ($_POST['coordinator_mobile'] ?? ''));
    $judgeIds = array_map(
        static fn ($value): int => (int) $value,
        is_array($_POST['judge_ids'] ?? null) ? $_POST['judge_ids'] : []
    );
    $selectedJudgeIds = array_values(array_filter($judgeIds, static fn (int $value): bool => $value > 0));

    if ($eventId <= 0 || !judgesListEventById($conn, $eventId, $currentFestId)) {
        $message = 'Invalid event selected.';
        $messageType = 'error';
    } elseif (count($selectedJudgeIds) !== count(array_unique($selectedJudgeIds))) {
        $message = 'Please select different faculty members for each judge slot.';
        $messageType = 'error';
    } else {
        $conn->begin_transaction();

        try {
            $existingStmt = $conn->prepare("SELECT faculty_id, role FROM event_faculty WHERE event_id = ?");
            $existingStmt->bind_param("i", $eventId);
            $existingStmt->execute();
            $existingResult = $existingStmt->get_result();
            $existingAssignments = [];
            if ($existingResult instanceof mysqli_result) {
                while ($row = $existingResult->fetch_assoc()) {
                    $existingAssignments[(int) ($row['faculty_id'] ?? 0)] = strtolower(trim((string) ($row['role'] ?? '')));
                }
            }
            $existingStmt->close();

            if (!empty($selectedJudgeIds)) {
                $placeholders = implode(',', array_fill(0, count($selectedJudgeIds), '?'));
                $deleteSql = "DELETE FROM event_faculty WHERE event_id = ? AND LOWER(COALESCE(role, '')) = 'judge' AND faculty_id NOT IN ({$placeholders})";
                $deleteStmt = $conn->prepare($deleteSql);
                $types = 'i' . str_repeat('i', count($selectedJudgeIds));
                $params = array_merge([$eventId], $selectedJudgeIds);
                $deleteStmt->bind_param($types, ...$params);
                $deleteStmt->execute();
                $deleteStmt->close();
            } else {
                $deleteStmt = $conn->prepare("DELETE FROM event_faculty WHERE event_id = ? AND LOWER(COALESCE(role, '')) = 'judge'");
                $deleteStmt->bind_param("i", $eventId);
                $deleteStmt->execute();
                $deleteStmt->close();
            }

            foreach ($selectedJudgeIds as $facultyId) {
                if (isset($existingAssignments[$facultyId])) {
                    $updateStmt = $conn->prepare("UPDATE event_faculty SET role = 'judge' WHERE event_id = ? AND faculty_id = ?");
                    $updateStmt->bind_param("ii", $eventId, $facultyId);
                    $updateStmt->execute();
                    $updateStmt->close();
                } else {
                    $insertStmt = $conn->prepare("INSERT INTO event_faculty (event_id, faculty_id, role, is_view_allowed) VALUES (?, ?, 'judge', 0)");
                    $insertStmt->bind_param("ii", $eventId, $facultyId);
                    $insertStmt->execute();
                    $insertStmt->close();
                }
            }

            saveEventStudentCoordinator($conn, $eventId, $coordinatorName, $coordinatorBranch, $coordinatorMobile);

            $conn->commit();
            judgesListRedirectWithMessage('Judges and student coordinator updated successfully for this event.', 'success');
        } catch (Throwable $exception) {
            $conn->rollback();
            $message = 'Unable to update judges right now.';
            $messageType = 'error';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_coordinator_details_to_judges'])) {
    $eventId = (int) ($_POST['event_id'] ?? 0);
    $sendResult = sendCoordinatorDetailsToEventJudges($conn, $eventId, $currentFestId);
    judgesListRedirectWithMessage(
        (string) ($sendResult['message'] ?? 'Coordinator details email processed.'),
        !empty($sendResult['success']) ? 'success' : 'error'
    );
}

$judgeRows = judgesListRows($conn, $currentFestId);
$facultyOptions = judgesListFacultyOptions($conn);
$maxJudgeColumns = 3;
foreach ($judgeRows as $judgeRow) {
    $judgeCount = count($judgeRow['judges'] ?? []);
    if ($judgeCount > $maxJudgeColumns) {
        $maxJudgeColumns = $judgeCount;
    }
}

if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    $payload = judgesListExcelPayload($judgeRows);
    $fileName = preg_replace('/[^A-Za-z0-9_-]+/', '_', (defined('INVITATION_FEST_NAME') ? INVITATION_FEST_NAME : 'TECHVYOM') . '_judges_list') . '.xlsx';
    $build = generateJudgesListSheet($payload, $fileName);

    if ($build['success']) {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename=' . basename($build['path']));
        header('Content-Length: ' . filesize($build['path']));
        readfile($build['path']);
        exit();
    }

    downloadJudgesListXlsFallback($payload, $fileName);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Judges List - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .judges-sheet {
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
            overflow: hidden;
        }

        .judges-title {
            text-align: center;
            padding: 18px 20px 8px;
            border-bottom: 1px solid #dbe2ef;
        }

        .judges-title h1,
        .judges-title h2 {
            margin: 0;
            font-family: "Times New Roman", serif;
            text-transform: uppercase;
            color: #111827;
        }

        .judges-title h1 {
            font-size: 2rem;
            text-decoration: underline;
            margin-bottom: 10px;
        }

        .judges-title h2 {
            font-size: 1.8rem;
            padding-bottom: 10px;
        }

        .judges-table-wrap {
            overflow-x: auto;
        }

        .judges-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1100px;
            font-family: "Times New Roman", serif;
        }

        .judges-table th,
        .judges-table td {
            border: 1px solid #111827;
            padding: 12px 10px;
            text-align: center;
            vertical-align: middle;
            color: #111827;
        }

        .judges-table th {
            font-size: 1rem;
            font-weight: 700;
            background: #f8fafc;
        }

        .judges-table td {
            font-size: 0.98rem;
            min-height: 54px;
        }

        .judges-table td.event-name {
            font-weight: 700;
        }

        .judges-table td.student-coordinator {
            font-size: 0.92rem;
            line-height: 1.45;
        }

        .judges-table td.empty {
            background: #fff8b0;
        }

        .sheet-note {
            padding: 12px 16px 18px;
            color: #475569;
            font-size: 13px;
        }

        .judge-name-wrap {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
        }

        .judge-count-btn {
            border: 1px solid #c7d2fe;
            background: #eef2ff;
            color: #3730a3;
            border-radius: 999px;
            padding: 3px 10px;
            font-size: 12px;
            cursor: pointer;
        }

        .judge-edit-btn {
            border: none;
            background: #667eea;
            color: #fff;
            border-radius: 8px;
            padding: 8px 14px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
        }

        .judge-mail-btn {
            border: none;
            background: #16a34a;
            color: #fff;
            border-radius: 8px;
            padding: 8px 14px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            margin-top: 8px;
        }

        .judge-mail-count {
            display: block;
            margin-top: 6px;
            color: #475569;
            font-size: 12px;
        }

        .judge-slot-row {
            display: flex;
            gap: 12px;
            align-items: flex-end;
            margin-bottom: 12px;
        }

        .judge-slot-row .form-group {
            flex: 1;
            margin-bottom: 0;
        }

        .judge-slot-remove {
            border: none;
            background: #ef4444;
            color: #fff;
            border-radius: 8px;
            padding: 9px 12px;
            cursor: pointer;
        }

        .student-coordinator-fields {
            border: 1px solid #dbe7ff;
            border-radius: 10px;
            padding: 14px;
            margin-bottom: 16px;
            background: #f8fbff;
        }

        @media print {
            .sidebar,
            header,
            .sheet-note {
                display: none !important;
            }

            .container,
            .dashboard,
            .main-content {
                margin: 0;
                padding: 0;
                width: 100%;
            }

            .judges-sheet {
                box-shadow: none;
                border-radius: 0;
            }
        }
    </style>
</head>
<body class="admin-panel-page">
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
            <?php $adminSidebarActive = 'judges'; require __DIR__ . '/partials/admin-sidebar.php'; ?>

            <main class="main-content">
                <?php if ($message !== ''): ?>
                    <div class="alert alert-<?php echo $messageType === 'error' ? 'error' : 'success'; ?>" style="margin-bottom: 14px;">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>
                <div style="display:flex; justify-content:flex-end; margin-bottom:14px;">
                    <a href="judges-list.php?export=xlsx" class="btn" style="width:auto; text-decoration:none;">Download Excel</a>
                </div>
                <div class="judges-sheet">
                    <div class="judges-title">
                        <h1>Techvyom - 2026</h1>
                        <h2>Judges List</h2>
                    </div>

                    <div class="judges-table-wrap">
                        <table class="judges-table">
                            <thead>
                                <tr>
                                    <th>S.No.</th>
                                    <th>Event List</th>
                                    <th>Date</th>
                                    <th>Timing</th>
                                    <th>Venue</th>
                                    <th>Student Coordinator</th>
                                    <?php for ($judgeColumn = 1; $judgeColumn <= $maxJudgeColumns; $judgeColumn++): ?>
                                        <th>Judge <?php echo $judgeColumn; ?></th>
                                    <?php endfor; ?>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($judgeRows)): ?>
                                    <tr>
                                        <td colspan="<?php echo 7 + $maxJudgeColumns; ?>">No event data found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($judgeRows as $row): ?>
                                        <?php $coordinator = $row['student_coordinator'] ?? []; ?>
                                        <?php $hasCoordinator = trim((string) ($coordinator['coordinator_name'] ?? '')) !== ''; ?>
                                        <?php $hasJudges = !empty($row['judges']); ?>
                                        <tr>
                                            <td><?php echo (int) $row['serial']; ?></td>
                                            <td class="event-name"><?php echo htmlspecialchars($row['event_name'] !== '' ? $row['event_name'] : '-'); ?></td>
                                            <td><?php echo htmlspecialchars($row['event_date'] !== '' ? $row['event_date'] : '-'); ?></td>
                                            <td><?php echo htmlspecialchars($row['timing']); ?></td>
                                            <td><?php echo htmlspecialchars($row['venue']); ?></td>
                                            <td class="student-coordinator <?php echo trim((string) ($coordinator['coordinator_name'] ?? '')) === '' ? 'empty' : ''; ?>">
                                                <?php if ($hasCoordinator): ?>
                                                    <strong><?php echo htmlspecialchars((string) $coordinator['coordinator_name']); ?></strong><br>
                                                    <?php echo htmlspecialchars((string) ($coordinator['branch'] ?? '')); ?><br>
                                                    <?php echo htmlspecialchars((string) ($coordinator['mobile'] ?? '')); ?>
                                                <?php else: ?>
                                                    -
                                                <?php endif; ?>
                                            </td>
                                            <?php for ($judgeColumn = 0; $judgeColumn < $maxJudgeColumns; $judgeColumn++): ?>
                                                <?php $judgeMeta = $row['judges'][$judgeColumn] ?? null; ?>
                                                <td class="<?php echo !$judgeMeta ? 'empty' : ''; ?>">
                                                    <?php if ($judgeMeta): ?>
                                                        <div class="judge-name-wrap">
                                                            <span><?php echo htmlspecialchars((string) $judgeMeta['name']); ?></span>
                                                            <button
                                                                type="button"
                                                                class="judge-count-btn"
                                                                data-judge-name="<?php echo htmlspecialchars((string) $judgeMeta['name'], ENT_QUOTES); ?>"
                                                                data-assignments="<?php echo htmlspecialchars(json_encode($judgeMeta['assignments'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES); ?>"
                                                            >
                                                                Events: <?php echo (int) ($judgeMeta['assigned_count'] ?? 0); ?>
                                                            </button>
                                                        </div>
                                                    <?php else: ?>
                                                        -
                                                    <?php endif; ?>
                                                </td>
                                            <?php endfor; ?>
                                            <td>
                                                <button
                                                    type="button"
                                                    class="judge-edit-btn"
                                                    data-event-id="<?php echo (int) $row['event_id']; ?>"
                                                    data-event-name="<?php echo htmlspecialchars($row['event_name'], ENT_QUOTES); ?>"
                                                    data-judge-ids="<?php echo htmlspecialchars(json_encode(array_map(static fn (array $judge): int => (int) ($judge['faculty_id'] ?? 0), $row['judges'] ?? []), JSON_UNESCAPED_SLASHES), ENT_QUOTES); ?>"
                                                    data-coordinator-name="<?php echo htmlspecialchars((string) ($coordinator['coordinator_name'] ?? ''), ENT_QUOTES); ?>"
                                                    data-coordinator-branch="<?php echo htmlspecialchars((string) ($coordinator['branch'] ?? ''), ENT_QUOTES); ?>"
                                                    data-coordinator-mobile="<?php echo htmlspecialchars((string) ($coordinator['mobile'] ?? ''), ENT_QUOTES); ?>"
                                                >
                                                    Edit Judges / Coordinator
                                                </button>
                                                <?php if ($hasCoordinator && $hasJudges): ?>
                                                    <form method="POST" action="" style="margin:0;" onsubmit="return confirm('Send event and student coordinator details to all judges for this event?');">
                                                        <input type="hidden" name="event_id" value="<?php echo (int) $row['event_id']; ?>">
                                                        <button type="submit" name="send_coordinator_details_to_judges" class="judge-mail-btn">
                                                            Send Coordinator Mail
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <span class="judge-mail-count">
                                                    Sent: <?php echo (int) ($row['coordinator_mail_sent_count'] ?? 0); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="sheet-note">
                        This sheet is auto-created from the app data: `events`, `event_faculty`, `users`, and student coordinator records.
                    </div>
                </div>

                <div id="judgeAssignmentsModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.45); z-index:9999; align-items:center; justify-content:center; padding:20px;">
                    <div style="background:#fff; width:min(700px, 100%); border-radius:14px; box-shadow:0 20px 50px rgba(15,23,42,0.25); overflow:hidden;">
                        <div style="display:flex; justify-content:space-between; align-items:center; padding:16px 20px; border-bottom:1px solid #e2e8f0;">
                            <h3 style="margin:0;">Judge Event Details</h3>
                            <button type="button" id="closeJudgeAssignmentsModal" style="border:none; background:none; font-size:24px; cursor:pointer; line-height:1;">&times;</button>
                        </div>
                        <div style="padding:18px 20px;">
                            <div id="judgeAssignmentsModalTitle" style="margin-bottom:14px; color:#475569; font-weight:600;"></div>
                            <div style="overflow-x:auto;">
                                <table style="width:100%; border-collapse:collapse;">
                                    <thead>
                                        <tr>
                                            <th style="text-align:left; padding:10px; border-bottom:1px solid #cbd5e1; background:#f8fafc;">Event Name</th>
                                            <th style="text-align:left; padding:10px; border-bottom:1px solid #cbd5e1; background:#f8fafc;">Timing</th>
                                            <th style="text-align:left; padding:10px; border-bottom:1px solid #cbd5e1; background:#f8fafc;">Venue</th>
                                        </tr>
                                    </thead>
                                    <tbody id="judgeAssignmentsModalBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="judgeEditModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.45); z-index:10000; align-items:center; justify-content:center; padding:20px;">
                    <div style="background:#fff; width:min(720px, 100%); border-radius:14px; box-shadow:0 20px 50px rgba(15,23,42,0.25); overflow:hidden;">
                        <div style="display:flex; justify-content:space-between; align-items:center; padding:16px 20px; border-bottom:1px solid #e2e8f0;">
                            <h3 style="margin:0;">Edit Judges</h3>
                            <button type="button" id="closeJudgeEditModal" style="border:none; background:none; font-size:24px; cursor:pointer; line-height:1;">&times;</button>
                        </div>
                        <form method="POST" action="" style="padding:18px 20px;">
                            <input type="hidden" name="save_judges_list_event" value="1">
                            <input type="hidden" name="event_id" id="judgeEditEventId" value="">
                            <div id="judgeEditEventTitle" style="margin-bottom:16px; color:#475569; font-weight:600;"></div>
                            <div class="student-coordinator-fields">
                                <h4 style="margin:0 0 12px; color:#334155;">Student Coordinator</h4>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="coordinatorName">Name</label>
                                        <input type="text" id="coordinatorName" name="coordinator_name" placeholder="Student coordinator name">
                                    </div>
                                    <div class="form-group">
                                        <label for="coordinatorBranch">Branch</label>
                                        <input type="text" id="coordinatorBranch" name="coordinator_branch" placeholder="Branch">
                                    </div>
                                    <div class="form-group">
                                        <label for="coordinatorMobile">Mobile</label>
                                        <input type="tel" id="coordinatorMobile" name="coordinator_mobile" placeholder="Mobile number">
                                    </div>
                                </div>
                            </div>
                            <div id="judgeSlotsContainer"></div>
                            <button type="button" id="addJudgeSlotBtn" class="btn" style="width:auto; margin-bottom:12px;">Add More Judge</button>
                            <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:10px;">
                                <button type="button" id="cancelJudgeEditBtn" class="btn" style="width:auto; background:#64748b;">Cancel</button>
                                <button type="submit" class="btn" style="width:auto;">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </main>
        </div>
    </div>
    <template id="judgeSlotTemplate">
        <div class="judge-slot-row">
            <div class="form-group">
                <label></label>
                <select name="judge_ids[]">
                    <option value="">-- Select Judge --</option>
                    <?php foreach ($facultyOptions as $faculty): ?>
                        <option value="<?php echo (int) $faculty['id']; ?>"><?php echo htmlspecialchars($faculty['label']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="button" class="judge-slot-remove">Remove</button>
        </div>
    </template>
    <script>
        function openJudgeAssignmentsModal(name, assignments) {
            const modal = document.getElementById('judgeAssignmentsModal');
            const title = document.getElementById('judgeAssignmentsModalTitle');
            const body = document.getElementById('judgeAssignmentsModalBody');

            if (!modal || !title || !body) {
                return;
            }

            title.textContent = name + ' - Assigned Events';
            body.innerHTML = '';

            if (!assignments.length) {
                const row = document.createElement('tr');
                row.innerHTML = '<td colspan="3" style="padding:14px 10px; color:#64748b;">No event assignment found.</td>';
                body.appendChild(row);
            } else {
                assignments.forEach(function (item) {
                    const row = document.createElement('tr');
                    row.innerHTML =
                        '<td style="padding:10px; border-bottom:1px solid #e2e8f0;">' + (item.event_name || '-') + '</td>' +
                        '<td style="padding:10px; border-bottom:1px solid #e2e8f0;">' + (item.timing || '-') + '</td>' +
                        '<td style="padding:10px; border-bottom:1px solid #e2e8f0;">' + (item.venue || '-') + '</td>';
                    body.appendChild(row);
                });
            }

            modal.style.display = 'flex';
        }

        function closeJudgeAssignmentsModal() {
            const modal = document.getElementById('judgeAssignmentsModal');
            if (modal) {
                modal.style.display = 'none';
            }
        }

        function addJudgeSlot(selectedValue) {
            const template = document.getElementById('judgeSlotTemplate');
            const container = document.getElementById('judgeSlotsContainer');

            if (!template || !container) {
                return;
            }

            const fragment = template.content.cloneNode(true);
            const row = fragment.querySelector('.judge-slot-row');
            const label = fragment.querySelector('label');
            const select = fragment.querySelector('select');
            const removeButton = fragment.querySelector('.judge-slot-remove');

            container.appendChild(fragment);
            const rows = container.querySelectorAll('.judge-slot-row');
            const currentRow = rows[rows.length - 1];
            const currentLabel = currentRow.querySelector('label');
            const currentSelect = currentRow.querySelector('select');
            const currentRemove = currentRow.querySelector('.judge-slot-remove');
            const slotNumber = rows.length;

            currentLabel.textContent = 'Judge ' + slotNumber;
            currentSelect.id = 'judge_slot_' + slotNumber;
            currentLabel.setAttribute('for', currentSelect.id);
            currentSelect.value = selectedValue || '';

            currentRemove.addEventListener('click', function () {
                currentRow.remove();
                refreshJudgeSlotLabels();
            });
        }

        function refreshJudgeSlotLabels() {
            const container = document.getElementById('judgeSlotsContainer');
            if (!container) {
                return;
            }

            Array.from(container.querySelectorAll('.judge-slot-row')).forEach(function (row, index) {
                const slotNumber = index + 1;
                const label = row.querySelector('label');
                const select = row.querySelector('select');
                if (label && select) {
                    label.textContent = 'Judge ' + slotNumber;
                    select.id = 'judge_slot_' + slotNumber;
                    label.setAttribute('for', select.id);
                }
            });
        }

        function openJudgeEditModal(button) {
            const modal = document.getElementById('judgeEditModal');
            const eventIdInput = document.getElementById('judgeEditEventId');
            const eventTitle = document.getElementById('judgeEditEventTitle');
            const container = document.getElementById('judgeSlotsContainer');
            const coordinatorName = document.getElementById('coordinatorName');
            const coordinatorBranch = document.getElementById('coordinatorBranch');
            const coordinatorMobile = document.getElementById('coordinatorMobile');

            if (!modal || !eventIdInput || !eventTitle || !container) {
                return;
            }

            let judgeIds = [];
            try {
                judgeIds = JSON.parse(button.getAttribute('data-judge-ids') || '[]');
            } catch (error) {
                judgeIds = [];
            }

            container.innerHTML = '';
            if (!judgeIds.length) {
                judgeIds = ['', '', ''];
            }

            judgeIds.forEach(function (judgeId) {
                addJudgeSlot(judgeId ? String(judgeId) : '');
            });

            while (container.querySelectorAll('.judge-slot-row').length < 3) {
                addJudgeSlot('');
            }

            eventIdInput.value = button.getAttribute('data-event-id') || '';
            eventTitle.textContent = 'Event: ' + (button.getAttribute('data-event-name') || '');
            if (coordinatorName) {
                coordinatorName.value = button.getAttribute('data-coordinator-name') || '';
            }
            if (coordinatorBranch) {
                coordinatorBranch.value = button.getAttribute('data-coordinator-branch') || '';
            }
            if (coordinatorMobile) {
                coordinatorMobile.value = button.getAttribute('data-coordinator-mobile') || '';
            }
            modal.style.display = 'flex';
        }

        function closeJudgeEditModal() {
            const modal = document.getElementById('judgeEditModal');
            if (modal) {
                modal.style.display = 'none';
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.judge-count-btn').forEach(function (button) {
                button.addEventListener('click', function () {
                    let assignments = [];
                    try {
                        assignments = JSON.parse(button.getAttribute('data-assignments') || '[]');
                    } catch (error) {
                        assignments = [];
                    }

                    openJudgeAssignmentsModal(button.getAttribute('data-judge-name') || 'Judge', assignments);
                });
            });

            document.querySelectorAll('.judge-edit-btn').forEach(function (button) {
                button.addEventListener('click', function () {
                    openJudgeEditModal(button);
                });
            });

            const closeButton = document.getElementById('closeJudgeAssignmentsModal');
            if (closeButton) {
                closeButton.addEventListener('click', closeJudgeAssignmentsModal);
            }

            const modal = document.getElementById('judgeAssignmentsModal');
            if (modal) {
                modal.addEventListener('click', function (event) {
                    if (event.target === modal) {
                        closeJudgeAssignmentsModal();
                    }
                });
            }

            const closeEditButton = document.getElementById('closeJudgeEditModal');
            if (closeEditButton) {
                closeEditButton.addEventListener('click', closeJudgeEditModal);
            }

            const cancelEditButton = document.getElementById('cancelJudgeEditBtn');
            if (cancelEditButton) {
                cancelEditButton.addEventListener('click', closeJudgeEditModal);
            }

            const addJudgeSlotButton = document.getElementById('addJudgeSlotBtn');
            if (addJudgeSlotButton) {
                addJudgeSlotButton.addEventListener('click', function () {
                    addJudgeSlot('');
                    refreshJudgeSlotLabels();
                });
            }

            const editModal = document.getElementById('judgeEditModal');
            if (editModal) {
                editModal.addEventListener('click', function (event) {
                    if (event.target === editModal) {
                        closeJudgeEditModal();
                    }
                });
            }
        });
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
