<?php
require_once '../includes/config.php';
require_once '../includes/fest_context.php';
require_once '../includes/participant_id_helper.php';

requireAdmin();
ensureFestContextTables($conn);
$currentFest = currentEventFest($conn);
$currentFestId = currentEventFestId($conn);

if (tableExists($conn, 'events') && !tableExists($conn, 'registration_forms')) {
    $conn->query(
        "CREATE TABLE registration_forms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            fest_id INT NULL,
            event_id INT NULL,
            public_token VARCHAR(64) NOT NULL,
            form_title VARCHAR(150) NOT NULL,
            description TEXT NULL,
            event_image_path VARCHAR(255) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_registration_forms_token (public_token)
        )"
    );
}

if (tableExists($conn, 'registration_forms')) {
    ensureColumn($conn, 'registration_forms', 'fest_id', "INT NULL AFTER id");
    ensureColumn($conn, 'registration_forms', 'public_token', "VARCHAR(64) NULL AFTER event_id");
    ensureColumn($conn, 'registration_forms', 'event_image_path', "VARCHAR(255) NULL AFTER description");
}

if (!tableExists($conn, 'registration_form_fields')) {
    $conn->query(
        "CREATE TABLE registration_form_fields (
            id INT AUTO_INCREMENT PRIMARY KEY,
            form_id INT NOT NULL,
            field_label VARCHAR(150) NOT NULL,
            field_type VARCHAR(30) NOT NULL DEFAULT 'text',
            is_required TINYINT(1) NOT NULL DEFAULT 0,
            sort_order INT NOT NULL DEFAULT 0
        )"
    );
}

if (!tableExists($conn, 'registration_submissions')) {
    $conn->query(
        "CREATE TABLE registration_submissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            form_id INT NOT NULL,
            event_id INT NULL,
            event_name VARCHAR(200) NOT NULL DEFAULT '',
            event_type VARCHAR(30) NOT NULL DEFAULT 'single',
            participant_code VARCHAR(30) NULL,
            full_name VARCHAR(150) NOT NULL,
            branch VARCHAR(120) NOT NULL,
            mobile VARCHAR(30) NOT NULL,
            roll_number VARCHAR(80) NOT NULL,
            email VARCHAR(150) NOT NULL,
            college_name VARCHAR(180) NOT NULL,
            team_name VARCHAR(150) NULL,
            team_members TEXT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'registered',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_registration_submissions_form (form_id),
            INDEX idx_registration_submissions_event (event_id)
        )"
    );
}

participantIdsEnsureTables($conn);
participantBackfillSubmissionCodes($conn);

$formMessage = (string) ($_SESSION['registration_form_flash_message'] ?? '');
$formError = (string) ($_SESSION['registration_form_flash_error'] ?? '');
unset($_SESSION['registration_form_flash_message'], $_SESSION['registration_form_flash_error']);

$selfUrl = basename((string) ($_SERVER['PHP_SELF'] ?? 'registration-form.php'));

function registrationCleanText(mixed $value, int $maxLength = 150): string
{
    $value = trim(preg_replace('/\s+/', ' ', (string) $value) ?? '');
    return substr($value, 0, $maxLength);
}

function registrationCreateToken(mysqli $conn): string
{
    do {
        $token = bin2hex(random_bytes(16));
        $stmt = $conn->prepare("SELECT id FROM registration_forms WHERE public_token = ? LIMIT 1");
        if (!$stmt) {
            return $token;
        }
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        $exists = $result instanceof mysqli_result && $result->num_rows > 0;
        $stmt->close();
    } while ($exists);

    return $token;
}

function registrationBackfillTokens(mysqli $conn): void
{
    if (!tableExists($conn, 'registration_forms') || !columnExists($conn, 'registration_forms', 'public_token')) {
        return;
    }

    $result = $conn->query("SELECT id FROM registration_forms WHERE public_token IS NULL OR public_token = ''");
    if (!$result instanceof mysqli_result) {
        return;
    }

    while ($row = $result->fetch_assoc()) {
        $formId = (int) ($row['id'] ?? 0);
        if ($formId <= 0) {
            continue;
        }

        $token = registrationCreateToken($conn);
        $stmt = $conn->prepare("UPDATE registration_forms SET public_token = ? WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("si", $token, $formId);
            $stmt->execute();
            $stmt->close();
        }
    }
}

function registrationEvents(mysqli $conn): array
{
    $festId = currentEventFestId($conn);
    $events = [];
    if (!tableExists($conn, 'events') || $festId <= 0) {
        return $events;
    }

    $result = $conn->query(
        "SELECT id, event_name, event_id_unique, event_type
         FROM events
         WHERE fest_id = " . (int) $festId . "
           AND COALESCE(NULLIF(end_date, ''), NULLIF(start_date, ''), CURDATE()) >= CURDATE()
         ORDER BY start_date ASC, id DESC"
    );
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $events[] = $row;
        }
    }

    return $events;
}

function registrationForms(mysqli $conn): array
{
    $festId = currentEventFestId($conn);
    if (!tableExists($conn, 'registration_forms')) {
        return [];
    }

    $rows = [];
    $result = $conn->query(
        "SELECT rf.*, e.event_name, e.event_id_unique,
                COALESCE(fc.field_count, 0) AS field_count
         FROM registration_forms rf
         LEFT JOIN events e ON e.id = rf.event_id
         LEFT JOIN (
            SELECT form_id, COUNT(*) AS field_count
            FROM registration_form_fields
            GROUP BY form_id
         ) fc ON fc.form_id = rf.id
         WHERE rf.fest_id = " . (int) $festId . "
         ORDER BY rf.id DESC"
    );

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }

    return $rows;
}

function registrationShareLink(string $token): string
{
    return appUrl('registration.php?form=' . urlencode($token));
}

function registrationShortShareLabel(string $token): string
{
    $token = trim($token);
    if ($token === '') {
        return 'registration link';
    }

    return 'registration.php?form=' . substr($token, 0, 8) . '...';
}

function registrationQrCodeUrl(string $url, int $size = 120): string
{
    $size = max(80, min(300, $size));
    return 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size . '&data=' . rawurlencode($url);
}

function registrationInsertDefaultFields(mysqli $conn, int $formId): void
{
    $defaultFields = [
        ['Name', 'text', 1],
        ['Branch', 'text', 1],
        ['Mobile', 'phone', 1],
        ['Roll Number', 'text', 1],
        ['Email', 'email', 1],
        ['College Name', 'text', 1],
        ['Event', 'text', 1],
        ['Team Member Names', 'textarea', 0],
    ];

    $fieldStmt = $conn->prepare(
        "INSERT INTO registration_form_fields (form_id, field_label, field_type, is_required, sort_order)
         VALUES (?, ?, ?, ?, ?)"
    );

    if (!$fieldStmt) {
        return;
    }

    $sortOrder = 1;
    foreach ($defaultFields as [$label, $type, $required]) {
        $fieldStmt->bind_param("issii", $formId, $label, $type, $required, $sortOrder);
        $fieldStmt->execute();
        $sortOrder++;
    }
    $fieldStmt->close();
}

function registrationUploadEventImage(array $upload): array
{
    if ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['success' => true, 'path' => ''];
    }

    if ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Event picture could not be uploaded.'];
    }

    $tmpName = (string) ($upload['tmp_name'] ?? '');
    $originalName = (string) ($upload['name'] ?? '');
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];

    if (!in_array($extension, $allowedExtensions, true)) {
        return ['success' => false, 'error' => 'Only JPG, PNG, or WEBP event pictures are allowed.'];
    }

    if ((int) ($upload['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['success' => false, 'error' => 'Event picture must be 2 MB or smaller.'];
    }

    $imageInfo = @getimagesize($tmpName);
    if ($imageInfo === false) {
        return ['success' => false, 'error' => 'Please upload a valid event picture.'];
    }

    $uploadDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'event-pictures';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        return ['success' => false, 'error' => 'Event picture folder could not be created.'];
    }

    $fileName = 'event_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
    $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;

    if (!move_uploaded_file($tmpName, $targetPath)) {
        return ['success' => false, 'error' => 'Event picture could not be saved.'];
    }

    return ['success' => true, 'path' => 'uploads/event-pictures/' . $fileName];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_registration_form'])) {
    $formId = (int) ($_POST['form_id'] ?? 0);
    if ($formId > 0) {
        $ownedForm = false;
        $lookup = $conn->prepare("SELECT id FROM registration_forms WHERE id = ? AND fest_id = ? LIMIT 1");
        if ($lookup) {
            $lookup->bind_param("ii", $formId, $currentFestId);
            if ($lookup->execute()) {
                $lookupResult = $lookup->get_result();
                $ownedForm = $lookupResult instanceof mysqli_result && $lookupResult->num_rows > 0;
            } else {
                $_SESSION['registration_form_flash_error'] = 'Registration form lookup failed. Please try again.';
                $lookup->close();
                header('Location: ' . $selfUrl);
                exit();
            }
            $lookup->close();
        } else {
            $_SESSION['registration_form_flash_error'] = 'Registration form lookup is not available right now.';
            header('Location: ' . $selfUrl);
            exit();
        }

        if ($ownedForm) {
            $stmt = $conn->prepare("DELETE FROM registration_form_fields WHERE form_id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $formId);
                if (!$stmt->execute()) {
                    $_SESSION['registration_form_flash_error'] = 'Form fields could not be deleted.';
                    $stmt->close();
                    header('Location: ' . $selfUrl);
                    exit();
                }
                $stmt->close();
            }

            $stmt = $conn->prepare("DELETE FROM registration_forms WHERE id = ? AND fest_id = ?");
            if ($stmt) {
                $stmt->bind_param("ii", $formId, $currentFestId);
                if ($stmt->execute()) {
                    $_SESSION['registration_form_flash_message'] = $stmt->affected_rows > 0 ? 'Registration form deleted.' : 'Registration form not found.';
                } else {
                    $_SESSION['registration_form_flash_error'] = 'Registration form could not be deleted.';
                }
                $stmt->close();
                header('Location: ' . $selfUrl);
                exit();
            } else {
                $_SESSION['registration_form_flash_error'] = 'Delete action is not available right now.';
                header('Location: ' . $selfUrl);
                exit();
            }
        } else {
            $_SESSION['registration_form_flash_message'] = 'Registration form not found for the selected fest.';
            header('Location: ' . $selfUrl);
            exit();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_registration_form'])) {
    $eventId = null;
    $title = registrationCleanText($_POST['form_title'] ?? '', 150);
    $description = trim((string) ($_POST['description'] ?? ''));
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $imageUpload = registrationUploadEventImage($_FILES['event_picture'] ?? []);

    if ($currentFestId <= 0) {
        $formError = 'Please select or create a college fest from the dashboard first.';
    } elseif (!$imageUpload['success']) {
        $formError = (string) $imageUpload['error'];
    } elseif ($title === '') {
        $formError = 'Form title is required.';
    } else {
        if ($formError === '') {
            $token = registrationCreateToken($conn);
            $eventImagePath = (string) ($imageUpload['path'] ?? '');
            $stmt = $conn->prepare(
                "INSERT INTO registration_forms (fest_id, event_id, public_token, form_title, description, event_image_path, is_active, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if ($stmt) {
                $createdBy = (int) ($_SESSION['user_id'] ?? 0);
                $stmt->bind_param("iissssii", $currentFestId, $eventId, $token, $title, $description, $eventImagePath, $isActive, $createdBy);
                if (!$stmt->execute()) {
                    $stmt->close();
                    $formError = 'Registration form could not be created. Please try again.';
                    if ($conn->error !== '') {
                        $formError .= ' ' . $conn->error;
                    }
                    goto registration_form_render;
                }
                $formId = (int) $stmt->insert_id;
                $stmt->close();

                registrationInsertDefaultFields($conn, $formId);

                $_SESSION['registration_form_flash_message'] = 'Registration form created successfully. Share link: ' . registrationShareLink($token);
                header('Location: ' . $selfUrl);
                exit();
            } else {
                $formError = 'Registration form could not be created.';
            }
        }
    }
}

registrationBackfillTokens($conn);
$events = registrationEvents($conn);
$forms = registrationForms($conn);
registration_form_render:
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Registration Form - Event Management System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/searchable-select.css">
    <style>
        .registration-form-page .navbar,
        .registration-form-page .container {
            max-width: none;
            width: 100%;
        }

        .registration-form-page {
            overflow-x: hidden;
        }

        .registration-form-page .navbar {
            padding: 0 32px;
        }

        .registration-form-page .container {
            padding: 20px 32px;
        }

        .registration-form-page .dashboard {
            align-items: flex-start;
            width: 100%;
        }

        .registration-form-page .sidebar {
            flex: 0 0 250px;
        }

        .registration-form-page .main-content {
            flex: 1 1 0;
            min-width: 0;
            width: auto;
            overflow: hidden;
        }

        .form-builder-grid .form-group {
            margin-bottom: 14px;
        }

        .form-builder-grid textarea {
            min-height: 110px;
            resize: vertical;
        }

        .field-preview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 10px;
            margin-top: 12px;
        }

        .field-preview span,
        .share-link {
            background: #f8faff;
            border: 1px solid #dce5ff;
            border-radius: 8px;
            color: #34447a;
            display: block;
            padding: 10px 12px;
        }

        .share-link {
            word-break: break-all;
        }

        .share-link.short {
            word-break: normal;
            font-weight: 700;
        }

        .event-picture-input {
            padding: 10px;
            border: 1px solid #d7dcf3;
            border-radius: 8px;
            background: #fff;
            width: 100%;
        }

        .event-picture-note {
            color: #64748b;
            font-size: 13px;
            margin-top: 6px;
        }

        .share-link-wrap {
            display: grid;
            gap: 10px;
        }

        .form-image-thumb {
            width: 86px;
            height: 54px;
            border-radius: 8px;
            object-fit: cover;
            border: 1px solid #dce5ff;
            background: #f8faff;
        }

        .forms-table {
            width: 100%;
            border-collapse: collapse;
        }

        .forms-table th,
        .forms-table td {
            padding: 12px 10px;
            border-bottom: 1px solid #edf1fb;
            text-align: left;
            vertical-align: top;
        }

        .forms-table th {
            background: #667eea;
            color: #fff;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }

        .status-badge.active {
            background: #dcfce7;
            color: #166534;
        }

        .status-badge.inactive {
            background: #fee2e2;
            color: #991b1b;
        }

        .mini-form {
            margin: 0;
        }

        .delete-btn {
            border: none;
            border-radius: 8px;
            background: #991b1b;
            color: #fff;
            cursor: pointer;
            font-weight: 700;
            padding: 8px 12px;
        }

        .qr-preview {
            width: 74px;
            height: 74px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid #dce5ff;
            background: #fff;
            padding: 6px;
        }

        .qr-actions {
            display: grid;
            gap: 8px;
        }

        .qr-view-btn,
        .share-open-btn {
            display: inline-block;
            width: fit-content;
            border: none;
            border-radius: 8px;
            background: #eef2ff;
            color: #4f46e5;
            cursor: pointer;
            font-weight: 700;
            padding: 8px 12px;
            text-decoration: none;
        }

        .share-open-btn {
            background: #e0f2fe;
            color: #0369a1;
        }

        .qr-modal {
            position: fixed;
            inset: 0;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(15, 23, 42, 0.6);
            z-index: 1000;
        }

        .qr-modal.open {
            display: flex;
        }

        .qr-modal-card {
            width: min(420px, 100%);
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 24px 56px rgba(15, 23, 42, 0.22);
            padding: 24px;
            text-align: center;
        }

        .qr-modal-card h3 {
            margin-bottom: 14px;
        }

        .qr-modal-image {
            width: 220px;
            height: 220px;
            max-width: 100%;
            object-fit: contain;
            border: 1px solid #dce5ff;
            border-radius: 12px;
            padding: 12px;
            background: #fff;
        }

        .qr-modal-link {
            margin-top: 14px;
            word-break: break-all;
            color: #475569;
            font-size: 14px;
        }

        .qr-modal-actions {
            display: flex;
            justify-content: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 18px;
        }

        @media (max-width: 768px) {
            .registration-form-page .container {
                padding: 16px;
            }

            .registration-form-page .dashboard {
                flex-direction: column;
            }

            .registration-form-page .sidebar {
                flex: 1 1 auto;
                width: 100%;
            }

            .registration-form-page .main-content {
                width: 100%;
            }
        }

    </style>
</head>
<body class="admin-panel-page registration-form-page">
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
            <?php $adminSidebarActive = 'registration_form'; require __DIR__ . '/partials/admin-sidebar.php'; ?>

            <main class="main-content">
                <h2>Create Registration Form</h2>
                <p style="color: #5d657f; margin-top: 8px;">Create admin-managed registration forms for events.</p>

                <?php if ($formMessage !== ''): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($formMessage); ?></div>
                <?php endif; ?>

                <?php if ($formError !== ''): ?>
                    <div class="alert alert-error"><?php echo htmlspecialchars($formError); ?></div>
                <?php endif; ?>

                <div class="alert alert-success">
                    Current Fest: <?php echo htmlspecialchars($currentFest ? festLabel($currentFest) : 'No fest selected'); ?>
                    <?php if (!$currentFest): ?>
                        - open <a href="dashboard.php">Dashboard</a> to create or select a fest first.
                    <?php endif; ?>
                </div>

                <div class="form-container" style="margin-top:20px;">
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="save_registration_form" value="1">
                        <div class="form-builder-grid">
                            <div>
                                <div class="form-group">
                                    <label for="form_title">Form Title *</label>
                                    <input type="text" id="form_title" name="form_title" required>
                                </div>

                                <div class="form-group">
                                    <label for="description">Description</label>
                                    <textarea id="description" name="description" rows="6"></textarea>
                                </div>

                                <div class="form-group">
                                    <label for="event_picture">Event Picture</label>
                                    <input type="file" id="event_picture" name="event_picture" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="event-picture-input">
                                    <div class="event-picture-note">Upload a poster or image related to this event. JPG, PNG, WEBP, max 2 MB.</div>
                                </div>

                                <label style="display:flex; gap:8px; align-items:center; margin: 8px 0 0;">
                                    <input type="checkbox" name="is_active" value="1" checked>
                                    Active
                                </label>
                            </div>

                            <div>
                                <h3 style="margin-top:0;">Student Form Fields</h3>
                                <div class="field-preview">
                                    <span>Name</span>
                                    <span>Branch</span>
                                    <span>Mobile</span>
                                    <span>Roll Number</span>
                                    <span>Email</span>
                                    <span>College Name</span>
                                    <span>Event</span>
                                    <span>Team Member Names only for team events</span>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="btn" style="margin-top:16px; width:auto;">Create Registration Form</button>
                    </form>
                </div>

                <div class="form-container" style="margin-top:20px;">
                    <h3 style="margin-top:0;">Registration Forms</h3>
                    <?php if (empty($forms)): ?>
                        <p style="color:#64748b;">No registration forms created yet.</p>
                    <?php else: ?>
                        <table class="forms-table">
                            <thead>
                                <tr>
                                    <th>Title</th>
                                    <th>Picture</th>
                                    <th>Event</th>
                                    <th>Fields</th>
                                    <th>Share Link</th>
                                    <th>QR Code</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($forms as $form): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($form['form_title'] ?? ''); ?></td>
                                        <td>
                                            <?php if (!empty($form['event_image_path'])): ?>
                                                <img class="form-image-thumb" src="../<?php echo htmlspecialchars((string) $form['event_image_path']); ?>" alt="">
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php
                                            $eventLabel = trim((string) (($form['event_id_unique'] ?? '') . ' ' . ($form['event_name'] ?? '')));
                                            echo htmlspecialchars($eventLabel !== '' ? $eventLabel : 'General');
                                            ?>
                                        </td>
                                        <td><?php echo (int) ($form['field_count'] ?? 0); ?></td>
                                        <td>
                                            <?php if (!empty($form['public_token'])): ?>
                                                <?php $shareLink = registrationShareLink((string) $form['public_token']); ?>
                                                <div class="share-link-wrap">
                                                    <span class="share-link short"><?php echo htmlspecialchars(registrationShortShareLabel((string) $form['public_token'])); ?></span>
                                                    <a class="share-open-btn" href="<?php echo htmlspecialchars($shareLink); ?>" target="_blank" rel="noopener">Open Link</a>
                                                </div>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($form['public_token'])): ?>
                                                <?php $qrLink = registrationShareLink((string) $form['public_token']); ?>
                                                <div class="qr-actions">
                                                    <img
                                                        class="qr-preview"
                                                        src="<?php echo htmlspecialchars(registrationQrCodeUrl($qrLink, 120)); ?>"
                                                        alt="QR code for registration form"
                                                    >
                                                    <button
                                                        type="button"
                                                        class="qr-view-btn"
                                                        data-qr-title="<?php echo htmlspecialchars((string) ($form['form_title'] ?? 'Registration Form')); ?>"
                                                        data-qr-link="<?php echo htmlspecialchars($qrLink); ?>"
                                                        data-qr-image="<?php echo htmlspecialchars(registrationQrCodeUrl($qrLink, 240)); ?>"
                                                    >
                                                        View QR
                                                    </button>
                                                </div>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo !empty($form['is_active']) ? 'active' : 'inactive'; ?>">
                                                <?php echo !empty($form['is_active']) ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars((string) ($form['created_at'] ?? '')); ?></td>
                                        <td>
                                            <form method="POST" class="mini-form">
                                                <input type="hidden" name="delete_registration_form" value="1">
                                                <input type="hidden" name="form_id" value="<?php echo (int) ($form['id'] ?? 0); ?>">
                                                <button type="submit" class="delete-btn" onclick="return confirm('Delete this registration form?');">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>

    <div id="qrModal" class="qr-modal" aria-hidden="true">
        <div class="qr-modal-card">
            <h3 id="qrModalTitle">Share Registration Form</h3>
            <img id="qrModalImage" class="qr-modal-image" src="" alt="Registration form QR code">
            <div id="qrModalLink" class="qr-modal-link"></div>
            <div class="qr-modal-actions">
                <a id="qrModalOpenLink" class="share-open-btn" href="#" target="_blank" rel="noopener">Open Link</a>
                <button type="button" id="qrModalClose" class="qr-view-btn">Close</button>
            </div>
        </div>
    </div>

    <script src="../assets/js/searchable-select.js"></script>
    <script>
        (function () {
            const qrModal = document.getElementById('qrModal');
            const qrModalTitle = document.getElementById('qrModalTitle');
            const qrModalImage = document.getElementById('qrModalImage');
            const qrModalLink = document.getElementById('qrModalLink');
            const qrModalOpenLink = document.getElementById('qrModalOpenLink');
            const qrModalClose = document.getElementById('qrModalClose');

            function closeQrModal() {
                if (!qrModal) {
                    return;
                }

                qrModal.classList.remove('open');
                qrModal.setAttribute('aria-hidden', 'true');
            }

            document.addEventListener('click', function (event) {
                const trigger = event.target.closest('.qr-view-btn');
                if (trigger && trigger.dataset.qrImage) {
                    if (qrModal && qrModalTitle && qrModalImage && qrModalLink && qrModalOpenLink) {
                        const title = trigger.getAttribute('data-qr-title') || 'Registration Form';
                        const link = trigger.getAttribute('data-qr-link') || '';
                        const image = trigger.getAttribute('data-qr-image') || '';

                        qrModalTitle.textContent = title;
                        qrModalImage.src = image;
                        qrModalLink.textContent = link;
                        qrModalOpenLink.href = link;
                        qrModal.classList.add('open');
                        qrModal.setAttribute('aria-hidden', 'false');
                    }
                    return;
                }

                if (event.target === qrModal || event.target === qrModalClose) {
                    closeQrModal();
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    closeQrModal();
                }
            });
        }());
    </script>
    <?php renderSiteFooter(); ?>
</body>
</html>
