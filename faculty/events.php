<?php
require_once '../includes/config.php';
require_once '../includes/judgment_helpers.php';
requireFaculty();

$faculty_id = $_SESSION['user_id'];
$message = trim((string) ($_GET['message'] ?? ''));

function facultyEventsRefreshVersion(mysqli $conn, int $facultyId): string
{
    $versionData = [
        'faculty_id' => $facultyId,
        'events' => [],
    ];

    $stmt = $conn->prepare(
        "SELECT ef.id, ef.event_id, ef.role, ef.is_view_allowed, ef.assigned_date,
                e.event_name, e.event_type, e.start_date, e.location, e.status, e.evaluation_max_score, e.evaluation_duration_seconds
         FROM event_faculty ef
         LEFT JOIN events e ON ef.event_id = e.id
         WHERE ef.faculty_id = ?
         ORDER BY ef.id ASC"
    );
    if ($stmt) {
        $stmt->bind_param("i", $facultyId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $versionData['events'][] = $row;
            }
        }
        $stmt->close();
    }

    return sha1(json_encode($versionData));
}

if (isset($_GET['poll']) && $_GET['poll'] === 'version') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'version' => facultyEventsRefreshVersion($conn, $faculty_id),
    ]);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Events - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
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
                <h2>My Assigned Events</h2>

                <?php if ($message !== ''): ?>
                    <div class="alert alert-error" style="margin-bottom: 15px;"><?php echo htmlspecialchars($message); ?></div>
                <?php endif; ?>

                <div class="table-mobile-wrap faculty-events-mobile-wrap">
                <table class="responsive-stack-table faculty-events-table">
                    <thead>
                        <tr>
                            <th>Event Name</th>
                            <th>Type</th>
                            <th>Start Date</th>
                            <th>Location</th>
                            <th>My Role</th>
                            <th>Max Score</th>
                            <th>Timer</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $query = "SELECT ef.role, ef.id as ef_id, ef.is_view_allowed, e.* FROM event_faculty ef 
                                LEFT JOIN events e ON ef.event_id = e.id 
                                WHERE ef.faculty_id = ? 
                                ORDER BY e.start_date DESC";
                        $stmt = $conn->prepare($query);
                        $stmt->bind_param("i", $faculty_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        
                        if ($result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                                $status_class = 'badge-' . strtolower($row['status']);
                                $canViewEvent = (int) ($row['is_view_allowed'] ?? 0) === 1;
                                $actionHtml = $canViewEvent
                                    ? "<a href='event-detail.php?id={$row['id']}' class='action-btn view-btn'>View</a>"
                                    : "<button type='button' class='action-btn' style='background:#6c757d; cursor:not-allowed;' title='Admin approval required' disabled>Waiting for Admin</button>";
                                echo "<tr>
                                    <td data-label='Event Name'>{$row['event_name']}</td>
                                    <td data-label='Type'>" . htmlspecialchars(ucfirst((string) $row['event_type'])) . "</td>
                                    <td data-label='Start Date'>{$row['start_date']}</td>
                                    <td data-label='Location'>{$row['location']}</td>
                                    <td data-label='My Role'>{$row['role']}</td>
                                    <td data-label='Max Score'>" . htmlspecialchars((string) ($row['evaluation_max_score'] ?? '100')) . "</td>
                                    <td data-label='Timer'>" . htmlspecialchars((string) evaluationDurationMinutes($row)) . " min</td>
                                    <td data-label='Status'><span class='badge {$status_class}'>{$row['status']}</span></td>
                                    <td data-label='Actions'>
                                        {$actionHtml}
                                    </td>
                                </tr>";
                            }
                        } else {
                            echo "<tr><td colspan='9' style='text-align: center;'>No events assigned to you</td></tr>";
                        }
                        $stmt->close();
                        ?>
                    </tbody>
                </table>
                </div>
            </main>
        </div>
    </div>

    <script>
        (function () {
            const refreshMs = 5000;
            const pingUrl = '../includes/faculty_session_ping.php';
            let currentRefreshVersion = <?php echo json_encode(facultyEventsRefreshVersion($conn, $faculty_id)); ?>;

            function shouldPauseRefresh() {
                const active = document.activeElement;
                if (!active) {
                    return false;
                }

                return ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(active.tagName) !== -1;
            }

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

            function checkForFacultyEventUpdates() {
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

            window.setInterval(checkForFacultyEventUpdates, refreshMs);

            pingFacultySession();
            window.setInterval(pingFacultySession, 5000);
        }());
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
