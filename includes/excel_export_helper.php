<?php

function excelExportStorageDirectory(): string
{
    $path = __DIR__ . '/../storage/exports';
    if (!is_dir($path)) {
        @mkdir($path, 0777, true);
    }

    return $path;
}

function excelTemplatePath(): string
{
    return (string) (defined('FACULTY_SCORE_TEMPLATE_PATH') ? FACULTY_SCORE_TEMPLATE_PATH : '');
}

function finalResultTemplatePath(): string
{
    return (string) (defined('FINAL_RESULT_TEMPLATE_PATH') ? FINAL_RESULT_TEMPLATE_PATH : '');
}

function excelCanRunCommand(): bool
{
    return function_exists('exec');
}

function excelScoreSheetPayload(array $event, string $judgeName, array $scoreFields, array $rows, array $coordinators = []): array
{
    $isTeamEvent = (($event['event_type'] ?? 'single') === 'team');
    $payloadRows = [];

    foreach ($rows as $index => $row) {
        $identifier = $isTeamEvent
            ? (string) ($row['team_name'] ?? $row['participant_name'] ?? '')
            : (string) (($row['participant_code'] ?? '') !== '' ? ($row['participant_code'] ?? '') : ($row['participant_name'] ?? ''));

        $scores = [];
        foreach ($scoreFields as $field) {
            $scores[] = (float) ($row[$field['column']] ?? 0);
        }

        $payloadRows[] = [
            'identifier' => $identifier,
            'scores' => $scores,
            'total' => (float) ($row['score'] ?? 0),
            'position' => $row['position'] ?? '',
        ];
    }

    return [
        'template_path' => excelTemplatePath(),
        'fest_name' => defined('INVITATION_FEST_NAME') ? INVITATION_FEST_NAME : 'TECHVYOM',
        'year' => date('Y'),
        'event_name' => (string) ($event['event_name'] ?? ''),
        'judge_name' => $judgeName,
        'coordinators' => array_values(array_filter($coordinators, static fn($value) => trim((string) $value) !== '')),
        'is_team_event' => $isTeamEvent,
        'score_fields' => array_map(static function (array $field): array {
            return [
                'label' => (string) ($field['label'] ?? ''),
                'max_score' => (float) ($field['max_score'] ?? 0),
            ];
        }, $scoreFields),
        'event_max_score' => (float) ($event['evaluation_max_score'] ?? 0),
        'rows' => $payloadRows,
    ];
}

function generateFacultyScoreSheet(array $payload, string $outputFileName): array
{
    if (!excelCanRunCommand()) {
        return [
            'success' => false,
            'message' => 'Server command execution is disabled.',
            'path' => '',
        ];
    }

    $storageDir = excelExportStorageDirectory();
    $payloadPath = $storageDir . '/' . uniqid('score_payload_', true) . '.json';
    $outputPath = $storageDir . '/' . $outputFileName;
    @file_put_contents($payloadPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    $pythonScript = __DIR__ . '/../scripts/generate_faculty_score_sheet.py';
    $command = 'python ' . escapeshellarg($pythonScript) . ' ' . escapeshellarg($payloadPath) . ' ' . escapeshellarg($outputPath);
    exec($command, $output, $exitCode);
    @unlink($payloadPath);

    if ($exitCode !== 0 || !is_file($outputPath)) {
        return [
            'success' => false,
            'message' => 'Excel sheet generation failed.',
            'path' => '',
        ];
    }

    return [
        'success' => true,
        'message' => 'Excel sheet generated successfully.',
        'path' => $outputPath,
    ];
}

function excelFinalResultPayload(array $event, array $eventJudges, array $rankingRows): array
{
    $isTeamEvent = (($event['event_type'] ?? 'single') === 'team');
    $judgeHeaders = [];
    foreach (array_slice($eventJudges, 0, 3) as $judge) {
        $judgeHeaders[] = (string) ($judge['faculty_name'] ?? 'Judge');
    }

    $rows = [];
    foreach ($rankingRows as $row) {
        $identifier = $isTeamEvent
            ? (string) (($row['team_name'] ?: $row['participant_name']) ?? '')
            : (string) (($row['participant_code'] ?? '') !== '' ? ($row['participant_code'] ?? '') : ($row['participant_name'] ?? ''));

        $judgeScores = [];
        foreach (array_slice($eventJudges, 0, 3) as $judge) {
            $judgeScores[] = (float) ($row['faculty_scores'][$judge['faculty_name']] ?? 0);
        }

        $rows[] = [
            'identifier' => $identifier,
            'judge_scores' => $judgeScores,
            'total' => (float) ($row['total_score'] ?? 0),
            'position' => (string) ($row['rank_label'] ?? ''),
        ];
    }

    return [
        'template_path' => finalResultTemplatePath(),
        'fest_name' => defined('INVITATION_FEST_NAME') ? INVITATION_FEST_NAME : 'TECHVYOM',
        'year' => date('Y'),
        'event_name' => (string) ($event['event_name'] ?? ''),
        'is_team_event' => $isTeamEvent,
        'event_max_score' => (float) ($event['evaluation_max_score'] ?? 0),
        'judge_headers' => $judgeHeaders,
        'rows' => $rows,
    ];
}

function generateFinalResultSheet(array $payload, string $outputFileName): array
{
    if (!excelCanRunCommand()) {
        return [
            'success' => false,
            'message' => 'Server command execution is disabled.',
            'path' => '',
        ];
    }

    $storageDir = excelExportStorageDirectory();
    $payloadPath = $storageDir . '/' . uniqid('final_payload_', true) . '.json';
    $outputPath = $storageDir . '/' . $outputFileName;
    @file_put_contents($payloadPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    $pythonScript = __DIR__ . '/../scripts/generate_final_result_sheet.py';
    $command = 'python ' . escapeshellarg($pythonScript) . ' ' . escapeshellarg($payloadPath) . ' ' . escapeshellarg($outputPath);
    exec($command, $output, $exitCode);
    @unlink($payloadPath);

    if ($exitCode !== 0 || !is_file($outputPath)) {
        return [
            'success' => false,
            'message' => 'Final result Excel generation failed.',
            'path' => '',
        ];
    }

    return [
        'success' => true,
        'message' => 'Final result Excel generated successfully.',
        'path' => $outputPath,
    ];
}

function excelHtmlCell(string $value, string $tag = 'td', string $style = ''): string
{
    $styleAttribute = $style !== '' ? ' style="' . htmlspecialchars($style, ENT_QUOTES) . '"' : '';
    return '<' . $tag . $styleAttribute . '>' . htmlspecialchars($value, ENT_QUOTES) . '</' . $tag . '>';
}

function downloadFacultyScoreSheetXlsFallback(array $payload, string $outputFileName): void
{
    $fileName = preg_replace('/\.xlsx$/i', '.xls', $outputFileName);
    if ($fileName === $outputFileName) {
        $fileName .= '.xls';
    }

    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . basename($fileName));

    $scoreFields = array_slice($payload['score_fields'] ?? [], 0, 4);
    $headers = ['Sr.<br>No.', ($payload['is_team_event'] ?? false) ? 'Team Name' : 'PID/TID'];
    foreach ($scoreFields as $index => $field) {
        $label = trim((string) ($field['label'] ?? '')) !== '' ? (string) $field['label'] : 'Score ' . ($index + 1);
        $headers[] = $label . ' (Max ' . (string) ($field['max_score'] ?? '') . ')';
    }
    while (count($headers) < 6) {
        $headers[] = '';
    }
    $headers[] = 'Total';
    $headers[] = 'Position';

    $coordinators = array_values(array_filter($payload['coordinators'] ?? [], static fn ($value): bool => trim((string) $value) !== ''));
    $coordinatorLabel = implode(', ', array_map('strval', $coordinators));
    $rows = $payload['rows'] ?? [];
    $rowCount = max(35, count($rows));

    echo "\xEF\xBB\xBF";
    echo '<!doctype html><html><head><meta charset="utf-8"><style>
        table{border-collapse:collapse;font-family:"Times New Roman",serif;}
        td,th{border:1px solid #000;padding:4px 6px;text-align:center;vertical-align:middle;mso-number-format:"\@";}
        .title{font-size:20pt;font-weight:bold;}
        .college{font-size:15pt;font-weight:bold;letter-spacing:1px;}
        .meta{font-size:15pt;}
        .bold{font-weight:bold;}
        .footer{font-size:14pt;font-weight:bold;text-align:left;}
    </style></head><body><table>';
    echo '<tr><td class="title" colspan="8">' . htmlspecialchars(strtoupper((string) ($payload['fest_name'] ?? 'TECHVYOM')) . '-' . (string) ($payload['year'] ?? ''), ENT_QUOTES) . '</td></tr>';
    echo '<tr><td class="college" colspan="8">SHRI RAM MURTI SMARAK COLLEGE OF ENGINEERING &amp;<br>TECHNOLOGY</td></tr>';
    echo '<tr><td class="meta" colspan="8">Event Name - ' . htmlspecialchars((string) ($payload['event_name'] ?? ''), ENT_QUOTES) . '</td></tr>';
    echo '<tr><td class="meta bold" colspan="4">Coordinator Name: ' . htmlspecialchars($coordinatorLabel, ENT_QUOTES) . '</td><td class="meta bold" colspan="4">Judge Name: ' . htmlspecialchars((string) ($payload['judge_name'] ?? ''), ENT_QUOTES) . '</td></tr>';
    echo '<tr><td class="meta bold" colspan="8">Parameters</td></tr>';
    echo '<tr>';
    foreach ($headers as $header) {
        echo '<th>' . $header . '</th>';
    }
    echo '</tr>';

    for ($index = 0; $index < $rowCount; $index++) {
        $row = $rows[$index] ?? [];
        $scores = is_array($row['scores'] ?? null) ? $row['scores'] : [];
        $line = [(string) ($index + 1), (string) ($row['identifier'] ?? '')];
        for ($scoreIndex = 0; $scoreIndex < 4; $scoreIndex++) {
            $line[] = isset($scores[$scoreIndex]) ? (string) $scores[$scoreIndex] : '';
        }
        $line[] = isset($row['total']) ? (string) $row['total'] : '';
        $line[] = (string) ($row['position'] ?? '');
        echo '<tr>';
        foreach ($line as $value) {
            echo excelHtmlCell($value);
        }
        echo '</tr>';
    }

    echo '<tr><td colspan="8" style="height:70px;border-left:0;border-right:0;"></td></tr>';
    echo '<tr><td class="footer" colspan="4">Student Co-ordinator Signature</td><td colspan="2"></td><td class="footer" colspan="2">Judge\'s Signature</td></tr>';
    echo '</table></body></html>';
    exit();
}

function downloadFinalResultSheetXlsFallback(array $payload, string $outputFileName): void
{
    $fileName = preg_replace('/\.xlsx$/i', '.xls', $outputFileName);
    if ($fileName === $outputFileName) {
        $fileName .= '.xls';
    }

    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . basename($fileName));

    $judgeHeaders = array_slice($payload['judge_headers'] ?? [], 0, 3);
    $headers = ['Sr.<br>No.', ($payload['is_team_event'] ?? false) ? 'Team Name' : 'PID/TID'];
    $eventMaxScore = (string) ($payload['event_max_score'] ?? '');
    for ($index = 0; $index < 3; $index++) {
        $judgeName = trim((string) ($judgeHeaders[$index] ?? '')) !== '' ? (string) $judgeHeaders[$index] : 'Judge name ' . ($index + 1);
        $headers[] = $judgeName . ' (Max ' . $eventMaxScore . ')';
    }
    $headers[] = '';
    $headers[] = 'Total';
    $headers[] = 'Position';

    $rows = $payload['rows'] ?? [];
    $rowCount = max(35, count($rows));

    echo "\xEF\xBB\xBF";
    echo '<!doctype html><html><head><meta charset="utf-8"><style>
        table{border-collapse:collapse;font-family:"Times New Roman",serif;}
        td,th{border:1px solid #000;padding:4px 6px;text-align:center;vertical-align:middle;mso-number-format:"\@";}
        .title{font-size:20pt;font-weight:bold;}
        .college{font-size:15pt;font-weight:bold;letter-spacing:1px;}
        .meta{font-size:15pt;}
        .bold{font-weight:bold;}
        .footer{font-size:14pt;font-weight:bold;text-align:left;}
    </style></head><body><table>';
    echo '<tr><td class="title" colspan="8">' . htmlspecialchars(strtoupper((string) ($payload['fest_name'] ?? 'TECHVYOM')) . '-' . (string) ($payload['year'] ?? ''), ENT_QUOTES) . '</td></tr>';
    echo '<tr><td class="college" colspan="8">SHRI RAM MURTI SMARAK COLLEGE OF ENGINEERING &amp; TECHNOLOGY</td></tr>';
    echo '<tr><td class="meta" colspan="8">Event Name - ' . htmlspecialchars((string) ($payload['event_name'] ?? ''), ENT_QUOTES) . '</td></tr>';
    echo '<tr><td class="meta bold" colspan="8">Final Result</td></tr>';
    echo '<tr>';
    foreach ($headers as $header) {
        echo '<th>' . $header . '</th>';
    }
    echo '</tr>';

    for ($index = 0; $index < $rowCount; $index++) {
        $row = $rows[$index] ?? [];
        $scores = is_array($row['judge_scores'] ?? null) ? $row['judge_scores'] : [];
        $line = [(string) ($index + 1), (string) ($row['identifier'] ?? '')];
        for ($scoreIndex = 0; $scoreIndex < 3; $scoreIndex++) {
            $line[] = isset($scores[$scoreIndex]) ? (string) $scores[$scoreIndex] : '';
        }
        $line[] = '';
        $line[] = isset($row['total']) ? (string) $row['total'] : '';
        $line[] = (string) ($row['position'] ?? '');
        echo '<tr>';
        foreach ($line as $value) {
            echo excelHtmlCell($value);
        }
        echo '</tr>';
    }

    echo '<tr><td colspan="8" style="height:70px;border-left:0;border-right:0;"></td></tr>';
    echo '<tr><td class="footer" colspan="2">JC Signature</td><td colspan="4"></td><td class="footer" colspan="2">Signature</td></tr>';
    echo '</table></body></html>';
    exit();
}

function facultyActivityExcelPayload(array $rows): array
{
    $payloadRows = [];

    foreach ($rows as $index => $row) {
        $payloadRows[] = [
            'sr_no' => $index + 1,
            'full_name' => (string) ($row['full_name'] ?? ''),
            'department' => (string) ($row['department'] ?? ''),
            'username' => (string) ($row['username'] ?? ''),
            'login_details_sent_count' => (int) ($row['login_details_sent_count'] ?? 0),
            'current_login_password' => (string) ($row['current_login_password'] ?? ''),
            'login_at' => (string) ($row['login_at_ist'] ?? ''),
            'last_seen_at' => (string) ($row['last_seen_at_ist'] ?? ''),
            'logout_at' => (string) ($row['logout_at_ist'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
        ];
    }

    return [
        'title' => 'Faculty Activity Log',
        'timezone' => defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Asia/Kolkata',
        'rows' => $payloadRows,
    ];
}

function generateFacultyActivitySheet(array $payload, string $outputFileName): array
{
    if (!excelCanRunCommand()) {
        return [
            'success' => false,
            'message' => 'Server command execution is disabled.',
            'path' => '',
        ];
    }

    $storageDir = excelExportStorageDirectory();
    $payloadPath = $storageDir . '/' . uniqid('faculty_activity_payload_', true) . '.json';
    $outputPath = $storageDir . '/' . $outputFileName;
    @file_put_contents($payloadPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    $pythonScript = __DIR__ . '/../scripts/generate_faculty_activity_sheet.py';
    $command = 'python ' . escapeshellarg($pythonScript) . ' ' . escapeshellarg($payloadPath) . ' ' . escapeshellarg($outputPath);
    exec($command, $output, $exitCode);
    @unlink($payloadPath);

    if ($exitCode !== 0 || !is_file($outputPath)) {
        return [
            'success' => false,
            'message' => 'Faculty activity Excel generation failed.',
            'path' => '',
        ];
    }

    return [
        'success' => true,
        'message' => 'Faculty activity Excel generated successfully.',
        'path' => $outputPath,
    ];
}

function downloadFacultyActivitySheetXlsFallback(array $payload, string $outputFileName): void
{
    $fileName = preg_replace('/\.xlsx$/i', '.xls', $outputFileName);
    if ($fileName === $outputFileName) {
        $fileName .= '.xls';
    }

    $headers = [
        '#',
        'Faculty Name',
        'Department',
        'Username',
        'Login Details Sent',
        'Current Login Password',
        'Login Time',
        'Last Seen',
        'Logout Time',
        'Status',
    ];

    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . basename($fileName));

    echo "\xEF\xBB\xBF";
    echo '<!doctype html><html><head><meta charset="utf-8"><style>
        table{border-collapse:collapse;font-family:Arial,sans-serif;}
        td,th{border:1px solid #111827;padding:8px 10px;text-align:left;vertical-align:top;mso-number-format:"\@";}
        th{background:#667eea;color:#fff;font-weight:bold;}
        .title{font-size:16pt;font-weight:bold;text-align:center;background:#f8fafc;color:#111827;}
        .meta{font-size:10pt;text-align:center;background:#f8fafc;color:#475569;}
    </style></head><body><table>';

    echo '<tr><td class="title" colspan="' . count($headers) . '">' . htmlspecialchars((string) ($payload['title'] ?? 'Faculty Activity Log'), ENT_QUOTES) . '</td></tr>';
    echo '<tr><td class="meta" colspan="' . count($headers) . '">Timezone: ' . htmlspecialchars((string) ($payload['timezone'] ?? ''), ENT_QUOTES) . '</td></tr>';
    echo '<tr>';
    foreach ($headers as $header) {
        echo '<th>' . htmlspecialchars($header, ENT_QUOTES) . '</th>';
    }
    echo '</tr>';

    foreach (($payload['rows'] ?? []) as $row) {
        $line = [
            (string) ($row['sr_no'] ?? ''),
            (string) ($row['full_name'] ?? ''),
            (string) ($row['department'] ?? ''),
            (string) ($row['username'] ?? ''),
            (string) ($row['login_details_sent_count'] ?? ''),
            (string) ($row['current_login_password'] ?? ''),
            (string) ($row['login_at'] ?? ''),
            (string) ($row['last_seen_at'] ?? ''),
            (string) ($row['logout_at'] ?? ''),
            ucwords(str_replace('_', ' ', (string) ($row['status'] ?? ''))),
        ];

        echo '<tr>';
        foreach ($line as $value) {
            echo excelHtmlCell(trim($value) !== '' ? $value : '-');
        }
        echo '</tr>';
    }

    echo '</table></body></html>';
    exit();
}

function judgesListExcelPayload(array $rows): array
{
    $payloadRows = [];
    $judgeColumnCount = 3;

    foreach ($rows as $row) {
        $judgeCount = is_array($row['judges'] ?? null) ? count($row['judges']) : 0;
        if ($judgeCount > $judgeColumnCount) {
            $judgeColumnCount = $judgeCount;
        }
    }

    foreach ($rows as $row) {
        $judgeValues = [];
        for ($index = 0; $index < $judgeColumnCount; $index++) {
            $judgeValues[] = (string) (($row['judges'][$index]['name'] ?? ''));
        }

        $payloadRows[] = [
            'serial' => (int) ($row['serial'] ?? 0),
            'event_name' => (string) ($row['event_name'] ?? ''),
            'timing' => (string) ($row['timing'] ?? ''),
            'venue' => (string) ($row['venue'] ?? ''),
            'judges' => $judgeValues,
        ];
    }

    return [
        'title' => (defined('INVITATION_FEST_NAME') ? INVITATION_FEST_NAME : 'TECHVYOM') . ' - ' . date('Y'),
        'subtitle' => 'Judges List',
        'judge_column_count' => $judgeColumnCount,
        'rows' => $payloadRows,
    ];
}

function generateJudgesListSheet(array $payload, string $outputFileName): array
{
    if (!excelCanRunCommand()) {
        return [
            'success' => false,
            'message' => 'Server command execution is disabled.',
            'path' => '',
        ];
    }

    $storageDir = excelExportStorageDirectory();
    $payloadPath = $storageDir . '/' . uniqid('judges_list_payload_', true) . '.json';
    $outputPath = $storageDir . '/' . $outputFileName;
    @file_put_contents($payloadPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    $pythonScript = __DIR__ . '/../scripts/generate_judges_list_sheet.py';
    $command = 'python ' . escapeshellarg($pythonScript) . ' ' . escapeshellarg($payloadPath) . ' ' . escapeshellarg($outputPath);
    exec($command, $output, $exitCode);
    @unlink($payloadPath);

    if ($exitCode !== 0 || !is_file($outputPath)) {
        return [
            'success' => false,
            'message' => 'Judges list Excel generation failed.',
            'path' => '',
        ];
    }

    return [
        'success' => true,
        'message' => 'Judges list Excel generated successfully.',
        'path' => $outputPath,
    ];
}
