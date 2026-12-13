<?php
require_once '../includes/config.php';
require_once '../includes/faculty_api.php';
require_once '../includes/judgment_helpers.php';
require_once '../includes/student_api.php';
require_once '../includes/team_api.php';
require_once '../includes/fest_context.php';

requireAdmin();
$currentFest = currentEventFest($conn);
$currentFestId = currentEventFestId($conn);
syncFacultyUsersFromApi($conn);
syncExpiredJudgments($conn);

$message = trim((string) ($_GET['message'] ?? ''));
$messageType = trim((string) ($_GET['type'] ?? 'success'));

function adminJudgmentsRedirect(string $message = '', string $type = 'success', array $params = []): void
{
    $query = [];
    if (!empty($params['event_id'])) {
        $query['event_id'] = (int) $params['event_id'];
    }
    if (!empty($params['faculty_id'])) {
        $query['faculty_id'] = (int) $params['faculty_id'];
    }
    if (!empty($params['participant_key'])) {
        $query['participant_key'] = (string) $params['participant_key'];
    }
    if ($message !== '') {
        $query['message'] = $message;
        $query['type'] = $type;
    }

    header('Location: judgments.php' . (!empty($query) ? '?' . http_build_query($query) : ''));
    exit();
}

function buildAdminParticipantOptions(array $event): array
{
    $participants = [];

    if (($event['event_type'] ?? 'single') === 'team') {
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
                'label' => 'Team ' . $teamName,
            ];
        }

        uasort($participants, static function (array $a, array $b): int {
            return strcmp($a['team_name'], $b['team_name']);
        });

        return $participants;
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
            'label' => trim($code . ' - ' . $name, ' -'),
        ];
    }
    uasort($participants, static function (array $a, array $b): int {
        return strcmp($a['label'], $b['label']);
    });

    return $participants;
}

function adminJudgmentsRefreshVersion(mysqli $conn, int $selectedEventId, int $festId): string
{
    $versionData = [
        'event_id' => $selectedEventId,
        'events' => [],
        'event_faculty' => [],
        'judgments' => [],
    ];

    if (tableExists($conn, 'events')) {
        $result = $conn->query(
            "SELECT id, event_name, status, evaluation_enabled, evaluation_max_score, evaluation_duration_seconds, evaluation_score_count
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
        $selectColumns = ['id', 'faculty_id', 'role', 'is_view_allowed'];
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
            "SELECT id, faculty_id, participant_name, participant_code, team_name, score, status, created_at, timer_started_at, timer_ends_at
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_evaluation_settings'])) {
    $eventId = (int) ($_POST['event_id'] ?? 0);
    $durationMinutes = max(1, (int) ($_POST['evaluation_duration_minutes'] ?? 5));
    $evaluationEnabled = isset($_POST['evaluation_enabled']) ? 1 : 0;
    $durationSeconds = $durationMinutes * 60;
    $scoreCount = max(1, min(5, (int) ($_POST['evaluation_score_count'] ?? 2)));
    $scoreLabel1 = trim((string) ($_POST['evaluation_score_label_1'] ?? 'Score 1'));
    $scoreLabel2 = trim((string) ($_POST['evaluation_score_label_2'] ?? 'Score 2'));
    $scoreLabel3 = trim((string) ($_POST['evaluation_score_label_3'] ?? 'Score 3'));
    $scoreLabel4 = trim((string) ($_POST['evaluation_score_label_4'] ?? 'Score 4'));
    $scoreLabel5 = trim((string) ($_POST['evaluation_score_label_5'] ?? 'Score 5'));
    $scoreMax1 = max(0.5, (float) ($_POST['evaluation_score_max_1'] ?? 0.5));
    $scoreMax2 = max(0.5, (float) ($_POST['evaluation_score_max_2'] ?? 0.5));
    $scoreMax3 = max(0.5, (float) ($_POST['evaluation_score_max_3'] ?? 0.5));
    $scoreMax4 = max(0.5, (float) ($_POST['evaluation_score_max_4'] ?? 0.5));
    $scoreMax5 = max(0.5, (float) ($_POST['evaluation_score_max_5'] ?? 0.5));
    $allScoreMaxes = [$scoreMax1, $scoreMax2, $scoreMax3, $scoreMax4, $scoreMax5];
    $maxScore = array_sum(array_slice($allScoreMaxes, 0, $scoreCount));

    $stmt = $conn->prepare(
        "UPDATE events
         SET evaluation_enabled = ?, evaluation_max_score = ?, evaluation_duration_seconds = ?, evaluation_score_count = ?,
             evaluation_score_label_1 = ?, evaluation_score_label_2 = ?, evaluation_score_label_3 = ?, evaluation_score_label_4 = ?, evaluation_score_label_5 = ?,
             evaluation_score_max_1 = ?, evaluation_score_max_2 = ?, evaluation_score_max_3 = ?, evaluation_score_max_4 = ?, evaluation_score_max_5 = ?
         WHERE id = ? AND fest_id = ?"
    );
    $stmt->bind_param("idiisssssdddddii", $evaluationEnabled, $maxScore, $durationSeconds, $scoreCount, $scoreLabel1, $scoreLabel2, $scoreLabel3, $scoreLabel4, $scoreLabel5, $scoreMax1, $scoreMax2, $scoreMax3, $scoreMax4, $scoreMax5, $eventId, $currentFestId);

    if ($stmt->execute() && $stmt->affected_rows >= 0) {
        adminJudgmentsRedirect('Evaluation settings updated successfully.', 'success', [
            'event_id' => $eventId,
        ]);
    } else {
        $message = 'Unable to update evaluation settings.';
        $messageType = 'error';
    }
    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_judgment'])) {
    $eventId = (int) ($_POST['event_id'] ?? 0);
    $facultyId = (int) ($_POST['faculty_id'] ?? 0);
    $participantKey = trim((string) ($_POST['participant_key'] ?? ''));
    $judgmentId = (int) ($_POST['judgment_id'] ?? 0);
    $comments = trim((string) ($_POST['comments'] ?? ''));

    $eventStmt = $conn->prepare("SELECT * FROM events WHERE id = ? AND fest_id = ?");
    $eventStmt->bind_param("ii", $eventId, $currentFestId);
    $eventStmt->execute();
    $eventResult = $eventStmt->get_result();
    $eventConfig = $eventResult ? $eventResult->fetch_assoc() : null;
    $eventStmt->close();

    $participantOptions = $eventConfig ? buildAdminParticipantOptions($eventConfig) : [];
    $selectedParticipant = $participantOptions[$participantKey] ?? null;

    if ($eventId <= 0 || $facultyId <= 0 || !$selectedParticipant || !$eventConfig || $judgmentId <= 0) {
        $message = 'Choose event, faculty judge, and participant from an existing faculty score record first.';
        $messageType = 'error';
    } else {
        $scoreInput = [
            'score_1' => (float) ($_POST['score_1'] ?? 0),
            'score_2' => (float) ($_POST['score_2'] ?? 0),
            'score_3' => (float) ($_POST['score_3'] ?? 0),
            'score_4' => (float) ($_POST['score_4'] ?? 0),
            'score_5' => (float) ($_POST['score_5'] ?? 0),
        ];
        $scoreInput = judgmentSanitizedScoreInput($scoreInput, $eventConfig);
        $score = judgmentScoreTotalFromInput($scoreInput, $eventConfig);

        $checkStmt = $conn->prepare(
            "SELECT id
             FROM judgments
             WHERE id = ? AND event_id = ? AND faculty_id = ?"
        );
        $checkStmt->bind_param("iii", $judgmentId, $eventId, $facultyId);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        $judgmentExists = $checkResult instanceof mysqli_result && $checkResult->num_rows > 0;
        $checkStmt->close();

        if (!$judgmentExists) {
            $message = 'That faculty score record was not found.';
            $messageType = 'error';
        } else {
            $stmt = $conn->prepare(
                "UPDATE judgments
                 SET score_1 = ?, score_2 = ?, score_3 = ?, score_4 = ?, score_5 = ?, score = ?, comments = ?
                 WHERE id = ?"
            );
            $stmt->bind_param(
                "ddddddsi",
                $scoreInput['score_1'],
                $scoreInput['score_2'],
                $scoreInput['score_3'],
                $scoreInput['score_4'],
                $scoreInput['score_5'],
                $score,
                $comments,
                $judgmentId
            );

            if ($stmt->execute()) {
                adminJudgmentsRedirect('Judgment updated successfully.', 'success', [
                    'event_id' => $eventId,
                    'faculty_id' => $facultyId,
                    'participant_key' => $participantKey,
                ]);
            } else {
                $message = 'Unable to update judgment.';
                $messageType = 'error';
            }
            $stmt->close();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_judgment'])) {
    $judgmentId = (int) ($_POST['jid'] ?? 0);
    $redirectParams = [
        'event_id' => (int) ($_POST['event_id'] ?? 0),
        'faculty_id' => (int) ($_POST['faculty_id'] ?? 0),
        'participant_key' => trim((string) ($_POST['participant_key'] ?? '')),
    ];
    $targetStmt = $conn->prepare(
        "SELECT j.id, j.event_id, j.faculty_id, j.participant_name, j.participant_code, j.team_name
         FROM judgments j
         JOIN events e ON e.id = j.event_id
         WHERE j.id = ? AND e.fest_id = ?"
    );
    $targetStmt->bind_param("ii", $judgmentId, $currentFestId);
    $targetStmt->execute();
    $targetResult = $targetStmt->get_result();
    $targetRow = $targetResult instanceof mysqli_result ? $targetResult->fetch_assoc() : null;
    $targetStmt->close();

    if (!$targetRow) {
        adminJudgmentsRedirect('Judgment record was already removed.', 'error', $redirectParams);
    }

    $conn->begin_transaction();
    try {
        if (trim((string) ($targetRow['team_name'] ?? '')) !== '') {
            $deleteStmt = $conn->prepare(
                "DELETE FROM judgments
                 WHERE event_id = ? AND faculty_id = ? AND COALESCE(team_name, participant_name) = ?"
            );
            $teamLookup = trim((string) ($targetRow['team_name'] ?: $targetRow['participant_name']));
            $deleteStmt->bind_param(
                "iis",
                $targetRow['event_id'],
                $targetRow['faculty_id'],
                $teamLookup
            );
        } else {
            $deleteStmt = $conn->prepare(
                "DELETE FROM judgments
                 WHERE event_id = ? AND faculty_id = ? AND participant_name = ? AND COALESCE(participant_code, '') = ? AND COALESCE(team_name, '') = ''"
            );
            $participantName = trim((string) ($targetRow['participant_name'] ?? ''));
            $participantCode = trim((string) ($targetRow['participant_code'] ?? ''));
            $deleteStmt->bind_param(
                "iiss",
                $targetRow['event_id'],
                $targetRow['faculty_id'],
                $participantName,
                $participantCode
            );
        }

        $deleteStmt->execute();
        $deletedCount = $deleteStmt->affected_rows;
        $deleteStmt->close();
        $conn->commit();

        if ($deletedCount > 0) {
            adminJudgmentsRedirect('Judgment deleted successfully.', 'success', $redirectParams);
        }

        adminJudgmentsRedirect('Judgment record was already removed.', 'error', $redirectParams);
    } catch (Throwable $exception) {
        $conn->rollback();
        $message = 'Unable to delete judgment.';
        $messageType = 'error';
    }
}

$events = [];
$eventResult = $conn->query(
    "SELECT id, event_name, event_type, status, evaluation_enabled, evaluation_max_score, evaluation_duration_seconds,
            evaluation_score_count, evaluation_score_label_1, evaluation_score_label_2, evaluation_score_label_3,
            evaluation_score_label_4, evaluation_score_label_5, evaluation_score_max_1, evaluation_score_max_2,
            evaluation_score_max_3, evaluation_score_max_4, evaluation_score_max_5
     FROM events
     WHERE fest_id = " . (int) $currentFestId . "
     ORDER BY start_date DESC, id DESC"
);
if ($eventResult instanceof mysqli_result) {
    while ($row = $eventResult->fetch_assoc()) {
        $events[] = $row;
    }
}

$selectedEventId = isset($_GET['event_id']) ? (int) $_GET['event_id'] : ((int) ($_POST['event_id'] ?? ($events[0]['id'] ?? 0)));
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
        'version' => adminJudgmentsRefreshVersion($conn, $selectedEventId, $currentFestId),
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

$liveEvaluations = [];
if ($selectedEventId > 0) {
    $liveStmt = $conn->prepare(
        "SELECT
            j.*,
            COALESCE(NULLIF(u.full_name, ''), u.username) AS faculty_name
         FROM judgments j
         LEFT JOIN users u ON u.id = j.faculty_id
         WHERE j.event_id = ?
         ORDER BY j.created_at DESC, j.id DESC"
    );
    $liveStmt->bind_param("i", $selectedEventId);
    $liveStmt->execute();
    $liveResult = $liveStmt->get_result();
    if ($liveResult instanceof mysqli_result) {
        while ($row = $liveResult->fetch_assoc()) {
            if (!judgmentIsOpen($row)) {
                continue;
            }
            $liveEvaluations[] = $row;
        }
    }
    $liveStmt->close();
}

$eventParticipants = $selectedEvent ? buildAdminParticipantOptions($selectedEvent) : [];
$selectedFacultyId = isset($_GET['faculty_id']) ? (int) $_GET['faculty_id'] : ((int) ($_POST['faculty_id'] ?? 0));
if ($selectedFacultyId <= 0 && !empty($eventJudges)) {
    $selectedFacultyId = (int) $eventJudges[0]['id'];
}

$selectedParticipantKey = isset($_GET['participant_key']) ? trim((string) $_GET['participant_key']) : trim((string) ($_POST['participant_key'] ?? ''));
if ($selectedParticipantKey === '' && !empty($eventParticipants)) {
    $participantKeys = array_keys($eventParticipants);
    $selectedParticipantKey = (string) $participantKeys[0];
}

$selectedParticipant = $eventParticipants[$selectedParticipantKey] ?? null;
$editableJudgment = null;

if ($selectedEventId > 0 && $selectedFacultyId > 0 && $selectedEvent && !empty($eventParticipants)) {
    $existingJudgmentLookup = [];
    $lookupStmt = $conn->prepare(
        "SELECT id, participant_name, participant_code, team_name
         FROM judgments
         WHERE event_id = ? AND faculty_id = ?
         ORDER BY id DESC"
    );
    $lookupStmt->bind_param("ii", $selectedEventId, $selectedFacultyId);
    $lookupStmt->execute();
    $lookupResult = $lookupStmt->get_result();
    if ($lookupResult instanceof mysqli_result) {
        while ($lookupRow = $lookupResult->fetch_assoc()) {
            $lookupKey = (($selectedEvent['event_type'] ?? 'single') === 'team')
                ? sha1('team|' . trim((string) ($lookupRow['team_name'] ?? $lookupRow['participant_name'] ?? '')))
                : sha1(
                    'single|' .
                    trim((string) ($lookupRow['participant_code'] ?? '')) . '|' .
                    trim((string) ($lookupRow['participant_name'] ?? ''))
                );
            if (!isset($existingJudgmentLookup[$lookupKey])) {
                $existingJudgmentLookup[$lookupKey] = true;
            }
        }
    }
    $lookupStmt->close();

    if ($selectedParticipant === null || !isset($existingJudgmentLookup[$selectedParticipantKey])) {
        foreach ($eventParticipants as $participantKey => $participantOption) {
            if (isset($existingJudgmentLookup[$participantKey])) {
                $selectedParticipantKey = (string) $participantKey;
                $selectedParticipant = $participantOption;
                break;
            }
        }
    }
}

if ($selectedEventId > 0 && $selectedFacultyId > 0 && $selectedParticipant) {
    $participantName = $selectedParticipant['participant_name'];
    $participantCode = $selectedParticipant['participant_code'];
    $teamName = $selectedParticipant['team_name'];

    if (($selectedEvent['event_type'] ?? 'single') === 'team') {
        $judgmentStmt = $conn->prepare(
            "SELECT *
             FROM judgments
             WHERE event_id = ? AND faculty_id = ? AND COALESCE(team_name, participant_name) = ?
             ORDER BY id DESC
             LIMIT 1"
        );
        $teamLookup = $teamName !== '' ? $teamName : $participantName;
        $judgmentStmt->bind_param("iis", $selectedEventId, $selectedFacultyId, $teamLookup);
    } else {
        $judgmentStmt = $conn->prepare(
            "SELECT *
             FROM judgments
             WHERE event_id = ? AND faculty_id = ? AND participant_name = ? AND COALESCE(participant_code, '') = ? AND COALESCE(team_name, '') = ?
             ORDER BY id DESC
             LIMIT 1"
        );
        $judgmentStmt->bind_param("iisss", $selectedEventId, $selectedFacultyId, $participantName, $participantCode, $teamName);
    }
    $judgmentStmt->execute();
    $judgmentFetchResult = $judgmentStmt->get_result();
    $editableJudgment = $judgmentFetchResult ? $judgmentFetchResult->fetch_assoc() : null;
    $judgmentStmt->close();
}

$judgments = [];
if ($selectedEventId > 0) {
    $judgmentStmt = $conn->prepare(
        "SELECT
            j.*,
            e.event_name,
            COALESCE(NULLIF(u.full_name, ''), u.username) AS faculty_name
         FROM judgments j
         LEFT JOIN events e ON e.id = j.event_id
         LEFT JOIN users u ON u.id = j.faculty_id
         WHERE j.event_id = ?
         ORDER BY j.created_at DESC, j.id DESC"
    );
    $judgmentStmt->bind_param("i", $selectedEventId);
    $judgmentStmt->execute();
    $judgmentResult = $judgmentStmt->get_result();
    if ($judgmentResult instanceof mysqli_result) {
        while ($row = $judgmentResult->fetch_assoc()) {
            $judgments[] = $row;
        }
    }
    $judgmentStmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Judgment List - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/searchable-select.css">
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
            <?php $adminSidebarActive = 'judgments'; require __DIR__ . '/partials/admin-sidebar.php'; ?>

            <main class="main-content">
                <h2>Judgment/Evaluation List</h2>

                <?php if ($message !== ''): ?>
                    <div class="alert alert-<?php echo $messageType === 'error' ? 'error' : 'success'; ?>"><?php echo htmlspecialchars($message); ?></div>
                <?php endif; ?>

                <div class="form-container">
                    <h3>Evaluation Settings</h3>
                    <p style="margin-bottom: 16px; color: #666;">Faculty stopwatch uses the timer you set here. After the stopwatch ends, faculty gets 1 minute to enter the score.</p>
                    <form method="GET" action="" style="margin-bottom: 20px;">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="event_id_filter">Event</label>
                                <select id="event_id_filter" name="event_id" onchange="this.form.submit()" data-searchable data-search-placeholder="Search events...">
                                    <?php foreach ($events as $event): ?>
                                        <option value="<?php echo (int) $event['id']; ?>" <?php echo (int) $event['id'] === $selectedEventId ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($event['event_name'] . ' | ' . ucfirst((string) ($event['event_type'] ?? 'single'))); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </form>

                    <?php if ($selectedEvent): ?>
                        <div class="card" style="margin-bottom: 20px;">
                            <h4 style="margin-bottom: 12px;">Selected Event Summary</h4>
                            <div class="form-row">
                                <div>
                                    <strong>Event Name:</strong> <?php echo htmlspecialchars((string) $selectedEvent['event_name']); ?><br>
                                    <strong>Event Type:</strong> <?php echo htmlspecialchars(ucfirst((string) ($selectedEvent['event_type'] ?? 'single'))); ?><br>
                                    <strong>Scoring Mode:</strong> <?php echo (($selectedEvent['event_type'] ?? 'single') === 'team') ? 'Team Score' : 'Participant Score'; ?><br>
                                    <strong>Assigned Faculty Judges:</strong> <?php echo count($eventJudges); ?><br>
                                    <?php if (!empty($eventJudges)): ?>
                                        <strong>Judge List:</strong>
                                        <?php
                                        $judgeLabels = [];
                                        foreach ($eventJudges as $judge) {
                                            $judgeLabels[] = $judge['faculty_name'] . ' (' . $judge['role'] . ')';
                                        }
                                        echo htmlspecialchars(implode(', ', $judgeLabels));
                                        ?>
                                    <?php else: ?>
                                        <strong>Judge List:</strong> No faculty assigned yet
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="card" style="margin-bottom: 20px;">
                            <h4 style="margin-bottom: 12px;">Live Faculty Monitoring</h4>
                            <?php if (!empty($liveEvaluations)): ?>
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Faculty</th>
                                            <th><?php echo (($selectedEvent['event_type'] ?? 'single') === 'team') ? 'Team' : 'Participant'; ?></th>
                                            <th>Timer Started</th>
                                            <th>Timer Ends</th>
                                            <th>Live Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($liveEvaluations as $liveRow): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars((string) ($liveRow['faculty_name'] ?? 'Faculty')); ?></td>
                                                <td>
                                                    <?php if (($selectedEvent['event_type'] ?? 'single') === 'team'): ?>
                                                        <strong><?php echo htmlspecialchars((string) ($liveRow['team_name'] ?: $liveRow['participant_name'])); ?></strong>
                                                    <?php else: ?>
                                                        <strong><?php echo htmlspecialchars((string) $liveRow['participant_name']); ?></strong><br>
                                                        <?php if (!empty($liveRow['participant_code'])): ?>
                                                            <small>Student ID: <?php echo htmlspecialchars((string) $liveRow['participant_code']); ?></small>
                                                        <?php endif; ?>
                                                        <?php if (!empty($liveRow['team_name'])): ?>
                                                            <br><small>Team: <?php echo htmlspecialchars((string) $liveRow['team_name']); ?></small>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo htmlspecialchars((string) ($liveRow['timer_started_at'] ?? '-')); ?></td>
                                                <td><?php echo htmlspecialchars((string) ($liveRow['timer_ends_at'] ?? '-')); ?></td>
                                                <td>
                                                    <span class="badge <?php echo htmlspecialchars(judgmentStatusClass($liveRow)); ?>">
                                                        <?php echo htmlspecialchars(judgmentStatusLabel($liveRow)); ?>
                                                    </span><br>
                                                    <small><?php echo htmlspecialchars(judgmentTimerSummary($liveRow)); ?></small>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <p style="margin: 0; color: #666;">No faculty timer is currently running for this event.</p>
                            <?php endif; ?>
                        </div>

                        <form method="POST" action="">
                            <input type="hidden" name="event_id" value="<?php echo (int) $selectedEvent['id']; ?>">
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="evaluation_max_score">Max Score</label>
                                    <input type="number" id="evaluation_max_score" name="evaluation_max_score" min="1" step="0.5" value="<?php echo htmlspecialchars((string) $selectedEvent['evaluation_max_score']); ?>" readonly style="background:#f8fafc; color:#475569; cursor:not-allowed;">
                                </div>
                                <div class="form-group">
                                    <label for="evaluation_duration_minutes">Timer Duration (Minutes)</label>
                                    <input type="number" id="evaluation_duration_minutes" name="evaluation_duration_minutes" min="1" value="<?php echo evaluationDurationMinutes($selectedEvent); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label for="evaluation_score_count">Number of Score Fields</label>
                                    <input type="number" id="evaluation_score_count" name="evaluation_score_count" min="1" max="5" value="<?php echo htmlspecialchars((string) ($selectedEvent['evaluation_score_count'] ?? 2)); ?>" required>
                                </div>
                            </div>
                            <?php for ($i = 1; $i <= 5; $i += 2): ?>
                                <div class="form-row score-config-row" data-score-pair="<?php echo $i; ?>">
                                    <?php for ($j = $i; $j <= min($i + 1, 5); $j++): ?>
                                        <div class="form-group score-config-item" data-score-index="<?php echo $j; ?>">
                                            <label for="evaluation_score_label_<?php echo $j; ?>">Score Label <?php echo $j; ?></label>
                                            <input type="text" id="evaluation_score_label_<?php echo $j; ?>" name="evaluation_score_label_<?php echo $j; ?>" value="<?php echo htmlspecialchars((string) ($selectedEvent['evaluation_score_label_' . $j] ?? ('Score ' . $j))); ?>">
                                            <label for="evaluation_score_max_<?php echo $j; ?>" style="margin-top: 10px;">Max Score <?php echo $j; ?></label>
                                            <input type="number" id="evaluation_score_max_<?php echo $j; ?>" name="evaluation_score_max_<?php echo $j; ?>" min="0.5" step="0.5" value="<?php echo htmlspecialchars((string) ($selectedEvent['evaluation_score_max_' . $j] ?? ($selectedEvent['evaluation_max_score'] ?? 100))); ?>">
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            <?php endfor; ?>
                            <div class="form-row">
                                <div class="form-group" style="display: flex; align-items: center; gap: 10px;">
                                    <input type="checkbox" id="evaluation_enabled" name="evaluation_enabled" <?php echo !empty($selectedEvent['evaluation_enabled']) ? 'checked' : ''; ?>>
                                    <label for="evaluation_enabled" style="margin: 0;">Enable faculty timer-based evaluation for this event</label>
                                </div>
                            </div>
                            <button type="submit" name="save_evaluation_settings" class="btn" style="width: auto;">Save Evaluation Settings</button>
                        </form>
                    <?php else: ?>
                        <p>No events available yet.</p>
                    <?php endif; ?>
                </div>

                <div class="form-container">
                    <h3>Edit Faculty Score</h3>
                    <p style="margin-bottom: 16px; color: #666;">Choose event, faculty judge, and participant. If that faculty already submitted scores, all details will load automatically here and admin can update only the score record.</p>
                    <form method="POST" action="">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="event_id">Event *</label>
                                <select id="event_id" name="event_id" required data-searchable data-search-placeholder="Search events...">
                                    <option value="">-- Select Event --</option>
                                    <?php foreach ($events as $event): ?>
                                        <option value="<?php echo (int) $event['id']; ?>" <?php echo (int) $event['id'] === $selectedEventId ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($event['event_name'] . ' | Max Score: ' . $event['evaluation_max_score'] . ' | Timer: ' . ceil(((int) $event['evaluation_duration_seconds']) / 60) . ' min'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="faculty_id">Faculty Judge *</label>
                                <select id="faculty_id" name="faculty_id" required data-searchable data-search-placeholder="Search faculty judges...">
                                    <option value="">-- Select Event Judge --</option>
                                    <?php foreach ($eventJudges as $faculty): ?>
                                        <option value="<?php echo (int) $faculty['id']; ?>" <?php echo (int) $faculty['id'] === $selectedFacultyId ? 'selected' : ''; ?>><?php echo htmlspecialchars($faculty['faculty_name'] . ' | ' . $faculty['role']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="participant_key"><?php echo (($selectedEvent['event_type'] ?? 'single') === 'team') ? 'Team' : 'Participant'; ?> *</label>
                                <select id="participant_key" name="participant_key" required data-searchable data-search-placeholder="Search participants...">
                                    <option value="">-- Select Event <?php echo (($selectedEvent['event_type'] ?? 'single') === 'team') ? 'Team' : 'Participant'; ?> --</option>
                                    <?php foreach ($eventParticipants as $participant): ?>
                                        <option value="<?php echo htmlspecialchars($participant['key']); ?>" <?php echo $participant['key'] === $selectedParticipantKey ? 'selected' : ''; ?>><?php echo htmlspecialchars($participant['label']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <?php if ($editableJudgment): ?>
                            <input type="hidden" name="judgment_id" value="<?php echo (int) $editableJudgment['id']; ?>">
                            <div class="card" style="margin: 10px 0 20px;">
                                <h4>Loaded Faculty Details</h4>
                                <p><strong>Faculty:</strong> <?php echo htmlspecialchars((string) ($editableJudgment['faculty_name'] ?? '')); ?></p>
                                <?php if (($selectedEvent['event_type'] ?? 'single') === 'team'): ?>
                                    <p><strong>Team:</strong> <?php echo htmlspecialchars((string) ($editableJudgment['team_name'] ?: $editableJudgment['participant_name'])); ?></p>
                                <?php else: ?>
                                    <p><strong>Participant:</strong> <?php echo htmlspecialchars((string) $editableJudgment['participant_name']); ?></p>
                                <?php endif; ?>
                                <?php if (($selectedEvent['event_type'] ?? 'single') !== 'team' && !empty($editableJudgment['participant_code'])): ?>
                                    <p><strong>Participant ID:</strong> <?php echo htmlspecialchars((string) $editableJudgment['participant_code']); ?></p>
                                <?php endif; ?>
                                <?php if (($selectedEvent['event_type'] ?? 'single') !== 'team' && !empty($editableJudgment['team_name'])): ?>
                                    <p><strong>Team:</strong> <?php echo htmlspecialchars((string) $editableJudgment['team_name']); ?></p>
                                <?php endif; ?>
                                <p><strong>Status:</strong> <?php echo htmlspecialchars(judgmentStatusLabel($editableJudgment)); ?></p>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-error">No faculty score record found yet for this event, judge, and participant selection.</div>
                        <?php endif; ?>

                        <div class="form-row">
                            <?php foreach (eventScoreFields($selectedEvent ?? []) as $field): ?>
                                <div class="form-group">
                                    <label for="<?php echo htmlspecialchars($field['column']); ?>"><?php echo htmlspecialchars($field['label']); ?></label>
                                    <input type="number" id="<?php echo htmlspecialchars($field['column']); ?>" name="<?php echo htmlspecialchars($field['column']); ?>" min="0" max="<?php echo htmlspecialchars((string) $field['max_score']); ?>" step="0.5" value="<?php echo htmlspecialchars((string) ($editableJudgment[$field['column']] ?? '')); ?>" <?php echo $editableJudgment ? '' : 'disabled'; ?>>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="form-row full">
                            <div class="form-group">
                                <label for="comments">Comments</label>
                                <textarea id="comments" name="comments" rows="3" <?php echo $editableJudgment ? '' : 'disabled'; ?>><?php echo htmlspecialchars((string) ($editableJudgment['comments'] ?? '')); ?></textarea>
                            </div>
                        </div>

                        <button type="submit" name="add_judgment" class="btn" style="width: auto;" <?php echo $editableJudgment ? '' : 'disabled'; ?>>Update Judgment</button>
                    </form>
                </div>

                <div class="form-container">
                    <h3>All Judgments</h3>
                    <p style="margin-bottom: 16px; color: #666;">
                        For a cleaner score sheet with all participant scores and total score, open
                        <a href="evaluation-results.php<?php echo $selectedEventId > 0 ? '?event_id=' . (int) $selectedEventId : ''; ?>">Evaluation Results</a>.
                    </p>
                    <table>
                        <thead>
                            <tr>
                                <th>Event</th>
                                <th>Faculty</th>
                                <th>Participant</th>
                                <th>Score</th>
                                <th>Timer</th>
                                <th>Status</th>
                                <th>Created Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($judgments)): ?>
                                <?php foreach ($judgments as $row): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars((string) $row['event_name']); ?></td>
                                        <td><?php echo htmlspecialchars((string) $row['faculty_name']); ?></td>
                                        <td>
                                            <?php echo htmlspecialchars((string) $row['participant_name']); ?><br>
                                            <?php if (!empty($row['participant_code'])): ?>
                                                <small>ID: <?php echo htmlspecialchars((string) $row['participant_code']); ?></small><br>
                                            <?php endif; ?>
                                            <?php if (!empty($row['team_name'])): ?>
                                                <small>Team: <?php echo htmlspecialchars((string) $row['team_name']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars((string) ($row['score'] ?? 0) . '/' . (string) ($row['max_score'] ?? 100)); ?><br>
                                            <small>
                                                <?php
                                                $scoreParts = judgmentScoreParts($row, $row);
                                                $scoreLabels = [];
                                                foreach ($scoreParts as $part) {
                                                    $scoreLabels[] = $part['label'] . ': ' . $part['value'];
                                                }
                                                echo htmlspecialchars(implode(', ', $scoreLabels));
                                                ?>
                                            </small>
                                        </td>
                                        <td>
                                            <?php if (!empty($row['timer_started_at']) && !empty($row['timer_ends_at'])): ?>
                                                <?php echo htmlspecialchars((string) $row['timer_started_at']); ?><br>
                                                <small>to <?php echo htmlspecialchars((string) $row['timer_ends_at']); ?></small><br>
                                                <small><?php echo htmlspecialchars(judgmentTimerSummary($row)); ?></small>
                                            <?php else: ?>
                                                <span style="color: #999;">Manual</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge <?php echo htmlspecialchars(judgmentStatusClass($row)); ?>"><?php echo htmlspecialchars(judgmentStatusLabel($row)); ?></span></td>
                                        <td><?php echo htmlspecialchars((string) $row['created_at']); ?></td>
                                        <td>
                                            <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete this judgment?');">
                                                <input type="hidden" name="delete_judgment" value="1">
                                                <input type="hidden" name="jid" value="<?php echo (int) $row['id']; ?>">
                                                <input type="hidden" name="event_id" value="<?php echo (int) $selectedEventId; ?>">
                                                <input type="hidden" name="faculty_id" value="<?php echo (int) $selectedFacultyId; ?>">
                                                <input type="hidden" name="participant_key" value="<?php echo htmlspecialchars((string) $selectedParticipantKey); ?>">
                                                <button type="submit" class="action-btn delete-btn">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="8" style="text-align: center;">No judgments found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </main>
        </div>
    </div>
    <script src="../assets/js/searchable-select.js"></script>
    <script>
        (function () {
            let currentRefreshVersion = <?php echo json_encode(adminJudgmentsRefreshVersion($conn, $selectedEventId, $currentFestId)); ?>;
            const countInput = document.getElementById('evaluation_score_count');
            const addJudgmentEventInput = document.getElementById('event_id');
            const addJudgmentFacultyInput = document.getElementById('faculty_id');
            const addJudgmentParticipantInput = document.getElementById('participant_key');
            const currentUrl = new URL(window.location.href);
            if (!countInput) {
                [addJudgmentEventInput, addJudgmentFacultyInput, addJudgmentParticipantInput].forEach(function (element) {
                    if (!element) {
                        return;
                    }
                    element.addEventListener('change', function () {
                        syncSelection();
                    });
                });
                return;
            }

            function syncSelection() {
                const eventValue = addJudgmentEventInput ? addJudgmentEventInput.value : '';
                const facultyValue = addJudgmentFacultyInput ? addJudgmentFacultyInput.value : '';
                const participantValue = addJudgmentParticipantInput ? addJudgmentParticipantInput.value : '';

                if (eventValue) {
                    currentUrl.searchParams.set('event_id', eventValue);
                } else {
                    currentUrl.searchParams.delete('event_id');
                }

                if (facultyValue) {
                    currentUrl.searchParams.set('faculty_id', facultyValue);
                } else {
                    currentUrl.searchParams.delete('faculty_id');
                }

                if (participantValue) {
                    currentUrl.searchParams.set('participant_key', participantValue);
                } else {
                    currentUrl.searchParams.delete('participant_key');
                }

                window.location.href = currentUrl.toString();
            }

            function toggleScoreConfigInputs() {
                const count = parseInt(countInput.value || '1', 10);
                document.querySelectorAll('.score-config-item').forEach(function (item) {
                    const index = parseInt(item.getAttribute('data-score-index') || '0', 10);
                    item.style.display = index <= count ? '' : 'none';
                });

                updateCalculatedMaxScore();
            }

            function updateCalculatedMaxScore() {
                const totalInput = document.getElementById('evaluation_max_score');
                if (!totalInput) {
                    return;
                }

                const count = parseInt(countInput.value || '1', 10);
                let total = 0;

                for (let index = 1; index <= count; index++) {
                    const scoreInput = document.getElementById('evaluation_score_max_' + index);
                    if (!scoreInput) {
                        continue;
                    }

                    const value = parseFloat(scoreInput.value || '0');
                    if (!Number.isNaN(value)) {
                        total += value;
                    }
                }

                totalInput.value = total.toFixed(2);
            }

            countInput.addEventListener('input', toggleScoreConfigInputs);
            countInput.addEventListener('change', toggleScoreConfigInputs);
            document.querySelectorAll('input[id^="evaluation_score_max_"]').forEach(function (input) {
                input.addEventListener('input', updateCalculatedMaxScore);
                input.addEventListener('change', updateCalculatedMaxScore);
                input.addEventListener('wheel', function () {
                    input.blur();
                });
            });
            toggleScoreConfigInputs();

            [addJudgmentEventInput, addJudgmentFacultyInput, addJudgmentParticipantInput].forEach(function (element) {
                if (!element) {
                    return;
                }
                element.addEventListener('change', syncSelection);
            });

            if (addJudgmentEventInput && addJudgmentFacultyInput && !addJudgmentFacultyInput.value && addJudgmentFacultyInput.options.length > 1) {
                addJudgmentFacultyInput.selectedIndex = 1;
                syncSelection();
                return;
            }

            if (addJudgmentParticipantInput && !addJudgmentParticipantInput.value && addJudgmentParticipantInput.options.length > 1) {
                addJudgmentParticipantInput.selectedIndex = 1;
                syncSelection();
                return;
            }

            function checkForJudgmentUpdates() {
                const active = document.activeElement;
                if (active && ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(active.tagName) !== -1) {
                    return;
                }

                const pollUrl = new URL(window.location.href);
                pollUrl.searchParams.set('poll', 'version');

                fetch(pollUrl.toString(), {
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

            window.setInterval(checkForJudgmentUpdates, 5000);
        }());
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
