<?php
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$pageTitle = "Add Support Ticket";
$users = $pdo->query("SELECT u.id, u.username, u.email, r.role_name FROM users u LEFT JOIN roles r ON r.id = u.role_id ORDER BY u.username")->fetchAll(PDO::FETCH_ASSOC);
$priorities = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'urgent' => 'Urgent'];
$statuses = ['open' => 'Open', 'in_progress' => 'In Progress', 'on_hold' => 'On Hold', 'resolved' => 'Resolved'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $userId = (int)($_POST['user_id'] ?? 0);
        $subject = trim($_POST['subject'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $priority = $_POST['priority'] ?? 'medium';
        $status = $_POST['status'] ?? 'open';
        if (!$userId || $subject === '' || $message === '') throw new Exception('Choose a user and enter a subject and message.');
        if (!isset($priorities[$priority])) $priority = 'medium';
        if (!isset($statuses[$status])) $status = 'open';
        $ticketNumber = 'TKT-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $stmt = $pdo->prepare("INSERT INTO support_tickets (user_id, ticket_number, subject, message, priority, status, attachment, created_at) VALUES (?, ?, ?, ?, ?, ?, NULL, NOW())");
        $stmt->execute([$userId, $ticketNumber, $subject, $message, $priority, $status]);
        schoolNotify($pdo, $userId, "A support ticket was created for you: $subject ($ticketNumber).", 'New support ticket', '../user/contact.php', 'info');
        schoolFlash($pdo, 'Ticket created', "Admin created ticket $ticketNumber for user #$userId", "Ticket $ticketNumber created.");
        header('Location: support_tickets.php');
        exit;
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= schoolEsc($pageTitle) ?> - Admin Panel</title>
<link rel="stylesheet" href="../assets/css/academic.css">
</head>
<body>
<?php include __DIR__ . '/includes/admin_sidebar.php'; ?>
<main class="adugna-admin-main school-main">
<?php include __DIR__ . '/includes/alerts.php'; ?>
<div class="school-page-head"><div><h1><i class="fas fa-plus"></i> Add Support Ticket</h1><p>Create a ticket on behalf of a student, parent, teacher or staff member.</p></div><a class="school-btn secondary" href="support_tickets.php">Back to Tickets</a></div>
<section class="school-card">
<form class="school-form" method="post">
    <div class="field"><label>User</label><select name="user_id" required>
        <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= schoolEsc($u['username'] . ' (' . ($u['role_name'] ?? 'user') . ')') ?></option><?php endforeach; ?>
    </select></div>
    <div class="field"><label>Priority</label><select name="priority"><?php foreach ($priorities as $k => $v): ?><option value="<?= schoolEsc($k) ?>"<?= $k === 'medium' ? ' selected' : '' ?>><?= schoolEsc($v) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Status</label><select name="status"><?php foreach ($statuses as $k => $v): ?><option value="<?= schoolEsc($k) ?>"><?= schoolEsc($v) ?></option><?php endforeach; ?></select></div>
    <div class="field full"><label>Subject</label><input name="subject" required placeholder="Short summary"></div>
    <div class="field full"><label>Message</label><textarea name="message" required placeholder="Describe the issue"></textarea></div>
    <div class="field"><button class="school-btn" type="submit"><i class="fas fa-save"></i> Create Ticket</button></div>
</form>
</section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body></html>
