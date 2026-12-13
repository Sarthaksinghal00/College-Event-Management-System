<?php
require_once 'includes/config.php';

$adminResult = $conn->query("SELECT id, username, full_name FROM users WHERE role = 'admin' AND is_active = 1 ORDER BY id ASC LIMIT 1");
$adminUser = $adminResult instanceof mysqli_result ? $adminResult->fetch_assoc() : null;

$_SESSION['user_id'] = $adminUser['id'] ?? 1;
$_SESSION['username'] = $adminUser['username'] ?? 'admin';
$_SESSION['full_name'] = $adminUser['full_name'] ?? 'Administrator';
$_SESSION['role'] = 'admin';

header("Location: admin/dashboard.php");
exit();
?>
