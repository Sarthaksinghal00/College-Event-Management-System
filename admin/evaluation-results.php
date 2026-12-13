<?php
require_once '../includes/config.php';
require_once '../includes/judgment_helpers.php';
require_once '../includes/student_api.php';
require_once '../includes/team_api.php';
require_once '../includes/excel_export_helper.php';
require_once '../includes/fest_context.php';

requireAdmin();
$currentFest = currentEventFest($conn);
$currentFestId = currentEventFestId($conn);
syncExpiredJudgments($conn);

function buildResultsParticipantOptions(array $event): array
{
    $participants = [];
    global $conn;
    $eventId = (int) ($event['id'] ?? 0);
    $isTeamEvent = (($event['event_type'] ?? 'single') === 'team');

    if ($isTeamEvent) {
        foreach (getTeamApiStudents() as $student) {
            if (strcasecmp((string) ($student['event_name'] ?? ''), (string) ($event['event_name'] ?? '')) !== 0) {
                continue;
            }

            $teamName = trim((string) ($student['team_id'] ?? ''));
            if ($teamName === '') {
                continue;
            }

            $key = sha1('team|' . $teamName);
            $participants[$key] = [
                'key' => $key,
                'participant_name' => $teamName,
                'participant_code' => '',
                'team_name' => $teamName,
            ];
        }

        uasort($participants, static function (array $a, array $b): int {
            return strcmp($a['team_name'], $b['team_name']);
        });

        if ($eventId > 0 && tableExists($conn, 'registration_submissions')) {
            $stmt = $conn->prepare(
                "SELECT full_name, team_name
                 FROM registration_submissions
                 WHERE event_id = ?
                   AND status <> 'cancelled'
                 ORDER BY id DESC"
            );
            if ($stmt) {
                $stmt->bind_param("i", $eventId);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($result instanceof mysqli_result) {
                    while ($row = $result->fetch_assoc()) {
                        $teamName = trim((string) ($row['team_name'] ?? ''));
                        $participantName = trim((string) ($row['full_name'] ?? ''));
                        if ($teamName === '') {
                            $teamName = $participantName;
                        }
                        if ($teamName === '') {
                            continue;
                        }

                        $key = sha1('team|' . $teamName);
                        $participants[$key] = [
                            'key' => $key,
                            'participant_name' => $participantName !== '' ? $participantName : $teamName,
                            'participant_code' => '',
                            'team_name' => $teamName,
                        ];
                    }
                }
                $stmt->close();
            }
        }

        uasort($participants, static function (array $a, array $b): int {
            return strcmp($a['team_name'], $b['team_name']);
        });

        return array_values($participants);
    }

    foreach (getStudentApiStudents() as $student) {
        if (strcasecmp((string) ($student['event_name'] ?? ''), (string) ($event['event_name'] ?? '')) !== 0) {
            continue;
        }

        $code = trim((string) ($student['student_id_unique'] ?? ''));
        $name = trim((string) ($student['full_name'] ?? ''));
        if ($name === '') {
            continue;
        }

        $key = sha1('single|' . $code . '|' . $name);
        $participants[$key] = [
            'key' => $key,
            'participant_name' => $name,
            'participant_code' => $code,
            'team_name' => '',
        ];
    }

    if ($eventId > 0 && tableExists($conn, 'registration_submissions')) {
        $stmt = $conn->prepare(
            "SELECT full_name, participant_code, roll_number
             FROM registration_submissions
             WHERE event_id = ?
               AND status <> 'cancelled'
             ORDER BY id DESC"
        );
        if ($stmt) {
            $stmt->bind_param("i", $eventId);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result instanceof mysqli_result) {
                while ($row = $result->fetch_assoc()) {
                    $name = trim((string) ($row['full_name'] ?? ''));
                    $code = trim((string) ($row['participant_code'] ?? ''));
                    if ($code === '') {
                        $code = trim((string) ($row['roll_number'] ?? ''));
                    }
                    if ($name === '') {
                        continue;
                    }

                    $key = sha1('single|' . $code . '|' . $name);
                    $participants[$key] = [
                        'key' => $key,
                        'participant_name' => $name,
                        'participant_code' => $code,
                        'team_name' => '',
                    ];
                }
            }
            $stmt->close();
        }
    }

    uasort($participants, static function (array $a, array $b): int {
        return [$a['team_name'], $a['participant_name'], $a['participant_code']] <=> [$b['team_name'], $b['participant_name'], $b['participant_code']];
    });

    return array_values($participants);
}

function resultsParticipantIdentity(array $row, bool $isTeamEvent): string
{
    if ($isTeamEvent) {
        return trim((string) ($row['team_name'] ?? $row['participant_name'] ?? ''));
    }

    return trim((string) ($row['participant_code'] ?? '')) . '|' . trim((string) ($row['participant_name'] ?? ''));
}

function ordinalRankLabel(int $rank): string
{
    $mod100 = $rank % 100;
    if ($mod100 >= 11 && $mod100 <= 13) {
        return $rank . 'th';
    }

    switch ($rank % 10) {
        case 1:
            return $rank . 'st';
        case 2:
            return $rank . 'nd';
        case 3:
            return $rank . 'rd';
        default:
            return $rank . 'th';
    }
}

function detailedExportIdentifierHeaders(array $event): array
{
    if (($event['event_type'] ?? 'single') === 'team') {
        return ['Team Name'];
    }

    return ['Student ID', 'Participant Name'];
}

function detailedExportIdentifierValues(array $event, array $row): array
{
    if (($event['event_type'] ?? 'single') === 'team') {
        return [
            (string) ($row['team_name'] ?? $row['participant_name'] ?? ''),
        ];
    }

    return [
        (string) ($row['participant_code'] ?? ''),
        (string) ($row['participant_name'] ?? ''),
    ];
}

function eventCoordinatorNames(mysqli $conn, int $eventId): array
{
    $names = [];
    $stmt = $conn->prepare(
        "SELECT COALESCE(NULLIF(u.full_name, ''), u.username) AS faculty_name
         FROM event_faculty ef
         JOIN users u ON u.id = ef.faculty_id
         WHERE ef.event_id = ? AND LOWER(COALESCE(ef.role, '')) = 'coordinator'
         ORDER BY faculty_name ASC"
    );
    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $names[] = (string) ($row['faculty_name'] ?? '');
        }
    }
    $stmt->close();

    return $names;
}

function buildRankingRows(array $selectedEvent, array $eventJudges, array $allEventResults, array $participants): array
{
    $isTeamEvent = (($selectedEvent['event_type'] ?? 'single') === 'team');
    $rowsByIdentity = [];

    foreach ($participants as $participant) {
        $identity = resultsParticipantIdentity($participant, $isTeamEvent);
        $rowsByIdentity[$identity] = [
            'identity' => $identity,
            'participant_name' => $participant['participant_name'],
            'participant_code' => $participant['participant_code'],
            'team_name' => $participant['team_name'],
            'faculty_scores' => [],
            'total_score' => 0.0,
            'judge_count' => 0,
            'rank' => '',
            'rank_label' => '',
        ];
    }

    foreach ($allEventResults as $row) {
        $identity = resultsParticipantIdentity($row, $isTeamEvent);
        if ($identity === '') {
            continue;
        }

        if (!isset($rowsByIdentity[$identity])) {
            $rowsByIdentity[$identity] = [
                'identity' => $identity,
                'participant_name' => $row['participant_name'] ?? '',
                'participant_code' => $row['participant_code'] ?? '',
                'team_name' => $row['team_name'] ?? '',
                'faculty_scores' => [],
                'total_score' => 0.0,
                'judge_count' => 0,
                'rank' => '',
                'rank_label' => '',
            ];
        }

        $facultyName = trim((string) ($row['faculty_name'] ?? 'Unknown'));
        $score = (float) ($row['score'] ?? 0);
        $rowsByIdentity[$identity]['faculty_scores'][$facultyName] = $score;
    }

    foreach ($rowsByIdentity as &$row) {
        $total = 0.0;
        $judgeCount = 0;

        foreach ($eventJudges as $judge) {
            $facultyName = (string) $judge['faculty_name'];
            $score = (float) ($row['faculty_scores'][$facultyName] ?? 0);
            $row['faculty_scores'][$facultyName] = $score;
            $total += $score;
            if ($score > 0) {
                $judgeCount++;
            }
        }

        $row['total_score'] = $total;
        $row['judge_count'] = $judgeCount;
    }
    unset($row);

    $rankingRows = array_values($rowsByIdentity);
    usort($rankingRows, static function (array $a, array $b): int {
        if ($a['total_score'] === $b['total_score']) {
            return strcmp(
                trim((string) ($a['team_name'] ?: $a['participant_name'])),
                trim((string) ($b['team_name'] ?: $b['participant_name']))
            );
        }

        return $b['total_score'] <=> $a['total_score'];
    });

    $previousScore = null;
    $displayRank = 0;
    foreach ($rankingRows as $index => &$row) {
        if ($previousScore === null || $row['total_score'] < $previousScore) {
            $displayRank = $index + 1;
        }

        $row['rank'] = $displayRank;
        $row['rank_label'] = ordinalRankLabel($displayRank);
        $previousScore = $row['total_score'];
    }
    unset($row);

    return $rankingRows;
}

function evaluationResultsRefreshVersion(mysqli $conn, int $selectedEventId, int $festId): string
{
    $versionData = [
        'event_id' => $selectedEventId,
        'events' => [],
        'event_faculty' => [],
        'judgments' => [],
    ];

    if (tableExists($conn, 'events')) {
        $result = $conn->query(
            "SELECT id, event_name, event_type, evaluation_score_count, evaluation_max_score
             FROM events
             WHERE fest_id = " . (int) $festId . "
             ORDER BY id ASC"
        );
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $versionData['events'][] = $row;
            }
        }
    }

    if ($selectedEventId > 0 && tableExists($conn, 'event_faculty')) {
        $selectColumns = ['id', 'faculty_id', 'role'];
        if (columnExists($conn, 'event_faculty', 'assigned_date')) {
            $selectColumns[] = 'assigned_date';
        }

        $stmt = $conn->prepare(
            "SELECT " . implode(', ', $selectColumns) . "
             FROM event_faculty
             WHERE event_id = ?
             ORDER BY id ASC"
        );
        if ($stmt) {
            $stmt->bind_param("i", $selectedEventId);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result instanceof mysqli_result) {
                while ($row = $result->fetch_assoc()) {
                    $versionData['event_faculty'][] = $row;
                }
            }
            $stmt->close();
        }
    }

    if ($selectedEventId > 0 && tableExists($conn, 'judgments')) {
        $stmt = $conn->prepare(
            "SELECT id, faculty_id, participant_name, participant_code, team_name, score, status, created_at
             FROM judgments
             WHERE event_id = ?
             ORDER BY id DESC"
        );
        if ($stmt) {
            $stmt->bind_param("i", $selectedEventId);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result instanceof mysqli_result) {
                while ($row = $result->fetch_assoc()) {
                    $versionData['judgments'][] = $row;
                }
            }
            $stmt->close();
        }
    }

    return sha1(json_encode($versionData));
}

$events = [];
$eventResult = $conn->query(
    "SELECT id, event_name, event_id_unique, event_type, evaluation_score_count, evaluation_score_label_1, evaluation_score_label_2,
            evaluation_score_label_3, evaluation_score_label_4, evaluation_score_label_5, evaluation_score_max_1,
            evaluation_score_max_2, evaluation_score_max_3, evaluation_score_max_4, evaluation_score_max_5,
            evaluation_max_score
     FROM events
     WHERE fest_id = " . (int) $currentFestId . "
     ORDER BY start_date DESC, id DESC"
);
if ($eventResult instanceof mysqli_result) {
    while ($row = $eventResult->fetch_assoc()) {
        $events[] = $row;
    }
}

$selectedEventId = isset($_GET['event_id']) ? (int) $_GET['event_id'] : ((int) ($events[0]['id'] ?? 0));
$selectedEvent = null;
foreach ($events as $event) {
    if ((int) $event['id'] === $selectedEventId) {
        $selectedEvent = $event;
        break;
    }
}
if (!$selectedEvent && !empty($events)) {
    $selectedEvent = $events[0];
    $selectedEventId = (int) $selectedEvent['id'];
}

if (isset($_GET['poll']) && $_GET['poll'] === 'version') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'version' => evaluationResultsRefreshVersion($conn, $selectedEventId, $currentFestId),
    ]);
    exit();
}

$eventJudges = [];
if ($selectedEventId > 0) {
    $judgeStmt = $conn->prepare(
        "SELECT u.id, COALESCE(NULLIF(u.full_name, ''), u.username) AS faculty_name, ef.role
         FROM event_faculty ef
         JOIN users u ON u.id = ef.faculty_id
         WHERE ef.event_id = ? AND u.role = 'faculty' AND u.is_active = 1
         ORDER BY faculty_name ASC"
    );
    $judgeStmt->bind_param("i", $selectedEventId);
    $judgeStmt->execute();
    $judgeResult = $judgeStmt->get_result();
    if ($judgeResult instanceof mysqli_result) {
        while ($row = $judgeResult->fetch_assoc()) {
            $eventJudges[] = $row;
        }
    }
    $judgeStmt->close();
}

$selectedFacultyId = isset($_GET['faculty_id']) ? (int) $_GET['faculty_id'] : 0;
$selectedFacultyName = '';
foreach ($eventJudges as $judge) {
    if ((int) $judge['id'] === $selectedFacultyId) {
        $selectedFacultyName = (string) $judge['faculty_name'];
        break;
    }
}
$results = [];
$allEventResults = [];
if ($selectedEventId > 0) {
    if ($selectedFacultyId > 0) {
        $stmt = $conn->prepare(
            "SELECT
                j.*,
                COALESCE(NULLIF(u.full_name, ''), u.username) AS faculty_name
             FROM judgments j
             LEFT JOIN users u ON u.id = j.faculty_id
             WHERE j.event_id = ? AND j.faculty_id = ?
             ORDER BY j.participant_name ASC, j.created_at DESC, j.id DESC"
        );
        $stmt->bind_param("ii", $selectedEventId, $selectedFacultyId);
    } else {
        $stmt = $conn->prepare(
            "SELECT
                j.*,
                COALESCE(NULLIF(u.full_name, ''), u.username) AS faculty_name
             FROM judgments j
             LEFT JOIN users u ON u.id = j.faculty_id
             WHERE j.event_id = ?
             ORDER BY j.participant_name ASC, j.created_at DESC, j.id DESC"
        );
        $stmt->bind_param("i", $selectedEventId);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $results[] = $row;
        }
    }
    $stmt->close();

    $allStmt = $conn->prepare(
        "SELECT
            j.*,
            COALESCE(NULLIF(u.full_name, ''), u.username) AS faculty_name
         FROM judgments j
         LEFT JOIN users u ON u.id = j.faculty_id
         WHERE j.event_id = ?
         ORDER BY j.participant_name ASC, j.created_at DESC, j.id DESC"
    );
    $allStmt->bind_param("i", $selectedEventId);
    $allStmt->execute();
    $allResult = $allStmt->get_result();
    if ($allResult instanceof mysqli_result) {
        while ($row = $allResult->fetch_assoc()) {
            $allEventResults[] = $row;
        }
    }
    $allStmt->close();
}

$scoreFields = $selectedEvent ? eventScoreFields($selectedEvent) : [];
$participants = $selectedEvent ? buildResultsParticipantOptions($selectedEvent) : [];
$rankingRows = ($selectedEvent && !empty($eventJudges))
    ? buildRankingRows($selectedEvent, $eventJudges, $allEventResults, $participants)
    : [];

if ($selectedEvent && $selectedFacultyId > 0) {
    $isTeamEvent = (($selectedEvent['event_type'] ?? 'single') === 'team');
    $resultsByIdentity = [];

    foreach ($results as $row) {
        $identity = resultsParticipantIdentity($row, $isTeamEvent);
        if ($identity === '') {
            continue;
        }
        $resultsByIdentity[$identity] = $row;
    }

    $expandedResults = [];
    $sourceRows = !empty($rankingRows) ? $rankingRows : $participants;

    foreach ($sourceRows as $sourceRow) {
        $identity = resultsParticipantIdentity($sourceRow, $isTeamEvent);
        if ($identity !== '' && isset($resultsByIdentity[$identity])) {
            $expandedResults[] = $resultsByIdentity[$identity];
            continue;
        }

        $blank = [
            'participant_name' => $sourceRow['participant_name'] ?? '',
            'participant_code' => $sourceRow['participant_code'] ?? '',
            'team_name' => $sourceRow['team_name'] ?? '',
            'faculty_name' => $selectedFacultyName,
            'score' => 0,
            'max_score' => $selectedEvent['evaluation_max_score'] ?? 0,
            'comments' => '',
            'created_at' => '',
            'status' => 'draft',
        ];
        foreach ($scoreFields as $field) {
            $blank[$field['column']] = 0;
        }
        $expandedResults[] = $blank;
    }

    $results = $expandedResults;
}

if ($selectedEvent && isset($_GET['export']) && in_array($_GET['export'], ['csv', 'xlsx'], true)) {
    if ($_GET['export'] === 'xlsx' && $selectedFacultyId > 0) {
        $coordinators = eventCoordinatorNames($conn, (int) $selectedEventId);
        $rankByIdentity = [];
        foreach ($rankingRows as $rankingRow) {
            $identity = resultsParticipantIdentity($rankingRow, (($selectedEvent['event_type'] ?? 'single') === 'team'));
            $rankByIdentity[$identity] = (string) ($rankingRow['rank_label'] ?? '');
        }

        $sheetRows = [];
        foreach ($results as $row) {
            $identity = resultsParticipantIdentity($row, (($selectedEvent['event_type'] ?? 'single') === 'team'));
            $row['position'] = $rankByIdentity[$identity] ?? '';
            $sheetRows[] = $row;
        }

        $payload = excelScoreSheetPayload(
            $selectedEvent,
            $selectedFacultyName !== '' ? $selectedFacultyName : 'Judge',
            $scoreFields,
            $sheetRows,
            $coordinators
        );
        $fileName = preg_replace('/[^A-Za-z0-9_-]+/', '_', $selectedEvent['event_name']) . '_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $selectedFacultyName !== '' ? $selectedFacultyName : 'judge') . '_score_sheet.xlsx';
        $build = generateFacultyScoreSheet($payload, $fileName);

        if ($build['success']) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename=' . basename($build['path']));
            header('Content-Length: ' . (string) filesize($build['path']));
            readfile($build['path']);
            exit();
        }

        downloadFacultyScoreSheetXlsFallback($payload, $fileName);
    }

    $filename = preg_replace('/[^A-Za-z0-9_-]+/', '_', $selectedEvent['event_name']) . '_results.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    fputcsv($output, ['Event Name', (string) $selectedEvent['event_name']]);
    fputcsv($output, ['Judge Name', $selectedFacultyName !== '' ? $selectedFacultyName : 'All Faculty']);
    fputcsv($output, ['Event Type', (($selectedEvent['event_type'] ?? 'single') === 'team') ? 'Team' : 'Single']);
    fputcsv($output, []);

    $headers = ['Event Name', 'Judge Name'];
    foreach (detailedExportIdentifierHeaders($selectedEvent) as $header) {
        $headers[] = $header;
    }
    foreach ($scoreFields as $field) {
        $headers[] = $field['label'] . ' (Max ' . $field['max_score'] . ')';
    }
    $headers[] = 'Total Score (Max ' . ($selectedEvent['evaluation_max_score'] ?? 0) . ')';
    $headers[] = 'Status';
    $headers[] = 'Comments';
    $headers[] = 'Updated';
    fputcsv($output, $headers);

    foreach ($results as $row) {
        $line = [
            (string) $selectedEvent['event_name'],
            $row['faculty_name'] ?? $selectedFacultyName,
        ];
        foreach (detailedExportIdentifierValues($selectedEvent, $row) as $value) {
            $line[] = $value;
        }
        foreach ($scoreFields as $field) {
            $line[] = $row[$field['column']] ?? 0;
        }
        $line[] = $row['score'] ?? 0;
        $line[] = judgmentStatusLabel($row);
        $line[] = $row['comments'] ?? '';
        $line[] = $row['created_at'] ?? '';
        fputcsv($output, $line);
    }

    fclose($output);
    exit();
}

if ($selectedEvent && isset($_GET['export']) && $_GET['export'] === 'ranking') {
    $payload = excelFinalResultPayload($selectedEvent, $eventJudges, $rankingRows);
    $fileName = preg_replace('/[^A-Za-z0-9_-]+/', '_', $selectedEvent['event_name']) . '_final_list.xlsx';
    $build = generateFinalResultSheet($payload, $fileName);

    if ($build['success']) {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename=' . basename($build['path']));
        header('Content-Length: ' . (string) filesize($build['path']));
        readfile($build['path']);
        exit();
    }

    downloadFinalResultSheetXlsFallback($payload, $fileName);

    $filename = preg_replace('/[^A-Za-z0-9_-]+/', '_', $selectedEvent['event_name']) . '_final_list.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    fputcsv($output, ['Event Name', (string) $selectedEvent['event_name']]);
    fputcsv($output, ['Event Type', (($selectedEvent['event_type'] ?? 'single') === 'team') ? 'Team' : 'Single']);
    fputcsv($output, []);

    $headers = ['Position'];
    foreach (detailedExportIdentifierHeaders($selectedEvent) as $header) {
        $headers[] = $header;
    }
    foreach ($eventJudges as $judge) {
        $headers[] = (string) ($judge['faculty_name'] ?? 'Judge');
    }
    $headers[] = 'Grand Total';
    fputcsv($output, $headers);

    foreach ($rankingRows as $row) {
        $line = [(string) ($row['rank_label'] ?? '')];
        foreach (detailedExportIdentifierValues($selectedEvent, $row) as $value) {
            $line[] = $value;
        }
        foreach ($eventJudges as $judge) {
            $facultyName = (string) ($judge['faculty_name'] ?? '');
            $line[] = (float) ($row['faculty_scores'][$facultyName] ?? 0);
        }
        $line[] = (float) ($row['total_score'] ?? 0);
        fputcsv($output, $line);
    }

    fclose($output);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Evaluation Results - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .faculty-chip-list {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 10px;
        }

        .faculty-chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 10px;
            border-radius: 999px;
            background: #f1f4fb;
            color: #42506b;
            font-size: 12px;
            font-weight: 600;
        }

        .faculty-chip a {
            color: #4f46e5;
            text-decoration: none;
            font-weight: 700;
        }

        .results-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 16px;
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
            <?php $adminSidebarActive = 'evaluation_results'; require __DIR__ . '/partials/admin-sidebar.php'; ?>

            <main class="main-content">
                <h2>Evaluation Results</h2>

                <div class="form-container">
                    <h3>View Results</h3>
                    <form method="GET" action="">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="event_id">Event</label>
                                <select id="event_id" name="event_id" onchange="this.form.submit()">
                                    <?php foreach ($events as $event): ?>
                                        <option value="<?php echo (int) $event['id']; ?>" <?php echo (int) $event['id'] === $selectedEventId ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($event['event_name'] . ' | ' . $event['event_id_unique']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="faculty_id">Faculty View</label>
                                <select id="faculty_id" name="faculty_id" onchange="this.form.submit()">
                                    <option value="0">All Faculty</option>
                                    <?php foreach ($eventJudges as $judge): ?>
                                        <option value="<?php echo (int) $judge['id']; ?>" <?php echo (int) $judge['id'] === $selectedFacultyId ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($judge['faculty_name'] . ' | ' . $judge['role']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="card">
                    <div class="results-actions">
                        <h4 style="margin: 0;">
                            <?php if ($selectedEvent): ?>
                                <?php echo htmlspecialchars($selectedEvent['event_name']); ?> Results
                            <?php else: ?>
                                No Event Selected
                            <?php endif; ?>
                        </h4>
                        <?php if ($selectedEvent): ?>
                            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                <a
                                    href="evaluation-results.php?event_id=<?php echo (int) $selectedEventId; ?><?php echo $selectedFacultyId > 0 ? '&faculty_id=' . (int) $selectedFacultyId : ''; ?>&export=<?php echo $selectedFacultyId > 0 ? 'xlsx' : 'csv'; ?>"
                                    class="btn"
                                    style="width: auto; text-decoration: none;"
                                >
                                    Download Detailed Excel
                                </a>
                                <a
                                    href="evaluation-results.php?event_id=<?php echo (int) $selectedEventId; ?>&export=ranking"
                                    class="btn"
                                    style="width: auto; text-decoration: none;"
                                >
                                    Final List
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($eventJudges)): ?>
                        <div>
                            <strong>Assigned Faculty</strong>
                            <div class="faculty-chip-list">
                                <?php foreach ($eventJudges as $judge): ?>
                                    <span class="faculty-chip">
                                        <span><?php echo htmlspecialchars($judge['faculty_name'] . ' (' . $judge['role'] . ')'); ?></span>
                                        <a href="evaluation-results.php?event_id=<?php echo (int) $selectedEventId; ?>&faculty_id=<?php echo (int) $judge['id']; ?>">View Score</a>
                                        <a href="evaluation-results.php?event_id=<?php echo (int) $selectedEventId; ?>&faculty_id=<?php echo (int) $judge['id']; ?>&export=xlsx">Download</a>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($selectedEvent && !empty($rankingRows)): ?>
                        <div style="margin: 22px 0;">
                            <h4 style="margin-bottom: 12px;">Leaderboard</h4>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Position</th>
                                        <th><?php echo (($selectedEvent['event_type'] ?? 'single') === 'team') ? 'Team' : 'Participant'; ?></th>
                                        <?php foreach ($eventJudges as $judge): ?>
                                            <th><?php echo htmlspecialchars((string) $judge['faculty_name']); ?></th>
                                        <?php endforeach; ?>
                                        <th>Grand Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rankingRows as $row): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars((string) $row['rank_label']); ?></strong></td>
                                            <td>
                                                <?php if (($selectedEvent['event_type'] ?? 'single') === 'team'): ?>
                                                    <?php echo htmlspecialchars((string) ($row['team_name'] ?: $row['participant_name'])); ?>
                                                <?php else: ?>
                                                    <?php echo htmlspecialchars((string) $row['participant_name']); ?>
                                                    <?php if (!empty($row['participant_code'])): ?>
                                                        <br><small>ID: <?php echo htmlspecialchars((string) $row['participant_code']); ?></small>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                            <?php foreach ($eventJudges as $judge): ?>
                                                <td><?php echo htmlspecialchars((string) ($row['faculty_scores'][$judge['faculty_name']] ?? 0)); ?></td>
                                            <?php endforeach; ?>
                                            <td><strong><?php echo htmlspecialchars((string) $row['total_score']); ?></strong></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                    <?php if ($selectedEvent && !empty($results)): ?>
                        <table>
                            <thead>
                                <tr>
                                    <th><?php echo (($selectedEvent['event_type'] ?? 'single') === 'team') ? 'Team' : 'Participant'; ?></th>
                                    <th>Faculty</th>
                                    <?php foreach ($scoreFields as $field): ?>
                                        <th><?php echo htmlspecialchars($field['label']); ?></th>
                                    <?php endforeach; ?>
                                    <th>Total Score</th>
                                    <th>Status</th>
                                    <th>Comments</th>
                                    <th>Updated</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($results as $row): ?>
                                    <tr>
                                        <td>
                                            <?php if (($selectedEvent['event_type'] ?? 'single') === 'team'): ?>
                                                <strong><?php echo htmlspecialchars((string) ($row['team_name'] ?: $row['participant_name'])); ?></strong>
                                            <?php else: ?>
                                                <strong><?php echo htmlspecialchars((string) $row['participant_name']); ?></strong><br>
                                            <?php endif; ?>
                                            <?php if (($selectedEvent['event_type'] ?? 'single') !== 'team' && !empty($row['participant_code'])): ?>
                                                <small>ID: <?php echo htmlspecialchars((string) $row['participant_code']); ?></small><br>
                                            <?php endif; ?>
                                            <?php if (($selectedEvent['event_type'] ?? 'single') !== 'team' && !empty($row['team_name'])): ?>
                                                <small>Team: <?php echo htmlspecialchars((string) $row['team_name']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars((string) ($row['faculty_name'] ?? 'N/A')); ?></td>
                                        <?php foreach ($scoreFields as $field): ?>
                                            <td>
                                                <?php echo htmlspecialchars((string) ($row[$field['column']] ?? 0)); ?>
                                                <br>
                                                <small>/ <?php echo htmlspecialchars((string) $field['max_score']); ?></small>
                                            </td>
                                        <?php endforeach; ?>
                                        <td>
                                            <strong><?php echo htmlspecialchars((string) ($row['score'] ?? 0)); ?></strong>
                                            <br>
                                            <small>/ <?php echo htmlspecialchars((string) ($row['max_score'] ?? ($selectedEvent['evaluation_max_score'] ?? 0))); ?></small>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo htmlspecialchars(judgmentStatusClass($row)); ?>">
                                                <?php echo htmlspecialchars(judgmentStatusLabel($row)); ?>
                                            </span>
                                        </td>
                                        <td><?php echo nl2br(htmlspecialchars((string) ($row['comments'] ?? ''))); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($row['created_at'] ?? '')); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php elseif ($selectedEvent): ?>
                        <div class="empty-state">
                            <p>No evaluation results found for this event yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <p>No events available yet.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>

    <script>
        (function () {
            const refreshMs = 5000;
            let currentRefreshVersion = <?php echo json_encode(evaluationResultsRefreshVersion($conn, $selectedEventId, $currentFestId)); ?>;

            function shouldPauseRefresh() {
                const active = document.activeElement;
                if (!active) {
                    return false;
                }

                return ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(active.tagName) !== -1;
            }

            function checkForEvaluationResultUpdates() {
                if (shouldPauseRefresh()) {
                    return;
                }

                const url = new URL(window.location.href);
                url.searchParams.set('poll', 'version');

                fetch(url.toString(), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    cache: 'no-store'
                })
                    .then(function (response) {
                        return response.ok ? response.json() : null;
                    })
                    .then(function (payload) {
                        if (!payload || !payload.success || !payload.version || payload.version === currentRefreshVersion) {
                            return;
                        }

                        currentRefreshVersion = payload.version;
                        window.location.reload();
                    })
                    .catch(function () {
                    });
            }

            window.setInterval(checkForEvaluationResultUpdates, refreshMs);
        }());
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
