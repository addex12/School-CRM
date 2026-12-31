<?php
/**
 * Developer: Adugna Gizaw
 * Email: gizawadugna@gmail.com
 * LinkedIn: https://www.linkedin.com/in/eleganceict
 * Twitter: https://twitter.com/eleganceict1
 * GitHub: https://github.com/addex12
 * Patent rights reserved.
 */

session_start();
require_once __DIR__ . '/includes/config.php';
$pdo = db();
require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);

    if (!isset($data['id'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid data.']);
        exit();
    }

    try {
        if ((int)($_SESSION['role_id'] ?? 0) === 1) {
            $stmt = $pdo->prepare("DELETE FROM events WHERE id = ?");
            $stmt->execute([$data['id']]);
        } else {
            $stmt = $pdo->prepare("DELETE FROM events WHERE id = ? AND user_id = ?");
            $stmt->execute([$data['id'], $_SESSION['user_id']]);
        }
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        error_log("Error deleting event: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error.']);
    }
}
