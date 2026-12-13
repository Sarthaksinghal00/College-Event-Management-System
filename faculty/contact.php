<?php
require_once '../includes/config.php';
requireFaculty();

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $msg = trim($_POST['message'] ?? '');

    if (empty($name) || empty($email) || empty($msg)) {
        $message = 'Name, email, and message are required';
        $messageType = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
        $messageType = 'error';
    } else {
        if (!tableExists($conn, 'contact_messages')) {
            $message = 'Contact form is not available right now. Please try again later.';
            $messageType = 'error';
        } else {
            $hasSubjectColumn = columnExists($conn, 'contact_messages', 'subject');
            $hasReadColumn = columnExists($conn, 'contact_messages', 'is_read');

            if ($hasSubjectColumn && $hasReadColumn) {
                $query = "INSERT INTO contact_messages (name, email, subject, message, is_read) VALUES (?, ?, ?, ?, 0)";
                $stmt = $conn->prepare($query);
                if ($stmt) {
                    $stmt->bind_param("ssss", $name, $email, $subject, $msg);
                }
            } elseif ($hasSubjectColumn) {
                $query = "INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)";
                $stmt = $conn->prepare($query);
                if ($stmt) {
                    $stmt->bind_param("ssss", $name, $email, $subject, $msg);
                }
            } elseif ($hasReadColumn) {
                $query = "INSERT INTO contact_messages (name, email, message, is_read) VALUES (?, ?, ?, 0)";
                $stmt = $conn->prepare($query);
                if ($stmt) {
                    $stmt->bind_param("sss", $name, $email, $msg);
                }
            } else {
                $query = "INSERT INTO contact_messages (name, email, message) VALUES (?, ?, ?)";
                $stmt = $conn->prepare($query);
                if ($stmt) {
                    $stmt->bind_param("sss", $name, $email, $msg);
                }
            }

            if (!isset($stmt) || !$stmt) {
                $message = 'Message could not be prepared right now. Please try again later.';
                $messageType = 'error';
            } elseif ($stmt->execute()) {
                $_POST = array();
                $message = 'Message sent successfully! We will contact you soon.';
                $messageType = 'success';
            } else {
                $message = 'Error sending message: ' . $conn->error;
                $messageType = 'error';
            }

            if (isset($stmt) && $stmt) {
                $stmt->close();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="faculty-page">
    <header>
        <div class="navbar faculty-navbar">
            <div class="brand">Event Management System</div>
            <div class="faculty-navbar-meta">
                <span class="faculty-navbar-welcome">Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                <a href="../includes/logout.php" class="logout-btn">Logout</a>
            </div>
        </div>
    </header>

    <div class="container">
        <div class="dashboard">
            <aside class="sidebar">
                <h3>Menu</h3>
                <ul>
                    <li><a href="dashboard.php">Dashboard</a></li>
                    <li><a href="events.php">Event List</a></li>
                    <li><a href="judgments.php">Judgment List</a></li>
                    <li><a href="contact.php" class="active">Contact Us</a></li>
                </ul>
            </aside>

            <main class="main-content">
                <h2>Contact Us</h2>

                <?php if (!empty($message)): ?>
                    <div class="alert <?php echo $messageType === 'error' ? 'alert-error' : 'alert-success'; ?>"><?php echo htmlspecialchars($message); ?></div>
                <?php endif; ?>

                <div class="form-container">
                    <p style="color: #666; margin-bottom: 20px;">
                        Have any questions or concerns? Please fill out the form below and we'll get back to you as soon as possible.
                    </p>

                    <form method="POST" action="">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="name">Name *</label>
                                <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($_POST['name'] ?? $_SESSION['full_name']); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="email">Email *</label>
                                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                            </div>
                        </div>

                        <div class="form-row full">
                            <div class="form-group">
                                <label for="subject">Subject</label>
                                <input type="text" id="subject" name="subject" value="<?php echo htmlspecialchars($_POST['subject'] ?? ''); ?>">
                            </div>
                        </div>

                        <div class="form-row full">
                            <div class="form-group">
                                <label for="message">Message *</label>
                                <textarea id="message" name="message" rows="6" required><?php echo htmlspecialchars($_POST['message'] ?? ''); ?></textarea>
                            </div>
                        </div>

                        <button type="submit" class="btn faculty-inline-btn">Send Message</button>
                    </form>
                </div>

                <div class="form-container" style="background: #f9f9f9;">
                    <h3>Contact Information</h3>
                    <p><strong>Email:</strong> admin@collegeeventmgmt.com</p>
                    <p><strong>Phone:</strong> +1 (555) 123-4567</p>
                    <p><strong>Office Hours:</strong> Monday to Friday, 9:00 AM - 5:00 PM</p>
                </div>
            </main>
        </div>
    </div>

    <script>
        (function () {
            const pingUrl = '../includes/faculty_session_ping.php';

            function pingFacultySession() {
                fetch(pingUrl, { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (response) {
                        return response.json().catch(function () {
                            return { ok: false, redirect: 'login.php' };
                        });
                    })
                    .then(function (payload) {
                        if (!payload.ok) {
                            window.location.href = payload.redirect || 'login.php';
                        }
                    })
                    .catch(function () {
                    });
            }

            pingFacultySession();
            window.setInterval(pingFacultySession, 5000);
        }());
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
