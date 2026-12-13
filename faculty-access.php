<?php
require_once 'includes/config.php';
require_once 'includes/faculty_api.php';

syncFacultyUsersFromApi($conn);

$facultyUser = null;
$requestedFacultyId = (int) ($_GET['faculty_id'] ?? 0);
$requestedUsername = trim((string) ($_GET['username'] ?? ''));

if ($requestedFacultyId > 0) {
    $requestedFacultyStmt = $conn->prepare("SELECT id, username, full_name, department FROM users WHERE id = ? AND role = 'faculty' AND is_active = 1 LIMIT 1");
    $requestedFacultyStmt->bind_param("i", $requestedFacultyId);
    $requestedFacultyStmt->execute();
    $requestedFacultyResult = $requestedFacultyStmt->get_result();
    $facultyUser = $requestedFacultyResult instanceof mysqli_result ? $requestedFacultyResult->fetch_assoc() : null;
    $requestedFacultyStmt->close();
}

if (!$facultyUser && $requestedUsername !== '') {
    $requestedUsernameStmt = $conn->prepare("SELECT id, username, full_name, department FROM users WHERE username = ? AND role = 'faculty' AND is_active = 1 LIMIT 1");
    $requestedUsernameStmt->bind_param("s", $requestedUsername);
    $requestedUsernameStmt->execute();
    $requestedUsernameResult = $requestedUsernameStmt->get_result();
    $facultyUser = $requestedUsernameResult instanceof mysqli_result ? $requestedUsernameResult->fetch_assoc() : null;
    $requestedUsernameStmt->close();
}

if (!$facultyUser) {
    $preferredFaculty = $conn->query("SELECT id, username, full_name, department FROM users WHERE username = 'user' AND role = 'faculty' AND is_active = 1 LIMIT 1");
    $facultyUser = $preferredFaculty instanceof mysqli_result ? $preferredFaculty->fetch_assoc() : null;
}

if (!$facultyUser) {
    $fallbackFaculty = $conn->query("SELECT id, username, full_name, department FROM users WHERE role = 'faculty' AND is_active = 1 ORDER BY id ASC LIMIT 1");
    $facultyUser = $fallbackFaculty instanceof mysqli_result ? $fallbackFaculty->fetch_assoc() : null;
}

$_SESSION['user_id'] = $facultyUser['id'] ?? 2;
$_SESSION['username'] = $facultyUser['username'] ?? 'user';
$_SESSION['full_name'] = $facultyUser['full_name'] ?? 'Test Faculty';
$_SESSION['role'] = 'faculty';
$_SESSION['department'] = $facultyUser['department'] ?? 'Computer Science';

header("Location: faculty/dashboard.php");
exit();
?>
