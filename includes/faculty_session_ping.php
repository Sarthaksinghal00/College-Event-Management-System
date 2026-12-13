<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

if (!isFaculty()) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'redirect' => '../faculty/login.php?message=' . rawurlencode('Please login to continue.'),
    ]);
    exit();
}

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
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'redirect' => '../faculty/login.php?message=' . rawurlencode('Your faculty session has been stopped by admin. Please login again.'),
    ]);
    exit();
}

facultyTouchSession($conn, $userId, $activityLogId);

echo json_encode([
    'ok' => true,
    'online' => true,
    'server_time' => gmdate('c'),
]);
