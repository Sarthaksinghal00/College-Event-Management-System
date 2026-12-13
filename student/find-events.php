<?php
require_once '../includes/config.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: ../student-access.php");
    exit();
}

$student_id = $_SESSION['student_id'];
$search_results = null;
$search_message = '';
$registration_message = '';

// Handle event search
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['search_event'])) {
    $event_id_search = trim($_POST['event_id_search'] ?? '');
    
    if (!empty($event_id_search)) {
        $query = "SELECT * FROM events WHERE event_id_unique = ? AND status IN ('upcoming', 'ongoing')";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $event_id_search);
        $stmt->execute();
        $search_results = $stmt->get_result();
        
        if ($search_results->num_rows === 0) {
            $search_message = 'Event not found or not available for registration. Please check the Event ID.';
        }
        $stmt->close();
    } else {
        $search_message = 'Please enter an Event ID';
    }
}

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
    <title>Find Event by ID - Event Registration System</title>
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
                    <li><a href="find-events.php" class="active">Find Events by ID</a></li>
                    <li><a href="browse-events.php">Browse All Events</a></li>
                    <li><a href="my-registrations.php">My Registrations</a></li>
                </ul>
            </aside>

            <main class="main-content">
                <h2>ðŸ” Find Event by ID</h2>

                <?php if (!empty($registration_message)): ?>
                    <div class="alert <?php echo strpos($registration_message, 'Successfully') !== false || strpos($registration_message, 'already') !== false ? 'alert-success' : 'alert-error'; ?>">
                        <?php echo htmlspecialchars($registration_message); ?>
                    </div>
                <?php endif; ?>

                <div class="form-container">
                    <h3>Search for Event</h3>
                    <form method="POST" action="">
                        <div class="form-row full">
                            <div class="form-group">
                                <label for="event_id_search">Enter Event ID (e.g., EVT-20260415-XXXXXX) *</label>
                                <input type="text" id="event_id_search" name="event_id_search" placeholder="EVT-YYYYMMDD-XXXXXX" required>
                                <small style="color: #999;">Found on the event poster or received from organizer</small>
                            </div>
                        </div>
                        <button type="submit" name="search_event" class="btn" style="width: auto;">Search Event</button>
                    </form>
                </div>

                <?php if (!empty($search_message)): ?>
                    <div class="alert alert-error" style="margin-top: 20px;">
                        <?php echo htmlspecialchars($search_message); ?>
                    </div>
                <?php endif; ?>

                <?php if ($search_results && $search_results->num_rows > 0): ?>
                    <div class="form-container" style="margin-top: 30px;">
                        <h3>Event Found! ðŸŽ¯</h3>
                        <?php
                        while ($event = $search_results->fetch_assoc()) {
                            $available_seats = $event['seat_capacity'] - $event['registered_count'];
                            $event_type = $event['event_type'] == 'team' ? 'ðŸ‘¥ Team Event' : 'ðŸ‘¤ Individual Event';
                            ?>
                            <div style="background: #f9f9f9; padding: 20px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #667eea;">
                                <h4><?php echo htmlspecialchars($event['event_name']); ?></h4>
                                
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin: 20px 0;">
                                    <div>
                                        <p><strong>Event ID:</strong> <code><?php echo $event['event_id_unique']; ?></code></p>
                                        <p><strong>Type:</strong> <?php echo $event_type; ?></p>
                                        <p><strong>Date:</strong> <?php echo $event['start_date']; ?></p>
                                        <p><strong>Time:</strong> <?php echo $event['start_time'] ?? 'Not specified'; ?></p>
                                    </div>
                                    <div>
                                        <p><strong>Location:</strong> <?php echo htmlspecialchars($event['location']); ?></p>
                                        <p><strong>Available Seats:</strong> <span style="color: #667eea; font-weight: bold;"><?php echo $available_seats; ?> / <?php echo $event['seat_capacity']; ?></span></p>
                                        <p><strong>Status:</strong> <span class="badge badge-<?php echo strtolower($event['status']); ?>"><?php echo $event['status']; ?></span></p>
                                    </div>
                                </div>

                                <p><strong>Description:</strong></p>
                                <p style="background: white; padding: 15px; border-radius: 5px;"><?php echo nl2br(htmlspecialchars($event['description'])); ?></p>

                                <?php if ($available_seats > 0): ?>
                                    <form method="POST" action="" style="margin-top: 20px;">
                                        <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                                        
                                        <?php if ($event['event_type'] == 'team'): ?>
                                            <div class="form-group" style="margin-bottom: 15px;">
                                                <label for="team_name">Team Name (Required for Team Events) *</label>
                                                <input type="text" id="team_name" name="team_name" placeholder="Enter your team name" required>
                                            </div>
                                        <?php else: ?>
                                            <input type="hidden" name="team_name" value="">
                                        <?php endif; ?>
                                        
                                        <button type="submit" name="register_event" class="btn" style="width: auto; display: inline-block; padding: 12px 25px;">
                                            âœ“ Register for this Event
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <div style="margin-top: 20px; padding: 15px; background: #f8d7da; color: #721c24; border-radius: 5px;">
                                        âŒ This event is full. No seats available.
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php } ?>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>
    <?php renderSiteFooter(); ?>
</body>
</html>
