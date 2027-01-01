<?php
require_once __DIR__ . '/includes/config.php';
$pdo = db();
require_once __DIR__ . '/includes/auth.php';
header('Content-Type: application/json');
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Please sign in.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}
$data = json_decode(file_get_contents('php://input'), true) ?: [];
$title = trim($data['title'] ?? '');
$start = trim($data['start'] ?? '');
$end = trim($data['end'] ?? '') ?: $start;
if ($title === '' || $start === '') {
    echo json_encode(['success' => false, 'message' => 'Title and start date are required.']);
    exit;
}
try {
    $stmt = $pdo->prepare("INSERT INTO events (user_id, title, description, start_date, end_date) VALUES (?, ?, '', ?, ?)");
    $stmt->execute([$_SESSION['user_id'], $title, $start, $end]);
    echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
} catch (Exception $e) {
    error_log('save_event: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Could not save event.']);
}
