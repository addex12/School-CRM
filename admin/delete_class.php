<?php
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$id = (int)($_GET['id'] ?? 0);
try {
    $stmt = $pdo->prepare("SELECT class_name FROM classes WHERE id = ?");
    $stmt->execute([$id]);
    $className = $stmt->fetchColumn();
    if (!$className) throw new Exception('Class not found.');
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE class_id = ?");
    $stmt->execute([$id]);
    if ($stmt->fetchColumn() > 0) throw new Exception('This class still has students. Move them to another class first.');
    $pdo->beginTransaction();
    $pdo->prepare("DELETE FROM class_subjects WHERE class_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM sections WHERE class_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM classes WHERE id = ?")->execute([$id]);
    $pdo->commit();
    schoolFlash($pdo, 'Class deleted', "Deleted class: $className", 'Class deleted.');
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['error'] = $e->getMessage();
}
header('Location: classes.php');
exit;
