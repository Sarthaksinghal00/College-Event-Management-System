<?php
require_once '../includes/config.php';

requireAdmin();

$eventId = (int) ($_GET['id'] ?? 0);
$eventCode = trim((string) ($_GET['code'] ?? ''));
$eventName = trim((string) ($_GET['name'] ?? ''));
$event = null;

if ($eventId > 0) {
    $stmt = $conn->prepare("SELECT id FROM events WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $result = $stmt->get_result();
    $event = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
    $stmt->close();
}

if (!$event && $eventCode !== '') {
    $stmt = $conn->prepare("SELECT id FROM events WHERE event_id_unique = ? LIMIT 1");
    $stmt->bind_param("s", $eventCode);
    $stmt->execute();
    $result = $stmt->get_result();
    $event = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
    $stmt->close();
}

if (!$event && $eventName !== '') {
    $stmt = $conn->prepare("SELECT id FROM events WHERE event_name = ? LIMIT 1");
    $stmt->bind_param("s", $eventName);
    $stmt->execute();
    $result = $stmt->get_result();
    $event = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
    $stmt->close();
}

if ($event) {
    header('Location: ' . appUrl('admin/event-detail.php') . '?id=' . (int) $event['id']);
    exit();
}

header('Location: events.php?success=' . urlencode('Event detail not found. Please open it again from Event List.'));
exit();
