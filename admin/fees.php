<?php
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$pageTitle = "Fees & Payments";
$academicYear = schoolCurrentAcademicYear($pdo);
$year = trim($_GET['year'] ?? $academicYear);
if ($year === '') $year = $academicYear;
$classes = schoolClasses($pdo);
$students = schoolStudents($pdo);
$studentMap = [];
foreach ($students as $s) $studentMap[(int)$s['student_id']] = $s;
$years = $pdo->query("SELECT name FROM academic_years ORDER BY name DESC")->fetchAll(PDO::FETCH_ASSOC);
$methods = schoolPaymentMethods();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = $_POST['action'] ?? '';
        $postYear = trim($_POST['year'] ?? $year) ?: $academicYear;
        if ($action === 'add_fee') {
            $classId = (int)($_POST['class_id'] ?? 0);
            $feeName = trim($_POST['fee_name'] ?? '');
            $amount = (float)($_POST['amount'] ?? 0);
            $term = trim($_POST['term'] ?? '');
            $dueDate = trim($_POST['due_date'] ?? '');
            $description = trim($_POST['description'] ?? '');
            if (!$classId || $feeName === '' || $amount <= 0) throw new Exception('Class, fee name and a positive amount are required.');
            $stmt = $pdo->prepare("INSERT INTO fee_structures (class_id, fee_name, amount, academic_year, term, due_date, description) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$classId, $feeName, $amount, $postYear, $term, $dueDate ?: null, $description]);
            schoolFlash($pdo, 'Fee structure added', "Added fee $feeName for class #$classId", 'Fee structure created.');
        } elseif ($action === 'delete_fee') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM fee_payments WHERE fee_structure_id = ?");
            $stmt->execute([$id]);
            if ($stmt->fetchColumn() > 0) throw new Exception('Payments exist for this fee structure; remove them first (or keep the record).');
            $pdo->prepare("DELETE FROM fee_structures WHERE id = ?")->execute([$id]);
            schoolFlash($pdo, 'Fee structure deleted', "Deleted fee structure #$id", 'Fee structure deleted.');
        } elseif ($action === 'record_payment') {
            $studentId = (int)($_POST['student_id'] ?? 0);
            $feeId = (int)($_POST['fee_structure_id'] ?? 0);
            $amount = (float)($_POST['amount_paid'] ?? 0);
            $paymentDate = trim($_POST['payment_date'] ?? date('Y-m-d'));
            $method = trim($_POST['method'] ?? 'cash');
            $reference = trim($_POST['reference'] ?? '');
            $notes = trim($_POST['notes'] ?? '');
            if (!$studentId || $amount <= 0) throw new Exception('Choose a student and enter a positive amount.');
            if (!isset($studentMap[$studentId])) throw new Exception('Student not found.');
            $receipt = 'RCPT-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $stmt = $pdo->prepare("INSERT INTO fee_payments (student_id, fee_structure_id, amount_paid, payment_date, academic_year, method, reference, receipt_no, notes, recorded_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$studentId, $feeId ?: null, $amount, $paymentDate, $postYear, $method, $reference, $receipt, $notes, $_SESSION['user_id'] ?? null]);
            schoolNotify($pdo, (int)$studentMap[$studentId]['user_id'], "Payment of " . schoolMoney($amount) . " received. Receipt: $receipt.", 'Fee payment received', '../user/fees.php', 'success');
            schoolFlash($pdo, 'Payment recorded', "Recorded payment $receipt for student #$studentId", "Payment recorded successfully. Receipt: $receipt");
        } elseif ($action === 'delete_payment') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT receipt_no FROM fee_payments WHERE id = ?");
            $stmt->execute([$id]);
            $receipt = $stmt->fetchColumn();
            $pdo->prepare("DELETE FROM fee_payments WHERE id = ?")->execute([$id]);
            schoolFlash($pdo, 'Payment deleted', "Deleted payment $receipt", 'Payment record deleted.');
        }
        header('Location: fees.php?year=' . urlencode($postYear));
        exit;
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
        header('Location: fees.php?year=' . urlencode($year));
        exit;
    }
}

$fees = $pdo->prepare("SELECT f.*, c.class_name FROM fee_structures f LEFT JOIN classes c ON c.id = f.class_id WHERE f.academic_year = ? ORDER BY c.class_name, f.fee_name");
$fees->execute([$year]);
$fees = $fees->fetchAll(PDO::FETCH_ASSOC);
$feeOptions = [];
foreach ($fees as $f) $feeOptions[] = ['id' => $f['id'], 'label' => ($f['class_name'] ?? 'Class') . ' — ' . $f['fee_name'] . ' (' . schoolMoney($f['amount']) . ')'];

$paymentsStmt = $pdo->prepare("SELECT p.*, u.username AS student_name, c.class_name, f.fee_name FROM fee_payments p
    JOIN students s ON s.id = p.student_id JOIN users u ON u.id = s.user_id
    LEFT JOIN classes c ON c.id = s.class_id LEFT JOIN fee_structures f ON f.id = p.fee_structure_id
    WHERE p.academic_year = ? ORDER BY p.payment_date DESC, p.id DESC");
$paymentsStmt->execute([$year]);
$payments = $paymentsStmt->fetchAll(PDO::FETCH_ASSOC);

$totalExpected = 0.0; $totalPaid = 0.0; $totalBalance = 0.0; $balances = [];
foreach ($students as $s) {
    $summary = schoolFeeSummary($pdo, (int)$s['student_id'], $year);
    $balances[] = array_merge($s, $summary);
    $totalExpected += $summary['total'];
    $totalPaid += $summary['paid'];
    $totalBalance += $summary['balance'];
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
<div class="school-page-head">
    <div><h1><i class="fas fa-money-bill-wave"></i> Fees &amp; Payments</h1><p>Define fees per class, record payments, and see outstanding balances.</p></div>
    <form method="get" class="school-actions">
        <label class="school-muted" for="year">Academic year</label>
        <select id="year" name="year" onchange="this.form.submit()"><?= schoolOptions($years, 'name', 'name', $year) ?></select>
    </form>
</div>

<div class="school-grid" style="margin-bottom:1rem">
    <div class="school-stat"><div class="label">Expected fees</div><div class="value"><?= schoolMoney($totalExpected) ?></div><div class="hint"><?= schoolEsc($year) ?></div></div>
    <div class="school-stat"><div class="label">Collected</div><div class="value" style="color:#16a34a"><?= schoolMoney($totalPaid) ?></div><div class="hint"><?= count($payments) ?> payment(s)</div></div>
    <div class="school-stat"><div class="label">Outstanding</div><div class="value" style="color:<?= $totalBalance > 0 ? '#dc2626' : '#16a34a' ?>"><?= schoolMoney($totalBalance) ?></div><div class="hint"><?= schoolEsc($year) ?></div></div>
</div>

<div class="school-split">
    <section class="school-card">
        <h2><i class="fas fa-plus"></i> Add Fee Structure</h2>
        <form class="school-form" method="post">
            <input type="hidden" name="action" value="add_fee"><input type="hidden" name="year" value="<?= schoolEsc($year) ?>">
            <div class="field"><label>Class</label><select name="class_id" required><?= schoolOptions($classes, 'id', 'class_name', null, 'Select class') ?></select></div>
            <div class="field"><label>Fee name</label><input name="fee_name" required placeholder="e.g. Tuition"></div>
            <div class="field"><label>Amount</label><input type="number" step="0.01" min="0.01" name="amount" required></div>
            <div class="field"><label>Term</label><input name="term" placeholder="Term 1"></div>
            <div class="field"><label>Due date</label><input type="date" name="due_date"></div>
            <div class="field"><label>Description</label><input name="description"></div>
            <div class="field"><button class="school-btn success" type="submit"><i class="fas fa-save"></i> Add Fee</button></div>
        </form>
    </section>
    <section class="school-card">
        <h2><i class="fas fa-cash-register"></i> Record Payment</h2>
        <form class="school-form" method="post">
            <input type="hidden" name="action" value="record_payment"><input type="hidden" name="year" value="<?= schoolEsc($year) ?>">
            <div class="field"><label>Student</label><select name="student_id" required>
                <?php foreach ($students as $s): ?><option value="<?= (int)$s['student_id'] ?>"><?= schoolEsc($s['username'] . ' — ' . ($s['class_name'] ?? 'No class')) ?></option><?php endforeach; ?>
            </select></div>
            <div class="field"><label>Fee (optional)</label><select name="fee_structure_id"><?= schoolOptions($feeOptions, 'id', 'label', null, 'General payment') ?></select></div>
            <div class="field"><label>Amount paid</label><input type="number" step="0.01" min="0.01" name="amount_paid" required></div>
            <div class="field"><label>Payment date</label><input type="date" name="payment_date" value="<?= date('Y-m-d') ?>"></div>
            <div class="field"><label>Method</label><select name="method"><?php foreach ($methods as $k => $label): ?><option value="<?= schoolEsc($k) ?>"><?= schoolEsc($label) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label>Reference</label><input name="reference" placeholder="Bank ref / receipt"></div>
            <div class="field"><label>Notes</label><input name="notes"></div>
            <div class="field"><button class="school-btn" type="submit"><i class="fas fa-save"></i> Record Payment</button></div>
        </form>
    </section>
</div>

<section class="school-card">
    <h2>Fee Structures — <?= schoolEsc($year) ?></h2>
    <div class="school-table-wrap">
        <table class="school-table">
            <thead><tr><th>Class</th><th>Fee</th><th>Amount</th><th>Term</th><th>Due date</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$fees): ?><tr><td colspan="6" class="school-empty">No fee structures for this year.</td></tr><?php endif; ?>
            <?php foreach ($fees as $f): ?>
                <tr>
                    <td><?= schoolEsc($f['class_name'] ?? '-') ?></td>
                    <td><strong><?= schoolEsc($f['fee_name']) ?></strong><div class="school-muted"><?= schoolEsc($f['description']) ?></div></td>
                    <td><?= schoolMoney($f['amount']) ?></td>
                    <td><?= schoolEsc($f['term'] ?? '-') ?></td>
                    <td><?= schoolEsc($f['due_date'] ?? '-') ?></td>
                    <td><form class="school-inline" method="post" onsubmit="return confirm('Delete this fee structure?');">
                        <input type="hidden" name="action" value="delete_fee"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="year" value="<?= schoolEsc($year) ?>">
                        <button class="school-btn danger small" type="submit">Delete</button>
                    </form></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="school-card">
    <h2>Student Balances — <?= schoolEsc($year) ?></h2>
    <div class="school-table-wrap">
        <table class="school-table">
            <thead><tr><th>Student</th><th>Class</th><th>Total fees</th><th>Paid</th><th>Balance</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($balances as $b): ?>
                <tr>
                    <td><strong><?= schoolEsc($b['username']) ?></strong><div class="school-muted"><?= schoolEsc($b['email']) ?></div></td>
                    <td><?= schoolEsc(trim(($b['class_name'] ?? '') . ' ' . ($b['section_name'] ?? ''))) ?></td>
                    <td><?= schoolMoney($b['total']) ?></td>
                    <td><?= schoolMoney($b['paid']) ?></td>
                    <td style="color:<?= $b['balance'] > 0 ? '#dc2626' : '#16a34a' ?>"><strong><?= schoolMoney($b['balance']) ?></strong></td>
                    <td>
                        <?php if ($b['total'] <= 0 && $b['paid'] <= 0): ?><span class="school-badge">No fees</span>
                        <?php elseif ($b['balance'] <= 0): ?><span class="school-badge green">Paid</span>
                        <?php else: ?><span class="school-badge red">Outstanding</span><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="school-card">
    <h2>Payment Records</h2>
    <div class="school-table-wrap">
        <table class="school-table">
            <thead><tr><th>Receipt</th><th>Student</th><th>Fee</th><th>Amount</th><th>Date</th><th>Method</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$payments): ?><tr><td colspan="7" class="school-empty">No payments recorded for this year.</td></tr><?php endif; ?>
            <?php foreach ($payments as $p): ?>
                <tr>
                    <td><span class="school-badge purple"><?= schoolEsc($p['receipt_no'] ?? '-') ?></span></td>
                    <td><strong><?= schoolEsc($p['student_name']) ?></strong><div class="school-muted"><?= schoolEsc($p['class_name'] ?? '') ?></div></td>
                    <td><?= schoolEsc($p['fee_name'] ?? 'General') ?></td>
                    <td><strong><?= schoolMoney($p['amount_paid']) ?></strong></td>
                    <td><?= schoolEsc($p['payment_date']) ?></td>
                    <td><?= schoolEsc($methods[$p['method']] ?? $p['method']) ?></td>
                    <td><form class="school-inline" method="post" onsubmit="return confirm('Delete this payment record?');">
                        <input type="hidden" name="action" value="delete_payment"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="year" value="<?= schoolEsc($year) ?>">
                        <button class="school-btn danger small" type="submit">Delete</button>
                    </form></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body></html>
