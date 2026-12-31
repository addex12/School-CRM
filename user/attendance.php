<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/config.php';
$pdo = db();
require_once __DIR__ . '/../includes/school_helpers.php';
$pageTitle = "My Attendance";
$roleId = schoolRoleId();
$studentIds = schoolStudentIdsForUser($pdo, (int)$_SESSION['user_id'], $roleId);
$profiles = schoolStudentProfiles($pdo, $studentIds);
$records = [];
$summary = [];
if ($profiles) {
    $ids = array_map(function ($p) { return (int)$p['id']; }, $profiles);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT a.*, u.username AS student_name, c.class_name, sec.section_name
        FROM attendance a JOIN students s ON s.id = a.student_id JOIN users u ON u.id = s.user_id
        LEFT JOIN classes c ON c.id = a.class_id LEFT JOIN sections sec ON sec.id = a.section_id
        WHERE a.student_id IN ($ph) ORDER BY a.attendance_date DESC, a.id DESC LIMIT 300");
    $stmt->execute($ids);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = $pdo->prepare("SELECT student_id, status, COUNT(*) AS count FROM attendance WHERE student_id IN ($ph) GROUP BY student_id, status");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $summary[(int)$row['student_id']][$row['status']] = (int)$row['count'];
}
$labels = schoolAttendanceStatuses();
?>
<?php include_once __DIR__ . '/includes/header.php'; ?>
<main class="school-main" style="margin:0 auto">
<div class="school-page-head"><div><h1><i class="fas fa-calendar-check"></i> Attendance</h1><p>Attendance history for you and your linked children.</p></div></div>
<?php if (!$profiles): ?>
    <section class="school-card"><div class="school-empty">No student profile is linked to your account yet. Please contact the school administrator.</div></section>
<?php else: ?>
    <div class="school-grid" style="margin-bottom:1rem">
    <?php foreach ($profiles as $p): $sid = (int)$p['id']; $s = $summary[$sid] ?? []; $tot = array_sum($s); $present = ($s['present'] ?? 0) + ($s['late'] ?? 0) + ($s['excused'] ?? 0); $rate = $tot ? round($present / $tot * 100, 1) : 0; ?>
        <div class="school-stat"><div class="label"><?= htmlspecialchars((string)($p['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars(trim(($p['class_name'] ?? '') . ' ' . ($p['section_name'] ?? '')), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="value"><?= $rate ?>%</div>
            <div class="hint"><?= $tot ?> record(s): <?= (int)($s['present'] ?? 0) ?> present, <?= (int)($s['absent'] ?? 0) ?> absent, <?= (int)($s['late'] ?? 0) ?> late, <?= (int)($s['excused'] ?? 0) ?> excused</div>
        </div>
    <?php endforeach; ?>
    </div>
    <section class="school-card">
        <h2>Attendance Records</h2>
        <div class="school-table-wrap">
            <table class="school-table">
                <thead><tr><th>Student</th><th>Date</th><th>Class</th><th>Status</th><th>Remarks</th></tr></thead>
                <tbody>
                <?php if (!$records): ?><tr><td colspan="5" class="school-empty">No attendance records yet.</td></tr><?php endif; ?>
                <?php foreach ($records as $r): ?>
                    <tr>
                        <td><strong><?= schoolEsc($r['student_name']) ?></strong></td>
                        <td><?= schoolEsc($r['attendance_date']) ?></td>
                        <td><?= schoolEsc(trim(($r['class_name'] ?? '') . ' ' . ($r['section_name'] ?? ''))) ?></td>
                        <td><span class="school-badge <?= $r['status'] === 'absent' ? 'red' : ($r['status'] === 'late' ? 'amber' : 'green') ?>"><?= schoolEsc($labels[$r['status']] ?? $r['status']) ?></span></td>
                        <td><?= schoolEsc($r['remarks'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
</main>
<?php include_once __DIR__ . '/includes/footer.php'; ?>
