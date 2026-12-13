<?php
if (defined('EVENT_MGMT_FEST_CONTEXT_BOOTSTRAPPED')) {
    return;
}
define('EVENT_MGMT_FEST_CONTEXT_BOOTSTRAPPED', true);

function ensureFestContextTables(mysqli $conn): void
{
    if (!tableExists($conn, 'event_fests')) {
        $conn->query(
            "CREATE TABLE event_fests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                fest_name VARCHAR(150) NOT NULL,
                fest_year VARCHAR(20) NOT NULL,
                display_name VARCHAR(180) NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_event_fests_name_year (fest_name, fest_year)
            )"
        );
    }

    if (tableExists($conn, 'events')) {
        ensureColumn($conn, 'events', 'fest_id', "INT NULL AFTER id");
    }

    if (tableExists($conn, 'registration_forms')) {
        ensureColumn($conn, 'registration_forms', 'fest_id', "INT NULL AFTER id");
    }

    normalizeLegacyFestName($conn);
    ensureLegacyFestForExistingData($conn);
}

function normalizeLegacyFestName(mysqli $conn): void
{
    if (!tableExists($conn, 'event_fests')) {
        return;
    }

    $conn->query(
        "UPDATE event_fests
         SET display_name = 'Techvyom'
         WHERE fest_name = 'Techvyom' AND fest_year = '2026'"
    );

    $conn->query(
        "UPDATE event_fests
         SET fest_name = 'Techvyom', display_name = 'Techvyom'
         WHERE fest_name LIKE 'Existing Data%'
            OR fest_name LIKE 'Existing Dat%'
            OR display_name LIKE 'Existing Data%'
            OR display_name LIKE 'Existing Dat%'"
    );

    $legacyResult = $conn->query(
        "SELECT id
         FROM event_fests
         WHERE fest_year = '2026'
           AND (
                fest_name IN ('Existing Data', 'Existing Dat')
                OR display_name IN ('Existing Data 2026', 'Existing Dat 2026')
                OR display_name LIKE 'Existing Data%'
                OR display_name LIKE 'Existing Dat%'
           )
         LIMIT 1"
    );
    $legacyRow = $legacyResult instanceof mysqli_result ? $legacyResult->fetch_assoc() : null;
    $legacyFestId = (int) ($legacyRow['id'] ?? 0);
    if ($legacyFestId <= 0) {
        return;
    }

    $targetResult = $conn->query("SELECT id FROM event_fests WHERE fest_name = 'Techvyom' AND fest_year = '2026' LIMIT 1");
    $targetRow = $targetResult instanceof mysqli_result ? $targetResult->fetch_assoc() : null;
    $targetFestId = (int) ($targetRow['id'] ?? 0);

    if ($targetFestId > 0 && $targetFestId !== $legacyFestId) {
        if (tableExists($conn, 'events') && columnExists($conn, 'events', 'fest_id')) {
            $conn->query("UPDATE events SET fest_id = {$targetFestId} WHERE fest_id = {$legacyFestId}");
        }

        if (tableExists($conn, 'registration_forms') && columnExists($conn, 'registration_forms', 'fest_id')) {
            $conn->query("UPDATE registration_forms SET fest_id = {$targetFestId} WHERE fest_id = {$legacyFestId}");
        }

        if ((int) ($_SESSION['current_fest_id'] ?? 0) === $legacyFestId) {
            $_SESSION['current_fest_id'] = $targetFestId;
        }

        $conn->query("DELETE FROM event_fests WHERE id = {$legacyFestId}");
        return;
    }

    $conn->query(
        "UPDATE event_fests
         SET fest_name = 'Techvyom', fest_year = '2026', display_name = 'Techvyom'
         WHERE id = {$legacyFestId}"
    );
}

function ensureLegacyFestForExistingData(mysqli $conn): void
{
    if (!tableExists($conn, 'event_fests') || !tableExists($conn, 'events') || !columnExists($conn, 'events', 'fest_id')) {
        return;
    }

    $unassignedResult = $conn->query("SELECT COUNT(*) AS total FROM events WHERE fest_id IS NULL");
    $unassignedRow = $unassignedResult instanceof mysqli_result ? $unassignedResult->fetch_assoc() : null;
    if ((int) ($unassignedRow['total'] ?? 0) <= 0) {
        return;
    }

    $festName = 'Techvyom';
    $festYear = '2026';
    $displayName = $festName;

    $stmt = $conn->prepare(
        "INSERT INTO event_fests (fest_name, fest_year, display_name, created_by)
         VALUES (?, ?, ?, NULL)
         ON DUPLICATE KEY UPDATE display_name = VALUES(display_name), is_active = 1"
    );
    if ($stmt) {
        $stmt->bind_param("sss", $festName, $festYear, $displayName);
        $stmt->execute();
        $stmt->close();
    }

    $lookup = $conn->prepare("SELECT id FROM event_fests WHERE fest_name = ? AND fest_year = ? LIMIT 1");
    if (!$lookup) {
        return;
    }

    $lookup->bind_param("ss", $festName, $festYear);
    $lookup->execute();
    $result = $lookup->get_result();
    $row = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
    $lookup->close();

    $legacyFestId = (int) ($row['id'] ?? 0);
    if ($legacyFestId <= 0) {
        return;
    }

    $conn->query("UPDATE events SET fest_id = {$legacyFestId} WHERE fest_id IS NULL");

    if (tableExists($conn, 'registration_forms') && columnExists($conn, 'registration_forms', 'fest_id')) {
        $conn->query(
            "UPDATE registration_forms rf
             LEFT JOIN events e ON e.id = rf.event_id
             SET rf.fest_id = COALESCE(e.fest_id, {$legacyFestId})
             WHERE rf.fest_id IS NULL"
        );
    }
}

function festCleanText(mixed $value, int $maxLength = 150): string
{
    $value = trim(preg_replace('/\s+/', ' ', (string) $value) ?? '');
    return substr($value, 0, $maxLength);
}

function allEventFests(mysqli $conn): array
{
    ensureFestContextTables($conn);
    $rows = [];
    $result = $conn->query("SELECT * FROM event_fests WHERE is_active = 1 ORDER BY created_at DESC, id DESC");

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = normalizeFestDisplayRow($row);
        }
    }

    return $rows;
}

function normalizeFestDisplayRow(array $fest): array
{
    $festName = strtolower(trim((string) ($fest['fest_name'] ?? '')));
    $displayName = strtolower(trim((string) ($fest['display_name'] ?? '')));

    if (
        str_starts_with($festName, 'existing data')
        || str_starts_with($festName, 'existing dat')
        || str_starts_with($displayName, 'existing data')
        || str_starts_with($displayName, 'existing dat')
    ) {
        $fest['fest_name'] = 'Techvyom';
        $fest['display_name'] = 'Techvyom';
    }

    return $fest;
}

function eventFestById(mysqli $conn, int $festId): ?array
{
    ensureFestContextTables($conn);
    if ($festId <= 0) {
        return null;
    }

    $stmt = $conn->prepare("SELECT * FROM event_fests WHERE id = ? AND is_active = 1 LIMIT 1");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("i", $festId);
    $stmt->execute();
    $result = $stmt->get_result();
    $fest = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
    $stmt->close();

    return is_array($fest) ? normalizeFestDisplayRow($fest) : null;
}

function currentEventFest(mysqli $conn): ?array
{
    $sessionFestId = (int) ($_SESSION['current_fest_id'] ?? 0);
    $fest = eventFestById($conn, $sessionFestId);
    if ($fest) {
        return $fest;
    }

    unset($_SESSION['current_fest_id']);
    return null;
}

function currentEventFestId(mysqli $conn): int
{
    $fest = currentEventFest($conn);
    return $fest ? (int) $fest['id'] : 0;
}

function handleFestContextPost(mysqli $conn): string
{
    ensureFestContextTables($conn);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return '';
    }

    if (isset($_POST['select_fest_context'])) {
        $festId = (int) ($_POST['fest_id'] ?? 0);
        if (eventFestById($conn, $festId)) {
            $_SESSION['current_fest_id'] = $festId;
            return 'Fest selected successfully.';
        }

        return 'Please select a valid fest.';
    }

    if (isset($_POST['create_fest_context'])) {
        $festName = festCleanText($_POST['fest_name'] ?? '', 150);
        $festYear = festCleanText($_POST['fest_year'] ?? '', 20);

        if ($festName === '' || $festYear === '') {
            return 'College fest name and year are required.';
        }

        $displayName = $festName . ' ' . $festYear;
        $createdBy = (int) ($_SESSION['user_id'] ?? 0);
        $stmt = $conn->prepare(
            "INSERT INTO event_fests (fest_name, fest_year, display_name, created_by)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE display_name = VALUES(display_name), is_active = 1"
        );

        if (!$stmt) {
            return 'Fest could not be created.';
        }

        $stmt->bind_param("sssi", $festName, $festYear, $displayName, $createdBy);
        $stmt->execute();
        $stmt->close();

        $lookup = $conn->prepare("SELECT id FROM event_fests WHERE fest_name = ? AND fest_year = ? LIMIT 1");
        if ($lookup) {
            $lookup->bind_param("ss", $festName, $festYear);
            $lookup->execute();
            $result = $lookup->get_result();
            $row = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
            $lookup->close();

            if ($row) {
                $_SESSION['current_fest_id'] = (int) $row['id'];
            }
        }

        return 'Fest created and selected successfully.';
    }

    return '';
}

function festScopeSql(mysqli $conn, string $alias = ''): string
{
    $festId = currentEventFestId($conn);
    if ($festId <= 0) {
        return '1 = 0';
    }

    $prefix = $alias !== '' ? str_replace('`', '``', $alias) . '.' : '';
    return $prefix . 'fest_id = ' . (int) $festId;
}

function festLabel(?array $fest): string
{
    if (!$fest) {
        return 'No fest selected';
    }

    $label = trim((string) ($fest['display_name'] ?? (($fest['fest_name'] ?? '') . ' ' . ($fest['fest_year'] ?? ''))));
    $labelKey = strtolower($label);

    if (str_starts_with($labelKey, 'existing data') || str_starts_with($labelKey, 'existing dat')) {
        return 'Techvyom';
    }

    return $label;
}

function adminFestBadge(mysqli $conn): string
{
    $fest = currentEventFest($conn);
    $label = festLabel($fest);
    $background = $fest ? 'rgba(255,255,255,0.18)' : 'rgba(255,255,255,0.12)';

    return '<span style="display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:999px;background:' . $background . ';color:#fff;font-weight:700;font-size:13px;white-space:nowrap;">Fest: ' . htmlspecialchars($label, ENT_QUOTES) . '</span>';
}
