<?php
/**
 * Student, parent and teacher portal report card page.
 *
 * Access rules:
 * - students see only their own report card;
 * - parents see only their linked children;
 * - teachers see students in their assigned classes;
 * - administrators may view any student.
 */

require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/config.php';
$pdo = db();
require_once __DIR__ . '/../includes/school_helpers.php';
require_once __DIR__ . '/../includes/report_card_helpers.php';

$pageTitle = 'Report Card';
$roleId = schoolRoleId();
$userId = (int)($_SESSION['user_id'] ?? 0);

if (!in_array($roleId, [1, 2, 3, 4], true)) {
    $_SESSION['error'] = 'The report card is available to students, parents, teachers and administrators only.';
    header('Location: dashboard.php');
    exit;
}

$pageDescription = 'Your academic report card with results, attendance, charts and analysis.';
if ($roleId === 1) {
    $pageDescription = 'Report cards for any student in the school.';
} elseif ($roleId === 2) {
    $pageDescription = 'Report cards for students in your assigned classes.';
} elseif ($roleId === 3) {
    $pageDescription = 'Report cards for your linked children.';
}

$filters = reportCardResolveFilters($pdo, $_GET);
$year = $filters['year'];
$term = $filters['term'];

$reportStudents = reportCardAccessibleStudents($pdo, $roleId, $userId);
$teacherClassId = 0;
if ($roleId === 2) {
    $requestedClassId = reportCardQueryInt($_GET, 'class_id');
    $teacherClassIds = reportCardTeacherClassIds($pdo, $userId);
    if ($requestedClassId > 0 && in_array($requestedClassId, $teacherClassIds, true)) {
        $teacherClassId = $requestedClassId;
        $filteredStudents = [];
        foreach ($reportStudents as $studentRow) {
            if ((int)$studentRow['class_id'] === $teacherClassId) {
                $filteredStudents[] = $studentRow;
            }
        }
        $reportStudents = $filteredStudents;
    }
}

$accessibleIds = [];
foreach ($reportStudents as $studentRow) {
    $accessibleIds[] = (int)$studentRow['student_id'];
}

$accessDenied = false;
$selectedStudentId = 0;
$reportEmptyMessage = '';
if (isset($_GET['student_id'])) {
    $requestedStudentId = reportCardQueryInt($_GET, 'student_id');
    if (in_array($requestedStudentId, $accessibleIds, true)) {
        $selectedStudentId = $requestedStudentId;
    } else {
        $accessDenied = true;
        http_response_code(403);
    }
} else {
    $selectedStudentId = $accessibleIds[0] ?? 0;
}

$report = null;
if (!$accessDenied) {
    if (!$reportStudents) {
        $reportEmptyMessage = reportCardEmptyMessage($roleId);
    } elseif ($selectedStudentId > 0) {
        $report = reportCardBuild($pdo, $selectedStudentId, $year, $term);
    }
    if ($report === null && $reportEmptyMessage === '') {
        $reportEmptyMessage = 'No report card data is available for this student.';
    }
}

if (reportCardQueryString($_GET, 'export') === 'csv') {
    if ($report !== null) {
        reportCardDownloadCsv($report);
    } else {
        http_response_code($accessDenied ? 403 : 404);
        header('Content-Type: text/plain; charset=utf-8');
        if ($accessDenied) {
            echo 'Access denied.';
        } else {
            echo 'Report card not available.';
        }
    }
    exit;
}

$reportPageUrl = 'report_card.php';
$reportHiddenFields = $teacherClassId > 0 ? ['class_id' => $teacherClassId] : [];
$reportFilters = $filters;
$reportStudentId = $selectedStudentId > 0 ? $selectedStudentId : ($accessibleIds[0] ?? 0);
?>
<?php include_once __DIR__ . '/includes/header.php'; ?>
<main class="school-main rc-portal-page" style="margin:0 auto">
<div class="school-page-head">
    <div>
        <h1><i class="fas fa-file-alt"></i> Report Card</h1>
        <p><?= htmlspecialchars($pageDescription, ENT_QUOTES, 'UTF-8') ?></p>
    </div>
    <div class="school-actions rc-no-print">
        <?php if ($roleId === 2): ?>
            <a class="school-btn secondary" href="teaching.php"><i class="fas fa-chalkboard-teacher"></i> Teaching Workspace</a>
        <?php elseif (in_array($roleId, [3, 4], true)): ?>
            <a class="school-btn secondary" href="results.php"><i class="fas fa-award"></i> Results</a>
        <?php else: ?>
            <a class="school-btn secondary" href="../admin/report_card.php"><i class="fas fa-user-graduate"></i> Admin Report Cards</a>
        <?php endif; ?>
    </div>
</div>
<?php if ($accessDenied): ?>
<section class="school-card">
    <div class="school-alert error"><i class="fas fa-lock"></i> You do not have permission to view this student's report card. <a href="report_card.php">Open an accessible report card</a>.</div>
</section>
<?php else: ?>
<?php include __DIR__ . '/../includes/report_card_view.php'; ?>
<?php endif; ?>
</main>
<?php include_once __DIR__ . '/includes/footer.php'; ?>
