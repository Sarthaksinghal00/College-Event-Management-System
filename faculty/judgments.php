<?php
require_once '../includes/config.php';
require_once '../includes/judgment_helpers.php';
requireFaculty();

$faculty_id = $_SESSION['user_id'];
syncExpiredJudgments($conn);

function facultyJudgmentsRefreshVersion(mysqli $conn, int $facultyId): string
{
    $versionData = [
        'faculty_id' => $facultyId,
        'judgments' => [],
    ];

    $stmt = $conn->prepare(
        "SELECT j.id, j.event_id, j.participant_name, j.participant_code, j.team_name, j.score, j.max_score, j.status, j.created_at,
                e.event_name, e.status AS event_status
         FROM judgments j
         LEFT JOIN events e ON j.event_id = e.id
         WHERE j.faculty_id = ?
         ORDER BY j.id DESC"
    );
    if ($stmt) {
        $stmt->bind_param("i", $facultyId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $versionData['judgments'][] = $row;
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
        'version' => facultyJudgmentsRefreshVersion($conn, $faculty_id),
    ]);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Judgments - Event Management System</title>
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
                    <li><a href="events.php">Event List</a></li>
                    <li><a href="judgments.php" class="active">Judgment List</a></li>
                    <li><a href="contact.php">Contact Us</a></li>
                </ul>
            </aside>

            <main class="main-content">
                <h2>My Judgments/Evaluations</h2>

                <div class="table-mobile-wrap faculty-events-mobile-wrap">
                <table class="responsive-stack-table faculty-events-table">
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Participant</th>
                            <th>Score</th>
                            <th>Status</th>
                            <th>Created Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $query = "SELECT j.*, e.* FROM judgments j
                                LEFT JOIN events e ON j.event_id = e.id
                                WHERE j.faculty_id = ?
                                ORDER BY j.created_at DESC";
                        $stmt = $conn->prepare($query);
                        $stmt->bind_param("i", $faculty_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        
                        if ($result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                                $score_display = ($row['score'] ?? 0) . '/' . ($row['max_score'] ?? 100);
                                $scoreParts = judgmentScoreParts($row, $row);
                                $scoreLabels = [];
                                foreach ($scoreParts as $part) {
                                    $scoreLabels[] = $part['label'] . ': ' . $part['value'];
                                }
                                $eventName = htmlspecialchars((string) ($row['event_name'] ?? ''));
                                $participantName = htmlspecialchars((string) ($row['participant_name'] ?? ''));
                                $scoreDisplayEscaped = htmlspecialchars((string) $score_display);
                                $statusClass = htmlspecialchars(judgmentStatusClass($row));
                                $statusLabel = htmlspecialchars(judgmentStatusLabel($row));
                                $createdAt = htmlspecialchars((string) ($row['created_at'] ?? ''));
                                $breakdown = htmlspecialchars(implode(', ', $scoreLabels));
                                $eventId = (int) ($row['event_id'] ?? 0);
                                echo "<tr>
                                    <td data-label='Event'>{$eventName}</td>
                                    <td data-label='Participant'>{$participantName}</td>
                                    <td data-label='Score'>{$scoreDisplayEscaped}<br><small>{$breakdown}</small></td>
                                    <td data-label='Status'><span class='badge {$statusClass}'>{$statusLabel}</span></td>
                                    <td data-label='Created Date'>{$createdAt}</td>
                                    <td data-label='Actions'>
                                        <a href='event-detail.php?id={$eventId}' class='action-btn view-btn'>View Event</a>
                                    </td>
                                </tr>";
                            }
                        } else {
                            echo "<tr><td colspan='6' style='text-align: center;'>No judgments added yet</td></tr>";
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
            let currentRefreshVersion = <?php echo json_encode(facultyJudgmentsRefreshVersion($conn, $faculty_id)); ?>;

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

            function checkForFacultyJudgmentUpdates() {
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

            window.setInterval(checkForFacultyJudgmentUpdates, refreshMs);

            pingFacultySession();
            window.setInterval(pingFacultySession, 5000);
        }());
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
