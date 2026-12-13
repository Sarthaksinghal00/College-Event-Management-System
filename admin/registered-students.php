<?php
header('Location: event-registrations.php');
exit();

require_once '../includes/config.php';

// Check if admin is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../admin-access.php");
    exit();
}

// Get unique students who have registered for events
$query = "SELECT DISTINCT s.id, s.student_id_unique, s.full_name, s.email, s.phone, s.department, s.semester, 
                  COUNT(DISTINCT er.id) as total_registrations,
                  COUNT(DISTINCT er.event_id) as unique_events
          FROM students s
          INNER JOIN event_registrations er ON s.id = er.student_id
          WHERE er.status != 'cancelled'
          GROUP BY s.id
          ORDER BY s.department ASC, total_registrations DESC";

$result = mysqli_query($conn, $query);
$registered_students = mysqli_fetch_all($result, MYSQLI_ASSOC);
$total_registered = count($registered_students);

// Get total registrations
$total_query = "SELECT COUNT(*) as total_regs FROM event_registrations WHERE status != 'cancelled'";
$total_result = mysqli_query($conn, $total_query);
$totals = mysqli_fetch_assoc($total_result);

// Get unique events with registrations
$events_query = "SELECT COUNT(DISTINCT event_id) as unique_events FROM event_registrations WHERE status != 'cancelled'";
$events_result = mysqli_query($conn, $events_query);
$events = mysqli_fetch_assoc($events_result);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registered Students - Admin Panel</title>
    <link rel="stylesheet" href="../assets/css/searchable-select.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            background: white;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 30px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            color: #333;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .header h1 .icon {
            font-size: 2em;
        }

        .header p {
            color: #666;
            font-size: 0.95em;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

        .stat-card .number {
            font-size: 2.5em;
            font-weight: bold;
            color: #667eea;
            margin-bottom: 5px;
        }

        .stat-card .label {
            color: #666;
            font-size: 0.9em;
        }

        .filter-bar {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .filter-bar input, .filter-bar select {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 0.95em;
        }

        .filter-bar input {
            flex: 1;
            min-width: 200px;
        }

        .filter-bar button {
            padding: 8px 20px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        .table-container {
            background: white;
            border-radius: 10px;
            overflow-x: auto;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
        }

        td {
            padding: 12px 15px;
            border-bottom: 1px solid #eee;
        }

        tbody tr:hover {
            background: #f9f9f9;
        }

        .student-id {
            font-weight: bold;
            color: #667eea;
            font-family: 'Courier New', monospace;
        }

        .department-badge {
            display: inline-block;
            padding: 5px 12px;
            background: #e3f2fd;
            color: #1976d2;
            border-radius: 20px;
            font-size: 0.85em;
            font-weight: 500;
        }

        .semester-badge {
            display: inline-block;
            padding: 3px 10px;
            background: #f3e5f5;
            color: #7b1fa2;
            border-radius: 15px;
            font-size: 0.85em;
        }

        .count-badge {
            display: inline-block;
            padding: 5px 12px;
            background: #c8e6c9;
            color: #2e7d32;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9em;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .btn {
            padding: 6px 12px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.85em;
            text-decoration: none;
            display: inline-block;
        }

        .btn-view {
            background: #667eea;
            color: white;
        }

        .btn-back {
            background: #6c757d;
            color: white;
            padding: 10px 20px;
            display: inline-block;
            margin-bottom: 20px;
        }

        .btn:hover {
            opacity: 0.9;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            color: #666;
        }

        .empty-state .icon {
            font-size: 3em;
            margin-bottom: 10px;
            color: #ddd;
        }

        .breadcrumb {
            margin-bottom: 20px;
            padding: 10px;
            background: white;
            border-radius: 5px;
        }

        .breadcrumb a {
            color: #667eea;
            text-decoration: none;
            margin-right: 10px;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            table {
                font-size: 0.85em;
            }

            th, td {
                padding: 8px 10px;
            }

            .action-buttons {
                flex-direction: column;
            }

            .filter-bar {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="breadcrumb">
            ðŸ‘¨â€ðŸ’¼ <a href="../admin-access.php">Admin Dashboard</a> / Registered Students
        </div>

        <div class="header">
            <h1>
                <span class="icon">âœ…</span>
                Registered Students
            </h1>
            <p>View all unique students who have registered for events</p>
        </div>

        <div class="stats">
            <div class="stat-card">
                <div class="number"><?php echo $total_registered; ?></div>
                <div class="label">Unique Students</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $totals['total_regs']; ?></div>
                <div class="label">Total Registrations</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $events['unique_events']; ?></div>
                <div class="label">Events With Registrations</div>
            </div>
        </div>

        <?php if ($total_registered > 0): ?>
            <div class="filter-bar">
                <input type="text" id="searchInput" placeholder="Search by name, email, or ID..." onkeyup="filterTable()">
                <select id="departmentFilter" onchange="filterTable()" data-searchable data-search-placeholder="Search departments...">
                    <option value="">All Departments</option>
                    <option value="Computer Science">Computer Science</option>
                    <option value="Electronics">Electronics</option>
                    <option value="Mechanical">Mechanical</option>
                    <option value="Civil">Civil</option>
                    <option value="Biotechnology">Biotechnology</option>
                </select>
                <button onclick="window.print()">ðŸ–¨ï¸ Print</button>
            </div>

            <div class="table-container">
                <table id="registeredTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Student ID</th>
                            <th>Name</th>
                            <th>Department</th>
                            <th>Semester</th>
                            <th>Email</th>
                            <th>Total Events</th>
                            <th>Registrations</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $counter = 1; foreach ($registered_students as $student): ?>
                            <tr>
                                <td><?php echo $counter++; ?></td>
                                <td><span class="student-id"><?php echo htmlspecialchars($student['student_id_unique']); ?></span></td>
                                <td><strong><?php echo htmlspecialchars($student['full_name']); ?></strong></td>
                                <td><span class="department-badge"><?php echo htmlspecialchars($student['department']); ?></span></td>
                                <td><span class="semester-badge">Sem <?php echo $student['semester']; ?></span></td>
                                <td><a href="mailto:<?php echo htmlspecialchars($student['email']); ?>" style="color: #667eea;"><?php echo htmlspecialchars($student['email']); ?></a></td>
                                <td><span class="count-badge">ðŸ“Œ <?php echo $student['unique_events']; ?> Events</span></td>
                                <td><span class="count-badge">âœ“ <?php echo $student['total_registrations']; ?> Regs</span></td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn btn-view" onclick="viewDetails(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['student_id_unique']); ?>')">Details</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="table-container">
                <div class="empty-state">
                    <div class="icon">ðŸ“‹</div>
                    <p>No student registrations found. Create events and register students first.</p>
                    <p style="margin-top: 10px; font-size: 0.9em; color: #999;">
                        Go to <strong>Event List v2</strong> to create events, then students can register.
                    </p>
                </div>
            </div>
        <?php endif; ?>

        <a href="../admin-access.php" class="btn-back" style="margin-top: 30px;">â† Back to Dashboard</a>
    </div>

    <script src="../assets/js/searchable-select.js"></script>
    <script>
        function filterTable() {
            const searchInput = document.getElementById('searchInput');
            const departmentFilter = document.getElementById('departmentFilter');
            const filter = searchInput.value.toLowerCase();
            const deptFilter = departmentFilter.value;
            const table = document.getElementById('registeredTable');
            const rows = table.getElementsByTagName('tr');

            for (let i = 1; i < rows.length; i++) {
                const name = rows[i].getElementsByTagName('td')[2].textContent.toLowerCase();
                const email = rows[i].getElementsByTagName('td')[5].textContent.toLowerCase();
                const studentId = rows[i].getElementsByTagName('td')[1].textContent.toLowerCase();
                const department = rows[i].getElementsByTagName('td')[3].textContent;

                const matchesSearch = name.includes(filter) || email.includes(filter) || studentId.includes(filter);
                const matchesDept = deptFilter === '' || department.includes(deptFilter);

                if (matchesSearch && matchesDept) {
                    rows[i].style.display = '';
                } else {
                    rows[i].style.display = 'none';
                }
            }
        }

        function viewDetails(id, studentId) {
            alert('View registration details for student: ' + studentId);
            // Can redirect to detailed view page
        }
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
