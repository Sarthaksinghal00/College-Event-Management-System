<?php
require_once '../includes/config.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: ../student-access.php");
    exit();
}

$student_id = $_SESSION['student_id'];
$registration_message = '';

// Handle registration
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['register_event'])) {
    $event_id = intval($_POST['event_id']);
    $team_name = trim($_POST['team_name'] ?? '');
    
    // Get event details
    $event_query = "SELECT * FROM events WHERE id = ?";
    $event_stmt = $conn->prepare($event_query);
    $event_stmt->bind_param("i", $event_id);
    $event_stmt->execute();
    $event = $event_stmt->get_result()->fetch_assoc();
    $event_stmt->close();
    
    if (!$event) {
        $registration_message = 'Event not found!';
    } else if ($event['registered_count'] >= $event['seat_capacity']) {
        $registration_message = 'Sorry, this event is full!';
    } else {
        // Check if already registered
        $check_query = "SELECT id FROM event_registrations WHERE event_id = ? AND student_id = ?";
        $check_stmt = $conn->prepare($check_query);
        $check_stmt->bind_param("ii", $event_id, $student_id);
        $check_stmt->execute();
        
        if ($check_stmt->get_result()->num_rows === 0) {
            // Register student
            $reg_query = "INSERT INTO event_registrations (event_id, student_id, team_name, status) VALUES (?, ?, ?, 'registered')";
            $reg_stmt = $conn->prepare($reg_query);
            $reg_stmt->bind_param("iis", $event_id, $student_id, $team_name);
            
            if ($reg_stmt->execute()) {
                // Update registered count
                $update_query = "UPDATE events SET registered_count = registered_count + 1 WHERE id = ?";
                $update_stmt = $conn->prepare($update_query);
                $update_stmt->bind_param("i", $event_id);
                $update_stmt->execute();
                $update_stmt->close();
                
                $registration_message = 'Successfully registered for the event! ðŸŽ‰';
            } else {
                $registration_message = 'Error registering: ' . $conn->error;
            }
            $reg_stmt->close();
        } else {
            $registration_message = 'You are already registered for this event!';
        }
        $check_stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Browse All Events - Event Registration System</title>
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
                    <li><a href="dashboard.php">Dashboard</a></li>
                    <li><a href="find-events.php">Find Events by ID</a></li>
                    <li><a href="browse-events.php" class="active">Browse All Events</a></li>
                    <li><a href="my-registrations.php">My Registrations</a></li>
                </ul>
            </aside>

            <main class="main-content">
                <h2>ðŸ“‹ Browse All Events</h2>

                <?php if (!empty($registration_message)): ?>
                    <div class="alert <?php echo strpos($registration_message, 'Successfully') !== false || strpos($registration_message, 'already') !== false ? 'alert-success' : 'alert-error'; ?>">
                        <?php echo htmlspecialchars($registration_message); ?>
                    </div>
                <?php endif; ?>

                <table>
                    <thead>
                        <tr>
                            <th>Event ID</th>
                            <th>Event Name</th>
                            <th>Type</th>
                            <th>Date</th>
                            <th>Seats Available</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $query = "SELECT * FROM events WHERE status IN ('upcoming', 'ongoing') ORDER BY start_date ASC";
                        $result = $conn->query($query);
                        
                        if ($result->num_rows > 0) {
                            while ($event = $result->fetch_assoc()) {
                                $available_seats = $event['seat_capacity'] - $event['registered_count'];
                                $event_type = $event['event_type'] == 'team' ? 'ðŸ‘¥ Team (Max ' . $event['team_size'] . ')' : 'ðŸ‘¤ Individual';
                                
                                // Check if already registered
                                $check_query = "SELECT id FROM event_registrations WHERE event_id = ? AND student_id = ?";
                                $check_stmt = $conn->prepare($check_query);
                                $check_stmt->bind_param("ii", $event['id'], $student_id);
                                $check_stmt->execute();
                                $is_registered = $check_stmt->get_result()->num_rows > 0;
                                $check_stmt->close();
                                
                                echo "<tr>
                                    <td><code>{$event['event_id_unique']}</code></td>
                                    <td><strong>{$event['event_name']}</strong></td>
                                    <td>{$event_type}</td>
                                    <td>{$event['start_date']}</td>
                                    <td>";
                                    
                                if ($available_seats > 0) {
                                    echo "<span style='color: #4CAF50; font-weight: bold;'>{$available_seats}/{$event['seat_capacity']}</span>";
                                } else {
                                    echo "<span style='color: #ff6b6b; font-weight: bold;'>FULL</span>";
                                }
                                
                                echo "</td>
                                    <td><span class='badge badge-" . strtolower($event['status']) . "'>{$event['status']}</span></td>
                                    <td>";
                                    
                                if ($is_registered) {
                                    echo "<span style='color: #4CAF50;'>âœ“ Registered</span>";
                                } else if ($available_seats > 0) {
                                    echo "<form method='POST' action='' style='display: inline;'>
                                        <input type='hidden' name='event_id' value='{$event['id']}'>
                                        <input type='hidden' name='team_name' value=''>";
                                    if ($event['event_type'] == 'team') {
                                        echo "<button type='button' class='action-btn view-btn' onclick='registerTeam({$event['id']}, \"{$event['event_name']}\")'>Register</button>";
                                    } else {
                                        echo "<button type='submit' name='register_event' class='action-btn view-btn'>Register</button>";
                                    }
                                    echo "</form>";
                                } else {
                                    echo "<span style='color: #999;'>N/A</span>";
                                }
                                
                                echo "</td>
                                </tr>";
                            }
                        } else {
                            echo "<tr><td colspan='7' style='text-align: center;'>No events available</td></tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </main>
        </div>
    </div>

    <script>
        function registerTeam(eventId, eventName) {
            const teamName = prompt(`Enter team name for "${eventName}":`);
            if (teamName) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="event_id" value="${eventId}">
                    <input type="hidden" name="team_name" value="${teamName}">
                    <input type="hidden" name="register_event" value="1">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
