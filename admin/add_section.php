<?php
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$pageTitle = "Sections";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'add_section' || $action === 'update_section') {
            $classId = (int)($_POST['class_id'] ?? 0);
            $sectionName = strtoupper(trim($_POST['section_name'] ?? ''));
            $capacity = max(0, (int)($_POST['capacity'] ?? 0));
            if (!$classId || $sectionName === '') throw new Exception('Choose a class and enter a section name.');
            if ($action === 'add_section') {
                $stmt = $pdo->prepare("INSERT INTO sections (class_id, section_name, capacity) VALUES (?, ?, ?)");
                $stmt->execute([$classId, $sectionName, $capacity]);
                schoolFlash($pdo, 'Section added', "Added section $sectionName", 'Section created successfully.');
            } else {
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare("UPDATE sections SET class_id = ?, section_name = ?, capacity = ? WHERE id = ?");
                $stmt->execute([$classId, $sectionName, $capacity, $id]);
                schoolFlash($pdo, 'Section updated', "Updated section #$id: $sectionName", 'Section updated successfully.');
            }
        } elseif ($action === 'delete_section') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE section_id = ?");
            $stmt->execute([$id]);
            if ($stmt->fetchColumn() > 0) throw new Exception('This section still has students. Move them first.');
            $stmt = $pdo->prepare("SELECT section_name FROM sections WHERE id = ?");
            $stmt->execute([$id]);
            $oldName = $stmt->fetchColumn();
            $pdo->prepare("DELETE FROM sections WHERE id = ?")->execute([$id]);
            schoolFlash($pdo, 'Section deleted', "Deleted section: $oldName", 'Section deleted.');
        }
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
    }
    header('Location: add_section.php');
    exit;
}

$classes = schoolClasses($pdo);
$sections = $pdo->query("SELECT s.*, c.class_name, (SELECT COUNT(*) FROM students st WHERE st.section_id = s.id) AS student_count FROM sections s LEFT JOIN classes c ON c.id = s.class_id ORDER BY c.class_name, s.section_name")->fetchAll(PDO::FETCH_ASSOC);
$edit = null;
if (isset($_GET['edit_section'])) {
    $stmt = $pdo->prepare("SELECT * FROM sections WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_section']]);
    $edit = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
$selectedClass = $edit['class_id'] ?? ($_GET['class_id'] ?? null);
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
    <div><h1><i class="fas fa-columns"></i> Sections</h1><p>Manage class sections and their capacity.</p></div>
    <a class="school-btn secondary" href="classes.php"><i class="fas fa-arrow-left"></i> Classes</a>
</div>
<section class="school-card">
    <h2><?= $edit ? 'Edit Section' : 'Add Section' ?></h2>
    <form class="school-form" method="post">
        <input type="hidden" name="action" value="<?= $edit ? 'update_section' : 'add_section' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
        <div class="field"><label>Class</label><select name="class_id" required><?= schoolOptions($classes, 'id', 'class_name', $selectedClass, 'Select class') ?></select></div>
        <div class="field"><label>Section name</label><input name="section_name" required maxlength="30" placeholder="A" value="<?= schoolEsc($edit['section_name'] ?? '') ?>"></div>
        <div class="field"><label>Capacity</label><input type="number" min="0" name="capacity" value="<?= (int)($edit['capacity'] ?? 0) ?>"></div>
        <div class="field"><button class="school-btn success" type="submit"><i class="fas fa-save"></i> <?= $edit ? 'Update' : 'Add Section' ?></button></div>
    </form>
</section>
<section class="school-card">
    <h2>All Sections</h2>
    <div class="school-table-wrap">
        <table class="school-table">
            <thead><tr><th>Class</th><th>Section</th><th>Capacity</th><th>Students</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$sections): ?><tr><td colspan="5" class="school-empty">No sections yet.</td></tr><?php endif; ?>
            <?php foreach ($sections as $s): ?>
                <tr>
                    <td><?= schoolEsc($s['class_name'] ?? '-') ?></td>
                    <td><strong><?= schoolEsc($s['section_name']) ?></strong></td>
                    <td><?= (int)$s['capacity'] ?></td>
                    <td><?= (int)$s['student_count'] ?></td>
                    <td><div class="school-actions">
                        <a class="school-btn secondary small" href="add_section.php?edit_section=<?= (int)$s['id'] ?>">Edit</a>
                        <form class="school-inline" method="post" onsubmit="return confirm('Delete this section?');">
                            <input type="hidden" name="action" value="delete_section"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                            <button class="school-btn danger small" type="submit">Delete</button>
                        </form>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body></html>
