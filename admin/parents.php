<?php
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$pageTitle = "Parents & Guardians";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'update_parent') {
            $id = (int)($_POST['id'] ?? 0);
            $occupation = trim($_POST['occupation'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $stmt = $pdo->prepare("UPDATE parents SET occupation = ?, phone = ?, address = ? WHERE id = ?");
            $stmt->execute([$occupation, $phone, $address, $id]);
            schoolFlash($pdo, 'Parent updated', "Updated parent profile #$id", 'Parent details updated.');
        } elseif ($action === 'link_parent') {
            $parentId = (int)($_POST['parent_id'] ?? 0);
            $studentId = (int)($_POST['student_id'] ?? 0);
            $relationship = trim($_POST['relationship'] ?? 'Guardian');
            if (!$parentId || !$studentId) throw new Exception('Choose both a parent and a student.');
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM student_parents WHERE parent_id = ? AND student_id = ?");
            $stmt->execute([$parentId, $studentId]);
            if ($stmt->fetchColumn() > 0) throw new Exception('That parent is already linked to this student.');
            $stmt = $pdo->prepare("INSERT INTO student_parents (parent_id, student_id, relationship) VALUES (?, ?, ?)");
            $stmt->execute([$parentId, $studentId, $relationship ?: 'Guardian']);
            schoolFlash($pdo, 'Parent linked', "Linked parent #$parentId to student #$studentId", 'Parent linked to student.');
        } elseif ($action === 'unlink_parent') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM student_parents WHERE id = ?")->execute([$id]);
            schoolFlash($pdo, 'Parent unlinked', "Removed parent link #$id", 'Parent link removed.');
        }
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
    }
    header('Location: parents.php');
    exit;
}

$parents = $pdo->query("SELECT p.*, u.username, u.email, (SELECT COUNT(*) FROM student_parents sp WHERE sp.parent_id = p.id) AS child_count
    FROM parents p JOIN users u ON u.id = p.user_id ORDER BY u.username")->fetchAll(PDO::FETCH_ASSOC);
$students = schoolStudents($pdo);
$links = $pdo->query("SELECT sp.id, sp.relationship, p.id AS parent_id, u.username AS parent_name, s.id AS student_id, su.username AS student_name, c.class_name
    FROM student_parents sp
    JOIN parents p ON p.id = sp.parent_id
    JOIN users u ON u.id = p.user_id
    JOIN students s ON s.id = sp.student_id
    JOIN users su ON su.id = s.user_id
    LEFT JOIN classes c ON c.id = s.class_id
    ORDER BY u.username, su.username")->fetchAll(PDO::FETCH_ASSOC);
$edit = null;
if (isset($_GET['edit_parent'])) {
    $stmt = $pdo->prepare("SELECT p.*, u.username, u.email FROM parents p JOIN users u ON u.id = p.user_id WHERE p.id = ?");
    $stmt->execute([(int)$_GET['edit_parent']]);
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
    <div><h1><i class="fas fa-user-friends"></i> Parents &amp; Guardians</h1><p>Link parent accounts to students so the parent portal shows the right results, attendance and fees.</p></div>
    <a class="school-btn" href="add_users.php?role=parent"><i class="fas fa-plus"></i> Add Parent Account</a>
</div>

<?php if ($edit): ?>
<section class="school-card">
    <h2>Edit Parent: <?= schoolEsc($edit['username']) ?></h2>
    <form class="school-form" method="post">
        <input type="hidden" name="action" value="update_parent"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <div class="field"><label>Occupation</label><input name="occupation" value="<?= schoolEsc($edit['occupation']) ?>"></div>
        <div class="field"><label>Phone</label><input name="phone" value="<?= schoolEsc($edit['phone']) ?>"></div>
        <div class="field"><label>Address</label><input name="address" value="<?= schoolEsc($edit['address']) ?>"></div>
        <div class="field"><div class="school-actions"><button class="school-btn" type="submit">Save Changes</button><a class="school-btn secondary" href="parents.php">Cancel</a></div></div>
    </form>
</section>
<?php endif; ?>

<section class="school-card">
    <h2>Parent Accounts</h2>
    <div class="school-table-wrap">
        <table class="school-table">
            <thead><tr><th>Parent</th><th>Contact</th><th>Occupation</th><th>Children</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$parents): ?><tr><td colspan="5" class="school-empty">No parent accounts yet. Use “Add Parent Account”.</td></tr><?php endif; ?>
            <?php foreach ($parents as $p): ?>
                <tr>
                    <td><strong><?= schoolEsc($p['username']) ?></strong><div class="school-muted"><?= schoolEsc($p['email']) ?></div></td>
                    <td><?= schoolEsc($p['phone'] ?? '-') ?><div class="school-muted"><?= schoolEsc($p['address'] ?? '') ?></div></td>
                    <td><?= schoolEsc($p['occupation'] ?? '-') ?></td>
                    <td><span class="school-badge blue"><?= (int)$p['child_count'] ?> linked</span></td>
                    <td><a class="school-btn secondary small" href="parents.php?edit_parent=<?= (int)$p['id'] ?>">Edit</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="school-card">
    <h2><i class="fas fa-link"></i> Link Parent to Student</h2>
    <form class="school-form" method="post">
        <input type="hidden" name="action" value="link_parent">
        <div class="field"><label>Parent</label><select name="parent_id" required><?= schoolOptions($parents, 'id', 'username', null, 'Select parent') ?></select></div>
        <div class="field"><label>Student</label><select name="student_id" required>
            <?php foreach ($students as $s): ?>
                <option value="<?= (int)$s['student_id'] ?>"><?= schoolEsc($s['username'] . ($s['class_name'] ? ' — ' . $s['class_name'] . ($s['section_name'] ? '-' . $s['section_name'] : '') : '')) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="field"><label>Relationship</label><select name="relationship"><option>Father</option><option>Mother</option><option selected>Guardian</option><option>Other</option></select></div>
        <div class="field"><button class="school-btn success" type="submit"><i class="fas fa-plus"></i> Link</button></div>
    </form>
</section>

<section class="school-card">
    <h2>Linked Students</h2>
    <div class="school-table-wrap">
        <table class="school-table">
            <thead><tr><th>Parent</th><th>Student</th><th>Class</th><th>Relationship</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$links): ?><tr><td colspan="5" class="school-empty">No parent-student links yet.</td></tr><?php endif; ?>
            <?php foreach ($links as $l): ?>
                <tr>
                    <td><?= schoolEsc($l['parent_name']) ?></td>
                    <td><strong><?= schoolEsc($l['student_name']) ?></strong></td>
                    <td><?= schoolEsc($l['class_name'] ?? '-') ?></td>
                    <td><?= schoolEsc($l['relationship'] ?? '-') ?></td>
                    <td><form class="school-inline" method="post" onsubmit="return confirm('Unlink this parent and student?');">
                        <input type="hidden" name="action" value="unlink_parent"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                        <button class="school-btn danger small" type="submit">Unlink</button>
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
