<?php
require_once '../includes/config.php';
require_once '../includes/faculty_api.php';
require_once '../includes/hod_api.php';
require_once '../includes/student_api.php';
require_once '../includes/team_api.php';
require_once '../includes/fest_context.php';

requireAdmin();
syncFacultyUsersFromApi($conn);
$festMessage = handleFestContextPost($conn);
$currentFest = currentEventFest($conn);
$currentFestId = currentEventFestId($conn);
$availableFests = allEventFests($conn);

function getDashboardEventSummaries(mysqli $conn, int $festId): array
{
    if ($festId <= 0) {
        return [];
    }

    $eventRegistrations = [];

    foreach (getStudentApiStudents() as $student) {
        $eventName = trim((string) ($student['event_name'] ?? ''));
        if ($eventName === '') {
            continue;
        }

        $eventKey = strtoupper($eventName);
        $phone = preg_replace('/\D+/', '', (string) ($student['phone'] ?? ''));
        $fallback = strtolower(trim((string) ($student['email'] ?? ''))) . '|' . strtolower(trim((string) ($student['student_id_unique'] ?? '')));
        $registrationKey = $phone !== '' ? $phone : $fallback;
        $eventRegistrations[$eventKey][$registrationKey] = true;
    }

    foreach (getTeamApiStudents() as $student) {
        $eventName = trim((string) ($student['event_name'] ?? ''));
        if ($eventName === '') {
            continue;
        }

        $eventKey = strtoupper($eventName);
        $phone = preg_replace('/\D+/', '', (string) ($student['phone'] ?? ''));
        $fallback = strtolower(trim((string) ($student['email'] ?? ''))) . '|' . strtolower(trim((string) ($student['student_id_unique'] ?? '')));
        $registrationKey = $phone !== '' ? $phone : $fallback;
        $eventRegistrations[$eventKey][$registrationKey] = true;
    }

    if (tableExists($conn, 'registration_submissions')) {
        $result = $conn->query(
            "SELECT rs.event_name, rs.email, rs.mobile, rs.roll_number
             FROM registration_submissions rs
             INNER JOIN events e ON e.id = rs.event_id
             WHERE e.fest_id = " . (int) $festId . "
               AND rs.status <> 'cancelled'"
        );
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $eventName = trim((string) ($row['event_name'] ?? ''));
                if ($eventName === '') {
                    continue;
                }

                $eventKey = strtoupper($eventName);
                $phone = preg_replace('/\D+/', '', (string) ($row['mobile'] ?? ''));
                $fallback = strtolower(trim((string) ($row['email'] ?? ''))) . '|' . strtolower(trim((string) ($row['roll_number'] ?? '')));
                $registrationKey = $phone !== '' ? $phone : $fallback;
                $eventRegistrations[$eventKey][$registrationKey] = true;
            }
        }
    }

    $assignedFaculty = [];
    $facultyOrderParts = [];

    if (columnExists($conn, 'event_faculty', 'assigned_date')) {
        $facultyOrderParts[] = 'ef.assigned_date ASC';
    }

    if (columnExists($conn, 'event_faculty', 'id')) {
        $facultyOrderParts[] = 'ef.id ASC';
    }

    $facultyOrderSql = $facultyOrderParts !== [] ? ' ORDER BY ' . implode(', ', $facultyOrderParts) : '';
    $facultyQuery = "
        SELECT
            ef.event_id,
            ef.role,
            COALESCE(NULLIF(u.full_name, ''), u.username) AS faculty_name
        FROM event_faculty ef
        INNER JOIN events e ON e.id = ef.event_id AND e.fest_id = " . (int) $festId . "
        INNER JOIN users u ON u.id = ef.faculty_id" . $facultyOrderSql;
    $facultyResult = tableExists($conn, 'event_faculty') ? $conn->query($facultyQuery) : false;

    if ($facultyResult instanceof mysqli_result) {
        while ($row = $facultyResult->fetch_assoc()) {
            $label = trim((string) $row['faculty_name']);
            $role = trim((string) $row['role']);
            if ($role !== '') {
                $label .= ' (' . $role . ')';
            }
            $assignedFaculty[(int) $row['event_id']][] = $label;
        }
    }

    $events = [];
    $eventResult = $conn->query("
        SELECT id, event_id_unique, event_name, event_type, location, start_date, status
        FROM events
        WHERE fest_id = " . (int) $festId . "
        ORDER BY start_date ASC, id ASC
    ");

    if ($eventResult instanceof mysqli_result) {
        while ($row = $eventResult->fetch_assoc()) {
            $eventKey = strtoupper(trim((string) $row['event_name']));
            $events[] = [
                'id' => (int) $row['id'],
                'event_id_unique' => (string) $row['event_id_unique'],
                'event_name' => (string) $row['event_name'],
                'event_type' => (string) $row['event_type'],
                'location' => (string) $row['location'],
                'start_date' => (string) $row['start_date'],
                'status' => (string) $row['status'],
                'registered_count' => isset($eventRegistrations[$eventKey]) ? count($eventRegistrations[$eventKey]) : 0,
                'assigned_faculty' => $assignedFaculty[(int) $row['id']] ?? [],
            ];
        }
    }

    return $events;
}

function mergeUniqueDashboardStudents(array $students): array
{
    $unique = [];

    foreach ($students as $student) {
        $phone = preg_replace('/\D+/', '', (string) ($student['phone'] ?? ''));
        $fallback = strtolower(trim((string) ($student['email'] ?? ''))) . '|' . strtolower(trim((string) ($student['student_id_unique'] ?? '')));
        $key = $phone !== '' ? $phone : $fallback;

        if (!isset($unique[$key])) {
            $unique[$key] = $student;
            continue;
        }

        if (($unique[$key]['source'] ?? '') === 'team_api' && ($student['source'] ?? '') === 'student_api') {
            $unique[$key] = $student;
        }
    }

    return array_values($unique);
}

function getUniqueRegisteredStudentCount(): int
{
    $registeredStudents = mergeUniqueDashboardStudents(array_merge(getStudentApiStudents(), getTeamApiStudents()));

    return count(array_filter($registeredStudents, static function (array $student): bool {
        return trim((string) ($student['event_name'] ?? '')) !== '';
    }));
}

$dashboardStudents = mergeUniqueDashboardStudents(array_merge(getStudentApiStudents(), getTeamApiStudents()));
$dashboardStudentCount = count($dashboardStudents);
$dashboardEvents = getDashboardEventSummaries($conn, $currentFestId);
$dashboardRegisteredStudentCount = array_sum(array_map(static fn (array $event): int => (int) $event['registered_count'], $dashboardEvents));
$dashboardFacultyCount = 0;
if ($currentFestId > 0 && tableExists($conn, 'event_faculty')) {
    $facultyCountResult = $conn->query(
        "SELECT COUNT(DISTINCT ef.faculty_id) AS total
         FROM event_faculty ef
         INNER JOIN events e ON e.id = ef.event_id
         WHERE e.fest_id = " . (int) $currentFestId
    );
    $facultyCountRow = $facultyCountResult instanceof mysqli_result ? $facultyCountResult->fetch_assoc() : null;
    $dashboardFacultyCount = (int) ($facultyCountRow['total'] ?? 0);
}
$facultyEmailCount = 0;
$facultyLoginEmailCount = 0;
$facultyInvitationEmailCount = 0;

if (tableExists($conn, 'faculty_email_logs')) {
    $result = $conn->query(
        "SELECT fel.email_type, COUNT(*) AS total_sent
         FROM faculty_email_logs fel
         INNER JOIN events e ON e.id = fel.event_id
         WHERE e.fest_id = " . (int) $currentFestId . "
         GROUP BY fel.email_type"
    );
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $count = (int) ($row['total_sent'] ?? 0);
            $facultyEmailCount += $count;

            if (($row['email_type'] ?? '') === 'login_details') {
                $facultyLoginEmailCount = $count;
            }

            if (($row['email_type'] ?? '') === 'invitation') {
                $facultyInvitationEmailCount = $count;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .quick-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 24px;
        }

        .quick-actions a {
            display: inline-block;
            padding: 10px 20px;
            text-decoration: none;
            width: auto;
            border-radius: 5px;
        }

        .event-overview {
            margin-top: 20px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 8px 24px rgba(102, 126, 234, 0.12);
            overflow-x: auto;
        }

        .event-overview table {
            width: 100%;
            border-collapse: collapse;
        }

        .event-overview th,
        .event-overview td {
            padding: 14px 16px;
            border-bottom: 1px solid #edf1fb;
            text-align: left;
            vertical-align: top;
        }

        .event-overview th {
            background: #667eea;
            color: #fff;
            white-space: nowrap;
        }

        .event-overview tbody tr:hover {
            background: #f8faff;
        }

        .event-type-tag,
        .event-status-tag {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
        }

        .event-type-tag.single {
            background: #efe7ff;
            color: #6c3ec1;
        }

        .event-type-tag.team {
            background: #e7f8ed;
            color: #1f7a42;
        }

        .event-status-tag {
            background: #edf2ff;
            color: #405089;
        }

        .faculty-chip-list {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .faculty-chip {
            display: inline-block;
            padding: 6px 10px;
            background: #f1f4fb;
            border-radius: 999px;
            color: #42506b;
            font-size: 12px;
        }

        .fest-panel {
            background: #f8faff;
            border: 1px solid #dce5ff;
            border-radius: 12px;
            padding: 18px;
            margin: 18px 0 24px;
        }

        .fest-panel form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            align-items: end;
            margin-top: 12px;
        }

        .fest-panel input,
        .fest-panel select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #d7dcf3;
            border-radius: 8px;
        }

        .fest-current {
            display: inline-flex;
            background: #eef2ff;
            color: #4f46e5;
            border-radius: 999px;
            padding: 7px 12px;
            font-weight: 700;
            margin-top: 8px;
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
            <?php $adminSidebarActive = 'dashboard'; require __DIR__ . '/partials/admin-sidebar.php'; ?>

            <main class="main-content">
                <h2><?php echo htmlspecialchars($currentFest ? festLabel($currentFest) . ' Dashboard' : 'Admin Dashboard'); ?></h2>

                <?php if ($festMessage !== ''): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($festMessage); ?></div>
                <?php endif; ?>

                <div class="fest-panel">
                    <h3 style="margin:0;">College Fest</h3>
                    <?php if ($currentFest): ?>
                        <div class="fest-current"><?php echo htmlspecialchars(festLabel($currentFest)); ?></div>
                    <?php else: ?>
                        <p style="color:#64748b; margin-top:8px;">Select an old fest to open its data, or create a new fest to start fresh.</p>
                    <?php endif; ?>

                    <?php if (!empty($availableFests)): ?>
                        <form method="POST">
                            <input type="hidden" name="select_fest_context" value="1">
                            <div>
                                <label for="fest_id">Open Existing Fest</label>
                                <select id="fest_id" name="fest_id" required>
                                    <?php foreach ($availableFests as $festOption): ?>
                                        <option value="<?php echo (int) $festOption['id']; ?>" <?php echo $currentFestId === (int) $festOption['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars(festLabel($festOption)); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn" style="width:auto;">Open Fest</button>
                        </form>
                    <?php endif; ?>

                    <form method="POST">
                        <input type="hidden" name="create_fest_context" value="1">
                        <div>
                            <label for="fest_name">College Fest Name</label>
                            <input type="text" id="fest_name" name="fest_name" placeholder="Techvyom" required>
                        </div>
                        <div>
                            <label for="fest_year">Year</label>
                            <input type="text" id="fest_year" name="fest_year" value="<?php echo date('Y'); ?>" required>
                        </div>
                        <button type="submit" class="btn" style="width:auto;">Create New Fest</button>
                    </form>
                </div>

                <?php if (!$currentFest): ?>
                    <div class="empty-box" style="background:#fff; padding:32px; border-radius:12px; color:#64748b;">
                        Please select or create a college fest to load the dashboard.
                    </div>
                <?php else: ?>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-top: 30px;">
                    <div class="card event-card">
                        <h4>Total Events</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php
                            $result = $conn->query("SELECT COUNT(*) as count FROM events WHERE fest_id = " . (int) $currentFestId);
                            $row = $result->fetch_assoc();
                            echo $row['count'];
                            ?>
                        </p>
                    </div>

                    <div class="card event-card">
                        <h4>Total Faculty</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php echo $dashboardFacultyCount; ?>
                        </p>
                    </div>

                    <div class="card event-card">
                        <h4>Total Students</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php echo $dashboardStudentCount; ?>
                        </p>
                    </div>

                    <div class="card event-card">
                        <h4>Total Registered Students</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php echo $dashboardRegisteredStudentCount; ?>
                        </p>
                    </div>

                    <div class="card event-card">
                        <h4>Pending Messages</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php
                            $result = $conn->query("SELECT COUNT(*) as count FROM contact_messages WHERE is_read = false");
                            $row = $result->fetch_assoc();
                            echo $row['count'];
                            ?>
                        </p>
                    </div>

                    <div class="card event-card">
                        <h4>Upcoming Events</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php
                            $result = $conn->query("SELECT COUNT(*) as count FROM events WHERE fest_id = " . (int) $currentFestId . " AND status = 'upcoming' AND start_date >= CURDATE()");
                            $row = $result->fetch_assoc();
                            echo $row['count'];
                            ?>
                        </p>
                    </div>

                    <div class="card event-card">
                        <h4>Faculty Emails Sent</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php echo $facultyEmailCount; ?>
                        </p>
                        <small style="color:#64748b;">Login: <?php echo $facultyLoginEmailCount; ?> | Invitation: <?php echo $facultyInvitationEmailCount; ?></small>
                    </div>
                </div>

                <div style="margin-top: 40px;">
                    <h3 style="color: #333; margin-bottom: 20px;">Quick Actions</h3>
                    <div class="quick-actions">
                        <a href="events-v2.php?action=create" class="btn" style="background: #667eea; color: white;">
                            + Create Event
                        </a>
                        <a href="event-registrations.php" class="btn" style="background: #28a745; color: white;">
                            View Registrations
                        </a>
                        <a href="students-list.php" class="btn" style="background: #ffc107; color: #333;">
                            All Students
                        </a>
                        <a href="faculty.php" class="btn" style="background: #6f42c1; color: white;">
                            Manage Faculty
                        </a>
                        <a href="faculty-involvement.php" class="btn" style="background: #fd7e14; color: white;">
                            Faculty Involvement
                        </a>
                        <a href="evaluation-results.php" class="btn" style="background: #17a2b8; color: white;">
                            Evaluation Results
                        </a>
                        <a href="hod.php" class="btn" style="background: #e85d75; color: white;">
                            HOD List
                        </a>
                    </div>

                    <h3 style="color: #333; margin: 28px 0 16px;">Event Overview</h3>
                    <div class="event-overview">
                        <table>
                            <thead>
                                <tr>
                                    <th>Event Name</th>
                                    <th>Type</th>
                                    <th>Registered Students</th>
                                    <th>Assigned Faculty</th>
                                    <th>Location</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dashboardEvents as $event): ?>
                                    <?php $eventDetailUrl = appUrl('admin/event-detail.php') . '?id=' . (int) $event['id'] . '&code=' . urlencode((string) $event['event_id_unique']) . '&name=' . urlencode((string) $event['event_name']); ?>
                                    <tr>
                                        <td>
                                            <a href="<?php echo htmlspecialchars($eventDetailUrl); ?>" style="color: inherit; text-decoration: none;">
                                                <strong><?php echo htmlspecialchars($event['event_name']); ?></strong>
                                            </a><br>
                                            <small style="color: #6b7280;"><?php echo htmlspecialchars($event['event_id_unique']); ?></small>
                                        </td>
                                        <td>
                                            <span class="event-type-tag <?php echo htmlspecialchars($event['event_type']); ?>">
                                                <?php echo htmlspecialchars(ucfirst($event['event_type'])); ?>
                                            </span>
                                        </td>
                                        <td><?php echo (int) $event['registered_count']; ?></td>
                                        <td>
                                            <?php if (!empty($event['assigned_faculty'])): ?>
                                                <div class="faculty-chip-list">
                                                    <?php foreach ($event['assigned_faculty'] as $facultyLabel): ?>
                                                        <span class="faculty-chip"><?php echo htmlspecialchars($facultyLabel); ?></span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <span style="color: #9aa3b2;">No faculty assigned</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($event['location'] !== '' ? $event['location'] : '-'); ?></td>
                                        <td><?php echo htmlspecialchars($event['start_date'] !== '' ? $event['start_date'] : '-'); ?></td>
                                        <td>
                                            <span class="event-status-tag"><?php echo htmlspecialchars($event['status']); ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>
            </main>
        </div>
    </div>
    <?php renderSiteFooter(); ?>
</body>
</html>
