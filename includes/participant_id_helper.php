<?php

function participantIdsEnsureTables(mysqli $conn): void
{
    if (!tableExists($conn, 'participant_identity_codes')) {
        $conn->query(
            "CREATE TABLE participant_identity_codes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                fest_id INT NOT NULL,
                identity_hash VARCHAR(64) NOT NULL,
                participant_prefix CHAR(1) NOT NULL,
                sequence_no INT NOT NULL,
                participant_code VARCHAR(30) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_participant_identity (fest_id, identity_hash),
                UNIQUE KEY uniq_participant_code (participant_code),
                UNIQUE KEY uniq_participant_sequence (fest_id, participant_prefix, sequence_no)
            )"
        );
    }

    if (tableExists($conn, 'registration_submissions')) {
        ensureColumn($conn, 'registration_submissions', 'participant_code', "VARCHAR(30) NULL AFTER event_type");
    }
}

function participantIdentityHash(string $email, string $mobile, string $rollNumber): string
{
    $normalizedEmail = strtolower(trim($email));
    $normalizedMobile = preg_replace('/\D+/', '', $mobile) ?? '';
    $normalizedRollNumber = strtolower(trim($rollNumber));

    return sha1($normalizedEmail . '|' . $normalizedMobile . '|' . $normalizedRollNumber);
}

function participantPrefixFromEventType(string $eventType): string
{
    return strtolower(trim($eventType)) === 'team' ? 'T' : 'P';
}

function participantFormattedCode(string $prefix, int $sequenceNo): string
{
    return 'SRMS ' . strtoupper($prefix) . '-' . str_pad((string) $sequenceNo, 3, '0', STR_PAD_LEFT);
}

function participantResolveCode(
    mysqli $conn,
    int $festId,
    string $eventType,
    string $email,
    string $mobile,
    string $rollNumber
): string {
    participantIdsEnsureTables($conn);

    if ($festId <= 0) {
        return '';
    }

    $identityHash = participantIdentityHash($email, $mobile, $rollNumber);
    $existingStmt = $conn->prepare(
        "SELECT participant_code
         FROM participant_identity_codes
         WHERE fest_id = ? AND identity_hash = ?
         LIMIT 1"
    );
    if ($existingStmt) {
        $existingStmt->bind_param("is", $festId, $identityHash);
        $existingStmt->execute();
        $existingResult = $existingStmt->get_result();
        $existingRow = $existingResult instanceof mysqli_result ? $existingResult->fetch_assoc() : null;
        $existingStmt->close();

        if (is_array($existingRow) && trim((string) ($existingRow['participant_code'] ?? '')) !== '') {
            return (string) $existingRow['participant_code'];
        }
    }

    $prefix = participantPrefixFromEventType($eventType);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $nextResult = $conn->query(
            "SELECT COALESCE(MAX(sequence_no), 0) + 1 AS next_sequence
             FROM participant_identity_codes
             WHERE fest_id = " . (int) $festId . "
               AND participant_prefix = '" . $conn->real_escape_string($prefix) . "'"
        );
        $nextRow = $nextResult instanceof mysqli_result ? $nextResult->fetch_assoc() : null;
        $nextSequence = max(1, (int) ($nextRow['next_sequence'] ?? 1));
        $participantCode = participantFormattedCode($prefix, $nextSequence);

        $insertStmt = $conn->prepare(
            "INSERT INTO participant_identity_codes
             (fest_id, identity_hash, participant_prefix, sequence_no, participant_code)
             VALUES (?, ?, ?, ?, ?)"
        );

        if (!$insertStmt) {
            break;
        }

        $insertStmt->bind_param("issis", $festId, $identityHash, $prefix, $nextSequence, $participantCode);
        $inserted = $insertStmt->execute();
        $insertStmt->close();

        if ($inserted) {
            return $participantCode;
        }

        $existingStmt = $conn->prepare(
            "SELECT participant_code
             FROM participant_identity_codes
             WHERE fest_id = ? AND identity_hash = ?
             LIMIT 1"
        );
        if ($existingStmt) {
            $existingStmt->bind_param("is", $festId, $identityHash);
            $existingStmt->execute();
            $existingResult = $existingStmt->get_result();
            $existingRow = $existingResult instanceof mysqli_result ? $existingResult->fetch_assoc() : null;
            $existingStmt->close();

            if (is_array($existingRow) && trim((string) ($existingRow['participant_code'] ?? '')) !== '') {
                return (string) $existingRow['participant_code'];
            }
        }
    }

    return '';
}

function participantBackfillSubmissionCodes(mysqli $conn): void
{
    participantIdsEnsureTables($conn);

    if (!tableExists($conn, 'registration_submissions')) {
        return;
    }

    $result = $conn->query(
        "SELECT
            rs.id,
            rs.event_type,
            rs.email,
            rs.mobile,
            rs.roll_number,
            COALESCE(e.fest_id, rf.fest_id, 0) AS fest_id
         FROM registration_submissions rs
         LEFT JOIN events e ON e.id = rs.event_id
         LEFT JOIN registration_forms rf ON rf.id = rs.form_id
         WHERE rs.participant_code IS NULL OR rs.participant_code = ''
         ORDER BY rs.id ASC"
    );

    if (!$result instanceof mysqli_result) {
        return;
    }

    $updateStmt = $conn->prepare("UPDATE registration_submissions SET participant_code = ? WHERE id = ?");
    if (!$updateStmt) {
        return;
    }

    while ($row = $result->fetch_assoc()) {
        $submissionId = (int) ($row['id'] ?? 0);
        $festId = (int) ($row['fest_id'] ?? 0);
        if ($submissionId <= 0 || $festId <= 0) {
            continue;
        }

        $participantCode = participantResolveCode(
            $conn,
            $festId,
            (string) ($row['event_type'] ?? 'single'),
            (string) ($row['email'] ?? ''),
            (string) ($row['mobile'] ?? ''),
            (string) ($row['roll_number'] ?? '')
        );

        if ($participantCode === '') {
            continue;
        }

        $updateStmt->bind_param("si", $participantCode, $submissionId);
        $updateStmt->execute();
    }

    $updateStmt->close();
}
