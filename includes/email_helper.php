<?php

function generateFacultyLoginPassword(): string
{
    try {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    } catch (Throwable $exception) {
        return str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}

function logFacultyEmailSend(mysqli $conn, int $facultyId, int $eventId, int $assignmentId, string $emailType, string $recipientEmail, string $subject, string $status = 'sent', string $loginPassword = ''): void
{
    if ($facultyId <= 0 || !function_exists('tableExists') || !tableExists($conn, 'faculty_email_logs')) {
        return;
    }

    $stmt = $conn->prepare(
        "INSERT INTO faculty_email_logs
         (faculty_id, event_id, assignment_id, email_type, recipient_email, login_password, subject, status, sent_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())"
    );
    if ($stmt) {
        $stmt->bind_param("iiisssss", $facultyId, $eventId, $assignmentId, $emailType, $recipientEmail, $loginPassword, $subject, $status);
        $stmt->execute();
        $stmt->close();
    }
}

function appBaseUrl(): string
{
    return rtrim((string) (defined('APP_BASE_URL') ? APP_BASE_URL : ''), '/');
}

function appAbsoluteUrl(string $path): string
{
    $baseUrl = appBaseUrl();
    $normalizedPath = '/' . ltrim($path, '/');

    if ($baseUrl === '') {
        return $normalizedPath;
    }

    return $baseUrl . $normalizedPath;
}

function emailPlainTextFromHtml(string $html): string
{
    $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], ["\n", "\n", "\n", "\n\n"], $html)));
    return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
}

function sendBrevoEmail(string $toEmail, string $toName, string $subject, string $htmlContent, array $attachments = []): array
{
    $apiKey = trim((string) (defined('BREVO_API_KEY') ? BREVO_API_KEY : ''));
    if ($apiKey === '') {
        return [
            'success' => false,
            'message' => 'BREVO_API_KEY is empty. Add your email API key in includes/config.php.',
        ];
    }

    $payload = [
        'sender' => [
            'name' => (string) (defined('EMAIL_FROM_NAME') ? EMAIL_FROM_NAME : 'College Event Management'),
            'email' => (string) (defined('EMAIL_FROM_EMAIL') ? EMAIL_FROM_EMAIL : ''),
        ],
        'to' => [[
            'email' => $toEmail,
            'name' => $toName !== '' ? $toName : $toEmail,
        ]],
        'subject' => $subject,
        'htmlContent' => $htmlContent,
        'textContent' => emailPlainTextFromHtml($htmlContent),
    ];

    if ($attachments !== []) {
        $payload['attachment'] = [];
        foreach ($attachments as $attachment) {
            if (empty($attachment['path']) || !is_file((string) $attachment['path'])) {
                continue;
            }

            $payload['attachment'][] = [
                'name' => (string) ($attachment['name'] ?? basename((string) $attachment['path'])),
                'content' => base64_encode((string) file_get_contents((string) $attachment['path'])),
            ];
        }
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'timeout' => 20,
            'ignore_errors' => true,
            'header' => implode("\r\n", [
                'Content-Type: application/json',
                'Accept: application/json',
                'api-key: ' . $apiKey,
            ]),
            'content' => json_encode($payload, JSON_UNESCAPED_SLASHES),
        ],
    ]);

    $response = @file_get_contents('https://api.brevo.com/v3/smtp/email', false, $context);

    if ($response === false) {
        return [
            'success' => false,
            'message' => 'Email API request failed. Check internet access and your Brevo API key.',
        ];
    }

    $statusCode = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $headerLine) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $headerLine, $matches)) {
                $statusCode = (int) $matches[1];
                break;
            }
        }
    }

    if ($statusCode >= 200 && $statusCode < 300) {
        return [
            'success' => true,
            'message' => 'Invitation email sent successfully.',
        ];
    }

    $decoded = json_decode($response, true);
    $errorMessage = is_array($decoded) ? (string) ($decoded['message'] ?? $decoded['code'] ?? 'Unknown email API error') : 'Unknown email API error';

    return [
        'success' => false,
        'message' => 'Email API error: ' . $errorMessage,
    ];
}

function smtpReadResponse($socket): string
{
    $response = '';

    while (!feof($socket)) {
        $line = fgets($socket, 515);
        if ($line === false) {
            break;
        }

        $response .= $line;

        if (preg_match('/^\d{3}\s/', $line) === 1) {
            break;
        }
    }

    return $response;
}

function smtpExpect($socket, array $expectedCodes): array
{
    $response = smtpReadResponse($socket);
    $meta = stream_get_meta_data($socket);

    if ($response === '') {
        $reason = !empty($meta['timed_out']) ? 'SMTP timeout while waiting for server response.' : 'Empty SMTP server response.';
        return [
            'success' => false,
            'message' => $reason,
        ];
    }

    $code = (int) substr(trim($response), 0, 3);

    if (!in_array($code, $expectedCodes, true)) {
        return [
            'success' => false,
            'message' => 'SMTP error: ' . trim($response),
        ];
    }

    return [
        'success' => true,
        'message' => trim($response),
    ];
}

function smtpCommand($socket, string $command, array $expectedCodes): array
{
    fwrite($socket, $command . "\r\n");
    return smtpExpect($socket, $expectedCodes);
}

function smtpBuildMimeMessage(string $toEmail, string $toName, string $subject, string $htmlContent, array $attachments = []): string
{
    $boundary = 'b1_' . md5((string) microtime(true));
    $altBoundary = 'b2_' . md5((string) microtime(true) . '_alt');
    $fromName = (string) (defined('EMAIL_FROM_NAME') ? EMAIL_FROM_NAME : 'College Event Management');
    $fromEmail = (string) (defined('EMAIL_FROM_EMAIL') ? EMAIL_FROM_EMAIL : '');
    $plainText = emailPlainTextFromHtml($htmlContent);
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $encodedPlainText = chunk_split(base64_encode($plainText), 76, "\r\n");
    $encodedHtml = chunk_split(base64_encode($htmlContent), 76, "\r\n");

    $headers = [
        'From: ' . $fromName . ' <' . $fromEmail . '>',
        'To: ' . ($toName !== '' ? $toName . ' <' . $toEmail . '>' : $toEmail),
        'Subject: ' . $encodedSubject,
        'Date: ' . gmdate('D, d M Y H:i:s O'),
        'MIME-Version: 1.0',
        'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
    ];

    $body = [];
    $body[] = '--' . $boundary;
    $body[] = 'Content-Type: multipart/alternative; boundary="' . $altBoundary . '"';
    $body[] = '';
    $body[] = '--' . $altBoundary;
    $body[] = 'Content-Type: text/plain; charset=UTF-8';
    $body[] = 'Content-Transfer-Encoding: base64';
    $body[] = '';
    $body[] = $encodedPlainText;
    $body[] = '--' . $altBoundary;
    $body[] = 'Content-Type: text/html; charset=UTF-8';
    $body[] = 'Content-Transfer-Encoding: base64';
    $body[] = '';
    $body[] = $encodedHtml;
    $body[] = '--' . $altBoundary . '--';

    foreach ($attachments as $attachment) {
        $path = (string) ($attachment['path'] ?? '');
        if ($path === '' || !is_file($path)) {
            continue;
        }

        $filename = (string) ($attachment['name'] ?? basename($path));
        $mimeType = (string) ($attachment['mime_type'] ?? 'application/octet-stream');
        $encodedAttachment = chunk_split(base64_encode((string) file_get_contents($path)), 76, "\r\n");

        $body[] = '--' . $boundary;
        $body[] = 'Content-Type: ' . $mimeType . '; name="' . $filename . '"';
        $body[] = 'Content-Transfer-Encoding: base64';
        $body[] = 'Content-Disposition: attachment; filename="' . $filename . '"';
        $body[] = '';
        $body[] = $encodedAttachment;
    }

    $body[] = '--' . $boundary . '--';
    $body[] = '';

    return implode("\r\n", array_merge($headers, [''], $body));
}

function sendSmtpEmail(string $toEmail, string $toName, string $subject, string $htmlContent, array $attachments = []): array
{
    $host = trim((string) (defined('SMTP_HOST') ? SMTP_HOST : ''));
    $port = (int) (defined('SMTP_PORT') ? SMTP_PORT : 465);
    $encryption = strtolower(trim((string) (defined('SMTP_ENCRYPTION') ? SMTP_ENCRYPTION : 'ssl')));
    $username = trim((string) (defined('SMTP_USERNAME') ? SMTP_USERNAME : ''));
    $password = (string) (defined('SMTP_PASSWORD') ? SMTP_PASSWORD : '');
    $fromEmail = trim((string) (defined('EMAIL_FROM_EMAIL') ? EMAIL_FROM_EMAIL : ''));

    if ($host === '' || $username === '' || $password === '' || $fromEmail === '') {
        return [
            'success' => false,
            'message' => 'SMTP settings are incomplete. Check includes/config.php.',
        ];
    }

    $transportHost = ($encryption === 'ssl' ? 'ssl://' : '') . $host;
    $socket = @fsockopen($transportHost, $port, $errno, $errstr, 20);

    if (!$socket) {
        return [
            'success' => false,
            'message' => 'SMTP connection failed: ' . $errstr . ' (' . $errno . ')',
        ];
    }

    stream_set_timeout($socket, 20);

    $result = smtpExpect($socket, [220]);
    if (!$result['success']) {
        fclose($socket);
        return $result;
    }

    $hostname = gethostname() ?: 'localhost';
    $commands = [
        ['EHLO ' . $hostname, [250]],
        ['AUTH LOGIN', [334]],
        [base64_encode($username), [334]],
        [base64_encode($password), [235]],
        ['MAIL FROM:<' . $fromEmail . '>', [250]],
        ['RCPT TO:<' . $toEmail . '>', [250, 251]],
        ['DATA', [354]],
    ];

    foreach ($commands as [$command, $expectedCodes]) {
        $result = smtpCommand($socket, $command, $expectedCodes);
        if (!$result['success']) {
            fclose($socket);
            return $result;
        }
    }

    $message = smtpBuildMimeMessage($toEmail, $toName, $subject, $htmlContent, $attachments);
    fwrite($socket, $message . "\r\n.\r\n");
    $result = smtpExpect($socket, [250]);

    if (!$result['success']) {
        fclose($socket);
        return $result;
    }

    smtpCommand($socket, 'QUIT', [221]);
    fclose($socket);

    return [
        'success' => true,
        'message' => 'Invitation email sent successfully.',
    ];
}

function sendSystemEmail(string $toEmail, string $toName, string $subject, string $htmlContent, array $attachments = []): array
{
    $provider = strtolower(trim((string) (defined('EMAIL_PROVIDER') ? EMAIL_PROVIDER : '')));

    if ($provider === 'smtp') {
        return sendSmtpEmail($toEmail, $toName, $subject, $htmlContent, $attachments);
    }

    if ($provider === 'brevo') {
        return sendBrevoEmail($toEmail, $toName, $subject, $htmlContent, $attachments);
    }

    return [
        'success' => false,
        'message' => 'EMAIL_PROVIDER is not configured. Set it in includes/config.php.',
    ];
}

function emailEventStudentCoordinatorHtml(array $event): string
{
    $name = trim((string) ($event['student_coordinator_name'] ?? ''));
    $branch = trim((string) ($event['student_coordinator_branch'] ?? ''));
    $mobile = trim((string) ($event['student_coordinator_mobile'] ?? ''));

    if ($name === '' && $branch === '' && $mobile === '') {
        return '';
    }

    $lines = [];
    if ($name !== '') {
        $lines[] = '<strong>Name:</strong> ' . htmlspecialchars($name, ENT_QUOTES);
    }
    if ($branch !== '') {
        $lines[] = '<strong>Branch:</strong> ' . htmlspecialchars($branch, ENT_QUOTES);
    }
    if ($mobile !== '') {
        $lines[] = '<strong>Mobile:</strong> ' . htmlspecialchars($mobile, ENT_QUOTES);
    }

    return "<p><strong>Student Coordinator for this event:</strong><br>" . implode("<br>\n", $lines) . "</p>\n";
}

function sendFacultyInvitationEmail(array $facultyAssignment, array $event): array
{
    $facultyName = trim((string) ($facultyAssignment['full_name'] ?? 'Faculty'));
    $facultyEmail = trim((string) ($facultyAssignment['email'] ?? ''));
    $facultyUsername = trim((string) ($facultyAssignment['username'] ?? ''));
    $loginUrl = appAbsoluteUrl('/faculty/login.php?username=' . urlencode($facultyUsername));

    if ($facultyEmail === '') {
        return [
            'success' => false,
            'message' => 'Faculty email address is missing.',
        ];
    }

    $subject = 'Invitation Letter for ' . (defined('INVITATION_FEST_NAME') ? INVITATION_FEST_NAME : 'Techvyom');
    $pdfFallbackNote = '';
    $htmlContent = ''
        . "<p>Dear " . htmlspecialchars($facultyName, ENT_QUOTES) . ",</p>\n"
        . "<p>Please find your invitation letter for " . htmlspecialchars((string) (defined('INVITATION_FEST_NAME') ? INVITATION_FEST_NAME : 'Techvyom'), ENT_QUOTES) . ".</p>\n"
        . "<p>You can also open your faculty login page here:</p>\n"
        . "<p><a href=\"" . htmlspecialchars($loginUrl, ENT_QUOTES) . "\">" . htmlspecialchars($loginUrl, ENT_QUOTES) . "</a></p>\n"
        . emailEventStudentCoordinatorHtml($event)
        . "<p>Regards,<br>" . htmlspecialchars((string) (defined('EMAIL_FROM_NAME') ? EMAIL_FROM_NAME : 'College Event Management'), ENT_QUOTES) . "</p>\n";

    $attachments = [];
    if (function_exists('generateInvitationPdf')) {
        $pdfResult = generateInvitationPdf($facultyAssignment, $event);
        if (!empty($pdfResult['success'])) {
            $attachments[] = [
                'path' => (string) $pdfResult['pdf_path'],
                'name' => invitationSanitizeFilePart($facultyName) . '_invitation.pdf',
                'mime_type' => 'application/pdf',
            ];
        } else {
            $pdfFallbackNote = '<p><strong>Note:</strong> PDF attachment could not be generated on the server, so the invitation details are included below.</p>';
        }
    }

    $htmlContent .= $pdfFallbackNote;

    if ($pdfFallbackNote !== '' && function_exists('invitationHtml')) {
        $htmlContent .= invitationHtml($facultyAssignment, $event);
    }

    $sendResult = sendSystemEmail($facultyEmail, $facultyName, $subject, $htmlContent, $attachments);
    if (!empty($sendResult['success']) && $pdfFallbackNote !== '') {
        $sendResult['message'] = 'Invitation email sent successfully without PDF attachment.';
    }

    return $sendResult;
}

function sendFacultyLoginDetailsEmail(mysqli $conn, array $facultyAssignment, array $event = []): array
{
    $facultyId = (int) ($facultyAssignment['user_id'] ?? $facultyAssignment['faculty_id'] ?? $facultyAssignment['id'] ?? 0);
    $assignmentId = (int) ($facultyAssignment['assignment_id'] ?? $facultyAssignment['event_faculty_id'] ?? $facultyAssignment['id'] ?? 0);
    $eventId = (int) ($event['id'] ?? 0);
    $facultyName = trim((string) ($facultyAssignment['full_name'] ?? 'Faculty'));
    $facultyEmail = trim((string) ($facultyAssignment['email'] ?? ''));
    $facultyUsername = trim((string) ($facultyAssignment['username'] ?? ''));
    $loginUrl = appAbsoluteUrl('/faculty/login.php?username=' . urlencode($facultyUsername));

    if ($facultyEmail === '') {
        return [
            'success' => false,
            'message' => 'Faculty email not found in Manage Faculty for login details email.',
        ];
    }

    if ($facultyUsername === '' || $facultyId <= 0) {
        return [
            'success' => false,
            'message' => 'Faculty account details are incomplete.',
        ];
    }

    $accountStmt = $conn->prepare(
        "SELECT current_login_password
         FROM users
         WHERE id = ? AND role = 'faculty'
         LIMIT 1"
    );
    $existingPassword = '';
    if ($accountStmt) {
        $accountStmt->bind_param("i", $facultyId);
        $accountStmt->execute();
        $accountResult = $accountStmt->get_result();
        $accountRow = $accountResult instanceof mysqli_result ? $accountResult->fetch_assoc() : null;
        $accountStmt->close();
        $existingPassword = trim((string) ($accountRow['current_login_password'] ?? ''));
    }

    $loginPassword = $existingPassword !== '' ? $existingPassword : generateFacultyLoginPassword();
    $passwordHash = password_hash($loginPassword, PASSWORD_DEFAULT);
    $stmt = $conn->prepare(
        "UPDATE users
         SET password = ?,
             login_password_expires_at = NULL,
             current_login_password = ?
         WHERE id = ? AND role = 'faculty'"
    );
    if (!$stmt) {
        return [
            'success' => false,
            'message' => 'Unable to prepare faculty password update.',
        ];
    }

    $stmt->bind_param("ssi", $passwordHash, $loginPassword, $facultyId);
    $passwordUpdated = $stmt->execute();
    $stmt->close();

    if (!$passwordUpdated) {
        return [
            'success' => false,
            'message' => 'Unable to reset faculty password before sending email.',
        ];
    }

    $eventName = trim((string) ($event['event_name'] ?? 'your assigned event'));
    $subject = 'Faculty Login Details - ' . ($eventName !== '' ? $eventName : 'Event Management System');
    $htmlContent = ''
        . "<p>Dear " . htmlspecialchars($facultyName, ENT_QUOTES) . ",</p>\n"
        . "<p>Your faculty login details are ready for the Event Management System.</p>\n"
        . "<p><strong>Username:</strong> " . htmlspecialchars($facultyUsername, ENT_QUOTES) . "<br>\n"
        . "<strong>Password:</strong> " . htmlspecialchars($loginPassword, ENT_QUOTES) . "</p>\n"
        . "<p><strong>Password Validity:</strong> Lifetime. This password does not expire unless admin sends a new password.</p>\n"
        . "<p><strong>Login Page:</strong> <a href=\"" . htmlspecialchars($loginUrl, ENT_QUOTES) . "\">" . htmlspecialchars($loginUrl, ENT_QUOTES) . "</a></p>\n"
        . ($eventName !== '' ? "<p><strong>Assigned Event:</strong> " . htmlspecialchars($eventName, ENT_QUOTES) . "</p>\n" : '')
        . emailEventStudentCoordinatorHtml($event)
        . "<p>If you logout after some scoring work, your saved evaluation data will remain stored. You can use the same password again unless admin sends a new password.</p>\n"
        . "<p>Regards,<br>" . htmlspecialchars((string) (defined('EMAIL_FROM_NAME') ? EMAIL_FROM_NAME : 'College Event Management'), ENT_QUOTES) . "</p>\n";

    $sendResult = sendSystemEmail($facultyEmail, $facultyName, $subject, $htmlContent);
    logFacultyEmailSend(
        $conn,
        $facultyId,
        $eventId,
        $assignmentId,
        'login_details',
        $facultyEmail,
        $subject,
        !empty($sendResult['success']) ? 'sent' : 'failed',
        $loginPassword
    );

    return $sendResult;
}
