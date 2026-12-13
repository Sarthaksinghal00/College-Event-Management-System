<?php
require_once 'includes/config.php';

$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $msg = trim($_POST['message'] ?? '');

    if (empty($name) || empty($email) || empty($msg)) {
        $message = 'Name, email, and message are required';
    } else {
        $query = "INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ssss", $name, $email, $subject, $msg);
        
        if ($stmt->execute()) {
            $_POST = array(); // Clear form
            $message = 'Message sent successfully! We will contact you soon.';
        } else {
            $message = 'Error sending message: ' . $conn->error;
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
    <title>Contact Us - Event Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <header>
        <div class="navbar">
            <div class="brand">Event Management System</div>
            <div>
                <a href="index.php" style="color: white; text-decoration: none; margin-right: 20px;">Home</a>
                <a href="index.php" class="logout-btn">Login</a>
            </div>
        </div>
    </header>

    <div class="container">
        <div style="max-width: 700px; margin: 30px auto;">
            <h1 style="text-align: center; margin-bottom: 30px;">Contact Us</h1>

            <?php if (!empty($message)): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

            <div class="form-container">
                <form method="POST" action="">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="name">Name *</label>
                            <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required>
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

                    <button type="submit" class="btn" style="width: 100%;">Send Message</button>
                </form>
            </div>

            <div class="form-container" style="background: #f9f9f9; margin-top: 30px;">
                <h3>Contact Information</h3>
                <p><strong>Email:</strong> admin@collegeeventmgmt.com</p>
                <p><strong>Phone:</strong> +1 (555) 123-4567</p>
                <p><strong>Office Hours:</strong> Monday to Friday, 9:00 AM - 5:00 PM</p>
            </div>
        </div>
    </div>

    <footer>
        <p>&copy; 2026 College Event Management System. All rights reserved.</p>
    </footer>
    <?php renderSiteFooter(); ?>
</body>
</html>
