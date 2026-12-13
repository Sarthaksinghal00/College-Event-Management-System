<?php
require_once 'includes/config.php';

$studentResult = $conn->query("SELECT id, full_name, email FROM students WHERE is_active = 1 ORDER BY id ASC LIMIT 1");
$student = $studentResult instanceof mysqli_result ? $studentResult->fetch_assoc() : null;

$_SESSION['student_id'] = $student['id'] ?? 1;
$_SESSION['student_name'] = $student['full_name'] ?? 'Demo Student';
$_SESSION['student_email'] = $student['email'] ?? 'student@college.com';

header("Location: student/dashboard.php");
exit();
?>
