<?php
require_once '../includes/config.php';
require_once '../includes/fest_context.php';
requireAdmin();

$message = '';
$hasContactTable = tableExists($conn, 'contact_messages');
$hasSubjectColumn = $hasContactTable && columnExists($conn, 'contact_messages', 'subject');
$hasReadColumn = $hasContactTable && columnExists($conn, 'contact_messages', 'is_read');
$hasStatusColumn = $hasContactTable && columnExists($conn, 'contact_messages', 'status');

// Handle marking as read
if ($hasContactTable && isset($_GET['action']) && $_GET['action'] == 'read' && isset($_GET['id'])) {
    $contact_id = intval($_GET['id']);
    $updateParts = [];

    if ($hasReadColumn) {
        $updateParts[] = "is_read = 1";
    }

    if ($hasStatusColumn) {
        $updateParts[] = "status = 'read'";
    }

    if ($updateParts !== []) {
        $query = "UPDATE contact_messages SET " . implode(', ', $updateParts) . " WHERE id = ?";
        $stmt = $conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("i", $contact_id);
            $stmt->execute();
            $stmt->close();
        }
    }
}

// Handle deleting contact message
if ($hasContactTable && isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $contact_id = intval($_GET['id']);
    $query = "DELETE FROM contact_messages WHERE id = ?";
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("i", $contact_id);

        if ($stmt->execute()) {
            $message = 'Message deleted';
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
    <title>Contact Messages - Event Management System</title>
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
                <h2>Contact Messages</h2>

                <?php if (!empty($message)): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
                <?php endif; ?>

                <?php if (!$hasContactTable): ?>
                    <div class="empty-state">
                        <p>Contact messages table is not available.</p>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Subject</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $query = "SELECT * FROM contact_messages ORDER BY created_at DESC";
                            $result = $conn->query($query);

                            if ($result instanceof mysqli_result && $result->num_rows > 0) {
                                while ($row = $result->fetch_assoc()) {
                                    $contactId = (int) ($row['id'] ?? 0);
                                    $name = (string) ($row['name'] ?? '-');
                                    $email = (string) ($row['email'] ?? '-');
                                    $subject = $hasSubjectColumn ? trim((string) ($row['subject'] ?? '')) : '';
                                    $createdAt = (string) ($row['created_at'] ?? '-');
                                    $isRead = $hasReadColumn ? !empty($row['is_read']) : false;
                                    $status = $isRead
                                        ? '<span class="badge badge-completed">Read</span>'
                                        : '<span class="badge badge-upcoming">Unread</span>';
                                    ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($name !== '' ? $name : '-'); ?></td>
                                        <td><?php echo htmlspecialchars($email !== '' ? $email : '-'); ?></td>
                                        <td><?php echo htmlspecialchars($subject !== '' ? $subject : '-'); ?></td>
                                        <td><?php echo htmlspecialchars($createdAt !== '' ? $createdAt : '-'); ?></td>
                                        <td><?php echo $status; ?></td>
                                        <td>
                                            <a href="contact-detail.php?id=<?php echo $contactId; ?>" class="action-btn view-btn">View</a>
                                            <a href="contact.php?action=delete&amp;id=<?php echo $contactId; ?>" class="action-btn delete-btn" onclick="return confirm('Delete this message?')">Delete</a>
                                        </td>
                                    </tr>
                                    <?php
                                }
                            } else {
                                echo "<tr><td colspan='6' style='text-align: center;'>No messages found</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </main>
        </div>
    </div>
    <?php renderSiteFooter(); ?>
</body>
</html>
