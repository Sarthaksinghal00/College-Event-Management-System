<?php
require_once '../includes/config.php';
require_once '../includes/fest_context.php';

requireAdmin();

$currentFest = currentEventFest($conn);
$currentFestId = currentEventFestId($conn);
$involvementRows = [];
$result = $conn->query(
    "SELECT
        u.id,
        COALESCE(NULLIF(u.full_name, ''), u.username) AS faculty_name,
        COALESCE(NULLIF(u.department, ''), '-') AS department,
        COALESCE(NULLIF(u.phone, ''), '-') AS phone,
        COALESCE(NULLIF(u.email, ''), '-') AS email,
        COUNT(DISTINCT CASE WHEN e.id IS NOT NULL THEN ef.event_id END) AS total_events,
        SUM(CASE WHEN e.id IS NOT NULL AND LOWER(COALESCE(ef.role, '')) = 'coordinator' THEN 1 ELSE 0 END) AS coordinator_roles,
        SUM(CASE WHEN e.id IS NOT NULL AND LOWER(COALESCE(ef.role, '')) = 'judge' THEN 1 ELSE 0 END) AS judge_roles,
        GROUP_CONCAT(
            DISTINCT CASE WHEN e.id IS NOT NULL THEN CONCAT(e.event_name, ' (', COALESCE(ef.role, 'member'), ')') END
            ORDER BY e.start_date ASC, e.id ASC
            SEPARATOR ' || '
        ) AS event_list
     FROM users u
     LEFT JOIN event_faculty ef ON ef.faculty_id = u.id
     LEFT JOIN events e ON e.id = ef.event_id AND e.fest_id = " . (int) $currentFestId . "
     WHERE u.role = 'faculty' AND u.is_active = 1
     GROUP BY u.id, faculty_name, department, phone, email
     ORDER BY total_events DESC, faculty_name ASC"
);

if ($result instanceof mysqli_result) {
    while ($row = $result->fetch_assoc()) {
        $involvementRows[] = $row;
    }
}

$totalFaculty = count($involvementRows);
$activeInvolved = count(array_filter($involvementRows, static function (array $row): bool {
    return (int) ($row['total_events'] ?? 0) > 0;
}));
$notInvolved = $totalFaculty - $activeInvolved;
$totalAssignments = array_sum(array_map(static function (array $row): int {
    return (int) ($row['total_events'] ?? 0);
}, $involvementRows));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Involvement - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin: 24px 0;
        }

        .summary-card {
            background: #fff;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.12);
        }

        .summary-card.clickable {
            cursor: pointer;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }

        .summary-card.clickable:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 30px rgba(102, 126, 234, 0.16);
        }

        .summary-card h4 {
            color: #667eea;
            margin-bottom: 10px;
        }

        .summary-card .value {
            font-size: 2rem;
            font-weight: bold;
            color: #2d3748;
        }

        .toolbar input {
            width: 100%;
            padding: 10px 14px;
            border: 1px solid #d7dcf3;
            border-radius: 8px;
            font-size: 14px;
            margin: 8px 0 20px;
        }

        .table-wrap {
            overflow-x: auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 10px 28px rgba(102, 126, 234, 0.12);
        }

        .involvement-table {
            width: 100%;
            border-collapse: collapse;
        }

        .involvement-table th,
        .involvement-table td {
            padding: 12px 14px;
            border-bottom: 1px solid #edf1fb;
            text-align: left;
            vertical-align: top;
        }

        .involvement-table th {
            background: #667eea;
            color: #fff;
            white-space: nowrap;
        }

        .event-chip {
            display: inline-block;
            margin: 0 6px 6px 0;
            padding: 6px 10px;
            background: #f1f4fb;
            border-radius: 999px;
            color: #42506b;
            font-size: 12px;
        }

        .count-link {
            color: #4f46e5;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
        }

        .modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            z-index: 999;
        }

        .modal-backdrop.open {
            display: flex;
        }

        .modal-card {
            width: min(760px, 100%);
            max-height: 85vh;
            overflow: auto;
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.3);
            padding: 22px;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            align-items: flex-start;
            margin-bottom: 18px;
        }

        .modal-close {
            border: none;
            background: #eef2ff;
            color: #4f46e5;
            border-radius: 8px;
            padding: 8px 12px;
            cursor: pointer;
            font-weight: 700;
        }

        .modal-search {
            width: 100%;
            padding: 10px 14px;
            border: 1px solid #d7dcf3;
            border-radius: 8px;
            font-size: 14px;
            margin-bottom: 16px;
        }

        .modal-meta {
            color: #5d657f;
            font-size: 13px;
            margin-top: 8px;
        }

        .hidden {
            display: none !important;
        }
    </style>
</head>
<body class="admin-panel-page">
    <header>
        <div class="navbar">
            <div class="brand">Event Management System</div>
            <div style="display: flex; gap: 20px; align-items: center;">
                <?php echo adminFestBadge($conn); ?>
                <span>Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                <a href="../includes/logout.php" class="logout-btn">Logout</a>
            </div>
        </div>
    </header>

    <div class="container">
        <div class="dashboard">
            <?php $adminSidebarActive = 'faculty_involvement'; require __DIR__ . '/partials/admin-sidebar.php'; ?>

            <main class="main-content">
                <h2>Faculty Total Involvement in Events</h2>
                <p style="color: #5d657f; margin-top: 8px;">See how many events each faculty member is involved in, along with their assigned roles.</p>

                <div class="summary-grid">
                    <div class="summary-card">
                        <h4>Total Faculty</h4>
                        <div class="value"><?php echo $totalFaculty; ?></div>
                    </div>
                    <div class="summary-card clickable" data-filter-type="involved">
                        <h4>Faculty With Event Work</h4>
                        <div class="value"><?php echo $activeInvolved; ?></div>
                    </div>
                    <div class="summary-card clickable" data-filter-type="not-involved">
                        <h4>Faculty Not Involved</h4>
                        <div class="value"><?php echo $notInvolved; ?></div>
                    </div>
                    <div class="summary-card">
                        <h4>Total Event Involvements</h4>
                        <div class="value"><?php echo $totalAssignments; ?></div>
                    </div>
                </div>

                <div class="toolbar">
                    <input type="text" id="involvementSearch" placeholder="Search faculty, department, role, or event name...">
                </div>

                <div class="table-wrap">
                    <table class="involvement-table" id="involvementTable">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Name</th>
                                <th>Department</th>
                                <th>Mobile</th>
                                <th>Email</th>
                                <th>Count of Event Involve</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($involvementRows)): ?>
                                <?php foreach ($involvementRows as $index => $row): ?>
                                    <tr>
                                        <td class="row-total-events" data-total-events="<?php echo (int) $row['total_events']; ?>" style="display:none;"></td>
                                        <td><?php echo $index + 1; ?></td>
                                        <td><?php echo htmlspecialchars((string) $row['faculty_name']); ?></td>
                                        <td><?php echo htmlspecialchars((string) $row['department']); ?></td>
                                        <td><?php echo htmlspecialchars((string) $row['phone']); ?></td>
                                        <td><?php echo htmlspecialchars((string) $row['email']); ?></td>
                                        <td>
                                            <?php if ((int) $row['total_events'] > 0): ?>
                                                <a
                                                    href="#"
                                                    class="count-link"
                                                    data-faculty-name="<?php echo htmlspecialchars((string) $row['faculty_name']); ?>"
                                                    data-department="<?php echo htmlspecialchars((string) $row['department']); ?>"
                                                    data-phone="<?php echo htmlspecialchars((string) $row['phone']); ?>"
                                                    data-email="<?php echo htmlspecialchars((string) $row['email']); ?>"
                                                    data-total-events="<?php echo (int) $row['total_events']; ?>"
                                                    data-coordinator-roles="<?php echo (int) $row['coordinator_roles']; ?>"
                                                    data-judge-roles="<?php echo (int) $row['judge_roles']; ?>"
                                                    data-events="<?php echo htmlspecialchars((string) ($row['event_list'] ?? '')); ?>"
                                                >
                                                    <?php echo (int) $row['total_events']; ?>
                                                </a>
                                            <?php else: ?>
                                                <span style="color: #9aa3b2;">0</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" style="text-align: center;">No faculty involvement data found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </main>
        </div>
    </div>

    <div class="modal-backdrop" id="involvementModal">
        <div class="modal-card">
            <div class="modal-header">
                <div>
                    <h3 id="modalFacultyName" style="margin: 0;">Faculty Involved Events</h3>
                    <div class="modal-meta" id="modalFacultyMeta"></div>
                </div>
                <button type="button" class="modal-close" id="closeInvolvementModal">Close</button>
            </div>

            <input type="text" id="modalEventSearch" class="modal-search" placeholder="Search event name or role...">
            <div id="modalEventList"></div>
            <div class="modal-meta" id="modalRoleMeta"></div>
        </div>
    </div>

    <script>
        const involvementSearch = document.getElementById('involvementSearch');
        const involvementTable = document.getElementById('involvementTable');
        const involvementModal = document.getElementById('involvementModal');
        const modalFacultyName = document.getElementById('modalFacultyName');
        const modalFacultyMeta = document.getElementById('modalFacultyMeta');
        const modalEventList = document.getElementById('modalEventList');
        const modalRoleMeta = document.getElementById('modalRoleMeta');
        const modalEventSearch = document.getElementById('modalEventSearch');
        const closeInvolvementModal = document.getElementById('closeInvolvementModal');
        const summaryCards = document.querySelectorAll('.summary-card.clickable');

        if (involvementSearch && involvementTable) {
            involvementSearch.addEventListener('input', function () {
                const query = this.value.trim().toLowerCase();
                const rows = involvementTable.querySelectorAll('tbody tr');

                rows.forEach((row) => {
                    const isVisible = row.innerText.toLowerCase().includes(query);
                    row.style.display = isVisible ? '' : 'none';
                });
            });
        }

        summaryCards.forEach((card) => {
            card.addEventListener('click', function () {
                const filterType = this.getAttribute('data-filter-type') || '';
                const rows = involvementTable ? involvementTable.querySelectorAll('tbody tr') : [];

                rows.forEach((row) => {
                    const countCell = row.querySelector('.row-total-events');
                    if (!countCell) {
                        return;
                    }

                    const totalEvents = parseInt(countCell.getAttribute('data-total-events') || '0', 10);
                    const isVisible = filterType === 'involved' ? totalEvents > 0 : totalEvents === 0;
                    row.style.display = isVisible ? '' : 'none';
                });

                if (involvementSearch) {
                    involvementSearch.value = filterType === 'involved' ? 'Faculty With Event Work' : 'Faculty Not Involved';
                }
            });
        });

        function renderModalEvents(filterText) {
            const query = (filterText || '').trim().toLowerCase();
            const chips = modalEventList.querySelectorAll('.event-chip');

            chips.forEach((chip) => {
                chip.classList.toggle('hidden', !chip.innerText.toLowerCase().includes(query));
            });
        }

        document.querySelectorAll('.count-link').forEach((link) => {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                const facultyName = this.getAttribute('data-faculty-name') || 'Faculty Involved Events';
                const department = this.getAttribute('data-department') || '-';
                const phone = this.getAttribute('data-phone') || '-';
                const email = this.getAttribute('data-email') || '-';
                const totalEvents = this.getAttribute('data-total-events') || '0';
                const coordinatorRoles = this.getAttribute('data-coordinator-roles') || '0';
                const judgeRoles = this.getAttribute('data-judge-roles') || '0';
                const eventText = this.getAttribute('data-events') || '';
                const events = eventText.split('||').map((item) => item.trim()).filter(Boolean);

                modalFacultyName.textContent = facultyName;
                modalFacultyMeta.textContent = 'Department: ' + department + ' | Mobile: ' + phone + ' | Email: ' + email + ' | Total Events: ' + totalEvents;
                modalRoleMeta.textContent = 'Coordinator Roles: ' + coordinatorRoles + ' | Judge Roles: ' + judgeRoles;
                modalEventList.innerHTML = '';

                if (events.length === 0) {
                    modalEventList.innerHTML = '<span style="color:#9aa3b2;">No event involvement</span>';
                } else {
                    events.forEach((eventLabel) => {
                        const chip = document.createElement('span');
                        chip.className = 'event-chip';
                        chip.textContent = eventLabel;
                        modalEventList.appendChild(chip);
                    });
                }

                modalEventSearch.value = '';
                involvementModal.classList.add('open');
                renderModalEvents('');
                modalEventSearch.focus();
            });
        });

        if (modalEventSearch) {
            modalEventSearch.addEventListener('input', function () {
                renderModalEvents(this.value);
            });
        }

        if (closeInvolvementModal) {
            closeInvolvementModal.addEventListener('click', function () {
                involvementModal.classList.remove('open');
            });
        }

        if (involvementModal) {
            involvementModal.addEventListener('click', function (event) {
                if (event.target === involvementModal) {
                    involvementModal.classList.remove('open');
                }
            });
        }
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
