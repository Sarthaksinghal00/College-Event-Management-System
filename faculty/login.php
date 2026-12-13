<?php
require_once '../includes/config.php';
require_once '../includes/faculty_api.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

syncFacultyUsersFromApi($conn);

function redirectMistargetedAdminFacultyLogin(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        return;
    }

    $message = strtolower(trim((string) ($_GET['message'] ?? '')));
    if (strpos($message, 'login as faculty') === false) {
        return;
    }

    $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    $refererPath = strtolower((string) parse_url($referer, PHP_URL_PATH));
    $refererQuery = (string) parse_url($referer, PHP_URL_QUERY);

    if (strpos($refererPath, '/faculty/event-detail.php') !== false) {
        parse_str($refererQuery, $refererParams);
        $eventId = (int) ($refererParams['id'] ?? 0);
        $target = $eventId > 0
            ? appUrl('admin/event-detail.php') . '?id=' . $eventId
            : appUrl('admin/events.php');
        header('Location: ' . $target);
        exit();
    }

    if (strpos($refererPath, '/admin/') !== false) {
        header('Location: ' . appUrl('admin/events.php'));
        exit();
    }
}

redirectMistargetedAdminFacultyLogin();

$error = '';
$success = '';
$prefilledUsername = trim((string) ($_GET['username'] ?? ''));
$message = trim((string) ($_GET['message'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $prefilledUsername = $username;

    if (empty($username) || empty($password)) {
        $error = 'Please fill in all fields';
    } else {
        // Check if user is faculty
        $query = "SELECT * FROM users WHERE username = ? AND role = 'faculty'";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            $passwordExpiresAt = trim((string) ($user['login_password_expires_at'] ?? ''));
            $passwordExpiryTs = $passwordExpiresAt !== '' ? strtotime($passwordExpiresAt . ' UTC') : false;
            
            // Verify password
            if (password_verify($password, $user['password'])) {
                if ($passwordExpiresAt !== '' && $passwordExpiryTs !== false && $passwordExpiryTs < time()) {
                    $clearExpiryStmt = $conn->prepare("UPDATE users SET login_password_expires_at = NULL WHERE id = ? AND role = 'faculty'");
                    if ($clearExpiryStmt) {
                        $clearExpiryStmt->bind_param("i", $user['id']);
                        $clearExpiryStmt->execute();
                        $clearExpiryStmt->close();
                    }
                    $user['login_password_expires_at'] = null;
                }

                if ($user['is_active']) {
                    $sessionToken = generateSessionToken();
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['department'] = $user['department'];
                    $_SESSION['session_token'] = $sessionToken;
                    markFacultySessionLogin($conn, (int) $user['id'], $sessionToken);
                    $_SESSION['faculty_activity_log_id'] = facultyActivityLogStart($conn, $user, $sessionToken);
                    
                    header("Location: dashboard.php");
                    exit();
                } else {
                    $error = 'Your account is inactive. Please contact administrator.';
                }
            } else {
                $error = 'Invalid username or password';
            }
        } else {
            $error = 'Invalid username or password';
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Login - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="login-container">
        <div class="login-box">
            <h2>Faculty Login</h2>
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-error">
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($message)): ?>
                <div class="alert alert-success">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($prefilledUsername); ?>" required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                </div>

                <button type="submit" class="btn">Login</button>
            </form>

            <div class="login-link">
                <a href="../index.php">â† Back to Home</a>
            </div>

            <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #ddd; font-size: 0.85rem; color: #999;">
                <p><strong>Note:</strong></p>
                <p>Please contact your administrator for faculty account credentials.</p>
            </div>
        </div>
    </div>
    <?php renderSiteFooter(); ?>
</body>
</html>
