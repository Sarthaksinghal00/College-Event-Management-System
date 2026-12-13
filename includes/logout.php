<?php
require_once __DIR__ . '/config.php';

if (isset($_SESSION['role']) && $_SESSION['role'] === 'faculty' && isset($_SESSION['user_id'])) {
    facultyActivityLogClose(
        $conn,
        (int) ($_SESSION['faculty_activity_log_id'] ?? 0),
        (int) $_SESSION['user_id'],
        'logged_out'
    );
    clearFacultySession($conn, (int) $_SESSION['user_id'], (string) ($_SESSION['session_token'] ?? ''));
}

session_unset();
session_destroy();
header("Location: ../index.php");
exit();
?>
