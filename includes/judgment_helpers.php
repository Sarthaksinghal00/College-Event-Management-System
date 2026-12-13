<?php

function judgmentScoreEditGraceSeconds(): int
{
    return 60;
}

function syncExpiredJudgments(mysqli $conn): void
{
    if (!tableExists($conn, 'judgments') || !columnExists($conn, 'judgments', 'timer_ends_at') || !columnExists($conn, 'judgments', 'status')) {
        return;
    }

    $conn->query(
        "UPDATE judgments
         SET status = 'locked',
             locked_at = COALESCE(locked_at, NOW())
         WHERE status = 'active'
           AND timer_ends_at IS NOT NULL
           AND DATE_ADD(timer_ends_at, INTERVAL " . judgmentScoreEditGraceSeconds() . " SECOND) <= NOW()"
    );
}

function judgmentPhase(array $judgment): string
{
    $status = strtolower(trim((string) ($judgment['status'] ?? 'draft')));
    if ($status === 'absent') {
        return 'absent';
    }

    if ($status === 'locked') {
        return 'locked';
    }

    $endsAt = trim((string) ($judgment['timer_ends_at'] ?? ''));
    if ($endsAt === '') {
        return $status === 'draft' ? 'draft' : 'locked';
    }

    $endTs = strtotime($endsAt);
    if ($endTs === false) {
        return 'locked';
    }

    $now = time();
    if ($now < $endTs) {
        return 'running';
    }

    if ($now < ($endTs + judgmentScoreEditGraceSeconds())) {
        return 'scoring';
    }

    return 'locked';
}

function judgmentIsOpen(array $judgment): bool
{
    return in_array(judgmentPhase($judgment), ['running', 'scoring'], true);
}

function judgmentIsEditable(array $judgment): bool
{
    return judgmentPhase($judgment) === 'scoring';
}

function judgmentRemainingSeconds(array $judgment): int
{
    $phase = judgmentPhase($judgment);
    $endsAt = trim((string) ($judgment['timer_ends_at'] ?? ''));
    if ($endsAt === '') {
        return 0;
    }

    $endTs = strtotime($endsAt);
    if ($endTs === false) {
        return 0;
    }

    if ($phase === 'running') {
        return max(0, $endTs - time());
    }

    if ($phase === 'scoring') {
        return max(0, ($endTs + judgmentScoreEditGraceSeconds()) - time());
    }

    return 0;
}

function judgmentStatusLabel(array $judgment): string
{
    $phase = judgmentPhase($judgment);

    if ($phase === 'running') {
        return 'Stopwatch Running';
    }

    if ($phase === 'scoring') {
        return 'Score Entry Open';
    }

    if ($phase === 'locked') {
        return 'Locked';
    }

    if ($phase === 'absent') {
        return 'Absent';
    }

    if ($phase === 'draft') {
        return 'Draft';
    }

    return ucfirst($phase);
}

function judgmentStatusClass(array $judgment): string
{
    $phase = judgmentPhase($judgment);

    if ($phase === 'running') {
        return 'badge-upcoming';
    }

    if ($phase === 'scoring') {
        return 'badge';
    }

    if ($phase === 'locked') {
        return 'badge-completed';
    }

    if ($phase === 'absent') {
        return 'badge-cancelled';
    }

    return 'badge';
}

function evaluationDurationMinutes(array $event): int
{
    $seconds = (int) ($event['evaluation_duration_seconds'] ?? 300);

    return max(1, (int) round($seconds / 60));
}

function eventScoreFields(array $event): array
{
    $count = max(1, min(5, (int) ($event['evaluation_score_count'] ?? 2)));
    $fields = [];

    for ($i = 1; $i <= $count; $i++) {
        $label = trim((string) ($event['evaluation_score_label_' . $i] ?? ''));
        if ($label === '') {
            $label = 'Score ' . $i;
        }

        $maxScore = (float) ($event['evaluation_score_max_' . $i] ?? ($event['evaluation_max_score'] ?? 100));
        if ($maxScore <= 0) {
            $maxScore = (float) ($event['evaluation_max_score'] ?? 100);
        }

        $fields[] = [
            'index' => $i,
            'column' => 'score_' . $i,
            'label' => $label,
            'max_score' => $maxScore,
        ];
    }

    return $fields;
}

function judgmentScoreTotalFromInput(array $input, array $event): float
{
    $total = 0.0;

    foreach (eventScoreFields($event) as $field) {
        $value = max(0, (float) ($input[$field['column']] ?? 0));
        $total += min($value, (float) $field['max_score']);
    }

    $maxScore = (float) ($event['evaluation_max_score'] ?? 100);

    return max(0, min($total, $maxScore));
}

function judgmentSanitizedScoreInput(array $input, array $event): array
{
    $sanitized = [];

    for ($i = 1; $i <= 5; $i++) {
        $sanitized['score_' . $i] = 0.0;
    }

    foreach (eventScoreFields($event) as $field) {
        $column = $field['column'];
        $value = (float) ($input[$column] ?? 0);
        $maxScore = (float) ($field['max_score'] ?? 0);

        $sanitized[$column] = ($value >= 0 && $value <= $maxScore) ? $value : 0.0;
    }

    return $sanitized;
}

function judgmentScoreParts(array $judgment, array $event): array
{
    $parts = [];

    foreach (eventScoreFields($event) as $field) {
        $parts[] = [
            'label' => $field['label'],
            'value' => (float) ($judgment[$field['column']] ?? 0),
        ];
    }

    return $parts;
}

function formatSecondsCompact(int $seconds): string
{
    $seconds = max(0, $seconds);
    $minutes = intdiv($seconds, 60);
    $remainingSeconds = $seconds % 60;

    return $minutes . 'm ' . str_pad((string) $remainingSeconds, 2, '0', STR_PAD_LEFT) . 's';
}

function judgmentTimerSummary(array $judgment): string
{
    $phase = judgmentPhase($judgment);

    if ($phase === 'running') {
        return 'Stopwatch: ' . formatSecondsCompact(judgmentRemainingSeconds($judgment));
    }

    if ($phase === 'scoring') {
        return 'Score entry: ' . formatSecondsCompact(judgmentRemainingSeconds($judgment));
    }

    if ($phase === 'locked') {
        return 'Completed';
    }

    if ($phase === 'absent') {
        return 'Marked absent';
    }

    return 'Manual';
}
