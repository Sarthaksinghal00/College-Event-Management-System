<?php
require_once '../includes/config.php';
require_once '../includes/excel_export_helper.php';
require_once '../includes/fest_context.php';

requireAdmin();

if (tableExists($conn, 'users')) {
    ensureColumn($conn, 'users', 'faculty_ext', "VARCHAR(20) NULL AFTER phone");
    ensureColumn($conn, 'users', 'faculty_manual_override', "TINYINT(1) NOT NULL DEFAULT 0 AFTER faculty_ext");
}

$facultyMessage = '';
$facultyError = '';
$facultyWarning = '';

function facultyNormalizedValue(mixed $value): string
{
    return strtolower(trim((string) $value));
}

function facultyCleanText(mixed $value, int $maxLength = 150): string
{
    $value = trim(preg_replace('/\s+/', ' ', (string) $value) ?? '');
    return substr($value, 0, $maxLength);
}

function facultyDepartmentOptions(mysqli $conn, array $rows = []): array
{
    $departments = [];

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $department = facultyCleanText($row['department'] ?? '', 80);
        if ($department !== '') {
            $departments[strtolower($department)] = $department;
        }
    }

    if (tableExists($conn, 'users')) {
        $result = $conn->query("SELECT DISTINCT department FROM users WHERE role = 'faculty' AND department IS NOT NULL AND department <> '' ORDER BY department ASC");
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $department = facultyCleanText($row['department'] ?? '', 80);
                if ($department !== '') {
                    $departments[strtolower($department)] = $department;
                }
            }
        }
    }

    natcasesort($departments);
    return array_values($departments);
}

function facultyFindById(mysqli $conn, int $userId): ?array
{
    if ($userId <= 0 || !tableExists($conn, 'users')) {
        return null;
    }

    $stmt = $conn->prepare("SELECT id, username, full_name, department, email, phone, faculty_ext, is_active FROM users WHERE id = ? AND role = 'faculty' LIMIT 1");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $faculty = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
    $stmt->close();

    return is_array($faculty) ? $faculty : null;
}

function facultyEmailBelongsToOtherUser(mysqli $conn, string $email, int $userId = 0): bool
{
    if ($email === '') {
        return false;
    }

    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param("si", $email, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result instanceof mysqli_result && $result->num_rows > 0;
    $stmt->close();

    return $exists;
}

function facultyNormalizedName(mixed $value): string
{
    return facultyNormalizedValue(preg_replace('/\s+/', ' ', (string) $value));
}

function facultySlugify(string $value): string
{
    $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $value) ?? ''));
    $slug = trim($slug, '_');

    return $slug !== '' ? substr($slug, 0, 40) : 'faculty';
}

function facultyUniqueUsername(mysqli $conn, string $base): string
{
    $base = facultySlugify($base);
    $candidate = $base;
    $counter = 1;

    while (true) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
        if (!$stmt) {
            return $candidate;
        }

        $stmt->bind_param("s", $candidate);
        $stmt->execute();
        $result = $stmt->get_result();
        $exists = $result instanceof mysqli_result && $result->num_rows > 0;
        $stmt->close();

        if (!$exists) {
            return $candidate;
        }

        $counter++;
        $candidate = substr($base, 0, 34) . '_' . $counter;
    }
}

function facultyUniqueEmail(mysqli $conn, string $preferredEmail, string $username): string
{
    $preferredEmail = strtolower(trim($preferredEmail));
    if ($preferredEmail !== '' && !facultyEmailBelongsToOtherUser($conn, $preferredEmail)) {
        return $preferredEmail;
    }

    $base = facultySlugify($username);
    $counter = 1;

    while (true) {
        $candidate = $base . ($counter > 1 ? $counter : '') . '@faculty.local';
        if (!facultyEmailBelongsToOtherUser($conn, $candidate)) {
            return $candidate;
        }

        $counter++;
    }
}

function facultyImportHeaderKey(mixed $value): string
{
    $key = strtolower(trim((string) $value));
    $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? '';
    return trim($key, '_');
}

function facultyImportValue(array $row, array $keys): string
{
    foreach ($keys as $key) {
        if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
            return trim((string) $row[$key]);
        }
    }

    return '';
}

function facultySpreadsheetColumnIndex(string $cellReference): int
{
    preg_match('/^[A-Z]+/i', $cellReference, $matches);
    $letters = strtoupper($matches[0] ?? '');
    $index = 0;

    for ($i = 0, $length = strlen($letters); $i < $length; $i++) {
        $index = ($index * 26) + (ord($letters[$i]) - 64);
    }

    return max(0, $index - 1);
}

function facultySpreadsheetRowsFromCsv(string $path): array
{
    $handle = fopen($path, 'rb');
    if (!$handle) {
        return [];
    }

    $rows = [];
    while (($row = fgetcsv($handle)) !== false) {
        $rows[] = array_map(static fn ($value): string => trim((string) $value), $row);
    }

    fclose($handle);
    return $rows;
}

function facultySpreadsheetRowsFromXlsx(string $path): array
{
    if (!class_exists('ZipArchive')) {
        return [];
    }

    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return [];
    }

    $sharedStrings = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXml !== false) {
        $shared = simplexml_load_string($sharedXml);
        if ($shared) {
            foreach ($shared->si as $item) {
                $text = '';
                if (isset($item->t)) {
                    $text = (string) $item->t;
                } elseif (isset($item->r)) {
                    foreach ($item->r as $run) {
                        $text .= (string) ($run->t ?? '');
                    }
                }
                $sharedStrings[] = $text;
            }
        }
    }

    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();

    if ($sheetXml === false) {
        return [];
    }

    $sheet = simplexml_load_string($sheetXml);
    if (!$sheet || !isset($sheet->sheetData->row)) {
        return [];
    }

    $rows = [];
    foreach ($sheet->sheetData->row as $sheetRow) {
        $row = [];
        foreach ($sheetRow->c as $cell) {
            $attributes = $cell->attributes();
            $index = facultySpreadsheetColumnIndex((string) ($attributes['r'] ?? ''));
            $type = (string) ($attributes['t'] ?? '');
            $value = (string) ($cell->v ?? '');

            if ($type === 's') {
                $value = $sharedStrings[(int) $value] ?? '';
            } elseif ($type === 'inlineStr') {
                $value = (string) ($cell->is->t ?? '');
            }

            $row[$index] = trim($value);
        }

        if (!empty(array_filter($row, static fn ($value): bool => trim((string) $value) !== ''))) {
            ksort($row);
            $rows[] = array_values($row);
        }
    }

    return $rows;
}

function facultySpreadsheetRows(string $path, string $fileName): array
{
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    if ($extension === 'csv') {
        return facultySpreadsheetRowsFromCsv($path);
    }

    if ($extension === 'xlsx') {
        return facultySpreadsheetRowsFromXlsx($path);
    }

    return [];
}

function facultyFindImportMatch(mysqli $conn, string $email, string $phone): ?array
{
    if ($email !== '') {
        $stmt = $conn->prepare("SELECT id, username FROM users WHERE email = ? AND role = 'faculty' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
            $stmt->close();
            if (is_array($row)) {
                return $row;
            }
        }
    }

    if ($phone !== '') {
        $stmt = $conn->prepare("SELECT id, username FROM users WHERE phone = ? AND role = 'faculty' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $phone);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
            $stmt->close();
            if (is_array($row)) {
                return $row;
            }
        }
    }

    return null;
}

function facultyImportRows(mysqli $conn, array $sheetRows): array
{
    $summary = ['created' => 0, 'updated' => 0, 'skipped' => 0];
    $header = array_shift($sheetRows);
    if (!is_array($header)) {
        return $summary;
    }

    $headerMap = [];
    foreach ($header as $index => $label) {
        $key = facultyImportHeaderKey($label);
        if ($key !== '') {
            $headerMap[$index] = $key;
        }
    }

    foreach ($sheetRows as $sheetRow) {
        $row = [];
        foreach ($headerMap as $index => $key) {
            $row[$key] = $sheetRow[$index] ?? '';
        }

        $name = facultyCleanText(facultyImportValue($row, ['name', 'full_name', 'faculty_name', 'faculty']), 150);
        $department = facultyCleanText(facultyImportValue($row, ['department', 'dept', 'branch']), 80);
        $phone = facultyCleanText(facultyImportValue($row, ['mobile', 'phone', 'contact', 'mobile_no', 'phone_no']), 30);
        $ext = facultyCleanText(facultyImportValue($row, ['ext', 'extension', 'faculty_ext']), 20);
        $email = strtolower(facultyCleanText(facultyImportValue($row, ['email', 'email_id', 'mail']), 150));

        if ($name === '' || $department === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $summary['skipped']++;
            continue;
        }

        $match = facultyFindImportMatch($conn, $email, $phone);
        if ($match) {
            $stmt = $conn->prepare(
                "UPDATE users
                 SET full_name = ?, department = ?, phone = ?, faculty_ext = ?, email = ?, role = 'faculty', faculty_manual_override = 1
                 WHERE id = ? AND role = 'faculty'"
            );
            if ($stmt) {
                $userId = (int) $match['id'];
                $stmt->bind_param("sssssi", $name, $department, $phone, $ext, $email, $userId);
                $stmt->execute();
                $stmt->close();
                $summary['updated']++;
            }
            continue;
        }

        $username = facultyUniqueUsername($conn, $name);
        $finalEmail = facultyUniqueEmail($conn, $email, $username);
        $passwordHash = defined('DEMO_PASSWORD_HASH')
            ? (string) DEMO_PASSWORD_HASH
            : (defined('ADMIN_PASSWORD_HASH') ? (string) ADMIN_PASSWORD_HASH : password_hash('1234', PASSWORD_DEFAULT));

        $stmt = $conn->prepare(
            "INSERT INTO users (username, email, password, full_name, department, phone, faculty_ext, role, is_active, faculty_manual_override)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'faculty', 1, 1)"
        );
        if ($stmt) {
            $stmt->bind_param("sssssss", $username, $finalEmail, $passwordHash, $name, $department, $phone, $ext);
            $stmt->execute();
            $stmt->close();
            $summary['created']++;
        }
    }

    return $summary;
}

function facultyStatusMap(mysqli $conn): array
{
    $statusMap = [
        'email' => [],
        'username' => [],
        'phone' => [],
        'name_department' => [],
        'name' => [],
    ];

    $result = $conn->query("SELECT id, username, full_name, department, email, phone, faculty_ext, faculty_manual_override, is_active, last_login_at, last_seen_at, session_token, current_login_password FROM users WHERE role = 'faculty'");
    if (!$result instanceof mysqli_result) {
        return $statusMap;
    }

    while ($row = $result->fetch_assoc()) {
        $payload = [
            'id' => (int) $row['id'],
            'is_active' => !empty($row['is_active']),
            'last_login_at' => $row['last_login_at'] ?? null,
            'last_seen_at' => $row['last_seen_at'] ?? null,
            'session_token' => $row['session_token'] ?? null,
            'current_login_password' => $row['current_login_password'] ?? '',
            'is_online' => facultyIsOnline($row),
            'username' => $row['username'] ?? '',
            'full_name' => $row['full_name'] ?? '',
            'department' => $row['department'] ?? '',
            'email' => $row['email'] ?? '',
            'phone' => $row['phone'] ?? '',
            'faculty_ext' => $row['faculty_ext'] ?? '',
            'faculty_manual_override' => !empty($row['faculty_manual_override']),
        ];

        $email = facultyNormalizedValue($row['email'] ?? '');
        $username = facultyNormalizedValue($row['username'] ?? '');
        $phone = preg_replace('/\D+/', '', (string) ($row['phone'] ?? ''));
        $fullName = facultyNormalizedName($row['full_name'] ?? '');
        $department = facultyNormalizedValue(preg_replace('/\s+/', ' ', (string) ($row['department'] ?? '')));
        $nameDepartmentKey = $fullName . '|' . $department;

        if ($email !== '') {
            $statusMap['email'][$email] = $payload;
        }
        if ($username !== '') {
            $statusMap['username'][$username] = $payload;
        }
        if ($phone !== '') {
            $statusMap['phone'][$phone] = $payload;
        }
        if ($fullName !== '' && $department !== '') {
            $statusMap['name_department'][$nameDepartmentKey] = $payload;
        }
        if ($fullName !== '') {
            $statusMap['name'][$fullName] = $payload;
        }
    }

    return $statusMap;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_faculty'])) {
    $editUserId = (int) ($_POST['user_id'] ?? 0);
    $name = facultyCleanText($_POST['full_name'] ?? '', 150);
    $department = facultyCleanText($_POST['department'] ?? '', 80);
    $phone = facultyCleanText($_POST['phone'] ?? '', 30);
    $ext = facultyCleanText($_POST['faculty_ext'] ?? '', 20);
    $email = strtolower(facultyCleanText($_POST['email'] ?? '', 150));

    if ($name === '' || $department === '') {
        $facultyError = 'Faculty name and department are required.';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $facultyError = 'Please enter a valid faculty email address.';
    } elseif (facultyEmailBelongsToOtherUser($conn, $email, $editUserId)) {
        $facultyError = 'This email is already assigned to another user.';
    } elseif ($editUserId > 0) {
        $stmt = $conn->prepare(
            "UPDATE users
             SET full_name = ?, department = ?, phone = ?, faculty_ext = ?, email = ?, role = 'faculty', faculty_manual_override = 1
             WHERE id = ? AND role = 'faculty'"
        );
        if ($stmt) {
            $stmt->bind_param("sssssi", $name, $department, $phone, $ext, $email, $editUserId);
            $stmt->execute();
            if ($stmt->affected_rows >= 0) {
                $facultyMessage = 'Faculty member updated successfully.';
            }
            $stmt->close();
        }
    } else {
        $username = facultyUniqueUsername($conn, $name);
        $finalEmail = facultyUniqueEmail($conn, $email, $username);
        $passwordHash = defined('DEMO_PASSWORD_HASH')
            ? (string) DEMO_PASSWORD_HASH
            : (defined('ADMIN_PASSWORD_HASH') ? (string) ADMIN_PASSWORD_HASH : password_hash('1234', PASSWORD_DEFAULT));

        $stmt = $conn->prepare(
            "INSERT INTO users (username, email, password, full_name, department, phone, faculty_ext, role, is_active, faculty_manual_override)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'faculty', 1, 1)"
        );
        if ($stmt) {
            $stmt->bind_param("sssssss", $username, $finalEmail, $passwordHash, $name, $department, $phone, $ext);
            $stmt->execute();
            $stmt->close();
            $facultyMessage = 'Faculty member created successfully.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_import_faculty'])) {
    $upload = $_FILES['faculty_sheet'] ?? null;

    if (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $facultyError = 'Please choose a CSV or XLSX faculty sheet.';
    } else {
        $fileName = (string) ($upload['name'] ?? '');
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (!in_array($extension, ['csv', 'xlsx'], true)) {
            $facultyError = 'Only CSV or XLSX faculty sheets are supported.';
        } else {
            $rows = facultySpreadsheetRows((string) ($upload['tmp_name'] ?? ''), $fileName);

            if (count($rows) < 2) {
                $facultyError = 'No faculty rows found in the uploaded sheet.';
            } else {
                $summary = facultyImportRows($conn, $rows);
                $facultyMessage = 'Faculty sheet imported. Created: '
                    . (int) $summary['created']
                    . ', Updated: '
                    . (int) $summary['updated']
                    . ', Skipped: '
                    . (int) $summary['skipped']
                    . '.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_faculty'])) {
    $userId = (int) ($_POST['user_id'] ?? 0);
    $faculty = facultyFindById($conn, $userId);

    if (!$faculty) {
        $facultyError = 'Faculty member not found.';
    } else {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'faculty'");
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $deleted = $stmt->affected_rows > 0;
            $stmt->close();

            if ($deleted) {
                $facultyMessage = 'Faculty member deleted successfully.';
            } else {
                $facultyError = 'Faculty member could not be deleted.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_faculty_status'])) {
    $userId = (int) ($_POST['user_id'] ?? 0);
    $nextStatus = (int) ($_POST['next_status'] ?? 0);

    if ($userId > 0) {
        $stmt = $conn->prepare(
            "UPDATE users
             SET is_active = ?,
                 session_token = CASE WHEN ? = 0 THEN NULL ELSE session_token END
             WHERE id = ? AND role = 'faculty'"
        );
        $stmt->bind_param("iii", $nextStatus, $nextStatus, $userId);
        $stmt->execute();
        $stmt->close();
    }
}

$syncStatus = [
    'status' => 'local',
    'message' => 'Faculty records are managed from the local database. API imports are disabled.',
];
$facultyColumns = ['sno', 'name', 'department', 'mobile', 'ext', 'email'];
$departmentOptions = facultyDepartmentOptions($conn);
$editFaculty = facultyFindById($conn, (int) ($_GET['edit_user_id'] ?? 0));
$statusMap = facultyStatusMap($conn);

function formatFacultyLabel(string $key): string
{
    return ucwords(str_replace(['_', '-'], ' ', $key));
}

function facultyDisplayValue(mixed $value): string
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

        return implode(', ', array_filter($parts, static fn ($item) => trim((string) $item) !== ''));
    }

    if (is_bool($value)) {
        return $value ? 'Yes' : 'No';
    }

    $stringValue = trim((string) $value);

    return $stringValue !== '' ? $stringValue : '-';
}

function formatFacultyTimestamp(?string $timestamp): string
{
    return formatUtcTimestampToAppTimezone($timestamp, 'd-m-Y h:i:s A');
}

function facultyLiveBadge(?array $matchedUser): array
{
    if (!$matchedUser || empty($matchedUser['is_active'])) {
        return ['label' => 'Offline', 'class' => 'inactive'];
    }

    if (!empty($matchedUser['is_online'])) {
        return ['label' => 'Online', 'class' => 'active'];
    }

    return ['label' => 'Offline', 'class' => 'inactive'];
}

function facultyLocalUserMap(mysqli $conn): array
{
    $map = [];
    $result = $conn->query("SELECT id, username, full_name, department, email, phone, faculty_ext, faculty_manual_override, is_active FROM users WHERE role = 'faculty' ORDER BY full_name ASC, username ASC");
    if (!$result instanceof mysqli_result) {
        return $map;
    }

    while ($row = $result->fetch_assoc()) {
        $map[(int) $row['id']] = $row;
    }

    return $map;
}

function facultyActivityRows(mysqli $conn, int $limit = 5000): array
{
    $limit = max(1, min($limit, 5000));
    $rows = [];
    $existingKeys = [];
    $passwordMeta = [];

    if (tableExists($conn, 'users')) {
        $metaSql = "SELECT id AS faculty_id, current_login_password, 0 AS login_details_sent_count FROM users WHERE role = 'faculty'";
        if (tableExists($conn, 'faculty_email_logs')) {
            $metaSql = "SELECT u.id AS faculty_id, u.current_login_password,
                               COALESCE(SUM(CASE WHEN fel.email_type = 'login_details' THEN 1 ELSE 0 END), 0) AS login_details_sent_count
                        FROM users u
                        LEFT JOIN faculty_email_logs fel ON fel.faculty_id = u.id
                        WHERE u.role = 'faculty'
                        GROUP BY u.id, u.current_login_password";
        }

        $metaResult = $conn->query($metaSql);
        if ($metaResult instanceof mysqli_result) {
            while ($metaRow = $metaResult->fetch_assoc()) {
                $passwordMeta[(int) ($metaRow['faculty_id'] ?? 0)] = [
                    'current_login_password' => (string) ($metaRow['current_login_password'] ?? ''),
                    'login_details_sent_count' => (int) ($metaRow['login_details_sent_count'] ?? 0),
                ];
            }
        }
    }

    if (tableExists($conn, 'faculty_activity_logs')) {
        $result = $conn->query(
            "SELECT faculty_id, username, full_name, department, login_at, last_seen_at, logout_at, status
             FROM faculty_activity_logs
             ORDER BY id DESC
             LIMIT {$limit}"
        );
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $facultyId = (int) ($row['faculty_id'] ?? 0);
                $key = $facultyId . '|' . trim((string) ($row['login_at'] ?? ''));
                $existingKeys[$key] = true;
                $row['login_at_ist'] = formatUtcTimestampToAppTimezone($row['login_at'] ?? null);
                $row['last_seen_at_ist'] = formatUtcTimestampToAppTimezone($row['last_seen_at'] ?? null);
                $row['logout_at_ist'] = formatUtcTimestampToAppTimezone($row['logout_at'] ?? null);
                $row['current_login_password'] = (string) ($passwordMeta[$facultyId]['current_login_password'] ?? '');
                $row['login_details_sent_count'] = (int) ($passwordMeta[$facultyId]['login_details_sent_count'] ?? 0);
                $rows[] = $row;
            }
        }
    }

    if (tableExists($conn, 'users')) {
        $fallbackResult = $conn->query(
            "SELECT id AS faculty_id, username, full_name, department, last_login_at AS login_at, last_seen_at, NULL AS logout_at,
                    CASE
                        WHEN is_active = 0 THEN 'cannot_login'
                        WHEN last_login_at IS NOT NULL THEN 'can_login'
                        ELSE 'can_login_not_used'
                    END AS status
             FROM users
             WHERE role = 'faculty'
             ORDER BY full_name ASC, username ASC"
        );
        if ($fallbackResult instanceof mysqli_result) {
            while ($row = $fallbackResult->fetch_assoc()) {
                $facultyId = (int) ($row['faculty_id'] ?? 0);
                $key = $facultyId . '|' . trim((string) ($row['login_at'] ?? ''));
                if (isset($existingKeys[$key])) {
                    continue;
                }

                $row['login_at_ist'] = formatUtcTimestampToAppTimezone($row['login_at'] ?? null);
                $row['last_seen_at_ist'] = formatUtcTimestampToAppTimezone($row['last_seen_at'] ?? null);
                $row['logout_at_ist'] = formatUtcTimestampToAppTimezone($row['logout_at'] ?? null);
                $row['current_login_password'] = (string) ($passwordMeta[$facultyId]['current_login_password'] ?? '');
                $row['login_details_sent_count'] = (int) ($passwordMeta[$facultyId]['login_details_sent_count'] ?? 0);
                $rows[] = $row;
            }
        }
    }

    usort($rows, static function (array $a, array $b): int {
        $aTs = strtotime((string) (($a['login_at'] ?? '') . ' UTC')) ?: 0;
        $bTs = strtotime((string) (($b['login_at'] ?? '') . ' UTC')) ?: 0;
        return $bTs <=> $aTs;
    });

    return array_slice($rows, 0, $limit);
}

$localFacultyUsers = facultyLocalUserMap($conn);
$facultyDisplayRows = [];
$serialNumber = 1;

foreach ($localFacultyUsers as $localUser) {
    $matchedUser = $statusMap['username'][facultyNormalizedValue($localUser['username'] ?? '')]
        ?? $statusMap['email'][facultyNormalizedValue($localUser['email'] ?? '')]
        ?? $statusMap['phone'][preg_replace('/\D+/', '', (string) ($localUser['phone'] ?? ''))]
        ?? null;
    $facultyDisplayRows[] = [
        'row' => [
            'sno' => (string) $serialNumber,
            'name' => $localUser['full_name'] ?? '',
            'department' => $localUser['department'] ?? '',
            'mobile' => $localUser['phone'] ?? '',
            'ext' => $localUser['faculty_ext'] ?? '',
            'email' => $localUser['email'] ?? '',
        ],
        'matched_user' => $matchedUser,
    ];

    $serialNumber++;
}

$facultyCount = count($facultyDisplayRows);
$matchedActiveCount = 0;
$matchedInactiveCount = 0;
$onlineFacultyCount = 0;
foreach ($facultyDisplayRows as $facultyDisplayItem) {
    $matchedUser = $facultyDisplayItem['matched_user'];
    if (!$matchedUser) {
        continue;
    }

    if (!empty($matchedUser['is_active'])) {
        $matchedActiveCount++;
    } else {
        $matchedInactiveCount++;
    }

    if (!empty($matchedUser['is_online'])) {
        $onlineFacultyCount++;
    }
}

if (isset($_GET['export']) && $_GET['export'] === 'activity_xlsx') {
    $payload = facultyActivityExcelPayload(facultyActivityRows($conn));
    $result = generateFacultyActivitySheet($payload, 'faculty_login_details.xlsx');

    if (!$result['success']) {
        downloadFacultyActivitySheetXlsFallback($payload, 'faculty_login_details.xlsx');
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename=faculty_login_details.xlsx');
    header('Content-Length: ' . filesize($result['path']));
    readfile($result['path']);
    exit();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Faculty - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/searchable-select.css">
    <style>
        .faculty-admin-page .navbar,
        .faculty-admin-page .container {
            max-width: none;
            width: 100%;
        }

        .faculty-admin-page {
            overflow-x: hidden;
        }

        .faculty-admin-page .navbar {
            padding: 0 32px;
        }

        .faculty-admin-page .container {
            padding: 20px 32px;
        }

        .faculty-admin-page .dashboard {
            align-items: flex-start;
            width: 100%;
        }

        .faculty-admin-page .sidebar {
            flex: 0 0 250px;
        }

        .faculty-admin-page .main-content {
            flex: 1 1 0;
            min-width: 0;
            width: auto;
            overflow: hidden;
        }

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

        .status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 86px;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-badge.active {
            background: #dcfce7;
            color: #166534;
        }

        .status-badge.inactive {
            background: #fee2e2;
            color: #b91c1c;
        }

        .mini-form {
            margin: 0;
        }

        .faculty-form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 14px;
            align-items: end;
        }

        .faculty-form-grid .form-group {
            margin-bottom: 0;
        }

        .faculty-form-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
        }

        .bulk-import-form {
            display: grid;
            grid-template-columns: minmax(220px, 1fr) auto;
            gap: 12px;
            align-items: end;
        }

        .bulk-import-panel {
            border: 2px solid #667eea;
            background: #f8faff;
            box-shadow: 0 10px 28px rgba(102, 126, 234, 0.18);
        }

        .bulk-import-form input[type="file"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            background: #fff;
        }

        .faculty-action-group {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }

        .edit-btn {
            display: inline-block;
            border: none;
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            color: #fff;
            background: #4f46e5;
            text-decoration: none;
        }

        .toggle-btn {
            border: none;
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            color: #fff;
        }

        .toggle-btn.activate {
            background: #16a34a;
        }

        .toggle-btn.deactivate {
            background: #ef4444;
        }

        .toggle-btn.delete {
            background: #991b1b;
        }

        .toggle-btn:disabled {
            background: #94a3b8;
            cursor: not-allowed;
        }

        .info-note {
            background: #eef3ff;
            color: #405089;
            border: 1px solid #d8e3ff;
            border-radius: 10px;
            padding: 14px 16px;
            margin: 20px 0;
        }

        .alert {
            border-radius: 10px;
            padding: 12px 14px;
            margin: 16px 0;
            font-weight: 600;
        }

        .alert.success {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .alert.error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .alert.warning {
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        .table-wrap {
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 10px 28px rgba(102, 126, 234, 0.12);
        }

        .faculty-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }

        .faculty-table th,
        .faculty-table td {
            padding: 10px 8px;
            border-bottom: 1px solid #edf1fb;
            text-align: left;
            vertical-align: top;
            font-size: 13px;
            overflow-wrap: anywhere;
            word-break: normal;
        }

        .faculty-table th {
            background: #667eea;
            color: #fff;
            position: sticky;
            top: 0;
            white-space: nowrap;
        }

        .faculty-table th:nth-child(1),
        .faculty-table td:nth-child(1) {
            width: 48px;
        }

        .faculty-table th:nth-child(2),
        .faculty-table td:nth-child(2) {
            width: 88px;
        }

        .faculty-table th:nth-child(3),
        .faculty-table td:nth-child(3) {
            width: 118px;
        }

        .faculty-table th:nth-child(4),
        .faculty-table td:nth-child(4) {
            width: 80px;
        }

        .faculty-table th:nth-child(5),
        .faculty-table td:nth-child(5) {
            width: 56px;
        }

        .faculty-table th:nth-child(6),
        .faculty-table td:nth-child(6) {
            width: 150px;
        }

        .faculty-table th:nth-child(7),
        .faculty-table td:nth-child(7),
        .faculty-table th:nth-child(8),
        .faculty-table td:nth-child(8) {
            width: 112px;
        }

        .faculty-table th:nth-child(9),
        .faculty-table td:nth-child(9),
        .faculty-table th:nth-child(10),
        .faculty-table td:nth-child(10) {
            width: 106px;
        }

        .faculty-table th:nth-child(11),
        .faculty-table td:nth-child(11) {
            width: 110px;
        }

        .faculty-table tbody tr:hover {
            background: #f8faff;
        }

        .faculty-table .status-badge {
            min-width: 0;
            width: 100%;
            padding: 6px 8px;
        }

        .faculty-table .faculty-action-group {
            display: grid;
            grid-template-columns: 1fr;
            gap: 8px;
        }

        .faculty-table .edit-btn,
        .faculty-table .toggle-btn {
            width: 100%;
            padding: 8px 6px;
            text-align: center;
        }

        .empty-box {
            background: #fff;
            border-radius: 12px;
            padding: 40px 24px;
            text-align: center;
            box-shadow: 0 10px 28px rgba(102, 126, 234, 0.12);
            color: #5d657f;
        }

        @media (max-width: 900px) {
            .faculty-admin-page .navbar,
            .faculty-admin-page .container {
                padding-left: 16px;
                padding-right: 16px;
            }

            .faculty-admin-page .dashboard {
                flex-direction: column;
            }

            .faculty-admin-page .sidebar {
                width: 100%;
                flex-basis: auto;
            }

            .toolbar input,
            .toolbar .btn {
                width: 100%;
            }

            .bulk-import-form {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="admin-panel-page faculty-admin-page">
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
            <?php $adminSidebarActive = 'faculty'; require __DIR__ . '/partials/admin-sidebar.php'; ?>

            <main class="main-content">
                <h2>Manage Faculty</h2>
                <p style="color: #5d657f; margin-top: 8px;">All faculty member details are loaded from local faculty accounts.</p>

                <div class="form-container bulk-import-panel" style="margin-top: 20px;">
                    <h3 style="margin-top:0;">Bulk Import Faculty</h3>
                    <p style="color:#5d657f; margin:0 0 14px;">Upload CSV or XLSX with columns: name, department, mobile, ext, email.</p>
                    <form method="POST" enctype="multipart/form-data" class="bulk-import-form">
                        <input type="hidden" name="bulk_import_faculty" value="1">
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="faculty_sheet">Faculty Sheet</label>
                            <input type="file" id="faculty_sheet" name="faculty_sheet" accept=".csv,.xlsx" required>
                        </div>
                        <button type="submit" class="btn">Import Faculty</button>
                    </form>
                </div>

                <div class="summary-grid">
                    <div class="summary-card">
                        <h4>Total Faculty Members</h4>
                        <div class="value"><?php echo $facultyCount; ?></div>
                    </div>
                    <div class="summary-card">
                        <h4>Data Source</h4>
                        <div class="value" style="font-size: 1.15rem;"><?php echo htmlspecialchars(ucfirst((string) ($syncStatus['status'] ?? 'unknown'))); ?></div>
                    </div>
                    <div class="summary-card">
                        <h4>Active Faculty</h4>
                        <div class="value"><?php echo $matchedActiveCount; ?></div>
                    </div>
                    <div class="summary-card">
                        <h4>Inactive Faculty</h4>
                        <div class="value"><?php echo $matchedInactiveCount; ?></div>
                    </div>
                    <div class="summary-card">
                        <h4>Faculty Online Now</h4>
                        <div class="value"><?php echo $onlineFacultyCount; ?></div>
                    </div>
                </div>

                <div class="info-note">
                    <?php echo htmlspecialchars((string) ($syncStatus['message'] ?? 'Faculty data source status unavailable.')); ?>
                </div>

                <?php if ($facultyMessage !== ''): ?>
                    <div class="alert success"><?php echo htmlspecialchars($facultyMessage); ?></div>
                <?php endif; ?>

                <?php if ($facultyError !== ''): ?>
                    <div class="alert error"><?php echo htmlspecialchars($facultyError); ?></div>
                <?php endif; ?>

                <?php if ($facultyWarning !== ''): ?>
                    <div class="alert warning"><?php echo htmlspecialchars($facultyWarning); ?></div>
                <?php endif; ?>

                <?php
                $formFaculty = $editFaculty ?: [
                    'id' => 0,
                    'full_name' => '',
                    'department' => '',
                    'phone' => '',
                    'faculty_ext' => '',
                    'email' => '',
                ];
                $currentDepartment = trim((string) ($formFaculty['department'] ?? ''));
                if ($currentDepartment !== '' && !in_array($currentDepartment, $departmentOptions, true)) {
                    $departmentOptions[] = $currentDepartment;
                    natcasesort($departmentOptions);
                }
                ?>
                <div class="form-container" id="facultyForm" style="margin-top: 20px;">
                    <h3 style="margin-top:0;"><?php echo $editFaculty ? 'Edit Faculty Member' : 'Create Faculty Member'; ?></h3>
                    <form method="POST" class="faculty-form-grid">
                        <input type="hidden" name="save_faculty" value="1">
                        <input type="hidden" name="user_id" value="<?php echo (int) ($formFaculty['id'] ?? 0); ?>">

                        <div class="form-group">
                            <label for="full_name">Name *</label>
                            <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars((string) ($formFaculty['full_name'] ?? '')); ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="department">Department *</label>
                            <select id="department" name="department" required data-searchable data-search-placeholder="Search department...">
                                <option value="">Select department</option>
                                <?php foreach ($departmentOptions as $departmentOption): ?>
                                    <option value="<?php echo htmlspecialchars($departmentOption); ?>" <?php echo $departmentOption === $currentDepartment ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($departmentOption); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="phone">Mobile</label>
                            <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars((string) ($formFaculty['phone'] ?? '')); ?>">
                        </div>

                        <div class="form-group">
                            <label for="faculty_ext">Ext</label>
                            <input type="text" id="faculty_ext" name="faculty_ext" value="<?php echo htmlspecialchars((string) ($formFaculty['faculty_ext'] ?? '')); ?>">
                        </div>

                        <div class="form-group">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars((string) ($formFaculty['email'] ?? '')); ?>">
                        </div>

                        <div class="faculty-form-actions">
                            <button type="submit" class="btn"><?php echo $editFaculty ? 'Update Faculty' : 'Create Faculty'; ?></button>
                            <?php if ($editFaculty): ?>
                                <a href="faculty.php#facultyForm" class="btn" style="width:auto; text-decoration:none; background:#64748b;">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <div class="toolbar">
                    <input type="text" id="facultySearch" placeholder="Search faculty by any detail...">
                    <a href="faculty.php?export=activity_xlsx" class="btn" style="width:auto; text-decoration:none;">Download Login Excel</a>
                </div>

                <?php if (empty($facultyDisplayRows) || empty($facultyColumns)): ?>
                    <div class="empty-box">
                        No local faculty records found. Use the Create Faculty Member form above to add faculty accounts.
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="faculty-table" id="facultyTable" data-faculty-search-table>
                            <thead>
                                <tr>
                                    <?php foreach ($facultyColumns as $column): ?>
                                        <th><?php echo htmlspecialchars(formatFacultyLabel($column)); ?></th>
                                    <?php endforeach; ?>
                                    <th>Account Status</th>
                                    <th>Live Status</th>
                                    <th>Last Login</th>
                                    <th>Last Seen</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($facultyDisplayRows as $index => $facultyDisplayItem): ?>
                                    <?php
                                    $facultyRow = $facultyDisplayItem['row'];
                                    $matchedUser = $facultyDisplayItem['matched_user'];
                                    $isActive = $matchedUser ? !empty($matchedUser['is_active']) : false;
                                    $liveBadge = facultyLiveBadge($matchedUser);
                                    ?>
                                    <tr>
                                        <?php foreach ($facultyColumns as $column): ?>
                                            <td><?php echo htmlspecialchars(facultyDisplayValue($facultyRow[$column] ?? '')); ?></td>
                                        <?php endforeach; ?>
                                        <td>
                                            <?php if ($matchedUser): ?>
                                                <span class="status-badge <?php echo $isActive ? 'active' : 'inactive'; ?>">
                                                    <?php echo $isActive ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="status-badge inactive">Not Linked</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo htmlspecialchars($liveBadge['class']); ?>">
                                                <?php echo htmlspecialchars($liveBadge['label']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars(formatFacultyTimestamp($matchedUser['last_login_at'] ?? null)); ?></td>
                                        <td><?php echo htmlspecialchars(formatFacultyTimestamp($matchedUser['last_seen_at'] ?? null)); ?></td>
                                        <td>
                                            <?php if ($matchedUser): ?>
                                                <div class="faculty-action-group">
                                                    <a class="edit-btn" href="faculty.php?edit_user_id=<?php echo (int) $matchedUser['id']; ?>#facultyForm">Edit</a>
                                                    <form method="POST" class="mini-form">
                                                        <input type="hidden" name="toggle_faculty_status" value="1">
                                                        <input type="hidden" name="user_id" value="<?php echo (int) $matchedUser['id']; ?>">
                                                        <input type="hidden" name="next_status" value="<?php echo $isActive ? 0 : 1; ?>">
                                                        <button
                                                            type="submit"
                                                            class="toggle-btn <?php echo $isActive ? 'deactivate' : 'activate'; ?>"
                                                            onclick="return confirm('Are you sure you want to <?php echo $isActive ? 'deactivate' : 'activate'; ?> this faculty account?');"
                                                        >
                                                            <?php echo $isActive ? 'Deactivate' : 'Activate'; ?>
                                                        </button>
                                                    </form>
                                                    <form method="POST" class="mini-form">
                                                        <input type="hidden" name="delete_faculty" value="1">
                                                        <input type="hidden" name="user_id" value="<?php echo (int) $matchedUser['id']; ?>">
                                                        <button
                                                            type="submit"
                                                            class="toggle-btn delete"
                                                            onclick="return confirm('Delete this local faculty account?');"
                                                        >
                                                            Delete
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php else: ?>
                                                <span style="color:#64748b;">No local login account</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

            </main>
        </div>
    </div>

    <script src="../assets/js/searchable-select.js"></script>
    <script>
        const facultySearch = document.getElementById('facultySearch');
        const facultyTables = document.querySelectorAll('[data-faculty-search-table]');

        if (facultySearch && facultyTables.length) {
            facultySearch.addEventListener('input', function () {
                const query = this.value.trim().toLowerCase();

                facultyTables.forEach(function (table) {
                    table.querySelectorAll('tbody tr').forEach(function (row) {
                        const text = (row.textContent || '').toLowerCase();
                        row.style.display = text.includes(query) ? '' : 'none';
                    });
                });
            });
        }
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
