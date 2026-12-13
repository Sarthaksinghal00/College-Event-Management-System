<?php
require_once '../includes/config.php';
require_once '../includes/student_api.php';
require_once '../includes/team_api.php';
require_once '../includes/fest_context.php';
requireAdmin();
ensureFestContextTables($conn);

header('X-Event-List-Version: inline-view-resolver-v2');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

$action = $_GET['action'] ?? 'list';
$eventsPage = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'events.php'));
$currentFest = currentEventFest($conn);
$currentFestId = currentEventFestId($conn);
$message = '';
$editableEvent = null;

function eventByIdForFest(mysqli $conn, int $eventId, int $festId): ?array
{
    if ($eventId <= 0 || $festId <= 0 || !tableExists($conn, 'events')) {
        return null;
    }

    $stmt = $conn->prepare("SELECT * FROM events WHERE id = ? AND fest_id = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("ii", $eventId, $festId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
    $stmt->close();

    return is_array($row) ? $row : null;
}

if (isset($_GET['download']) && $_GET['download'] === 'event_template') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=event_import_template.csv');
    echo "\xEF\xBB\xBF";
    echo "event_name,event_type,start_date,end_date,start_time,end_time,venue,team_size,description\n";
    echo "Poster Making,single,2026-05-01,2026-05-01,10:00,Onwards,Auditorium,1,Art competition\n";
    echo "Quiz Battle,team,2026-05-02,2026-05-02,11:00,13:00,Room 204,4,Team quiz event\n";
    exit();
}

if ($action === 'view') {
    $eventId = (int) ($_GET['id'] ?? 0);
    $eventCode = trim((string) ($_GET['code'] ?? ''));
    $eventName = trim((string) ($_GET['name'] ?? ''));
    $event = null;

    if ($eventId > 0) {
        $stmt = $conn->prepare("SELECT id FROM events WHERE id = ? AND fest_id = ? LIMIT 1");
        $stmt->bind_param("ii", $eventId, $currentFestId);
        $stmt->execute();
        $result = $stmt->get_result();
        $event = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
        $stmt->close();
    }

    if (!$event && $eventCode !== '') {
        $stmt = $conn->prepare("SELECT id FROM events WHERE event_id_unique = ? AND fest_id = ? LIMIT 1");
        $stmt->bind_param("si", $eventCode, $currentFestId);
        $stmt->execute();
        $result = $stmt->get_result();
        $event = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
        $stmt->close();
    }

    if (!$event && $eventName !== '') {
        $stmt = $conn->prepare("SELECT id FROM events WHERE event_name = ? AND fest_id = ? LIMIT 1");
        $stmt->bind_param("si", $eventName, $currentFestId);
        $stmt->execute();
        $result = $stmt->get_result();
        $event = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
        $stmt->close();
    }

    if ($event) {
        $targetUrl = appUrl('admin/event-detail.php')
            . '?id=' . (int) $event['id']
            . '&code=' . urlencode($eventCode !== '' ? $eventCode : (string) ($event['event_id_unique'] ?? ''))
            . '&name=' . urlencode($eventName !== '' ? $eventName : (string) ($event['event_name'] ?? ''));
        header('Location: ' . $targetUrl);
        exit();
    }

    header('Location: ' . $eventsPage . '?success=' . urlencode('Event detail not found. Please open it again from Event List.'));
    exit();
}

// Handle event creation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && $action == 'create' && isset($_POST['save_event'])) {
    $event_name = trim($_POST['event_name'] ?? '');
    $event_type = $_POST['event_type'] ?? 'single';
    $description = trim($_POST['description'] ?? '');
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $start_time = $_POST['start_time'] ?? '';
    $end_time_mode = $_POST['end_time_mode'] ?? 'time';
    $end_time = $end_time_mode === 'onwards' ? 'Onwards' : ($_POST['end_time'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $seat_capacity = 100;
    $team_size = intval($_POST['team_size'] ?? 1);

    if ($currentFestId <= 0) {
        $message = 'Please select or create a college fest from the dashboard first.';
    } elseif (empty($event_name) || empty($start_date)) {
        $message = 'Event name and start date are required';
    } else {
        // Generate unique event ID
        $event_id_unique = 'EVT-' . date('Ymd') . '-' . strtoupper(substr(md5(rand()), 0, 6));
        
        $query = "INSERT INTO events (fest_id, event_id_unique, event_name, event_type, description, start_date, end_date, start_time, end_time, location, seat_capacity, team_size, created_by) 
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("isssssssssiii", $currentFestId, $event_id_unique, $event_name, $event_type, $description, $start_date, $end_date, $start_time, $end_time, $location, $seat_capacity, $team_size, $_SESSION['user_id']);
        
        if ($stmt->execute()) {
            header("Location: " . $eventsPage . "?success=Event created successfully. Event ID: " . $event_id_unique);
            exit();
        } else {
            $message = 'Error creating event: ' . $conn->error;
        }
        $stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $action == 'edit' && isset($_POST['update_event'])) {
    $editEventId = (int) ($_POST['event_id'] ?? 0);
    $editableEvent = eventByIdForFest($conn, $editEventId, $currentFestId);
    $event_name = trim($_POST['event_name'] ?? '');
    $event_type = $_POST['event_type'] ?? 'single';
    $description = trim($_POST['description'] ?? '');
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $start_time = $_POST['start_time'] ?? '';
    $end_time_mode = $_POST['end_time_mode'] ?? 'time';
    $end_time = $end_time_mode === 'onwards' ? 'Onwards' : ($_POST['end_time'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $team_size = intval($_POST['team_size'] ?? 1);

    if (!$editableEvent) {
        $message = 'Event not found for editing.';
    } elseif (empty($event_name) || empty($start_date)) {
        $message = 'Event name and start date are required';
    } else {
        $query = "UPDATE events
                  SET event_name = ?, event_type = ?, description = ?, start_date = ?, end_date = ?, start_time = ?, end_time = ?, location = ?, team_size = ?
                  WHERE id = ? AND fest_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ssssssssiii", $event_name, $event_type, $description, $start_date, $end_date, $start_time, $end_time, $location, $team_size, $editEventId, $currentFestId);

        if ($stmt->execute()) {
            header("Location: " . $eventsPage . "?success=Event updated successfully");
            exit();
        } else {
            $message = 'Error updating event: ' . $conn->error;
        }
        $stmt->close();
    }
}

// Handle event deletion
if ($action == 'delete' && isset($_GET['id'])) {
    $event_id = intval($_GET['id']);
    $query = "DELETE FROM events WHERE id = ? AND fest_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $event_id, $currentFestId);
    
    if ($stmt->execute()) {
        header("Location: " . $eventsPage . "?success=Event deleted successfully");
        exit();
    }
    $stmt->close();
}

$success = $_GET['success'] ?? '';

if ($action === 'edit' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $editableEvent = eventByIdForFest($conn, (int) ($_GET['id'] ?? 0), $currentFestId);
    if (!$editableEvent) {
        header('Location: ' . $eventsPage . '?success=' . urlencode('Event not found for editing.'));
        exit();
    }
}

function eventCleanText(mixed $value, int $maxLength = 200): string
{
    $value = trim(preg_replace('/\s+/', ' ', (string) $value) ?? '');
    return substr($value, 0, $maxLength);
}

function eventImportHeaderKey(mixed $value): string
{
    $key = strtolower(trim((string) $value));
    $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? '';
    return trim($key, '_');
}

function eventImportValue(array $row, array $keys): string
{
    foreach ($keys as $key) {
        if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
            return trim((string) $row[$key]);
        }
    }

    return '';
}

function eventSpreadsheetColumnIndex(string $cellReference): int
{
    preg_match('/^[A-Z]+/i', $cellReference, $matches);
    $letters = strtoupper($matches[0] ?? '');
    $index = 0;

    for ($i = 0, $length = strlen($letters); $i < $length; $i++) {
        $index = ($index * 26) + (ord($letters[$i]) - 64);
    }

    return max(0, $index - 1);
}

function eventSpreadsheetRowsFromCsv(string $path): array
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

function eventSpreadsheetRowsFromXlsx(string $path): array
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
            $index = eventSpreadsheetColumnIndex((string) ($attributes['r'] ?? ''));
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

function eventSpreadsheetRows(string $path, string $fileName): array
{
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    if ($extension === 'csv') {
        return eventSpreadsheetRowsFromCsv($path);
    }

    if ($extension === 'xlsx') {
        return eventSpreadsheetRowsFromXlsx($path);
    }

    return [];
}

function eventNormalizeDate(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    if (is_numeric($value)) {
        $timestamp = ((int) $value - 25569) * 86400;
        return gmdate('Y-m-d', $timestamp);
    }

    $formats = ['Y-m-d', 'd-m-Y', 'd/m/Y', 'm/d/Y'];
    foreach ($formats as $format) {
        $date = DateTime::createFromFormat($format, $value);
        if ($date instanceof DateTime) {
            return $date->format('Y-m-d');
        }
    }

    $timestamp = strtotime($value);
    return $timestamp ? date('Y-m-d', $timestamp) : '';
}

function eventNormalizeTime(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    if (in_array(strtolower($value), ['onwards', 'onward', 'on wards', 'continue', 'continued'], true)) {
        return 'Onwards';
    }

    if (is_numeric($value) && (float) $value > 0 && (float) $value < 1) {
        return gmdate('H:i:s', (int) round((float) $value * 86400));
    }

    $timestamp = strtotime($value);
    return $timestamp ? date('H:i:s', $timestamp) : $value;
}

function eventNormalizeType(string $value): string
{
    $value = strtolower(trim($value));
    return str_contains($value, 'team') || str_contains($value, 'group') ? 'team' : 'single';
}

function eventUniqueId(): string
{
    return 'EVT-' . date('Ymd') . '-' . strtoupper(substr(md5((string) microtime(true) . random_int(1000, 9999)), 0, 6));
}

function eventExistsByName(mysqli $conn, string $eventName, int $festId = 0): bool
{
    $stmt = $conn->prepare("SELECT id FROM events WHERE event_name = ? AND fest_id = ? LIMIT 1");
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param("si", $eventName, $festId);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result instanceof mysqli_result && $result->num_rows > 0;
    $stmt->close();

    return $exists;
}

function importEventRows(mysqli $conn, array $sheetRows, int $createdBy, int $festId): array
{
    $summary = ['created' => 0, 'skipped' => 0];
    if ($festId <= 0) {
        $summary['skipped'] = max(0, count($sheetRows) - 1);
        return $summary;
    }

    $header = array_shift($sheetRows);
    if (!is_array($header)) {
        return $summary;
    }

    $headerMap = [];
    foreach ($header as $index => $label) {
        $key = eventImportHeaderKey($label);
        if ($key !== '') {
            $headerMap[$index] = $key;
        }
    }

    $stmt = $conn->prepare(
        "INSERT INTO events (fest_id, event_id_unique, event_name, event_type, description, start_date, end_date, start_time, end_time, location, seat_capacity, team_size, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        return $summary;
    }

    foreach ($sheetRows as $sheetRow) {
        $row = [];
        foreach ($headerMap as $index => $key) {
            $row[$key] = $sheetRow[$index] ?? '';
        }

        $eventName = eventCleanText(eventImportValue($row, ['event_name', 'name', 'title']), 150);
        $eventType = eventNormalizeType(eventImportValue($row, ['event_type', 'type']));
        $description = trim((string) eventImportValue($row, ['description', 'details']));
        $startDate = eventNormalizeDate(eventImportValue($row, ['start_date', 'date']));
        $endDate = eventNormalizeDate(eventImportValue($row, ['end_date']));
        $startTime = eventNormalizeTime(eventImportValue($row, ['start_time', 'time']));
        $endTime = eventNormalizeTime(eventImportValue($row, ['end_time', 'ending_time', 'finish_time', 'to_time']));
        $location = eventCleanText(eventImportValue($row, ['location', 'venue', 'event_location', 'event_venue', 'place', 'room']), 150);
        $seatCapacity = 100;
        $teamSize = max(1, (int) (eventImportValue($row, ['team_size', 'team_members', 'members']) ?: 1));

        if ($eventName === '' || $startDate === '' || eventExistsByName($conn, $eventName, $festId)) {
            $summary['skipped']++;
            continue;
        }

        if ($eventType !== 'team') {
            $teamSize = 1;
        }

        $eventIdUnique = eventUniqueId();
        $stmt->bind_param(
            "isssssssssiii",
            $festId,
            $eventIdUnique,
            $eventName,
            $eventType,
            $description,
            $startDate,
            $endDate,
            $startTime,
            $endTime,
            $location,
            $seatCapacity,
            $teamSize,
            $createdBy
        );
        if ($stmt->execute()) {
            $summary['created']++;
        } else {
            $summary['skipped']++;
        }
    }

    $stmt->close();

    return $summary;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_import_events'])) {
    $upload = $_FILES['event_sheet'] ?? null;

    if ($currentFestId <= 0) {
        $message = 'Please select or create a college fest from the dashboard first.';
    } elseif (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $message = 'Please choose a CSV or XLSX event sheet.';
    } else {
        $fileName = (string) ($upload['name'] ?? '');
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (!in_array($extension, ['csv', 'xlsx'], true)) {
            $message = 'Only CSV or XLSX event sheets are supported.';
        } elseif ($extension === 'xlsx' && !class_exists('ZipArchive')) {
            $message = 'XLSX import is not available on this server. Please upload CSV instead.';
        } elseif ($extension === 'xlsx' && !function_exists('simplexml_load_string')) {
            $message = 'XLSX import needs SimpleXML on this server. Please upload CSV instead.';
        } else {
            $rows = eventSpreadsheetRows((string) ($upload['tmp_name'] ?? ''), $fileName);

            if (count($rows) < 2) {
                $message = 'No event rows found in the uploaded sheet.';
            } else {
                $summary = importEventRows($conn, $rows, (int) ($_SESSION['user_id'] ?? 0), $currentFestId);
                header('Location: ' . $eventsPage . '?success=' . urlencode('Event sheet imported. Created: ' . (int) $summary['created'] . ', Skipped: ' . (int) $summary['skipped'] . '.'));
                exit();
            }
        }
    }
}

function eventFacultyLabels(mysqli $conn): array
{
    $labels = [];
    $result = $conn->query(
        "SELECT
            ef.event_id,
            COALESCE(NULLIF(u.full_name, ''), u.username) AS faculty_name,
            COALESCE(NULLIF(ef.role, ''), 'member') AS role_name
         FROM event_faculty ef
         INNER JOIN users u ON u.id = ef.faculty_id
         ORDER BY ef.event_id ASC, faculty_name ASC"
    );

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $eventId = (int) $row['event_id'];
            $labels[$eventId][] = $row['faculty_name'] . ' (' . $row['role_name'] . ')';
        }
    }

    return $labels;
}

function eventRegisteredCountsFromApi(mysqli $conn): array
{
    $counts = [];

    foreach (getStudentApiStudents() as $student) {
        $eventName = strtoupper(trim((string) ($student['event_name'] ?? '')));
        if ($eventName === '') {
            continue;
        }

        $phone = preg_replace('/\D+/', '', (string) ($student['phone'] ?? ''));
        $fallback = strtolower(trim((string) ($student['email'] ?? ''))) . '|' . strtolower(trim((string) ($student['student_id_unique'] ?? '')));
        $registrationKey = $phone !== '' ? $phone : $fallback;
        $counts[$eventName][$registrationKey] = true;
    }

    foreach (getTeamApiStudents() as $student) {
        $eventName = strtoupper(trim((string) ($student['event_name'] ?? '')));
        if ($eventName === '') {
            continue;
        }

        $phone = preg_replace('/\D+/', '', (string) ($student['phone'] ?? ''));
        $fallback = strtolower(trim((string) ($student['email'] ?? ''))) . '|' . strtolower(trim((string) ($student['student_id_unique'] ?? '')));
        $registrationKey = $phone !== '' ? $phone : $fallback;
        $counts[$eventName][$registrationKey] = true;
    }

    if (tableExists($conn, 'registration_submissions')) {
        $result = $conn->query(
            "SELECT event_name, email, mobile, roll_number
             FROM registration_submissions
             WHERE status <> 'cancelled'"
        );
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $eventName = strtoupper(trim((string) ($row['event_name'] ?? '')));
                if ($eventName === '') {
                    continue;
                }

                $phone = preg_replace('/\D+/', '', (string) ($row['mobile'] ?? ''));
                $fallback = strtolower(trim((string) ($row['email'] ?? ''))) . '|' . strtolower(trim((string) ($row['roll_number'] ?? '')));
                $registrationKey = $phone !== '' ? $phone : $fallback;
                $counts[$eventName][$registrationKey] = true;
            }
        }
    }

    return $counts;
}

function eventDefinitionsFromApi(): array
{
    $definitions = [];

    foreach (getStudentApiStudents() as $student) {
        $eventName = trim((string) ($student['event_name'] ?? ''));
        if ($eventName === '') {
            continue;
        }

        $eventKey = strtoupper($eventName);
        $phone = preg_replace('/\D+/', '', (string) ($student['phone'] ?? ''));
        $fallback = strtolower(trim((string) ($student['email'] ?? ''))) . '|' . strtolower(trim((string) ($student['student_id_unique'] ?? '')));
        $registrationKey = $phone !== '' ? $phone : $fallback;

        if (!isset($definitions[$eventKey])) {
            $definitions[$eventKey] = [
                'event_name' => $eventName,
                'event_type' => 'single',
                'team_size' => 1,
                'registered' => [],
            ];
        }

        $definitions[$eventKey]['registered'][$registrationKey] = true;
    }

    $teamRows = fetchApiJson(defined('TEAM_API_URL') ? TEAM_API_URL : '', 'team_api_rows');
    foreach ($teamRows as $team) {
        if (!is_array($team)) {
            continue;
        }

        $eventName = trim((string) ($team['event'] ?? ''));
        if ($eventName === '') {
            continue;
        }

        $members = isset($team['members']) && is_array($team['members']) ? $team['members'] : [];
        $eventKey = strtoupper($eventName);

        if (!isset($definitions[$eventKey])) {
            $definitions[$eventKey] = [
                'event_name' => $eventName,
                'event_type' => 'team',
                'team_size' => max(1, count($members)),
                'registered' => [],
            ];
        }

        $definitions[$eventKey]['event_type'] = 'team';
        $definitions[$eventKey]['team_size'] = max((int) $definitions[$eventKey]['team_size'], count($members), 1);

        foreach ($members as $member) {
            if (!is_array($member)) {
                continue;
            }

            $phone = preg_replace('/\D+/', '', (string) ($member['mobile'] ?? $member['phone'] ?? ''));
            $fallback = strtolower(trim((string) ($member['email'] ?? ''))) . '|' . strtolower(trim((string) ($member['roll_no'] ?? $member['student_id'] ?? '')));
            $registrationKey = $phone !== '' ? $phone : $fallback;
            $definitions[$eventKey]['registered'][$registrationKey] = true;
        }
    }

    return $definitions;
}

function syncMissingEventsFromApi(mysqli $conn, int $createdBy, int $festId = 0): int
{
    if (!tableExists($conn, 'events') || $festId <= 0) {
        return 0;
    }

    $definitions = eventDefinitionsFromApi();
    if ($definitions === []) {
        return 0;
    }

    $existing = [];
    $result = $conn->query("SELECT event_name FROM events WHERE fest_id = " . (int) $festId);
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $existing[strtoupper(trim((string) ($row['event_name'] ?? '')))] = true;
        }
    }

    $insertStmt = $conn->prepare(
        "INSERT INTO events (
            event_id_unique,
            fest_id,
            event_name,
            event_type,
            description,
            start_date,
            end_date,
            start_time,
            end_time,
            location,
            seat_capacity,
            registered_count,
            team_size,
            status,
            created_by,
            is_active
        ) VALUES (?, ?, ?, ?, ?, NULL, NULL, NULL, NULL, ?, ?, ?, ?, ?, ?, 1)"
    );

    if (!$insertStmt) {
        return 0;
    }

    $createdCount = 0;
    foreach ($definitions as $eventKey => $definition) {
        if (isset($existing[$eventKey])) {
            continue;
        }

        $eventIdUnique = 'EVT-AUTO-' . date('Ymd') . '-' . strtoupper(substr(sha1($eventKey), 0, 6));
        $eventName = (string) $definition['event_name'];
        $eventType = (string) $definition['event_type'];
        $description = 'Auto-imported from registration API. Update event details from the admin panel.';
        $location = '';
        $registeredCount = count($definition['registered'] ?? []);
        $seatCapacity = max(25, $registeredCount);
        $teamSize = max(1, (int) ($definition['team_size'] ?? 1));
        $status = 'Upcoming';

        $insertStmt->bind_param(
            "sissssiiisi",
            $eventIdUnique,
            $festId,
            $eventName,
            $eventType,
            $description,
            $location,
            $seatCapacity,
            $registeredCount,
            $teamSize,
            $status,
            $createdBy
        );

        if ($insertStmt->execute()) {
            $createdCount++;
            $existing[$eventKey] = true;
        }
    }

    $insertStmt->close();

    return $createdCount;
}

function buildEventListRows(mysqli $conn, array $eventRegistrationMap, array $eventFacultyMap, int $festId = 0): array
{
    $rows = [];
    $existingEventKeys = [];
    if ($festId <= 0) {
        return [];
    }

    $result = $conn->query("SELECT * FROM events WHERE fest_id = " . (int) $festId . " ORDER BY start_date DESC, id DESC");

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $eventKey = strtoupper(trim((string) ($row['event_name'] ?? '')));
            $existingEventKeys[$eventKey] = true;
            $row['is_api_only'] = false;
            $rows[] = $row;
        }
    }

    foreach (eventDefinitionsFromApi() as $eventKey => $definition) {
        if (isset($existingEventKeys[$eventKey])) {
            continue;
        }

        $registeredCount = count($definition['registered'] ?? []);
        $rows[] = [
            'id' => 0,
            'event_id_unique' => 'API-' . strtoupper(substr(sha1($eventKey), 0, 6)),
            'event_name' => $definition['event_name'],
            'event_type' => $definition['event_type'],
            'start_date' => '',
            'start_time' => '',
            'end_time' => '',
            'status' => 'API Only',
            'registered_count' => $registeredCount,
            'is_api_only' => true,
        ];
    }

    usort($rows, static function (array $a, array $b): int {
        $aDate = trim((string) ($a['start_date'] ?? ''));
        $bDate = trim((string) ($b['start_date'] ?? ''));

        if ($aDate === '' && $bDate === '') {
            return strcmp((string) ($a['event_name'] ?? ''), (string) ($b['event_name'] ?? ''));
        }

        if ($aDate === '') {
            return 1;
        }

        if ($bDate === '') {
            return -1;
        }

        return strcmp($bDate, $aDate);
    });

    return $rows;
}

function eventPageRefreshVersion(mysqli $conn, int $festId): string
{
    $versionData = [
        'events' => [],
        'event_faculty' => [],
        'registrations' => eventRegisteredCountsFromApi($conn),
    ];

    if (tableExists($conn, 'events')) {
        $result = $conn->query("SELECT * FROM events WHERE fest_id = " . (int) $festId . " ORDER BY id ASC");
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $versionData['events'][] = $row;
            }
        }
    }

    if (tableExists($conn, 'event_faculty')) {
        $result = $conn->query(
            "SELECT ef.*
             FROM event_faculty ef
             INNER JOIN events e ON e.id = ef.event_id
             WHERE e.fest_id = " . (int) $festId . "
             ORDER BY ef.event_id ASC, ef.faculty_id ASC"
        );
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $versionData['event_faculty'][] = $row;
            }
        }
    }

    return sha1(json_encode($versionData));
}

if (isset($_GET['poll']) && $_GET['poll'] === 'version') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'version' => eventPageRefreshVersion($conn, $currentFestId),
    ]);
    exit();
}

$autoImportedEvents = syncMissingEventsFromApi($conn, (int) ($_SESSION['user_id'] ?? 0), $currentFestId);
if ($autoImportedEvents > 0 && $success === '') {
    $success = $autoImportedEvents . ' event(s) imported automatically from the registration APIs.';
}

$eventFacultyMap = eventFacultyLabels($conn);
$eventRegistrationMap = eventRegisteredCountsFromApi($conn);
$eventListRows = buildEventListRows($conn, $eventRegistrationMap, $eventFacultyMap, $currentFestId);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $action == 'create' ? 'Create Event' : ($action == 'edit' ? 'Edit Event' : 'Event List'); ?> - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/searchable-select.css">
    <style>
        .events-toolbar {
            margin-bottom: 20px;
        }

        .events-table-wrap {
            overflow-x: auto;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 14px 34px rgba(102, 126, 234, 0.14);
        }

        .events-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1100px;
        }

        .events-table th,
        .events-table td {
            padding: 16px 14px;
            border-bottom: 1px solid #edf1fb;
            text-align: left;
            vertical-align: top;
        }

        .events-table th {
            background: linear-gradient(135deg, #6b7cff 0%, #5d74e7 100%);
            color: #fff;
            font-weight: 700;
            white-space: nowrap;
        }

        .events-table tbody tr:hover {
            background: #f8faff;
        }

        .events-table tbody tr.event-row-link {
            cursor: pointer;
        }

        .event-id-text {
            font-weight: 700;
            color: #2d3748;
            letter-spacing: 0.2px;
        }

        .event-name-text {
            font-weight: 700;
            color: #2d3748;
        }

        .type-chip-list,
        .faculty-chip-list {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .type-chip,
        .faculty-chip {
            display: inline-flex;
            align-items: center;
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.2;
        }

        .type-chip.single {
            background: #eef2ff;
            color: #4f46e5;
        }

        .type-chip.team {
            background: #e7f8ed;
            color: #1f7a42;
        }

        .faculty-chip {
            background: #f1f4fb;
            color: #42506b;
        }

        .meta-text {
            color: #5d657f;
            font-size: 13px;
            line-height: 1.45;
        }

        .time-stack {
            color: #2d3748;
            line-height: 1.5;
            white-space: nowrap;
        }

        .empty-faculty {
            color: #9aa3b2;
            font-size: 13px;
        }

        .bulk-import-panel {
            border: 2px solid #667eea;
            background: #f8faff;
            box-shadow: 0 10px 28px rgba(102, 126, 234, 0.18);
            margin-bottom: 20px;
        }

        .bulk-import-form {
            display: grid;
            grid-template-columns: minmax(220px, 1fr) auto;
            gap: 12px;
            align-items: end;
        }

        .bulk-import-form input[type="file"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            background: #fff;
        }

        .import-note {
            color: #64748b;
            font-size: 13px;
            line-height: 1.5;
            margin-top: 10px;
        }

        .end-time-controls {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 10px;
            align-items: center;
        }

        .end-time-mode {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            color: #5d657f;
            font-size: 13px;
        }

        .end-time-mode label {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin: 0;
            white-space: nowrap;
        }

        .template-link {
            color: #4f46e5;
            font-weight: 700;
            text-decoration: none;
        }

        .event-actions {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 8px;
        }

        .event-actions .action-btn {
            display: inline-block;
            text-decoration: none;
            margin-right: 0;
        }

        @media (max-width: 900px) {
            .bulk-import-form {
                grid-template-columns: 1fr;
            }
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
            <?php $adminSidebarActive = 'events'; require __DIR__ . '/partials/admin-sidebar.php'; ?>

            <main class="main-content">
                <h2><?php echo $action == 'create' ? 'Create New Event' : ($action == 'edit' ? 'Edit Event' : 'Event List'); ?></h2>

                <?php if (!empty($success)): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
                <?php endif; ?>

                <?php if (!empty($message)): ?>
                    <div class="alert alert-error"><?php echo htmlspecialchars($message); ?></div>
                <?php endif; ?>

                <div class="alert alert-success">
                    Current Fest: <?php echo htmlspecialchars($currentFest ? festLabel($currentFest) : 'No fest selected'); ?>
                    <?php if (!$currentFest): ?>
                        - open <a href="dashboard.php">Dashboard</a> to create or select a fest first.
                    <?php endif; ?>
                </div>

                <?php if ($action == 'create'): ?>
                    <div class="form-container bulk-import-panel">
                        <h3 style="margin-top:0;">Bulk Upload Events</h3>
                        <form method="POST" enctype="multipart/form-data" class="bulk-import-form">
                            <input type="hidden" name="bulk_import_events" value="1">
                            <div class="form-group" style="margin-bottom:0;">
                                <label for="event_sheet">Event Excel/CSV Sheet</label>
                                <input type="file" id="event_sheet" name="event_sheet" accept=".csv,.xlsx" required>
                            </div>
                            <button type="submit" class="btn">Import Events</button>
                        </form>
                        <p class="import-note">
                            Columns: event_name, event_type, start_date, end_date, start_time, end_time, location or venue, team_size, description. End time can be a time or Onwards.
                            <a class="template-link" href="<?php echo htmlspecialchars($eventsPage); ?>?action=create&download=event_template">Download sample CSV</a>
                        </p>
                    </div>

                <?php endif; ?>

                <?php if ($action == 'create' || $action == 'edit'): ?>
                    <div class="form-container">
                        <form method="POST" action="">
                            <?php if ($action == 'create'): ?>
                                <input type="hidden" name="save_event" value="1">
                            <?php else: ?>
                                <input type="hidden" name="update_event" value="1">
                                <input type="hidden" name="event_id" value="<?php echo (int) ($editableEvent['id'] ?? 0); ?>">
                            <?php endif; ?>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="event_name">Event Name *</label>
                                    <input type="text" id="event_name" name="event_name" value="<?php echo htmlspecialchars((string) ($_POST['event_name'] ?? ($editableEvent['event_name'] ?? ''))); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label for="event_type">Event Type *</label>
                                    <select id="event_type" name="event_type" required onchange="toggleTeamSize()" data-searchable data-search-placeholder="Search event types...">
                                        <?php $selectedEventType = (string) ($_POST['event_type'] ?? ($editableEvent['event_type'] ?? 'single')); ?>
                                        <option value="single" <?php echo $selectedEventType === 'single' ? 'selected' : ''; ?>>Single Event (Individual)</option>
                                        <option value="team" <?php echo $selectedEventType === 'team' ? 'selected' : ''; ?>>Team Event (Group)</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="start_date">Start Date *</label>
                                    <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars((string) ($_POST['start_date'] ?? ($editableEvent['start_date'] ?? ''))); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label for="end_date">End Date</label>
                                    <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars((string) ($_POST['end_date'] ?? ($editableEvent['end_date'] ?? ''))); ?>">
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="start_time">Start Time</label>
                                    <input type="time" id="start_time" name="start_time" value="<?php echo htmlspecialchars((string) ($_POST['start_time'] ?? ($editableEvent['start_time'] ?? ''))); ?>">
                                </div>
                                <div class="form-group">
                                    <label for="end_time">End Time</label>
                                    <div class="end-time-controls">
                                        <?php $selectedEndTime = (string) ($_POST['end_time'] ?? (((string) ($editableEvent['end_time'] ?? '')) === 'Onwards' ? '' : ($editableEvent['end_time'] ?? ''))); ?>
                                        <?php $selectedEndTimeMode = (string) ($_POST['end_time_mode'] ?? (((string) ($editableEvent['end_time'] ?? '')) === 'Onwards' ? 'onwards' : 'time')); ?>
                                        <input type="time" id="end_time" name="end_time" value="<?php echo htmlspecialchars($selectedEndTime); ?>">
                                        <div class="end-time-mode">
                                            <label>
                                                <input type="radio" name="end_time_mode" value="time" <?php echo $selectedEndTimeMode === 'time' ? 'checked' : ''; ?> onchange="toggleEndTimeMode()">
                                                Time
                                            </label>
                                            <label>
                                                <input type="radio" name="end_time_mode" value="onwards" <?php echo $selectedEndTimeMode === 'onwards' ? 'checked' : ''; ?> onchange="toggleEndTimeMode()">
                                                Onwards
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="location">Location / Venue</label>
                                    <input type="text" id="location" name="location" value="<?php echo htmlspecialchars((string) ($_POST['location'] ?? ($editableEvent['location'] ?? ''))); ?>">
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="team_size">Team Size (for Team Events)</label>
                                    <input type="number" id="team_size" name="team_size" value="<?php echo htmlspecialchars((string) ($_POST['team_size'] ?? ($editableEvent['team_size'] ?? '1'))); ?>" min="1" <?php echo $selectedEventType === 'team' ? '' : 'disabled'; ?>>
                                </div>
                            </div>

                            <div class="form-row full">
                                <div class="form-group">
                                    <label for="description">Description</label>
                                    <textarea id="description" name="description" rows="5"><?php echo htmlspecialchars((string) ($_POST['description'] ?? ($editableEvent['description'] ?? ''))); ?></textarea>
                                </div>
                            </div>

                            <div class="form-row">
                                <button type="submit" class="btn"><?php echo $action == 'edit' ? 'Update Event' : 'Create Event'; ?></button>
                                <a href="<?php echo htmlspecialchars($eventsPage); ?>" class="btn" style="text-align: center; text-decoration: none; background: #666;">Cancel</a>
                            </div>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="events-toolbar">
                        <a href="<?php echo htmlspecialchars($eventsPage); ?>?action=create" class="btn" style="display: inline-block; padding: 10px 20px; text-decoration: none; width: auto;">
                            + Create New Event
                        </a>
                    </div>

                    <div class="form-container bulk-import-panel">
                        <h3 style="margin-top:0;">Bulk Upload Events</h3>
                        <form method="POST" enctype="multipart/form-data" class="bulk-import-form">
                            <input type="hidden" name="bulk_import_events" value="1">
                            <div class="form-group" style="margin-bottom:0;">
                                <label for="event_sheet_list">Event Excel/CSV Sheet</label>
                                <input type="file" id="event_sheet_list" name="event_sheet" accept=".csv,.xlsx" required>
                            </div>
                            <button type="submit" class="btn">Import Events</button>
                        </form>
                        <p class="import-note">
                            Columns: event_name, event_type, start_date, end_date, start_time, end_time, location or venue, team_size, description. End time can be a time or Onwards.
                            <a class="template-link" href="<?php echo htmlspecialchars($eventsPage); ?>?download=event_template">Download sample CSV</a>
                        </p>
                    </div>

                    <div class="events-table-wrap">
                    <table class="events-table">
                        <thead>
                            <tr>
                                <th>Event ID</th>
                                <th>Event Name</th>
                                <th>Type</th>
                                <th>Start Date</th>
                                <th>Time</th>
                                <th>Judges / Faculty</th>
                                <th>Registered</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if (!empty($eventListRows)) {
                                foreach ($eventListRows as $row) {
                                    $status_class = 'badge-' . strtolower($row['status']);
                                    $eventTypeClass = $row['event_type'] == 'team' ? 'team' : 'single';
                                    $eventTypeLabel = $row['event_type'] == 'team' ? 'Team Event' : 'Single Event';
                                    $eventRegistrationKey = strtoupper(trim((string) ($row['event_name'] ?? '')));
                                    $registeredCount = isset($eventRegistrationMap[$eventRegistrationKey]) ? count($eventRegistrationMap[$eventRegistrationKey]) : (int) ($row['registered_count'] ?? 0);
                                    $startTime = trim((string) ($row['start_time'] ?? ''));
                                    $endTime = trim((string) ($row['end_time'] ?? ''));
                                    $facultyLabels = $eventFacultyMap[(int) $row['id']] ?? [];
                                    $isApiOnly = !empty($row['is_api_only']);
                                    $timeDisplay = "<span class='meta-text'>-</span>";

                                    if ($startTime !== '' && $endTime !== '') {
                                        $timeDisplay = "<div class='time-stack'>{$startTime}<br>to<br>{$endTime}</div>";
                                    } elseif ($startTime !== '') {
                                        $timeDisplay = "<div class='time-stack'>{$startTime}</div>";
                                    } elseif ($endTime !== '') {
                                        $timeDisplay = "<div class='time-stack'>{$endTime}</div>";
                                    }

                                    $facultyDisplay = "<span class='empty-faculty'>No faculty assigned</span>";
                                    if (!empty($facultyLabels)) {
                                        $chipHtml = '';
                                        foreach ($facultyLabels as $facultyLabel) {
                                            $chipHtml .= "<span class='faculty-chip'>" . htmlspecialchars($facultyLabel) . "</span>";
                                        }
                                        $facultyDisplay = "<div class='faculty-chip-list'>{$chipHtml}</div>";
                                    }

                                    $deleteUrl = $eventsPage . '?action=delete&id=' . (int) $row['id'];
                                    $editUrl = $eventsPage . '?action=edit&id=' . (int) $row['id'];
                                    $eventId = (int) $row['id'];
                                    $eventDetailUrl = 'event-detail.php?id=' . $eventId;
                                    $rowAttributes = $isApiOnly
                                        ? ''
                                        : " class='event-row-link' data-view-url='" . htmlspecialchars($eventDetailUrl, ENT_QUOTES) . "'";
                                    $actionHtml = $isApiOnly
                                        ? "<span class='meta-text'>Available from API only</span>"
                                        : "<div class='event-actions'>
                                                <a href='" . htmlspecialchars($eventDetailUrl, ENT_QUOTES) . "' class='action-btn view-btn js-row-action'>View</a>
                                                <a href='" . htmlspecialchars($editUrl, ENT_QUOTES) . "' class='action-btn edit-btn js-row-action'>Edit</a>
                                                <a href='" . htmlspecialchars($deleteUrl, ENT_QUOTES) . "' class='action-btn delete-btn js-row-action' onclick='event.stopPropagation(); return confirm(\"Are you sure?\")'>Delete</a>
                                            </div>";

                                    echo "<tr{$rowAttributes}>
                                        <td><span class='event-id-text'>{$row['event_id_unique']}</span></td>
                                        <td><span class='event-name-text'>{$row['event_name']}</span></td>
                                        <td><div class='type-chip-list'><span class='type-chip {$eventTypeClass}'>{$eventTypeLabel}</span></div></td>
                                        <td><span class='meta-text'>{$row['start_date']}</span></td>
                                        <td>{$timeDisplay}</td>
                                        <td>{$facultyDisplay}</td>
                                        <td>{$registeredCount}</td>
                                        <td><span class='badge {$status_class}'>{$row['status']}</span></td>
                                        <td>{$actionHtml}</td>
                                    </tr>";
                                }
                            } else {
                                echo "<tr><td colspan='9' style='text-align: center;'>No events found</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script src="../assets/js/searchable-select.js"></script>
    <script>
        let currentEventPageVersion = <?php echo json_encode(eventPageRefreshVersion($conn, $currentFestId)); ?>;

        document.addEventListener('click', function (event) {
            const row = event.target.closest('tr.event-row-link');
            if (!row || event.target.closest('.js-row-action')) {
                return;
            }

            const targetUrl = row.getAttribute('data-view-url');
            if (targetUrl) {
                window.location.href = targetUrl;
            }
        });

        function toggleTeamSize() {
            const eventType = document.getElementById('event_type').value;
            const teamSizeInput = document.getElementById('team_size');
            if (eventType === 'team') {
                teamSizeInput.disabled = false;
                if (!teamSizeInput.value || parseInt(teamSizeInput.value, 10) <= 1) {
                    teamSizeInput.value = 2;
                }
            } else {
                teamSizeInput.disabled = true;
                teamSizeInput.value = 1;
            }
        }

        function toggleEndTimeMode() {
            const endTimeInput = document.getElementById('end_time');
            const selectedMode = document.querySelector('input[name="end_time_mode"]:checked');
            if (!endTimeInput || !selectedMode) {
                return;
            }

            const isOnwards = selectedMode.value === 'onwards';
            endTimeInput.disabled = isOnwards;
            if (isOnwards) {
                endTimeInput.value = '';
            }
        }

        toggleTeamSize();
        toggleEndTimeMode();

        function checkForEventPageUpdates() {
            const active = document.activeElement;
            if (active && ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(active.tagName) !== -1) {
                return;
            }

            const url = new URL(window.location.href);
            url.searchParams.set('poll', 'version');

            fetch(url.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store'
            })
                .then(function (response) {
                    return response.ok ? response.json() : null;
                })
                .then(function (payload) {
                    if (!payload || !payload.success || !payload.version || payload.version === currentEventPageVersion) {
                        return;
                    }

                    currentEventPageVersion = payload.version;
                    window.location.reload();
                })
                .catch(function () {
                });
        }

        window.setInterval(checkForEventPageUpdates, 2000);
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
