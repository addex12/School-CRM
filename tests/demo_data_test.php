<?php
/**
 * Offline regression checks for the sample-data generator's deterministic logic.
 *
 * Run with: php tests/demo_data_test.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This test must be run from the command line.\n");
}

require_once dirname(__DIR__) . '/includes/demo_data_engine.php';
require_once dirname(__DIR__) . '/includes/school_helpers.php';

$checks = [];

$plan = demoDataPlan();
$checks['plan describes 60 students across 12 grades'] = $plan['students'] === 60
    && $plan['grades'] === 12
    && $plan['students_per_grade'] === 5;
$checks['plan describes 12 subjects, 3 terms and 12 teachers'] = $plan['subjects'] === 12
    && $plan['terms'] === 3
    && $plan['teachers'] === 12;
$checks['plan exam and result volumes add up'] = $plan['exams'] === 432 && $plan['exam_results'] === 2160;

$studentNames = demoDataStudentFirstNames();
$parentNames = demoDataParentFirstNames();
$teacherDefinitions = demoDataTeacherDefinitions();
$checks['student first names are 60 unique values'] = count($studentNames) === 60
    && count(array_unique($studentNames)) === 60;
$checks['parent first names are 34 unique values'] = count($parentNames) === 34
    && count(array_unique($parentNames)) === 34;
$checks['teacher definitions cover the 12 subject codes'] = count($teacherDefinitions) === 12
    && count(array_unique(array_column($teacherDefinitions, 'subject_code'))) === 12;
$extendedSubjects = [];
foreach (demoDataSubjectDefinitions() as $index => $subjectDefinition) {
    $extendedSubjects[$subjectDefinition['code']] = [
        'id' => $index + 1,
        'name' => $subjectDefinition['name'],
        'code' => $subjectDefinition['code'],
    ];
}
$extendedSubjects['ART'] = ['id' => 13, 'name' => 'Visual Arts', 'code' => 'ART'];
$extendedTeachers = demoDataTeacherDefinitionsForSubjects($extendedSubjects);
$checks['configured extra subjects receive a qualified demo teacher'] = count($extendedTeachers) === 13
    && $extendedTeachers[12]['subject_code'] === 'ART'
    && str_contains($extendedTeachers[12]['qualification'], 'Visual Arts');
$studentUsernames = array_map('strtolower', $studentNames);
$teacherUsernames = array_column($teacherDefinitions, 'username');
$checks['student and teacher usernames do not overlap'] = count(array_intersect($studentUsernames, $teacherUsernames)) === 0;
$checks['teacher usernames are unique'] = count(array_unique($teacherUsernames)) === 12;

$directory = demoDataBuildDirectory('2026-09-01');
$checks['directory creates 60 students and 34 parents'] = count($directory['students']) === 60
    && count($directory['parents']) === 34;
$checks['directory creates 25 households'] = count($directory['families']) === 25;

$byGrade = [];
$familyChildren = [];
$parentLinksByStudent = [];
foreach ($directory['students'] as $student) {
    $byGrade[$student['grade']][] = $student;
    $familyChildren[$student['family']][] = $student['student_no'];
    $parentLinksByStudent[$student['student_no']] = count($student['parent_links']);
}
$gradeCountsOk = count($byGrade) === 12;
foreach ($byGrade as $grade => $students) {
    $gradeCountsOk = $gradeCountsOk && count($students) === 5;
}
$checks['every grade 1-12 has exactly 5 students'] = $gradeCountsOk;

$allStudentsHaveParents = true;
$maxParents = 0;
foreach ($parentLinksByStudent as $linkCount) {
    $allStudentsHaveParents = $allStudentsHaveParents && $linkCount >= 1;
    $maxParents = max($maxParents, $linkCount);
}
$checks['every student is linked to at least one parent'] = $allStudentsHaveParents;
$checks['some students have two parents'] = $maxParents === 2;

$siblingsInDistinctGrades = true;
foreach ($familyChildren as $numbers) {
    $grades = [];
    foreach ($numbers as $studentNo) {
        $grades[] = $directory['students'][$studentNo - 1]['grade'];
    }
    $siblingsInDistinctGrades = $siblingsInDistinctGrades && count(array_unique($grades)) === count($grades);
}
$checks['siblings are spread across different grades'] = $siblingsInDistinctGrades;

$familySizes = array_map('count', $familyChildren);
sort($familySizes);
$checks['families have 2-3 children each'] = $familySizes[0] === 2
    && $familySizes[count($familySizes) - 1] === 3
    && count(array_filter($familySizes, function ($size) { return $size === 3; })) === 10
    && count(array_filter($familySizes, function ($size) { return $size === 2; })) === 15;

$parent1 = $directory['parents'][0];
$childGrades = [];
foreach ($parent1['children'] as $studentNo) {
    $childGrades[] = $directory['students'][$studentNo - 1]['grade'];
}
sort($childGrades);
$checks['showcase parent has children in Grades 1, 5 and 9'] = $parent1['parent_no'] === 1
    && $childGrades === [1, 5, 9];

$twoParentFamilies = 0;
foreach ($directory['families'] as $family) {
    if (count($family['parents']) === 2) {
        $twoParentFamilies++;
    }
}
$checks['nine households have two parent accounts'] = $twoParentFamilies === 9;

$firstStudent = $directory['students'][0];
$checks['student usernames are readable first names'] = $firstStudent['username'] === 'abel'
    && $firstStudent['email'] === 'student1@' . demoDataEmailDomain();
$checks['student enrollment numbers are stable'] = $firstStudent['enrollment_no'] === 'SMP-2026-0001';

$natural = demoDataNaturalYear('2027-01-01');
$checks['January maps to the September-June school year'] = $natural['name'] === '2026/2027'
    && $natural['start'] === '2026-09-01'
    && $natural['end'] === '2027-06-30';
$naturalSep = demoDataNaturalYear('2027-09-15');
$checks['September starts the next school year'] = $naturalSep['name'] === '2027/2028';

$terms = demoDataTermMeta('2026-09-01', '2027-06-30', '2027-01-01');
$termsOk = count($terms) === 3
    && $terms[0]['label'] === 'Term 1'
    && $terms[1]['label'] === 'Term 2'
    && $terms[2]['label'] === 'Term 3'
    && $terms[0]['exam_date'] < $terms[1]['exam_date']
    && $terms[1]['exam_date'] < $terms[2]['exam_date']
    && $terms[2]['exam_date'] <= '2027-01-01'
    && $terms[0]['due_date'] < $terms[1]['due_date']
    && $terms[1]['due_date'] < $terms[2]['due_date'];
$checks['term metadata has three ordered terms with past exam dates'] = $termsOk;

$days = demoDataSchoolDays('2026-09-01', '2027-01-01', 48);
$weekends = 0;
$ordered = true;
$previous = '';
foreach ($days as $day) {
    $weekends += (int)date('N', strtotime($day)) >= 6 ? 1 : 0;
    $ordered = $ordered && ($previous === '' || $day > $previous);
    $previous = $day;
}
$checks['attendance dates are the latest 48 weekdays in order'] = count($days) === 48
    && $weekends === 0
    && $ordered
    && $days[47] === '2027-01-01';
$checks['school days handle a short range'] = count(demoDataSchoolDays('2027-01-01', '2027-01-01', 48)) === 1
    && demoDataSchoolDays('2027-01-03', '2027-01-01', 48) === [];

$checks['grades match the shared school grading scale'] = true;
foreach ([0, 49.9, 50, 59.9, 60, 69.9, 70, 79.9, 80, 89.9, 90, 100] as $percentage) {
    $checks['grades match the shared school grading scale'] = $checks['grades match the shared school grading scale']
        && demoDataGrade($percentage) === schoolGrade($percentage);
}

$marksStable = demoDataMarks(7, 5, 2, 'MATH', 1) === demoDataMarks(7, 5, 2, 'MATH', 1);
$marksInRange = true;
$markSpread = ['A' => 0, 'F' => 0];
$sumByBand = [0 => [0.0, 0.0], 1 => [0.0, 0.0], 2 => [0.0, 0.0], 3 => [0.0, 0.0], 4 => [0.0, 0.0]];
foreach (range(1, 60) as $studentNo) {
    $grade = (int)ceil($studentNo / 5);
    $slot = ($studentNo - 1) % 5;
    foreach (['ENG', 'MATH', 'PHY', 'PE'] as $subjectCode) {
        foreach ([0, 2] as $termIndex) {
            $mark = demoDataMarks($studentNo, $grade, $slot, $subjectCode, $termIndex);
            $marksInRange = $marksInRange && $mark >= 28.0 && $mark <= 99.0;
            if (demoDataGrade($mark) === 'A') {
                $markSpread['A']++;
            }
            if (demoDataGrade($mark) === 'F') {
                $markSpread['F']++;
            }
            $band = ($slot + $grade) % 5;
            $sumByBand[$band][$termIndex === 0 ? 0 : 1] += $mark;
        }
    }
}
$checks['marks are deterministic and within range'] = $marksStable && $marksInRange;
$checks['marks include strong and failing results'] = $markSpread['A'] > 0 && $markSpread['F'] > 0;
$checks['improving and declining profiles trend in the expected direction'] = $sumByBand[2][1] > $sumByBand[2][0]
    && $sumByBand[3][1] < $sumByBand[3][0];
$checks['marks are valid percentages for the grade helper'] = demoDataGrade(demoDataMarks(1, 1, 0, 'ENG', 0)) !== '';

$tuition = [demoDataTuitionAmount(1), demoDataTuitionAmount(4), demoDataTuitionAmount(5), demoDataTuitionAmount(9), demoDataTuitionAmount(11)];
$checks['tuition rises by school band'] = $tuition[0] < $tuition[2] && $tuition[2] < $tuition[3] && $tuition[3] < $tuition[4];

$checks['attendance statuses are valid'] = true;
$highAbsences = 0;
$lowAbsences = 0;
foreach (range(0, 99) as $index) {
    $status = demoDataAttendanceStatus('test|' . $index, 90);
    $checks['attendance statuses are valid'] = $checks['attendance statuses are valid']
        && in_array($status, ['present', 'late', 'excused', 'absent'], true);
    $highAbsences += $status === 'absent' ? 1 : 0;
}
foreach (range(0, 99) as $index) {
    $status = demoDataAttendanceStatus('test|' . $index, 76);
    $lowAbsences += $status === 'absent' ? 1 : 0;
}
$checks['lower attendance baselines produce more absences'] = $lowAbsences > $highAbsences;

$feeDecisionPayableFalse = demoDataFeeDecision(5, 0, false) === 'none';
$feeDecisionStable = demoDataFeeDecision(7, 2, true) === demoDataFeeDecision(7, 2, true);
$feeDecisionsValid = true;
foreach (range(1, 60) as $studentNo) {
    foreach (range(0, 4) as $feeIndex) {
        $feeDecisionsValid = $feeDecisionsValid
            && in_array(demoDataFeeDecision($studentNo, $feeIndex, true), ['full', 'partial', 'none'], true);
    }
}
$checks['fee decisions are deterministic and valid'] = $feeDecisionPayableFalse && $feeDecisionStable && $feeDecisionsValid;

$paymentDate = demoDataPaymentDate('2027-02-13', '2027-01-01', '2026-09-01', 23, 3);
$checks['payment dates stay between the year start and today'] = $paymentDate >= '2026-09-01' && $paymentDate <= '2027-01-01';

$checks['payment methods cycle through supported values'] = in_array(demoDataPaymentMethod(1, 0), ['cash', 'bank_transfer', 'telebirr', 'cbe_birr', 'card'], true);
$checks['attendance remarks are empty for present students'] = demoDataAttendanceRemark('present', 'k') === ''
    && demoDataAttendanceRemark('late', 'k') !== ''
    && demoDataAttendanceRemark('absent', 'k') !== '';
$checks['result remarks describe performance'] = demoDataResultRemark(95) !== demoDataResultRemark(45);
$previousPassword = getenv('DEMO_DATA_PASSWORD');
putenv('DEMO_DATA_PASSWORD');
$passwordRequired = false;
try {
    demoDataPassword();
} catch (RuntimeException $exception) {
    $passwordRequired = true;
}
$testPassword = bin2hex(random_bytes(24));
putenv('DEMO_DATA_PASSWORD=' . $testPassword);
$checks['demo password must be configured and is not hardcoded'] = $passwordRequired
    && demoDataPassword() === $testPassword
    && strlen(demoDataPassword()) >= 16;
if ($previousPassword === false) {
    putenv('DEMO_DATA_PASSWORD');
} else {
    putenv('DEMO_DATA_PASSWORD=' . $previousPassword);
}
$previousEnabled = getenv('DEMO_DATA_ENABLED');
putenv('DEMO_DATA_ENABLED=0');
$checks['demo seeding is disabled without explicit opt-in'] = !demoDataIsEnabled();
if ($previousEnabled === false) {
    putenv('DEMO_DATA_ENABLED');
} else {
    putenv('DEMO_DATA_ENABLED=' . $previousEnabled);
}
$previousProductionOverride = getenv('DEMO_DATA_ALLOW_PRODUCTION');
putenv('DEMO_DATA_ALLOW_PRODUCTION=0');
$productionOverrideDisabled = !demoDataProductionOverrideEnabled();
putenv('DEMO_DATA_ALLOW_PRODUCTION=1');
$checks['production requires a separate explicit override'] = $productionOverrideDisabled
    && demoDataProductionOverrideEnabled();
if ($previousProductionOverride === false) {
    putenv('DEMO_DATA_ALLOW_PRODUCTION');
} else {
    putenv('DEMO_DATA_ALLOW_PRODUCTION=' . $previousProductionOverride);
}
$checks['demo email addresses use a reserved non-deliverable domain'] = demoDataEmailDomain() === 'school-crm.example.test';
$trackedTables = demoDataTrackedTables();
$checks['reset manifest covers the generated academic and CRM tables'] = count(array_unique($trackedTables)) === count($trackedTables)
    && in_array('exam_results', $trackedTables, true)
    && in_array('fee_payments', $trackedTables, true)
    && in_array('survey_responses', $trackedTables, true)
    && in_array('activity_logs', $trackedTables, true);
$checks['manifest composite keys normalize database scalar types'] = demoDataCompositeKey(['class_id' => 12, 'term' => 'Term 1'], ['class_id', 'term'])
    === demoDataCompositeKey(['class_id' => '12', 'term' => 'Term 1'], ['class_id', 'term']);
$checks['summary lines cover all major modules'] = count(demoDataSummaryLines()) >= 6;

$failed = 0;
foreach ($checks as $label => $passed) {
    if ($passed) {
        fwrite(STDOUT, 'ok - ' . $label . "\n");
        continue;
    }
    fwrite(STDOUT, 'FAIL - ' . $label . "\n");
    $failed++;
}
if ($failed > 0) {
    fwrite(STDERR, $failed . " sample data check(s) failed.\n");
    exit(1);
}
fwrite(STDOUT, "All sample data checks passed.\n");
