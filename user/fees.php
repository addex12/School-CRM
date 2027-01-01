<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/config.php';
$pdo = db();
require_once __DIR__ . '/../includes/school_helpers.php';
$pageTitle = "My Fees";
$roleId = schoolRoleId();
$year = schoolCurrentAcademicYear($pdo);
$studentIds = schoolStudentIdsForUser($pdo, (int)$_SESSION['user_id'], $roleId);
$profiles = schoolStudentProfiles($pdo, $studentIds);
$summary = [];
$feeStructures = [];
$payments = [];
if ($profiles) {
    $ids = array_map(function ($p) { return (int)$p['id']; }, $profiles);
    foreach ($ids as $sid) $summary[$sid] = schoolFeeSummary($pdo, $sid, $year);
    $stmt = $pdo->prepare("SELECT f.*, c.class_name FROM fee_structures f LEFT JOIN classes c ON c.id = f.class_id WHERE f.academic_year = ? ORDER BY c.class_name, f.fee_name");
    $stmt->execute([$year]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $feeStructures[(int)$row['class_id']][] = $row;
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT p.*, f.fee_name, u.username AS student_name FROM fee_payments p
        JOIN students s ON s.id = p.student_id JOIN users u ON u.id = s.user_id
        LEFT JOIN fee_structures f ON f.id = p.fee_structure_id
        WHERE p.student_id IN ($ph) AND p.academic_year = ? ORDER BY p.payment_date DESC, p.id DESC");
    $stmt->execute(array_merge($ids, [$year]));
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $payments[(int)$row['student_id']][] = $row;
}
$methods = schoolPaymentMethods();
?>
<?php include_once __DIR__ . '/includes/header.php'; ?>
<main class="school-main" style="margin:0 auto">
<div class="school-page-head"><div><h1><i class="fas fa-money-bill-wave"></i> Fees</h1><p>Fee status for <?= schoolEsc($year) ?>. Payments are recorded by the school administration.</p></div></div>
<?php if (!$profiles): ?>
    <section class="school-card"><div class="school-empty">No student profile is linked to your account yet. Please contact the school administrator.</div></section>
<?php else: ?>
    <?php foreach ($profiles as $p): $sid = (int)$p['id']; $s = $summary[$sid]; $classFees = $feeStructures[(int)$p['class_id']] ?? []; $studentPayments = $payments[$sid] ?? []; ?>
        <div class="school-grid" style="margin-bottom:.8rem">
            <div class="school-stat"><div class="label">Student</div><div class="value" style="font-size:1.1rem"><?= htmlspecialchars((string)($p['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div><div class="hint"><?= htmlspecialchars(trim(($p['class_name'] ?? '') . ' ' . ($p['section_name'] ?? '')), ENT_QUOTES, 'UTF-8') ?></div></div>
            <div class="school-stat"><div class="label">Total fees</div><div class="value"><?= schoolMoney($s['total']) ?></div></div>
            <div class="school-stat"><div class="label">Paid</div><div class="value" style="color:#16a34a"><?= schoolMoney($s['paid']) ?></div></div>
            <div class="school-stat"><div class="label">Balance</div><div class="value" style="color:<?= $s['balance'] > 0 ? '#dc2626' : '#16a34a' ?>"><?= schoolMoney($s['balance']) ?></div><div class="hint"><?= schoolEsc($year) ?></div></div>
        </div>
        <?php $pct = $s['total'] > 0 ? min(100, round($s['paid'] / $s['total'] * 100)) : 100; ?>
        <section class="school-card">
            <h2>Fee Structure — <?= htmlspecialchars((string)($p['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h2>
            <?php if (!$classFees): ?><div class="school-empty">No fees have been set for this class yet.</div><?php endif; ?>
            <?php if ($classFees): ?>
            <div class="school-table-wrap">
                <table class="school-table">
                    <thead><tr><th>Fee</th><th>Term</th><th>Due date</th><th>Amount</th><th>Description</th></tr></thead>
                    <tbody>
                    <?php foreach ($classFees as $f): ?>
                        <tr><td><strong><?= schoolEsc($f['fee_name']) ?></strong></td><td><?= schoolEsc($f['term'] ?? '-') ?></td><td><?= schoolEsc($f['due_date'] ?? '-') ?></td><td><?= schoolMoney($f['amount']) ?></td><td><?= schoolEsc($f['description'] ?? '') ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
            <div class="school-progress <?= $s['balance'] > 0 ? 'warn' : '' ?>" style="margin-top:.7rem"><span style="width:<?= $pct ?>%"></span></div>
            <div class="school-muted" style="margin-top:.3rem"><?= $pct ?>% of fees paid.</div>
        </section>
        <section class="school-card">
            <h2>Payment History — <?= htmlspecialchars((string)($p['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h2>
            <div class="school-table-wrap">
                <table class="school-table">
                    <thead><tr><th>Receipt</th><th>Date</th><th>Fee</th><th>Amount</th><th>Method</th></tr></thead>
                    <tbody>
                    <?php if (!$studentPayments): ?><tr><td colspan="5" class="school-empty">No payments recorded yet.</td></tr><?php endif; ?>
                    <?php foreach ($studentPayments as $pay): ?>
                        <tr>
                            <td><span class="school-badge purple"><?= schoolEsc($pay['receipt_no'] ?? '-') ?></span></td>
                            <td><?= schoolEsc($pay['payment_date']) ?></td>
                            <td><?= schoolEsc($pay['fee_name'] ?? 'General') ?></td>
                            <td><strong><?= schoolMoney($pay['amount_paid']) ?></strong></td>
                            <td><?= schoolEsc($methods[$pay['method']] ?? $pay['method']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
</main>
<?php include_once __DIR__ . '/includes/footer.php'; ?>
