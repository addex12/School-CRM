<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/config.php';

$pdo = db();
$ticket_id = $_GET['id'] ?? null;
if (!$ticket_id || !is_numeric($ticket_id)) {
    header('Location: contact.php?error=Ticket ID is required.');
    exit;
}
$stmt = $pdo->prepare('SELECT user_id FROM support_tickets WHERE id = :id');
$stmt->execute([':id' => $ticket_id]);
$owner = $stmt->fetchColumn();
if (!$owner || ((int)$owner !== (int)$_SESSION['user_id'] && (int)($_SESSION['role_id'] ?? 0) !== 1)) {
    header('Location: contact.php?error=Ticket not found or access denied.');
    exit;
}
$pdo->prepare('DELETE FROM support_tickets WHERE id = :id')->execute([':id' => $ticket_id]);
header('Location: contact.php?success=Ticket deleted successfully.');
exit;
