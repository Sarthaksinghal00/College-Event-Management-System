<?php
require_once '../includes/config.php';

// Check if student is logged in (from session)
if (!isset($_SESSION['student_id'])) {
    header("Location: ../student-access.php");
    exit();
}

$student_id = $_SESSION['student_id'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard - Event Registration System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <header>
        <div class="navbar">
            <div class="brand">Event Management System - Student Portal</div>
            <div style="display: flex; gap: 20px; align-items: center;">
                <span>Welcome, <?php echo htmlspecialchars($_SESSION['student_name']); ?></span>
                <a href="logout.php" class="logout-btn">Logout</a>
            </div>
        </div>
    </header>

    <div class="container">
        <div class="dashboard">
            <aside class="sidebar">
                <h3>Menu</h3>
                <ul>
                    <li><a href="dashboard.php" class="active">Dashboard</a></li>
                    <li><a href="find-events.php">Find Events by ID</a></li>
                    <li><a href="browse-events.php">Browse All Events</a></li>
                    <li><a href="my-registrations.php">My Registrations</a></li>
                </ul>
            </aside>

            <main class="main-content">
                <h2>Student Dashboard</h2>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-top: 30px;">
                    <div class="card event-card">
                        <h4>Available Events</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php
                            $result = $conn->query("SELECT COUNT(*) as count FROM events WHERE status IN ('upcoming', 'ongoing') AND registered_count < seat_capacity");
                            $row = $result->fetch_assoc();
                            echo $row['count'];
                            ?>
                        </p>
                    </div>

                    <div class="card event-card">
                        <h4>My Registrations</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php
                            $result = $conn->query("SELECT COUNT(*) as count FROM event_registrations WHERE student_id = $student_id");
                            $row = $result->fetch_assoc();
                            echo $row['count'];
                            ?>
                        </p>
                    </div>

                    <div class="card event-card">
                        <h4>Upcoming Events</h4>
                        <p style="font-size: 2rem; color: #667eea; font-weight: bold;">
                            <?php
                            $result = $conn->query("SELECT COUNT(*) as count FROM events WHERE status = 'upcoming' AND start_date >= CURDATE()");
                            $row = $result->fetch_assoc();
                            echo $row['count'];
                            ?>
                        </p>
                    </div>
                </div>

                <div style="margin-top: 40px;" class="form-container">
                    <h3>Quick Actions</h3>
                    <p style="margin-bottom: 20px;">Get started with registering for your college events!</p>
                    <a href="find-events.php" class="btn" style="display: inline-block; padding: 12px 25px; text-decoration: none; width: auto; margin-right: 10px;">
                        ðŸ” Search Event by ID
                    </a>
                    <a href="browse-events.php" class="btn" style="display: inline-block; padding: 12px 25px; text-decoration: none; width: auto;">
                        ðŸ“‹ Browse All Events
                    </a>
                </div>

                <div style="margin-top: 30px;" class="form-container" style="background: #f0f4ff;">
                    <h3>How to Register:</h3>
                    <ol style="line-height: 1.8;">
                        <li><strong>Search for Event:</strong> Use the Event ID (e.g., EVT-20260415-XXXXXX) to find specific events</li>
                        <li><strong>Browse Events:</strong> View all upcoming events and see available seats</li>
                        <li><strong>Register:</strong> Click the register button and fill in your details</li>
                        <li><strong>Confirmation:</strong> You'll receive confirmation of your registration</li>
                        <li><strong>Track:</strong> View all your registrations in "My Registrations" section</li>
                    </ol>
                </div>
            </main>
        </div>
    </div>
    <?php renderSiteFooter(); ?>
</body>
</html>
