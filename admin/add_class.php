<?php
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$pageTitle = "Add Class";
$curriculums = $pdo->query("SELECT id, name FROM curriculums ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$levels = $pdo->query("SELECT l.id, l.level_name, l.curriculum_id, c.name AS curriculum_name FROM class_levels l LEFT JOIN curriculums c ON c.id = l.curriculum_id ORDER BY c.name, l.level_order, l.level_name")->fetchAll(PDO::FETCH_ASSOC);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $className = trim($_POST['class_name'] ?? '');
        $curriculumId = (int)($_POST['curriculum_id'] ?? 0);
        $levelId = (int)($_POST['class_level_id'] ?? 0);
        if ($className === '') throw new Exception('Class name is required.');
        $stmt = $pdo->prepare("INSERT INTO classes (class_name, curriculum_id, class_level_id) VALUES (?, ?, ?)");
        $stmt->execute([$className, $curriculumId ?: null, $levelId ?: null]);
        schoolFlash($pdo, 'Class added', "Added class: $className", 'Class created successfully.');
        header('Location: classes.php');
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
<div class="school-page-head"><div><h1><i class="fas fa-plus"></i> Add Class</h1><p>Create a class and attach it to a curriculum and level.</p></div><a class="school-btn secondary" href="classes.php">Back to Classes</a></div>
<section class="school-card">
<form class="school-form" method="post">
    <div class="field"><label>Class name</label><input name="class_name" required placeholder="e.g. Grade 9"></div>
    <div class="field"><label>Curriculum</label><select name="curriculum_id"><?= schoolOptions($curriculums, 'id', 'name', null, 'Select curriculum') ?></select></div>
    <div class="field"><label>Class level</label><select name="class_level_id"><?= schoolOptions($levels, 'id', 'level_name', null, 'Select level') ?></select></div>
    <div class="field"><button class="school-btn" type="submit"><i class="fas fa-save"></i> Create Class</button></div>
</form>
</section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body></html>
