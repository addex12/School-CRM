<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/config.php';
$pdo = db();
require_once __DIR__ . '/../includes/school_helpers.php';
$pageTitle = "My Results";
$roleId = schoolRoleId();
$studentIds = schoolStudentIdsForUser($pdo, (int)$_SESSION['user_id'], $roleId);
$profiles = schoolStudentProfiles($pdo, $studentIds);
$resultsByStudent = [];
$results = [];
if ($profiles) {
    $ids = array_map(function ($p) { return (int)$p['id']; }, $profiles);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT er.*, e.exam_name, e.exam_type, e.exam_date, e.term, e.academic_year, e.max_marks,
            sub.subject_name, s.id AS student_id, u.username AS student_name
        FROM exam_results er
        JOIN exams e ON e.id = er.exam_id
        JOIN students s ON s.id = er.student_id
        JOIN users u ON u.id = s.user_id
        LEFT JOIN subjects sub ON sub.id = e.subject_id
        WHERE er.student_id IN ($ph)
        ORDER BY COALESCE(e.exam_date, '1900-01-01') DESC, e.id DESC");
    $stmt->execute($ids);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($results as $r) $resultsByStudent[(int)$r['student_id']][] = $r;
}
?>
<?php include_once __DIR__ . '/includes/header.php'; ?>
<main class="school-main" style="margin:0 auto">
<div class="school-page-head">
    <div><h1><i class="fas fa-award"></i> Results</h1><p>Published exam results for you and your linked children.</p></div>
</div>
<?php if (!$profiles): ?>
    <section class="school-card"><div class="school-empty">No student profile is linked to your account yet. Please contact the school administrator.</div></section>
<?php else: ?>
    <?php foreach ($profiles as $p): $sid = (int)$p['id']; $rs = $resultsByStudent[$sid] ?? []; $sum = 0; $count = 0; ?>
        <?php foreach ($rs as $r) { $max = (float)$r['max_marks'] ?: 1; $sum += ((float)$r['marks_obtained'] / $max) * 100; $count++; } ?>
        <div class="school-grid" style="margin-bottom:.8rem">
            <div class="school-stat"><div class="label">Student</div><div class="value" style="font-size:1.1rem"><?= htmlspecialchars((string)($p['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div><div class="hint"><?= htmlspecialchars(trim(($p['class_name'] ?? '') . ' ' . ($p['section_name'] ?? '')), ENT_QUOTES, 'UTF-8') ?></div></div>
            <div class="school-stat"><div class="label">Results published</div><div class="value"><?= count($rs) ?></div></div>
            <div class="school-stat"><div class="label">Average</div><div class="value"><?= $count ? round($sum / $count, 1) . '%' : '—' ?></div><div class="hint"><?= $count ? schoolEsc(schoolGrade($sum / $count)) . ' grade' : 'No results yet' ?></div></div>
        </div>
    <?php endforeach; ?>
    <section class="school-card">
        <h2>Published Results</h2>
        <div class="school-table-wrap">
            <table class="school-table">
                <thead><tr><th>Student</th><th>Exam</th><th>Subject</th><th>Type</th><th>Term</th><th>Date</th><th>Score</th><th>Grade</th><th>Remarks</th></tr></thead>
                <tbody>
                <?php if (!$results): ?><tr><td colspan="9" class="school-empty">No results have been published yet.</td></tr><?php endif; ?>
                <?php foreach ($results as $r): ?>
                    <tr>
                        <td><strong><?= schoolEsc($r['student_name']) ?></strong></td>
                        <td><?= schoolEsc($r['exam_name']) ?><div class="school-muted"><?= schoolEsc($r['academic_year']) ?></div></td>
                        <td><?= schoolEsc($r['subject_name'] ?? '-') ?></td>
                        <td><?= schoolEsc($r['exam_type']) ?></td>
                        <td><?= schoolEsc($r['term']) ?></td>
                        <td><?= schoolEsc($r['exam_date'] ?? '-') ?></td>
                        <td><strong><?= schoolEsc(rtrim(rtrim(schoolMoney($r['marks_obtained']), '0'), '.')) ?> / <?= schoolEsc(rtrim(rtrim(schoolMoney($r['max_marks']), '0'), '.')) ?></strong></td>
                        <td><span class="school-badge <?= $r['grade'] === 'F' ? 'red' : 'green' ?>"><?= schoolEsc($r['grade'] ?? '-') ?></span></td>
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
