<?php
require_once '../includes/config.php';
require_once '../includes/judgment_helpers.php';
require_once '../includes/student_api.php';
require_once '../includes/team_api.php';
require_once '../includes/event_coordinator_helper.php';

function redirectAdminAwayFromFacultyEventDetail(): void
{
    if (isFaculty()) {
        return;
    }

    $eventId = (int) ($_GET['id'] ?? 0);
    $query = $eventId > 0 ? '?id=' . $eventId : '';
    $refererPath = strtolower((string) parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH));

    if (strpos($refererPath, '/admin/') !== false) {
        header('Location: ' . appUrl('admin/event-detail.php') . $query);
        exit();
    }

    if (empty($_COOKIE['EVENTMGMTADMIN'])) {
        return;
    }

    $currentFacultySessionName = session_name();
    session_write_close();

    session_name('EVENTMGMTADMIN');
    session_start();
    $isAdminSession = isAdmin();
    session_write_close();

    session_name($currentFacultySessionName);
    session_start();

    if ($isAdminSession) {
        header('Location: ' . appUrl('admin/event-detail.php') . $query);
        exit();
    }
}

redirectAdminAwayFromFacultyEventDetail();
requireFaculty();
syncExpiredJudgments($conn);

$eventId = (int) ($_GET['id'] ?? 0);
$facultyId = (int) $_SESSION['user_id'];
$message = '';
$messageType = 'success';

$checkStmt = $conn->prepare("SELECT role, is_view_allowed FROM event_faculty WHERE event_id = ? AND faculty_id = ?");
$checkStmt->bind_param("ii", $eventId, $facultyId);
$checkStmt->execute();
$assignmentResult = $checkStmt->get_result();
$assignment = $assignmentResult ? $assignmentResult->fetch_assoc() : null;
$checkStmt->close();

if (!$assignment) {
    header("Location: events.php");
    exit();
}

if ((int) ($assignment['is_view_allowed'] ?? 0) !== 1) {
    header("Location: events.php?message=" . urlencode('Admin has not allowed event view for this assignment yet.'));
    exit();
}

$eventStmt = $conn->prepare("SELECT * FROM events WHERE id = ?");
$eventStmt->bind_param("i", $eventId);
$eventStmt->execute();
$eventResult = $eventStmt->get_result();
$event = $eventResult ? $eventResult->fetch_assoc() : null;
$eventStmt->close();

if (!$event) {
    header("Location: events.php");
    exit();
}

$event = eventWithStudentCoordinator($event, eventStudentCoordinator($conn, $eventId));
$hasEvaluationMinRegistrationsColumn = columnExists($conn, 'events', 'evaluation_min_registrations');

function buildFacultyParticipantOptions(array $event): array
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
                'label' => 'Team ' . $teamName,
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
                            'label' => 'Team ' . $teamName,
                        ];
                    }
                }
                $stmt->close();
            }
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
                        'label' => trim($code . ' - ' . $name, ' -'),
                    ];
                }
            }
            $stmt->close();
        }
    }

    uasort($participants, static function (array $a, array $b): int {
        return strcmp($a['label'], $b['label']);
    });

    return $participants;
}

function facultyEvaluationRegistrationCount(array $participantOptions, bool $isTeamEvent): int
{
    if (!$isTeamEvent) {
        return count($participantOptions);
    }

    $teamNames = [];
    foreach ($participantOptions as $option) {
        $teamName = trim((string) ($option['team_name'] ?? $option['participant_name'] ?? ''));
        if ($teamName !== '') {
            $teamNames[strtolower($teamName)] = true;
        }
    }

    return count($teamNames);
}

function buildParticipantUsageMap(mysqli $conn, int $eventId, int $facultyId, bool $isTeamEvent): array
{
    $participantUsage = [];
    $stmt = $conn->prepare(
        "SELECT j.participant_name, j.participant_code, j.team_name, j.status,
                COALESCE(NULLIF(u.full_name, ''), u.username, 'Faculty') AS faculty_name
         FROM judgments j
         LEFT JOIN users u ON u.id = j.faculty_id
         WHERE event_id = ? AND j.faculty_id = ?"
    );
    $stmt->bind_param("ii", $eventId, $facultyId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            if ($isTeamEvent) {
                $key = sha1('team|' . trim((string) ($row['team_name'] ?? $row['participant_name'] ?? '')));
            } else {
                $key = sha1(
                    'single|' .
                    trim((string) ($row['participant_code'] ?? '')) . '|' .
                    trim((string) ($row['participant_name'] ?? ''))
                );
            }
            $existing = $participantUsage[$key] ?? null;
            $rawStatus = strtolower(trim((string) ($row['status'] ?? '')));
            if ($rawStatus === 'draft') {
                continue;
            }

            if ($rawStatus === 'active') {
                $normalizedStatus = 'active';
            } elseif ($rawStatus === 'absent') {
                $normalizedStatus = 'absent';
            } else {
                $normalizedStatus = 'completed';
            }

            if (
                !$existing ||
                ($existing['status'] !== 'active' && $normalizedStatus === 'active')
            ) {
                $participantUsage[$key] = [
                    'status' => $normalizedStatus,
                    'faculty_name' => trim((string) ($row['faculty_name'] ?? 'Faculty')),
                ];
            }
        }
    }

    $stmt->close();

    return $participantUsage;
}

function buildEventParticipantAbsentMap(mysqli $conn, int $eventId, bool $isTeamEvent): array
{
    $absentMap = [];
    $stmt = $conn->prepare(
        "SELECT j.participant_name, j.participant_code, j.team_name,
                COALESCE(NULLIF(u.full_name, ''), u.username, 'Faculty') AS faculty_name
         FROM judgments j
         LEFT JOIN users u ON u.id = j.faculty_id
         WHERE j.event_id = ? AND LOWER(COALESCE(j.status, '')) = 'absent'
         ORDER BY j.id DESC"
    );
    if (!$stmt) {
        return $absentMap;
    }

    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            if ($isTeamEvent) {
                $key = sha1('team|' . trim((string) ($row['team_name'] ?? $row['participant_name'] ?? '')));
            } else {
                $key = sha1(
                    'single|' .
                    trim((string) ($row['participant_code'] ?? '')) . '|' .
                    trim((string) ($row['participant_name'] ?? ''))
                );
            }

            $facultyName = trim((string) ($row['faculty_name'] ?? 'Faculty'));
            if ($facultyName === '') {
                $facultyName = 'Faculty';
            }

            if (!isset($absentMap[$key])) {
                $absentMap[$key] = [];
            }

            if (!in_array($facultyName, $absentMap[$key], true)) {
                $absentMap[$key][] = $facultyName;
            }
        }
    }

    $stmt->close();

    return $absentMap;
}

function facultyEventDetailRefreshVersion(mysqli $conn, int $eventId): string
{
    $versionData = [
        'event' => null,
        'event_faculty' => [],
        'student_coordinator' => null,
        'judgments' => [],
    ];

    $eventSelect = "SELECT id, event_name, status, evaluation_enabled, evaluation_max_score, evaluation_duration_seconds";
    if (columnExists($conn, 'events', 'evaluation_min_registrations')) {
        $eventSelect .= ", evaluation_min_registrations";
    }
    $eventSelect .= ",
                evaluation_score_count, evaluation_score_label_1, evaluation_score_label_2, evaluation_score_label_3,
                evaluation_score_label_4, evaluation_score_label_5, evaluation_score_max_1, evaluation_score_max_2,
                evaluation_score_max_3, evaluation_score_max_4, evaluation_score_max_5
         FROM events
         WHERE id = ?";
    $eventStmt = $conn->prepare($eventSelect);
    if ($eventStmt) {
        $eventStmt->bind_param("i", $eventId);
        $eventStmt->execute();
        $eventResult = $eventStmt->get_result();
        if ($eventResult instanceof mysqli_result) {
            $versionData['event'] = $eventResult->fetch_assoc();
        }
        $eventStmt->close();
    }

    if (tableExists($conn, 'event_faculty')) {
        $facultyStmt = $conn->prepare(
            "SELECT id, faculty_id, role, is_view_allowed, assigned_date
             FROM event_faculty
             WHERE event_id = ?
             ORDER BY id ASC"
        );
        if ($facultyStmt) {
            $facultyStmt->bind_param("i", $eventId);
            $facultyStmt->execute();
            $facultyResult = $facultyStmt->get_result();
            if ($facultyResult instanceof mysqli_result) {
                while ($row = $facultyResult->fetch_assoc()) {
                    $versionData['event_faculty'][] = $row;
                }
            }
            $facultyStmt->close();
        }
    }

    if (tableExists($conn, 'event_student_coordinators')) {
        $coordinatorStmt = $conn->prepare(
            "SELECT coordinator_name, branch, mobile, updated_at
             FROM event_student_coordinators
             WHERE event_id = ?
             LIMIT 1"
        );
        if ($coordinatorStmt) {
            $coordinatorStmt->bind_param("i", $eventId);
            $coordinatorStmt->execute();
            $coordinatorResult = $coordinatorStmt->get_result();
            if ($coordinatorResult instanceof mysqli_result) {
                $versionData['student_coordinator'] = $coordinatorResult->fetch_assoc();
            }
            $coordinatorStmt->close();
        }
    }

    if (tableExists($conn, 'judgments')) {
        $judgmentStmt = $conn->prepare(
            "SELECT id, faculty_id, participant_name, participant_code, team_name, score, status, created_at, timer_started_at, timer_ends_at
             FROM judgments
             WHERE event_id = ?
             ORDER BY id DESC"
        );
        if ($judgmentStmt) {
            $judgmentStmt->bind_param("i", $eventId);
            $judgmentStmt->execute();
            $judgmentResult = $judgmentStmt->get_result();
            if ($judgmentResult instanceof mysqli_result) {
                while ($row = $judgmentResult->fetch_assoc()) {
                    $versionData['judgments'][] = $row;
                }
            }
            $judgmentStmt->close();
        }
    }

    return sha1(json_encode($versionData));
}

if (isset($_GET['poll']) && $_GET['poll'] === 'version') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'version' => facultyEventDetailRefreshVersion($conn, $eventId),
    ]);
    exit();
}

$evaluationEnabled = (int) ($event['evaluation_enabled'] ?? 1) === 1;
$eventMaxScore = (float) ($event['evaluation_max_score'] ?? 100);
$eventDurationSeconds = (int) ($event['evaluation_duration_seconds'] ?? 300);
$eventDurationMinutes = evaluationDurationMinutes($event);
$eventScoreFields = eventScoreFields($event);
$participantOptions = buildFacultyParticipantOptions($event);
$isTeamEvent = (($event['event_type'] ?? 'single') === 'team');
$evaluationMinRegistrations = $hasEvaluationMinRegistrationsColumn
    ? max(1, (int) ($event['evaluation_min_registrations'] ?? 5))
    : 5;
$currentRegistrationCount = facultyEvaluationRegistrationCount($participantOptions, $isTeamEvent);
$evaluationRegistrationReady = $currentRegistrationCount >= $evaluationMinRegistrations;
$participantUsageMap = buildParticipantUsageMap($conn, $eventId, $facultyId, $isTeamEvent);
$eventParticipantAbsentMap = buildEventParticipantAbsentMap($conn, $eventId, $isTeamEvent);
$availableParticipantOptions = array_filter(
    $participantOptions,
    static fn(array $option): bool => !isset($participantUsageMap[$option['key']]) && empty($eventParticipantAbsentMap[$option['key']])
);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['auto_save_judgment'])) {
    header('Content-Type: application/json; charset=utf-8');

    $judgmentId = (int) ($_POST['judgment_id'] ?? 0);
    $comments = trim((string) ($_POST['comments'] ?? ''));
    $scoreInput = [];
    for ($i = 1; $i <= 5; $i++) {
        $scoreInput['score_' . $i] = (float) ($_POST['score_' . $i] ?? 0);
    }
    $scoreInput = judgmentSanitizedScoreInput($scoreInput, $event);

    $stmt = $conn->prepare(
        "SELECT *
         FROM judgments
         WHERE id = ? AND faculty_id = ? AND event_id = ?"
    );
    $stmt->bind_param("iii", $judgmentId, $facultyId, $eventId);
    $stmt->execute();
    $judgmentResult = $stmt->get_result();
    $judgment = $judgmentResult ? $judgmentResult->fetch_assoc() : null;
    $stmt->close();

    if (!$judgment) {
        echo json_encode(['ok' => false, 'message' => 'Judgment not found.']);
        exit();
    }

    if (!judgmentIsEditable($judgment)) {
        echo json_encode(['ok' => false, 'message' => 'Auto-save is available only during the score-entry window.']);
        exit();
    }

    $score = judgmentScoreTotalFromInput($scoreInput, $event);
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
        echo json_encode(['ok' => true, 'message' => 'Saved automatically.', 'total_score' => $score]);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Unable to auto-save right now.']);
    }
    $stmt->close();
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_judgment'])) {
    $participantKey = trim((string) ($_POST['participant_key'] ?? ''));
    $selectedParticipant = $participantOptions[$participantKey] ?? null;

    if (!$evaluationEnabled) {
        $message = 'Evaluation is currently disabled by admin for this event.';
        $messageType = 'error';
    } elseif (!$evaluationRegistrationReady) {
        $message = 'Scoring will open after at least ' . $evaluationMinRegistrations . ' registered ' . ($isTeamEvent ? 'teams' : 'participants') . '. Current count: ' . $currentRegistrationCount . '.';
        $messageType = 'error';
    } elseif (!$selectedParticipant) {
        $message = 'Please choose a registered participant.';
        $messageType = 'error';
    } elseif (!empty($eventParticipantAbsentMap[$participantKey])) {
        $message = 'This ' . ($isTeamEvent ? 'team' : 'participant') . ' is marked absent by ' . implode(', ', $eventParticipantAbsentMap[$participantKey]) . '.';
        $messageType = 'error';
    } elseif (isset($participantUsageMap[$participantKey])) {
        $usage = $participantUsageMap[$participantKey];
        if (($usage['status'] ?? '') === 'active') {
            $message = 'You already have an active timer for this ' . ($isTeamEvent ? 'team' : 'participant') . '.';
        } else {
            $message = 'You have already completed scoring for this ' . ($isTeamEvent ? 'team' : 'participant') . '.';
        }
        $messageType = 'error';
    } else {
        $openStmt = $conn->prepare(
            "SELECT *
             FROM judgments
             WHERE event_id = ? AND faculty_id = ? AND status = 'active'
             ORDER BY id DESC
             LIMIT 1"
        );
        $openStmt->bind_param("ii", $eventId, $facultyId);
        $openStmt->execute();
        $openResult = $openStmt->get_result();
        $openJudgment = $openResult ? $openResult->fetch_assoc() : null;
        $openStmt->close();

        if ($openJudgment && judgmentIsOpen($openJudgment)) {
            $activeLabel = $isTeamEvent
                ? trim((string) ($openJudgment['team_name'] ?? $openJudgment['participant_name']))
                : trim((string) $openJudgment['participant_name']);
            $message = 'A timer is already open for ' . $activeLabel . '. Finish that one first.';
            $messageType = 'error';
        } else {
        $stmt = $conn->prepare(
            "INSERT INTO judgments
             (event_id, faculty_id, participant_name, participant_code, team_name, score, max_score, comments, timer_started_at, timer_ends_at, status)
             VALUES (?, ?, ?, ?, ?, 0, ?, '', NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND), 'active')"
        );
        $participantName = $selectedParticipant['participant_name'];
        $participantCode = $selectedParticipant['participant_code'];
        $teamName = $selectedParticipant['team_name'];
        $stmt->bind_param("iisssdi", $eventId, $facultyId, $participantName, $participantCode, $teamName, $eventMaxScore, $eventDurationSeconds);

        if ($stmt->execute()) {
            $startedLabel = $isTeamEvent ? $teamName : $participantName;
            $message = 'Timer started for ' . $startedLabel . '.';
        } else {
            $message = 'Unable to start the evaluation timer.';
            $messageType = 'error';
        }
        $stmt->close();
        syncExpiredJudgments($conn);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_absent'])) {
    $participantKey = trim((string) ($_POST['participant_key'] ?? ''));
    $selectedParticipant = $participantOptions[$participantKey] ?? null;

    if (!$evaluationEnabled) {
        $message = 'Evaluation is currently disabled by admin for this event.';
        $messageType = 'error';
    } elseif (!$evaluationRegistrationReady) {
        $message = 'Scoring will open after at least ' . $evaluationMinRegistrations . ' registered ' . ($isTeamEvent ? 'teams' : 'participants') . '. Current count: ' . $currentRegistrationCount . '.';
        $messageType = 'error';
    } elseif (!$selectedParticipant) {
        $message = 'Please choose a registered participant.';
        $messageType = 'error';
    } elseif (!empty($eventParticipantAbsentMap[$participantKey])) {
        $message = 'This ' . ($isTeamEvent ? 'team' : 'participant') . ' is already marked absent by ' . implode(', ', $eventParticipantAbsentMap[$participantKey]) . '.';
        $messageType = 'error';
    } elseif (isset($participantUsageMap[$participantKey])) {
        $usage = $participantUsageMap[$participantKey];
        if (($usage['status'] ?? '') === 'active') {
            $message = 'You already have an active timer for this ' . ($isTeamEvent ? 'team' : 'participant') . '.';
        } elseif (($usage['status'] ?? '') === 'absent') {
            $message = 'You have already marked this ' . ($isTeamEvent ? 'team' : 'participant') . ' as absent.';
        } else {
            $message = 'You have already completed scoring for this ' . ($isTeamEvent ? 'team' : 'participant') . '.';
        }
        $messageType = 'error';
    } else {
        $participantName = $selectedParticipant['participant_name'];
        $participantCode = $selectedParticipant['participant_code'];
        $teamName = $selectedParticipant['team_name'];
        $absentComment = 'Marked absent by faculty.';

        $stmt = $conn->prepare(
            "INSERT INTO judgments
             (event_id, faculty_id, participant_name, participant_code, team_name, score, max_score, comments, timer_started_at, timer_ends_at, status)
             VALUES (?, ?, ?, ?, ?, 0, ?, ?, NULL, NULL, 'absent')"
        );
        $stmt->bind_param("iisssds", $eventId, $facultyId, $participantName, $participantCode, $teamName, $eventMaxScore, $absentComment);

        if ($stmt->execute()) {
            $message = ($isTeamEvent ? 'Team ' : 'Participant ') . ($teamName !== '' ? $teamName : $participantName) . ' marked as absent.';
        } else {
            $message = 'Unable to mark absent right now.';
            $messageType = 'error';
        }
        $stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_judgment'])) {
    $judgmentId = (int) ($_POST['judgment_id'] ?? 0);
    $comments = trim((string) ($_POST['comments'] ?? ''));
    $scoreInput = [];
    for ($i = 1; $i <= 5; $i++) {
        $scoreInput['score_' . $i] = (float) ($_POST['score_' . $i] ?? 0);
    }
    $scoreInput = judgmentSanitizedScoreInput($scoreInput, $event);

    $stmt = $conn->prepare(
        "SELECT *
         FROM judgments
         WHERE id = ? AND faculty_id = ? AND event_id = ?"
    );
    $stmt->bind_param("iii", $judgmentId, $facultyId, $eventId);
    $stmt->execute();
    $judgmentResult = $stmt->get_result();
    $judgment = $judgmentResult ? $judgmentResult->fetch_assoc() : null;
    $stmt->close();

    if (!$judgment) {
        $message = 'Judgment not found.';
        $messageType = 'error';
    } elseif (!judgmentIsEditable($judgment)) {
        $message = 'Scores can only be entered during the 1-minute scoring window after the stopwatch finishes.';
        $messageType = 'error';
    } else {
        $score = judgmentScoreTotalFromInput($scoreInput, $event);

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
            $message = 'Judgment updated while timer is active.';
        } else {
            $message = 'Unable to update judgment.';
            $messageType = 'error';
        }
        $stmt->close();
        syncExpiredJudgments($conn);
    }
}

$judgments = [];
$stmt = $conn->prepare(
    "SELECT *
     FROM judgments
     WHERE event_id = ? AND faculty_id = ?
     ORDER BY created_at DESC, id DESC"
);
$stmt->bind_param("ii", $eventId, $facultyId);
$stmt->execute();
$result = $stmt->get_result();
if ($result instanceof mysqli_result) {
    while ($row = $result->fetch_assoc()) {
        $judgments[] = $row;
    }
}
$stmt->close();

$activeJudgment = null;
foreach ($judgments as $judgmentRow) {
    if (judgmentIsOpen($judgmentRow)) {
        $activeJudgment = $judgmentRow;
        break;
    }
}

$activePhase = $activeJudgment ? judgmentPhase($activeJudgment) : 'locked';
$activeTimeLeft = $activeJudgment ? judgmentRemainingSeconds($activeJudgment) : 0;
$activeTimerEndTs = $activeJudgment ? (int) strtotime((string) ($activeJudgment['timer_ends_at'] ?? '')) : 0;
$activeTimerEditEndTs = $activeTimerEndTs > 0 ? ($activeTimerEndTs + judgmentScoreEditGraceSeconds()) : 0;
$activeServerNowTs = time();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Details - <?php echo htmlspecialchars((string) $event['event_name']); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="faculty-page">
    <header>
        <div class="navbar faculty-navbar">
            <div class="brand">Event Management System</div>
            <div class="faculty-navbar-meta">
                <span class="faculty-navbar-welcome">Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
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
                    <li><a href="events.php" class="active">Event List</a></li>
                    <li><a href="judgments.php">Judgment List</a></li>
                    <li><a href="contact.php">Contact Us</a></li>
                </ul>
            </aside>

            <main class="main-content">
                <h2><?php echo htmlspecialchars((string) $event['event_name']); ?></h2>
                <a href="events.php" style="color: #667eea; text-decoration: none;">Back to Events</a>

                <?php if ($message !== ''): ?>
                    <div class="alert alert-<?php echo $messageType === 'error' ? 'error' : 'success'; ?>" style="margin-top: 15px;"><?php echo htmlspecialchars($message); ?></div>
                <?php endif; ?>

                <div class="form-container" style="margin-top: 20px;">
                    <h3>Event Information</h3>
                    <div class="form-row">
                        <div>
                            <strong>Start Date:</strong> <?php echo htmlspecialchars((string) $event['start_date']); ?><br>
                            <strong>Event Type:</strong> <?php echo htmlspecialchars(ucfirst((string) ($event['event_type'] ?? 'single'))); ?><br>
                            <strong>Location:</strong> <?php echo htmlspecialchars((string) $event['location']); ?><br>
                            <strong>My Role:</strong> <?php echo htmlspecialchars((string) $assignment['role']); ?><br>
                            <strong>Status:</strong> <span class="badge badge-<?php echo htmlspecialchars(strtolower((string) $event['status'])); ?>"><?php echo htmlspecialchars((string) $event['status']); ?></span><br>
                            <strong>Max Score:</strong> <?php echo htmlspecialchars((string) $eventMaxScore); ?><br>
                            <strong>Timer Duration:</strong> <?php echo htmlspecialchars((string) $eventDurationMinutes); ?> minutes<br>
                            <strong>Evaluation Access:</strong> <?php echo $evaluationEnabled ? 'Enabled by admin' : 'Disabled by admin'; ?><br>
                            <strong>Minimum <?php echo $isTeamEvent ? 'Teams' : 'Participants'; ?> For Scoring:</strong> <?php echo htmlspecialchars((string) $evaluationMinRegistrations); ?><br>
                            <strong>Current Registered <?php echo $isTeamEvent ? 'Teams' : 'Participants'; ?>:</strong> <?php echo htmlspecialchars((string) $currentRegistrationCount); ?><br>
                            <strong>Student Coordinator:</strong>
                            <?php if (trim((string) ($event['student_coordinator_name'] ?? '')) !== ''): ?>
                                <?php echo htmlspecialchars((string) $event['student_coordinator_name']); ?>
                                <?php echo trim((string) ($event['student_coordinator_branch'] ?? '')) !== '' ? ' | ' . htmlspecialchars((string) $event['student_coordinator_branch']) : ''; ?>
                                <?php echo trim((string) ($event['student_coordinator_mobile'] ?? '')) !== '' ? ' | ' . htmlspecialchars((string) $event['student_coordinator_mobile']) : ''; ?>
                            <?php else: ?>
                                Not added yet
                            <?php endif; ?>
                        </div>
                    </div>
                    <br>
                    <strong>Description:</strong>
                    <p><?php echo nl2br(htmlspecialchars((string) $event['description'])); ?></p>
                </div>

                <div class="form-container">
                    <h3>Start Evaluation Timer</h3>
                    <p style="margin-bottom: 14px; color: #666;">Choose a registered <?php echo $isTeamEvent ? 'team' : 'participant'; ?>. The stopwatch runs first. After it finishes, faculty gets only 1 minute to enter the score.</p>
                    <?php if (!$evaluationEnabled): ?>
                        <p style="color: #b45309;">This event evaluation is currently disabled by admin.</p>
                    <?php elseif (!$evaluationRegistrationReady): ?>
                        <p style="color: #b45309;">Scoring is locked until at least <?php echo htmlspecialchars((string) $evaluationMinRegistrations); ?> registered <?php echo $isTeamEvent ? 'teams' : 'participants'; ?> are available. Current count: <?php echo htmlspecialchars((string) $currentRegistrationCount); ?>.</p>
                    <?php elseif ($activeJudgment): ?>
                        <p style="color: #2563eb;">A timer is already running for <?php echo htmlspecialchars((string) ($isTeamEvent ? ($activeJudgment['team_name'] ?: $activeJudgment['participant_name']) : $activeJudgment['participant_name'])); ?>. Finish updating that evaluation before starting another one.</p>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Active <?php echo $isTeamEvent ? 'Team' : 'Participant'; ?></label>
                                <select disabled>
                                    <option selected>
                                        <?php
                                        $activeParticipantLabel = $isTeamEvent
                                            ? ('Team ' . (string) ($activeJudgment['team_name'] ?: $activeJudgment['participant_name']))
                                            : trim((string) ($activeJudgment['participant_code'] ?? '') . ' - ' . (string) $activeJudgment['participant_name'], ' -');
                                        echo htmlspecialchars($activeParticipantLabel);
                                        ?>
                                    </option>
                                </select>
                            </div>
                        </div>
                    <?php elseif (empty($participantOptions)): ?>
                        <p style="color: #b45309;">No registered participants were found for this event yet.</p>
                    <?php else: ?>
                        <?php if (empty($availableParticipantOptions)): ?>
                            <p style="color: #b45309;">All registered <?php echo $isTeamEvent ? 'teams' : 'participants'; ?> are already in use or completed for this event.</p>
                        <?php endif; ?>
                        <form method="POST" action="">
                            <div class="form-row">
                                <div class="form-group">
                                        <label for="participant_key">Registered <?php echo $isTeamEvent ? 'Team' : 'Participant'; ?> *</label>
                                        <select id="participant_key" name="participant_key" required>
                                            <option value="" selected>-- Select Registered <?php echo $isTeamEvent ? 'Team' : 'Participant'; ?> --</option>
                                            <?php foreach ($participantOptions as $option): ?>
                                                <?php $usage = $participantUsageMap[$option['key']] ?? null; ?>
                                                <?php $absentMarks = $eventParticipantAbsentMap[$option['key']] ?? []; ?>
                                                <?php
                                                $suffixParts = [];
                                                if ($usage) {
                                                    if ($usage['status'] === 'active') {
                                                        $suffixParts[] = 'Your active timer';
                                                    } elseif ($usage['status'] === 'absent') {
                                                        $suffixParts[] = 'Marked absent by you';
                                                    } else {
                                                        $suffixParts[] = 'Already scored by you';
                                                    }
                                                }

                                                if (!empty($absentMarks)) {
                                                    $suffixParts[] = 'Absent marked by ' . implode(', ', $absentMarks);
                                                }

                                                $suffix = $suffixParts ? ' | ' . implode(' | ', $suffixParts) : '';
                                                $isDisabledOption = $usage || !empty($absentMarks);
                                                ?>
                                                <option value="<?php echo htmlspecialchars($option['key']); ?>" <?php echo $isDisabledOption ? 'disabled' : ''; ?>>
                                                    <?php echo htmlspecialchars($option['label'] . $suffix); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                            </div>
                            <div class="faculty-inline-actions">
                                <button type="submit" name="start_judgment" class="btn faculty-inline-btn" <?php echo empty($availableParticipantOptions) ? 'disabled' : ''; ?>>Start Timer</button>
                                <button type="submit" name="mark_absent" class="btn faculty-inline-btn faculty-absent-btn" <?php echo empty($availableParticipantOptions) ? 'disabled' : ''; ?>>Mark Absent</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if ($activeJudgment): ?>
                    <div class="form-container">
                        <h3>Active Evaluation</h3>
                        <p style="margin-bottom: 14px;">
                            <?php if ($isTeamEvent): ?>
                                <strong>Team:</strong> <?php echo htmlspecialchars((string) ($activeJudgment['team_name'] ?: $activeJudgment['participant_name'])); ?><br>
                            <?php else: ?>
                                <strong>Participant:</strong> <?php echo htmlspecialchars((string) $activeJudgment['participant_name']); ?><br>
                            <?php endif; ?>
                            <?php if (!$isTeamEvent && !empty($activeJudgment['participant_code'])): ?>
                                <strong>Participant ID:</strong> <?php echo htmlspecialchars((string) $activeJudgment['participant_code']); ?><br>
                            <?php endif; ?>
                            <?php if (!$isTeamEvent && !empty($activeJudgment['team_name'])): ?>
                                <strong>Team:</strong> <?php echo htmlspecialchars((string) $activeJudgment['team_name']); ?><br>
                            <?php endif; ?>
                            <strong>Timer Ends:</strong> <?php echo htmlspecialchars(formatUtcTimestampToAppTimezone((string) $activeJudgment['timer_ends_at'])); ?><br>
                            <strong>Status:</strong> <span id="activeStatusLabel"><?php echo htmlspecialchars(judgmentStatusLabel($activeJudgment)); ?></span><br>
                            <strong><span id="activeTimerLabel"><?php echo $activePhase === 'scoring' ? 'Score Entry Left:' : 'Time Left:'; ?></span></strong> <span id="activeTimer" data-judgment-id="<?php echo (int) ($activeJudgment['id'] ?? 0); ?>" data-phase="<?php echo htmlspecialchars($activePhase); ?>" data-end-ts="<?php echo $activeTimerEndTs; ?>" data-edit-end-ts="<?php echo $activeTimerEditEndTs; ?>" data-server-now-ts="<?php echo $activeServerNowTs; ?>"><?php echo htmlspecialchars(formatSecondsCompact($activeTimeLeft)); ?></span>
                        </p>
                        <p id="activePhaseMessage" style="margin-bottom: 14px; color: #666;">
                            <?php if ($activePhase === 'running'): ?>
                                The stopwatch is running. Score entry will open only after this countdown finishes.
                            <?php else: ?>
                                The stopwatch is complete. You have 1 minute to enter the scores, and changes save automatically.
                            <?php endif; ?>
                        </p>
                        <form method="POST" action="" id="judgmentForm">
                            <input type="hidden" name="judgment_id" value="<?php echo (int) $activeJudgment['id']; ?>">
                            <div class="form-row" id="scoreInputWrap">
                                <?php foreach ($eventScoreFields as $field): ?>
                                    <div class="form-group">
                                        <label for="<?php echo htmlspecialchars($field['column']); ?>"><?php echo htmlspecialchars($field['label'] . ' (Max ' . $field['max_score'] . ')'); ?></label>
                                        <input
                                            type="number"
                                            id="<?php echo htmlspecialchars($field['column']); ?>"
                                            name="<?php echo htmlspecialchars($field['column']); ?>"
                                            min="0"
                                            max="<?php echo htmlspecialchars((string) $field['max_score']); ?>"
                                            step="0.5"
                                            data-max-score="<?php echo htmlspecialchars((string) $field['max_score']); ?>"
                                            value="<?php echo htmlspecialchars((string) ($activeJudgment[$field['column']] ?? 0)); ?>"
                                            <?php echo $activePhase === 'scoring' ? '' : 'disabled'; ?>
                                        >
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="form-row full">
                                <div class="form-group">
                                    <label for="comments">Comments</label>
                                    <textarea id="comments" name="comments" rows="3" <?php echo $activePhase === 'scoring' ? '' : 'disabled'; ?>><?php echo htmlspecialchars((string) $activeJudgment['comments']); ?></textarea>
                                </div>
                            </div>
                            <p id="autoSaveStatus" style="margin: 0 0 12px; color: #666;">
                                <?php echo $activePhase === 'scoring' ? 'Please submit your score within 1 minute. If there is any problem, contact the Judgement Chairperson.' : 'Score entry will open when the stopwatch ends.'; ?>
                            </p>
                            <button type="submit" id="saveJudgmentBtn" name="save_judgment" class="btn faculty-inline-btn" style="<?php echo $activePhase === 'scoring' ? '' : 'opacity: 0.6; cursor: not-allowed;'; ?>" <?php echo $activePhase === 'scoring' ? '' : 'disabled'; ?>>
                                <?php echo $activePhase === 'scoring' ? 'Add / Update Score Manually' : 'Score Entry Locked Until Stopwatch Ends'; ?>
                            </button>
                        </form>
                    </div>
                    <script>
                        (function () {
                            const timerNode = document.getElementById('activeTimer');
                            if (!timerNode) {
                                return;
                            }

                            const timerLabelNode = document.getElementById('activeTimerLabel');
                            const statusLabelNode = document.getElementById('activeStatusLabel');
                            const phaseMessageNode = document.getElementById('activePhaseMessage');
                            const saveButtonNode = document.getElementById('saveJudgmentBtn');
                            const autoSaveStatusNode = document.getElementById('autoSaveStatus');
                            const scoreFieldNodes = document.querySelectorAll('#scoreInputWrap input, #comments');
                            const scoreNumberFieldNodes = document.querySelectorAll('#scoreInputWrap input[type="number"]');
                            const judgmentFormNode = document.getElementById('judgmentForm');
                            const bootClientTs = Math.floor(Date.now() / 1000);
                            const serverNowTs = parseInt(timerNode.getAttribute('data-server-now-ts') || '0', 10);
                            const serverOffsetSeconds = serverNowTs - bootClientTs;
                            const runningEndTs = parseInt(timerNode.getAttribute('data-end-ts') || '0', 10);
                            const scoringEndTs = parseInt(timerNode.getAttribute('data-edit-end-ts') || '0', 10);
                            let phase = timerNode.getAttribute('data-phase') || 'locked';
                            let completedRefreshTriggered = false;
                            let inlineAutoSaveTimer = null;
                            let inlineAutoSaveBusy = false;
                            let lastInlineSnapshot = '';
                            const scoringInstructionMessage = 'Please submit your score within 1 minute. If there is any problem, contact the Judgement Chairperson.';

                            function scoreErrorMessage(input) {
                                const maxScore = input ? (input.getAttribute('data-max-score') || input.max || '0') : '0';
                                return 'Score cannot be above max marks (' + maxScore + '). Correct this score before moving to the next one.';
                            }

                            function buildInlineSnapshot() {
                                if (!judgmentFormNode) {
                                    return '';
                                }

                                const formData = new FormData(judgmentFormNode);
                                const pairs = [];
                                formData.forEach(function (value, key) {
                                    if (key === 'save_judgment') {
                                        return;
                                    }
                                    pairs.push(key + '=' + value);
                                });

                                return pairs.join('&');
                            }

                            function hasInlineInvalidScore() {
                                scoreNumberFieldNodes.forEach(function (input) {
                                    validateInlineScoreInput(input);
                                });

                                return Array.from(scoreNumberFieldNodes).some(function (input) {
                                    return !input.checkValidity();
                                });
                            }

                            function validateInlineScoreInput(input) {
                                if (!input) {
                                    return true;
                                }

                                const rawValue = input.value;
                                if (rawValue === '') {
                                    input.setCustomValidity('');
                                    return true;
                                }

                                const maxScore = parseFloat(input.getAttribute('data-max-score') || input.max || '0');
                                const minScore = parseFloat(input.min || '0');
                                let numericValue = parseFloat(rawValue);

                                if (Number.isNaN(numericValue)) {
                                    input.setCustomValidity('Enter a valid score before moving to the next one.');
                                    input.reportValidity();
                                    input.focus();
                                    return false;
                                }

                                if (numericValue < minScore) {
                                    input.setCustomValidity('Score cannot be less than 0. Correct this score before moving to the next one.');
                                    if (autoSaveStatusNode) {
                                        autoSaveStatusNode.textContent = 'Correct the highlighted score before moving to the next one.';
                                        autoSaveStatusNode.style.color = '#b91c1c';
                                    }
                                    input.reportValidity();
                                    input.focus();
                                    return false;
                                }

                                if (numericValue > maxScore) {
                                    input.setCustomValidity(scoreErrorMessage(input));
                                    if (autoSaveStatusNode) {
                                        autoSaveStatusNode.textContent = 'Score is above max marks. Correct this score before moving to the next one.';
                                        autoSaveStatusNode.style.color = '#b91c1c';
                                    }
                                    input.reportValidity();
                                    input.focus();
                                    return false;
                                }

                                input.setCustomValidity('');
                                return true;
                            }

                            function saveInlineJudgment() {
                                if (phase !== 'scoring' || !judgmentFormNode || inlineAutoSaveBusy) {
                                    return;
                                }

                                if (hasInlineInvalidScore()) {
                                    if (autoSaveStatusNode) {
                                        autoSaveStatusNode.textContent = 'Score is not auto-saved. Correct the highlighted score first.';
                                        autoSaveStatusNode.style.color = '#b91c1c';
                                    }
                                    return;
                                }

                                const snapshot = buildInlineSnapshot();
                                if (snapshot === lastInlineSnapshot) {
                                    return;
                                }

                                inlineAutoSaveBusy = true;
                                if (autoSaveStatusNode) {
                                    autoSaveStatusNode.textContent = 'Saving changes...';
                                    autoSaveStatusNode.style.color = '#2563eb';
                                }

                                const formData = new FormData(judgmentFormNode);
                                formData.append('auto_save_judgment', '1');

                                fetch(window.location.href, {
                                    method: 'POST',
                                    body: formData,
                                    headers: {
                                        'X-Requested-With': 'XMLHttpRequest'
                                    }
                                })
                                    .then(function (response) {
                                        return response.json();
                                    })
                                    .then(function (payload) {
                                        if (payload && payload.ok) {
                                            lastInlineSnapshot = buildInlineSnapshot();
                                            if (autoSaveStatusNode) {
                                                autoSaveStatusNode.textContent = payload.message || 'Saved automatically.';
                                                autoSaveStatusNode.style.color = '#15803d';
                                            }
                                        } else if (autoSaveStatusNode) {
                                            autoSaveStatusNode.textContent = (payload && payload.message) ? payload.message : 'Auto-save failed.';
                                            autoSaveStatusNode.style.color = '#b91c1c';
                                        }
                                    })
                                    .catch(function () {
                                        if (autoSaveStatusNode) {
                                            autoSaveStatusNode.textContent = 'Auto-save failed.';
                                            autoSaveStatusNode.style.color = '#b91c1c';
                                        }
                                    })
                                    .finally(function () {
                                        inlineAutoSaveBusy = false;
                                    });
                            }

                            function queueInlineAutoSave() {
                                if (phase !== 'scoring') {
                                    return;
                                }

                                if (hasInlineInvalidScore()) {
                                    if (autoSaveStatusNode) {
                                        autoSaveStatusNode.textContent = 'Score is not auto-saved. Correct the highlighted score first.';
                                        autoSaveStatusNode.style.color = '#b91c1c';
                                    }
                                    return;
                                }

                                window.clearTimeout(inlineAutoSaveTimer);
                                inlineAutoSaveTimer = window.setTimeout(saveInlineJudgment, 500);
                            }

                            function applyScoreEditingState(scoringEnabled, isLockedPhase) {
                                scoreFieldNodes.forEach(function (node) {
                                    if (scoringEnabled) {
                                        node.removeAttribute('disabled');
                                        node.disabled = false;
                                    } else {
                                        node.setAttribute('disabled', 'disabled');
                                        node.disabled = true;
                                    }
                                });

                                if (saveButtonNode) {
                                    saveButtonNode.disabled = !scoringEnabled;
                                    if (scoringEnabled) {
                                        saveButtonNode.removeAttribute('disabled');
                                    } else {
                                        saveButtonNode.setAttribute('disabled', 'disabled');
                                    }
                                    saveButtonNode.textContent = scoringEnabled ? 'Add / Update Score Manually' : 'Score Entry Locked Until Stopwatch Ends';
                                    saveButtonNode.style.opacity = scoringEnabled ? '1' : '0.6';
                                    saveButtonNode.style.cursor = scoringEnabled ? 'pointer' : 'not-allowed';
                                }

                                if (autoSaveStatusNode) {
                                    const hasInvalidScore = scoringEnabled && Array.from(scoreNumberFieldNodes).some(function (input) {
                                        return !input.checkValidity();
                                    });
                                    if (hasInvalidScore) {
                                        return;
                                    }

                                    autoSaveStatusNode.textContent = scoringEnabled
                                        ? scoringInstructionMessage
                                        : (isLockedPhase
                                            ? 'Score entry is closed. Refreshing updated data...'
                                            : 'Auto-save will begin when the score-entry window opens.');
                                    autoSaveStatusNode.style.color = '#666';
                                }

                            }

                            function setPhaseState(nextPhase) {
                                phase = nextPhase;
                                timerNode.setAttribute('data-phase', nextPhase);

                                if (timerLabelNode) {
                                    timerLabelNode.textContent = nextPhase === 'scoring' ? 'Score Entry Left:' : 'Time Left:';
                                }

                                if (statusLabelNode) {
                                    statusLabelNode.textContent = nextPhase === 'running'
                                        ? 'Stopwatch Running'
                                        : (nextPhase === 'scoring' ? 'Score Entry Open' : 'Locked');
                                }

                                if (phaseMessageNode) {
                                    if (nextPhase === 'running') {
                                        phaseMessageNode.textContent = 'The stopwatch is running. Score entry will open only after this countdown finishes.';
                                    } else if (nextPhase === 'scoring') {
                                        phaseMessageNode.textContent = 'The stopwatch is complete. You have 1 minute to enter the scores, and changes save automatically.';
                                    } else {
                                        phaseMessageNode.textContent = 'The score entry window has ended.';
                                    }
                                }
                                applyScoreEditingState(nextPhase === 'scoring', nextPhase === 'locked');
                            }

                            function tickActiveTimer() {
                                const nowTs = Math.floor(Date.now() / 1000) + serverOffsetSeconds;
                                const runningLeft = Math.max(0, runningEndTs - nowTs);
                                const scoringLeft = Math.max(0, scoringEndTs - nowTs);

                                if (phase === 'running' && runningLeft <= 0) {
                                    setPhaseState('scoring');
                                }

                                if (phase === 'scoring' && scoringLeft <= 0) {
                                    setPhaseState('locked');
                                    timerNode.textContent = 'Completed';
                                    if (!completedRefreshTriggered) {
                                        completedRefreshTriggered = true;
                                        window.setTimeout(function () {
                                            window.location.reload();
                                        }, 800);
                                    }
                                    return;
                                }

                                const remaining = phase === 'running' ? runningLeft : scoringLeft;
                                const minutes = Math.floor(remaining / 60);
                                const seconds = remaining % 60;
                                applyScoreEditingState(phase === 'scoring', phase === 'locked');
                                timerNode.textContent = minutes + 'm ' + String(seconds).padStart(2, '0') + 's';
                            }

                            applyScoreEditingState(phase === 'scoring', phase === 'locked');
                            scoreNumberFieldNodes.forEach(function (input) {
                                input.addEventListener('input', function () {
                                    validateInlineScoreInput(input);
                                    queueInlineAutoSave();
                                });
                                input.addEventListener('change', function () {
                                    validateInlineScoreInput(input);
                                    queueInlineAutoSave();
                                });
                                input.addEventListener('blur', function () {
                                    if (phase === 'scoring' && !validateInlineScoreInput(input)) {
                                        window.setTimeout(function () {
                                            input.focus();
                                        }, 0);
                                    }
                                });
                                input.addEventListener('keydown', function (event) {
                                    if (event.key === 'Tab' && !validateInlineScoreInput(input)) {
                                        event.preventDefault();
                                    }
                                });
                                validateInlineScoreInput(input);
                            });

                            const commentsNode = document.getElementById('comments');
                            if (commentsNode) {
                                commentsNode.addEventListener('input', queueInlineAutoSave);
                                commentsNode.addEventListener('change', queueInlineAutoSave);
                            }
                            tickActiveTimer();
                            lastInlineSnapshot = buildInlineSnapshot();
                            window.setInterval(tickActiveTimer, 1000);
                        }());
                    </script>
                <?php endif; ?>

                <div class="form-container">
                    <h3>My Judgments</h3>
                    <div class="table-mobile-wrap faculty-events-mobile-wrap">
                    <table class="responsive-stack-table faculty-events-table">
                        <thead>
                            <tr>
                                <th>Participant</th>
                                <th>Score</th>
                                <th>Timer Window</th>
                                <th>Status</th>
                                <th>Added Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($judgments)): ?>
                                <?php foreach ($judgments as $judgment): ?>
                                    <tr>
                                        <td data-label="Participant">
                                            <?php echo htmlspecialchars((string) ($isTeamEvent ? ($judgment['team_name'] ?: $judgment['participant_name']) : $judgment['participant_name'])); ?>
                                            <?php if (!$isTeamEvent && !empty($judgment['participant_code'])): ?>
                                                <br><small>ID: <?php echo htmlspecialchars((string) $judgment['participant_code']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Score">
                                            <?php echo htmlspecialchars((string) ($judgment['score'] ?? 0) . '/' . (string) ($judgment['max_score'] ?? $eventMaxScore)); ?><br>
                                            <small>
                                                <?php
                                                $scoreParts = judgmentScoreParts($judgment, $event);
                                                $scoreLabels = [];
                                                foreach ($scoreParts as $part) {
                                                    $scoreLabels[] = $part['label'] . ': ' . $part['value'];
                                                }
                                                echo htmlspecialchars(implode(', ', $scoreLabels));
                                                ?>
                                            </small>
                                        </td>
                                        <td data-label="Timer Window">
                                            <?php if (!$isTeamEvent && !empty($judgment['participant_code'])): ?>
                                                <strong>ID:</strong> <?php echo htmlspecialchars((string) $judgment['participant_code']); ?><br>
                                            <?php endif; ?>
                                            <?php if (!$isTeamEvent && !empty($judgment['team_name'])): ?>
                                                <small>Team: <?php echo htmlspecialchars((string) $judgment['team_name']); ?></small><br>
                                            <?php endif; ?>
                                            <?php if (!empty($judgment['timer_started_at']) && !empty($judgment['timer_ends_at'])): ?>
                                                <?php echo htmlspecialchars(formatUtcTimestampToAppTimezone((string) $judgment['timer_started_at'])); ?><br>
                                                <small>to <?php echo htmlspecialchars(formatUtcTimestampToAppTimezone((string) $judgment['timer_ends_at'])); ?></small><br>
                                                <small><?php echo htmlspecialchars(judgmentTimerSummary($judgment)); ?></small>
                                            <?php else: ?>
                                                <span style="color: #999;">Manual</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Status"><span class="badge <?php echo htmlspecialchars(judgmentStatusClass($judgment)); ?>"><?php echo htmlspecialchars(judgmentStatusLabel($judgment)); ?></span></td>
                                        <td data-label="Added Date"><?php echo htmlspecialchars(formatUtcTimestampToAppTimezone((string) $judgment['created_at'])); ?></td>
                                        <td data-label="Action">
                                            <?php if (judgmentIsEditable($judgment)): ?>
                                                <a href="event-detail.php?id=<?php echo $eventId; ?>" class="action-btn view-btn">Edit Active</a>
                                            <?php else: ?>
                                                <span style="color: #999;">Locked</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="6" style="text-align: center;">No judgments added yet</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        (function () {
            const pingUrl = '../includes/faculty_session_ping.php';
            let currentRefreshVersion = <?php echo json_encode(facultyEventDetailRefreshVersion($conn, $eventId)); ?>;
            const timer = document.getElementById('activeTimer');

            function shouldPauseAutoRefresh() {
                const active = document.activeElement;
                if (!active) {
                    return false;
                }

                return ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(active.tagName) !== -1;
            }

            function checkForEventDetailUpdates() {
                if (shouldPauseAutoRefresh()) {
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

            window.setInterval(checkForEventDetailUpdates, 3000);

            if (!timer) {
                pingFacultySession();
                window.setInterval(pingFacultySession, 5000);
                return;
            }

            const judgmentId = parseInt(timer.getAttribute('data-judgment-id') || '0', 10);
            let phase = timer.getAttribute('data-phase') || 'locked';
            let endTs = parseInt(timer.getAttribute('data-end-ts') || '0', 10);
            let editEndTs = parseInt(timer.getAttribute('data-edit-end-ts') || '0', 10);
            const serverNowTs = parseInt(timer.getAttribute('data-server-now-ts') || '0', 10);
            const localStartedAt = Math.floor(Date.now() / 1000);
            const storageKey = judgmentId > 0 ? 'faculty_active_timer_' + judgmentId : '';
            const timerLabel = document.getElementById('activeTimerLabel');
            const statusLabel = document.getElementById('activeStatusLabel');
            const phaseMessage = document.getElementById('activePhaseMessage');
            const saveButton = document.getElementById('saveJudgmentBtn');
            const autoSaveStatus = document.getElementById('autoSaveStatus');
            const judgmentForm = document.getElementById('judgmentForm');
            const scoreInputs = document.querySelectorAll('#scoreInputWrap input, #comments');
            const scoreNumberInputs = document.querySelectorAll('#scoreInputWrap input[type="number"]');
            let renderInterval = null;
            let autoSaveTimer = null;
            let lastSavedSnapshot = '';
            let savingInProgress = false;
            const scoringInstructionText = 'Please submit your score within 1 minute. If there is any problem, contact the Judgement Chairperson.';

            function restoreTimerState() {
                if (!storageKey) {
                    return;
                }

                try {
                    const raw = window.sessionStorage.getItem(storageKey);
                    if (!raw) {
                        return;
                    }

                    const saved = JSON.parse(raw);
                    const savedEndTs = parseInt(saved.endTs || '0', 10);
                    const savedEditEndTs = parseInt(saved.editEndTs || '0', 10);

                    if (savedEndTs > 0) {
                        endTs = savedEndTs;
                    }

                    if (savedEditEndTs > 0) {
                        editEndTs = savedEditEndTs;
                    }
                } catch (error) {
                }
            }

            function persistTimerState() {
                if (!storageKey) {
                    return;
                }

                try {
                    window.sessionStorage.setItem(storageKey, JSON.stringify({
                        endTs: endTs,
                        editEndTs: editEndTs
                    }));
                } catch (error) {
                }
            }

            function clearTimerState() {
                if (!storageKey) {
                    return;
                }

                try {
                    window.sessionStorage.removeItem(storageKey);
                } catch (error) {
                }
            }

            function currentServerTs() {
                const elapsed = Math.max(0, Math.floor(Date.now() / 1000) - localStartedAt);
                return serverNowTs + elapsed;
            }

            function buildSnapshot() {
                if (!judgmentForm) {
                    return '';
                }

                const formData = new FormData(judgmentForm);
                const pairs = [];
                formData.forEach(function (value, key) {
                    if (key === 'save_judgment') {
                        return;
                    }
                    pairs.push(key + '=' + value);
                });

                return pairs.join('&');
            }

            function setAutoSaveMessage(message, color) {
                if (!autoSaveStatus) {
                    return;
                }

                autoSaveStatus.textContent = message;
                autoSaveStatus.style.color = color || '#666';
            }

            function setPhaseUi(nextPhase) {
                phase = nextPhase;
                timer.setAttribute('data-phase', nextPhase);

                if (statusLabel) {
                    statusLabel.textContent = nextPhase === 'running'
                        ? 'Stopwatch Running'
                        : (nextPhase === 'scoring' ? 'Score Entry Open' : 'Locked');
                }

                if (timerLabel) {
                    timerLabel.textContent = nextPhase === 'scoring' ? 'Score Entry Left:' : 'Time Left:';
                }

                if (phaseMessage) {
                    if (nextPhase === 'running') {
                        phaseMessage.textContent = 'The stopwatch is running. Score entry will open only after this countdown finishes.';
                    } else if (nextPhase === 'scoring') {
                        phaseMessage.textContent = 'The stopwatch is complete. You have 1 minute to enter the scores, and changes save automatically.';
                    } else {
                        phaseMessage.textContent = 'The score entry window has ended.';
                    }
                }
            }

            function clampScoreInput(input) {
                if (!input || input.value === '') {
                    input.setCustomValidity('');
                    return;
                }

                const maxScore = parseFloat(input.getAttribute('data-max-score') || input.max || '0');
                const minScore = parseFloat(input.min || '0');
                let value = parseFloat(input.value);

                if (Number.isNaN(value)) {
                    input.setCustomValidity('Enter a valid score before moving to the next one.');
                    input.reportValidity();
                    input.focus();
                    return;
                }

                if (value < minScore) {
                    input.setCustomValidity('Score cannot be less than 0. Correct this score before moving to the next one.');
                    setAutoSaveMessage('Score is not auto-saved. Correct the highlighted score first.', '#b91c1c');
                    input.reportValidity();
                    input.focus();
                    return;
                }

                if (value > maxScore) {
                    input.setCustomValidity('Score cannot be above max marks (' + maxScore + '). Correct this score before moving to the next one.');
                    setAutoSaveMessage('Score is above max marks. Correct this score before moving to the next one.', '#b91c1c');
                    input.reportValidity();
                    input.focus();
                } else {
                    input.setCustomValidity('');
                }
            }

            function scheduleAutoSave() {
                if (phase !== 'scoring' || !judgmentForm) {
                    return;
                }

                const hasInvalidScore = Array.from(scoreNumberInputs).some(function (input) {
                    return !input.checkValidity();
                });

                if (hasInvalidScore) {
                    scoreNumberInputs.forEach(function (input) {
                        clampScoreInput(input);
                    });
                    setAutoSaveMessage('Score is not auto-saved. Correct the highlighted score first.', '#b91c1c');
                    return;
                }

                window.clearTimeout(autoSaveTimer);
                setAutoSaveMessage('Saving changes...', '#2563eb');
                autoSaveTimer = window.setTimeout(runAutoSave, 500);
            }

            function runAutoSave() {
                if (phase !== 'scoring' || !judgmentForm || savingInProgress) {
                    return;
                }

                const hasInvalidScore = Array.from(scoreNumberInputs).some(function (input) {
                    return !input.checkValidity();
                });

                if (hasInvalidScore) {
                    scoreNumberInputs.forEach(function (input) {
                        clampScoreInput(input);
                    });
                    setAutoSaveMessage('Score is not auto-saved. Correct the highlighted score first.', '#b91c1c');
                    return;
                }

                const currentSnapshot = buildSnapshot();
                if (currentSnapshot === lastSavedSnapshot) {
                    setAutoSaveMessage('All changes saved.', '#15803d');
                    return;
                }

                savingInProgress = true;
                const formData = new FormData(judgmentForm);
                formData.append('auto_save_judgment', '1');

                fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                    .then(function (response) {
                        return response.json();
                    })
                    .then(function (data) {
                        if (data && data.ok) {
                            lastSavedSnapshot = buildSnapshot();
                            setAutoSaveMessage(data.message || 'Saved automatically.', '#15803d');
                        } else {
                            setAutoSaveMessage((data && data.message) ? data.message : 'Auto-save failed.', '#b91c1c');
                        }
                    })
                    .catch(function () {
                        setAutoSaveMessage('Auto-save failed. You can still use the manual button.', '#b91c1c');
                    })
                    .finally(function () {
                        savingInProgress = false;
                    });
            }

            function setScoreEditing(enabled) {
                scoreInputs.forEach(function (element) {
                    element.disabled = !enabled;
                });

                if (!saveButton) {
                    return;
                }

                saveButton.disabled = !enabled;
                saveButton.textContent = enabled ? 'Add / Update Score' : 'Score Entry Locked Until Stopwatch Ends';
                saveButton.style.opacity = enabled ? '1' : '0.6';
                saveButton.style.cursor = enabled ? 'pointer' : 'not-allowed';

                if (enabled) {
                    const hasInvalidScore = Array.from(scoreNumberInputs).some(function (input) {
                        return !input.checkValidity();
                    });
                    if (!hasInvalidScore) {
                        setAutoSaveMessage(scoringInstructionText, '#666');
                    }
                    lastSavedSnapshot = buildSnapshot();
                } else {
                    setAutoSaveMessage('Auto-save is paused until the score-entry window opens.', '#666');
                }

                if (saveButton) {
                    saveButton.textContent = enabled ? 'Add / Update Score Manually' : 'Score Entry Locked Until Stopwatch Ends';
                }
            }

            function render() {
                const nowTs = currentServerTs();
                const runningLeft = Math.max(0, endTs - nowTs);
                const scoringLeft = Math.max(0, editEndTs - nowTs);

                if (phase === 'running' && runningLeft <= 0) {
                    setPhaseUi('scoring');
                    setScoreEditing(true);
                }

                if (phase === 'scoring' && scoringLeft <= 0) {
                    setPhaseUi('locked');
                    timer.textContent = 'Completed';
                    setScoreEditing(false);
                    clearTimerState();
                    window.setTimeout(function () {
                        window.location.reload();
                    }, 1000);
                    return;
                }

                const remaining = phase === 'running' ? runningLeft : scoringLeft;
                const minutes = Math.floor(remaining / 60);
                const seconds = remaining % 60;
                timer.textContent = minutes + 'm ' + String(seconds).padStart(2, '0') + 's';
                persistTimerState();
            }

            function startRenderLoop() {
                if (renderInterval) {
                    window.clearInterval(renderInterval);
                }

                render();
                renderInterval = window.setInterval(render, 1000);
            }

            scoreNumberInputs.forEach(function (input) {
                input.addEventListener('input', function () {
                    clampScoreInput(input);
                    scheduleAutoSave();
                });
                input.addEventListener('change', function () {
                    clampScoreInput(input);
                    scheduleAutoSave();
                });
                input.addEventListener('blur', function () {
                    if (phase === 'scoring') {
                        clampScoreInput(input);
                        if (!input.checkValidity()) {
                            window.setTimeout(function () {
                                input.focus();
                            }, 0);
                        }
                    }
                });
                input.addEventListener('keydown', function (event) {
                    if (event.key === 'Tab') {
                        clampScoreInput(input);
                        if (!input.checkValidity()) {
                            event.preventDefault();
                        }
                    }
                });
                clampScoreInput(input);
            });

            const commentsField = document.getElementById('comments');
            if (commentsField) {
                commentsField.addEventListener('input', scheduleAutoSave);
                commentsField.addEventListener('change', scheduleAutoSave);
            }

            document.addEventListener('visibilitychange', function () {
                if (!document.hidden) {
                    startRenderLoop();
                }
            });

            window.addEventListener('focus', function () {
                startRenderLoop();
            });

            window.addEventListener('pageshow', function () {
                startRenderLoop();
            });

            function pingFacultySession() {
                fetch(pingUrl, { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (response) {
                        return response.json().catch(function () {
                            return { ok: false, redirect: 'login.php' };
                        });
                    })
                    .then(function (payload) {
                        if (!payload.ok) {
                            window.location.href = payload.redirect || 'login.php';
                        }
                    })
                    .catch(function () {
                    });
            }

            setScoreEditing(phase === 'scoring');
            setPhaseUi(phase);
            lastSavedSnapshot = buildSnapshot();
            restoreTimerState();
            pingFacultySession();
            window.setInterval(pingFacultySession, 5000);
            startRenderLoop();
        }());
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
