<?php
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$pageTitle = "Subjects & Assignments";
$academicYear = schoolCurrentAcademicYear($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'add_subject' || $action === 'update_subject') {
            $name = trim($_POST['subject_name'] ?? '');
            $code = strtoupper(trim($_POST['subject_code'] ?? ''));
            $description = trim($_POST['description'] ?? '');
            if ($name === '') throw new Exception('Subject name is required.');
            if ($action === 'add_subject') {
                $stmt = $pdo->prepare("INSERT INTO subjects (subject_name, subject_code, description) VALUES (?, ?, ?)");
                $stmt->execute([$name, $code !== '' ? $code : null, $description]);
                schoolFlash($pdo, 'Subject added', "Added subject: $name", 'Subject created successfully.');
            } else {
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare("UPDATE subjects SET subject_name = ?, subject_code = ?, description = ? WHERE id = ?");
                $stmt->execute([$name, $code !== '' ? $code : null, $description, $id]);
                schoolFlash($pdo, 'Subject updated', "Updated subject #$id: $name", 'Subject updated successfully.');
            }
        } elseif ($action === 'delete_subject') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_subjects WHERE subject_id = ?");
            $stmt->execute([$id]);
            if ($stmt->fetchColumn() > 0) throw new Exception('Remove this subject from classes before deleting it.');
            $pdo->prepare("DELETE FROM subjects WHERE id = ?")->execute([$id]);
            schoolFlash($pdo, 'Subject deleted', "Deleted subject #$id", 'Subject deleted.');
        } elseif ($action === 'assign_subject') {
            $classId = (int)($_POST['class_id'] ?? 0);
            $subjectId = (int)($_POST['subject_id'] ?? 0);
            $teacherId = (int)($_POST['teacher_id'] ?? 0);
            $year = trim($_POST['academic_year'] ?? '') ?: $academicYear;
            if (!$classId || !$subjectId) throw new Exception('Choose a class and a subject.');
            $stmt = $pdo->prepare("INSERT INTO class_subjects (class_id, subject_id, teacher_id, academic_year) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id)");
            $stmt->execute([$classId, $subjectId, $teacherId ?: null, $year]);
            schoolFlash($pdo, 'Subject assigned', "Assigned subject $subjectId to class $classId", 'Subject assigned to class.');
        } elseif ($action === 'delete_assignment') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM class_subjects WHERE id = ?")->execute([$id]);
            schoolFlash($pdo, 'Assignment removed', "Removed class subject assignment #$id", 'Assignment removed.');
        }
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
    }
    header('Location: subjects.php');
    exit;
}

$subjects = $pdo->query("SELECT s.*, (SELECT COUNT(*) FROM class_subjects cs WHERE cs.subject_id = s.id) AS class_count FROM subjects s ORDER BY s.subject_name")->fetchAll(PDO::FETCH_ASSOC);
$classes = schoolClasses($pdo);
$teachers = schoolTeachers($pdo);
$assignments = $pdo->query("SELECT cs.*, c.class_name, s.subject_name, s.subject_code, u.username AS teacher_name
    FROM class_subjects cs
    JOIN classes c ON c.id = cs.class_id
    JOIN subjects s ON s.id = cs.subject_id
    LEFT JOIN teachers t ON t.id = cs.teacher_id
    LEFT JOIN users u ON u.id = t.user_id
    ORDER BY c.class_name, s.subject_name")->fetchAll(PDO::FETCH_ASSOC);
$edit = null;
if (isset($_GET['edit_subject'])) {
    $stmt = $pdo->prepare("SELECT * FROM subjects WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_subject']]);
    $edit = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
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
    <div><h1><i class="fas fa-book"></i> Subjects &amp; Assignments</h1><p>Maintain subjects and link them to classes and teachers.</p></div>
    <a class="school-btn secondary" href="classes.php"><i class="fas fa-arrow-left"></i> Classes</a>
</div>

<section class="school-card">
    <h2><?= $edit ? 'Edit Subject' : 'Add Subject' ?></h2>
    <form class="school-form" method="post">
        <input type="hidden" name="action" value="<?= $edit ? 'update_subject' : 'add_subject' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
        <div class="field"><label>Subject name</label><input name="subject_name" required value="<?= schoolEsc($edit['subject_name'] ?? '') ?>"></div>
        <div class="field"><label>Code</label><input name="subject_code" maxlength="30" placeholder="e.g. MATH" value="<?= schoolEsc($edit['subject_code'] ?? '') ?>"></div>
        <div class="field"><label>Description</label><input name="description" value="<?= schoolEsc($edit['description'] ?? '') ?>"></div>
        <div class="field"><button class="school-btn" type="submit"><i class="fas fa-save"></i> <?= $edit ? 'Update' : 'Add Subject' ?></button></div>
    </form>
    <div class="school-table-wrap" style="margin-top:1rem">
        <table class="school-table">
            <thead><tr><th>Subject</th><th>Code</th><th>Classes</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$subjects): ?><tr><td colspan="4" class="school-empty">No subjects yet.</td></tr><?php endif; ?>
            <?php foreach ($subjects as $s): ?>
                <tr>
                    <td><strong><?= schoolEsc($s['subject_name']) ?></strong><div class="school-muted"><?= schoolEsc($s['description']) ?></div></td>
                    <td><?= schoolEsc($s['subject_code'] ?? '-') ?></td>
                    <td><?= (int)$s['class_count'] ?></td>
                    <td><div class="school-actions">
                        <a class="school-btn secondary small" href="subjects.php?edit_subject=<?= (int)$s['id'] ?>">Edit</a>
                        <form class="school-inline" method="post" onsubmit="return confirm('Delete this subject?');">
                            <input type="hidden" name="action" value="delete_subject"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                            <button class="school-btn danger small" type="submit">Delete</button>
                        </form>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="school-card">
    <h2><i class="fas fa-link"></i> Assign Subject to Class</h2>
    <form class="school-form" method="post">
        <input type="hidden" name="action" value="assign_subject">
        <div class="field"><label>Class</label><select name="class_id" required><?= schoolOptions($classes, 'id', 'class_name', null, 'Select class') ?></select></div>
        <div class="field"><label>Subject</label><select name="subject_id" required><?= schoolOptions($subjects, 'id', 'subject_name', null, 'Select subject') ?></select></div>
        <div class="field"><label>Teacher (optional)</label><select name="teacher_id"><?= schoolOptions($teachers, 'id', 'username', null, 'Unassigned') ?></select></div>
        <div class="field"><label>Academic year</label><input name="academic_year" value="<?= schoolEsc($academicYear) ?>"></div>
        <div class="field"><button class="school-btn success" type="submit"><i class="fas fa-plus"></i> Assign</button></div>
    </form>
</section>

<section class="school-card">
    <h2>Class Subjects</h2>
    <div class="school-table-wrap">
        <table class="school-table">
            <thead><tr><th>Class</th><th>Subject</th><th>Teacher</th><th>Academic year</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$assignments): ?><tr><td colspan="5" class="school-empty">No class subjects assigned yet.</td></tr><?php endif; ?>
            <?php foreach ($assignments as $a): ?>
                <tr>
                    <td><?= schoolEsc($a['class_name']) ?></td>
                    <td><strong><?= schoolEsc($a['subject_name']) ?></strong><?= $a['subject_code'] ? ' <span class="school-badge">' . schoolEsc($a['subject_code']) . '</span>' : '' ?></td>
                    <td><?= schoolEsc($a['teacher_name'] ?? 'Unassigned') ?></td>
                    <td><?= schoolEsc($a['academic_year']) ?></td>
                    <td><form class="school-inline" method="post" onsubmit="return confirm('Remove this assignment?');">
                        <input type="hidden" name="action" value="delete_assignment"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                        <button class="school-btn danger small" type="submit">Remove</button>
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
