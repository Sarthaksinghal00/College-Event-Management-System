<?php

function invitationStorageDirectory(): string
{
    $path = __DIR__ . '/../storage/invitations';
    if (!is_dir($path)) {
        @mkdir($path, 0777, true);
    }

    return $path;
}

function invitationSanitizeFilePart(string $value): string
{
    $value = preg_replace('/[^A-Za-z0-9_-]+/', '_', trim($value)) ?? trim($value);
    return trim($value, '_') !== '' ? trim($value, '_') : 'invitation';
}

function invitationInferGreeting(string $name): string
{
    $normalized = strtolower(trim($name));
    $femaleMarkers = [' ms ', ' miss ', ' mrs ', ' ms.', ' mrs.', ' miss.', 'shivangi', 'sakshi', 'aafreen', 'anu', 'akansha', 'jyoti', 'ritika', 'shailesh?'];

    if (str_contains($normalized, 'mrs') || str_contains($normalized, 'ms') || str_contains($normalized, 'miss')) {
        return 'Respected Madam,';
    }

    foreach ($femaleMarkers as $marker) {
        if (str_contains(' ' . $normalized . ' ', $marker)) {
            return 'Respected Madam,';
        }
    }

    return 'Respected Sir,';
}

function invitationRecipientName(string $name): string
{
    $trimmed = trim($name);
    if ($trimmed === '') {
        return 'Faculty Member';
    }

    return ucwords(strtolower($trimmed));
}

function invitationDepartmentLabel(string $department): string
{
    $trimmed = trim($department);
    if ($trimmed === '') {
        return 'DEPARTMENT';
    }

    return strtoupper($trimmed) . ', DEPARTMENT';
}

function invitationEventTimeLabel(array $event): string
{
    $startTime = trim((string) ($event['start_time'] ?? ''));
    $endTime = trim((string) ($event['end_time'] ?? ''));

    if ($startTime === '' && $endTime === '') {
        return (string) (defined('INVITATION_EVENT_TIME') ? INVITATION_EVENT_TIME : '10:00 am - Onwards');
    }

    $formattedStart = $startTime !== '' ? date('g:i a', strtotime($startTime)) : '';
    $formattedEnd = $endTime !== '' ? date('g:i a', strtotime($endTime)) : '';

    if ($formattedStart !== '' && $formattedEnd !== '') {
        return $formattedStart . ' - ' . $formattedEnd;
    }

    if ($formattedStart !== '') {
        return $formattedStart . ' - Onwards';
    }

    return $formattedEnd;
}

function invitationHtml(array $facultyAssignment, array $event = []): string
{
    $recipientName = invitationRecipientName((string) ($facultyAssignment['full_name'] ?? ''));
    $departmentLabel = invitationDepartmentLabel((string) ($facultyAssignment['department'] ?? ''));
    $greeting = invitationInferGreeting($recipientName);
    $eventName = trim((string) ($event['event_name'] ?? ''));
    if ($eventName === '') {
        $eventName = (string) (defined('INVITATION_EVENT_NAME') ? INVITATION_EVENT_NAME : 'Tech Gallery');
    }

    $eventDate = trim((string) ($event['start_date'] ?? ''));
    if ($eventDate !== '') {
        $eventDate = date('d-m-Y', strtotime($eventDate));
    } else {
        $eventDate = (string) (defined('INVITATION_EVENT_DATE') ? INVITATION_EVENT_DATE : '11-05-2024');
    }

    $eventTime = invitationEventTimeLabel($event);
    $eventVenue = trim((string) ($event['location'] ?? ''));
    if ($eventVenue === '') {
        $eventVenue = (string) (defined('INVITATION_EVENT_VENUE') ? INVITATION_EVENT_VENUE : 'Old Auditorium');
    }
    $studentCoordinatorName = trim((string) ($event['student_coordinator_name'] ?? ''));
    $studentCoordinatorBranch = trim((string) ($event['student_coordinator_branch'] ?? ''));
    $studentCoordinatorMobile = trim((string) ($event['student_coordinator_mobile'] ?? ''));
    $studentCoordinatorLabel = '';
    if ($studentCoordinatorName !== '' || $studentCoordinatorBranch !== '' || $studentCoordinatorMobile !== '') {
        $studentCoordinatorParts = array_filter([
            $studentCoordinatorName,
            $studentCoordinatorBranch,
            $studentCoordinatorMobile,
        ], static fn (string $value): bool => trim($value) !== '');
        $studentCoordinatorLabel = implode(' | ', $studentCoordinatorParts);
    }

    $festName = (string) (defined('INVITATION_FEST_NAME') ? INVITATION_FEST_NAME : 'Techvyom');
    $signatoryName = (string) (defined('INVITATION_SIGNATORY_NAME') ? INVITATION_SIGNATORY_NAME : 'Kaushik Gupta');
    $signatoryRole = (string) (defined('INVITATION_SIGNATORY_ROLE') ? INVITATION_SIGNATORY_ROLE : 'Chair Person - Judgement Club');

    return '<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Invitation</title>
<style>
@page{size:A4;margin:0;}
*{box-sizing:border-box;}
body{font-family:"Times New Roman",serif;background:#ffffff;margin:0;padding:0;color:#111;}
.sheet{width:794px;min-height:1123px;margin:0 auto;background:#ffffff;}
.header{background:#fff;color:#8f2c1e;padding:26px 34px 18px;display:flex;justify-content:space-between;align-items:flex-start;}
.college{max-width:520px;}
.college-name{font-family:Arial,sans-serif;font-weight:800;line-height:1.06;font-size:30px;letter-spacing:-0.3px;}
.trust{font-family:Arial,sans-serif;color:#4a3d84;font-size:13px;font-weight:700;margin-top:10px;}
.brand{display:flex;align-items:center;gap:10px;margin-top:2px;}
.seal{width:64px;height:64px;border:2px solid #b66842;border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:Arial,sans-serif;font-size:10px;font-weight:700;color:#b66842;}
.logo{font-family:Arial,sans-serif;font-weight:900;font-size:30px;color:#b13222;line-height:1;}
.content{padding:18px 34px 36px;}
.title{text-align:center;font-size:24px;font-style:italic;font-weight:700;text-decoration:underline;margin:0 0 16px;}
.line{font-size:15px;line-height:1.4;margin:0 0 6px;}
.recipient{margin-left:58px;font-size:17px;font-weight:700;margin-top:10px;margin-bottom:0;}
.dept{margin-left:58px;font-size:15px;margin-top:10px;margin-bottom:0;}
.subject{font-size:15px;margin:18px 0 12px;font-weight:700;line-height:1.4;}
.subject em{font-style:italic;font-weight:400;}
.para{font-size:14px;line-height:1.6;text-align:justify;margin:0 0 12px;}
table{width:100%;border-collapse:collapse;margin:12px 0 16px;font-size:14px;background:#ffffff;}
td{border-top:1px solid #111;border-bottom:1px solid #111;padding:8px 12px;vertical-align:middle;}
td:first-child{width:30%;font-weight:700;}
td:last-child{text-align:center;}
.closing{font-size:14px;line-height:1.6;margin-top:8px;margin-bottom:0;}
.sign-wrap{margin-top:78px;text-align:left;}
.sign{font-size:15px;font-weight:700;}
.sign-role{font-size:14px;margin-top:6px;}
</style>
</head>
<body>
<div class="sheet">
<div class="header">
<div class="college">
<div class="college-name">Shri Ram Murti Smarak<br>College of Engineering &amp; Technology,<br>Bareilly</div>
<div class="trust">(Established &amp; run by Shri Ram Murti Smarak Trust)</div>
</div>
<div class="brand">
<div class="seal">SRMS</div>
<div class="logo">SRMS</div>
</div>
</div>
<div class="content">
<div class="title">INVITATION</div>
<p class="line">To,</p>
<p class="recipient">' . htmlspecialchars($recipientName, ENT_QUOTES) . '</p>
<p class="dept">' . htmlspecialchars($departmentLabel, ENT_QUOTES) . '</p>
<p class="subject">Subject: - <em>Invitation for Jury Member for ' . htmlspecialchars($festName, ENT_QUOTES) . '.</em></p>
<p class="para">' . htmlspecialchars($greeting, ENT_QUOTES) . '</p>
<p class="para">On behalf of the Techvyom team, we take this opportunity to invite you as a jury member for the event in ' . htmlspecialchars($festName, ENT_QUOTES) . ' as per the following schedule:</p>
<table>
<tr><td>Event</td><td>' . htmlspecialchars($eventName, ENT_QUOTES) . '</td></tr>
<tr><td>Date</td><td>' . htmlspecialchars($eventDate, ENT_QUOTES) . '</td></tr>
<tr><td>Time</td><td>' . htmlspecialchars($eventTime, ENT_QUOTES) . '</td></tr>
<tr><td>Venue</td><td>' . htmlspecialchars($eventVenue, ENT_QUOTES) . '</td></tr>
' . ($studentCoordinatorLabel !== '' ? '<tr><td>Student Coordinator</td><td>' . htmlspecialchars($studentCoordinatorLabel, ENT_QUOTES) . '</td></tr>' : '') . '
</table>
<p class="closing">We hope you will accept the invitation and spare your valuable time.</p>
<p class="closing">Regards!</p>
<div class="sign-wrap">
<div class="sign">(' . htmlspecialchars($signatoryName, ENT_QUOTES) . ')</div>
<div class="sign-role">' . htmlspecialchars($signatoryRole, ENT_QUOTES) . '</div>
</div>
</div>
</div>
</body>
</html>';
}

function invitationHtmlPath(array $facultyAssignment): string
{
    $fileName = invitationSanitizeFilePart((string) ($facultyAssignment['full_name'] ?? 'faculty')) . '_invitation.html';
    return invitationStorageDirectory() . '/' . $fileName;
}

function invitationPdfPath(array $facultyAssignment): string
{
    $fileName = invitationSanitizeFilePart((string) ($facultyAssignment['full_name'] ?? 'faculty')) . '_invitation.pdf';
    return invitationStorageDirectory() . '/' . $fileName;
}

function generateInvitationHtml(array $facultyAssignment, array $event = []): string
{
    $path = invitationHtmlPath($facultyAssignment);
    @file_put_contents($path, invitationHtml($facultyAssignment, $event));
    return $path;
}

function invitationBrowserCandidates(): array
{
    return [
        'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe',
        'C:\Program Files\Microsoft\Edge\Application\msedge.exe',
        'C:\Program Files\Google\Chrome\Application\chrome.exe',
        '/usr/bin/microsoft-edge',
        '/usr/bin/microsoft-edge-stable',
        '/usr/bin/google-chrome',
        '/usr/bin/google-chrome-stable',
        '/usr/bin/chromium-browser',
        '/usr/bin/chromium',
    ];
}

function invitationBrowserPath(): string
{
    foreach (invitationBrowserCandidates() as $candidate) {
        if (is_file($candidate)) {
            return $candidate;
        }
    }

    return '';
}

function generateInvitationPdf(array $facultyAssignment, array $event = []): array
{
    $htmlPath = generateInvitationHtml($facultyAssignment, $event);
    $pdfPath = invitationPdfPath($facultyAssignment);
    $browserPath = invitationBrowserPath();

    if ($browserPath === '') {
        return [
            'success' => false,
            'message' => 'No supported headless browser was found for PDF generation.',
            'pdf_path' => '',
            'html_path' => $htmlPath,
        ];
    }

    $command = '"' . $browserPath . '" --headless --disable-gpu --print-to-pdf="' . $pdfPath . '" "file:///' . str_replace('\\', '/', $htmlPath) . '"';
    exec($command, $output, $exitCode);

    if ($exitCode !== 0 || !is_file($pdfPath)) {
        return [
            'success' => false,
            'message' => 'Invitation PDF generation failed.',
            'pdf_path' => '',
            'html_path' => $htmlPath,
        ];
    }

    return [
        'success' => true,
        'message' => 'Invitation PDF generated successfully.',
        'pdf_path' => $pdfPath,
        'html_path' => $htmlPath,
    ];
}
