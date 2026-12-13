<?php
require_once '../includes/config.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: ../student-access.php");
    exit();
}

$student_id = $_SESSION['student_id'];

// Handle cancellation
if (isset($_GET['action']) && $_GET['action'] == 'cancel' && isset($_GET['reg_id'])) {
    $reg_id = intval($_GET['reg_id']);
    
    // Get registration details
    $get_query = "SELECT event_id FROM event_registrations WHERE id = ? AND student_id = ?";
    $get_stmt = $conn->prepare($get_query);
    $get_stmt->bind_param("ii", $reg_id, $student_id);
    $get_stmt->execute();
    $reg = $get_stmt->get_result()->fetch_assoc();
    $get_stmt->close();
    
    if ($reg) {
        // Delete registration
        $del_query = "DELETE FROM event_registrations WHERE id = ?";
        $del_stmt = $conn->prepare($del_query);
        $del_stmt->bind_param("i", $reg_id);
        
        if ($del_stmt->execute()) {
            // Update registered count
            $update_query = "UPDATE events SET registered_count = registered_count - 1 WHERE id = ?";
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bind_param("i", $reg['event_id']);
            $update_stmt->execute();
            $update_stmt->close();
            
            header("Location: my-registrations.php?message=Registration cancelled");
            exit();
        }
        $del_stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Registrations - Event Registration System</title>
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
                    <li><a href="browse-events.php">Browse All Events</a></li>
                    <li><a href="my-registrations.php" class="active">My Registrations</a></li>
                </ul>
            </aside>

            <main class="main-content">
                <h2>ðŸ“ My Registrations</h2>

                <?php if (isset($_GET['message'])): ?>
                    <div class="alert alert-success">
                        <?php echo htmlspecialchars($_GET['message']); ?>
                    </div>
                <?php endif; ?>

                <table>
                    <thead>
                        <tr>
                            <th>Event ID</th>
                            <th>Event Name</th>
                            <th>Type</th>
                            <th>Date</th>
                            <th>Team Name</th>
                            <th>Status</th>
                            <th>Registered</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $query = "SELECT er.*, e.event_id_unique, e.event_name, e.event_type, e.start_date, e.status as event_status 
                                FROM event_registrations er
                                JOIN events e ON er.event_id = e.id
                                WHERE er.student_id = ?
                                ORDER BY er.registration_date DESC";
                        $stmt = $conn->prepare($query);
                        $stmt->bind_param("i", $student_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        
                        if ($result->num_rows > 0) {
                            while ($reg = $result->fetch_assoc()) {
                                $event_type = $reg['event_type'] == 'team' ? 'ðŸ‘¥ Team' : 'ðŸ‘¤ Individual';
                                echo "<tr>
                                    <td><code>{$reg['event_id_unique']}</code></td>
                                    <td><strong>{$reg['event_name']}</strong></td>
                                    <td>{$event_type}</td>
                                    <td>{$reg['start_date']}</td>
                                    <td>{$reg['team_name']}</td>
                                    <td><span class='badge badge-" . strtolower($reg['status']) . "'>{$reg['status']}</span></td>
                                    <td>{$reg['registration_date']}</td>
                                    <td>";
                                    
                                    if (strtotime($reg['start_date']) > time()) {
                                        echo "<a href='my-registrations.php?action=cancel&reg_id={$reg['id']}' 
                                               class='action-btn delete-btn' 
                                               onclick='return confirm(\"Cancel registration?\")'>Cancel</a>";
                                    } else {
                                        echo "<span style='color: #999;'>N/A</span>";
                                    }
                                    
                                    echo "</td>
                                </tr>";
                            }
                        } else {
                            echo "<tr><td colspan='8' style='text-align: center; padding: 30px;'>
                                <p style='color: #999; font-size: 1.1rem;'>You have no registrations yet.</p>
                                <a href='browse-events.php' style='color: #667eea; text-decoration: none;'>Browse events â†’</a>
                            </td></tr>";
                        }
                        $stmt->close();
                        ?>
                    </tbody>
                </table>
            </main>
        </div>
    </div>
    <?php renderSiteFooter(); ?>
</body>
</html>
