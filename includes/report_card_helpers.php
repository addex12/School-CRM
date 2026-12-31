<?php
/**
 * Report card data, analysis and export helpers.
 *
 * Shared by admin/report_card.php and user/report_card.php so the admin and
 * portal report cards use identical calculations and presentation data.
 */

require_once __DIR__ . '/school_helpers.php';

/**
 * Return academic years that have at least one exam, newest first.
 *
 * @param PDO $pdo Shared database connection.
 * @return array<int, string> Academic year labels.
 */
function reportCardAvailableYears(PDO $pdo): array {
    $stmt = $pdo->query("SELECT DISTINCT academic_year FROM exams WHERE academic_year <> '' ORDER BY academic_year DESC");
    return array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
}

/**
 * Pick the default academic year, preferring the newest year that has results.
 *
 * @param PDO $pdo Shared database connection.
 * @param array<int, string> $years Academic years that have exams.
 * @return string Default academic year (empty when there are no exams).
 */
function reportCardDefaultYear(PDO $pdo, array $years): string {
    if (!$years) {
        return '';
    }
    $stmt = $pdo->query("SELECT DISTINCT e.academic_year
        FROM exams e
        JOIN exam_results er ON er.exam_id = e.id
        WHERE e.academic_year <> ''
        ORDER BY e.academic_year DESC");
    $yearsWithResults = array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
    foreach ($years as $year) {
        if (in_array($year, $yearsWithResults, true)) {
            return $year;
        }
    }
    return (string)$years[0];
}

/**
 * Return terms that have exams for the given academic year, earliest first.
 *
 * @param PDO $pdo Shared database connection.
 * @param string $academicYear Academic year label.
 * @return array<int, string> Term labels.
 */
function reportCardAvailableTerms(PDO $pdo, string $academicYear): array {
    if ($academicYear === '') {
        return [];
    }
    $stmt = $pdo->prepare("SELECT term, MIN(COALESCE(exam_date, '9999-12-31')) AS first_exam_date
        FROM exams
        WHERE academic_year = ? AND term <> ''
        GROUP BY term
        ORDER BY first_exam_date ASC, term ASC");
    $stmt->execute([$academicYear]);
    return array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
}

/**
 * Read a scalar query string value as a trimmed string.
 *
 * @param array<string, mixed> $query Request query array (usually $_GET).
 * @param string $key Query parameter name.
 * @return string Safe trimmed value, or an empty string.
 */
function reportCardQueryString(array $query, string $key): string {
    $value = $query[$key] ?? null;
    return is_scalar($value) ? trim((string)$value) : '';
}

/**
 * Read a scalar query string value as a non-negative integer.
 *
 * @param array<string, mixed> $query Request query array (usually $_GET).
 * @param string $key Query parameter name.
 * @return int Safe non-negative integer.
 */
function reportCardQueryInt(array $query, string $key): int {
    $value = $query[$key] ?? null;
    return is_scalar($value) ? max(0, (int)$value) : 0;
}

/**
 * Validate the academic year and term filters against available exams.
 *
 * @param PDO $pdo Shared database connection.
 * @param array<string, mixed> $query Request query array (usually $_GET).
 * @return array{year: string, term: string, years: array<int, string>, terms: array<int, string>}
 */
function reportCardResolveFilters(PDO $pdo, array $query): array {
    $years = reportCardAvailableYears($pdo);
    $year = reportCardQueryString($query, 'academic_year');
    if ($year === '' || !in_array($year, $years, true)) {
        $year = reportCardDefaultYear($pdo, $years);
    }
    $terms = $year !== '' ? reportCardAvailableTerms($pdo, $year) : [];
    $term = reportCardQueryString($query, 'term');
    if ($term === 'all' || $term === 'All terms' || !in_array($term, $terms, true)) {
        $term = '';
    }
    return ['year' => $year, 'term' => $term, 'years' => $years, 'terms' => $terms];
}

/**
 * Return the class ids assigned to a teacher account.
 *
 * @param PDO $pdo Shared database connection.
 * @param int $userId Teacher user id.
 * @return array<int, int> Assigned class ids.
 */
function reportCardTeacherClassIds(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare("SELECT DISTINCT cs.class_id
        FROM class_subjects cs
        JOIN teachers t ON t.id = cs.teacher_id
        WHERE t.user_id = ?");
    $stmt->execute([$userId]);
    return array_values(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
}

/**
 * Return the student rows a portal user is allowed to view.
 *
 * Admins see every student, teachers see students in their assigned classes,
 * parents see linked children and students see only themselves.
 *
 * @param PDO $pdo Shared database connection.
 * @param int $roleId Current role id.
 * @param int $userId Current user id.
 * @return array<int, array<string, mixed>> Student rows shaped like schoolStudents().
 */
function reportCardAccessibleStudents(PDO $pdo, int $roleId, int $userId): array {
    if ($roleId === 1) {
        return schoolStudents($pdo);
    }
    if ($roleId === 2) {
        $classIds = reportCardTeacherClassIds($pdo, $userId);
        if (!$classIds) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($classIds), '?'));
        $stmt = $pdo->prepare("SELECT s.id AS student_id, s.user_id, s.class_id, s.section_id, s.enrollment_no, s.status,
                s.date_of_birth, s.gender, s.address, u.username, u.email, c.class_name, sec.section_name
            FROM students s
            JOIN users u ON u.id = s.user_id
            LEFT JOIN classes c ON c.id = s.class_id
            LEFT JOIN sections sec ON sec.id = s.section_id
            WHERE s.class_id IN ($placeholders)
            ORDER BY u.username");
        $stmt->execute($classIds);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    $studentIds = schoolStudentIdsForUser($pdo, $userId, $roleId);
    if (!$studentIds) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
    $stmt = $pdo->prepare("SELECT s.id AS student_id, s.user_id, s.class_id, s.section_id, s.enrollment_no, s.status,
            s.date_of_birth, s.gender, s.address, u.username, u.email, c.class_name, sec.section_name
        FROM students s
        JOIN users u ON u.id = s.user_id
        LEFT JOIN classes c ON c.id = s.class_id
        LEFT JOIN sections sec ON sec.id = s.section_id
        WHERE s.id IN ($placeholders)
        ORDER BY u.username");
    $stmt->execute($studentIds);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Return the friendly empty-state message for a portal role.
 *
 * @param int $roleId Current role id.
 * @return string Empty-state message.
 */
function reportCardEmptyMessage(int $roleId): string {
    if ($roleId === 2) {
        return 'No classes or students are assigned to your teacher account yet. Ask an administrator to assign your classes on the Subjects page.';
    }
    if ($roleId === 3) {
        return 'No children are linked to your parent account yet. Please contact the school administrator.';
    }
    if ($roleId === 4) {
        return 'No student profile is linked to your account yet. Please contact the school administrator.';
    }
    return 'No students are available for your account.';
}

/**
 * Convert raw marks into a percentage of the exam maximum.
 *
 * @param mixed $marksObtained Marks obtained.
 * @param mixed $maxMarks Maximum marks for the exam.
 * @return float Percentage score (0-100+).
 */
function reportCardPercentage($marksObtained, $maxMarks): float {
    $maximum = (float)$maxMarks;
    if ($maximum <= 0.0) {
        $maximum = 100.0;
    }
    return ((float)$marksObtained / $maximum) * 100.0;
}

/**
 * Fetch and normalise a student's exam results within the selected period.
 *
 * @param PDO $pdo Shared database connection.
 * @param int $studentId Student id.
 * @param string $academicYear Academic year filter (empty for all).
 * @param string $term Term filter (empty for all terms).
 * @return array<int, array<string, mixed>> Normalised result rows in exam order.
 */
function reportCardResults(PDO $pdo, int $studentId, string $academicYear, string $term): array {
    $sql = "SELECT er.id, er.exam_id, er.marks_obtained, er.remarks,
            e.exam_name, e.exam_type, e.exam_date, e.term, e.academic_year, e.max_marks,
            e.subject_id, sub.subject_name, sub.subject_code
        FROM exam_results er
        JOIN exams e ON e.id = er.exam_id
        LEFT JOIN subjects sub ON sub.id = e.subject_id
        WHERE er.student_id = ? AND er.marks_obtained IS NOT NULL";
    $params = [$studentId];
    if ($academicYear !== '') {
        $sql .= " AND e.academic_year = ?";
        $params[] = $academicYear;
    }
    if ($term !== '') {
        $sql .= " AND e.term = ?";
        $params[] = $term;
    }
    $sql .= " ORDER BY COALESCE(e.exam_date, '9999-12-31') ASC, e.id ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $percentage = reportCardPercentage($row['marks_obtained'], $row['max_marks']);
        $row['percentage'] = $percentage;
        $row['grade'] = schoolGrade($percentage);
        $row['subject_id'] = (int)($row['subject_id'] ?? 0);
        $row['subject_name'] = trim((string)($row['subject_name'] ?? '')) ?: 'General';
        $row['subject_code'] = (string)($row['subject_code'] ?? '');
        $row['exam_name'] = trim((string)($row['exam_name'] ?? '')) ?: ('Exam #' . (int)$row['exam_id']);
        $results[] = $row;
    }
    return $results;
}

/**
 * Fetch all class peers' results for a set of exam ids (the peer comparison set).
 *
 * @param PDO $pdo Shared database connection.
 * @param array<int, int|string> $examIds Exam ids included in the report.
 * @return array<int, array<string, mixed>> Normalised peer result rows.
 */
function reportCardPeerResults(PDO $pdo, array $examIds): array {
    $cleanIds = [];
    foreach ($examIds as $examId) {
        $value = (int)$examId;
        if ($value > 0) {
            $cleanIds[$value] = $value;
        }
    }
    if (!$cleanIds) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
    $stmt = $pdo->prepare("SELECT er.student_id, er.exam_id, er.marks_obtained, e.max_marks, e.subject_id
        FROM exam_results er
        JOIN exams e ON e.id = er.exam_id
        WHERE er.marks_obtained IS NOT NULL AND er.exam_id IN ($placeholders)");
    $stmt->execute(array_values($cleanIds));
    $peers = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $peers[] = [
            'student_id' => (int)$row['student_id'],
            'exam_id' => (int)$row['exam_id'],
            'subject_id' => (int)($row['subject_id'] ?? 0),
            'percentage' => reportCardPercentage($row['marks_obtained'], $row['max_marks']),
        ];
    }
    return $peers;
}

/**
 * Aggregate a student's subject averages alongside the class averages.
 *
 * @param array<int, array<string, mixed>> $results Student result rows.
 * @param array<int, array<string, mixed>> $peerResults Peer result rows for the same exams.
 * @return array<int, array<string, mixed>> Subject rows sorted by subject name.
 */
function reportCardSubjectSummary(array $results, array $peerResults): array {
    $studentGroups = [];
    $peerGroups = [];
    foreach ($results as $row) {
        $subjectId = (int)($row['subject_id'] ?? 0);
        $studentGroups[$subjectId]['name'] = (string)$row['subject_name'];
        $studentGroups[$subjectId]['code'] = (string)($row['subject_code'] ?? '');
        $studentGroups[$subjectId]['percentages'][] = (float)$row['percentage'];
    }
    foreach ($peerResults as $row) {
        $peerGroups[(int)$row['subject_id']][] = (float)$row['percentage'];
    }
    $subjects = [];
    foreach ($studentGroups as $subjectId => $group) {
        $percentages = $group['percentages'];
        $average = array_sum($percentages) / count($percentages);
        $classAverage = isset($peerGroups[$subjectId]) && $peerGroups[$subjectId]
            ? array_sum($peerGroups[$subjectId]) / count($peerGroups[$subjectId])
            : null;
        $subjects[] = [
            'subject_id' => (int)$subjectId,
            'subject_name' => $group['name'],
            'subject_code' => $group['code'],
            'exams' => count($percentages),
            'average' => $average,
            'grade' => schoolGrade($average),
            'class_average' => $classAverage,
            'difference' => $classAverage !== null ? $average - $classAverage : null,
        ];
    }
    usort($subjects, function (array $first, array $second): int {
        return strcasecmp($first['subject_name'], $second['subject_name']);
    });
    return $subjects;
}

/**
 * Build the chronological exam progress rows, including class averages.
 *
 * @param array<int, array<string, mixed>> $results Student result rows in exam order.
 * @param array<int, array<string, mixed>> $peerResults Peer result rows for the same exams.
 * @return array<int, array<string, mixed>> Progress rows in exam order.
 */
function reportCardExamProgress(array $results, array $peerResults): array {
    $peerByExam = [];
    foreach ($peerResults as $row) {
        $peerByExam[(int)$row['exam_id']][] = (float)$row['percentage'];
    }
    $progress = [];
    foreach ($results as $row) {
        $examId = (int)$row['exam_id'];
        $classAverage = isset($peerByExam[$examId]) && $peerByExam[$examId]
            ? array_sum($peerByExam[$examId]) / count($peerByExam[$examId])
            : null;
        $dateLabel = '';
        $examDate = (string)($row['exam_date'] ?? '');
        if ($examDate !== '') {
            $timestamp = strtotime($examDate);
            if ($timestamp !== false) {
                $dateLabel = date('d M', $timestamp);
            }
        }
        $examName = (string)$row['exam_name'];
        $progress[] = [
            'exam_id' => $examId,
            'label' => $examName . ($dateLabel !== '' ? ' (' . $dateLabel . ')' : ''),
            'exam_name' => $examName,
            'subject_name' => (string)$row['subject_name'],
            'exam_date' => $examDate,
            'percentage' => (float)$row['percentage'],
            'grade' => (string)$row['grade'],
            'class_average' => $classAverage,
        ];
    }
    return $progress;
}

/**
 * Rank the student's average against every peer with results for the same exams.
 *
 * @param array<int, array<string, mixed>> $peerResults Peer result rows.
 * @param float|null $ownAverage The student's overall average for the period.
 * @return array{rank: int|null, class_size: int, class_average: float|null}
 */
function reportCardRanking(array $peerResults, ?float $ownAverage): array {
    $byStudent = [];
    $allPercentages = [];
    foreach ($peerResults as $row) {
        $percentage = (float)$row['percentage'];
        $byStudent[(int)$row['student_id']][] = $percentage;
        $allPercentages[] = $percentage;
    }
    $studentAverages = [];
    foreach ($byStudent as $studentId => $percentages) {
        $studentAverages[$studentId] = array_sum($percentages) / count($percentages);
    }
    $classAverage = $allPercentages ? array_sum($allPercentages) / count($allPercentages) : null;
    $rank = null;
    if ($ownAverage !== null && $studentAverages) {
        $rank = 1;
        foreach ($studentAverages as $average) {
            if ($average > $ownAverage + 0.0001) {
                $rank++;
            }
        }
    }
    return [
        'rank' => $rank,
        'class_size' => count($studentAverages),
        'class_average' => $classAverage,
    ];
}

/**
 * Analyse the progress rows into a direction of travel.
 *
 * The earlier half of the exams is compared with the most recent half.
 *
 * @param array<int, array<string, mixed>> $progress Progress rows in exam order.
 * @return array<string, mixed> Trend details.
 */
function reportCardTrend(array $progress): array {
    $percentages = [];
    foreach ($progress as $item) {
        $percentages[] = (float)$item['percentage'];
    }
    $count = count($percentages);
    $trend = [
        'direction' => 'insufficient',
        'exam_count' => $count,
        'early_average' => null,
        'late_average' => null,
        'delta' => null,
        'first' => null,
        'last' => null,
        'change' => null,
    ];
    if ($count === 0) {
        return $trend;
    }
    $trend['first'] = $percentages[0];
    $trend['last'] = $percentages[$count - 1];
    $trend['change'] = $trend['last'] - $trend['first'];
    if ($count < 2) {
        return $trend;
    }
    $half = intdiv($count, 2);
    $early = array_slice($percentages, 0, $half);
    $late = array_slice($percentages, $count - $half);
    $earlyAverage = array_sum($early) / count($early);
    $lateAverage = array_sum($late) / count($late);
    $delta = $lateAverage - $earlyAverage;
    $trend['early_average'] = $earlyAverage;
    $trend['late_average'] = $lateAverage;
    $trend['delta'] = $delta;
    if ($delta >= 3.0) {
        $trend['direction'] = 'improving';
    } elseif ($delta <= -3.0) {
        $trend['direction'] = 'declining';
    } else {
        $trend['direction'] = 'stable';
    }
    return $trend;
}

/**
 * Summarise a student's attendance for an academic year.
 *
 * @param PDO $pdo Shared database connection.
 * @param int $studentId Student id.
 * @param string $academicYear Academic year label.
 * @return array<string, mixed> Attendance counts, rate and year date range.
 */
function reportCardAttendance(PDO $pdo, int $studentId, string $academicYear): array {
    $startDate = '';
    $endDate = '';
    if ($academicYear !== '') {
        $stmt = $pdo->prepare("SELECT start_date, end_date FROM academic_years WHERE name = ? LIMIT 1");
        $stmt->execute([$academicYear]);
        $yearRow = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($yearRow) {
            $startDate = (string)($yearRow['start_date'] ?? '');
            $endDate = (string)($yearRow['end_date'] ?? '');
        }
    }
    $sql = "SELECT status, COUNT(*) AS total FROM attendance WHERE student_id = ?";
    $params = [$studentId];
    if ($startDate !== '' && $endDate !== '') {
        $sql .= " AND attendance_date BETWEEN ? AND ?";
        $params[] = $startDate;
        $params[] = $endDate;
    }
    $sql .= " GROUP BY status";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $counts = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'other' => 0];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $status = (string)$row['status'];
        $total = (int)$row['total'];
        if (isset($counts[$status])) {
            $counts[$status] += $total;
        } else {
            $counts['other'] += $total;
        }
    }
    $records = array_sum($counts);
    $attended = $counts['present'] + $counts['late'] + $counts['excused'];
    return [
        'present' => $counts['present'],
        'absent' => $counts['absent'],
        'late' => $counts['late'],
        'excused' => $counts['excused'],
        'other' => $counts['other'],
        'records' => $records,
        'attended' => $attended,
        'rate' => $records > 0 ? ($attended / $records) * 100.0 : null,
        'year_start' => $startDate,
        'year_end' => $endDate,
    ];
}

/**
 * Build the complete report card dataset for one student and period.
 *
 * @param PDO $pdo Shared database connection.
 * @param int $studentId Student id.
 * @param string $academicYear Academic year filter (empty for all).
 * @param string $term Term filter (empty for all terms).
 * @return array<string, mixed>|null Report data, or null when the student does not exist.
 */
function reportCardBuild(PDO $pdo, int $studentId, string $academicYear, string $term): ?array {
    $profile = schoolStudentProfile($pdo, $studentId);
    if (!$profile) {
        return null;
    }
    $results = reportCardResults($pdo, $studentId, $academicYear, $term);
    $examIds = [];
    foreach ($results as $row) {
        $examIds[(int)$row['exam_id']] = (int)$row['exam_id'];
    }
    $peerResults = $examIds ? reportCardPeerResults($pdo, array_values($examIds)) : [];
    $percentages = [];
    foreach ($results as $row) {
        $percentages[] = (float)$row['percentage'];
    }
    $overallAverage = $percentages ? array_sum($percentages) / count($percentages) : null;
    $progress = reportCardExamProgress($results, $peerResults);
    $report = [
        'student' => $profile,
        'filters' => ['year' => $academicYear, 'term' => $term],
        'results' => $results,
        'subjects' => reportCardSubjectSummary($results, $peerResults),
        'progress' => $progress,
        'overall_average' => $overallAverage,
        'overall_grade' => $overallAverage !== null ? schoolGrade($overallAverage) : null,
        'ranking' => reportCardRanking($peerResults, $overallAverage),
        'trend' => reportCardTrend($progress),
        'attendance' => reportCardAttendance($pdo, $studentId, $academicYear),
    ];
    $report['analysis'] = reportCardAnalysis($report);
    $report['charts'] = reportCardChartData($report);
    return $report;
}

/**
 * Pick the strongest or weakest subject from a subject summary list.
 *
 * @param array<int, array<string, mixed>> $subjects Subject summary rows.
 * @param bool $lowest When true, pick the lowest average instead of the highest.
 * @return array<string, mixed>|null Selected subject row.
 */
function reportCardTopSubject(array $subjects, bool $lowest = false): ?array {
    $selected = null;
    foreach ($subjects as $subject) {
        if ($selected === null) {
            $selected = $subject;
            continue;
        }
        $isBetter = $lowest
            ? $subject['average'] < $selected['average']
            : $subject['average'] > $selected['average'];
        if ($isBetter) {
            $selected = $subject;
        }
    }
    return $selected;
}

/**
 * Return subjects at or above the 75% strength threshold, strongest first.
 *
 * @param array<int, array<string, mixed>> $subjects Subject summary rows.
 * @return array<int, array<string, mixed>> Strength subject rows.
 */
function reportCardStrengths(array $subjects): array {
    $strengths = [];
    foreach ($subjects as $subject) {
        if ((float)$subject['average'] >= 75.0) {
            $strengths[] = $subject;
        }
    }
    usort($strengths, function (array $first, array $second): int {
        return $second['average'] <=> $first['average'];
    });
    return $strengths;
}

/**
 * Return subjects below the 60% passing mark, weakest first.
 *
 * @param array<int, array<string, mixed>> $subjects Subject summary rows.
 * @return array<int, array<string, mixed>> Weak subject rows.
 */
function reportCardWeaknesses(array $subjects): array {
    $weaknesses = [];
    foreach ($subjects as $subject) {
        if ((float)$subject['average'] < 60.0) {
            $weaknesses[] = $subject;
        }
    }
    usort($weaknesses, function (array $first, array $second): int {
        return $first['average'] <=> $second['average'];
    });
    return $weaknesses;
}

/**
 * Return the individual exam results below the 60% passing mark.
 *
 * @param array<int, array<string, mixed>> $results Student result rows.
 * @return array<int, array<string, mixed>> Failed exam rows.
 */
function reportCardFailedExams(array $results): array {
    $failed = [];
    foreach ($results as $row) {
        if ((float)$row['percentage'] < 60.0) {
            $failed[] = [
                'exam_name' => (string)$row['exam_name'],
                'subject_name' => (string)$row['subject_name'],
                'percentage' => (float)$row['percentage'],
            ];
        }
    }
    return $failed;
}

/**
 * Format a subject list as "Name (88.5%), Name (76.0%)".
 *
 * @param array<int, array<string, mixed>> $subjects Subject summary rows.
 * @return string Human-readable subject list.
 */
function reportCardSubjectList(array $subjects): string {
    $items = [];
    foreach ($subjects as $subject) {
        $items[] = $subject['subject_name'] . ' (' . reportCardFormatPercent($subject['average']) . ')';
    }
    return implode(', ', $items);
}

/**
 * Return the "Term, Year" label used in narratives and exports.
 *
 * @param array<string, mixed> $filters Report filters (year, term).
 * @return string Period label.
 */
function reportCardPeriodLabel(array $filters): string {
    $year = trim((string)($filters['year'] ?? ''));
    $term = trim((string)($filters['term'] ?? ''));
    if ($year !== '' && $term !== '') {
        return $term . ', ' . $year;
    }
    if ($year !== '') {
        return $year . ' (all terms)';
    }
    if ($term !== '') {
        return $term;
    }
    return 'all available exams';
}

/**
 * Build the overview paragraph of the report card narrative.
 *
 * @param array<string, mixed> $report Report data.
 * @return string Narrative sentence(s).
 */
function reportCardOverviewNarrative(array $report): string {
    $student = $report['student'];
    $name = trim((string)($student['username'] ?? '')) ?: 'The student';
    $classLabel = trim((string)($student['class_name'] ?? '') . ' ' . (string)($student['section_name'] ?? ''));
    $classText = $classLabel !== '' ? ' in ' . $classLabel : '';
    $period = reportCardPeriodLabel($report['filters']);
    $resultCount = count($report['results']);
    if ($resultCount === 0) {
        return $name . $classText . ' has no published exam results for ' . $period . '.';
    }
    $text = $name . $classText . ' sat ' . $resultCount . ' exam' . ($resultCount === 1 ? '' : 's')
        . ' in ' . $period . ' and achieved an overall average of '
        . reportCardFormatPercent($report['overall_average']) . ' (grade '
        . ($report['overall_grade'] ?? '—') . ').';
    $ranking = $report['ranking'];
    if ($ranking['rank'] !== null && $ranking['class_size'] > 0) {
        $text .= ' Class rank: ' . (int)$ranking['rank'] . ' of ' . (int)$ranking['class_size']
            . ' student' . ($ranking['class_size'] === 1 ? '' : 's') . ' with results';
        if ($ranking['class_average'] !== null) {
            $text .= ', against a class average of ' . reportCardFormatPercent($ranking['class_average']);
        }
        $text .= '.';
    }
    return $text;
}

/**
 * Build the progress trend paragraph of the report card narrative.
 *
 * @param array<string, mixed> $report Report data.
 * @return string Narrative sentence(s).
 */
function reportCardTrendNarrative(array $report): string {
    $trend = $report['trend'];
    if ($trend['exam_count'] === 0) {
        return 'No exam results are available for this period, so no progress trend can be calculated.';
    }
    if ($trend['direction'] === 'insufficient') {
        return 'Only one exam result is available for this period; at least two exams are needed to calculate a progress trend.';
    }
    return 'Progress trend: ' . $trend['direction'] . ' — the average of the earlier exams was '
        . reportCardFormatPercent($trend['early_average']) . ' and the average of the most recent exams was '
        . reportCardFormatPercent($trend['late_average']) . ' (change of '
        . reportCardFormatSigned($trend['delta']) . ' points). The most recent exam result was '
        . reportCardFormatPercent($trend['last']) . ' (first result: ' . reportCardFormatPercent($trend['first']) . ').';
}

/**
 * Build the subject strengths and weaknesses paragraph of the narrative.
 *
 * @param array<int, array<string, mixed>> $strengths Strength subject rows.
 * @param array<int, array<string, mixed>> $weaknesses Weak subject rows.
 * @param array<int, array<string, mixed>> $subjects All subject summary rows.
 * @return string Narrative sentence(s).
 */
function reportCardSubjectNarrative(array $strengths, array $weaknesses, array $subjects): string {
    if (!$subjects) {
        return 'Subject-level analysis is not available because there are no exam results for this period.';
    }
    $parts = [];
    if ($strengths) {
        $parts[] = 'Strongest subject' . (count($strengths) === 1 ? '' : 's')
            . ' (75% or above): ' . reportCardSubjectList($strengths) . '.';
    } else {
        $top = reportCardTopSubject($subjects);
        if ($top !== null) {
            $topText = $top['subject_name'] . ' (' . reportCardFormatPercent($top['average']) . ')';
            if ((float)$top['average'] >= 60.0) {
                $parts[] = 'No subject has reached the 75% strength level yet; the relative best is ' . $topText . '.';
            } else {
                $parts[] = 'No subject has reached the 75% strength level; the highest average is ' . $topText . ', below the 60% pass mark.';
            }
        }
    }
    if ($weaknesses) {
        $parts[] = 'Subject' . (count($weaknesses) === 1 ? '' : 's')
            . ' needing attention (below 60%): ' . reportCardSubjectList($weaknesses) . '.';
    } else {
        $parts[] = 'No subject average is below the 60% pass mark.';
    }
    return implode(' ', $parts);
}

/**
 * Build the attendance paragraph of the report card narrative.
 *
 * @param array<string, mixed> $report Report data.
 * @return string Narrative sentence(s).
 */
function reportCardAttendanceNarrative(array $report): string {
    $attendance = $report['attendance'];
    $year = trim((string)($report['filters']['year'] ?? ''));
    $period = $year !== '' ? ' for ' . $year : '';
    if ($attendance['records'] === 0) {
        return 'No attendance records are available' . $period . '.';
    }
    $text = 'Attendance' . $period . ': ' . reportCardFormatPercent($attendance['rate'])
        . ' across ' . (int)$attendance['records'] . ' record' . ($attendance['records'] === 1 ? '' : 's')
        . ' (' . (int)$attendance['present'] . ' present, ' . (int)$attendance['absent'] . ' absent, '
        . (int)$attendance['late'] . ' late, ' . (int)$attendance['excused'] . ' excused).';
    if ($attendance['rate'] !== null && $attendance['rate'] < 85.0) {
        $text .= ' Attendance is below the 85% target and should be improved.';
    }
    return $text;
}

/**
 * Build the narrative paragraphs for a report card.
 *
 * @param array<string, mixed> $report Report data.
 * @param array<int, array<string, mixed>> $strengths Strength subject rows.
 * @param array<int, array<string, mixed>> $weaknesses Weak subject rows.
 * @return array<int, string> Narrative paragraphs.
 */
function reportCardNarrative(array $report, array $strengths, array $weaknesses): array {
    return [
        reportCardOverviewNarrative($report),
        reportCardTrendNarrative($report),
        reportCardSubjectNarrative($strengths, $weaknesses, $report['subjects']),
        reportCardAttendanceNarrative($report),
    ];
}

/**
 * Build pass/fail insights for the report card.
 *
 * @param array<int, array<string, mixed>> $results Student result rows.
 * @param float|null $overall Overall average.
 * @param array<int, array<string, mixed>> $failedExams Failed exam rows.
 * @return array<int, array{type: string, text: string}> Insight rows.
 */
function reportCardPassInsights(array $results, ?float $overall, array $failedExams): array {
    $insights = [];
    $resultCount = count($results);
    if ($resultCount > 0) {
        if ($failedExams) {
            $failedList = [];
            foreach ($failedExams as $exam) {
                $failedList[] = $exam['exam_name'] . ' (' . reportCardFormatPercent($exam['percentage']) . ')';
            }
            $insights[] = [
                'type' => 'attention',
                'text' => 'Below the 60% pass mark: ' . implode(', ', $failedList)
                    . ' (' . count($failedExams) . ' of ' . $resultCount . ' results).',
            ];
        } elseif ($resultCount === 1) {
            $insights[] = ['type' => 'positive', 'text' => 'The single exam result is at or above the 60% pass mark.'];
        } else {
            $insights[] = ['type' => 'positive', 'text' => 'All ' . $resultCount . ' exam results are at or above the 60% pass mark.'];
        }
    }
    if ($overall !== null && $overall < 60.0) {
        $insights[] = [
            'type' => 'attention',
            'text' => 'Overall average ' . reportCardFormatPercent($overall) . ' is below the 60% pass mark.',
        ];
    }
    return $insights;
}

/**
 * Build the class-comparison insight for the report card.
 *
 * @param float|null $overall Overall average.
 * @param float|null $classAverage Class average.
 * @return array{type: string, text: string}|null Insight row.
 */
function reportCardComparisonInsight(?float $overall, ?float $classAverage): ?array {
    if ($overall === null || $classAverage === null) {
        return null;
    }
    $difference = $overall - $classAverage;
    if ($difference >= 5.0) {
        return [
            'type' => 'positive',
            'text' => 'Overall average is ' . reportCardFormatNumber($difference) . ' points above the class average of '
                . reportCardFormatPercent($classAverage) . '.',
        ];
    }
    if ($difference <= -5.0) {
        return [
            'type' => 'warning',
            'text' => 'Overall average is ' . reportCardFormatNumber(abs($difference)) . ' points below the class average of '
                . reportCardFormatPercent($classAverage) . '.',
        ];
    }
    return [
        'type' => 'info',
        'text' => 'Overall average is in line with the class average of ' . reportCardFormatPercent($classAverage) . '.',
    ];
}

/**
 * Build the progress-trend insight for the report card.
 *
 * @param array<string, mixed> $trend Trend details.
 * @return array{type: string, text: string}|null Insight row.
 */
function reportCardTrendInsight(array $trend): ?array {
    if ($trend['direction'] === 'improving') {
        return [
            'type' => 'positive',
            'text' => 'Marks are improving: the average rose by ' . reportCardFormatNumber($trend['delta'])
                . ' points from the earlier exams to the most recent ones.',
        ];
    }
    if ($trend['direction'] === 'declining') {
        return [
            'type' => 'warning',
            'text' => 'Marks are declining: the average fell by ' . reportCardFormatNumber(abs($trend['delta']))
                . ' points from the earlier exams to the most recent ones.',
        ];
    }
    if ($trend['direction'] === 'stable') {
        return [
            'type' => 'info',
            'text' => 'Marks are stable across the period (change of '
                . reportCardFormatSigned($trend['delta']) . ' points).',
        ];
    }
    return null;
}

/**
 * Build strength, weakness and lowest-subject insights for the report card.
 *
 * @param array<int, array<string, mixed>> $subjects Subject summary rows.
 * @param array<int, array<string, mixed>> $strengths Strength subject rows.
 * @param array<int, array<string, mixed>> $weaknesses Weak subject rows.
 * @return array<int, array{type: string, text: string}> Insight rows.
 */
function reportCardSubjectInsights(array $subjects, array $strengths, array $weaknesses): array {
    $insights = [];
    if ($strengths) {
        $insights[] = [
            'type' => 'positive',
            'text' => 'Strength' . (count($strengths) === 1 ? '' : 's') . ' (75% or above): '
                . reportCardSubjectList($strengths) . '.',
        ];
    } else {
        $top = reportCardTopSubject($subjects);
        if ($top !== null && (float)$top['average'] >= 60.0) {
            $insights[] = [
                'type' => 'info',
                'text' => 'Relative best subject: ' . $top['subject_name']
                    . ' (' . reportCardFormatPercent($top['average']) . ').',
            ];
        }
    }
    if ($weaknesses) {
        $insights[] = [
            'type' => 'warning',
            'text' => 'Needs attention (below 60%): ' . reportCardSubjectList($weaknesses) . '.',
        ];
    } else {
        $lowest = reportCardTopSubject($subjects, true);
        if ($lowest !== null) {
            $insights[] = [
                'type' => 'info',
                'text' => 'Lowest subject average: ' . $lowest['subject_name']
                    . ' (' . reportCardFormatPercent($lowest['average']) . ').',
            ];
        }
    }
    return $insights;
}

/**
 * Build the attendance insight for the report card.
 *
 * @param array<string, mixed> $attendance Attendance summary.
 * @return array{type: string, text: string}|null Insight row.
 */
function reportCardAttendanceInsight(array $attendance): ?array {
    if ($attendance['rate'] === null) {
        return null;
    }
    if ($attendance['rate'] < 85.0) {
        return [
            'type' => 'warning',
            'text' => 'Attendance is ' . reportCardFormatPercent($attendance['rate']) . ', below the 85% target.',
        ];
    }
    if ($attendance['rate'] >= 90.0) {
        return [
            'type' => 'positive',
            'text' => 'Attendance is ' . reportCardFormatPercent($attendance['rate']) . ', meeting the 85% target.',
        ];
    }
    return null;
}

/**
 * Combine every insight group into a single ordered list.
 *
 * @param array<string, mixed> $report Report data.
 * @param array<int, array<string, mixed>> $strengths Strength subject rows.
 * @param array<int, array<string, mixed>> $weaknesses Weak subject rows.
 * @param array<int, array<string, mixed>> $failedExams Failed exam rows.
 * @return array<int, array{type: string, text: string}> Insight rows.
 */
function reportCardInsights(array $report, array $strengths, array $weaknesses, array $failedExams): array {
    $insights = reportCardPassInsights($report['results'], $report['overall_average'], $failedExams);
    $comparison = reportCardComparisonInsight($report['overall_average'], $report['ranking']['class_average']);
    if ($comparison !== null) {
        $insights[] = $comparison;
    }
    $trendInsight = reportCardTrendInsight($report['trend']);
    if ($trendInsight !== null) {
        $insights[] = $trendInsight;
    }
    foreach (reportCardSubjectInsights($report['subjects'], $strengths, $weaknesses) as $insight) {
        $insights[] = $insight;
    }
    $attendanceInsight = reportCardAttendanceInsight($report['attendance']);
    if ($attendanceInsight !== null) {
        $insights[] = $attendanceInsight;
    }
    return $insights;
}

/**
 * Build the analysis block (strengths, weaknesses, narrative and insights).
 *
 * @param array<string, mixed> $report Report data.
 * @return array<string, mixed> Analysis block.
 */
function reportCardAnalysis(array $report): array {
    $strengths = reportCardStrengths($report['subjects']);
    $weaknesses = reportCardWeaknesses($report['subjects']);
    $failedExams = reportCardFailedExams($report['results']);
    return [
        'strengths' => $strengths,
        'weaknesses' => $weaknesses,
        'failed_exams' => $failedExams,
        'exam_count' => count($report['results']),
        'narrative' => reportCardNarrative($report, $strengths, $weaknesses),
        'insights' => reportCardInsights($report, $strengths, $weaknesses, $failedExams),
    ];
}

/**
 * Build the chart payload consumed by the report card Chart.js script.
 *
 * @param array<string, mixed> $report Report data.
 * @return array<string, array<string, mixed>> Chart labels and values.
 */
function reportCardChartData(array $report): array {
    $subjectLabels = [];
    $subjectStudent = [];
    $subjectClass = [];
    foreach ($report['subjects'] as $subject) {
        $subjectLabels[] = (string)$subject['subject_name'];
        $subjectStudent[] = round((float)$subject['average'], 1);
        $subjectClass[] = $subject['class_average'] !== null ? round((float)$subject['class_average'], 1) : null;
    }
    $progressLabels = [];
    $progressStudent = [];
    $progressClass = [];
    foreach ($report['progress'] as $item) {
        $progressLabels[] = (string)$item['label'];
        $progressStudent[] = round((float)$item['percentage'], 1);
        $progressClass[] = $item['class_average'] !== null ? round((float)$item['class_average'], 1) : null;
    }
    $attendance = $report['attendance'];
    $attendanceLabels = ['Present', 'Absent', 'Late', 'Excused'];
    $attendanceValues = [
        (int)$attendance['present'],
        (int)$attendance['absent'],
        (int)$attendance['late'],
        (int)$attendance['excused'],
    ];
    if ((int)$attendance['other'] > 0) {
        $attendanceLabels[] = 'Other';
        $attendanceValues[] = (int)$attendance['other'];
    }
    return [
        'subjects' => ['labels' => $subjectLabels, 'student' => $subjectStudent, 'class' => $subjectClass],
        'progress' => ['labels' => $progressLabels, 'student' => $progressStudent, 'class' => $progressClass],
        'attendance' => ['labels' => $attendanceLabels, 'values' => $attendanceValues],
    ];
}

/**
 * Encode the chart payload as JSON for the report card view.
 *
 * @param array<string, array<string, mixed>> $charts Chart payload.
 * @return string JSON string (never false).
 */
function reportCardChartJson(array $charts): string {
    $json = json_encode($charts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $json === false ? '{}' : $json;
}

/**
 * Format a percentage value for display, using an em dash when missing.
 *
 * @param mixed $value Percentage value or null.
 * @param int $decimals Number of decimal places.
 * @return string Formatted percentage, e.g. "78.8%".
 */
function reportCardFormatPercent($value, int $decimals = 1): string {
    if ($value === null || $value === '') {
        return '—';
    }
    return number_format((float)$value, $decimals) . '%';
}

/**
 * Format a numeric value for display, using an em dash when missing.
 *
 * @param mixed $value Numeric value or null.
 * @param int $decimals Number of decimal places.
 * @return string Formatted number.
 */
function reportCardFormatNumber($value, int $decimals = 1): string {
    if ($value === null || $value === '') {
        return '—';
    }
    return number_format((float)$value, $decimals);
}

/**
 * Format a signed numeric difference (points), using an em dash when missing.
 *
 * @param mixed $value Numeric value or null.
 * @param int $decimals Number of decimal places.
 * @return string Formatted signed number, e.g. "+7.2" or "-2.1".
 */
function reportCardFormatSigned($value, int $decimals = 1): string {
    if ($value === null || $value === '') {
        return '—';
    }
    $number = (float)$value;
    return ($number > 0 ? '+' : '') . number_format($number, $decimals);
}

/**
 * Format marks without trailing zero decimals.
 *
 * @param mixed $value Marks value or null.
 * @return string Formatted marks, e.g. "72" or "72.5".
 */
function reportCardFormatMark($value): string {
    if ($value === null || $value === '') {
        return '—';
    }
    $formatted = number_format((float)$value, 2, '.', '');
    return rtrim(rtrim($formatted, '0'), '.');
}

/**
 * Format a database date as "15 Oct 2026".
 *
 * @param mixed $date Date string or null.
 * @return string Formatted date, or an em dash when invalid.
 */
function reportCardFormatDate($date): string {
    $text = trim((string)($date ?? ''));
    if ($text === '' || $text === '0000-00-00') {
        return '—';
    }
    $timestamp = strtotime($text);
    return $timestamp === false ? $text : date('d M Y', $timestamp);
}

/**
 * Return the display label for a term filter value.
 *
 * @param string $term Term value; empty means all terms.
 * @return string Display label.
 */
function reportCardTermLabel(string $term): string {
    $trimmed = trim($term);
    return $trimmed === '' ? 'All terms' : $trimmed;
}

/**
 * Pick the badge colour class for a letter grade.
 *
 * @param mixed $grade Letter grade.
 * @return string Badge colour class (green, amber or red).
 */
function reportCardGradeBadgeClass($grade): string {
    $letter = strtoupper(trim((string)($grade ?? '')));
    if ($letter === 'F') {
        return 'red';
    }
    if ($letter === 'C' || $letter === 'D') {
        return 'amber';
    }
    return 'green';
}

/**
 * Make a CSV cell safe against spreadsheet formula injection.
 *
 * Numeric cells are returned unchanged so negative differences stay numeric.
 *
 * @param mixed $value Cell value.
 * @return string Safe cell value.
 */
function reportCardCsvCell($value): string {
    if (is_int($value) || is_float($value)) {
        return (string)$value;
    }
    $text = (string)($value ?? '');
    if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $text;
    }
    return $text;
}

/**
 * Build the overview, summary and subject sections of the CSV export.
 *
 * @param array<string, mixed> $report Report data.
 * @return array<int, array<int, mixed>> CSV rows.
 */
function reportCardCsvOverviewRows(array $report): array {
    $student = $report['student'];
    $filters = $report['filters'];
    $ranking = $report['ranking'];
    $attendance = $report['attendance'];
    $classLabel = trim((string)($student['class_name'] ?? '') . ' ' . (string)($student['section_name'] ?? ''));
    $rows = [
        ['Report Card'],
        ['Student', (string)($student['username'] ?? '')],
        ['Email', (string)($student['email'] ?? '')],
        ['Enrollment no', (string)($student['enrollment_no'] ?? '')],
        ['Class', $classLabel],
        ['Academic year', (string)($filters['year'] ?? '')],
        ['Term', reportCardTermLabel((string)($filters['term'] ?? ''))],
        ['Generated at', date('Y-m-d H:i')],
        [],
        ['Summary'],
        ['Overall average (%)', $report['overall_average'] !== null ? round((float)$report['overall_average'], 1) : ''],
        ['Overall grade', (string)($report['overall_grade'] ?? '')],
        ['Class rank', $ranking['rank'] !== null ? (int)$ranking['rank'] . ' of ' . (int)$ranking['class_size'] : ''],
        ['Class average (%)', $ranking['class_average'] !== null ? round((float)$ranking['class_average'], 1) : ''],
        ['Attendance rate (%)', $attendance['rate'] !== null ? round((float)$attendance['rate'], 1) : ''],
        ['Exam results', (int)$report['analysis']['exam_count']],
        ['Results below pass mark', count($report['analysis']['failed_exams'])],
        [],
        ['Subject summary'],
        ['Subject', 'Exams', 'Average (%)', 'Grade', 'Class average (%)', 'Difference (points)'],
    ];
    foreach ($report['subjects'] as $subject) {
        $rows[] = [
            (string)$subject['subject_name'],
            (int)$subject['exams'],
            round((float)$subject['average'], 1),
            (string)$subject['grade'],
            $subject['class_average'] !== null ? round((float)$subject['class_average'], 1) : '',
            $subject['difference'] !== null ? round((float)$subject['difference'], 1) : '',
        ];
    }
    return $rows;
}

/**
 * Build the exam results section of the CSV export.
 *
 * @param array<string, mixed> $report Report data.
 * @return array<int, array<int, mixed>> CSV rows.
 */
function reportCardCsvResultRows(array $report): array {
    $progressByExam = [];
    foreach ($report['progress'] as $item) {
        $progressByExam[(int)$item['exam_id']] = $item['class_average'];
    }
    $rows = [
        ['Exam results'],
        ['Exam', 'Subject', 'Type', 'Term', 'Date', 'Marks', 'Max marks', 'Percentage (%)', 'Grade', 'Class average (%)', 'Remarks'],
    ];
    foreach ($report['results'] as $row) {
        $examId = (int)$row['exam_id'];
        $classAverage = $progressByExam[$examId] ?? null;
        $rows[] = [
            (string)$row['exam_name'],
            (string)$row['subject_name'],
            (string)$row['exam_type'],
            (string)$row['term'],
            reportCardFormatDate($row['exam_date'] ?? ''),
            round((float)$row['marks_obtained'], 2),
            round((float)$row['max_marks'], 2),
            round((float)$row['percentage'], 1),
            (string)$row['grade'],
            $classAverage !== null ? round((float)$classAverage, 1) : '',
            (string)($row['remarks'] ?? ''),
        ];
    }
    return $rows;
}

/**
 * Build the attendance and analysis sections of the CSV export.
 *
 * @param array<string, mixed> $report Report data.
 * @return array<int, array<int, mixed>> CSV rows.
 */
function reportCardCsvAttendanceRows(array $report): array {
    $attendance = $report['attendance'];
    $rows = [
        ['Attendance'],
        ['Status', 'Count'],
        ['Present', (int)$attendance['present']],
        ['Absent', (int)$attendance['absent']],
        ['Late', (int)$attendance['late']],
        ['Excused', (int)$attendance['excused']],
    ];
    if ((int)$attendance['other'] > 0) {
        $rows[] = ['Other', (int)$attendance['other']];
    }
    $rows[] = ['Total records', (int)$attendance['records']];
    $rows[] = ['Attendance rate (%)', $attendance['rate'] !== null ? round((float)$attendance['rate'], 1) : ''];
    $rows[] = [];
    $rows[] = ['Analysis'];
    foreach ($report['analysis']['narrative'] as $paragraph) {
        $rows[] = [(string)$paragraph];
    }
    $rows[] = [];
    $rows[] = ['Insights'];
    foreach ($report['analysis']['insights'] as $insight) {
        $rows[] = [ucfirst((string)$insight['type']), (string)$insight['text']];
    }
    return $rows;
}

/**
 * Build every CSV row for a report card export.
 *
 * @param array<string, mixed> $report Report data.
 * @return array<int, array<int, mixed>> CSV rows.
 */
function reportCardCsvRows(array $report): array {
    return array_merge(
        reportCardCsvOverviewRows($report),
        [[]],
        reportCardCsvResultRows($report),
        [[]],
        reportCardCsvAttendanceRows($report)
    );
}

/**
 * Build a safe CSV download filename for a report card.
 *
 * @param array<string, mixed> $report Report data.
 * @return string Filename ending in .csv.
 */
function reportCardCsvFilename(array $report): string {
    $username = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($report['student']['username'] ?? 'student'));
    $year = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($report['filters']['year'] ?? 'year'));
    $term = (string)($report['filters']['term'] ?? '');
    $termPart = $term !== '' ? preg_replace('/[^A-Za-z0-9_-]+/', '_', $term) : 'all_terms';
    $safeUsername = strtolower(trim((string)$username, '_')) ?: 'student';
    $safeYear = strtolower(trim((string)$year, '_')) ?: 'year';
    $safeTerm = strtolower(trim((string)$termPart, '_')) ?: 'all_terms';
    return 'report_card_' . $safeUsername . '_' . $safeYear . '_' . $safeTerm . '.csv';
}

/**
 * Send the report card CSV download to the browser.
 *
 * The calling page must have already authenticated and authorised the user.
 *
 * @param array<string, mixed> $report Report data.
 * @return void
 */
function reportCardDownloadCsv(array $report): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . reportCardCsvFilename($report) . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    $output = fopen('php://output', 'w');
    if ($output === false) {
        return;
    }
    foreach (reportCardCsvRows($report) as $row) {
        $safeRow = array_map('reportCardCsvCell', $row);
        fputcsv($output, $safeRow);
    }
    fclose($output);
}
