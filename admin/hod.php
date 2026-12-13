<?php
require_once '../includes/config.php';
require_once '../includes/hod_api.php';
require_once '../includes/fest_context.php';

requireAdmin();

$hodRows = hodApiFetchRows();
$hodColumns = hodApiColumns($hodRows);
$hodCount = count($hodRows);

function formatHodLabel(string $key): string
{
    return ucwords(str_replace(['_', '-'], ' ', $key));
}

function hodDisplayValue($value): string
{
    if (is_array($value)) {
        $parts = [];

        foreach ($value as $item) {
            if (is_array($item)) {
                $parts[] = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                $parts[] = (string) $item;
            }
        }

        return implode(', ', array_filter($parts, static function ($item): bool {
            return trim((string) $item) !== '';
        }));
    }

    if (is_bool($value)) {
        return $value ? 'Yes' : 'No';
    }

    $stringValue = trim((string) $value);
    return $stringValue !== '' ? $stringValue : '-';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HOD List - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .toolbar {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            align-items: center;
            flex-wrap: wrap;
            margin: 20px 0;
        }

        .toolbar input {
            min-width: 280px;
            flex: 1;
            padding: 10px 14px;
            border: 1px solid #d7dcf3;
            border-radius: 8px;
            font-size: 14px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-top: 25px;
        }

        .summary-card {
            background: #fff;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.12);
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

        .info-note {
            background: #eef3ff;
            color: #405089;
            border: 1px solid #d8e3ff;
            border-radius: 10px;
            padding: 14px 16px;
            margin: 20px 0;
        }

        .table-wrap {
            overflow-x: auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 10px 28px rgba(102, 126, 234, 0.12);
        }

        .hod-table {
            width: 100%;
            border-collapse: collapse;
        }

        .hod-table th,
        .hod-table td {
            padding: 12px 14px;
            border-bottom: 1px solid #edf1fb;
            text-align: left;
            vertical-align: top;
            font-size: 14px;
        }

        .hod-table th {
            background: #667eea;
            color: #fff;
            position: sticky;
            top: 0;
            white-space: nowrap;
        }

        .hod-table tbody tr:hover {
            background: #f8faff;
        }

        .empty-box {
            background: #fff;
            border-radius: 12px;
            padding: 40px 24px;
            text-align: center;
            box-shadow: 0 10px 28px rgba(102, 126, 234, 0.12);
            color: #5d657f;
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
            <?php $adminSidebarActive = 'hod'; require __DIR__ . '/partials/admin-sidebar.php'; ?>

            <main class="main-content">
                <h2>HOD List</h2>
                <p style="color: #5d657f; margin-top: 8px;">All HOD details are loaded from the configured HOD API.</p>

                <div class="summary-grid">
                    <div class="summary-card">
                        <h4>Total HOD Members</h4>
                        <div class="value"><?php echo $hodCount; ?></div>
                    </div>
                    <div class="summary-card">
                        <h4>API Status</h4>
                        <div class="value" style="font-size: 1.15rem;"><?php echo $hodCount > 0 ? 'Connected' : 'No Data'; ?></div>
                    </div>
                </div>

                <div class="info-note">
                    This page reads directly from `HOD_API_URL` in `includes/config.php`.
                </div>

                <div class="toolbar">
                    <input type="text" id="hodSearch" placeholder="Search HOD by any detail...">
                </div>

                <?php if (empty($hodRows) || empty($hodColumns)): ?>
                    <div class="empty-box">
                        No HOD data was returned by the API. Check `HOD_API_URL` in `includes/config.php` and test it in `check_apis.php`.
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="hod-table" id="hodTable">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <?php foreach ($hodColumns as $column): ?>
                                        <th><?php echo htmlspecialchars(formatHodLabel($column)); ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($hodRows as $index => $hodRow): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <?php foreach ($hodColumns as $column): ?>
                                            <td><?php echo htmlspecialchars(hodDisplayValue($hodRow[$column] ?? '')); ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script>
        const hodSearch = document.getElementById('hodSearch');
        const hodTable = document.getElementById('hodTable');

        if (hodSearch && hodTable) {
            hodSearch.addEventListener('input', function () {
                const query = this.value.trim().toLowerCase();
                const rows = hodTable.querySelectorAll('tbody tr');

                rows.forEach((row) => {
                    const text = row.innerText.toLowerCase();
                    row.style.display = text.includes(query) ? '' : 'none';
                });
            });
        }
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
