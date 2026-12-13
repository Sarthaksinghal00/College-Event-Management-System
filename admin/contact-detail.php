<?php
require_once '../includes/config.php';
require_once '../includes/fest_context.php';
requireAdmin();

$contact_id = intval($_GET['id'] ?? 0);
$hasContactTable = tableExists($conn, 'contact_messages');

if (!$hasContactTable || $contact_id <= 0) {
    header("Location: contact.php");
    exit();
}

$hasSubjectColumn = columnExists($conn, 'contact_messages', 'subject');
$hasReadColumn = columnExists($conn, 'contact_messages', 'is_read');
$hasStatusColumn = columnExists($conn, 'contact_messages', 'status');

$query = "SELECT * FROM contact_messages WHERE id = ?";
$stmt = $conn->prepare($query);
if (!$stmt) {
    header("Location: contact.php");
    exit();
}

$stmt->bind_param("i", $contact_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    header("Location: contact.php");
    exit();
}

$contact = $result->fetch_assoc();
$stmt->close();

$contactName = (string) ($contact['name'] ?? '');
$contactEmail = (string) ($contact['email'] ?? '');
$contactSubject = $hasSubjectColumn ? trim((string) ($contact['subject'] ?? '')) : '';
$contactMessage = (string) ($contact['message'] ?? '');
$contactCreatedAt = (string) ($contact['created_at'] ?? '');
$contactIsRead = $hasReadColumn ? (int) ($contact['is_read'] ?? 0) : 0;

// Mark as read
if ($hasReadColumn && $contactIsRead === 0) {
    $updateParts = ["is_read = 1"];
    if ($hasStatusColumn) {
        $updateParts[] = "status = 'read'";
    }

    $update_query = "UPDATE contact_messages SET " . implode(', ', $updateParts) . " WHERE id = ?";
    $update_stmt = $conn->prepare($update_query);
    if ($update_stmt) {
        $update_stmt->bind_param("i", $contact_id);
        $update_stmt->execute();
        $update_stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Message Detail - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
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
            <?php $adminSidebarActive = 'contact'; require __DIR__ . '/partials/admin-sidebar.php'; ?>

            <main class="main-content">
                <h2>Message Detail</h2>
                <a href="contact.php" style="color: #667eea; text-decoration: none;">â† Back to Messages</a>

                <div class="form-container" style="margin-top: 20px;">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                        <div>
                            <strong>Name:</strong><br>
                            <?php echo htmlspecialchars($contactName !== '' ? $contactName : '-'); ?>
                        </div>
                        <div>
                            <strong>Email:</strong><br>
                            <a href="mailto:<?php echo htmlspecialchars($contactEmail); ?>">
                                <?php echo htmlspecialchars($contactEmail !== '' ? $contactEmail : '-'); ?>
                            </a>
                        </div>
                        <div>
                            <strong>Subject:</strong><br>
                            <?php echo htmlspecialchars($contactSubject !== '' ? $contactSubject : '-'); ?>
                        </div>
                        <div>
                            <strong>Date:</strong><br>
                            <?php echo htmlspecialchars($contactCreatedAt !== '' ? $contactCreatedAt : '-'); ?>
                        </div>
                    </div>

                    <hr style="margin: 20px 0;">

                    <div>
                        <strong>Message:</strong><br><br>
                        <p style="background: #f9f9f9; padding: 15px; border-radius: 5px; line-height: 1.8;">
                            <?php echo nl2br(htmlspecialchars($contactMessage !== '' ? $contactMessage : '-')); ?>
                        </p>
                    </div>

                    <div style="margin-top: 20px;">
                        <a href="contact.php" class="btn" style="display: inline-block; padding: 10px 20px; text-decoration: none; width: auto;">â† Back</a>
                    </div>
                </div>
            </main>
        </div>
    </div>
    <?php renderSiteFooter(); ?>
</body>
</html>
