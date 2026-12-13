<?php
require_once 'includes/config.php';

session_unset();
session_destroy();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Management System - Direct Access</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .access-container {
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .access-box {
            background: white;
            padding: 60px;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            text-align: center;
            max-width: 600px;
            width: 90%;
        }
        .access-box h1 {
            margin-bottom: 40px;
            color: #333;
        }
        .access-buttons {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 20px;
            margin-bottom: 40px;
        }
        .access-btn {
            padding: 30px 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1.2rem;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 150px;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .access-btn:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
        }
        .access-btn-icon {
            font-size: 3rem;
            margin-bottom: 10px;
        }
        .access-links {
            margin-top: 40px;
            padding-top: 40px;
            border-top: 1px solid #ddd;
        }
        .link-item {
            margin: 15px 0;
        }
        .link-item a {
            color: #667eea;
            text-decoration: none;
            font-size: 1rem;
        }
        .link-item a:hover {
            text-decoration: underline;
        }
        @media (max-width: 600px) {
            .access-buttons {
                grid-template-columns: 1fr;
            }
            .access-box {
                padding: 30px 20px;
            }
        }
    </style>
</head>
<body>
    <div class="access-container">
        <div class="access-box">
            <h1>ðŸŽ“ Event Management System</h1>
            <p style="color: #666; margin-bottom: 30px; font-size: 1.05rem;">
                Welcome! Click below to access the system directly.
            </p>

            <div class="access-buttons">
                <a href="admin-access.php" class="access-btn">
                    <div class="access-btn-icon">ðŸ‘¨â€ðŸ’¼</div>
                    <div>Admin Portal</div>
                </a>
                <a href="faculty-access.php" class="access-btn">
                    <div class="access-btn-icon">ðŸ‘¨â€ðŸ«</div>
                    <div>Faculty Portal</div>
                </a>
                <a href="student-access.php" class="access-btn">
                    <div class="access-btn-icon">ðŸ‘¨â€ðŸŽ“</div>
                    <div>Student Portal</div>
                </a>
            </div>

            <div class="access-links">
                <h3 style="color: #333; margin-bottom: 20px;">Direct Links:</h3>
                <div class="link-item">
                    <strong>Admin Dashboard:</strong><br>
                    <a href="admin-access.php">
                        http://localhost/cllg%20event%20website/admin-access.php
                    </a>
                </div>
                <div class="link-item">
                    <strong>Faculty Dashboard:</strong><br>
                    <a href="faculty-access.php">
                        http://localhost/cllg%20event%20website/faculty-access.php
                    </a>
                </div>
                <div class="link-item">
                    <strong>Setup Credentials:</strong><br>
                    <a href="check_and_fix.php">
                        http://localhost/cllg%20event%20website/check_and_fix.php
                    </a>
                </div>
            </div>
        </div>
    </div>
    <?php renderSiteFooter(); ?>
</body>
</html>
