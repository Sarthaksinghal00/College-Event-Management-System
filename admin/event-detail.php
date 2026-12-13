<?php
require_once '../includes/config.php';
require_once '../includes/faculty_api.php';
require_once '../includes/email_helper.php';
require_once '../includes/invitation_helper.php';
require_once '../includes/event_coordinator_helper.php';
require_once '../includes/judgment_helpers.php';
require_once '../includes/student_api.php';
require_once '../includes/team_api.php';
require_once '../includes/fest_context.php';
require_once '../includes/participant_id_helper.php';
requireAdmin();
$currentFest = currentEventFest($conn);
$currentFestId = currentEventFestId($conn);
syncFacultyUsersFromApi($conn);
participantIdsEnsureTables($conn);
participantBackfillSubmissionCodes($conn);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

function eventAssignableFacultyUsers(mysqli $conn): array
{
    facultyApiEnsureLocalUsers($conn);

    $result = $conn->query(
        "SELECT id, username, full_name, department, email, phone, is_active
         FROM users
         WHERE role = 'faculty' AND is_active = 1
         ORDER BY full_name ASC, username ASC"
    );

    if (!$result instanceof mysqli_result) {
        return [];
    }

    $users = [];
    while ($row = $result->fetch_assoc()) {
        $users[] = facultyApiDecorateUser($row);
    }

    usort($users, static function (array $a, array $b): int {
        return strcasecmp(
            trim((string) ($a['full_name'] ?? $a['username'] ?? '')),
            trim((string) ($b['full_name'] ?? $b['username'] ?? ''))
        );
    });

    return $users;
}

$apiFacultyList = eventAssignableFacultyUsers($conn);

$event_id = intval($_GET['id'] ?? 0);
$event_code = trim((string) ($_GET['code'] ?? ''));
$event_name_lookup = trim((string) ($_GET['name'] ?? ''));
$message = trim((string) ($_GET['message'] ?? ''));
$event = null;

if ($event_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM events WHERE id = ? AND fest_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("ii", $event_id, $currentFestId);
        $stmt->execute();
        $event_result = $stmt->get_result();
        $event = $event_result instanceof mysqli_result ? $event_result->fetch_assoc() : null;
        $stmt->close();
    }
}

if (!$event && $event_code !== '') {
    $stmt = $conn->prepare("SELECT * FROM events WHERE event_id_unique = ? AND fest_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("si", $event_code, $currentFestId);
        $stmt->execute();
        $event_result = $stmt->get_result();
        $event = $event_result instanceof mysqli_result ? $event_result->fetch_assoc() : null;
        $stmt->close();
    }
}

if (!$event && $event_name_lookup !== '') {
    $stmt = $conn->prepare("SELECT * FROM events WHERE event_name = ? AND fest_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("si", $event_name_lookup, $currentFestId);
        $stmt->execute();
        $event_result = $stmt->get_result();
        $event = $event_result instanceof mysqli_result ? $event_result->fetch_assoc() : null;
        $stmt->close();
    }
}

if (!$event) {
    $matchingEvents = [];
    $searchTerm = $event_name_lookup !== '' ? $event_name_lookup : $event_code;

    if ($searchTerm !== '') {
        $like = '%' . $searchTerm . '%';
        $stmt = $conn->prepare(
            "SELECT id, event_id_unique, event_name
             FROM events
             WHERE fest_id = ? AND (event_name LIKE ? OR event_id_unique LIKE ?)
             ORDER BY id DESC
             LIMIT 10"
        );
        if ($stmt) {
            $stmt->bind_param("iss", $currentFestId, $like, $like);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result instanceof mysqli_result) {
                while ($row = $result->fetch_assoc()) {
                    $matchingEvents[] = $row;
                }
            }
            $stmt->close();
        }
    }
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Event Debug - Event Management System</title>
        <link rel="stylesheet" href="../assets/css/style.css">
    </head>
    <body>
        <div class="container" style="max-width:900px; margin:40px auto;">
            <div class="form-container">
                <h2>Event Detail Debug</h2>
                <div class="alert alert-error" style="margin-top:20px;">
                    Event detail page could not find a matching event.
                </div>
                <table style="margin-top:20px;">
                    <tbody>
                        <tr><th>Requested ID</th><td><?php echo htmlspecialchars((string) $event_id); ?></td></tr>
                        <tr><th>Requested Code</th><td><?php echo htmlspecialchars($event_code); ?></td></tr>
                        <tr><th>Requested Name</th><td><?php echo htmlspecialchars($event_name_lookup); ?></td></tr>
                    </tbody>
                </table>

                <?php if (!empty($matchingEvents)): ?>
                    <h3 style="margin-top:24px;">Closest Matching Events</h3>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Code</th>
                                <th>Name</th>
                                <th>Open</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($matchingEvents as $matchingEvent): ?>
                                <tr>
                                    <td><?php echo (int) $matchingEvent['id']; ?></td>
                                    <td><?php echo htmlspecialchars((string) $matchingEvent['event_id_unique']); ?></td>
                                    <td><?php echo htmlspecialchars((string) $matchingEvent['event_name']); ?></td>
                                    <td>
                                        <a href="event-detail.php?id=<?php echo (int) $matchingEvent['id']; ?>" class="action-btn view-btn" style="display:inline-block; text-decoration:none;">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p style="margin-top:20px; color:#64748b;">No close event matches were found in the database.</p>
                <?php endif; ?>

                <div style="margin-top:24px;">
                    <a href="events-v2.php" class="btn" style="display:inline-block; width:auto; text-decoration:none;">Back to Event List</a>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit();
}

$event_id = (int) ($event['id'] ?? $event_id);
$event = eventWithStudentCoordinator($event, eventStudentCoordinator($conn, $event_id));
$hasEvaluationMinRegistrationsColumn = columnExists($conn, 'events', 'evaluation_min_registrations');

function eventDetailRedirectWithMessage(int $eventId, string $message): void
{
    header('Location: event-detail.php?id=' . $eventId . '&message=' . urlencode($message));
    exit();
}

function buildEventRegistrations(array $event): array
{
    $registrations = [];
    $seen = [];

    foreach (getStudentApiStudents() as $student) {
        if (strcasecmp((string) ($student['event_name'] ?? ''), (string) ($event['event_name'] ?? '')) !== 0) {
            continue;
        }

        $phone = preg_replace('/\D+/', '', (string) ($student['phone'] ?? ''));
        $key = $phone !== '' ? $phone : strtolower(trim((string) ($student['email'] ?? ''))) . '|' . strtolower(trim((string) ($student['student_id_unique'] ?? '')));
        $seen[$key] = true;
        $registrations[] = [
            'student_id_unique' => $student['student_id_unique'] ?? '',
            'full_name' => $student['full_name'] ?? '',
            'email' => $student['email'] ?? '',
            'department' => $student['department'] ?? '',
            'phone' => $student['phone'] ?? '',
            'team_name' => '',
            'status' => 'registered',
            'registration_date' => date('Y-m-d H:i:s'),
            'source' => 'student_api',
        ];
    }

    $teamRows = fetchApiJson(defined('TEAM_API_URL') ? TEAM_API_URL : '');
    foreach ($teamRows as $team) {
        if (!is_array($team) || strcasecmp((string) ($team['event'] ?? ''), (string) ($event['event_name'] ?? '')) !== 0) {
            continue;
        }

        $teamId = trim((string) ($team['team_id'] ?? ''));
        $members = isset($team['members']) && is_array($team['members']) ? $team['members'] : [];

        foreach ($members as $member) {
            if (!is_array($member)) {
                continue;
            }

            $student = normalizeStudentApiRecord($member);
            $phone = preg_replace('/\D+/', '', (string) ($student['phone'] ?? ''));
            $key = $phone !== '' ? $phone : strtolower(trim((string) ($student['email'] ?? ''))) . '|' . strtolower(trim((string) ($student['student_id_unique'] ?? '')));
            $seen[$key] = true;
            $registrations[] = [
                'student_id_unique' => $student['student_id_unique'] ?? '',
                'full_name' => $student['full_name'] ?? '',
                'email' => $student['email'] ?? '',
                'department' => $student['department'] ?? '',
                'phone' => $student['phone'] ?? '',
                'team_name' => $teamId,
                'status' => 'registered',
                'registration_date' => date('Y-m-d H:i:s'),
                'source' => 'team_api',
            ];
        }
    }

    global $conn;
    if (tableExists($conn, 'registration_submissions')) {
        $eventId = (int) ($event['id'] ?? 0);
        $stmt = $conn->prepare(
            "SELECT full_name, email, branch, mobile, roll_number, participant_code, team_name, team_members, status, created_at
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
                    $phone = preg_replace('/\D+/', '', (string) ($row['mobile'] ?? ''));
                    $key = $phone !== '' ? $phone : strtolower(trim((string) ($row['email'] ?? ''))) . '|' . strtolower(trim((string) ($row['roll_number'] ?? '')));
                    if (isset($seen[$key])) {
                        continue;
                    }

                    $seen[$key] = true;
                    $registrations[] = [
                        'student_id_unique' => ($row['participant_code'] ?? '') !== '' ? $row['participant_code'] : ($row['roll_number'] ?? ''),
                        'full_name' => $row['full_name'] ?? '',
                        'email' => $row['email'] ?? '',
                        'department' => $row['branch'] ?? '',
                        'phone' => $row['mobile'] ?? '',
                        'team_name' => $row['team_name'] ?? '',
                        'status' => $row['status'] ?? 'registered',
                        'registration_date' => $row['created_at'] ?? '',
                        'source' => 'registration_form',
                    ];
                }
            }
            $stmt->close();
        }
    }

    usort($registrations, static function (array $a, array $b): int {
        return [$a['team_name'], $a['full_name']] <=> [$b['team_name'], $b['full_name']];
    });

    return $registrations;
}

function eventDetailEvaluationRegistrationCount(array $event, array $registrations): int
{
    $isTeamEvent = strtolower((string) ($event['event_type'] ?? 'single')) === 'team';
    if (!$isTeamEvent) {
        return count($registrations);
    }

    $teams = [];
    foreach ($registrations as $registration) {
        $teamName = trim((string) ($registration['team_name'] ?? ''));
        if ($teamName !== '') {
            $teams[strtolower($teamName)] = true;
        }
    }

    return count($teams);
}

$eventRegistrations = buildEventRegistrations($event);
$evaluationRegistrationCount = eventDetailEvaluationRegistrationCount($event, $eventRegistrations);
$evaluationSummary = buildEventEvaluationSummary($conn, $event, $eventRegistrations);
$facultyOtherAssignments = facultyOtherEventAssignmentsMap($conn, $event_id, $currentFestId);

function filterEventRegistrations(array $registrations, string $search): array
{
    $search = strtolower(trim($search));

    if ($search === '') {
        return $registrations;
    }

    return array_values(array_filter($registrations, static function (array $registration) use ($search): bool {
        $haystack = strtolower(implode(' ', [
            $registration['student_id_unique'] ?? '',
            $registration['full_name'] ?? '',
            $registration['email'] ?? '',
            $registration['department'] ?? '',
            $registration['phone'] ?? '',
            $registration['team_name'] ?? '',
            $registration['status'] ?? '',
        ]));

        return strpos($haystack, $search) !== false;
    }));
}

function buildEventEvaluationSummary(mysqli $conn, array $event, array $registrations): array
{
    $isTeamEvent = (($event['event_type'] ?? 'single') === 'team');
    $participants = [];

    foreach ($registrations as $registration) {
        if ($isTeamEvent) {
            $teamName = trim((string) ($registration['team_name'] ?? ''));
            if ($teamName === '') {
                continue;
            }

            $key = sha1('team|' . $teamName);
            if (!isset($participants[$key])) {
                $participants[$key] = [
                    'label' => $teamName,
                    'participant_code' => '',
                    'team_name' => $teamName,
                    'faculty_scores' => [],
                    'faculty_notes' => [],
                    'grand_total' => 0,
                    'position' => '-',
                ];
            }
        } else {
            $participantName = trim((string) ($registration['full_name'] ?? ''));
            $participantCode = trim((string) ($registration['student_id_unique'] ?? ''));
            if ($participantName === '') {
                continue;
            }

            $key = sha1('single|' . $participantCode . '|' . $participantName);
            if (!isset($participants[$key])) {
                $participants[$key] = [
                    'label' => $participantName,
                    'participant_code' => $participantCode,
                    'team_name' => '',
                    'faculty_scores' => [],
                    'faculty_notes' => [],
                    'grand_total' => 0,
                    'position' => '-',
                ];
            }
        }
    }

    $facultyNames = [];
    $latestJudgments = [];
    $stmt = $conn->prepare(
        "SELECT j.participant_name, j.participant_code, j.team_name, j.score, j.status,
                COALESCE(NULLIF(u.full_name, ''), u.username, 'Faculty') AS faculty_name
         FROM judgments j
         LEFT JOIN users u ON u.id = j.faculty_id
         WHERE j.event_id = ?
         ORDER BY j.id DESC"
    );
    $eventId = (int) ($event['id'] ?? 0);
    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $facultyName = trim((string) ($row['faculty_name'] ?? 'Faculty'));
            if (!in_array($facultyName, $facultyNames, true)) {
                $facultyNames[] = $facultyName;
            }

            $participantKey = $isTeamEvent
                ? sha1('team|' . trim((string) ($row['team_name'] ?? $row['participant_name'] ?? '')))
                : sha1('single|' . trim((string) ($row['participant_code'] ?? '')) . '|' . trim((string) ($row['participant_name'] ?? '')));

            if (!isset($participants[$participantKey])) {
                $participants[$participantKey] = [
                    'label' => trim((string) ($isTeamEvent ? ($row['team_name'] ?? $row['participant_name'] ?? '') : ($row['participant_name'] ?? ''))),
                    'participant_code' => trim((string) ($row['participant_code'] ?? '')),
                    'team_name' => trim((string) ($row['team_name'] ?? '')),
                    'faculty_scores' => [],
                    'faculty_notes' => [],
                    'grand_total' => 0,
                    'position' => '-',
                ];
            }

            $judgmentKey = $participantKey . '|' . $facultyName;
            if (!isset($latestJudgments[$judgmentKey])) {
                $status = strtolower(trim((string) ($row['status'] ?? '')));
                $latestJudgments[$judgmentKey] = [
                    'participant_key' => $participantKey,
                    'faculty_name' => $facultyName,
                    'score' => (float) ($row['score'] ?? 0),
                    'status' => $status,
                ];
            }
        }
    }
    $stmt->close();

    foreach ($latestJudgments as $judgment) {
        $participants[$judgment['participant_key']]['faculty_scores'][$judgment['faculty_name']] = $judgment['score'];
        if (($judgment['status'] ?? '') === 'absent') {
            $participants[$judgment['participant_key']]['faculty_notes'][$judgment['faculty_name']] = 'Absent';
        }
    }

    foreach ($participants as &$participant) {
        $participant['grand_total'] = array_sum($participant['faculty_scores']);
    }
    unset($participant);

    uasort($participants, static function (array $a, array $b): int {
        if ($b['grand_total'] === $a['grand_total']) {
            return strcmp($a['label'], $b['label']);
        }
        return $b['grand_total'] <=> $a['grand_total'];
    });

    $position = 1;
    foreach ($participants as &$participant) {
        $participant['position'] = $position;
        $position++;
    }
    unset($participant);

    return [
        'faculty_names' => $facultyNames,
        'participants' => array_values($participants),
    ];
}

function facultyLiveTimerMap(mysqli $conn, int $eventId): array
{
    $timerMap = [];

    if (!tableExists($conn, 'judgments')) {
        return $timerMap;
    }

    $stmt = $conn->prepare(
        "SELECT j.*,
                COALESCE(NULLIF(u.full_name, ''), u.username, 'Faculty') AS faculty_name
         FROM judgments j
         LEFT JOIN users u ON u.id = j.faculty_id
         WHERE j.event_id = ?
           AND j.status = 'active'
         ORDER BY j.id DESC"
    );
    if (!$stmt) {
        return $timerMap;
    }

    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $facultyId = (int) ($row['faculty_id'] ?? 0);
            if ($facultyId <= 0 || isset($timerMap[$facultyId]) || !judgmentIsOpen($row)) {
                continue;
            }

            $phase = judgmentPhase($row);
            $endTs = strtotime((string) ($row['timer_ends_at'] ?? ''));
            $editEndTs = $endTs === false ? 0 : ($endTs + judgmentScoreEditGraceSeconds());
            $participantLabel = trim((string) ($row['team_name'] ?: $row['participant_name']));
            $participantCode = trim((string) ($row['participant_code'] ?? ''));

            $timerMap[$facultyId] = [
                'phase' => $phase,
                'status_label' => judgmentStatusLabel($row),
                'status_class' => judgmentStatusClass($row),
                'summary' => judgmentTimerSummary($row),
                'participant_label' => $participantLabel,
                'participant_code' => $participantCode,
                'timer_started_at' => formatUtcTimestampToAppTimezone((string) ($row['timer_started_at'] ?? '')),
                'timer_ends_at' => formatUtcTimestampToAppTimezone((string) ($row['timer_ends_at'] ?? '')),
                'end_ts' => $endTs === false ? 0 : $endTs,
                'edit_end_ts' => $editEndTs,
            ];
        }
    }

    $stmt->close();

    return $timerMap;
}

function facultyOtherEventAssignmentsMap(mysqli $conn, int $currentEventId, int $festId): array
{
    $map = [];

    if (!tableExists($conn, 'event_faculty') || !tableExists($conn, 'events')) {
        return $map;
    }

    $result = $conn->query(
        "SELECT
            ef.faculty_id,
            e.id AS event_id,
            e.event_name,
            e.start_time,
            e.end_time,
            e.location
         FROM event_faculty ef
         JOIN events e ON e.id = ef.event_id
         WHERE e.fest_id = " . (int) $festId . "
         " . ($currentEventId > 0 ? "AND ef.event_id <> " . (int) $currentEventId : "") . "
         ORDER BY e.start_date ASC, e.start_time ASC, e.id ASC"
    );

    if ($result instanceof mysqli_result) {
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

            $map[$facultyId][] = [
                'event_name' => trim((string) ($row['event_name'] ?? '')),
                'timing' => $timing,
                'venue' => trim((string) ($row['location'] ?? '')) !== '' ? trim((string) $row['location']) : 'TBA',
            ];
        }
    }

    return $map;
}

function buildEventDetailRefreshVersion(mysqli $conn, int $eventId, int $festId): string
{
    $versionData = [
        'event' => null,
        'faculty' => [],
        'judgments' => [],
    ];

    $eventStmt = $conn->prepare(
        "SELECT id, event_name, start_date, start_time, end_date, end_time, location, status,
                evaluation_enabled, evaluation_max_score, evaluation_duration_seconds,
                evaluation_score_count, evaluation_score_label_1, evaluation_score_label_2,
                evaluation_score_label_3, evaluation_score_label_4, evaluation_score_label_5,
                evaluation_score_max_1, evaluation_score_max_2, evaluation_score_max_3,
                evaluation_score_max_4, evaluation_score_max_5
         FROM events
         WHERE id = ? AND fest_id = ?"
    );

    if ($eventStmt) {
        $eventStmt->bind_param("ii", $eventId, $festId);
        $eventStmt->execute();
        $eventResult = $eventStmt->get_result();
        if ($eventResult instanceof mysqli_result) {
            $versionData['event'] = $eventResult->fetch_assoc();
        }
        $eventStmt->close();
    }

    if (tableExists($conn, 'event_faculty')) {
        $selectColumns = ['id', 'faculty_id', 'role', 'is_view_allowed'];
        if (columnExists($conn, 'event_faculty', 'assigned_date')) {
            $selectColumns[] = 'assigned_date';
        }

        $facultyStmt = $conn->prepare(
            "SELECT " . implode(', ', $selectColumns) . "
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
                    $versionData['faculty'][] = $row;
                }
            }
            $facultyStmt->close();
        }
    }

    if (tableExists($conn, 'judgments')) {
        $judgmentStmt = $conn->prepare(
            "SELECT id, faculty_id, status, participant_name, participant_code, team_name, timer_started_at, timer_ends_at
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
        'version' => buildEventDetailRefreshVersion($conn, $event_id, $currentFestId),
    ]);
    exit();
}

if (isset($_GET['export']) && in_array($_GET['export'], ['excel', 'filtered'], true)) {
    $exportRows = $eventRegistrations;
    if ($_GET['export'] === 'filtered') {
        $exportRows = filterEventRegistrations($eventRegistrations, $_GET['search'] ?? '');
    }

    $filename = preg_replace('/[^A-Za-z0-9_-]+/', '_', $event['event_name']) . '_students.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Event ID', 'Event Name', 'Student ID', 'Student Name', 'Email', 'Department', 'Phone', 'Team Name', 'Status']);

    foreach ($exportRows as $registration) {
        fputcsv($output, [
            $event['event_id_unique'],
            $event['event_name'],
            $registration['student_id_unique'],
            $registration['full_name'],
            $registration['email'],
            $registration['department'],
            $registration['phone'],
            $registration['team_name'],
            $registration['status'],
        ]);
    }

    fclose($output);
    exit();
}

// Handle adding faculty to event
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_evaluation_settings'])) {
    if (!$hasEvaluationMinRegistrationsColumn && tableExists($conn, 'events')) {
        ensureColumn($conn, 'events', 'evaluation_min_registrations', "INT NOT NULL DEFAULT 5 AFTER evaluation_duration_seconds");
        $hasEvaluationMinRegistrationsColumn = columnExists($conn, 'events', 'evaluation_min_registrations');
    }

    $evaluationEnabled = isset($_POST['evaluation_enabled']) ? 1 : 0;
    $evaluationDurationMinutes = max(1, (int) ($_POST['evaluation_duration_minutes'] ?? 5));
    $evaluationDurationSeconds = $evaluationDurationMinutes * 60;
    $evaluationMinRegistrations = max(1, (int) ($_POST['evaluation_min_registrations'] ?? 5));
    $evaluationScoreCount = max(1, min(5, (int) ($_POST['evaluation_score_count'] ?? 2)));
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
    $evaluationMaxScore = array_sum(array_slice($allScoreMaxes, 0, $evaluationScoreCount));

    $update_query = "UPDATE events
                     SET evaluation_enabled = ?, evaluation_max_score = ?, evaluation_duration_seconds = ?, ";
    if ($hasEvaluationMinRegistrationsColumn) {
        $update_query .= "evaluation_min_registrations = ?, ";
    }
    $update_query .= "evaluation_score_count = ?,
                         evaluation_score_label_1 = ?, evaluation_score_label_2 = ?, evaluation_score_label_3 = ?, evaluation_score_label_4 = ?, evaluation_score_label_5 = ?,
                         evaluation_score_max_1 = ?, evaluation_score_max_2 = ?, evaluation_score_max_3 = ?, evaluation_score_max_4 = ?, evaluation_score_max_5 = ?
                     WHERE id = ?";
    $update_stmt = $conn->prepare($update_query);
    if ($hasEvaluationMinRegistrationsColumn) {
        $update_stmt->bind_param(
            "idiiisssssdddddi",
            $evaluationEnabled,
            $evaluationMaxScore,
            $evaluationDurationSeconds,
            $evaluationMinRegistrations,
            $evaluationScoreCount,
            $scoreLabel1,
            $scoreLabel2,
            $scoreLabel3,
            $scoreLabel4,
            $scoreLabel5,
            $scoreMax1,
            $scoreMax2,
            $scoreMax3,
            $scoreMax4,
            $scoreMax5,
            $event_id
        );
    } else {
        $update_stmt->bind_param(
            "idiisssssdddddi",
            $evaluationEnabled,
            $evaluationMaxScore,
            $evaluationDurationSeconds,
            $evaluationScoreCount,
            $scoreLabel1,
            $scoreLabel2,
            $scoreLabel3,
            $scoreLabel4,
            $scoreLabel5,
            $scoreMax1,
            $scoreMax2,
            $scoreMax3,
            $scoreMax4,
            $scoreMax5,
            $event_id
        );
    }

    if ($update_stmt->execute()) {
        $event['evaluation_enabled'] = $evaluationEnabled;
        $event['evaluation_max_score'] = $evaluationMaxScore;
        $event['evaluation_duration_seconds'] = $evaluationDurationSeconds;
        $event['evaluation_min_registrations'] = $evaluationMinRegistrations;
        $event['evaluation_score_count'] = $evaluationScoreCount;
        $event['evaluation_score_label_1'] = $scoreLabel1;
        $event['evaluation_score_label_2'] = $scoreLabel2;
        $event['evaluation_score_label_3'] = $scoreLabel3;
        $event['evaluation_score_label_4'] = $scoreLabel4;
        $event['evaluation_score_label_5'] = $scoreLabel5;
        $event['evaluation_score_max_1'] = $scoreMax1;
        $event['evaluation_score_max_2'] = $scoreMax2;
        $event['evaluation_score_max_3'] = $scoreMax3;
        $event['evaluation_score_max_4'] = $scoreMax4;
        $event['evaluation_score_max_5'] = $scoreMax5;
        eventDetailRedirectWithMessage($event_id, 'Evaluation settings saved successfully');
    } else {
        $message = 'Error saving evaluation settings: ' . $conn->error;
    }
    $update_stmt->close();
}

// Handle adding faculty to event
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_faculty'])) {
    $faculty_id = intval($_POST['faculty_id']);
    $role = trim($_POST['role'] ?? 'coordinator');

    if ($faculty_id > 0) {
        $check_query = "SELECT * FROM event_faculty WHERE event_id = ? AND faculty_id = ?";
        $check_stmt = $conn->prepare($check_query);
        $check_stmt->bind_param("ii", $event_id, $faculty_id);
        $check_stmt->execute();
        
        if ($check_stmt->get_result()->num_rows === 0) {
            $insert_query = "INSERT INTO event_faculty (event_id, faculty_id, role, is_view_allowed) VALUES (?, ?, ?, 0)";
            $insert_stmt = $conn->prepare($insert_query);
            $insert_stmt->bind_param("iis", $event_id, $faculty_id, $role);
            
            if ($insert_stmt->execute()) {
                eventDetailRedirectWithMessage($event_id, 'Faculty added to event successfully');
            } else {
                $message = 'Error adding faculty: ' . $conn->error;
            }
            $insert_stmt->close();
        } else {
            $message = 'This faculty is already assigned to this event';
        }
        $check_stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['toggle_faculty_view_access'])) {
    $assignmentId = (int) ($_POST['assignment_id'] ?? 0);
    $allowView = (int) ($_POST['allow_view'] ?? 0) === 1 ? 1 : 0;

    if ($assignmentId <= 0) {
        $message = 'Invalid faculty assignment selected.';
    } else {
        $toggleStmt = $conn->prepare(
            "UPDATE event_faculty
             SET is_view_allowed = ?
             WHERE id = ? AND event_id = ?"
        );
        $toggleStmt->bind_param("iii", $allowView, $assignmentId, $event_id);

        if ($toggleStmt->execute() && $toggleStmt->affected_rows >= 0) {
            eventDetailRedirectWithMessage(
                $event_id,
                $allowView === 1
                    ? 'Faculty event view allowed successfully.'
                    : 'Faculty event view blocked successfully.'
            );
        } else {
            $message = 'Unable to update faculty view access right now.';
        }
        $toggleStmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_faculty_invitation'])) {
    $assignmentId = (int) ($_POST['assignment_id'] ?? 0);

    if ($assignmentId <= 0) {
        $message = 'Invalid faculty assignment selected.';
    } else {
        $mailQuery = "SELECT ef.id AS assignment_id, ef.faculty_id, ef.role, u.id AS user_id, u.username, u.full_name, u.email, u.department, u.phone
                      FROM event_faculty ef
                      JOIN users u ON ef.faculty_id = u.id
                      WHERE ef.id = ? AND ef.event_id = ?
                      LIMIT 1";
        $mailStmt = $conn->prepare($mailQuery);
        $mailStmt->bind_param("ii", $assignmentId, $event_id);
        $mailStmt->execute();
        $mailResult = $mailStmt->get_result();
        $facultyAssignment = $mailResult ? $mailResult->fetch_assoc() : null;
        $mailStmt->close();

        if (!$facultyAssignment) {
            $message = 'Assigned faculty record not found.';
        } else {
            $manageFacultyEmail = trim((string) ($facultyAssignment['email'] ?? ''));
            $facultyAssignment = facultyApiDecorateUser($facultyAssignment);
            if ($manageFacultyEmail !== '') {
                $facultyAssignment['email'] = $manageFacultyEmail;
            }

            $facultyEmail = trim((string) ($facultyAssignment['email'] ?? ''));
            if ($facultyEmail === '') {
                $message = 'Faculty email not found in Manage Faculty.';
            } else {
                $sendResult = sendFacultyInvitationEmail($facultyAssignment, $event);
                logFacultyEmailSend(
                    $conn,
                    (int) ($facultyAssignment['user_id'] ?? 0),
                    (int) $event_id,
                    $assignmentId,
                    'invitation',
                    $facultyEmail,
                    'Invitation Letter',
                    !empty($sendResult['success']) ? 'sent' : 'failed'
                );
                $sentCount = facultyEmailSentCount($conn, (int) $event_id, $assignmentId, (int) ($facultyAssignment['user_id'] ?? 0), 'invitation');
                $message = $sendResult['message'] . ' Sent count for this judge: ' . $sentCount . '.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_faculty_login_details'])) {
    $assignmentId = (int) ($_POST['assignment_id'] ?? 0);

    if ($assignmentId <= 0) {
        $message = 'Invalid faculty assignment selected.';
    } else {
        $mailQuery = "SELECT ef.id AS assignment_id, ef.faculty_id, ef.role, u.id AS user_id, u.username, u.full_name, u.email, u.department, u.phone
                      FROM event_faculty ef
                      JOIN users u ON ef.faculty_id = u.id
                      WHERE ef.id = ? AND ef.event_id = ?
                      LIMIT 1";
        $mailStmt = $conn->prepare($mailQuery);
        $mailStmt->bind_param("ii", $assignmentId, $event_id);
        $mailStmt->execute();
        $mailResult = $mailStmt->get_result();
        $facultyAssignment = $mailResult ? $mailResult->fetch_assoc() : null;
        $mailStmt->close();

        if (!$facultyAssignment) {
            $message = 'Assigned faculty record not found.';
        } else {
            $manageFacultyEmail = trim((string) ($facultyAssignment['email'] ?? ''));
            $facultyAssignment = facultyApiDecorateUser($facultyAssignment);
            if ($manageFacultyEmail !== '') {
                $facultyAssignment['email'] = $manageFacultyEmail;
            }

            $sendResult = sendFacultyLoginDetailsEmail($conn, $facultyAssignment, $event);
            $sentCount = facultyEmailSentCount($conn, (int) $event_id, $assignmentId, (int) ($facultyAssignment['user_id'] ?? 0), 'login_details');
            $message = $sendResult['message'] . ' Sent count for this judge: ' . $sentCount . '.';
        }
    }
}

function facultyEmailSendCounts(mysqli $conn, int $eventId): array
{
    $counts = [
        'assignment' => [],
        'faculty' => [],
    ];

    if (!tableExists($conn, 'faculty_email_logs')) {
        return $counts;
    }

    $stmt = $conn->prepare(
        "SELECT assignment_id, faculty_id, email_type, COUNT(*) AS total_sent
         FROM faculty_email_logs
         WHERE event_id = ? AND status = 'sent'
         GROUP BY assignment_id, faculty_id, email_type"
    );
    if (!$stmt) {
        return $counts;
    }

    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $emailType = (string) ($row['email_type'] ?? '');
            $totalSent = (int) ($row['total_sent'] ?? 0);
            $assignmentId = (int) ($row['assignment_id'] ?? 0);
            $facultyId = (int) ($row['faculty_id'] ?? 0);

            if ($assignmentId > 0) {
                $counts['assignment'][$assignmentId][$emailType] = $totalSent;
            }

            if ($facultyId > 0) {
                $counts['faculty'][$facultyId][$emailType] = ($counts['faculty'][$facultyId][$emailType] ?? 0) + $totalSent;
            }
        }
    }
    $stmt->close();

    return $counts;
}

function facultyEmailSentCount(mysqli $conn, int $eventId, int $assignmentId, int $facultyId, string $emailType): int
{
    if (!tableExists($conn, 'faculty_email_logs')) {
        return 0;
    }

    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS total_sent
         FROM faculty_email_logs
         WHERE event_id = ?
           AND email_type = ?
           AND status = 'sent'
           AND (assignment_id = ? OR faculty_id = ?)"
    );
    if (!$stmt) {
        return 0;
    }

    $stmt->bind_param("isii", $eventId, $emailType, $assignmentId, $facultyId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
    $stmt->close();

    return (int) ($row['total_sent'] ?? 0);
}

// Handle removing faculty from event
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_faculty'])) {
    $ef_id = (int) ($_POST['ef_id'] ?? 0);
    $delete_query = "DELETE FROM event_faculty WHERE id = ? AND event_id = ?";
    $delete_stmt = $conn->prepare($delete_query);
    $delete_stmt->bind_param("ii", $ef_id, $event_id);
    
    if ($delete_stmt->execute()) {
        eventDetailRedirectWithMessage($event_id, 'Faculty removed from event');
    }
    $delete_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Details - <?php echo htmlspecialchars($event['event_name']); ?></title>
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
            <?php $adminSidebarActive = 'events'; require __DIR__ . '/partials/admin-sidebar.php'; ?>

            <main class="main-content">
                <h2><?php echo htmlspecialchars($event['event_name']); ?></h2>
                <a href="events.php" style="color: #667eea; text-decoration: none;">â† Back to Events</a>

                <?php if (!empty($message)): ?>
                    <div class="alert alert-success" style="margin-top: 15px;"><?php echo htmlspecialchars($message); ?></div>
                <?php endif; ?>

                <div class="form-container" style="margin-top: 20px;">
                    <h3>Event Information</h3>
                    <div class="form-row">
                        <div>
                            <strong>Start Date:</strong> <?php echo $event['start_date']; ?><br>
                            <strong>End Date:</strong> <?php echo $event['end_date'] ?: 'N/A'; ?><br>
                            <strong>Location:</strong> <?php echo htmlspecialchars($event['location']); ?><br>
                            <strong>Status:</strong> <span class="badge badge-<?php echo strtolower($event['status']); ?>"><?php echo $event['status']; ?></span><br>
                            <strong>Max Score:</strong> <?php echo htmlspecialchars((string) ($event['evaluation_max_score'] ?? 100)); ?><br>
                            <strong>Timer Duration:</strong> <?php echo htmlspecialchars((string) evaluationDurationMinutes($event)); ?> minutes<br>
                            <strong>Minimum Registrations For Scoring:</strong>
                            <?php echo htmlspecialchars((string) ((int) ($event['evaluation_min_registrations'] ?? 5))); ?>
                            <?php echo strtolower((string) ($event['event_type'] ?? 'single')) === 'team' ? ' teams' : ' participants'; ?><br>
                            <strong>Current Eligible Registrations:</strong> <?php echo htmlspecialchars((string) $evaluationRegistrationCount); ?><br>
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
                    <p><?php echo nl2br(htmlspecialchars($event['description'])); ?></p>
                </div>

                <div class="form-container">
                    <h3>Evaluation Settings</h3>
                    <p style="margin-bottom: 14px; color: #666;">Only admin can set the max score, the number and names of score fields, and the stopwatch duration. The timer value here is in minutes, and faculty will see the same rules on their event page.</p>
                    <form method="POST" action="">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="evaluation_max_score">Max Score</label>
                                <input type="number" id="evaluation_max_score" name="evaluation_max_score" min="1" step="0.5" value="<?php echo htmlspecialchars((string) ($event['evaluation_max_score'] ?? 100)); ?>" readonly style="background:#f8fafc; color:#475569; cursor:not-allowed;">
                            </div>
                            <div class="form-group">
                                <label for="evaluation_duration_minutes">Timer Duration (Minutes)</label>
                                <input type="number" id="evaluation_duration_minutes" name="evaluation_duration_minutes" min="1" value="<?php echo htmlspecialchars((string) evaluationDurationMinutes($event)); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="evaluation_min_registrations">Minimum Registered <?php echo strtolower((string) ($event['event_type'] ?? 'single')) === 'team' ? 'Teams' : 'Participants'; ?> For Scoring</label>
                                <input type="number" id="evaluation_min_registrations" name="evaluation_min_registrations" min="1" value="<?php echo htmlspecialchars((string) ((int) ($event['evaluation_min_registrations'] ?? 5))); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="evaluation_score_count">Number of Score Fields</label>
                                <input type="number" id="evaluation_score_count" name="evaluation_score_count" min="1" max="5" value="<?php echo htmlspecialchars((string) ($event['evaluation_score_count'] ?? 2)); ?>" required>
                            </div>
                        </div>
                        <?php for ($i = 1; $i <= 5; $i += 2): ?>
                            <div class="form-row score-config-row" data-score-pair="<?php echo $i; ?>">
                                <?php for ($j = $i; $j <= min($i + 1, 5); $j++): ?>
                                    <div class="form-group score-config-item" data-score-index="<?php echo $j; ?>">
                                        <label for="evaluation_score_label_<?php echo $j; ?>">Score Label <?php echo $j; ?></label>
                                        <input type="text" id="evaluation_score_label_<?php echo $j; ?>" name="evaluation_score_label_<?php echo $j; ?>" value="<?php echo htmlspecialchars((string) ($event['evaluation_score_label_' . $j] ?? ('Score ' . $j))); ?>">
                                        <label for="evaluation_score_max_<?php echo $j; ?>" style="margin-top: 10px;">Max Score <?php echo $j; ?></label>
                                        <input type="number" id="evaluation_score_max_<?php echo $j; ?>" name="evaluation_score_max_<?php echo $j; ?>" min="0.5" step="0.5" value="<?php echo htmlspecialchars((string) ($event['evaluation_score_max_' . $j] ?? ($event['evaluation_max_score'] ?? 100))); ?>">
                                    </div>
                                <?php endfor; ?>
                            </div>
                        <?php endfor; ?>
                        <div class="form-row">
                            <div class="form-group" style="display: flex; align-items: center; gap: 10px;">
                                <input type="checkbox" id="evaluation_enabled" name="evaluation_enabled" <?php echo !empty($event['evaluation_enabled']) ? 'checked' : ''; ?>>
                                <label for="evaluation_enabled" style="margin: 0;">Enable timer-based evaluation for this event</label>
                            </div>
                        </div>
                        <button type="submit" name="save_evaluation_settings" class="btn" style="width: auto; display: inline-block;">Save Evaluation Settings</button>
                    </form>
                </div>

                <div class="form-container">
                    <h3>Add Faculty to Event</h3>
                    <form method="POST" action="">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="faculty_id">Select Faculty *</label>
                                <select id="faculty_id" name="faculty_id" required data-searchable data-search-placeholder="Search faculty...">
                                    <option value="">-- Select Faculty --</option>
                                    <?php
                                    foreach ($apiFacultyList as $faculty) {
                                        $otherEvents = $facultyOtherAssignments[(int) ($faculty['id'] ?? 0)] ?? [];
                                        $otherEventsJson = htmlspecialchars(json_encode(array_values($otherEvents), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES);
                                        $otherEventsCount = count($otherEvents);
                                        $countLabel = ' - Assigned Events: ' . $otherEventsCount;
                                        $optionLabel = htmlspecialchars($faculty['full_name'] . ' (' . $faculty['department'] . ')' . $countLabel, ENT_QUOTES);
                                        echo "<option value='{$faculty['id']}' data-other-events-count='{$otherEventsCount}' data-other-events='{$otherEventsJson}'>{$optionLabel}</option>";
                                    }
                                    ?>
                                </select>
                                <div id="facultyAssignmentInfo" style="display:none; margin-top:12px; padding:10px 12px; background:#f8fafc; border:1px solid #dbe7ff; border-radius:8px;">
                                    <span id="facultyAssignmentSummary" style="color:#334155;"></span>
                                    <button type="button" id="viewFacultyAssignmentsBtn" class="btn" style="display:none; width:auto; margin-left:10px; padding:8px 14px;">View Event Details</button>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="role">Role</label>
                                <select id="role" name="role" data-searchable data-search-placeholder="Search roles...">
                                    <option value="coordinator">Coordinator</option>
                                    <option value="judge">Judge</option>
                                    <option value="organizer">Organizer</option>
                                </select>
                            </div>
                        </div>

                        <button type="submit" name="add_faculty" class="btn" style="width: auto; display: inline-block;">Add Faculty</button>
                    </form>
                </div>

                <div id="facultyAssignmentsModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.45); z-index:9999; align-items:center; justify-content:center; padding:20px;">
                    <div style="background:#fff; width:min(700px, 100%); border-radius:14px; box-shadow:0 20px 50px rgba(15,23,42,0.25); overflow:hidden;">
                        <div style="display:flex; justify-content:space-between; align-items:center; padding:16px 20px; border-bottom:1px solid #e2e8f0;">
                            <h3 style="margin:0;">Assigned Other Events</h3>
                            <button type="button" id="closeFacultyAssignmentsModal" style="border:none; background:none; font-size:24px; cursor:pointer; line-height:1;">&times;</button>
                        </div>
                        <div style="padding:18px 20px;">
                            <div id="facultyAssignmentsModalTitle" style="margin-bottom:14px; color:#475569; font-weight:600;"></div>
                            <div style="overflow-x:auto;">
                                <table style="width:100%; border-collapse:collapse;">
                                    <thead>
                                        <tr>
                                            <th style="text-align:left; padding:10px; border-bottom:1px solid #cbd5e1; background:#f8fafc;">Event Name</th>
                                            <th style="text-align:left; padding:10px; border-bottom:1px solid #cbd5e1; background:#f8fafc;">Timing</th>
                                            <th style="text-align:left; padding:10px; border-bottom:1px solid #cbd5e1; background:#f8fafc;">Venue</th>
                                        </tr>
                                    </thead>
                                    <tbody id="facultyAssignmentsModalBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-container">
                    <h3>Assigned Faculty</h3>
                    <table>
                        <thead>
                            <tr>
                                <th>Faculty Name</th>
                                <th>Department</th>
                                <th>Role</th>
                                <th>View Access</th>
                                <th>Assigned Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $facultyHasAssignedDate = columnExists($conn, 'event_faculty', 'assigned_date');
                            $facultyOrderBy = $facultyHasAssignedDate ? 'ef.assigned_date DESC, ef.id DESC' : 'ef.id DESC';
                            $faculty_query = "SELECT ef.*, ef.id AS assignment_id, u.id AS user_id, u.username, u.full_name, u.department, u.email, u.phone FROM event_faculty ef 
                                            JOIN users u ON ef.faculty_id = u.id 
                                            WHERE ef.event_id = ? ORDER BY {$facultyOrderBy}";
                            $faculty_stmt = $conn->prepare($faculty_query);
                            $faculty_stmt->bind_param("i", $event_id);
                            $faculty_stmt->execute();
                            $faculty_result = $faculty_stmt->get_result();
                            $facultyEmailCounts = facultyEmailSendCounts($conn, $event_id);
                            $facultyLiveTimers = facultyLiveTimerMap($conn, $event_id);
                            
                            if ($faculty_result->num_rows > 0) {
                                while ($faculty = $faculty_result->fetch_assoc()) {
                                    $manageFacultyEmail = trim((string) ($faculty['email'] ?? ''));
                                    $faculty = facultyApiDecorateUser($faculty);
                                    if ($manageFacultyEmail !== '') {
                                        $faculty['email'] = $manageFacultyEmail;
                                    }

                                    $assignmentId = (int) ($faculty['assignment_id'] ?? $faculty['id'] ?? 0);
                                    $facultyUserId = (int) ($faculty['user_id'] ?? $faculty['faculty_id'] ?? 0);
                                    $liveTimer = $facultyLiveTimers[$facultyUserId] ?? null;
                                    $facultyEmail = trim((string) ($faculty['email'] ?? ''));
                                    $hasFacultyEmail = $facultyEmail !== '';
                                    $loginDetailsSentCount = (int) (
                                        $facultyEmailCounts['assignment'][$assignmentId]['login_details']
                                        ?? $facultyEmailCounts['faculty'][$facultyUserId]['login_details']
                                        ?? 0
                                    );
                                    $invitationSentCount = (int) (
                                        $facultyEmailCounts['assignment'][$assignmentId]['invitation']
                                        ?? $facultyEmailCounts['faculty'][$facultyUserId]['invitation']
                                        ?? 0
                                    );
                                    $isViewAllowed = (int) ($faculty['is_view_allowed'] ?? 0) === 1;
                                    $viewAccessBadge = $isViewAllowed
                                        ? "<span class='badge badge-active'>Allowed</span>"
                                        : "<span class='badge badge-upcoming'>Blocked</span>";
                                    $toggleViewButtonHtml = "<form method='POST' action='' style='display:inline-block; margin-right:8px;'>
                                                <input type='hidden' name='assignment_id' value='{$assignmentId}'>
                                                <input type='hidden' name='allow_view' value='" . ($isViewAllowed ? 0 : 1) . "'>
                                                <button type='submit' name='toggle_faculty_view_access' class='action-btn' style='background:" . ($isViewAllowed ? "#6c757d" : "#198754") . ";'>" . ($isViewAllowed ? "Block View" : "Allow View") . "</button>
                                           </form>";
                                    $liveTimerHtml = '';
                                    if ($liveTimer) {
                                        $participantMeta = $event['event_type'] === 'team'
                                            ? 'Team: ' . $liveTimer['participant_label']
                                            : 'Participant: ' . $liveTimer['participant_label'] . ($liveTimer['participant_code'] !== '' ? ' (' . $liveTimer['participant_code'] . ')' : '');
                                        $liveTimerHtml = "<div style='margin:8px 0 10px; padding:8px 10px; background:#f8fafc; border:1px solid #dbe7ff; border-radius:8px; max-width:260px;'>
                                                <span class='badge " . htmlspecialchars($liveTimer['status_class'], ENT_QUOTES) . "'>" . htmlspecialchars($liveTimer['status_label'], ENT_QUOTES) . "</span><br>
                                                <small style='display:block; margin-top:6px; color:#334155;'>" . htmlspecialchars($participantMeta, ENT_QUOTES) . "</small>
                                                <small style='display:block; color:#475569;'>Started: " . htmlspecialchars($liveTimer['timer_started_at'], ENT_QUOTES) . "</small>
                                                <small style='display:block; color:#2563eb; font-weight:600;'>Time Left: <span class='faculty-live-countdown' data-phase='" . htmlspecialchars($liveTimer['phase'], ENT_QUOTES) . "' data-end-ts='" . (int) $liveTimer['end_ts'] . "' data-edit-end-ts='" . (int) $liveTimer['edit_end_ts'] . "'>" . htmlspecialchars($liveTimer['summary'], ENT_QUOTES) . "</span></small>
                                           </div>";
                                    }
                                    $sendLoginButtonHtml = $hasFacultyEmail
                                        ? "<form method='POST' action='' style='display:inline-block; margin-right:8px;'>
                                                <input type='hidden' name='assignment_id' value='{$assignmentId}'>
                                                <button type='submit' name='send_faculty_login_details' class='action-btn' style='background:#28a745;'>Send Login Details" . ($loginDetailsSentCount > 0 ? " ({$loginDetailsSentCount})" : "") . "</button>
                                           </form>"
                                        : "<button type='button' class='action-btn' style='background:#6c757d; margin-right:8px; cursor:not-allowed;' title='Add this faculty email in Manage Faculty' disabled>No Email</button>";
                                    $sendButtonHtml = $hasFacultyEmail
                                        ? "<form method='POST' action='' style='display:inline-block; margin-right:8px;'>
                                                <input type='hidden' name='assignment_id' value='{$assignmentId}'>
                                                <button type='submit' name='send_faculty_invitation' class='action-btn' style='background:#0d6efd;'>Send Invitation Letter" . ($invitationSentCount > 0 ? " ({$invitationSentCount})" : "") . "</button>
                                           </form>"
                                        : "<button type='button' class='action-btn' style='background:#6c757d; margin-right:8px; cursor:not-allowed;' title='Add this faculty email in Manage Faculty' disabled>No Email</button>";
                                    echo "<tr>
                                        <td>{$faculty['full_name']}</td>
                                        <td>{$faculty['department']}</td>
                                        <td>{$faculty['role']}</td>
                                        <td>{$viewAccessBadge}</td>
                                        <td>" . htmlspecialchars((string) ($faculty['assigned_date'] ?? '-')) . "</td>
                                        <td>
                                            {$toggleViewButtonHtml}
                                            {$liveTimerHtml}
                                            {$sendLoginButtonHtml}
                                            {$sendButtonHtml}
                                            <form method='POST' action='' style='display:inline-block;'>
                                                <input type='hidden' name='ef_id' value='{$assignmentId}'>
                                                <button type='submit' name='remove_faculty' class='action-btn delete-btn' onclick='return confirm(\"Remove this faculty?\")'>Remove</button>
                                            </form>
                                        </td>
                                    </tr>";
                                }
                            } else {
                                echo "<tr><td colspan='6' style='text-align: center;'>No faculty assigned</td></tr>";
                            }
                            $faculty_stmt->close();
                            ?>
                        </tbody>
                    </table>
                </div>

                <div class="form-container">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 15px; flex-wrap: wrap; margin-bottom: 15px;">
                        <h3 style="margin: 0;">Registered Students (<?php echo count($eventRegistrations); ?>)</h3>
                        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                            <a href="event-detail.php?id=<?php echo $event_id; ?>&export=excel" class="btn" style="width: auto; display: inline-block; text-decoration: none;">
                                Download All
                            </a>
                            <a href="#" id="downloadFilteredBtn" class="btn" style="width: auto; display: inline-block; text-decoration: none; background: #28a745;">
                                Download Filtered
                            </a>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 15px;">
                        <label for="studentSearch">Search Students</label>
                        <input type="text" id="studentSearch" placeholder="Search by name, email, student ID, phone, or team..." onkeyup="filterStudentTable()">
                    </div>

                    <?php if (!empty($eventRegistrations)): ?>
                        <table id="studentRegistrationTable">
                            <thead>
                                <tr>
                                    <th>Student ID</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Department</th>
                                    <th>Phone</th>
                                    <?php if ($event['event_type'] === 'team'): ?>
                                        <th>Team Name</th>
                                    <?php endif; ?>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($eventRegistrations as $registration): ?>
                                    <tr>
                                        <td><code><?php echo htmlspecialchars($registration['student_id_unique']); ?></code></td>
                                        <td><?php echo htmlspecialchars($registration['full_name']); ?></td>
                                        <td><?php echo htmlspecialchars($registration['email']); ?></td>
                                        <td><?php echo htmlspecialchars($registration['department']); ?></td>
                                        <td><?php echo htmlspecialchars($registration['phone']); ?></td>
                                        <?php if ($event['event_type'] === 'team'): ?>
                                            <td><?php echo htmlspecialchars($registration['team_name'] !== '' ? $registration['team_name'] : '-'); ?></td>
                                        <?php endif; ?>
                                        <td><span class="badge badge-upcoming"><?php echo htmlspecialchars(ucfirst($registration['status'])); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p style="text-align: center; color: #999;">No student registrations found for this event.</p>
                    <?php endif; ?>
                </div>

                <div class="form-container">
                    <h3>Evaluation Summary</h3>
                    <p style="margin-bottom: 14px; color: #666;">Faculty-wise scores are shown separately, along with the grand total and current position.</p>

                    <?php if (empty($evaluationSummary['participants'])): ?>
                        <p style="text-align: center; color: #999;">No participants or team registrations found for this event.</p>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Position</th>
                                    <th><?php echo $event['event_type'] === 'team' ? 'Team' : 'Participant'; ?></th>
                                    <?php if ($event['event_type'] !== 'team'): ?>
                                        <th>Student ID</th>
                                    <?php endif; ?>
                                    <?php foreach ($evaluationSummary['faculty_names'] as $facultyName): ?>
                                        <th><?php echo htmlspecialchars($facultyName); ?></th>
                                    <?php endforeach; ?>
                                    <th>Grand Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($evaluationSummary['participants'] as $participant): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars((string) $participant['position']); ?></td>
                                        <td><?php echo htmlspecialchars((string) $participant['label']); ?></td>
                                        <?php if ($event['event_type'] !== 'team'): ?>
                                            <td><?php echo htmlspecialchars((string) ($participant['participant_code'] !== '' ? $participant['participant_code'] : '-')); ?></td>
                                        <?php endif; ?>
                                        <?php foreach ($evaluationSummary['faculty_names'] as $facultyName): ?>
                                            <td>
                                                <?php if (($participant['faculty_notes'][$facultyName] ?? '') === 'Absent'): ?>
                                                    <span style="color:#b91c1c; font-weight:600;">Absent</span>
                                                <?php else: ?>
                                                    <?php echo htmlspecialchars(number_format((float) ($participant['faculty_scores'][$facultyName] ?? 0), 2)); ?>
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                        <td><strong><?php echo htmlspecialchars(number_format((float) $participant['grand_total'], 2)); ?></strong></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>
    <script src="../assets/js/searchable-select.js"></script>
    <script>
        function toggleScoreConfigInputs() {
            const countInput = document.getElementById('evaluation_score_count');
            if (!countInput) {
                return;
            }

            const count = parseInt(countInput.value || '1', 10);
            document.querySelectorAll('.score-config-item').forEach(function (item) {
                const index = parseInt(item.getAttribute('data-score-index') || '0', 10);
                item.style.display = index <= count ? '' : 'none';
            });

            updateCalculatedMaxScore();
        }

        function updateCalculatedMaxScore() {
            const countInput = document.getElementById('evaluation_score_count');
            const totalInput = document.getElementById('evaluation_max_score');

            if (!countInput || !totalInput) {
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

        function filterStudentTable() {
            const input = document.getElementById('studentSearch');
            const filter = input.value.toLowerCase();
            const table = document.getElementById('studentRegistrationTable');

            if (!table) {
                return;
            }

            const rows = table.getElementsByTagName('tr');
            for (let i = 1; i < rows.length; i++) {
                const text = rows[i].textContent.toLowerCase();
                rows[i].style.display = text.includes(filter) ? '' : 'none';
            }
        }

        function updateFilteredDownloadLink() {
            const input = document.getElementById('studentSearch');
            const button = document.getElementById('downloadFilteredBtn');

            if (!button || !input) {
                return;
            }

            const params = new URLSearchParams({
                id: '<?php echo $event_id; ?>',
                export: 'filtered',
                search: input.value
            });

            button.href = 'event-detail.php?' + params.toString();
        }

        function updateFacultyAssignmentMeta() {
            const select = document.getElementById('faculty_id');
            const info = document.getElementById('facultyAssignmentInfo');
            const summary = document.getElementById('facultyAssignmentSummary');
            const button = document.getElementById('viewFacultyAssignmentsBtn');

            if (!select || !info || !summary || !button) {
                return;
            }

            const selectedOption = select.options[select.selectedIndex];
            if (!selectedOption || !selectedOption.value) {
                info.style.display = 'none';
                button.style.display = 'none';
                summary.textContent = '';
                return;
            }

            const count = parseInt(selectedOption.getAttribute('data-other-events-count') || '0', 10);
            const facultyName = selectedOption.text || 'Selected Faculty';

            info.style.display = 'block';

            if (count > 0) {
                summary.textContent = facultyName + ' is assigned in ' + count + ' event' + (count === 1 ? '' : 's') + '.';
                button.style.display = 'inline-block';
            } else {
                summary.textContent = facultyName + ' is not assigned to any event.';
                button.style.display = 'none';
            }
        }

        function openFacultyAssignmentsModal() {
            const select = document.getElementById('faculty_id');
            const modal = document.getElementById('facultyAssignmentsModal');
            const title = document.getElementById('facultyAssignmentsModalTitle');
            const body = document.getElementById('facultyAssignmentsModalBody');

            if (!select || !modal || !title || !body) {
                return;
            }

            const selectedOption = select.options[select.selectedIndex];
            if (!selectedOption || !selectedOption.value) {
                return;
            }

            let assignments = [];
            try {
                assignments = JSON.parse(selectedOption.getAttribute('data-other-events') || '[]');
            } catch (error) {
                assignments = [];
            }

            title.textContent = selectedOption.text + ' - Assigned Events';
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

        function closeFacultyAssignmentsModal() {
            const modal = document.getElementById('facultyAssignmentsModal');
            if (modal) {
                modal.style.display = 'none';
            }
        }

        function updateFacultyLiveCountdowns() {
            document.querySelectorAll('.faculty-live-countdown').forEach(function (node) {
                const runningEndTs = parseInt(node.getAttribute('data-end-ts') || '0', 10);
                const scoringEndTs = parseInt(node.getAttribute('data-edit-end-ts') || '0', 10);
                const nowTs = Math.floor(Date.now() / 1000);
                let label = 'Completed';

                if (runningEndTs > nowTs) {
                    const remaining = runningEndTs - nowTs;
                    const minutes = Math.floor(remaining / 60);
                    const seconds = remaining % 60;
                    label = 'Stopwatch: ' + minutes + 'm ' + String(seconds).padStart(2, '0') + 's';
                } else if (scoringEndTs > nowTs) {
                    const remaining = scoringEndTs - nowTs;
                    const minutes = Math.floor(remaining / 60);
                    const seconds = remaining % 60;
                    label = 'Score entry: ' + minutes + 'm ' + String(seconds).padStart(2, '0') + 's';
                }

                node.textContent = label;
            });
        }

        document.addEventListener('DOMContentLoaded', function () {
            let currentRefreshVersion = <?php echo json_encode(buildEventDetailRefreshVersion($conn, $event_id, $currentFestId)); ?>;

            function shouldDelayRefresh() {
                const active = document.activeElement;
                if (active && ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(active.tagName) !== -1) {
                    return true;
                }

                return document.querySelector('.modal[style*="display: flex"]') !== null;
            }

            function checkForEventUpdates() {
                fetch('event-detail.php?id=<?php echo (int) $event_id; ?>&poll=version', {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    cache: 'no-store'
                })
                    .then(function (response) {
                        return response.ok ? response.json() : null;
                    })
                    .then(function (payload) {
                        if (!payload || !payload.success || !payload.version) {
                            return;
                        }

                        if (payload.version === currentRefreshVersion) {
                            return;
                        }

                        if (shouldDelayRefresh()) {
                            return;
                        }

                        currentRefreshVersion = payload.version;
                        window.location.reload();
                    })
                    .catch(function () {
                        // Keep the page stable if a background refresh check fails.
                    });
            }

            const scoreCountInput = document.getElementById('evaluation_score_count');
            if (scoreCountInput) {
                scoreCountInput.addEventListener('input', toggleScoreConfigInputs);
                scoreCountInput.addEventListener('change', toggleScoreConfigInputs);
            }
            document.querySelectorAll('input[id^="evaluation_score_max_"]').forEach(function (input) {
                input.addEventListener('input', updateCalculatedMaxScore);
                input.addEventListener('change', updateCalculatedMaxScore);
                input.addEventListener('wheel', function () {
                    input.blur();
                });
            });
            toggleScoreConfigInputs();

            const input = document.getElementById('studentSearch');
            if (input) {
                input.addEventListener('input', updateFilteredDownloadLink);
            }
            updateFilteredDownloadLink();
            updateFacultyAssignmentMeta();
            updateFacultyLiveCountdowns();
            window.setInterval(updateFacultyLiveCountdowns, 1000);

            const facultySelect = document.getElementById('faculty_id');
            if (facultySelect) {
                facultySelect.addEventListener('change', updateFacultyAssignmentMeta);
            }

            const viewAssignmentsButton = document.getElementById('viewFacultyAssignmentsBtn');
            if (viewAssignmentsButton) {
                viewAssignmentsButton.addEventListener('click', openFacultyAssignmentsModal);
            }

            const closeAssignmentsButton = document.getElementById('closeFacultyAssignmentsModal');
            if (closeAssignmentsButton) {
                closeAssignmentsButton.addEventListener('click', closeFacultyAssignmentsModal);
            }

            const assignmentsModal = document.getElementById('facultyAssignmentsModal');
            if (assignmentsModal) {
                assignmentsModal.addEventListener('click', function (event) {
                    if (event.target === assignmentsModal) {
                        closeFacultyAssignmentsModal();
                    }
                });
            }

            window.setInterval(checkForEventUpdates, 15000);
        });
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
