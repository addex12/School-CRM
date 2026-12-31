<?php
/**
 * Shared report card view partial.
 *
 * Included by admin/report_card.php and user/report_card.php after the page
 * sets the report data, filter options and navigation context.
 *
 * @var array<string, mixed>|null $report Report data from reportCardBuild().
 * @var array<int, array<string, mixed>> $reportStudents Students the current user may view.
 * @var array{year: string, term: string, years: array<int, string>, terms: array<int, string>} $reportFilters Resolved filters.
 * @var int $reportStudentId Currently selected student id.
 * @var string $reportPageUrl Relative URL of the including report card page.
 * @var array<string, mixed> $reportHiddenFields Hidden query fields to keep in the filter form.
 * @var string $reportEmptyMessage Message shown when no report can be displayed.
 */

$report = $report ?? null;
$reportStudents = $reportStudents ?? [];
$reportFilters = $reportFilters ?? ['year' => '', 'term' => '', 'years' => [], 'terms' => []];
$reportStudentId = (int)($reportStudentId ?? 0);
$reportPageUrl = (string)($reportPageUrl ?? 'report_card.php');
$reportHiddenFields = $reportHiddenFields ?? [];
$reportEmptyMessage = (string)($reportEmptyMessage ?? 'No report card data is available.');
?>
<?php if ($reportStudents): ?>
<section class="school-card rc-filter-card rc-no-print">
    <h2><i class="fas fa-filter"></i> Choose a report card</h2>
    <form class="school-form" method="get" action="<?= htmlspecialchars($reportPageUrl, ENT_QUOTES, 'UTF-8') ?>">
        <?php foreach ($reportHiddenFields as $fieldName => $fieldValue): ?>
            <input type="hidden" name="<?= htmlspecialchars((string)$fieldName, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars((string)$fieldValue, ENT_QUOTES, 'UTF-8') ?>">
        <?php endforeach; ?>
        <div class="field">
            <label for="rcStudentSelect">Student</label>
            <select id="rcStudentSelect" name="student_id">
                <?php foreach ($reportStudents as $studentOption): ?>
                    <?php
                    $optionId = (int)$studentOption['student_id'];
                    $optionClass = trim((string)($studentOption['class_name'] ?? '') . ' ' . (string)($studentOption['section_name'] ?? ''));
                    $optionLabel = (string)$studentOption['username'] . ($optionClass !== '' ? ' — ' . $optionClass : '');
                    ?>
                    <option value="<?= (int)$optionId ?>"<?php if ($optionId === $reportStudentId): ?> selected<?php endif; ?>><?= htmlspecialchars($optionLabel, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($reportFilters['years']): ?>
        <div class="field">
            <label for="rcYearSelect">Academic year</label>
            <select id="rcYearSelect" name="academic_year">
                <?php foreach ($reportFilters['years'] as $yearOption): ?>
                    <option value="<?= htmlspecialchars((string)$yearOption, ENT_QUOTES, 'UTF-8') ?>"<?php if ((string)$yearOption === (string)$reportFilters['year']): ?> selected<?php endif; ?>><?= htmlspecialchars((string)$yearOption, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <?php if ($reportFilters['terms']): ?>
        <div class="field">
            <label for="rcTermSelect">Term</label>
            <select id="rcTermSelect" name="term">
                <option value="">All terms</option>
                <?php foreach ($reportFilters['terms'] as $termOption): ?>
                    <option value="<?= htmlspecialchars((string)$termOption, ENT_QUOTES, 'UTF-8') ?>"<?php if ((string)$termOption === (string)$reportFilters['term']): ?> selected<?php endif; ?>><?= htmlspecialchars((string)$termOption, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="field">
            <div class="school-actions">
                <button class="school-btn" type="submit"><i class="fas fa-eye"></i> View report card</button>
            </div>
        </div>
    </form>
</section>
<?php endif; ?>

<?php if ($report === null): ?>
<section class="school-card">
    <div class="school-empty"><?= htmlspecialchars($reportEmptyMessage, ENT_QUOTES, 'UTF-8') ?></div>
</section>
<?php else: ?>
<?php
$student = $report['student'];
$analysis = $report['analysis'];
$ranking = $report['ranking'];
$attendance = $report['attendance'];
$reportYear = (string)($report['filters']['year'] ?? '');
$reportTerm = (string)($report['filters']['term'] ?? '');
$termLabel = reportCardTermLabel($reportTerm);
$studentName = trim((string)($student['username'] ?? '')) ?: 'Student';
$classLabel = trim((string)($student['class_name'] ?? '') . ' ' . (string)($student['section_name'] ?? ''));
$resultCount = count($report['results']);
$failedCount = count($analysis['failed_exams']);
$passedCount = $resultCount - $failedCount;
$classDifference = ($report['overall_average'] !== null && $ranking['class_average'] !== null)
    ? $report['overall_average'] - $ranking['class_average']
    : null;
$csvQuery = ['student_id' => (int)($student['id'] ?? 0), 'academic_year' => $reportYear];
if ($reportTerm !== '') {
    $csvQuery['term'] = $reportTerm;
}
$csvUrl = $reportPageUrl . '?' . http_build_query($csvQuery + ['export' => 'csv']);
$chartJson = reportCardChartJson($report['charts']);
?>
<section class="school-card rc-sheet rc-block">
    <div class="rc-header">
        <div class="rc-identity">
            <div class="rc-eyebrow">Student Report Card</div>
            <h2 class="rc-student-name"><?= htmlspecialchars($studentName, ENT_QUOTES, 'UTF-8') ?></h2>
            <div class="rc-subtitle">
                <?php if ($classLabel !== ''): ?>
                    <span><?= htmlspecialchars($classLabel, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="rc-dot">·</span>
                <?php endif; ?>
                <span><?= htmlspecialchars($reportYear !== '' ? $reportYear : 'All years', ENT_QUOTES, 'UTF-8') ?></span>
                <span class="rc-dot">·</span>
                <span><?= htmlspecialchars($termLabel, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>
        <div class="rc-actions rc-no-print">
            <button type="button" class="school-btn" id="rcPrintBtn"><i class="fas fa-print"></i> Print / Save PDF</button>
            <a class="school-btn secondary" href="<?= htmlspecialchars($csvUrl, ENT_QUOTES, 'UTF-8') ?>"><i class="fas fa-file-csv"></i> Download CSV</a>
        </div>
    </div>
    <dl class="rc-meta-grid">
        <div><dt>Enrollment no</dt><dd><?= htmlspecialchars(trim((string)($student['enrollment_no'] ?? '')) !== '' ? (string)$student['enrollment_no'] : '—', ENT_QUOTES, 'UTF-8') ?></dd></div>
        <div><dt>Email</dt><dd><?= htmlspecialchars(trim((string)($student['email'] ?? '')) !== '' ? (string)$student['email'] : '—', ENT_QUOTES, 'UTF-8') ?></dd></div>
        <div><dt>Date of birth</dt><dd><?= htmlspecialchars(reportCardFormatDate($student['date_of_birth'] ?? ''), ENT_QUOTES, 'UTF-8') ?></dd></div>
        <div><dt>Status</dt><dd><?= htmlspecialchars(trim((string)($student['status'] ?? '')) !== '' ? ucfirst((string)$student['status']) : '—', ENT_QUOTES, 'UTF-8') ?></dd></div>
        <div><dt>Report generated</dt><dd><?= htmlspecialchars(date('d M Y, H:i'), ENT_QUOTES, 'UTF-8') ?></dd></div>
    </dl>
    <div class="school-grid rc-stats">
        <div class="school-stat">
            <div class="label">Overall average</div>
            <div class="value"><?= htmlspecialchars(reportCardFormatPercent($report['overall_average']), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="hint"><?php if ($report['overall_grade'] !== null): ?>Grade <?= htmlspecialchars((string)$report['overall_grade'], ENT_QUOTES, 'UTF-8') ?><?php else: ?>No results in this period<?php endif; ?></div>
        </div>
        <div class="school-stat">
            <div class="label">Class rank</div>
            <div class="value"><?php if ($ranking['rank'] !== null): ?><?= (int)$ranking['rank'] ?> of <?= (int)$ranking['class_size'] ?><?php else: ?>—<?php endif; ?></div>
            <div class="hint"><?php if ($ranking['class_average'] !== null): ?>Class average <?= htmlspecialchars(reportCardFormatPercent($ranking['class_average']), ENT_QUOTES, 'UTF-8') ?><?php else: ?>No peer comparison available<?php endif; ?></div>
        </div>
        <div class="school-stat">
            <div class="label">Class average</div>
            <div class="value"><?= htmlspecialchars(reportCardFormatPercent($ranking['class_average']), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="hint"><?php if ($classDifference !== null): ?><?= htmlspecialchars(reportCardFormatSigned($classDifference), ENT_QUOTES, 'UTF-8') ?> points vs student average<?php else: ?>No peer comparison available<?php endif; ?></div>
        </div>
        <div class="school-stat">
            <div class="label">Attendance rate</div>
            <div class="value"><?= htmlspecialchars(reportCardFormatPercent($attendance['rate']), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="hint"><?php if ($attendance['records'] > 0): ?><?= (int)$attendance['records'] ?> record<?php if ($attendance['records'] !== 1): ?>s<?php endif; ?><?php if ($reportYear !== ''): ?> in <?= htmlspecialchars($reportYear, ENT_QUOTES, 'UTF-8') ?><?php endif; ?><?php else: ?>No attendance records<?php endif; ?></div>
        </div>
        <div class="school-stat">
            <div class="label">Exams passed</div>
            <div class="value"><?php if ($resultCount > 0): ?><?= (int)$passedCount ?> / <?= (int)$resultCount ?><?php else: ?>—<?php endif; ?></div>
            <div class="hint"><?php if ($resultCount === 0): ?>No exam results<?php elseif ($failedCount > 0): ?><?= (int)$failedCount ?> below the 60% pass mark<?php else: ?>All at or above the 60% pass mark<?php endif; ?></div>
        </div>
    </div>
</section>

<section class="school-card rc-block">
    <h2><i class="fas fa-lightbulb"></i> Performance analysis</h2>
    <div class="rc-narrative">
        <?php foreach ($analysis['narrative'] as $paragraph): ?>
            <p><?= htmlspecialchars((string)$paragraph, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endforeach; ?>
    </div>
    <?php if ($analysis['insights']): ?>
    <?php
    $insightIcons = [
        'positive' => 'fa-circle-check',
        'warning' => 'fa-triangle-exclamation',
        'attention' => 'fa-circle-exclamation',
        'info' => 'fa-circle-info',
    ];
    ?>
    <ul class="rc-insight-list">
        <?php foreach ($analysis['insights'] as $insight): ?>
            <?php
            $insightType = (string)$insight['type'];
            $insightIcon = $insightIcons[$insightType] ?? 'fa-circle-info';
            ?>
            <li class="rc-insight rc-insight-<?= htmlspecialchars($insightType, ENT_QUOTES, 'UTF-8') ?>">
                <i class="fas <?= htmlspecialchars($insightIcon, ENT_QUOTES, 'UTF-8') ?>"></i>
                <span><?= htmlspecialchars((string)$insight['text'], ENT_QUOTES, 'UTF-8') ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <div class="rc-split">
        <div class="rc-focus-box rc-focus-strength">
            <h3><i class="fas fa-arrow-trend-up"></i> Strengths</h3>
            <?php if ($analysis['strengths']): ?>
                <ul class="rc-subject-list">
                    <?php foreach ($analysis['strengths'] as $strengthItem): ?>
                        <li>
                            <span><?= htmlspecialchars((string)$strengthItem['subject_name'], ENT_QUOTES, 'UTF-8') ?></span>
                            <strong><?= htmlspecialchars(reportCardFormatPercent($strengthItem['average']), ENT_QUOTES, 'UTF-8') ?></strong>
                            <span class="school-badge <?= htmlspecialchars(reportCardGradeBadgeClass($strengthItem['grade']), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$strengthItem['grade'], ENT_QUOTES, 'UTF-8') ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="school-muted">No subject has reached the 75% strength level yet.</p>
            <?php endif; ?>
        </div>
        <div class="rc-focus-box rc-focus-attention">
            <h3><i class="fas fa-triangle-exclamation"></i> Needs attention</h3>
            <?php if ($analysis['weaknesses']): ?>
                <ul class="rc-subject-list">
                    <?php foreach ($analysis['weaknesses'] as $weaknessItem): ?>
                        <li>
                            <span><?= htmlspecialchars((string)$weaknessItem['subject_name'], ENT_QUOTES, 'UTF-8') ?></span>
                            <strong><?= htmlspecialchars(reportCardFormatPercent($weaknessItem['average']), ENT_QUOTES, 'UTF-8') ?></strong>
                            <span class="school-badge <?= htmlspecialchars(reportCardGradeBadgeClass($weaknessItem['grade']), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$weaknessItem['grade'], ENT_QUOTES, 'UTF-8') ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php elseif ($resultCount > 0): ?>
                <p class="school-muted">No subject average is below the 60% passing mark.</p>
            <?php else: ?>
                <p class="school-muted">No exam results are available for this period.</p>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="school-card rc-block">
    <h2><i class="fas fa-chart-column"></i> Performance charts</h2>
    <?php if ($report['results']): ?>
    <div class="rc-chart-grid">
        <div class="rc-chart-panel">
            <h3>Subject performance vs class average</h3>
            <div class="rc-chart-box">
                <canvas id="rcSubjectChart" role="img" aria-label="Bar chart comparing subject averages with the class average"></canvas>
                <p class="rc-chart-fallback">Chart could not be displayed. Subject averages are listed in the subject performance table.</p>
            </div>
        </div>
        <div class="rc-chart-panel">
            <h3>Progress over exams</h3>
            <div class="rc-chart-box">
                <canvas id="rcProgressChart" role="img" aria-label="Line chart showing exam scores over time compared with the class average"></canvas>
                <p class="rc-chart-fallback">Chart could not be displayed. Exam results are listed in the exam results table.</p>
            </div>
        </div>
    </div>
    <?php else: ?>
        <div class="school-empty">No exam results are available for this period, so there are no performance charts to show.</div>
    <?php endif; ?>
</section>

<section class="school-card rc-block">
    <h2><i class="fas fa-book-open"></i> Subject performance</h2>
    <?php if ($report['subjects']): ?>
    <div class="school-table-wrap">
        <table class="school-table rc-table">
            <thead><tr><th>Subject</th><th>Exams</th><th>Average</th><th>Grade</th><th>Class average</th><th>Difference</th></tr></thead>
            <tbody>
            <?php foreach ($report['subjects'] as $subject): ?>
                <tr>
                    <td><strong><?= htmlspecialchars((string)$subject['subject_name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                    <td><?= (int)$subject['exams'] ?></td>
                    <td><strong><?= htmlspecialchars(reportCardFormatPercent($subject['average']), ENT_QUOTES, 'UTF-8') ?></strong></td>
                    <td><span class="school-badge <?= htmlspecialchars(reportCardGradeBadgeClass($subject['grade']), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$subject['grade'], ENT_QUOTES, 'UTF-8') ?></span></td>
                    <td><?= htmlspecialchars(reportCardFormatPercent($subject['class_average']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td>
                        <?php if ($subject['difference'] !== null): ?>
                            <span class="<?php if ((float)$subject['difference'] < 0): ?>rc-diff-negative<?php else: ?>rc-diff-positive<?php endif; ?>"><?= htmlspecialchars(reportCardFormatSigned($subject['difference']), ENT_QUOTES, 'UTF-8') ?></span>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <div class="school-empty">No subject results are available for this period.</div>
    <?php endif; ?>
</section>

<section class="school-card rc-block">
    <h2><i class="fas fa-pen-to-square"></i> Exam results</h2>
    <?php if ($report['results']): ?>
    <div class="school-table-wrap">
        <table class="school-table rc-table">
            <thead><tr><th>Exam</th><th>Subject</th><th>Type</th><th>Term</th><th>Date</th><th>Marks</th><th>Score</th><th>Grade</th><th>Class average</th><th>Remarks</th></tr></thead>
            <tbody>
            <?php
            $progressByExam = [];
            foreach ($report['progress'] as $progressItem) {
                $progressByExam[(int)$progressItem['exam_id']] = $progressItem['class_average'];
            }
            ?>
            <?php foreach ($report['results'] as $result): ?>
                <?php
                $resultExamId = (int)$result['exam_id'];
                $resultClassAverage = $progressByExam[$resultExamId] ?? null;
                $resultRemarks = trim((string)($result['remarks'] ?? ''));
                ?>
                <tr>
                    <td><strong><?= htmlspecialchars((string)$result['exam_name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                    <td><?= htmlspecialchars((string)$result['subject_name'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string)$result['exam_type'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string)$result['term'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(reportCardFormatDate($result['exam_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(reportCardFormatMark($result['marks_obtained']), ENT_QUOTES, 'UTF-8') ?> / <?= htmlspecialchars(reportCardFormatMark($result['max_marks']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><strong><?= htmlspecialchars(reportCardFormatPercent($result['percentage']), ENT_QUOTES, 'UTF-8') ?></strong></td>
                    <td><span class="school-badge <?= htmlspecialchars(reportCardGradeBadgeClass($result['grade']), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$result['grade'], ENT_QUOTES, 'UTF-8') ?></span></td>
                    <td><?= htmlspecialchars(reportCardFormatPercent($resultClassAverage), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($resultRemarks !== '' ? $resultRemarks : '—', ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <div class="school-empty">No exam results are available for the selected period.</div>
    <?php endif; ?>
</section>

<section class="school-card rc-block">
    <h2><i class="fas fa-calendar-check"></i> Attendance<?php if ($reportYear !== ''): ?> — <?= htmlspecialchars($reportYear, ENT_QUOTES, 'UTF-8') ?><?php endif; ?></h2>
    <?php if ($attendance['records'] > 0): ?>
    <div class="rc-attendance-grid">
        <div class="rc-chart-box rc-chart-box-sm">
            <canvas id="rcAttendanceChart" role="img" aria-label="Doughnut chart of attendance status counts"></canvas>
            <p class="rc-chart-fallback">Chart could not be displayed. Attendance counts are listed in the table.</p>
        </div>
        <div class="rc-attendance-details">
            <div class="rc-attendance-rate">
                <span class="rc-attendance-rate-value"><?= htmlspecialchars(reportCardFormatPercent($attendance['rate']), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="rc-attendance-rate-label">attendance rate across <?= (int)$attendance['records'] ?> record<?php if ($attendance['records'] !== 1): ?>s<?php endif; ?></span>
            </div>
            <div class="school-table-wrap">
                <table class="school-table rc-table">
                    <thead><tr><th>Status</th><th>Records</th></tr></thead>
                    <tbody>
                        <tr><td><span class="school-badge green">Present</span></td><td><?= (int)$attendance['present'] ?></td></tr>
                        <tr><td><span class="school-badge red">Absent</span></td><td><?= (int)$attendance['absent'] ?></td></tr>
                        <tr><td><span class="school-badge amber">Late</span></td><td><?= (int)$attendance['late'] ?></td></tr>
                        <tr><td><span class="school-badge blue">Excused</span></td><td><?= (int)$attendance['excused'] ?></td></tr>
                        <?php if ((int)$attendance['other'] > 0): ?>
                            <tr><td><span class="school-badge">Other</span></td><td><?= (int)$attendance['other'] ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <p class="rc-chart-note">
                Attendance rate counts present, late and excused records as attended<?php if ($attendance['year_start'] !== '' && $attendance['year_end'] !== ''): ?> for the academic year (<?= htmlspecialchars(reportCardFormatDate($attendance['year_start']), ENT_QUOTES, 'UTF-8') ?> – <?= htmlspecialchars(reportCardFormatDate($attendance['year_end']), ENT_QUOTES, 'UTF-8') ?>)<?php endif; ?>.
            </p>
        </div>
    </div>
    <?php else: ?>
        <div class="school-empty">No attendance records are available for this academic year.</div>
    <?php endif; ?>
</section>

<input type="hidden" id="rcChartData" value="<?= htmlspecialchars($chartJson, ENT_QUOTES, 'UTF-8') ?>">
<script>
/* global Chart */
(function () {
    'use strict';

    const printButton = document.getElementById('rcPrintBtn');
    if (printButton) {
        printButton.addEventListener('click', function () {
            window.print();
        });
    }

    const dataElement = document.getElementById('rcChartData');
    const fallbacks = document.querySelectorAll('.rc-chart-fallback');
    if (!dataElement || typeof Chart === 'undefined') {
        fallbacks.forEach(function (element) { element.style.display = 'block'; });
        return;
    }

    let chartData;
    try {
        chartData = JSON.parse(dataElement.value);
    } catch {
        fallbacks.forEach(function (element) { element.style.display = 'block'; });
        return;
    }

    const percentTick = function (value) { return value + '%'; };
    const percentTooltip = function (context) {
        const raw = context.parsed && context.parsed.y !== undefined ? context.parsed.y : null;
        if (raw === null || raw === undefined) {
            return (context.dataset.label || 'Value') + ': n/a';
        }
        return (context.dataset.label || 'Value') + ': ' + Number(raw).toFixed(1) + '%';
    };

    const subjectCanvas = document.getElementById('rcSubjectChart');
    if (subjectCanvas && chartData.subjects && chartData.subjects.labels.length) {
        new Chart(subjectCanvas, {
            type: 'bar',
            data: {
                labels: chartData.subjects.labels,
                datasets: [
                    {
                        label: 'Student average',
                        data: chartData.subjects.student,
                        backgroundColor: 'rgba(37, 99, 235, 0.78)',
                        borderColor: '#1d4ed8',
                        borderWidth: 1,
                        borderRadius: 4,
                        maxBarThickness: 44
                    },
                    {
                        label: 'Class average',
                        data: chartData.subjects.class,
                        backgroundColor: 'rgba(148, 163, 184, 0.65)',
                        borderColor: '#64748b',
                        borderWidth: 1,
                        borderRadius: 4,
                        maxBarThickness: 44
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { callback: percentTick },
                        title: { display: true, text: 'Average (%)' }
                    },
                    x: { ticks: { autoSkip: false, maxRotation: 35, minRotation: 0 } }
                },
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: { callbacks: { label: percentTooltip } }
                }
            }
        });
    }

    const progressCanvas = document.getElementById('rcProgressChart');
    if (progressCanvas && chartData.progress && chartData.progress.labels.length) {
        new Chart(progressCanvas, {
            type: 'line',
            data: {
                labels: chartData.progress.labels,
                datasets: [
                    {
                        label: 'Student score',
                        data: chartData.progress.student,
                        borderColor: '#2563eb',
                        backgroundColor: 'rgba(37, 99, 235, 0.12)',
                        fill: true,
                        tension: 0.3,
                        pointRadius: 4,
                        pointBackgroundColor: '#2563eb',
                        spanGaps: true
                    },
                    {
                        label: 'Class average',
                        data: chartData.progress.class,
                        borderColor: '#f59e0b',
                        backgroundColor: 'transparent',
                        borderDash: [6, 4],
                        tension: 0.3,
                        pointRadius: 3,
                        pointBackgroundColor: '#f59e0b',
                        spanGaps: true
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { callback: percentTick },
                        title: { display: true, text: 'Score (%)' }
                    },
                    x: { ticks: { autoSkip: true, maxRotation: 35 } }
                },
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: { callbacks: { label: percentTooltip } }
                }
            }
        });
    }

    const attendanceCanvas = document.getElementById('rcAttendanceChart');
    if (attendanceCanvas && chartData.attendance && chartData.attendance.values.length) {
        new Chart(attendanceCanvas, {
            type: 'doughnut',
            data: {
                labels: chartData.attendance.labels,
                datasets: [{
                    data: chartData.attendance.values,
                    backgroundColor: ['#16a34a', '#dc2626', '#f59e0b', '#2563eb', '#64748b'],
                    borderColor: '#ffffff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                cutout: '58%',
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                const values = context.dataset.data || [];
                                let total = 0;
                                values.forEach(function (value) { total += Number(value || 0); });
                                const value = Number(context.parsed || 0);
                                const share = total > 0 ? ((value / total) * 100).toFixed(1) + '%' : '0%';
                                return context.label + ': ' + value + ' (' + share + ')';
                            }
                        }
                    }
                }
            }
        });
    }
})();
</script>
<?php endif; ?>
