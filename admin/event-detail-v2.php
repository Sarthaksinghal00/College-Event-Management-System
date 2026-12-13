<?php
$eventId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$target = 'event-detail.php' . ($eventId > 0 ? '?id=' . $eventId : '');
header('Location: ' . $target);
exit();

require_once '../includes/config.php';
requireAdmin();

$event_id = intval($_GET['id'] ?? 0);

// Get event details
$query = "SELECT * FROM events WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $event_id);
$stmt->execute();
$event_result = $stmt->get_result();

if ($event_result->num_rows === 0) {
    header("Location: events-v2.php");
    exit();
}

$event = $event_result->fetch_assoc();
$stmt->close();

// Get registrations
$reg_query = "SELECT er.*, s.student_id_unique, s.full_name, s.email, s.department 
              FROM event_registrations er
              JOIN students s ON er.student_id = s.id
              WHERE er.event_id = ? 
              ORDER BY er.registration_date DESC";
$reg_stmt = $conn->prepare($reg_query);
$reg_stmt->bind_param("i", $event_id);
$reg_stmt->execute();
$registrations_result = $reg_stmt->get_result();
$reg_stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Details - <?php echo htmlspecialchars($event['event_name']); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="admin-panel-page">
    <header>
        <div class="navbar">
            <div class="brand">Event Management System</div>
            <div style="display: flex; gap: 20px; align-items: center;">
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
                <a href="events-v2.php" style="color: #667eea; text-decoration: none;">â† Back to Events</a>

                <div class="form-container" style="margin-top: 20px;">
                    <h3>Event Information</h3>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                        <div>
                            <strong>Event ID:</strong> <code><?php echo $event['event_id_unique']; ?></code><br>
                            <strong>Type:</strong> <?php echo $event['event_type'] == 'team' ? 'ðŸ‘¥ Team Event (Max ' . $event['team_size'] . ' members)' : 'ðŸ‘¤ Single Event'; ?><br>
                            <strong>Start Date:</strong> <?php echo $event['start_date']; ?><br>
                            <strong>Location:</strong> <?php echo htmlspecialchars($event['location']); ?><br>
                            <strong>Status:</strong> <span class="badge badge-<?php echo strtolower($event['status']); ?>"><?php echo $event['status']; ?></span>
                        </div>
                        <div>
                            <strong>Seat Capacity:</strong> <?php echo $event['seat_capacity']; ?><br>
                            <strong>Registered:</strong> <span style="color: #667eea; font-weight: bold;"><?php echo $event['registered_count']; ?></span><br>
                            <strong>Available Seats:</strong> <?php echo $event['seat_capacity'] - $event['registered_count']; ?><br>
                            <strong>Created By:</strong> <?php 
                                $creator_query = "SELECT full_name FROM users WHERE id = ?";
                                $creator_stmt = $conn->prepare($creator_query);
                                $creator_stmt->bind_param("i", $event['created_by']);
                                $creator_stmt->execute();
                                $creator_result = $creator_stmt->get_result();
                                $creator = $creator_result->fetch_assoc();
                                echo $creator['full_name'];
                                $creator_stmt->close();
                            ?>
                        </div>
                    </div>
                    <br>
                    <strong>Description:</strong>
                    <p><?php echo nl2br(htmlspecialchars($event['description'])); ?></p>
                </div>

                <div class="form-container">
                    <h3>Registrations (<?php echo $registrations_result->num_rows; ?> registered)</h3>
                    
                    <?php if ($registrations_result->num_rows > 0): ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Student ID</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Department</th>
                                    <?php if ($event['event_type'] == 'team'): ?>
                                        <th>Team Name</th>
                                    <?php endif; ?>
                                    <th>Registered Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $registrations_result->data_seek(0);
                                while ($reg = $registrations_result->fetch_assoc()) {
                                    $status_badge = 'badge-upcoming';
                                    if ($reg['status'] == 'confirmed') {
                                        $status_badge = 'badge-completed';
                                    }
                                    echo "<tr>
                                        <td><code>{$reg['student_id_unique']}</code></td>
                                        <td>{$reg['full_name']}</td>
                                        <td>{$reg['email']}</td>
                                        <td>{$reg['department']}</td>";
                                    if ($event['event_type'] == 'team') {
                                        echo "<td>{$reg['team_name']}</td>";
                                    }
                                    echo "<td>{$reg['registration_date']}</td>
                                        <td><span class='badge {$status_badge}'>{$reg['status']}</span></td>
                                    </tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p style="text-align: center; color: #999;">No registrations yet</p>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>
    <?php renderSiteFooter(); ?>
</body>
</html>
