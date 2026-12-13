<?php
require_once '../includes/config.php';
require_once '../includes/student_api.php';
require_once '../includes/team_api.php';
require_once '../includes/fest_context.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../admin-access.php");
    exit();
}

function mergeUniqueStudentsByPhone(array $students): array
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

$students = mergeUniqueStudentsByPhone(array_merge(getStudentApiStudents(), getTeamApiStudents()));

usort($students, static function (array $a, array $b): int {
    return [$a['department'], $a['full_name']] <=> [$b['department'], $b['full_name']];
});

$total_students = count($students);
$active_students = 0;
$departments = [];

foreach ($students as $student) {
    if (!empty($student['is_active'])) {
        $active_students++;
    }

    if (!empty($student['department'])) {
        $departments[$student['department']] = true;
    }
}

$departmentNames = array_keys($departments);
sort($departmentNames);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Students List - Admin Panel</title>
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
            max-width: 1400px;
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

        .filter-bar input,
        .filter-bar select {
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
            background: #667eea;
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

        .status-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85em;
            font-weight: 500;
        }

        .status-badge.active {
            background: #d4edda;
            color: #155724;
        }

        .status-badge.inactive {
            background: #f8d7da;
            color: #721c24;
        }

        .btn-back {
            background: #6c757d;
            color: white;
            padding: 10px 20px;
            display: inline-block;
            margin-bottom: 20px;
            text-decoration: none;
            border-radius: 5px;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            color: #666;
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

            th,
            td {
                padding: 8px 10px;
            }

            .filter-bar {
                flex-direction: column;
            }

            .filter-bar input {
                min-width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="breadcrumb">
            <a href="../admin-access.php">Admin Dashboard</a> / Students List
        </div>

        <div class="header">
            <h1>All Students</h1>
            <p style="display:inline-block;margin:0 0 10px;padding:7px 12px;border-radius:999px;background:#eef2ff;color:#4f46e5;font-weight:700;">
                Current Fest: <?php echo htmlspecialchars(festLabel(currentEventFest($conn))); ?>
            </p>
            <p>Student API and Team API data merged together with duplicate phone numbers removed.</p>
        </div>

        <div class="stats">
            <div class="stat-card">
                <div class="number"><?php echo $total_students; ?></div>
                <div class="label">Total Students</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $active_students; ?></div>
                <div class="label">Active Students</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo count($departmentNames); ?></div>
                <div class="label">Departments</div>
            </div>
        </div>

        <?php if ($total_students > 0): ?>
            <div class="filter-bar">
                <input type="text" id="searchInput" placeholder="Search by name, email, phone, or roll no..." onkeyup="filterTable()">
                <select id="departmentFilter" onchange="filterTable()" data-searchable data-search-placeholder="Search departments...">
                    <option value="">All Departments</option>
                    <?php foreach ($departmentNames as $department): ?>
                        <option value="<?php echo htmlspecialchars($department); ?>"><?php echo htmlspecialchars($department); ?></option>
                    <?php endforeach; ?>
                </select>
                <button onclick="window.print()">Print</button>
            </div>

            <div class="table-container">
                <table id="studentTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Student ID</th>
                            <th>Name</th>
                            <th>Department</th>
                            <th>Semester</th>
                            <th>Roll No</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Event</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $counter = 1; foreach ($students as $student): ?>
                            <tr>
                                <td><?php echo $counter++; ?></td>
                                <td><span class="student-id"><?php echo htmlspecialchars($student['student_id_unique']); ?></span></td>
                                <td><strong><?php echo htmlspecialchars($student['full_name']); ?></strong></td>
                                <td><span class="department-badge"><?php echo htmlspecialchars($student['department']); ?></span></td>
                                <td><span class="semester-badge"><?php echo $student['semester'] !== '' ? 'Sem ' . htmlspecialchars($student['semester']) : 'N/A'; ?></span></td>
                                <td><?php echo htmlspecialchars($student['roll_number']); ?></td>
                                <td><a href="mailto:<?php echo htmlspecialchars($student['email']); ?>" style="color: #667eea;"><?php echo htmlspecialchars($student['email']); ?></a></td>
                                <td><?php echo htmlspecialchars($student['phone']); ?></td>
                                <td><?php echo htmlspecialchars($student['event_name']); ?></td>
                                <td>
                                    <span class="status-badge <?php echo !empty($student['is_active']) ? 'active' : 'inactive'; ?>">
                                        <?php echo !empty($student['is_active']) ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="table-container">
                <div class="empty-state">
                    <p>No students were returned by the Student API or Team API.</p>
                </div>
            </div>
        <?php endif; ?>

        <a href="../admin-access.php" class="btn-back" style="margin-top: 30px;">Back to Dashboard</a>
    </div>

    <script src="../assets/js/searchable-select.js"></script>
    <script>
        function filterTable() {
            const searchInput = document.getElementById('searchInput');
            const departmentFilter = document.getElementById('departmentFilter');
            const filter = searchInput.value.toLowerCase();
            const deptFilter = departmentFilter.value;
            const table = document.getElementById('studentTable');
            const rows = table.getElementsByTagName('tr');

            for (let i = 1; i < rows.length; i++) {
                const rowText = rows[i].textContent.toLowerCase();
                const department = rows[i].getElementsByTagName('td')[3].textContent;
                const matchesSearch = rowText.includes(filter);
                const matchesDept = deptFilter === '' || department.includes(deptFilter);

                rows[i].style.display = matchesSearch && matchesDept ? '' : 'none';
            }
        }
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
