<?php
/**
 * Seed or remove fictional School CRM records in the dedicated demo database.
 * The script is intentionally CLI-only and refuses every database except the
 * explicitly named school_crm_demo database.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line.\n");
}

require_once dirname(__DIR__) . '/includes/school_helpers.php';
require_once dirname(__DIR__) . '/includes/report_card_helpers.php';

const DEMO_EMAIL_DOMAIN = '@schoolcrm-demo.invalid';
const DEMO_FEE_DESCRIPTION = 'DEMO SEED: School-CRM demonstration data';

function demoUsage(): void
{
    echo "Usage: php scripts/demo_data.php --seed|--reset|--verify\n"
        . "Requires DEMO_DB_NAME=school_crm_demo, DEMO_DB_CONFIRM_ISOLATED=YES,\n"
        . "DEMO_DB_HOST, DEMO_DB_USER,\n"
        . "DEMO_DB_PASSWORD (optional), and DEMO_DB_PORT (optional) environment variables.\n";
}

function demoConnect(): PDO
{
    $database = getenv('DEMO_DB_NAME');
    if ($database !== 'school_crm_demo' || getenv('DEMO_DB_CONFIRM_ISOLATED') !== 'YES') {
        throw new RuntimeException(
            'Refusing to connect: DEMO_DB_NAME must be exactly school_crm_demo and '
            . 'DEMO_DB_CONFIRM_ISOLATED must be YES. '
            . 'Use a separate database imported from db.sql and never point this script at production.'
        );
    }

    $host = getenv('DEMO_DB_HOST');
    $user = getenv('DEMO_DB_USER');
    if (!$host || !$user) {
        throw new RuntimeException('Set DEMO_DB_HOST and DEMO_DB_USER for the dedicated demo database.');
    }
    $port = getenv('DEMO_DB_PORT') ?: '3306';
    if (!ctype_digit((string)$port) || (int)$port < 1 || (int)$port > 65535) {
        throw new RuntimeException('DEMO_DB_PORT must be a valid TCP port.');
    }

    return new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $user,
        getenv('DEMO_DB_PASSWORD') ?: '',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}

function demoInsert(PDO $pdo, string $table, array $values): int
{
    $columns = array_keys($values);
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $columns) . '`) VALUES ('
        . implode(',', array_fill(0, count($columns), '?')) . ')';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_values($values));
    return (int)$pdo->lastInsertId();
}

function demoDeleteIds(PDO $pdo, string $table, string $column, array $ids): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return;
    }
    $stmt = $pdo->prepare(
        'DELETE FROM `' . $table . '` WHERE `' . $column . '` IN ('
        . implode(',', array_fill(0, count($ids), '?')) . ')'
    );
    $stmt->execute($ids);
}

function demoUserIds(PDO $pdo): array
{
    return array_map(
        'intval',
        $pdo->query(
            "SELECT id FROM users WHERE LEFT(username, 5) = 'demo_' "
            . "AND email LIKE '%" . DEMO_EMAIL_DOMAIN . "'"
        )->fetchAll(PDO::FETCH_COLUMN)
    );
}

function demoRowsByIds(PDO $pdo, string $sql, array $ids): array
{
    if (!$ids) {
        return [];
    }
    $stmt = $pdo->prepare($sql . implode(',', array_fill(0, count($ids), '?')) . ')');
    $stmt->execute($ids);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function demoCleanup(PDO $pdo): array
{
    $userIds = demoUserIds($pdo);
    if (!$userIds) {
        return ['users' => 0, 'records' => 0];
    }

    $studentIds = array_map('intval', demoRowsByIds(
        $pdo,
        'SELECT id FROM students WHERE user_id IN (',
        $userIds
    ));
    $parentIds = array_map('intval', demoRowsByIds(
        $pdo,
        'SELECT id FROM parents WHERE user_id IN (',
        $userIds
    ));
    $teacherIds = array_map('intval', demoRowsByIds(
        $pdo,
        'SELECT id FROM teachers WHERE user_id IN (',
        $userIds
    ));
    $surveyIds = array_map('intval', demoRowsByIds(
        $pdo,
        'SELECT id FROM surveys WHERE created_by IN (',
        $userIds
    ));
    $ticketIds = array_map('intval', demoRowsByIds(
        $pdo,
        'SELECT id FROM support_tickets WHERE user_id IN (',
        $userIds
    ));
    $examIds = array_map('intval', demoRowsByIds(
        $pdo,
        'SELECT id FROM exams WHERE created_by IN (',
        $userIds
    ));
    $batchIds = array_map('intval', $pdo->query(
        "SELECT id FROM batches WHERE LEFT(name, 10) = 'DEMO-SEED:'"
    )->fetchAll(PDO::FETCH_COLUMN));
    $surveyResponseIds = array_map('intval', demoRowsByIds(
        $pdo,
        'SELECT id FROM survey_responses WHERE survey_id IN (',
        $surveyIds
    ));
    $surveyFieldIds = array_map('intval', demoRowsByIds(
        $pdo,
        'SELECT id FROM survey_fields WHERE survey_id IN (',
        $surveyIds
    ));

    demoDeleteIds($pdo, 'announcement_reads', 'announcement_id', demoRowsByIds(
        $pdo,
        'SELECT id FROM announcements WHERE created_by IN (',
        $userIds
    ));
    demoDeleteIds($pdo, 'announcement_reads', 'user_id', $userIds);
    demoDeleteIds($pdo, 'announcements', 'created_by', $userIds);
    demoDeleteIds($pdo, 'events', 'user_id', $userIds);
    demoDeleteIds($pdo, 'messages', 'sender_id', $userIds);
    demoDeleteIds($pdo, 'messages', 'receiver_id', $userIds);
    demoDeleteIds($pdo, 'inbox', 'sender_id', $userIds);
    demoDeleteIds($pdo, 'inbox', 'receiver_id', $userIds);
    demoDeleteIds($pdo, 'feedback', 'user_id', $userIds);
    demoDeleteIds($pdo, 'ticket_replies', 'ticket_id', $ticketIds);
    demoDeleteIds($pdo, 'ticket_replies', 'user_id', $userIds);
    demoDeleteIds($pdo, 'support_tickets', 'id', $ticketIds);

    demoDeleteIds($pdo, 'response_data', 'response_id', $surveyResponseIds);
    demoDeleteIds($pdo, 'response_data', 'survey_id', $surveyIds);
    demoDeleteIds($pdo, 'survey_responses', 'id', $surveyResponseIds);
    demoDeleteIds($pdo, 'survey_fields', 'id', $surveyFieldIds);
    demoDeleteIds($pdo, 'survey_conditions', 'survey_id', $surveyIds);
    demoDeleteIds($pdo, 'survey_logic', 'survey_id', $surveyIds);
    demoDeleteIds($pdo, 'survey_roles', 'survey_id', $surveyIds);
    demoDeleteIds($pdo, 'surveys', 'id', $surveyIds);

    demoDeleteIds($pdo, 'exam_results', 'exam_id', $examIds);
    demoDeleteIds($pdo, 'exam_results', 'student_id', $studentIds);
    demoDeleteIds($pdo, 'exams', 'id', $examIds);
    demoDeleteIds($pdo, 'attendance', 'student_id', $studentIds);
    demoDeleteIds($pdo, 'attendance', 'marked_by', $userIds);
    demoDeleteIds($pdo, 'fee_payments', 'student_id', $studentIds);
    demoDeleteIds($pdo, 'fee_payments', 'recorded_by', $userIds);
    $pdo->prepare('DELETE FROM fee_structures WHERE description = ?')->execute([DEMO_FEE_DESCRIPTION]);
    demoDeleteIds($pdo, 'enrollments', 'student_id', $studentIds);
    demoDeleteIds($pdo, 'enrollments', 'batch_id', $batchIds);
    demoDeleteIds($pdo, 'student_parents', 'student_id', $studentIds);
    demoDeleteIds($pdo, 'student_parents', 'parent_id', $parentIds);
    demoDeleteIds($pdo, 'class_subjects', 'teacher_id', $teacherIds);

    demoDeleteIds($pdo, 'notifications', 'user_id', $userIds);
    demoDeleteIds($pdo, 'audit_logs', 'user_id', $userIds);
    demoDeleteIds($pdo, 'system_logs', 'user_id', $userIds);
    demoDeleteIds($pdo, 'user_activity', 'user_id', $userIds);
    demoDeleteIds($pdo, 'persistent_tracking', 'user_id', $userIds);
    $pdo->prepare(
        "DELETE FROM knowledge_base WHERE title LIKE 'DEMO-SEED:%'"
    )->execute();
    $pdo->prepare("DELETE FROM batches WHERE LEFT(name, 10) = 'DEMO-SEED:'")->execute();

    demoDeleteIds($pdo, 'teachers', 'user_id', $userIds);
    demoDeleteIds($pdo, 'parents', 'user_id', $userIds);
    demoDeleteIds($pdo, 'students', 'user_id', $userIds);
    demoDeleteIds($pdo, 'users', 'id', $userIds);

    return ['users' => count($userIds), 'records' => 1];
}

function demoRequiredTables(PDO $pdo): void
{
    $required = [
        'users', 'roles', 'students', 'teachers', 'parents', 'student_parents',
        'classes', 'sections', 'subjects', 'class_subjects', 'academic_years',
        'programs', 'batches', 'enrollments', 'attendance', 'exams', 'exam_results',
        'fee_structures', 'fee_payments', 'notifications', 'announcements',
        'announcement_reads', 'events', 'messages', 'inbox', 'feedback',
        'support_tickets', 'ticket_replies', 'knowledge_base', 'audit_logs',
        'system_logs', 'surveys', 'survey_fields', 'survey_roles',
        'survey_responses', 'response_data', 'survey_categories', 'survey_statuses',
        'survey_conditions', 'survey_logic', 'user_activity', 'persistent_tracking',
    ];
    $stmt = $pdo->prepare(
        'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
    );
    $stmt->execute();
    $available = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
    $missing = array_values(array_diff($required, array_keys($available)));
    if ($missing) {
        throw new RuntimeException(
            'Demo database schema is incomplete. Import db.sql and apply database/migrations first. Missing: '
            . implode(', ', $missing)
        );
    }
}

function demoRoleIds(PDO $pdo): array
{
    $roles = $pdo->query('SELECT id, role_name FROM roles')->fetchAll();
    $ids = [];
    foreach ($roles as $role) {
        $ids[(string)$role['role_name']] = (int)$role['id'];
    }
    foreach (['teacher', 'parent', 'student'] as $requiredRole) {
        if (!isset($ids[$requiredRole])) {
            throw new RuntimeException("Required role '{$requiredRole}' is missing from the demo database.");
        }
    }
    return $ids;
}

function demoNewUser(PDO $pdo, int $roleId, string $username, string $first, string $last): int
{
    $email = $username . DEMO_EMAIL_DOMAIN;
    return demoInsert($pdo, 'users', [
        'username' => $username,
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'email' => $email,
        'first_name' => $first,
        'last_name' => $last,
        'role_id' => $roleId,
        'active' => 1,
    ]);
}

function demoDate(DateTimeImmutable $date): string
{
    return $date->format('Y-m-d');
}

function demoSeed(PDO $pdo): array
{
    demoRequiredTables($pdo);
    $roles = demoRoleIds($pdo);
    $classes = $pdo->query('SELECT id, class_name FROM classes ORDER BY class_name')->fetchAll();
    $subjects = $pdo->query('SELECT id, subject_name, subject_code FROM subjects ORDER BY subject_name')->fetchAll();
    if (!$classes || !$subjects) {
        throw new RuntimeException('Configure classes, sections and subjects before generating demo records.');
    }

    $sectionsByClass = [];
    $sectionQuery = $pdo->prepare(
        'SELECT id, section_name FROM sections WHERE class_id = ? ORDER BY section_name'
    );
    foreach ($classes as $class) {
        $sectionQuery->execute([(int)$class['id']]);
        $sectionsByClass[(int)$class['id']] = $sectionQuery->fetchAll();
    }

    $now = new DateTimeImmutable('today');
    $month = (int)$now->format('n');
    $startYear = (int)$now->format('Y') - ($month < 9 ? 1 : 0);
    $academicYear = $startYear . '/' . ($startYear + 1);
    $currentYear = $pdo->query(
        'SELECT name FROM academic_years WHERE is_current = 1 ORDER BY id DESC LIMIT 1'
    )->fetchColumn();
    if (is_string($currentYear) && preg_match('/^(\d{4})\/(\d{4})$/', $currentYear, $match)) {
        $academicYear = $currentYear;
        $startYear = (int)$match[1];
    }
    $yearStart = new DateTimeImmutable($startYear . '-09-01');
    $yearRow = $pdo->prepare('SELECT id FROM academic_years WHERE name = ? LIMIT 1');
    $yearRow->execute([$academicYear]);
    $academicYearId = $yearRow->fetchColumn();
    $academicYearId = $academicYearId === false ? null : (int)$academicYearId;

    $givenNames = [
        'Abel', 'Alem', 'Almaz', 'Betelihem', 'Brook', 'Dawit', 'Eden', 'Elsa',
        'Ephrem', 'Feven', 'Fitsum', 'Hana', 'Hanna', 'Henok', 'Hirut', 'Kalkidan',
        'Kebede', 'Liya', 'Mahi', 'Mekdes', 'Meron', 'Mihret', 'Natnael', 'Rahel',
        'Robel', 'Ruth', 'Samuel', 'Sara', 'Selam', 'Sifan', 'Tewodros', 'Yared',
        'Yonas', 'Yordanos', 'Zelalem', 'Zewditu',
    ];
    $familyNames = [
        'Abebe', 'Alemu', 'Assefa', 'Bekele', 'Demissie', 'Fekadu', 'Getachew',
        'Girma', 'Haile', 'Kebede', 'Lemma', 'Mekonnen', 'Solomon', 'Tadesse',
        'Tesfaye', 'Wolde', 'Yilma', 'Zewde',
    ];
    $teacherFirst = ['Marta', 'Dawit', 'Selamawit', 'Yonas', 'Hana', 'Abebe', 'Rahel', 'Henok', 'Mekdes', 'Samuel', 'Eden', 'Tewodros'];
    $teacherLast = ['Bekele', 'Tadesse', 'Assefa', 'Kebede', 'Tesfaye', 'Mekonnen', 'Girma', 'Solomon', 'Alemu', 'Haile', 'Fekadu', 'Demissie'];

    $teachersBySubject = [];
    $teacherUsers = [];
    foreach ($subjects as $index => $subject) {
        $first = $teacherFirst[$index % count($teacherFirst)];
        $last = $teacherLast[$index % count($teacherLast)];
        $username = sprintf('demo_teacher_%03d', (int)$subject['id']);
        $userId = demoNewUser($pdo, $roles['teacher'], $username, $first, $last);
        $teacherId = demoInsert($pdo, 'teachers', [
            'user_id' => $userId,
            'qualification' => 'B.Ed. ' . $subject['subject_name'],
            'subject_specialization' => $subject['subject_name'],
            'gender' => $index % 2 === 0 ? 'Female' : 'Male',
            'address' => 'Demo Campus, Addis Ababa',
            'status' => 'active',
        ]);
        $teachersBySubject[(int)$subject['id']] = $teacherId;
        $teacherUsers[(int)$subject['id']] = $userId;
    }

    $students = [];
    $studentNo = 0;
    $studentsPerClass = max(3, (int)ceil(36 / count($classes)));
    foreach ($classes as $classIndex => $class) {
        $classId = (int)$class['id'];
        $sections = $sectionsByClass[$classId];
        for ($withinClass = 0; $withinClass < $studentsPerClass; $withinClass++) {
            $studentNo++;
            $first = $givenNames[($studentNo - 1) % count($givenNames)];
            $last = $familyNames[(intdiv($studentNo - 1, count($givenNames)) + $classIndex) % count($familyNames)];
            $username = sprintf('demo_student_%03d', $studentNo);
            $userId = demoNewUser($pdo, $roles['student'], $username, $first, $last);
            $section = $sections ? $sections[$withinClass % count($sections)] : null;
            $gradeNumber = 0;
            if (preg_match('/(\d+)/', (string)$class['class_name'], $match)) {
                $gradeNumber = (int)$match[1];
            }
            $birthYear = (int)$now->format('Y') - max(6, ($gradeNumber ?: 7) + 5);
            $dob = new DateTimeImmutable($birthYear . '-09-15');
            $studentId = demoInsert($pdo, 'students', [
                'user_id' => $userId,
                'class_id' => $classId,
                'section_id' => $section ? (int)$section['id'] : null,
                'enrollment_no' => sprintf('DEMO-%04d', $studentNo),
                'date_of_birth' => demoDate($dob),
                'gender' => $studentNo % 2 === 0 ? 'Female' : 'Male',
                'address' => 'Demo District, Addis Ababa',
                'status' => 'active',
            ]);
            $students[] = [
                'id' => $studentId,
                'user_id' => $userId,
                'class_id' => $classId,
                'section_id' => $section ? (int)$section['id'] : null,
                'class_index' => $classIndex,
                'number' => $studentNo,
            ];
        }
    }
    if (count($students) < 30) {
        throw new RuntimeException('Configured classes produced fewer than 30 students; demo generation stopped.');
    }

    $parents = [];
    $parentCount = (int)ceil(count($students) / 2);
    for ($index = 0; $index < $parentCount; $index++) {
        $first = $givenNames[($index + 7) % count($givenNames)];
        $last = $familyNames[($index + 3) % count($familyNames)];
        $username = sprintf('demo_parent_%03d', $index + 1);
        $userId = demoNewUser($pdo, $roles['parent'], $username, $first, $last);
        $parents[] = demoInsert($pdo, 'parents', [
            'user_id' => $userId,
            'occupation' => ['Accountant', 'Nurse', 'Engineer', 'Teacher', 'Small business owner'][$index % 5],
            'address' => 'Demo District, Addis Ababa',
            'phone' => sprintf('+251911%06d', $index + 1),
        ]);
    }
    $parentLink = $pdo->prepare(
        'INSERT INTO student_parents (student_id, parent_id, relationship) VALUES (?, ?, ?)'
    );
    foreach ($students as $index => $student) {
        $parentLink->execute([$student['id'], $parents[intdiv($index, 2)], $index % 2 === 0 ? 'Mother' : 'Father']);
    }

    $programId = $pdo->query("SELECT id FROM programs WHERE name = 'General Education' LIMIT 1")->fetchColumn();
    $batches = [];
    $batchInsert = $pdo->prepare(
        'INSERT INTO batches (program_id, class_id, section_id, name) VALUES (?, ?, ?, ?)'
    );
    $enrollment = $pdo->prepare(
        'INSERT INTO enrollments (student_id, batch_id, class_id, section_id, academic_year_id, enrollment_date, status) '
        . 'VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($students as $student) {
        $batchKey = $student['class_id'] . ':' . ($student['section_id'] ?? 0);
        if (!isset($batches[$batchKey])) {
            $name = sprintf('DEMO-SEED:%s:%s', $academicYear, $batchKey);
            $batchInsert->execute([
                $programId ?: null,
                $student['class_id'],
                $student['section_id'],
                $name,
            ]);
            $batches[$batchKey] = (int)$pdo->lastInsertId();
        }
        $enrollment->execute([
            $student['id'],
            $batches[$batchKey],
            $student['class_id'],
            $student['section_id'],
            $academicYearId,
            demoDate($yearStart),
            'active',
        ]);
    }

    $classSubject = $pdo->prepare(
        'SELECT id FROM class_subjects WHERE class_id = ? AND subject_id = ? AND academic_year = ? LIMIT 1'
    );
    $classSubjectInsert = $pdo->prepare(
        'INSERT INTO class_subjects (class_id, subject_id, teacher_id, academic_year) VALUES (?, ?, ?, ?)'
    );
    foreach ($classes as $class) {
        foreach ($subjects as $subject) {
            $classSubject->execute([(int)$class['id'], (int)$subject['id'], $academicYear]);
            if (!$classSubject->fetchColumn()) {
                $classSubjectInsert->execute([
                    (int)$class['id'],
                    (int)$subject['id'],
                    $teachersBySubject[(int)$subject['id']],
                    $academicYear,
                ]);
            }
        }
    }

    $examInsert = $pdo->prepare(
        'INSERT INTO exams (exam_name, exam_type, class_id, section_id, subject_id, academic_year, term, exam_date, max_marks, weight, created_by) '
        . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, 100, ?, ?)'
    );
    $resultInsert = $pdo->prepare(
        'INSERT INTO exam_results (exam_id, student_id, marks_obtained, grade, remarks) VALUES (?, ?, ?, ?, ?)'
    );
    $terms = ['Term 1', 'Term 2', 'Term 3'];
    $examTypes = ['Midterm', 'Final'];
    $examCount = 0;
    $resultCount = 0;
    foreach ($classes as $classIndex => $class) {
        $classStudents = array_values(array_filter(
            $students,
            static fn(array $student): bool => $student['class_id'] === (int)$class['id']
        ));
        foreach ($terms as $termIndex => $term) {
            $termStart = $yearStart->modify('+' . ($termIndex * 3) . ' months');
            foreach ($subjects as $subjectIndex => $subject) {
                foreach ($examTypes as $examTypeIndex => $examType) {
                    $targetDate = $termStart->modify('+' . (35 + $examTypeIndex * 25) . ' days');
                    if ($targetDate > $now) {
                        $targetDate = $now;
                    }
                    $examName = sprintf('%s %s — %s %s', $term, $examType, $subject['subject_name'], $class['class_name']);
                    $examInsert->execute([
                        $examName,
                        $examType,
                        (int)$class['id'],
                        null,
                        (int)$subject['id'],
                        $academicYear,
                        $term,
                        demoDate($targetDate),
                        $examType === 'Final' ? 60 : 40,
                        $teacherUsers[(int)$subject['id']],
                    ]);
                    $examId = (int)$pdo->lastInsertId();
                    $examCount++;
                    foreach ($classStudents as $student) {
                        $percent = 52 + (($student['number'] * 7 + $subjectIndex * 11 + $termIndex * 5 + $examTypeIndex * 3) % 48);
                        $marks = round($percent, 2);
                        $grade = schoolGrade($marks);
                        $resultInsert->execute([
                            $examId,
                            $student['id'],
                            $marks,
                            $grade,
                            $marks < 60 ? 'Additional practice recommended.' : 'Good progress.',
                        ]);
                        $resultCount++;
                    }
                }
            }
        }
    }

    $attendInsert = $pdo->prepare(
        'INSERT INTO attendance (student_id, class_id, section_id, attendance_date, status, remarks, marked_by) '
        . 'VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $attendanceCount = 0;
    $attendanceDate = $now->modify('-60 days');
    $schoolDays = 0;
    while ($attendanceDate <= $now) {
        if ((int)$attendanceDate->format('N') <= 5) {
            foreach ($students as $student) {
                $attendanceStatus = ($student['number'] + $schoolDays) % 31 === 0
                    ? 'absent'
                    : ((($student['number'] + $schoolDays) % 17 === 0) ? 'late' : 'present');
                $attendInsert->execute([
                    $student['id'],
                    $student['class_id'],
                    $student['section_id'],
                    demoDate($attendanceDate),
                    $attendanceStatus,
                    $attendanceStatus === 'present' ? null : 'Demo attendance sample',
                    $teacherUsers[(int)$subjects[0]['id']],
                ]);
                $attendanceCount++;
            }
            $schoolDays++;
        }
        $attendanceDate = $attendanceDate->modify('+1 day');
    }

    $feeIds = [];
    $feeInsert = $pdo->prepare(
        'INSERT INTO fee_structures (class_id, fee_name, amount, academic_year, term, due_date, description) '
        . 'VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $paymentInsert = $pdo->prepare(
        'INSERT INTO fee_payments (student_id, fee_structure_id, amount_paid, payment_date, academic_year, method, reference, receipt_no, notes, recorded_by) '
        . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $paymentCount = 0;
    foreach ($classes as $classIndex => $class) {
        foreach (array_slice($terms, 0, 3) as $termIndex => $term) {
            $feeSpecs = [
                ['Tuition', 8500 + ($classIndex * 250) + ($termIndex * 500)],
                ['Learning materials', 1200 + ($classIndex * 25)],
                ['Meals and activities', 2100 + ($termIndex * 100)],
            ];
            foreach ($feeSpecs as [$feeName, $amount]) {
                $feeInsert->execute([
                    (int)$class['id'],
                    'Demo ' . $feeName,
                    $amount,
                    $academicYear,
                    $term,
                    demoDate($now->modify('-' . (7 + $termIndex * 15) . ' days')),
                    DEMO_FEE_DESCRIPTION,
                ]);
                $feeIds[$class['id'] . ':' . $term . ':' . $feeName] = (int)$pdo->lastInsertId();
            }
        }
    }
    foreach ($students as $student) {
        foreach ($terms as $termIndex => $term) {
            foreach (['Tuition', 'Learning materials', 'Meals and activities'] as $feeName) {
                $feeId = $feeIds[$student['class_id'] . ':' . $term . ':' . $feeName];
                $amount = $feeName === 'Tuition'
                    ? 8500 + ($student['class_index'] * 250) + ($termIndex * 500)
                    : ($feeName === 'Learning materials'
                        ? 1200 + ($student['class_index'] * 25)
                        : 2100 + ($termIndex * 100));
                $paid = round($amount * (($student['number'] % 5 === 0) ? 0.45 : 0.72), 2);
                $paymentInsert->execute([
                    $student['id'],
                    $feeId,
                    $paid,
                    demoDate($now->modify('-' . (4 + $termIndex * 8) . ' days')),
                    $academicYear,
                    ['cash', 'bank_transfer', 'telebirr', 'cbe_birr'][$student['number'] % 4],
                    sprintf('DEMO-FEE-%04d-%d', $student['number'], $termIndex + 1),
                    sprintf('DEMO-RCPT-%04d-%d', $student['number'], $termIndex + 1),
                    'Fictional demonstration payment.',
                    $teacherUsers[(int)$subjects[0]['id']],
                ]);
                $paymentCount++;
            }
        }
    }

    $firstTeacher = reset($teacherUsers);
    $announcementIds = [];
    foreach ([
        ['Welcome to the new school year', 'Classes are underway. Please review the academic calendar and contact your teacher with questions.', '2,3,4', 1],
        ['Family learning conference', 'Families are invited to schedule a learning conference with their student’s teacher this month.', '3,4', 0],
        ['Science and reading week', 'Student activities and classroom showcases will take place throughout the week.', '2,3,4', 1],
    ] as $index => [$title, $content, $targetRoles, $public]) {
        $announcementIds[] = demoInsert($pdo, 'announcements', [
            'title' => 'DEMO: ' . $title,
            'content' => $content,
            'created_by' => $firstTeacher,
            'target_roles' => $targetRoles,
            'start_date' => $now->modify('-' . (5 + $index) . ' days')->format('Y-m-d H:i:s'),
            'end_date' => $now->modify('+30 days')->format('Y-m-d H:i:s'),
            'is_public' => $public,
        ]);
    }
    $readInsert = $pdo->prepare('INSERT INTO announcement_reads (announcement_id, user_id) VALUES (?, ?)');
    foreach ($announcementIds as $announcementId) {
        for ($index = 0; $index < min(5, count($students)); $index++) {
            $readInsert->execute([$announcementId, $students[$index]['user_id']]);
        }
    }

    $eventInsert = $pdo->prepare(
        'INSERT INTO events (user_id, title, description, start_date, end_date) VALUES (?, ?, ?, ?, ?)'
    );
    foreach ([
        ['Family Open House', 'Meet teachers and explore learning spaces.', 3],
        ['Student Science Showcase', 'Student project demonstrations and science activities.', 14],
        ['Community Reading Morning', 'Families are welcome to read with students.', 22],
    ] as [$title, $description, $daysAhead]) {
        $start = $now->modify('+' . $daysAhead . ' days')->setTime(9, 0);
        $eventInsert->execute([
            $firstTeacher,
            'DEMO: ' . $title,
            $description,
            $start->format('Y-m-d H:i:s'),
            $start->modify('+2 hours')->format('Y-m-d H:i:s'),
        ]);
    }

    $messageRows = $pdo->prepare(
        'INSERT INTO messages (sender_id, receiver_id, subject, content, sent_at, is_read) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $inboxRows = $pdo->prepare(
        'INSERT INTO inbox (sender_id, receiver_id, subject, body, created_at) VALUES (?, ?, ?, ?, ?)'
    );
    $notificationInsert = $pdo->prepare(
        'INSERT INTO notifications (user_id, title, message, type, link, read_at) VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($students as $index => $student) {
        $parentUserId = (int)$pdo->query(
            'SELECT user_id FROM parents WHERE id = ' . (int)$parents[intdiv($index, 2)]
        )->fetchColumn();
        $messageDate = $now->modify('-' . ($index % 10 + 1) . ' days')->format('Y-m-d H:i:s');
        $messageRows->execute([
            $parentUserId,
            $student['user_id'],
            'Learning update',
            'A fictional sample update about classroom participation and learning goals.',
            $messageDate,
            $index % 2,
        ]);
        $inboxRows->execute([
            $student['user_id'],
            $parentUserId,
            'School message',
            'Please see the recent learning update in the student portal.',
            $messageDate,
        ]);
        $notificationInsert->execute([
            $student['user_id'],
            $index % 2 === 0 ? 'Assessment results published' : 'Attendance recorded',
            $index % 2 === 0 ? 'New demonstration assessment results are available.' : 'Your demonstration attendance record has been updated.',
            $index % 2 === 0 ? 'success' : 'info',
            '../user/results.php',
            $index % 3 === 0 ? null : $messageDate,
        ]);
    }

    $ticketIds = [];
    foreach ([
        ['How can I see my child’s report card?', 'I would like help finding term results in the parent portal.', 'low', 'open'],
        ['Question about tuition balance', 'Could you explain the remaining balance shown for this term?', 'medium', 'in_progress'],
        ['Unable to view attendance summary', 'The attendance page does not show the current month on my phone.', 'high', 'on_hold'],
        ['Thank you for the family conference', 'The conference booking question has been answered.', 'low', 'resolved'],
    ] as $index => [$subject, $message, $priority, $status]) {
        $student = $students[$index];
        $ticketIds[] = demoInsert($pdo, 'support_tickets', [
            'user_id' => $student['user_id'],
            'ticket_number' => sprintf('DEMO-%04d', $index + 1),
            'subject' => 'DEMO: ' . $subject,
            'message' => $message,
            'priority' => $priority,
            'status' => $status,
        ]);
    }
    $ticketReply = $pdo->prepare('INSERT INTO ticket_replies (ticket_id, user_id, message) VALUES (?, ?, ?)');
    foreach ($ticketIds as $index => $ticketId) {
        $ticketReply->execute([
            $ticketId,
            $teacherUsers[(int)$subjects[$index % count($subjects)]['id']],
            'Demo support reply: the school team is reviewing this request.',
        ]);
    }
    foreach ([
        ['DEMO-SEED: Using the parent portal', 'Check the parent portal for report cards, attendance, and fee summaries. This article contains fictional demonstration guidance.'],
        ['DEMO-SEED: Understanding term results', 'Term results list marks by subject. Report-card averages and class ranking are calculated from the published results.'],
    ] as [$title, $content]) {
        demoInsert($pdo, 'knowledge_base', ['title' => $title, 'content' => $content]);
    }

    $feedbackInsert = $pdo->prepare(
        'INSERT INTO feedback (user_id, subject, message, rating, admin_reply, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ([
        ['General', 'The parent portal is easy to navigate.', 5, 'Thank you for your feedback.', 'resolved'],
        ['Technical Request', 'The attendance summary could use a date filter.', 3, null, 'open'],
        ['Fee Request', 'The payment receipt is helpful.', 4, 'We are glad it is useful.', 'in_progress'],
    ] as $index => [$subject, $message, $rating, $reply, $status]) {
        $feedbackInsert->execute([
            $students[$index]['user_id'],
            'DEMO: ' . $subject,
            $message,
            $rating,
            $reply,
            $status,
            $now->modify('-' . ($index + 2) . ' days')->format('Y-m-d H:i:s'),
        ]);
    }

    $categoryId = $pdo->query('SELECT id FROM survey_categories ORDER BY id LIMIT 1')->fetchColumn();
    $statusId = $pdo->query("SELECT id FROM survey_statuses WHERE status = 'active' ORDER BY id LIMIT 1")->fetchColumn();
    $surveySpecs = [
        [
            'title' => 'DEMO: Family communication survey',
            'description' => 'Fictional feedback on school communication and family engagement.',
            'role' => $roles['parent'],
            'fields' => [
                ['rating', 'How satisfied are you with school updates?', 'satisfaction', '["1","2","3","4","5"]'],
                ['textarea', 'What would help your family?', 'suggestion', '[]'],
            ],
        ],
        [
            'title' => 'DEMO: Teaching resources survey',
            'description' => 'Fictional teacher feedback about classroom resources.',
            'role' => $roles['teacher'],
            'fields' => [
                ['radio', 'How supported do you feel?', 'support', '["Very supported","Supported","Neutral","Need help"]'],
                ['textarea', 'Which resource would be most useful?', 'resource', '[]'],
            ],
        ],
    ];
    $surveyCount = 0;
    foreach ($surveySpecs as $surveyIndex => $spec) {
        $surveyId = demoInsert($pdo, 'surveys', [
            'title' => $spec['title'],
            'description' => $spec['description'],
            'category_id' => $categoryId ?: null,
            'status' => $statusId ?: null,
            'created_by' => $firstTeacher,
            'starts_at' => $now->modify('-14 days')->format('Y-m-d H:i:s'),
            'ends_at' => $now->modify('+30 days')->format('Y-m-d H:i:s'),
            'is_anonymous' => 0,
            'is_active' => 1,
            'is_public' => 0,
        ]);
        demoInsert($pdo, 'survey_roles', ['survey_id' => $surveyId, 'role_id' => $spec['role']]);
        $fieldIds = [];
        foreach ($spec['fields'] as $fieldIndex => [$type, $label, $name, $options]) {
            $fieldIds[] = demoInsert($pdo, 'survey_fields', [
                'survey_id' => $surveyId,
                'field_type' => $type,
                'field_label' => $label,
                'field_name' => $name,
                'field_options' => $options,
                'is_required' => 1,
                'display_order' => $fieldIndex,
            ]);
        }
        $respondents = $surveyIndex === 0 ? $parents : array_values($teacherUsers);
        foreach (array_slice($respondents, 0, 6) as $respondentIndex => $userOrParentId) {
            $respondentId = $surveyIndex === 0
                ? (int)$pdo->query('SELECT user_id FROM parents WHERE id = ' . (int)$userOrParentId)->fetchColumn()
                : (int)$userOrParentId;
            $answerValues = $surveyIndex === 0
                ? [(string)(3 + ($respondentIndex % 3)), 'More regular progress updates would be helpful.']
                : [['Very supported', 'Supported', 'Neutral'][$respondentIndex % 3], 'Shared lesson resources and reading materials.'];
            $answers = [];
            foreach ($fieldIds as $fieldIndex => $fieldId) {
                $answers[(string)$fieldId] = $answerValues[$fieldIndex];
            }
            $responseId = demoInsert($pdo, 'survey_responses', [
                'survey_id' => $surveyId,
                'user_id' => $respondentId,
                'email' => null,
                'submitted_at' => $now->modify('-' . ($respondentIndex + 1) . ' days')->format('Y-m-d H:i:s'),
                'answers' => json_encode($answers, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            foreach ($fieldIds as $fieldIndex => $fieldId) {
                demoInsert($pdo, 'response_data', [
                    'response_id' => $responseId,
                    'survey_id' => $surveyId,
                    'field_id' => $fieldId,
                    'field_value' => is_array($answerValues[$fieldIndex])
                        ? json_encode($answerValues[$fieldIndex], JSON_THROW_ON_ERROR)
                        : $answerValues[$fieldIndex],
                ]);
            }
        }
        $surveyCount++;
    }

    $auditInsert = $pdo->prepare(
        'INSERT INTO audit_logs (user_id, action, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?)'
    );
    $systemLogInsert = $pdo->prepare(
        'INSERT INTO system_logs (user_id, action, description, ip_address, created_at) VALUES (?, ?, ?, ?, ?)'
    );
    foreach ([
        ['Demo dataset generated', 'Created fictional academic sample records.', '127.0.0.1'],
        ['Demo report cards checked', 'Verified term report calculations for generated students.', '127.0.0.1'],
    ] as [$action, $details, $ip]) {
        $createdAt = $now->format('Y-m-d H:i:s');
        $auditInsert->execute([$firstTeacher, 'DEMO: ' . $action, $details, $ip, $createdAt]);
        $systemLogInsert->execute([$firstTeacher, 'DEMO: ' . $action, $details, $ip, $createdAt]);
    }

    $verifiedReports = 0;
    foreach ($students as $student) {
        foreach ($terms as $term) {
            $report = reportCardBuild($pdo, $student['id'], $academicYear, $term);
            $expectedMarks = count($subjects) * count($examTypes);
            if (!$report || count($report['results']) !== $expectedMarks || $report['overall_average'] === null) {
                throw new RuntimeException(
                    'Report-card verification failed for student ' . $student['id'] . ' (' . $term . ').'
                );
            }
            $verifiedReports++;
        }
    }

    return [
        'students' => count($students),
        'parents' => count($parents),
        'teachers' => count($teachersBySubject),
        'subjects' => count($subjects),
        'classes' => count($classes),
        'exams' => $examCount,
        'results' => $resultCount,
        'attendance' => $attendanceCount,
        'fees' => count($feeIds),
        'payments' => $paymentCount,
        'surveys' => $surveyCount,
        'reports' => $verifiedReports,
        'academic_year' => $academicYear,
    ];
}

$action = $argv[1] ?? '';
if ($action === '--help' || $action === '-h') {
    demoUsage();
    exit(0);
}
if (!in_array($action, ['--seed', '--reset', '--verify'], true)) {
    demoUsage();
    exit(2);
}

try {
    $pdo = demoConnect();
    demoRequiredTables($pdo);

    if ($action === '--verify') {
        $users = demoUserIds($pdo);
        $students = (int)$pdo->query(
            "SELECT COUNT(*) FROM students s JOIN users u ON u.id=s.user_id "
            . "WHERE LEFT(u.username, 5)='demo_' AND u.email LIKE '%" . DEMO_EMAIL_DOMAIN . "'"
        )->fetchColumn();
        $exams = (int)$pdo->query(
            "SELECT COUNT(*) FROM exams WHERE exam_name LIKE 'Term % % — %' AND created_by IN ("
            . ($users ? implode(',', $users) : '0') . ')'
        )->fetchColumn();
        if ($students < 30 || $exams === 0) {
            throw new RuntimeException("Demo verification failed: found {$students} students and {$exams} exams.");
        }
        echo "Demo verification passed: {$students} students, {$exams} exams, "
            . count($users) . " generated portal accounts.\n";
        exit(0);
    }

    $pdo->beginTransaction();
    $removed = demoCleanup($pdo);
    if ($action === '--reset') {
        $pdo->commit();
        echo "Removed {$removed['users']} generated demo users and their generated records.\n";
        exit(0);
    }

    $summary = demoSeed($pdo);
    $pdo->commit();
    echo "Demo dataset created and report cards verified:\n";
    foreach ($summary as $label => $count) {
        echo '  ' . str_replace('_', ' ', ucfirst($label)) . ': ' . $count . "\n";
    }
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Demo data operation failed: ' . $error->getMessage() . "\n");
    exit(1);
}
