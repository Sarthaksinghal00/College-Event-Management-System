<?php
if (defined('EVENT_MGMT_CONFIG_BOOTSTRAPPED')) {
    return;
}
define('EVENT_MGMT_CONFIG_BOOTSTRAPPED', true);

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

define('DB_SERVER', (getenv('DB_SERVER') !== false ? getenv('DB_SERVER') : 'localhost'));
define('DB_USERNAME', (getenv('DB_USERNAME') !== false ? getenv('DB_USERNAME') : ''));
define('DB_PASSWORD', (getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : ''));
define('DB_NAME', (getenv('DB_NAME') !== false ? getenv('DB_NAME') : 'event_management'));
define('FACULTY_API_URL', (getenv('FACULTY_API_URL') !== false ? getenv('FACULTY_API_URL') : ''));
define('STUDENT_API_URL', (getenv('STUDENT_API_URL') !== false ? getenv('STUDENT_API_URL') : ''));
define('TEAM_API_URL', (getenv('TEAM_API_URL') !== false ? getenv('TEAM_API_URL') : ''));
define('HOD_API_URL', (getenv('HOD_API_URL') !== false ? getenv('HOD_API_URL') : ''));
define('APP_BASE_URL', (getenv('APP_BASE_URL') !== false ? getenv('APP_BASE_URL') : 'http://localhost/cllgevent'));
define('EMAIL_PROVIDER', (getenv('EMAIL_PROVIDER') !== false ? getenv('EMAIL_PROVIDER') : 'smtp'));
define('EMAIL_FROM_EMAIL', (getenv('EMAIL_FROM_EMAIL') !== false ? getenv('EMAIL_FROM_EMAIL') : ''));
define('EMAIL_FROM_NAME', (getenv('EMAIL_FROM_NAME') !== false ? getenv('EMAIL_FROM_NAME') : 'College Event System'));
define('BREVO_API_KEY', (getenv('BREVO_API_KEY') !== false ? getenv('BREVO_API_KEY') : ''));
define('SMTP_HOST', (getenv('SMTP_HOST') !== false ? getenv('SMTP_HOST') : ''));
define('SMTP_PORT', (int) (getenv('SMTP_PORT') !== false ? getenv('SMTP_PORT') : 465));
define('SMTP_ENCRYPTION', (getenv('SMTP_ENCRYPTION') !== false ? getenv('SMTP_ENCRYPTION') : 'ssl'));
define('SMTP_USERNAME', (getenv('SMTP_USERNAME') !== false ? getenv('SMTP_USERNAME') : ''));
define('SMTP_PASSWORD', (getenv('SMTP_PASSWORD') !== false ? getenv('SMTP_PASSWORD') : ''));
define('INVITATION_EVENT_NAME', (getenv('INVITATION_EVENT_NAME') !== false ? getenv('INVITATION_EVENT_NAME') : ''));
define('INVITATION_EVENT_DATE', (getenv('INVITATION_EVENT_DATE') !== false ? getenv('INVITATION_EVENT_DATE') : ''));
define('INVITATION_EVENT_TIME', (getenv('INVITATION_EVENT_TIME') !== false ? getenv('INVITATION_EVENT_TIME') : ''));
define('INVITATION_EVENT_VENUE', (getenv('INVITATION_EVENT_VENUE') !== false ? getenv('INVITATION_EVENT_VENUE') : ''));
define('INVITATION_FEST_NAME', (getenv('INVITATION_FEST_NAME') !== false ? getenv('INVITATION_FEST_NAME') : ''));
define('INVITATION_SIGNATORY_NAME', (getenv('INVITATION_SIGNATORY_NAME') !== false ? getenv('INVITATION_SIGNATORY_NAME') : ''));
define('INVITATION_SIGNATORY_ROLE', (getenv('INVITATION_SIGNATORY_ROLE') !== false ? getenv('INVITATION_SIGNATORY_ROLE') : ''));
define('FACULTY_SCORE_TEMPLATE_PATH', (getenv('FACULTY_SCORE_TEMPLATE_PATH') !== false ? getenv('FACULTY_SCORE_TEMPLATE_PATH') : ''));
define('FINAL_RESULT_TEMPLATE_PATH', (getenv('FINAL_RESULT_TEMPLATE_PATH') !== false ? getenv('FINAL_RESULT_TEMPLATE_PATH') : ''));
define('APP_TIMEZONE', (getenv('APP_TIMEZONE') !== false ? getenv('APP_TIMEZONE') : 'UTC'));
date_default_timezone_set('UTC');

function appUrl(string $path = ''): string
{
    $baseUrl = rtrim((string) (defined('APP_BASE_URL') ? APP_BASE_URL : ''), '/');
    $path = ltrim($path, '/');

    return $baseUrl . ($path !== '' ? '/' . $path : '');
}

function renderSiteFooter(): void
{
    static $rendered = false;

    if ($rendered) {
        return;
    }

    $rendered = true;
    ?>
    <footer class="site-footer">
        <div class="site-footer__inner">
            <p>
                © 2026 SRMS CET · Event Management Portal · V1.0 ·
                Developed by
                <a href="https://sarthaksinghal.co.in" target="_blank" rel="noopener noreferrer">Sarthak Singhal MCA - 2year</a>
            </p>
            <p>Crafted for the Silver Jubilee Batch · Guided by MR Ankur Gupta (Asst Prof), SRMSCET Bareilly</p>
        </div>
    </footer>
    <?php
}

function configureRoleSessionName(): void {
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    $path = strtolower((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
    $script = strtolower((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $haystack = $path . ' ' . $script;

    if (strpos($haystack, '/admin/') !== false || strpos($haystack, 'admin-access.php') !== false) {
        session_name('EVENTMGMTADMIN');
        return;
    }

    if (strpos($haystack, '/faculty/') !== false || strpos($haystack, 'faculty-access.php') !== false || strpos($haystack, 'faculty_session_ping.php') !== false) {
        session_name('EVENTMGMTFACULTY');
        return;
    }

    if (strpos($haystack, '/student/') !== false || strpos($haystack, 'student-access.php') !== false) {
        session_name('EVENTMGMTSTUDENT');
        return;
    }

    session_name('EVENTMGMTMAIN');
}

function configureSessionStorage() {
    $sessionPath = __DIR__ . '/../storage/sessions';

    if (!is_dir($sessionPath)) {
        @mkdir($sessionPath, 0777, true);
    }

    if (is_dir($sessionPath) && is_writable($sessionPath)) {
        session_save_path($sessionPath);
        ini_set('session.save_path', $sessionPath);
    }
}

function configureSessionCookieScope(): void {
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    $basePath = (string) parse_url((string) (defined('APP_BASE_URL') ? APP_BASE_URL : ''), PHP_URL_PATH);
    $basePath = '/' . trim($basePath, '/');
    if ($basePath === '/') {
        $basePath = '/';
    }

    $cookieParams = session_get_cookie_params();
    session_set_cookie_params([
        'lifetime' => (int) ($cookieParams['lifetime'] ?? 0),
        'path' => $basePath,
        'domain' => (string) ($cookieParams['domain'] ?? ''),
        'secure' => !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function compatibilityBootstrapStatePath(): string {
    return __DIR__ . '/../storage/cache/bootstrap_state.json';
}

function compatibilityBootstrapShouldRun(int $ttlSeconds = 300): bool {
    $path = compatibilityBootstrapStatePath();
    $directory = dirname($path);

    if (!is_dir($directory)) {
        @mkdir($directory, 0777, true);
    }

    if (!is_file($path)) {
        return true;
    }

    return (time() - (int) @filemtime($path)) > $ttlSeconds;
}

function compatibilityBootstrapMarkRun(): void {
    $path = compatibilityBootstrapStatePath();
    $directory = dirname($path);

    if (!is_dir($directory)) {
        @mkdir($directory, 0777, true);
    }

    @file_put_contents($path, json_encode(['ran_at' => gmdate('c')]));
}

function tableExists(mysqli $conn, string $table): bool {
    $table = $conn->real_escape_string($table);
    $result = $conn->query("SHOW TABLES LIKE '{$table}'");

    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function columnExists(mysqli $conn, string $table, string $column): bool {
    if (!tableExists($conn, $table)) {
        return false;
    }

    $table = str_replace('`', '``', $table);
    $column = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");

    return $result instanceof mysqli_result && $result->num_rows > 0;
}
function ensureColumn(mysqli $conn, string $table, string $column, string $definition): void {
    if (!columnExists($conn, $table, $column)) {
        $table = str_replace('`', '``', $table);
        $column = str_replace('`', '``', $column);

        $sql = "ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}";
        
        if (!$conn->query($sql)) {
            error_log("MySQL Error while adding column '{$column}' to '{$table}': " . $conn->error);
        }
    }
}
function syncRegisteredEventCounts(mysqli $conn): void {
    if (!tableExists($conn, 'events') || !tableExists($conn, 'event_registrations') || !columnExists($conn, 'events', 'registered_count')) {
        return;
    }

    $conn->query(
        "UPDATE events e
         LEFT JOIN (
             SELECT event_id, COUNT(*) AS total
             FROM event_registrations
             WHERE status <> 'cancelled'
             GROUP BY event_id
         ) er ON er.event_id = e.id
         SET e.registered_count = COALESCE(er.total, 0)"
    );
}

function alignTimerClock(mysqli $conn): void {
    $serverNowResult = $conn->query("SELECT UNIX_TIMESTAMP(NOW()) AS server_now");
    $serverNowRow = $serverNowResult instanceof mysqli_result ? $serverNowResult->fetch_assoc() : null;
    $serverNow = isset($serverNowRow['server_now']) ? (int) $serverNowRow['server_now'] : time();
    $offsetSeconds = $serverNow - time();

    $conn->query("SET time_zone = '+00:00'");

    if (!tableExists($conn, 'judgments') || abs($offsetSeconds) < 60) {
        return;
    }

    if (!columnExists($conn, 'judgments', 'timer_started_at') || !columnExists($conn, 'judgments', 'timer_ends_at') || !columnExists($conn, 'judgments', 'status')) {
        return;
    }

    if (!tableExists($conn, 'events') || !columnExists($conn, 'events', 'evaluation_duration_seconds')) {
        return;
    }

    $offsetSeconds = (int) $offsetSeconds;
    $conn->query(
        "UPDATE judgments j
         LEFT JOIN events e ON e.id = j.event_id
         SET j.timer_started_at = FROM_UNIXTIME(UNIX_TIMESTAMP(j.timer_started_at) - ({$offsetSeconds})),
             j.timer_ends_at = FROM_UNIXTIME(UNIX_TIMESTAMP(j.timer_ends_at) - ({$offsetSeconds}))
         WHERE j.status = 'active'
           AND j.timer_started_at IS NOT NULL
           AND j.timer_ends_at IS NOT NULL
           AND TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), j.timer_ends_at) > GREATEST(COALESCE(e.evaluation_duration_seconds, 300) + 600, 3600)"
    );
}

function bootstrapDatabaseCompatibility(mysqli $conn): void {
    $scoreEntryGraceSeconds = 60;

    if (tableExists($conn, 'users')) {
        ensureColumn($conn, 'users', 'phone', "VARCHAR(20) NULL AFTER department");
        ensureColumn($conn, 'users', 'last_login_at', "DATETIME NULL AFTER is_active");
        ensureColumn($conn, 'users', 'last_seen_at', "DATETIME NULL AFTER last_login_at");
        ensureColumn($conn, 'users', 'session_token', "VARCHAR(100) NULL AFTER last_seen_at");
        ensureColumn($conn, 'users', 'login_password_expires_at', "DATETIME NULL AFTER session_token");
        ensureColumn($conn, 'users', 'current_login_password', "VARCHAR(20) NULL AFTER login_password_expires_at");
    }

    if (!tableExists($conn, 'faculty_activity_logs')) {
        $conn->query(
            "CREATE TABLE faculty_activity_logs (
                id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                faculty_id INT NOT NULL,
                username VARCHAR(120) NULL,
                full_name VARCHAR(200) NULL,
                department VARCHAR(200) NULL,
                session_token VARCHAR(100) NULL,
                login_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_seen_at DATETIME NULL,
                logout_at DATETIME NULL,
                status VARCHAR(40) NOT NULL DEFAULT 'logged_in',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_faculty_activity_faculty (faculty_id),
                INDEX idx_faculty_activity_token (session_token)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }

    if (!tableExists($conn, 'faculty_email_logs')) {
        $conn->query(
            "CREATE TABLE faculty_email_logs (
                id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                faculty_id INT NOT NULL,
                event_id INT NULL,
                assignment_id INT NULL,
                email_type VARCHAR(40) NOT NULL,
                recipient_email VARCHAR(200) NULL,
                login_password VARCHAR(20) NULL,
                subject VARCHAR(255) NULL,
                status VARCHAR(40) NOT NULL DEFAULT 'sent',
                sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_faculty_email_logs_faculty (faculty_id),
                INDEX idx_faculty_email_logs_event (event_id),
                INDEX idx_faculty_email_logs_type (email_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }

    if (!tableExists($conn, 'event_student_coordinators')) {
        $conn->query(
            "CREATE TABLE event_student_coordinators (
                id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                event_id INT NOT NULL,
                coordinator_name VARCHAR(200) NOT NULL DEFAULT '',
                branch VARCHAR(120) NOT NULL DEFAULT '',
                mobile VARCHAR(30) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_event_student_coordinator (event_id),
                INDEX idx_event_student_coordinators_event (event_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } else {
        ensureColumn($conn, 'event_student_coordinators', 'coordinator_name', "VARCHAR(200) NOT NULL DEFAULT '' AFTER event_id");
        ensureColumn($conn, 'event_student_coordinators', 'branch', "VARCHAR(120) NOT NULL DEFAULT '' AFTER coordinator_name");
        ensureColumn($conn, 'event_student_coordinators', 'mobile', "VARCHAR(30) NOT NULL DEFAULT '' AFTER branch");
    }

    if (tableExists($conn, 'events')) {
        ensureColumn($conn, 'events', 'registered_count', "INT NOT NULL DEFAULT 0 AFTER seat_capacity");
        ensureColumn($conn, 'events', 'evaluation_enabled', "TINYINT(1) NOT NULL DEFAULT 1 AFTER team_size");
        ensureColumn($conn, 'events', 'evaluation_max_score', "DECIMAL(10,2) NOT NULL DEFAULT 100.00 AFTER evaluation_enabled");
        ensureColumn($conn, 'events', 'evaluation_duration_seconds', "INT NOT NULL DEFAULT 300 AFTER evaluation_max_score");
        ensureColumn($conn, 'events', 'evaluation_min_registrations', "INT NOT NULL DEFAULT 5 AFTER evaluation_duration_seconds");
        ensureColumn($conn, 'events', 'evaluation_score_count', "INT NOT NULL DEFAULT 2 AFTER evaluation_duration_seconds");
        ensureColumn($conn, 'events', 'evaluation_score_label_1', "VARCHAR(100) NULL AFTER evaluation_score_count");
        ensureColumn($conn, 'events', 'evaluation_score_label_2', "VARCHAR(100) NULL AFTER evaluation_score_label_1");
        ensureColumn($conn, 'events', 'evaluation_score_label_3', "VARCHAR(100) NULL AFTER evaluation_score_label_2");
        ensureColumn($conn, 'events', 'evaluation_score_label_4', "VARCHAR(100) NULL AFTER evaluation_score_label_3");
        ensureColumn($conn, 'events', 'evaluation_score_label_5', "VARCHAR(100) NULL AFTER evaluation_score_label_4");
        ensureColumn($conn, 'events', 'evaluation_score_max_1', "DECIMAL(10,2) NOT NULL DEFAULT 100.00 AFTER evaluation_score_label_5");
        ensureColumn($conn, 'events', 'evaluation_score_max_2', "DECIMAL(10,2) NOT NULL DEFAULT 100.00 AFTER evaluation_score_max_1");
        ensureColumn($conn, 'events', 'evaluation_score_max_3', "DECIMAL(10,2) NOT NULL DEFAULT 100.00 AFTER evaluation_score_max_2");
        ensureColumn($conn, 'events', 'evaluation_score_max_4', "DECIMAL(10,2) NOT NULL DEFAULT 100.00 AFTER evaluation_score_max_3");
        ensureColumn($conn, 'events', 'evaluation_score_max_5', "DECIMAL(10,2) NOT NULL DEFAULT 100.00 AFTER evaluation_score_max_4");

        $conn->query(
            "UPDATE events
             SET evaluation_score_label_1 = COALESCE(NULLIF(evaluation_score_label_1, ''), 'Score 1'),
                 evaluation_score_label_2 = COALESCE(NULLIF(evaluation_score_label_2, ''), 'Score 2'),
                 evaluation_score_label_3 = COALESCE(NULLIF(evaluation_score_label_3, ''), 'Score 3'),
                 evaluation_score_label_4 = COALESCE(NULLIF(evaluation_score_label_4, ''), 'Score 4'),
                 evaluation_score_label_5 = COALESCE(NULLIF(evaluation_score_label_5, ''), 'Score 5'),
                 evaluation_score_max_1 = CASE WHEN evaluation_score_max_1 <= 0 THEN COALESCE(NULLIF(evaluation_max_score, 0), 100.00) ELSE evaluation_score_max_1 END,
                 evaluation_score_max_2 = CASE WHEN evaluation_score_max_2 <= 0 THEN COALESCE(NULLIF(evaluation_max_score, 0), 100.00) ELSE evaluation_score_max_2 END,
                 evaluation_score_max_3 = CASE WHEN evaluation_score_max_3 <= 0 THEN COALESCE(NULLIF(evaluation_max_score, 0), 100.00) ELSE evaluation_score_max_3 END,
                 evaluation_score_max_4 = CASE WHEN evaluation_score_max_4 <= 0 THEN COALESCE(NULLIF(evaluation_max_score, 0), 100.00) ELSE evaluation_score_max_4 END,
                 evaluation_score_max_5 = CASE WHEN evaluation_score_max_5 <= 0 THEN COALESCE(NULLIF(evaluation_max_score, 0), 100.00) ELSE evaluation_score_max_5 END"
        );
    }

    if (tableExists($conn, 'event_registrations')) {
        ensureColumn($conn, 'event_registrations', 'team_name', "VARCHAR(120) NULL AFTER student_id");
    }

    if (tableExists($conn, 'event_faculty')) {
        ensureColumn($conn, 'event_faculty', 'is_view_allowed', "TINYINT(1) NOT NULL DEFAULT 0 AFTER role");
    }

    if (tableExists($conn, 'judgments')) {
        ensureColumn($conn, 'judgments', 'faculty_id', "INT NULL AFTER event_id");
        ensureColumn($conn, 'judgments', 'participant_name', "VARCHAR(200) NULL AFTER participant_id");
        ensureColumn($conn, 'judgments', 'participant_code', "VARCHAR(100) NULL AFTER participant_name");
        ensureColumn($conn, 'judgments', 'team_name', "VARCHAR(120) NULL AFTER participant_code");
     ensureColumn($conn, 'judgments', 'created_date', "TIMESTAMP NULL DEFAULT NULL");

ensureColumn($conn, 'judgments', 'created_at', "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
        ensureColumn($conn, 'judgments', 'score_1', "DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER participant_name");
        ensureColumn($conn, 'judgments', 'score_2', "DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER score_1");
        ensureColumn($conn, 'judgments', 'score_3', "DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER score_2");
        ensureColumn($conn, 'judgments', 'score_4', "DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER score_3");
        ensureColumn($conn, 'judgments', 'score_5', "DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER score_4");
        ensureColumn($conn, 'judgments', 'max_score', "DECIMAL(10,2) NOT NULL DEFAULT 100.00 AFTER score");
        ensureColumn($conn, 'judgments', 'timer_started_at', "DATETIME NULL AFTER max_score");
        ensureColumn($conn, 'judgments', 'timer_ends_at', "DATETIME NULL AFTER timer_started_at");
        ensureColumn($conn, 'judgments', 'status', "VARCHAR(30) NOT NULL DEFAULT 'draft' AFTER timer_ends_at");
        ensureColumn($conn, 'judgments', 'locked_at', "DATETIME NULL AFTER status");

        if (columnExists($conn, 'judgments', 'judge_id')) {
            $conn->query("UPDATE judgments SET faculty_id = judge_id WHERE faculty_id IS NULL AND judge_id IS NOT NULL");
        }

        if (columnExists($conn, 'judgments', 'participant_id') && tableExists($conn, 'students')) {
            $conn->query(
                "UPDATE judgments j
                 LEFT JOIN students s ON s.id = j.participant_id
                 SET j.participant_name = COALESCE(j.participant_name, s.full_name)
                 WHERE j.participant_name IS NULL"
            );
        }

        if (columnExists($conn, 'judgments', 'created_date')) {
            $conn->query("UPDATE judgments SET created_at = created_date WHERE created_at IS NULL AND created_date IS NOT NULL");
        }

        if (tableExists($conn, 'events')) {
            $conn->query(
                "UPDATE judgments j
                 LEFT JOIN events e ON e.id = j.event_id
                 SET j.max_score = COALESCE(NULLIF(j.max_score, 0), e.evaluation_max_score, 100.00)
                 WHERE j.max_score IS NULL OR j.max_score = 0"
            );
        }

        $conn->query(
            "UPDATE judgments
             SET status = CASE
                 WHEN LOWER(COALESCE(status, '')) = 'absent'
                    THEN 'absent'
                 WHEN timer_started_at IS NOT NULL
                      AND timer_ends_at IS NOT NULL
                      AND DATE_ADD(timer_ends_at, INTERVAL {$scoreEntryGraceSeconds} SECOND) > NOW()
                     THEN 'active'
                 WHEN locked_at IS NOT NULL
                      OR (timer_ends_at IS NOT NULL AND DATE_ADD(timer_ends_at, INTERVAL {$scoreEntryGraceSeconds} SECOND) <= NOW())
                     THEN 'locked'
                 ELSE 'draft'
             END"
        );

        $conn->query(
            "UPDATE judgments
             SET locked_at = COALESCE(locked_at, DATE_ADD(timer_ends_at, INTERVAL {$scoreEntryGraceSeconds} SECOND), NOW())
             WHERE timer_ends_at IS NOT NULL
               AND DATE_ADD(timer_ends_at, INTERVAL {$scoreEntryGraceSeconds} SECOND) <= NOW()
               AND status = 'locked'
               AND locked_at IS NULL"
        );

        $conn->query(
            "UPDATE judgments
             SET score_1 = score
             WHERE score_1 = 0 AND score IS NOT NULL AND score <> 0"
        );
    }

   if (tableExists($conn, 'contact_messages')) {

    ensureColumn($conn, 'contact_messages', 'status', "VARCHAR(50) NULL");
    ensureColumn($conn, 'contact_messages', 'is_read', "TINYINT(1) NOT NULL DEFAULT 0");

    if (columnExists($conn, 'contact_messages', 'status')) {
        $conn->query(
            "UPDATE contact_messages
             SET is_read = CASE 
                 WHEN status IN ('read', 'replied') THEN 1
                 ELSE 0 
             END"
        );
    }
}
    

    syncRegisteredEventCounts($conn);
}

configureRoleSessionName();
configureSessionStorage();
configureSessionCookieScope();

// Create connection
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    die("Database Error: " . $e->getMessage());
}

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset to UTF-8
$conn->set_charset("utf8mb4");
alignTimerClock($conn);

if (compatibilityBootstrapShouldRun()) {
    bootstrapDatabaseCompatibility($conn);
    compatibilityBootstrapMarkRun();
}

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Function to check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

// Function to check if user is admin
function isAdmin() {
    return isLoggedIn() && $_SESSION['role'] == 'admin';
}

// Function to check if user is faculty
function isFaculty() {
    return isLoggedIn() && $_SESSION['role'] == 'faculty';
}

function generateSessionToken(): string {
    try {
        return bin2hex(random_bytes(24));
    } catch (Throwable $exception) {
        return sha1(uniqid((string) mt_rand(), true));
    }
}

function markFacultySessionLogin(mysqli $conn, int $userId, string $sessionToken): void {
    if ($userId <= 0 || !tableExists($conn, 'users')) {
        return;
    }

    $stmt = $conn->prepare(
        "UPDATE users
         SET last_login_at = UTC_TIMESTAMP(),
             last_seen_at = UTC_TIMESTAMP(),
             session_token = ?
         WHERE id = ? AND role = 'faculty'"
    );
    if ($stmt) {
        $stmt->bind_param("si", $sessionToken, $userId);
        $stmt->execute();
        $stmt->close();
    }
}

function clearFacultySession(mysqli $conn, int $userId, ?string $sessionToken = null): void {
    if ($userId <= 0 || !tableExists($conn, 'users')) {
        return;
    }

    if ($sessionToken !== null && $sessionToken !== '') {
        $stmt = $conn->prepare(
            "UPDATE users
             SET session_token = NULL
             WHERE id = ? AND role = 'faculty' AND session_token = ?"
        );
        if ($stmt) {
            $stmt->bind_param("is", $userId, $sessionToken);
            $stmt->execute();
            $stmt->close();
        }
        return;
    }

    $stmt = $conn->prepare(
        "UPDATE users
         SET session_token = NULL
         WHERE id = ? AND role = 'faculty'"
    );
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
    }
}

function facultyAccountSnapshot(mysqli $conn, int $userId): ?array {
    if ($userId <= 0 || !tableExists($conn, 'users')) {
        return null;
    }

    $stmt = $conn->prepare(
        "SELECT id, role, is_active, session_token, last_login_at, last_seen_at
         FROM users
         WHERE id = ?
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
    $stmt->close();

    return $row ?: null;
}

function facultyTouchSession(mysqli $conn, int $userId, int $activityLogId = 0): void {
    if ($userId <= 0 || !tableExists($conn, 'users')) {
        return;
    }

    $stmt = $conn->prepare(
        "UPDATE users
         SET last_seen_at = UTC_TIMESTAMP()
         WHERE id = ? AND role = 'faculty'"
    );
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
    }

    facultyActivityLogTouch($conn, $activityLogId, $userId);
}

function facultyIsOnline(array $row, int $windowSeconds = 90): bool {
    $lastSeen = trim((string) ($row['last_seen_at'] ?? ''));
    $sessionToken = trim((string) ($row['session_token'] ?? ''));

    if ($lastSeen === '' || $sessionToken === '') {
        return false;
    }

    $lastSeenTs = strtotime($lastSeen . ' UTC');
    if ($lastSeenTs === false) {
        return false;
    }

    return (time() - $lastSeenTs) <= $windowSeconds;
}

function appDisplayTimezone(): DateTimeZone {
    static $tz = null;

    if ($tz instanceof DateTimeZone) {
        return $tz;
    }

    $tz = new DateTimeZone(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Asia/Kolkata');
    return $tz;
}

function formatUtcTimestampToAppTimezone(?string $timestamp, string $format = 'd-m-Y h:i:s A'): string
{
    $timestamp = trim((string) $timestamp);
    if ($timestamp === '') {
        return '-';
    }

    try {
        $date = new DateTime($timestamp, new DateTimeZone('UTC'));
        $date->setTimezone(appDisplayTimezone());
        return $date->format($format);
    } catch (Throwable $exception) {
        return $timestamp;
    }
}

function facultyActivityLogStart(mysqli $conn, array $user, string $sessionToken): int
{
    if (!tableExists($conn, 'faculty_activity_logs')) {
        return 0;
    }

    $facultyId = (int) ($user['id'] ?? 0);
    if ($facultyId <= 0) {
        return 0;
    }

    $username = (string) ($user['username'] ?? '');
    $fullName = (string) ($user['full_name'] ?? '');
    $department = (string) ($user['department'] ?? '');
    $status = 'logged_in';

    $stmt = $conn->prepare(
        "INSERT INTO faculty_activity_logs
         (faculty_id, username, full_name, department, session_token, login_at, last_seen_at, status)
         VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), ?)"
    );
    if (!$stmt) {
        return 0;
    }

    $stmt->bind_param("isssss", $facultyId, $username, $fullName, $department, $sessionToken, $status);
    $stmt->execute();
    $insertId = (int) $stmt->insert_id;
    $stmt->close();

    return $insertId;
}

function facultyActivityLogTouch(mysqli $conn, int $activityLogId, int $facultyId): void
{
    if ($activityLogId <= 0 || $facultyId <= 0 || !tableExists($conn, 'faculty_activity_logs')) {
        return;
    }

    $status = 'online';
    $stmt = $conn->prepare(
        "UPDATE faculty_activity_logs
         SET last_seen_at = UTC_TIMESTAMP(),
             status = ?
         WHERE id = ? AND faculty_id = ?"
    );
    if ($stmt) {
        $stmt->bind_param("sii", $status, $activityLogId, $facultyId);
        $stmt->execute();
        $stmt->close();
    }
}

function facultyActivityLogClose(mysqli $conn, int $activityLogId, int $facultyId, string $status = 'logged_out'): void
{
    if ($activityLogId <= 0 || $facultyId <= 0 || !tableExists($conn, 'faculty_activity_logs')) {
        return;
    }

    $stmt = $conn->prepare(
        "UPDATE faculty_activity_logs
         SET last_seen_at = UTC_TIMESTAMP(),
             logout_at = UTC_TIMESTAMP(),
             status = ?
         WHERE id = ? AND faculty_id = ?"
    );
    if ($stmt) {
        $stmt->bind_param("sii", $status, $activityLogId, $facultyId);
        $stmt->execute();
        $stmt->close();
    }
}

// Redirect to login if not logged in
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . appUrl('index.php'));
        exit();
    }
}

// Redirect to admin if not admin
function requireAdmin() {
    if (!isAdmin()) {
        header('Location: ' . appUrl('admin/login.php') . '?message=' . urlencode('Please login as admin to continue.'));
        exit();
    }
}

if (!function_exists('adminFestBadge')) {
    function adminFestBadge(mysqli $conn): string
    {
        $fest = function_exists('currentEventFest') ? currentEventFest($conn) : null;
        $label = function_exists('festLabel') ? festLabel($fest) : 'No fest selected';
        $background = $fest ? 'rgba(255,255,255,0.18)' : 'rgba(255,255,255,0.12)';

        return '<span style="display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:999px;background:' . $background . ';color:#fff;font-weight:700;font-size:13px;white-space:nowrap;">Fest: ' . htmlspecialchars($label, ENT_QUOTES) . '</span>';
    }
}

// Redirect to faculty if not faculty
function requireFaculty() {
    if (!isFaculty()) {
        header('Location: ' . appUrl('faculty/login.php') . '?message=' . urlencode('Please login as faculty to continue.'));
        exit();
    }

    global $conn;

    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $sessionToken = trim((string) ($_SESSION['session_token'] ?? ''));
    $activityLogId = (int) ($_SESSION['faculty_activity_log_id'] ?? 0);
    $account = facultyAccountSnapshot($conn, $userId);

    if (
        !$account ||
        ($account['role'] ?? '') !== 'faculty' ||
        empty($account['is_active']) ||
        $sessionToken === '' ||
        trim((string) ($account['session_token'] ?? '')) !== $sessionToken
    ) {
        facultyActivityLogClose($conn, $activityLogId, $userId, 'deactivated');
        session_unset();
        session_destroy();
        header('Location: ' . appUrl('faculty/login.php') . '?message=' . urlencode('Your faculty session has been stopped by admin. Please login again.'));
        exit();
    }

    facultyTouchSession($conn, $userId, $activityLogId);
}
?>
