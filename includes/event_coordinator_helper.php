<?php

function ensureEventStudentCoordinatorTable(mysqli $conn): void
{
    if (!function_exists('tableExists')) {
        return;
    }

    if (!tableExists($conn, 'event_student_coordinators')) {
        $conn->query(
            "CREATE TABLE event_student_coordinators (
                id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                event_id INT NOT NULL,
                coordinator_name VARCHAR(200) NOT NULL DEFAULT '',
                branch VARCHAR(120) NOT NULL DEFAULT '',
                mobile VARCHAR(30) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_event_student_coordinator (event_id),
                INDEX idx_event_student_coordinators_event (event_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        return;
    }

    ensureColumn($conn, 'event_student_coordinators', 'coordinator_name', "VARCHAR(200) NOT NULL DEFAULT '' AFTER event_id");
    ensureColumn($conn, 'event_student_coordinators', 'branch', "VARCHAR(120) NOT NULL DEFAULT '' AFTER coordinator_name");
    ensureColumn($conn, 'event_student_coordinators', 'mobile', "VARCHAR(30) NOT NULL DEFAULT '' AFTER branch");
}

function eventStudentCoordinator(mysqli $conn, int $eventId): array
{
    ensureEventStudentCoordinatorTable($conn);

    $empty = [
        'coordinator_name' => '',
        'branch' => '',
        'mobile' => '',
    ];

    if ($eventId <= 0) {
        return $empty;
    }

    $stmt = $conn->prepare(
        "SELECT coordinator_name, branch, mobile
         FROM event_student_coordinators
         WHERE event_id = ?
         LIMIT 1"
    );
    if (!$stmt) {
        return $empty;
    }

    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$row) {
        return $empty;
    }

    return [
        'coordinator_name' => trim((string) ($row['coordinator_name'] ?? '')),
        'branch' => trim((string) ($row['branch'] ?? '')),
        'mobile' => trim((string) ($row['mobile'] ?? '')),
    ];
}

function eventStudentCoordinatorMap(mysqli $conn): array
{
    ensureEventStudentCoordinatorTable($conn);

    $map = [];
    $result = $conn->query(
        "SELECT event_id, coordinator_name, branch, mobile
         FROM event_student_coordinators"
    );

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $map[(int) ($row['event_id'] ?? 0)] = [
                'coordinator_name' => trim((string) ($row['coordinator_name'] ?? '')),
                'branch' => trim((string) ($row['branch'] ?? '')),
                'mobile' => trim((string) ($row['mobile'] ?? '')),
            ];
        }
    }

    return $map;
}

function saveEventStudentCoordinator(mysqli $conn, int $eventId, string $name, string $branch, string $mobile): bool
{
    ensureEventStudentCoordinatorTable($conn);

    if ($eventId <= 0) {
        return false;
    }

    $name = trim($name);
    $branch = trim($branch);
    $mobile = preg_replace('/[^\d+\-\s]/', '', trim($mobile)) ?? trim($mobile);

    $stmt = $conn->prepare(
        "INSERT INTO event_student_coordinators (event_id, coordinator_name, branch, mobile)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
             coordinator_name = VALUES(coordinator_name),
             branch = VALUES(branch),
             mobile = VALUES(mobile),
             updated_at = CURRENT_TIMESTAMP"
    );
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param("isss", $eventId, $name, $branch, $mobile);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

function eventWithStudentCoordinator(array $event, array $coordinator): array
{
    $event['student_coordinator_name'] = trim((string) ($coordinator['coordinator_name'] ?? ''));
    $event['student_coordinator_branch'] = trim((string) ($coordinator['branch'] ?? ''));
    $event['student_coordinator_mobile'] = trim((string) ($coordinator['mobile'] ?? ''));

    return $event;
}
