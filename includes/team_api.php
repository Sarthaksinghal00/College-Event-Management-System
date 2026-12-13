<?php

require_once __DIR__ . '/student_api.php';

function getTeamApiStudents(): array
{
    static $students = null;
    if (is_array($students)) {
        return $students;
    }

    $rows = fetchApiJson(defined('TEAM_API_URL') ? TEAM_API_URL : '', 'team_api_rows');
    $students = [];

    foreach ($rows as $team) {
        if (!is_array($team) || !isset($team['members']) || !is_array($team['members'])) {
            continue;
        }

        foreach ($team['members'] as $member) {
            if (!is_array($member)) {
                continue;
            }

            $student = normalizeStudentApiRecord($member);
            $student['event_name'] = trim((string) ($team['event'] ?? ''));
            $student['team_id'] = trim((string) ($team['team_id'] ?? ''));
            $student['source'] = 'team_api';
            $students[] = $student;
        }
    }

    return $students;
}
?>
