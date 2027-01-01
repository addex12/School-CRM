<?php
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$pageTitle = "Edit Student";
$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT s.*, u.username, u.email FROM students s JOIN users u ON u.id = s.user_id WHERE s.id = ?");
$stmt->execute([$id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$student) { $_SESSION['error'] = 'Student not found.'; header('Location: students.php'); exit; }
$classes = schoolClasses($pdo);
$sections = $pdo->query("SELECT s.id, s.class_id, CONCAT(c.class_name, ' — ', s.section_name) AS label FROM sections s JOIN classes c ON c.id = s.class_id ORDER BY c.class_name, s.section_name")->fetchAll(PDO::FETCH_ASSOC);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $classId = (int)($_POST['class_id'] ?? 0);
        $sectionId = (int)($_POST['section_id'] ?? 0);
        if ($sectionId) {
            $chk = $pdo->prepare("SELECT class_id FROM sections WHERE id = ?");
            $chk->execute([$sectionId]);
            if ((int)$chk->fetchColumn() !== $classId) throw new Exception('The selected section does not belong to that class.');
        }
        $stmt = $pdo->prepare("UPDATE students SET class_id = ?, section_id = ?, enrollment_no = ?, date_of_birth = ?, gender = ?, address = ?, status = ? WHERE id = ?");
        $stmt->execute([
            $classId ?: null,
            $sectionId ?: null,
            trim($_POST['enrollment_no'] ?? ''),
            trim($_POST['date_of_birth'] ?? '') ?: null,
            trim($_POST['gender'] ?? ''),
            trim($_POST['address'] ?? ''),
            trim($_POST['status'] ?? 'active'),
            $id,
        ]);
        schoolFlash($pdo, 'Student updated', "Updated student #$id", 'Student profile updated.');
        header('Location: edit_student.php?id=' . $id);
        exit;
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
    }
}
$parents = $pdo->prepare("SELECT sp.id, sp.relationship, u.username, u.email FROM student_parents sp JOIN parents p ON p.id = sp.parent_id JOIN users u ON u.id = p.user_id WHERE sp.student_id = ?");
$parents->execute([$id]);
$parents = $parents->fetchAll(PDO::FETCH_ASSOC);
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
    <div><h1><i class="fas fa-user-edit"></i> Edit Student</h1><p><?= schoolEsc($student['username']) ?> · <?= schoolEsc($student['email']) ?></p></div>
    <div class="school-actions">
        <a class="school-btn secondary" href="students.php"><i class="fas fa-arrow-left"></i> Students</a>
        <a class="school-btn secondary" href="edit_user.php?id=<?= (int)$student['user_id'] ?>"><i class="fas fa-key"></i> Login Details</a>
    </div>
</div>
<section class="school-card">
    <form class="school-form" method="post">
        <div class="field"><label>Class</label><select name="class_id"><?= schoolOptions($classes, 'id', 'class_name', $student['class_id'], 'No class') ?></select></div>
        <div class="field"><label>Section</label><select name="section_id"><?= schoolOptions($sections, 'id', 'label', $student['section_id'], 'No section') ?></select></div>
        <div class="field"><label>Enrollment number</label><input name="enrollment_no" value="<?= schoolEsc($student['enrollment_no']) ?>"></div>
        <div class="field"><label>Date of birth</label><input type="date" name="date_of_birth" value="<?= schoolEsc($student['date_of_birth']) ?>"></div>
        <div class="field"><label>Gender</label><select name="gender"><option value="">Not set</option><option<?= $student['gender'] === 'male' ? ' selected' : '' ?>>male</option><option<?= $student['gender'] === 'female' ? ' selected' : '' ?>>female</option><option<?= $student['gender'] === 'other' ? ' selected' : '' ?>>other</option></select></div>
        <div class="field"><label>Status</label><select name="status"><option<?= $student['status'] === 'active' ? ' selected' : '' ?>>active</option><option<?= $student['status'] === 'inactive' ? ' selected' : '' ?>>inactive</option><option<?= $student['status'] === 'graduated' ? ' selected' : '' ?>>graduated</option><option<?= $student['status'] === 'transferred' ? ' selected' : '' ?>>transferred</option></select></div>
        <div class="field full"><label>Address</label><input name="address" value="<?= schoolEsc($student['address']) ?>"></div>
        <div class="field"><button class="school-btn" type="submit"><i class="fas fa-save"></i> Save Student</button></div>
    </form>
</section>
<section class="school-card">
    <h2>Linked Parents</h2>
    <?php if (!$parents): ?><div class="school-empty">No parents linked. Manage links on the <a href="parents.php">Parents</a> page.</div><?php endif; ?>
    <?php if ($parents): ?>
    <div class="school-table-wrap"><table class="school-table"><thead><tr><th>Parent</th><th>Email</th><th>Relationship</th></tr></thead><tbody>
    <?php foreach ($parents as $p): ?><tr><td><?= schoolEsc($p['username']) ?></td><td><?= schoolEsc($p['email']) ?></td><td><?= schoolEsc($p['relationship']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body></html>
