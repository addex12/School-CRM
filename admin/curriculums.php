<?php
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$pageTitle = "Curriculums & Class Levels";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'add_curriculum' || $action === 'update_curriculum') {
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            if ($name === '') throw new Exception('Curriculum name is required.');
            if ($action === 'add_curriculum') {
                $stmt = $pdo->prepare("INSERT INTO curriculums (name, description) VALUES (?, ?)");
                $stmt->execute([$name, $description]);
                schoolFlash($pdo, 'Curriculum added', "Added curriculum: $name", 'Curriculum created successfully.');
            } else {
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare("UPDATE curriculums SET name = ?, description = ? WHERE id = ?");
                $stmt->execute([$name, $description, $id]);
                schoolFlash($pdo, 'Curriculum updated', "Updated curriculum #$id: $name", 'Curriculum updated successfully.');
            }
        } elseif ($action === 'delete_curriculum') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM classes WHERE curriculum_id = ?");
            $stmt->execute([$id]);
            if ($stmt->fetchColumn() > 0) throw new Exception('Move or delete classes under this curriculum first.');
            $stmt = $pdo->prepare("SELECT name FROM curriculums WHERE id = ?");
            $stmt->execute([$id]);
            $oldName = $stmt->fetchColumn();
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM class_levels WHERE curriculum_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM curriculums WHERE id = ?")->execute([$id]);
            $pdo->commit();
            schoolFlash($pdo, 'Curriculum deleted', "Deleted curriculum: $oldName", 'Curriculum deleted.');
        } elseif ($action === 'add_level' || $action === 'update_level') {
            $curriculumId = (int)($_POST['curriculum_id'] ?? 0);
            $levelName = trim($_POST['level_name'] ?? '');
            $levelOrder = (int)($_POST['level_order'] ?? 0);
            if (!$curriculumId || $levelName === '') throw new Exception('Choose a curriculum and enter a level name.');
            if ($action === 'add_level') {
                $stmt = $pdo->prepare("INSERT INTO class_levels (curriculum_id, level_name, level_order) VALUES (?, ?, ?)");
                $stmt->execute([$curriculumId, $levelName, $levelOrder]);
                schoolFlash($pdo, 'Class level added', "Added level $levelName", 'Class level created successfully.');
            } else {
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare("UPDATE class_levels SET curriculum_id = ?, level_name = ?, level_order = ? WHERE id = ?");
                $stmt->execute([$curriculumId, $levelName, $levelOrder, $id]);
                schoolFlash($pdo, 'Class level updated', "Updated level #$id: $levelName", 'Class level updated successfully.');
            }
        } elseif ($action === 'delete_level') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM classes WHERE class_level_id = ?");
            $stmt->execute([$id]);
            if ($stmt->fetchColumn() > 0) throw new Exception('Move or delete classes using this level first.');
            $stmt = $pdo->prepare("SELECT level_name FROM class_levels WHERE id = ?");
            $stmt->execute([$id]);
            $oldName = $stmt->fetchColumn();
            $pdo->prepare("DELETE FROM class_levels WHERE id = ?")->execute([$id]);
            schoolFlash($pdo, 'Class level deleted', "Deleted level: $oldName", 'Class level deleted.');
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['error'] = $e->getMessage();
    }
    header('Location: curriculums.php');
    exit;
}

$curriculums = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM classes cl WHERE cl.curriculum_id = c.id) AS class_count FROM curriculums c ORDER BY c.name")->fetchAll(PDO::FETCH_ASSOC);
$levels = $pdo->query("SELECT l.*, c.name AS curriculum_name, (SELECT COUNT(*) FROM classes cl WHERE cl.class_level_id = l.id) AS class_count FROM class_levels l LEFT JOIN curriculums c ON c.id = l.curriculum_id ORDER BY c.name, l.level_order, l.level_name")->fetchAll(PDO::FETCH_ASSOC);
$editCurriculum = null;
if (isset($_GET['edit_curriculum'])) {
    $stmt = $pdo->prepare("SELECT * FROM curriculums WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_curriculum']]);
    $editCurriculum = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
$editLevel = null;
if (isset($_GET['edit_level'])) {
    $stmt = $pdo->prepare("SELECT * FROM class_levels WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_level']]);
    $editLevel = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= schoolEsc($pageTitle) ?> - Admin Panel</title>
<link rel="stylesheet" href="../assets/css/academic.css">
</head>
<body>
<?php include __DIR__ . '/includes/admin_sidebar.php'; ?>
<main class="adugna-admin-main school-main">
<?php include __DIR__ . '/includes/alerts.php'; ?>
<div class="school-page-head">
    <div>
        <h1><i class="fas fa-layer-group"></i> Curriculums &amp; Class Levels</h1>
        <p>Organize the academic structure used by classes, students and results.</p>
    </div>
    <a class="school-btn secondary" href="classes.php"><i class="fas fa-arrow-left"></i> Classes &amp; Sections</a>
</div>

<div class="school-split">
    <section class="school-card">
        <h2><i class="fas fa-book-open"></i> <?= $editCurriculum ? 'Edit Curriculum' : 'Add Curriculum' ?></h2>
        <form class="school-form" method="post">
            <input type="hidden" name="action" value="<?= $editCurriculum ? 'update_curriculum' : 'add_curriculum' ?>">
            <?php if ($editCurriculum): ?><input type="hidden" name="id" value="<?= (int)$editCurriculum['id'] ?>"><?php endif; ?>
            <div class="field"><label>Name</label><input name="name" required value="<?= schoolEsc($editCurriculum['name'] ?? '') ?>"></div>
            <div class="field"><label>Description</label><input name="description" value="<?= schoolEsc($editCurriculum['description'] ?? '') ?>"></div>
            <div class="field"><button class="school-btn" type="submit"><i class="fas fa-save"></i> <?= $editCurriculum ? 'Update' : 'Create' ?></button></div>
        </form>
        <div class="school-table-wrap" style="margin-top:1rem">
            <table class="school-table">
                <thead><tr><th>Curriculum</th><th>Classes</th><th>Actions</th></tr></thead>
                <tbody>
                <?php if (!$curriculums): ?><tr><td colspan="3" class="school-empty">No curriculums yet.</td></tr><?php endif; ?>
                <?php foreach ($curriculums as $c): ?>
                    <tr>
                        <td><strong><?= schoolEsc($c['name']) ?></strong><div class="school-muted"><?= schoolEsc($c['description']) ?></div></td>
                        <td><?= (int)$c['class_count'] ?></td>
                        <td><div class="school-actions">
                            <a class="school-btn secondary small" href="curriculums.php?edit_curriculum=<?= (int)$c['id'] ?>">Edit</a>
                            <form class="school-inline" method="post" onsubmit="return confirm('Delete this curriculum?');">
                                <input type="hidden" name="action" value="delete_curriculum"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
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
        <h2><i class="fas fa-sitemap"></i> <?= $editLevel ? 'Edit Class Level' : 'Add Class Level' ?></h2>
        <form class="school-form" method="post">
            <input type="hidden" name="action" value="<?= $editLevel ? 'update_level' : 'add_level' ?>">
            <?php if ($editLevel): ?><input type="hidden" name="id" value="<?= (int)$editLevel['id'] ?>"><?php endif; ?>
            <div class="field"><label>Curriculum</label><select name="curriculum_id" required>
                <?= schoolOptions($curriculums, 'id', 'name', $editLevel['curriculum_id'] ?? null, 'Select curriculum') ?>
            </select></div>
            <div class="field"><label>Level name</label><input name="level_name" required placeholder="e.g. Primary" value="<?= schoolEsc($editLevel['level_name'] ?? '') ?>"></div>
            <div class="field"><label>Order</label><input type="number" name="level_order" value="<?= (int)($editLevel['level_order'] ?? 0) ?>"></div>
            <div class="field"><button class="school-btn success" type="submit"><i class="fas fa-save"></i> <?= $editLevel ? 'Update' : 'Create' ?></button></div>
        </form>
        <div class="school-table-wrap" style="margin-top:1rem">
            <table class="school-table">
                <thead><tr><th>Level</th><th>Curriculum</th><th>Order</th><th>Classes</th><th>Actions</th></tr></thead>
                <tbody>
                <?php if (!$levels): ?><tr><td colspan="5" class="school-empty">No class levels yet.</td></tr><?php endif; ?>
                <?php foreach ($levels as $l): ?>
                    <tr>
                        <td><strong><?= schoolEsc($l['level_name']) ?></strong></td>
                        <td><?= schoolEsc($l['curriculum_name'] ?? '-') ?></td>
                        <td><?= (int)$l['level_order'] ?></td>
                        <td><?= (int)$l['class_count'] ?></td>
                        <td><div class="school-actions">
                            <a class="school-btn secondary small" href="curriculums.php?edit_level=<?= (int)$l['id'] ?>">Edit</a>
                            <form class="school-inline" method="post" onsubmit="return confirm('Delete this class level?');">
                                <input type="hidden" name="action" value="delete_level"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                                <button class="school-btn danger small" type="submit">Delete</button>
                            </form>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
