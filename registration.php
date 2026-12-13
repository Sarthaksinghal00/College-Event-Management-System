<?php
require_once 'includes/config.php';
require_once 'includes/fest_context.php';
require_once 'includes/participant_id_helper.php';

if (tableExists($conn, 'registration_forms')) {
    ensureColumn($conn, 'registration_forms', 'event_image_path', "VARCHAR(255) NULL AFTER description");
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

$token = trim((string) ($_GET['form'] ?? ''));
$form = null;
$message = '';
$error = '';

$branchOptions = [
    'Computer Science & Engineering (CSE)',
    'CSE (AI & ML)',
    'CSE (Data Science)',
    'Information Technology (IT)',
    'Electronics & Communication Engineering (ECE)',
    'Electrical & Electronics Engineering (EEE)',
    'Mechanical Engineering (ME)',
    'B.Pharm (Pharmacy)',
    'BCA (Computer Applications)',
    'MCA',
    'BBA',
    'MBA',
];

$collegeOptions = [
    'SRMS CET',
    'SRMS CETR',
    'SRMS IMS',
    'SRMS Nursing',
    'SRMS Allied Health',
];

function publicRegistrationClean(mixed $value, int $maxLength = 180): string
{
    $value = trim(preg_replace('/\s+/', ' ', (string) $value) ?? '');
    return substr($value, 0, $maxLength);
}

function publicRegistrationFestLabel(?array $form): string
{
    if (!$form) {
        return '';
    }

    $displayName = trim((string) ($form['fest_display_name'] ?? ''));
    if ($displayName !== '') {
        return $displayName;
    }

    $festName = trim((string) ($form['fest_name_label'] ?? ''));
    $festYear = trim((string) ($form['fest_year_label'] ?? ''));
    return trim($festName . ' ' . $festYear);
}

function publicRegistrationOptionValue(mixed $value, array $allowedOptions, int $maxLength = 180): string
{
    $value = publicRegistrationClean($value, $maxLength);
    return in_array($value, $allowedOptions, true) ? $value : '';
}

function publicRegistrationEvents(mysqli $conn, ?array $form): array
{
    if (
        !$form
        || !tableExists($conn, 'events')
    ) {
        return [];
    }

    $festId = (int) ($form['fest_id'] ?? 0);
    $formEventId = (int) ($form['event_id'] ?? 0);
    $events = [];

    if ($formEventId > 0) {
        $stmt = $conn->prepare(
            "SELECT id, event_name, event_id_unique, event_type, team_size
             FROM events
             WHERE id = ?
             LIMIT 1"
        );
        if ($stmt) {
            $stmt->bind_param("i", $formEventId);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
            $stmt->close();

            if (is_array($row)) {
                $events[] = $row;
            }
        }

        return $events;
    }

    if ($festId <= 0) {
        return [];
    }

    $result = $conn->query(
        "SELECT id, event_name, event_id_unique, event_type, team_size
         FROM events
         WHERE fest_id = {$festId}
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

if ($token !== '' && tableExists($conn, 'registration_forms')) {
    $stmt = $conn->prepare(
        "SELECT rf.*, e.event_name, e.event_id_unique, e.event_type,
                f.display_name AS fest_display_name,
                f.fest_name AS fest_name_label,
                f.fest_year AS fest_year_label
         FROM registration_forms rf
         LEFT JOIN events e ON e.id = rf.event_id
         LEFT JOIN event_fests f ON f.id = rf.fest_id
         WHERE rf.public_token = ?
         LIMIT 1"
    );
    if ($stmt) {
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        $form = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
        $stmt->close();
    }
}

if (!$form) {
    $error = 'Registration form not found.';
} elseif (empty($form['is_active'])) {
    $error = 'This registration form is closed.';
}

$availableEvents = publicRegistrationEvents($conn, $form);
$selectedEventId = (int) ($_POST['event_id'] ?? ($form['event_id'] ?? 0));
$selectedEvent = null;
foreach ($availableEvents as $eventOption) {
    if ((int) ($eventOption['id'] ?? 0) === $selectedEventId) {
        $selectedEvent = $eventOption;
        break;
    }
}

if (!$selectedEvent && !empty($availableEvents)) {
    $selectedEvent = $availableEvents[0];
    $selectedEventId = (int) ($selectedEvent['id'] ?? 0);
}

$isTeamEvent = strtolower((string) ($selectedEvent['event_type'] ?? ($form['event_type'] ?? 'single'))) === 'team';
$selectedTeamSize = max(1, (int) ($selectedEvent['team_size'] ?? 1));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $form && $error === '') {
    $fullName = publicRegistrationClean($_POST['full_name'] ?? '', 150);
    $branch = publicRegistrationOptionValue($_POST['branch'] ?? '', $branchOptions, 120);
    $mobile = publicRegistrationClean($_POST['mobile'] ?? '', 30);
    $rollNumber = publicRegistrationClean($_POST['roll_number'] ?? '', 80);
    $email = strtolower(publicRegistrationClean($_POST['email'] ?? '', 150));
    $collegeName = publicRegistrationOptionValue($_POST['college_name'] ?? '', $collegeOptions, 180);
    $selectedEventId = (int) ($_POST['event_id'] ?? ($form['event_id'] ?? 0));
    $selectedEvent = null;
    foreach ($availableEvents as $eventOption) {
        if ((int) ($eventOption['id'] ?? 0) === $selectedEventId) {
            $selectedEvent = $eventOption;
            break;
        }
    }

    $eventId = (int) ($selectedEvent['id'] ?? 0);
    $eventName = (string) ($selectedEvent['event_name'] ?? '');
    $eventType = (string) ($selectedEvent['event_type'] ?? 'single');
    $isTeamEvent = strtolower($eventType) === 'team';
    $teamSize = max(1, (int) ($selectedEvent['team_size'] ?? 1));
    $teamMemberInputs = [];
    $teamMemberCount = max(0, $teamSize - 1);

    for ($i = 1; $i <= $teamMemberCount; $i++) {
        $memberName = publicRegistrationClean($_POST['team_member_name_' . $i] ?? '', 150);
        $memberEmail = strtolower(publicRegistrationClean($_POST['team_member_email_' . $i] ?? '', 150));
        $memberMobile = publicRegistrationClean($_POST['team_member_mobile_' . $i] ?? '', 30);
        $memberRollNumber = publicRegistrationClean($_POST['team_member_roll_number_' . $i] ?? '', 80);

        $teamMemberInputs[] = [
            'name' => $memberName,
            'email' => $memberEmail,
            'mobile' => $memberMobile,
            'roll_number' => $memberRollNumber,
        ];
    }

    $teamMemberSummary = [];
    foreach ($teamMemberInputs as $index => $teamMemberInput) {
        if (
            $teamMemberInput['name'] === ''
            && $teamMemberInput['email'] === ''
            && $teamMemberInput['mobile'] === ''
            && $teamMemberInput['roll_number'] === ''
        ) {
            continue;
        }

        $teamMemberSummary[] = 'Member ' . ($index + 1)
            . ': ' . $teamMemberInput['name']
            . ' | Roll: ' . $teamMemberInput['roll_number']
            . ' | Mobile: ' . $teamMemberInput['mobile']
            . ' | Email: ' . $teamMemberInput['email'];
    }
    $teamMembers = implode("\n", $teamMemberSummary);

    if ($fullName === '' || $branch === '' || $mobile === '' || $rollNumber === '' || $email === '' || $collegeName === '') {
        $error = 'Please fill all required fields.';
    } elseif ($eventId <= 0) {
        $error = 'Please select an event.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($isTeamEvent) {
        foreach ($teamMemberInputs as $teamMemberInput) {
            if (
                $teamMemberInput['name'] === ''
                || $teamMemberInput['email'] === ''
                || $teamMemberInput['mobile'] === ''
                || $teamMemberInput['roll_number'] === ''
            ) {
                $error = 'Please fill all team member details for this team event.';
                break;
            }

            if (!filter_var($teamMemberInput['email'], FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter valid team member email addresses.';
                break;
            }
        }
    }

    if ($error === '') {
        $formId = (int) $form['id'];

        $checkStmt = $conn->prepare(
            "SELECT id FROM registration_submissions
             WHERE form_id = ? AND event_id = ? AND (email = ? OR mobile = ? OR roll_number = ?)
             LIMIT 1"
        );
        if ($checkStmt) {
            $checkStmt->bind_param("iisss", $formId, $eventId, $email, $mobile, $rollNumber);
            if ($checkStmt->execute()) {
                $checkResult = $checkStmt->get_result();
                if ($checkResult instanceof mysqli_result && $checkResult->num_rows > 0) {
                    $error = 'You have already registered for this event.';
                }
            } else {
                $error = 'We could not verify your registration right now. Please try again.';
            }
            $checkStmt->close();
        } else {
            $error = 'Registration check is not available right now. Please try again.';
        }

        if ($error === '') {
            $teamName = $isTeamEvent ? 'Team of ' . $fullName : '';
            $status = 'registered';
            $participantCode = participantResolveCode(
                $conn,
                (int) ($form['fest_id'] ?? 0),
                $eventType,
                $email,
                $mobile,
                $rollNumber
            );

            $stmt = $conn->prepare(
                "INSERT INTO registration_submissions
                 (form_id, event_id, event_name, event_type, participant_code, full_name, branch, mobile, roll_number, email, college_name, team_name, team_members, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if ($stmt) {
                $stmt->bind_param(
                    "iissssssssssss",
                    $formId,
                    $eventId,
                    $eventName,
                    $eventType,
                    $participantCode,
                    $fullName,
                    $branch,
                    $mobile,
                    $rollNumber,
                    $email,
                    $collegeName,
                    $teamName,
                    $teamMembers,
                    $status
                );

                if ($stmt->execute()) {
                    if ($eventId > 0 && tableExists($conn, 'events')) {
                        $updateStmt = $conn->prepare("UPDATE events SET registered_count = registered_count + 1 WHERE id = ?");
                        if ($updateStmt) {
                            $updateStmt->bind_param("i", $eventId);
                            if (!$updateStmt->execute()) {
                                $error = 'Registration was saved, but event count could not be updated.';
                            }
                            $updateStmt->close();
                        }
                    }
                    if ($error === '') {
                        $message = 'Registration submitted successfully.';
                        if ($participantCode !== '') {
                            $message .= ' Your Student ID: ' . $participantCode;
                        }
                        $_POST = [];
                    }
                } else {
                    $error = 'Registration could not be submitted.';
                }
                $stmt->close();
            } else {
                $error = 'Registration form is not available right now. Please try again.';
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
    <title><?php echo htmlspecialchars((string) ($form['form_title'] ?? 'Registration Form')); ?> - Event Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body {
            background: #f5f7ff;
        }

        .registration-shell {
            max-width: 920px;
            margin: 32px auto;
            padding: 0 18px;
        }

        .registration-card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 14px 34px rgba(102, 126, 234, 0.14);
            padding: 28px;
        }

        .event-picture {
            width: 100%;
            max-height: 320px;
            object-fit: cover;
            border-radius: 12px;
            margin: 0 0 20px;
            border: 1px solid #e2e8f0;
            background: #eef2ff;
        }

        .registration-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(220px, 1fr));
            gap: 16px;
        }

        .registration-grid .full {
            grid-column: 1 / -1;
        }

        .registration-card textarea {
            min-height: 110px;
            resize: vertical;
        }

        .field-note {
            color: #7c2d12;
            font-size: 13px;
            line-height: 1.45;
            margin-top: 6px;
        }

        .event-pill {
            display: inline-flex;
            background: #eef2ff;
            color: #4f46e5;
            border-radius: 999px;
            padding: 6px 12px;
            font-weight: 700;
            margin: 8px 0 18px;
        }

        .team-member-card {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px;
            margin-bottom: 12px;
            background: #f8faff;
        }

        .team-member-card h4 {
            margin: 0 0 12px;
            color: #334155;
            font-size: 15px;
        }

        .team-member-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(220px, 1fr));
            gap: 12px;
        }

        @media (max-width: 720px) {
            .registration-grid {
                grid-template-columns: 1fr;
            }

            .team-member-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <header>
        <div class="navbar">
            <div class="brand">Event Management System</div>
        </div>
    </header>

    <main class="registration-shell">
        <div class="registration-card">
            <?php if ($form && trim((string) ($form['event_image_path'] ?? '')) !== ''): ?>
                <img class="event-picture" src="<?php echo htmlspecialchars((string) $form['event_image_path']); ?>" alt="">
            <?php endif; ?>

            <h2><?php echo htmlspecialchars((string) ($form['form_title'] ?? 'Registration Form')); ?></h2>
            <?php if ($form): ?>
                <?php if (!empty($selectedEvent)): ?>
                    <div class="event-pill">
                        <?php echo htmlspecialchars(trim((string) (($selectedEvent['event_id_unique'] ?? '') . ' - ' . ($selectedEvent['event_name'] ?? '')))); ?>
                    </div>
                <?php endif; ?>
                <?php if (trim((string) ($form['description'] ?? '')) !== ''): ?>
                    <p style="color:#5d657f; margin-bottom:18px;"><?php echo htmlspecialchars((string) $form['description']); ?></p>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($message !== ''): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if ($form && $error !== 'Registration form not found.' && $error !== 'This registration form is closed.'): ?>
                <form method="POST">
                    <div class="registration-grid">
                        <div class="form-group">
                            <label for="full_name">Name *</label>
                            <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars((string) ($_POST['full_name'] ?? '')); ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="branch">Branch *</label>
                            <select id="branch" name="branch" required>
                                <option value="">Select Branch</option>
                                <?php foreach ($branchOptions as $branchOption): ?>
                                    <option value="<?php echo htmlspecialchars($branchOption); ?>" <?php echo (string) ($_POST['branch'] ?? '') === $branchOption ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($branchOption); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="mobile">Mobile *</label>
                            <input type="text" id="mobile" name="mobile" value="<?php echo htmlspecialchars((string) ($_POST['mobile'] ?? '')); ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="roll_number">Roll Number *</label>
                            <input type="text" id="roll_number" name="roll_number" value="<?php echo htmlspecialchars((string) ($_POST['roll_number'] ?? '')); ?>" required>
                            <div class="field-note">Note: If your roll number is not valid, or if you win any event, your achievement will not be recognized if your roll number does not match your ID proof.</div>
                        </div>

                        <div class="form-group">
                            <label for="email">Email *</label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars((string) ($_POST['email'] ?? '')); ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="college_name">College Name *</label>
                            <select id="college_name" name="college_name" required>
                                <option value="">Select College</option>
                                <?php foreach ($collegeOptions as $collegeOption): ?>
                                    <option value="<?php echo htmlspecialchars($collegeOption); ?>" <?php echo (string) ($_POST['college_name'] ?? '') === $collegeOption ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($collegeOption); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group full">
                            <label for="event_id">Event *</label>
                            <select id="event_id" name="event_id" required>
                                <?php foreach ($availableEvents as $eventOption): ?>
                                    <option value="<?php echo (int) ($eventOption['id'] ?? 0); ?>" <?php echo (int) ($eventOption['id'] ?? 0) === $selectedEventId ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(trim((string) (($eventOption['event_id_unique'] ?? '') . ' - ' . ($eventOption['event_name'] ?? '') . ' (' . ($eventOption['event_type'] ?? 'single') . ')'))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div id="team-members-wrap" class="form-group full" style="<?php echo $isTeamEvent ? '' : 'display:none;'; ?>">
                            <label>Team Member Details *</label>
                            <div id="team-member-inputs">
                                <?php for ($i = 1; $i <= max(0, $selectedTeamSize - 1); $i++): ?>
                                    <div class="team-member-card">
                                        <h4>Team Member <?php echo $i; ?></h4>
                                        <div class="team-member-grid">
                                            <input
                                                type="text"
                                                name="team_member_name_<?php echo $i; ?>"
                                                value="<?php echo htmlspecialchars((string) ($_POST['team_member_name_' . $i] ?? '')); ?>"
                                                placeholder="Name"
                                            >
                                            <input
                                                type="email"
                                                name="team_member_email_<?php echo $i; ?>"
                                                value="<?php echo htmlspecialchars((string) ($_POST['team_member_email_' . $i] ?? '')); ?>"
                                                placeholder="Email"
                                            >
                                            <input
                                                type="text"
                                                name="team_member_mobile_<?php echo $i; ?>"
                                                value="<?php echo htmlspecialchars((string) ($_POST['team_member_mobile_' . $i] ?? '')); ?>"
                                                placeholder="Mobile Number"
                                            >
                                            <input
                                                type="text"
                                                name="team_member_roll_number_<?php echo $i; ?>"
                                                value="<?php echo htmlspecialchars((string) ($_POST['team_member_roll_number_' . $i] ?? '')); ?>"
                                                placeholder="Roll Number"
                                            >
                                        </div>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn" style="width:auto; margin-top:16px;">Submit Registration</button>
                </form>
            <?php endif; ?>
        </div>
    </main>
    <?php if (!empty($availableEvents)): ?>
        <script>
            const registrationEvents = <?php echo json_encode(array_map(static function (array $event): array {
                return [
                    'id' => (int) ($event['id'] ?? 0),
                    'event_type' => (string) ($event['event_type'] ?? 'single'),
                    'team_size' => max(1, (int) ($event['team_size'] ?? 1)),
                ];
            }, $availableEvents)); ?>;
            const registrationTeamValues = <?php echo json_encode(array_values(array_map(static function (int $index): array {
                return [
                    'name' => (string) ($_POST['team_member_name_' . $index] ?? ''),
                    'email' => (string) ($_POST['team_member_email_' . $index] ?? ''),
                    'mobile' => (string) ($_POST['team_member_mobile_' . $index] ?? ''),
                    'roll_number' => (string) ($_POST['team_member_roll_number_' . $index] ?? ''),
                ];
            }, range(1, max(0, $selectedTeamSize - 1))))); ?>;

            const eventSelect = document.getElementById('event_id');
            const teamWrap = document.getElementById('team-members-wrap');
            const teamInputs = document.getElementById('team-member-inputs');

            function renderTeamMemberInputs() {
                if (!eventSelect || !teamWrap || !teamInputs) {
                    return;
                }

                const selectedId = parseInt(eventSelect.value || '0', 10);
                const selectedEvent = registrationEvents.find(function (event) {
                    return event.id === selectedId;
                });

                if (!selectedEvent || selectedEvent.event_type !== 'team') {
                    teamWrap.style.display = 'none';
                    teamInputs.innerHTML = '';
                    return;
                }

                teamWrap.style.display = '';
                const memberCount = Math.max(0, (selectedEvent.team_size || 1) - 1);
                let html = '';

                for (let i = 1; i <= memberCount; i++) {
                    const value = registrationTeamValues[i - 1] || {};
                    const name = String(value.name || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    const email = String(value.email || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    const mobile = String(value.mobile || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    const rollNumber = String(value.roll_number || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    html += '<div class="team-member-card">';
                    html += '<h4>Team Member ' + i + '</h4>';
                    html += '<div class="team-member-grid">';
                    html += '<input type="text" name="team_member_name_' + i + '" value="' + name + '" placeholder="Name" required>';
                    html += '<input type="email" name="team_member_email_' + i + '" value="' + email + '" placeholder="Email" required>';
                    html += '<input type="text" name="team_member_mobile_' + i + '" value="' + mobile + '" placeholder="Mobile Number" required>';
                    html += '<input type="text" name="team_member_roll_number_' + i + '" value="' + rollNumber + '" placeholder="Roll Number" required>';
                    html += '</div>';
                    html += '</div>';
                }

                teamInputs.innerHTML = html;
            }

            eventSelect && eventSelect.addEventListener('change', renderTeamMemberInputs);
            renderTeamMemberInputs();
        </script>
    <?php endif; ?>
    <?php renderSiteFooter(); ?>
</body>
</html>
