<?php
require_once '../includes/config.php';
requireFaculty();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Dashboard - Event Management System</title>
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
                    <li><a href="dashboard.php" class="active">Dashboard</a></li>
                    <li><a href="events.php">Event List</a></li>
                    <li><a href="judgments.php">Judgment List</a></li>
                    <li><a href="contact.php">Contact Us</a></li>
                </ul>
            </aside>

            <main class="main-content">
                <h2>Faculty Dashboard</h2>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-top: 30px;">
                    <div class="card event-card">
                        <h4>My Assigned Events</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php
                            $result = $conn->query("SELECT COUNT(DISTINCT event_id) as count FROM event_faculty WHERE faculty_id = {$_SESSION['user_id']}");
                            $row = $result->fetch_assoc();
                            echo $row['count'];
                            ?>
                        </p>
                    </div>

                    <div class="card event-card">
                        <h4>My Judgments</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php
                            $result = $conn->query("SELECT COUNT(*) as count FROM judgments WHERE faculty_id = {$_SESSION['user_id']}");
                            $row = $result->fetch_assoc();
                            echo $row['count'];
                            ?>
                        </p>
                    </div>

                    <div class="card event-card">
                        <h4>Ongoing Events</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php
                            $result = $conn->query("SELECT COUNT(DISTINCT ef.event_id) as count FROM event_faculty ef 
                                                    JOIN events e ON ef.event_id = e.id 
                                                    WHERE ef.faculty_id = {$_SESSION['user_id']} AND e.status = 'ongoing'");
                            $row = $result->fetch_assoc();
                            echo $row['count'];
                            ?>
                        </p>
                    </div>
                </div>

                <div style="margin-top: 40px;">
                    <h3 style="color: #333; margin-bottom: 20px;">Your Department</h3>
                    <p style="font-size: 1.1rem;"><?php echo htmlspecialchars($_SESSION['department'] ?: 'Not specified'); ?></p>
                </div>
            </main>
        </div>
    </div>

    <script>
        (function () {
            const pingUrl = '../includes/faculty_session_ping.php';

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

            pingFacultySession();
            window.setInterval(pingFacultySession, 5000);
        }());
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
