<?php
/**
 * Admin student report card page.
 *
 * Lets administrators pick any student, academic year and term, then view,
 * print and export an analysis report card.
 */

require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
require_once '../includes/report_card_helpers.php';

$pageTitle = 'Report Cards';

$filters = reportCardResolveFilters($pdo, $_GET);
$year = $filters['year'];
$term = $filters['term'];

$reportStudents = schoolStudents($pdo);
$validStudentIds = [];
foreach ($reportStudents as $studentRow) {
    $validStudentIds[] = (int)$studentRow['student_id'];
}

$requestedStudentId = reportCardQueryInt($_GET, 'student_id');
$selectedStudentId = $requestedStudentId;
$reportEmptyMessage = '';

if ($requestedStudentId > 0 && !in_array($requestedStudentId, $validStudentIds, true)) {
    $selectedStudentId = 0;
    $reportEmptyMessage = 'The requested student was not found. Please choose a student from the list.';
} elseif ($selectedStudentId === 0) {
    $selectedStudentId = $validStudentIds[0] ?? 0;
}
if (!$reportStudents) {
    $reportEmptyMessage = 'No students are available yet. Add students from the Students page to generate report cards.';
}

$report = $selectedStudentId > 0 ? reportCardBuild($pdo, $selectedStudentId, $year, $term) : null;
if ($report === null && $reportEmptyMessage === '') {
    $reportEmptyMessage = 'No report card data is available for this student.';
}

if (reportCardQueryString($_GET, 'export') === 'csv') {
    if ($report !== null) {
        reportCardDownloadCsv($report);
    } else {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Report card not available for the requested student.';
    }
    exit;
}

$reportPageUrl = 'report_card.php';
$reportHiddenFields = [];
$reportFilters = $filters;
$reportStudentId = $selectedStudentId > 0 ? $selectedStudentId : ($validStudentIds[0] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> - Admin Panel</title>
<link rel="stylesheet" href="../assets/css/academic.css">
<link rel="stylesheet" href="../assets/css/report-card.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
<?php include __DIR__ . '/includes/admin_sidebar.php'; ?>
<main class="adugna-admin-main school-main">
<div class="school-page-head">
    <div>
        <h1><i class="fas fa-file-alt"></i> Student Report Cards</h1>
        <p>Generate, analyse, print and export report cards for any student.</p>
    </div>
    <div class="school-actions rc-no-print">
        <a class="school-btn secondary" href="students.php"><i class="fas fa-users"></i> Students</a>
        <a class="school-btn secondary" href="exams.php"><i class="fas fa-pen-alt"></i> Exams &amp; Results</a>
    </div>
</div>
<?php include __DIR__ . '/../includes/report_card_view.php'; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body></html>
