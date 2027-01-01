<?php
/**
 * School CRM — full showcase sample-data generator.
 *
 * Builds a realistic, repeatable demonstration school:
 *   - 60 students across Grade 1–12 (5 per class, every section populated)
 *   - 12 teachers, one specialist per subject, teaching every grade
 *   - 34 parents, every student linked to at least one guardian
 *   - 12 subjects × 3 terms of exam results for every student
 *   - attendance for recent school days, fee structures and payments
 *
 * The seeder is additive and idempotent: existing records are preserved and
 * re-running adds only missing demo rows (matched by stable keys).
 *
 * Usage:
 *   require_once __DIR__ . '/includes/demo_data_engine.php';
 *   $result = demoDataSeed($pdo);
 *
 * CLI: php scripts/seed_demo_data.php
 * Web: Admin → Settings → Sample Data
 */

if (!function_exists('demoDataPassword')) {
    /**
     * Read the demo-only account password from the environment.
     */
    function demoDataPassword(): string {
        $password = getenv('DEMO_DATA_PASSWORD');
        if (!is_string($password) || strlen($password) < 16) {
            throw new RuntimeException('Set DEMO_DATA_PASSWORD to a demo-only password of at least 16 characters.');
        }
        return $password;
    }
}

if (!function_exists('demoDataAssertDemoEnvironment')) {
    /**
     * Require an explicit opt-in and exact database-name match before seeding.
     */
    function demoDataIsEnabled(): bool {
        return getenv('DEMO_DATA_ENABLED') === '1';
    }

    function demoDataProductionOverrideEnabled(): bool {
        return getenv('DEMO_DATA_ALLOW_PRODUCTION') === '1';
    }

    function demoDataAssertDemoEnvironment(PDO $pdo, bool $requirePassword = true): void {
        if (!demoDataIsEnabled()) {
            throw new RuntimeException('Sample-data loading is disabled. Explicitly enable it only for an authorized target.');
        }

        $expectedDatabase = trim((string)getenv('DEMO_DATABASE_NAME'));
        $isDemoDatabase = preg_match('/(?:^|[_-])demo(?:$|[_-])/i', $expectedDatabase) === 1;
        if ($expectedDatabase === '' || (!$isDemoDatabase && !demoDataProductionOverrideEnabled())) {
            throw new RuntimeException(
                'DEMO_DATABASE_NAME must identify a demo database. For an explicitly authorized production seed, also set DEMO_DATA_ALLOW_PRODUCTION=1.'
            );
        }

        $actualDatabase = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($actualDatabase === '' || !hash_equals($expectedDatabase, $actualDatabase)) {
            throw new RuntimeException('The connected database does not match DEMO_DATABASE_NAME.');
        }
        if ($requirePassword) {
            demoDataPassword();
        }
    }
}

if (!function_exists('demoDataEmailDomain')) {
    /**
     * Reserved non-deliverable email domain used for generated demo accounts.
     */
    function demoDataEmailDomain(): string {
        return 'school-crm.example.test';
    }
}

if (!function_exists('demoDataTrackedTables')) {
    function demoDataTrackedTables(): array {
        return [
            'response_data', 'survey_responses', 'survey_roles', 'survey_fields', 'surveys',
            'survey_categories', 'ticket_replies', 'announcement_reads', 'notifications',
            'messages', 'support_tickets', 'feedback', 'events', 'announcements',
            'knowledge_base', 'templates', 'activity_logs', 'system_logs', 'audit_logs',
            'fee_payments', 'fee_structures', 'attendance', 'exam_results', 'exams',
            'class_subjects', 'student_parents', 'students', 'parents', 'teachers', 'users',
            'sections', 'classes', 'subjects', 'academic_years', 'roles',
        ];
    }
}

if (!function_exists('demoDataEnsureManifest')) {
    function demoDataEnsureManifest(PDO $pdo): void {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `demo_data_seed_records` (
                `table_name` varchar(64) NOT NULL,
                `record_id` bigint unsigned NOT NULL,
                PRIMARY KEY (`table_name`, `record_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `demo_data_seed_state` (
                `state_key` varchar(64) NOT NULL,
                `state_value` text NOT NULL,
                PRIMARY KEY (`state_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }
}

if (!function_exists('demoDataCaptureAcademicYearState')) {
    function demoDataCaptureAcademicYearState(PDO $pdo): void {
        $find = $pdo->prepare('SELECT state_value FROM `demo_data_seed_state` WHERE state_key = ? LIMIT 1');
        $find->execute(['previous_current_academic_year_ids']);
        if ($find->fetchColumn() !== false) {
            return;
        }
        $ids = array_map('intval', $pdo->query('SELECT id FROM academic_years WHERE is_current = 1')->fetchAll(PDO::FETCH_COLUMN));
        $insert = $pdo->prepare('INSERT INTO `demo_data_seed_state` (state_key, state_value) VALUES (?, ?)');
        $insert->execute(['previous_current_academic_year_ids', json_encode($ids, JSON_THROW_ON_ERROR)]);
    }
}

if (!function_exists('demoDataTrackRecord')) {
    function demoDataTrackRecord(PDO $pdo, string $table, int $recordId): void {
        if ($recordId <= 0 || !in_array($table, demoDataTrackedTables(), true)) {
            throw new InvalidArgumentException('Cannot register an unknown demo record.');
        }
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO `demo_data_seed_records` (table_name, record_id) VALUES (?, ?)'
        );
        $stmt->execute([$table, $recordId]);
    }
}

if (!function_exists('demoDataCompositeKey')) {
    function demoDataCompositeKey(array $row, array $columns): string {
        $values = array_map(
            static fn(string $column): ?string => $row[$column] === null ? null : (string)$row[$column],
            $columns
        );
        return json_encode($values, JSON_THROW_ON_ERROR);
    }
}

if (!function_exists('demoDataFindByKeys')) {
    function demoDataFindByKeys(PDO $pdo, string $table, array $rows, array $columns): array {
        if ($rows === []) {
            return [];
        }
        if (!in_array($table, demoDataTrackedTables(), true) || $columns === []) {
            throw new InvalidArgumentException('Cannot look up an unknown demo record type.');
        }
        $columnSql = implode(', ', array_map(static fn(string $column): string => '`' . $column . '`', $columns));
        $tuple = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $sql = 'SELECT id, ' . $columnSql . ' FROM `' . $table . '` WHERE (' . $columnSql . ') IN ('
            . implode(', ', array_fill(0, count($rows), $tuple)) . ')';
        $params = [];
        foreach ($rows as $row) {
            foreach ($columns as $column) {
                $params[] = $row[$column];
            }
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $found = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $record) {
            $found[demoDataCompositeKey($record, $columns)] = (int)$record['id'];
        }
        return $found;
    }
}

if (!function_exists('demoDataTrackNewCompositeRows')) {
    function demoDataTrackNewCompositeRows(PDO $pdo, string $table, array $rows, array $columns, array $existing): void {
        foreach (demoDataFindByKeys($pdo, $table, $rows, $columns) as $key => $recordId) {
            if (!isset($existing[$key])) {
                demoDataTrackRecord($pdo, $table, $recordId);
            }
        }
    }
}

if (!function_exists('demoDataReset')) {
    /**
     * Remove only rows previously registered as created by the demo seeder.
     */
    function demoDataReset(PDO $pdo): int {
        demoDataAssertDemoEnvironment($pdo, false);
        $manifestExists = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'demo_data_seed_records'"
        )->fetchColumn();
        if ((int)$manifestExists === 0) {
            return 0;
        }

        $order = array_flip(demoDataTrackedTables());
        $stmt = $pdo->query('SELECT table_name, record_id FROM `demo_data_seed_records`');
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        usort($records, function (array $left, array $right) use ($order): int {
            return ($order[$left['table_name']] ?? PHP_INT_MAX) <=> ($order[$right['table_name']] ?? PHP_INT_MAX);
        });

        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        $deleted = 0;
        try {
            foreach ($records as $record) {
                $table = $record['table_name'];
                if (!isset($order[$table])) {
                    throw new RuntimeException('The demo manifest contains an unrecognized table name.');
                }
                $delete = $pdo->prepare('DELETE FROM `' . $table . '` WHERE id = ?');
                $delete->execute([(int)$record['record_id']]);
                $deleted += $delete->rowCount();
            }
            $pdo->exec('DELETE FROM `demo_data_seed_records`');
            $stateTableExists = $pdo->query(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'demo_data_seed_state'"
            )->fetchColumn();
            if ((int)$stateTableExists > 0) {
                $state = $pdo->prepare('SELECT state_value FROM `demo_data_seed_state` WHERE state_key = ? LIMIT 1');
                $state->execute(['previous_current_academic_year_ids']);
                $encodedIds = $state->fetchColumn();
                if ($encodedIds !== false) {
                    $previousIds = json_decode((string)$encodedIds, true, 512, JSON_THROW_ON_ERROR);
                    if (!is_array($previousIds)) {
                        throw new RuntimeException('The demo state contains invalid academic-year data.');
                    }
                    $pdo->exec('UPDATE academic_years SET is_current = 0');
                    $restore = $pdo->prepare('UPDATE academic_years SET is_current = 1 WHERE id = ?');
                    foreach ($previousIds as $previousId) {
                        $restore->execute([(int)$previousId]);
                    }
                }
                $pdo->exec('DELETE FROM `demo_data_seed_state`');
            }
            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        return $deleted;
    }
}

if (!function_exists('demoDataPlan')) {
    /**
     * Describe the fixed shape of the generated dataset.
     *
     * @return array<string, mixed> Plan values for display and tests.
     */
    function demoDataPlan(): array {
        return [
            'students' => 60,
            'grades' => 12,
            'students_per_grade' => 5,
            'subjects' => 12,
            'terms' => 3,
            'teachers' => 12,
            'parents' => 34,
            'classes' => 12,
            'class_subjects' => 144,
            'exams' => 432,
            'exam_results' => 2160,
            'attendance_days' => 48,
            'fee_structures' => 60,
            'family_count' => 25,
        ];
    }
}

if (!function_exists('demoDataSummaryLines')) {
    /**
     * Human-readable list of what the seeder creates.
     *
     * @return array<int, string> Summary bullet points.
     */
    function demoDataSummaryLines(): array {
        return [
            '60 students across Grade 1–12 (5 per class, every section populated)',
            '12 teachers — one specialist per subject, assigned to every grade',
            '34 parents — every student linked to a guardian; one parent has 3 children across grades',
            'Grade 1–12 × 12 subjects × 3 terms = 432 exams and 2,160 exam results',
            'Up to 48 recent school days of attendance for every student (about 2,880 records)',
            'Fee structures for every class plus paid, partial and outstanding payments',
            'CRM content: announcements, events, messages, tickets, surveys, feedback, knowledge base and logs',
        ];
    }
}

if (!function_exists('demoDataAllowedCountTables')) {
    /**
     * Tables that the sample-data dashboard may count.
     *
     * @return array<int, string> Whitelisted table names.
     */
    function demoDataAllowedCountTables(): array {
        return [
            'users', 'students', 'teachers', 'parents', 'subjects', 'classes', 'sections',
            'class_subjects', 'exams', 'exam_results', 'attendance', 'fee_structures',
            'fee_payments', 'events', 'announcements', 'messages', 'support_tickets',
            'knowledge_base', 'feedback', 'surveys', 'survey_responses', 'notifications',
            'templates', 'audit_logs', 'system_logs', 'activity_logs',
        ];
    }
}

if (!function_exists('demoDataCountTable')) {
    /**
     * Count rows in a whitelisted table, tolerating missing optional tables.
     *
     * @param PDO $pdo Shared database connection.
     * @param string $table Table name checked against the whitelist.
     * @return int Row count, or 0 when the table is unavailable.
     */
    function demoDataCountTable(PDO $pdo, string $table): int {
        if (!in_array($table, demoDataAllowedCountTables(), true)) {
            return 0;
        }
        try {
            $value = $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
            return (int)$value;
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('demoDataCounts')) {
    /**
     * Current row counts for the modules shown on the Sample Data page.
     *
     * @param PDO $pdo Shared database connection.
     * @return array<string, int> Module label mapped to row count.
     */
    function demoDataCounts(PDO $pdo): array {
        $map = [
            'Students' => 'students',
            'Teachers' => 'teachers',
            'Parents' => 'parents',
            'Classes' => 'classes',
            'Sections' => 'sections',
            'Subjects' => 'subjects',
            'Class subjects' => 'class_subjects',
            'Exams' => 'exams',
            'Exam results' => 'exam_results',
            'Attendance records' => 'attendance',
            'Fee structures' => 'fee_structures',
            'Fee payments' => 'fee_payments',
            'Events' => 'events',
            'Announcements' => 'announcements',
            'Messages' => 'messages',
            'Support tickets' => 'support_tickets',
            'Knowledge base articles' => 'knowledge_base',
            'Feedback entries' => 'feedback',
            'Surveys' => 'surveys',
            'Survey responses' => 'survey_responses',
            'Notifications' => 'notifications',
            'Email templates' => 'templates',
            'Audit log rows' => 'audit_logs',
            'System log rows' => 'system_logs',
            'Activity log rows' => 'activity_logs',
            'User accounts' => 'users',
        ];
        $counts = [];
        foreach ($map as $label => $table) {
            $counts[$label] = demoDataCountTable($pdo, $table);
        }
        return $counts;
    }
}

if (!function_exists('demoDataScalar')) {
    /**
     * Run a scalar count/sum query with prepared parameters.
     *
     * @param PDO $pdo Shared database connection.
     * @param string $sql Static SQL statement returning one value.
     * @param array<int, mixed> $params Bound parameters.
     * @return int Integer result.
     */
    function demoDataScalar(PDO $pdo, string $sql, array $params): int {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }
}

if (!function_exists('demoDataAcademicTotals')) {
    /**
     * Counts of academic rows for one academic year, used for before/after diffs.
     *
     * @param PDO $pdo Shared database connection.
     * @param string $year Academic year label.
     * @param string $yearStart Academic year start date.
     * @param string $yearEnd Academic year end date.
     * @return array<string, int> Row counts keyed by module.
     */
    function demoDataAcademicTotals(PDO $pdo, string $year, string $yearStart, string $yearEnd): array {
        $receiptPrefix = 'DEMO-SMP-' . substr($yearStart, 0, 4) . '-%';
        return [
            'class_subjects' => demoDataScalar($pdo, 'SELECT COUNT(*) FROM class_subjects WHERE academic_year = ?', [$year]),
            'exams' => demoDataScalar($pdo, 'SELECT COUNT(*) FROM exams WHERE academic_year = ?', [$year]),
            'exam_results' => demoDataScalar($pdo, 'SELECT COUNT(*) FROM exam_results er JOIN exams e ON e.id = er.exam_id WHERE e.academic_year = ?', [$year]),
            'attendance' => demoDataScalar($pdo, 'SELECT COUNT(*) FROM attendance WHERE attendance_date BETWEEN ? AND ?', [$yearStart, $yearEnd]),
            'fee_structures' => demoDataScalar($pdo, 'SELECT COUNT(*) FROM fee_structures WHERE academic_year = ?', [$year]),
            'fee_payments' => demoDataScalar($pdo, 'SELECT COUNT(*) FROM fee_payments WHERE academic_year = ? AND receipt_no LIKE ?', [$year, $receiptPrefix]),
        ];
    }
}

if (!function_exists('demoDataAdminId')) {
    /**
     * Find the first administrator account to own generated records.
     *
     * @param PDO $pdo Shared database connection.
     * @return int User id, or 0 when no administrator exists.
     */
    function demoDataAdminId(PDO $pdo): int {
        $stmt = $pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.role_name = 'admin' ORDER BY u.id ASC LIMIT 1");
        $value = $stmt->fetchColumn();
        return $value === false ? 0 : (int)$value;
    }
}

if (!function_exists('demoDataUserName')) {
    /**
     * Build a display name for a user id.
     *
     * @param PDO $pdo Shared database connection.
     * @param int $userId User id.
     * @return string Display name or empty string.
     */
    function demoDataUserName(PDO $pdo, int $userId): string {
        $stmt = $pdo->prepare('SELECT username, first_name, last_name FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return '';
        }
        $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
        return $name !== '' ? $name : ($row['username'] ?? '');
    }
}

if (!function_exists('demoDataEnsureRoles')) {
    /**
     * Resolve role ids, creating the standard roles when they are missing.
     *
     * @param PDO $pdo Shared database connection.
     * @return array<string, int> Role name mapped to id.
     */
    function demoDataEnsureRoles(PDO $pdo): array {
        $definitions = [
            'admin' => 'System Administrator',
            'teacher' => 'Teaching Staff',
            'parent' => 'Student Parent',
            'student' => 'Student',
        ];
        $map = [];
        foreach ($pdo->query('SELECT id, role_name FROM roles')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[strtolower($row['role_name'] ?? '')] = (int)$row['id'];
        }
        $insert = $pdo->prepare('INSERT INTO roles (role_name, description) VALUES (?, ?)');
        foreach ($definitions as $name => $description) {
            if (isset($map[$name])) {
                continue;
            }
            $insert->execute([$name, $description]);
            $map[$name] = (int)$pdo->lastInsertId();
            demoDataTrackRecord($pdo, 'roles', $map[$name]);
        }
        return $map;
    }
}

if (!function_exists('demoDataRangeCovers')) {
    /**
     * Whether an academic-year row spans the given date.
     *
     * @param array<string, mixed> $row Row with start_date and end_date.
     * @param string $today Date in Y-m-d format.
     */
    function demoDataRangeCovers(array $row, string $today): bool {
        $start = $row['start_date'] ?? '';
        $end = $row['end_date'] ?? '';
        return $start !== '' && $end !== '' && $start <= $today && $end >= $today;
    }
}

if (!function_exists('demoDataNaturalYear')) {
    /**
     * Derive the school year (September–June) that contains a date.
     *
     * @param string $today Date in Y-m-d format.
     * @return array{name: string, start: string, end: string} Year details.
     */
    function demoDataNaturalYear(string $today): array {
        $year = (int)substr($today, 0, 4);
        $month = (int)substr($today, 5, 2);
        if ($month < 9) {
            $year--;
        }
        return [
            'name' => $year . '/' . ($year + 1),
            'start' => $year . '-09-01',
            'end' => ($year + 1) . '-06-30',
        ];
    }
}

if (!function_exists('demoDataActivateYear')) {
    /**
     * Mark one academic year as current and clear the flag on the others.
     *
     * @param PDO $pdo Shared database connection.
     * @param int $yearId Academic year id.
     */
    function demoDataActivateYear(PDO $pdo, int $yearId): void {
        $pdo->exec('UPDATE academic_years SET is_current = 0 WHERE is_current = 1');
        $stmt = $pdo->prepare('UPDATE academic_years SET is_current = 1 WHERE id = ?');
        $stmt->execute([$yearId]);
    }
}

if (!function_exists('demoDataEnsureAcademicYear')) {
    /**
     * Pick or create an academic year whose dates contain today.
     *
     * @param PDO $pdo Shared database connection.
     * @param string $today Date in Y-m-d format.
     * @return array{id: int, name: string, start: string, end: string} Active year.
     */
    function demoDataEnsureAcademicYear(PDO $pdo, string $today): array {
        $rows = $pdo->query('SELECT id, name, start_date, end_date, is_current FROM academic_years ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            if (demoDataRangeCovers($row, $today)) {
                $yearId = (int)$row['id'];
                if ((int)$row['is_current'] !== 1) {
                    demoDataActivateYear($pdo, $yearId);
                }
                return [
                    'id' => $yearId,
                    'name' => $row['name'],
                    'start' => $row['start_date'] ?? '',
                    'end' => $row['end_date'] ?? '',
                ];
            }
        }
        $natural = demoDataNaturalYear($today);
        $find = $pdo->prepare('SELECT id, start_date, end_date FROM academic_years WHERE name = ? LIMIT 1');
        $find->execute([$natural['name']]);
        $existing = $find->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            $existingId = (int)$existing['id'];
            demoDataActivateYear($pdo, $existingId);
            return [
                'id' => $existingId,
                'name' => $natural['name'],
                'start' => (string)$existing['start_date'],
                'end' => (string)$existing['end_date'],
            ];
        }
        $insert = $pdo->prepare('INSERT INTO academic_years (name, start_date, end_date, is_current) VALUES (?, ?, ?, 1)');
        $insert->execute([$natural['name'], $natural['start'], $natural['end']]);
        $yearId = (int)$pdo->lastInsertId();
        demoDataTrackRecord($pdo, 'academic_years', $yearId);
        demoDataActivateYear($pdo, $yearId);
        return ['id' => $yearId, 'name' => $natural['name'], 'start' => $natural['start'], 'end' => $natural['end']];
    }
}

if (!function_exists('demoDataDateAfter')) {
    /**
     * Add days to a Y-m-d date.
     *
     * @param string $start Start date.
     * @param int $days Days to add.
     * @return string Resulting date in Y-m-d format.
     */
    function demoDataDateAfter(string $start, int $days): string {
        $date = new DateTimeImmutable($start);
        return $date->modify('+' . $days . ' days')->format('Y-m-d');
    }
}

if (!function_exists('demoDataTermMeta')) {
    /**
     * Build the three terms with exam and fee due dates for the school year.
     *
     * @param string $yearStart Academic year start date.
     * @param string $yearEnd Academic year end date.
     * @param string $today Today's date.
     * @return array<int, array{label: string, exam_date: string, due_date: string, index: int}> Term rows.
     */
    function demoDataTermMeta(string $yearStart, string $yearEnd, string $today): array {
        $start = new DateTimeImmutable($yearStart);
        $end = new DateTimeImmutable($yearEnd);
        $todayDate = new DateTimeImmutable($today);
        $limit = $todayDate < $end ? $todayDate : $end;
        $span = (int)$start->diff($limit)->days;
        $examSpan = $span;
        if ($span < 75) {
            $examSpan = (int)$start->diff($end)->days;
        }
        $offsets = $examSpan >= 200 ? [0.28, 0.56, 0.84] : [0.30, 0.58, 0.86];
        $dueOffsets = [35, 100, 165];
        $terms = [];
        foreach ($offsets as $index => $ratio) {
            $days = (int)round($examSpan * $ratio);
            $terms[] = [
                'label' => 'Term ' . ($index + 1),
                'exam_date' => demoDataDateAfter($yearStart, $days),
                'due_date' => demoDataDateAfter($yearStart, $dueOffsets[$index]),
                'index' => $index,
            ];
        }
        return $terms;
    }
}

if (!function_exists('demoDataSchoolDays')) {
    /**
     * List weekday dates between two dates, keeping the most recent ones.
     *
     * @param string $start Start date.
     * @param string $end End date (inclusive).
     * @param int $limit Maximum number of dates to return.
     * @return array<int, string> Dates in Y-m-d format, oldest first.
     */
    function demoDataSchoolDays(string $start, string $end, int $limit): array {
        $startDate = new DateTimeImmutable($start);
        $endDate = new DateTimeImmutable($end);
        if ($endDate < $startDate) {
            return [];
        }
        $days = [];
        $cursor = $startDate;
        while ($cursor <= $endDate) {
            if ((int)$cursor->format('N') <= 5) {
                $days[] = $cursor->format('Y-m-d');
            }
            $cursor = $cursor->modify('+1 day');
        }
        if ($limit > 0 && count($days) > $limit) {
            $days = array_slice($days, -$limit);
        }
        return $days;
    }
}

if (!function_exists('demoDataHashPercent')) {
    /**
     * Stable pseudo-random integer from 0 to 99 for a key.
     *
     * @param string $key Deterministic key.
     * @return int Value between 0 and 99.
     */
    function demoDataHashPercent(string $key): int {
        return (int)(hexdec(substr(hash('sha256', $key), 0, 6)) % 100);
    }
}

if (!function_exists('demoDataNoise')) {
    /**
     * Stable pseudo-random offset between -spread and +spread.
     *
     * @param string $key Deterministic key.
     * @param int $spread Maximum absolute offset.
     * @return int Signed offset.
     */
    function demoDataNoise(string $key, int $spread): int {
        $span = $spread * 2 + 1;
        return (int)(hexdec(substr(hash('sha256', $key), 0, 6)) % $span) - $spread;
    }
}

if (!function_exists('demoDataGrade')) {
    /**
     * Convert a percentage to a letter grade using the school grading scale.
     *
     * @param float $percentage Percentage score.
     * @return string Letter grade A–F.
     */
    function demoDataGrade(float $percentage): string {
        if ($percentage >= 90.0) {
            return 'A';
        }
        if ($percentage >= 80.0) {
            return 'B';
        }
        if ($percentage >= 70.0) {
            return 'C';
        }
        if ($percentage >= 60.0) {
            return 'D';
        }
        return 'F';
    }
}

if (!function_exists('demoDataDemoEmailPattern')) {
    /**
     * LIKE pattern matching generated demo accounts.
     */
    function demoDataDemoEmailPattern(): string {
        return '%@' . demoDataEmailDomain();
    }
}

if (!function_exists('demoDataDemoPeopleTotals')) {
    /**
     * Count generated demo accounts and links currently in the database.
     *
     * @param PDO $pdo Shared database connection.
     * @return array<string, int> Demo people counts.
     */
    function demoDataDemoPeopleTotals(PDO $pdo): array {
        $pattern = demoDataDemoEmailPattern();
        return [
            'demo_users' => demoDataScalar($pdo, 'SELECT COUNT(*) FROM users WHERE email LIKE ?', [$pattern]),
            'demo_students' => demoDataScalar($pdo, 'SELECT COUNT(*) FROM students s JOIN users u ON u.id = s.user_id WHERE u.email LIKE ?', [$pattern]),
            'demo_teachers' => demoDataScalar($pdo, 'SELECT COUNT(*) FROM teachers t JOIN users u ON u.id = t.user_id WHERE u.email LIKE ?', [$pattern]),
            'demo_parents' => demoDataScalar($pdo, 'SELECT COUNT(*) FROM parents p JOIN users u ON u.id = p.user_id WHERE u.email LIKE ?', [$pattern]),
            'demo_parent_links' => demoDataScalar($pdo, 'SELECT COUNT(*) FROM student_parents sp JOIN students s ON s.id = sp.student_id JOIN users u ON u.id = s.user_id WHERE u.email LIKE ?', [$pattern]),
        ];
    }
}

if (!function_exists('demoDataResolveUsername')) {
    /**
     * Allocate a free username, preferring the readable requested name.
     *
     * @param PDO $pdo Shared database connection.
     * @param string $desired Requested username.
     * @return string Available username.
     * @throws RuntimeException When no unique candidate can be allocated.
     */
    function demoDataResolveUsername(PDO $pdo, string $desired): string {
        $base = strtolower((string)preg_replace('/[^A-Za-z0-9._-]+/', '', $desired));
        $base = trim($base, '._-');
        if ($base === '') {
            $base = 'demo';
        }
        $candidates = [$base, $base . '.demo'];
        for ($index = 2; $index <= 50; $index++) {
            $candidates[] = $base . '.demo' . $index;
        }
        $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
        foreach ($candidates as $candidate) {
            $check->execute([$candidate]);
            if ((int)$check->fetchColumn() === 0) {
                return $candidate;
            }
        }
        throw new RuntimeException('Unable to allocate a unique demo username for ' . $base . '.');
    }
}

if (!function_exists('demoDataEnsureUser')) {
    /**
     * Resolve or create a demo account identified by its fixed demo email.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<string, mixed> $spec Account fields.
     * @param string $passwordHash Shared bcrypt hash for demo accounts.
     * @return array{user_id: int, username: string, created: bool} Account result.
     */
    function demoDataEnsureUser(PDO $pdo, array $spec, string $passwordHash): array {
        $find = $pdo->prepare('SELECT id, username FROM users WHERE email = ? LIMIT 1');
        $find->execute([$spec['email']]);
        $existing = $find->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            return ['user_id' => (int)$existing['id'], 'username' => $existing['username'], 'created' => false];
        }
        $username = demoDataResolveUsername($pdo, $spec['username']);
        $insert = $pdo->prepare('INSERT INTO users (username, password, email, first_name, last_name, role_id, active, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, NOW())');
        $insert->execute([
            $username,
            $passwordHash,
            $spec['email'],
            $spec['first_name'],
            $spec['last_name'],
            (int)$spec['role_id'],
        ]);
        $userId = (int)$pdo->lastInsertId();
        demoDataTrackRecord($pdo, 'users', $userId);
        return ['user_id' => $userId, 'username' => $username, 'created' => true];
    }
}

if (!function_exists('demoDataEnsureStudent')) {
    /**
     * Create or update a student profile for a user.
     *
     * @param PDO $pdo Shared database connection.
     * @param int $userId User id.
     * @param array<string, mixed> $spec Student fields.
     * @return array{id: int, created: bool} Student profile result.
     */
    function demoDataEnsureStudent(PDO $pdo, int $userId, array $spec): array {
        $find = $pdo->prepare('SELECT id FROM students WHERE user_id = ? LIMIT 1');
        $find->execute([$userId]);
        $existingId = (int)($find->fetchColumn() ?: 0);
        if ($existingId > 0) {
            return ['id' => $existingId, 'created' => false];
        }
        $insert = $pdo->prepare("INSERT INTO students (user_id, class_id, section_id, enrollment_no, date_of_birth, gender, address, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'active')");
        $insert->execute([
            $userId,
            (int)$spec['class_id'],
            (int)$spec['section_id'],
            $spec['enrollment_no'],
            $spec['date_of_birth'],
            $spec['gender'],
            $spec['address'],
        ]);
        $studentId = (int)$pdo->lastInsertId();
        demoDataTrackRecord($pdo, 'students', $studentId);
        return ['id' => $studentId, 'created' => true];
    }
}

if (!function_exists('demoDataEnsureTeacher')) {
    /**
     * Create or update a teacher profile for a user.
     *
     * @param PDO $pdo Shared database connection.
     * @param int $userId User id.
     * @param array<string, mixed> $spec Teacher fields.
     * @return array{id: int, created: bool} Teacher profile result.
     */
    function demoDataEnsureTeacher(PDO $pdo, int $userId, array $spec): array {
        $find = $pdo->prepare('SELECT id FROM teachers WHERE user_id = ? LIMIT 1');
        $find->execute([$userId]);
        $existingId = (int)($find->fetchColumn() ?: 0);
        if ($existingId > 0) {
            return ['id' => $existingId, 'created' => false];
        }
        $insert = $pdo->prepare("INSERT INTO teachers (user_id, qualification, subject_specialization, date_of_birth, gender, address, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
        $insert->execute([
            $userId,
            $spec['qualification'],
            $spec['specialization'],
            $spec['date_of_birth'],
            $spec['gender'],
            $spec['address'],
        ]);
        $teacherId = (int)$pdo->lastInsertId();
        demoDataTrackRecord($pdo, 'teachers', $teacherId);
        return ['id' => $teacherId, 'created' => true];
    }
}

if (!function_exists('demoDataEnsureParent')) {
    /**
     * Create or update a parent profile for a user.
     *
     * @param PDO $pdo Shared database connection.
     * @param int $userId User id.
     * @param array<string, mixed> $spec Parent fields.
     * @return array{id: int, created: bool} Parent profile result.
     */
    function demoDataEnsureParent(PDO $pdo, int $userId, array $spec): array {
        $find = $pdo->prepare('SELECT id FROM parents WHERE user_id = ? LIMIT 1');
        $find->execute([$userId]);
        $existingId = (int)($find->fetchColumn() ?: 0);
        if ($existingId > 0) {
            return ['id' => $existingId, 'created' => false];
        }
        $insert = $pdo->prepare('INSERT INTO parents (user_id, occupation, address, phone) VALUES (?, ?, ?, ?)');
        $insert->execute([$userId, $spec['occupation'], $spec['address'], $spec['phone']]);
        $parentId = (int)$pdo->lastInsertId();
        demoDataTrackRecord($pdo, 'parents', $parentId);
        return ['id' => $parentId, 'created' => true];
    }
}

if (!function_exists('demoDataEnsureParentLink')) {
    /**
     * Link a guardian to a student when the link does not exist yet.
     *
     * @param PDO $pdo Shared database connection.
     * @param int $studentId Student id.
     * @param int $parentId Parent id.
     * @param string $relationship Relationship label.
     * @return bool True when a new link was inserted.
     */
    function demoDataEnsureParentLink(PDO $pdo, int $studentId, int $parentId, string $relationship): bool {
        $find = $pdo->prepare('SELECT id FROM student_parents WHERE student_id = ? AND parent_id = ? LIMIT 1');
        $find->execute([$studentId, $parentId]);
        if ($find->fetchColumn() !== false) {
            return false;
        }
        $insert = $pdo->prepare('INSERT INTO student_parents (student_id, parent_id, relationship) VALUES (?, ?, ?)');
        $insert->execute([$studentId, $parentId, $relationship]);
        demoDataTrackRecord($pdo, 'student_parents', (int)$pdo->lastInsertId());
        return true;
    }
}

if (!function_exists('demoDataSubjectDefinitions')) {
    /**
     * The twelve subjects seeded by the installer, in display order.
     *
     * @return array<int, array{code: string, name: string, description: string}> Subject definitions.
     */
    function demoDataSubjectDefinitions(): array {
        return [
            ['code' => 'ENG', 'name' => 'English', 'description' => 'English language and literature'],
            ['code' => 'MATH', 'name' => 'Mathematics', 'description' => 'Mathematics'],
            ['code' => 'PHY', 'name' => 'Physics', 'description' => 'Physics'],
            ['code' => 'CHEM', 'name' => 'Chemistry', 'description' => 'Chemistry'],
            ['code' => 'BIO', 'name' => 'Biology', 'description' => 'Biology'],
            ['code' => 'IT', 'name' => 'Information Technology', 'description' => 'Computer and IT skills'],
            ['code' => 'CIV', 'name' => 'Civic Education', 'description' => 'Civics and ethical education'],
            ['code' => 'GEO', 'name' => 'Geography', 'description' => 'Geography'],
            ['code' => 'HIS', 'name' => 'History', 'description' => 'History'],
            ['code' => 'AMH', 'name' => 'Amharic', 'description' => 'Amharic language'],
            ['code' => 'PE', 'name' => 'Physical Education', 'description' => 'Physical education and sport'],
            ['code' => 'BUS', 'name' => 'Business', 'description' => 'Business and entrepreneurship'],
        ];
    }
}

if (!function_exists('demoDataEnsureSubjects')) {
    /**
     * Resolve subject ids by code, inserting any missing subjects.
     *
     * @param PDO $pdo Shared database connection.
     * @return array<string, array{id: int, name: string, code: string}> Subjects keyed by code.
     */
    function demoDataEnsureSubjects(PDO $pdo): array {
        $map = [];
        foreach ($pdo->query('SELECT id, subject_name, subject_code FROM subjects')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $code = strtoupper(trim($row['subject_code'] ?? ''));
            if ($code === '') {
                $code = 'SUBJ' . (int)$row['id'];
            }
            $map[$code] = ['id' => (int)$row['id'], 'name' => $row['subject_name'], 'code' => $code];
        }
        $insert = $pdo->prepare('INSERT INTO subjects (subject_name, subject_code, description) VALUES (?, ?, ?)');
        foreach (demoDataSubjectDefinitions() as $definition) {
            if (isset($map[$definition['code']])) {
                continue;
            }
            $insert->execute([$definition['name'], $definition['code'], $definition['description']]);
            $map[$definition['code']] = ['id' => (int)$pdo->lastInsertId(), 'name' => $definition['name'], 'code' => $definition['code']];
            demoDataTrackRecord($pdo, 'subjects', $map[$definition['code']]['id']);
        }
        return $map;
    }
}

if (!function_exists('demoDataEnsureSections')) {
    /**
     * Ensure standard sections exist for a class and return all of them sorted.
     *
     * @param PDO $pdo Shared database connection.
     * @param int $classId Class id.
     * @param array<int, string> $required Section names that must exist.
     * @return array<int, array{id: int, name: string}> Section rows sorted by name.
     */
    function demoDataEnsureSections(PDO $pdo, int $classId, array $required): array {
        $find = $pdo->prepare('SELECT id, section_name FROM sections WHERE class_id = ?');
        $find->execute([$classId]);
        $existing = [];
        foreach ($find->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $existing[$row['section_name']] = (int)$row['id'];
        }
        $insert = $pdo->prepare('INSERT INTO sections (class_id, section_name, capacity) VALUES (?, ?, 40)');
        foreach ($required as $name) {
            if (!isset($existing[$name])) {
                $insert->execute([$classId, $name]);
                $existing[$name] = (int)$pdo->lastInsertId();
                demoDataTrackRecord($pdo, 'sections', $existing[$name]);
            }
        }
        ksort($existing);
        $sections = [];
        foreach ($existing as $name => $id) {
            $sections[] = ['id' => $id, 'name' => $name];
        }
        return $sections;
    }
}

if (!function_exists('demoDataEnsureClasses')) {
    /**
     * Ensure Grade 1–12 classes and their sections exist.
     *
     * @param PDO $pdo Shared database connection.
     * @return array<int, array{id: int, name: string, sections: array<int, array{id: int, name: string}>}> Classes keyed by grade.
     */
    function demoDataEnsureClasses(PDO $pdo): array {
        $curriculumId = (int)($pdo->query('SELECT id FROM curriculums ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
        $classes = [];
        for ($grade = 1; $grade <= 12; $grade++) {
            $name = 'Grade ' . $grade;
            $find = $pdo->prepare('SELECT id FROM classes WHERE class_name = ? LIMIT 1');
            $find->execute([$name]);
            $classId = (int)($find->fetchColumn() ?: 0);
            if ($classId === 0) {
                $insert = $pdo->prepare('INSERT INTO classes (class_name, curriculum_id, class_level_id) VALUES (?, ?, NULL)');
                $insert->execute([$name, $curriculumId > 0 ? $curriculumId : null]);
                $classId = (int)$pdo->lastInsertId();
                demoDataTrackRecord($pdo, 'classes', $classId);
            }
            $required = $grade >= 9 ? ['A', 'B', 'C'] : ['A', 'B'];
            $classes[$grade] = [
                'id' => $classId,
                'name' => $name,
                'sections' => demoDataEnsureSections($pdo, $classId, $required),
            ];
        }
        return $classes;
    }
}

if (!function_exists('demoDataStudentFirstNames')) {
    /**
     * First names for the 60 demo students (unique, so usernames stay readable).
     *
     * @return array<int, string> First names.
     */
    function demoDataStudentFirstNames(): array {
        return [
            'Abel', 'Abenezer', 'Adonay', 'Amira', 'Anania', 'Arsema', 'Aya', 'Bekele', 'Belay', 'Bethlehem',
            'Bilen', 'Bontu', 'Chala', 'Dagmawi', 'Eden', 'Edom', 'Elshaday', 'Ermias', 'Eyob', 'Ezra',
            'Fikir', 'Firaol', 'Frehiwot', 'Gebre', 'Girma', 'Habtamu', 'Haset', 'Haymanot', 'Henok', 'Hermon',
            'Hiwot', 'Ibrahim', 'Kalkidan', 'Kedir', 'Kidist', 'Liya', 'Lulit', 'Mahlet', 'Meklit', 'Melaku',
            'Mikias', 'Mulu', 'Nahom', 'Nardos', 'Nebiyu', 'Netsanet', 'Rebecca', 'Rediet', 'Ruth', 'Sami',
            'Selam', 'Sena', 'Sewit', 'Solomon', 'Surafel', 'Tadesse', 'Tinsae', 'Tsion', 'Urji', 'Yared',
        ];
    }
}

if (!function_exists('demoDataParentFirstNames')) {
    /**
     * First names for the 34 demo parents.
     *
     * @return array<int, string> First names.
     */
    function demoDataParentFirstNames(): array {
        return [
            'Alemayehu', 'Aster', 'Bekele', 'Bethlehem', 'Dawit', 'Eden', 'Ermias', 'Frehiwot', 'Gebre', 'Genet',
            'Getachew', 'Girma', 'Habtamu', 'Hana', 'Haymanot', 'Hiwot', 'Ibrahim', 'Kalkidan', 'Kedir', 'Kidist',
            'Liya', 'Mahlet', 'Melaku', 'Meron', 'Meseret', 'Mulu', 'Nahom', 'Netsanet', 'Rediet', 'Selam',
            'Solomon', 'Tadesse', 'Tigist', 'Yared',
        ];
    }
}

if (!function_exists('demoDataFamilyLastNames')) {
    /**
     * Family surnames for the 25 demo households.
     *
     * @return array<int, string> Last names.
     */
    function demoDataFamilyLastNames(): array {
        return [
            'Tesfaye', 'Bekele', 'Alemu', 'Girma', 'Kebede', 'Assefa', 'Haile', 'Tadesse', 'Mekonnen', 'Desta',
            'Abebe', 'Wolde', 'Gebre', 'Ayele', 'Kassa', 'Negash', 'Terefe', 'Shiferaw', 'Mulugeta', 'Fikadu',
            'Abera', 'Jembere', 'Dagne', 'Bogale', 'Lema',
        ];
    }
}

if (!function_exists('demoDataOccupations')) {
    /**
     * Occupations cycled across parent accounts.
     *
     * @return array<int, string> Occupations.
     */
    function demoDataOccupations(): array {
        return [
            'Teacher', 'Farmer', 'Trader', 'Civil Servant', 'Nurse', 'Engineer', 'Accountant', 'Driver',
            'Shop Owner', 'Banker', 'Doctor', 'Tailor', 'Carpenter', 'Electrician', 'Journalist', 'Pharmacist',
            'Security Officer', 'IT Specialist',
        ];
    }
}

if (!function_exists('demoDataAddresses')) {
    /**
     * Addresses cycled across demo families.
     *
     * @return array<int, string> Addresses.
     */
    function demoDataAddresses(): array {
        return [
            'Bole, Addis Ababa', 'Yeka, Addis Ababa', 'Gullele, Addis Ababa', 'Kirkos, Addis Ababa',
            'Arada, Addis Ababa', 'Lideta, Addis Ababa', 'Nifas Silk, Addis Ababa', 'Akaki Kality, Addis Ababa',
            'Kolfe Keranio, Addis Ababa', 'Bahir Dar', 'Hawassa', 'Mekelle', 'Adama', 'Dire Dawa', 'Gondar', 'Jimma',
        ];
    }
}

if (!function_exists('demoDataTeacherDefinitions')) {
    /**
     * Twelve subject-specialist teachers, one per subject.
     *
     * @return array<int, array<string, string>> Teacher definitions.
     */
    function demoDataTeacherDefinitions(): array {
        return [
            ['username' => 'selamawit', 'first_name' => 'Selamawit', 'last_name' => 'Bekele', 'subject_code' => 'ENG', 'qualification' => 'B.Ed. English Language', 'gender' => 'Female'],
            ['username' => 'dawit', 'first_name' => 'Dawit', 'last_name' => 'Tadesse', 'subject_code' => 'MATH', 'qualification' => 'M.Sc. Mathematics', 'gender' => 'Male'],
            ['username' => 'abebe', 'first_name' => 'Abebe', 'last_name' => 'Kebede', 'subject_code' => 'PHY', 'qualification' => 'M.Sc. Physics', 'gender' => 'Male'],
            ['username' => 'genet', 'first_name' => 'Genet', 'last_name' => 'Assefa', 'subject_code' => 'CHEM', 'qualification' => 'M.Sc. Chemistry', 'gender' => 'Female'],
            ['username' => 'meron', 'first_name' => 'Meron', 'last_name' => 'Haile', 'subject_code' => 'BIO', 'qualification' => 'B.Sc. Biology', 'gender' => 'Female'],
            ['username' => 'samuel', 'first_name' => 'Samuel', 'last_name' => 'Girma', 'subject_code' => 'IT', 'qualification' => 'B.Sc. Computer Science', 'gender' => 'Male'],
            ['username' => 'tigist', 'first_name' => 'Tigist', 'last_name' => 'Mekonnen', 'subject_code' => 'CIV', 'qualification' => 'B.A. Civics and Ethics', 'gender' => 'Female'],
            ['username' => 'yonas', 'first_name' => 'Yonas', 'last_name' => 'Desta', 'subject_code' => 'GEO', 'qualification' => 'B.A. Geography', 'gender' => 'Male'],
            ['username' => 'getachew', 'first_name' => 'Getachew', 'last_name' => 'Wolde', 'subject_code' => 'HIS', 'qualification' => 'B.A. History', 'gender' => 'Male'],
            ['username' => 'biruk', 'first_name' => 'Biruk', 'last_name' => 'Ayele', 'subject_code' => 'AMH', 'qualification' => 'B.A. Amharic Language', 'gender' => 'Male'],
            ['username' => 'hanna', 'first_name' => 'Hanna', 'last_name' => 'Kassa', 'subject_code' => 'PE', 'qualification' => 'B.Ed. Physical Education', 'gender' => 'Female'],
            ['username' => 'meseret', 'first_name' => 'Meseret', 'last_name' => 'Abera', 'subject_code' => 'BUS', 'qualification' => 'M.B.A. Business Administration', 'gender' => 'Female'],
        ];
    }
}

if (!function_exists('demoDataTeacherDefinitionsForSubjects')) {
    function demoDataTeacherDefinitionsForSubjects(array $subjects): array {
        $definitions = demoDataTeacherDefinitions();
        $covered = array_fill_keys(array_column($definitions, 'subject_code'), true);
        foreach ($subjects as $code => $subject) {
            if (isset($covered[$code])) {
                continue;
            }
            $number = count($definitions) + 1;
            $slug = strtolower((string)preg_replace('/[^a-z0-9]+/i', '_', $code));
            $definitions[] = [
                'username' => 'subject_specialist_' . trim($slug, '_') . '_' . $number,
                'first_name' => 'Demo',
                'last_name' => 'Specialist ' . $number,
                'subject_code' => $code,
                'qualification' => 'B.Ed. ' . $subject['name'] . ' Education',
                'gender' => $number % 2 === 0 ? 'Female' : 'Male',
            ];
        }
        return $definitions;
    }
}

if (!function_exists('demoDataFamilyChildLabels')) {
    /**
     * Ordered household labels for the 57 students not assigned to the showcase parent.
     *
     * Families 2–10 have three children, families 11–25 have two children.
     *
     * @return array<int, int> Family numbers in assignment order.
     */
    function demoDataFamilyChildLabels(): array {
        $labels = [];
        for ($family = 2; $family <= 10; $family++) {
            for ($child = 0; $child < 3; $child++) {
                $labels[] = $family;
            }
        }
        for ($family = 11; $family <= 25; $family++) {
            $labels[] = $family;
            $labels[] = $family;
        }
        return $labels;
    }
}

if (!function_exists('demoDataParentFirstOrder')) {
    /**
     * Place the showcase parent's child first within a grade.
     *
     * @param array<int, array{family: int}> $rows Grade rows.
     * @return array<int, array{family: int}> Reordered rows.
     */
    function demoDataParentFirstOrder(array $rows): array {
        $showcase = [];
        $others = [];
        foreach ($rows as $row) {
            if ((int)$row['family'] === 1) {
                $showcase[] = $row;
            } else {
                $others[] = $row;
            }
        }
        return array_merge($showcase, $others);
    }
}

if (!function_exists('demoDataBuildChildAssignments')) {
    /**
     * Assign five children to every grade across the 25 demo households.
     *
     * Parent 1's children are placed in Grades 1, 5 and 9 so the parent portal
     * shows a family spanning primary, middle and high school.
     *
     * @return array<int, array{grade: int, slot: int, family: int}> Ordered child slots.
     */
    function demoDataBuildChildAssignments(): array {
        $labels = demoDataFamilyChildLabels();
        $byGrade = [];
        for ($grade = 1; $grade <= 12; $grade++) {
            $byGrade[$grade] = [];
        }
        $cursor = 0;
        for ($round = 0; $round < 5; $round++) {
            for ($grade = 1; $grade <= 12; $grade++) {
                $showcaseChild = $round === 4 && in_array($grade, [1, 5, 9], true);
                if ($showcaseChild) {
                    $family = 1;
                } else {
                    $family = (int)$labels[$cursor];
                    $cursor++;
                }
                $byGrade[$grade][] = ['family' => $family];
            }
        }
        $assignments = [];
        foreach ($byGrade as $grade => $rows) {
            $ordered = demoDataParentFirstOrder($rows);
            foreach ($ordered as $slot => $row) {
                $assignments[] = ['grade' => (int)$grade, 'slot' => (int)$slot, 'family' => (int)$row['family']];
            }
        }
        return $assignments;
    }
}

if (!function_exists('demoDataFamilyParentNumbers')) {
    /**
     * Parent account numbers belonging to a household.
     *
     * Families 2–10 are two-parent households (parent f and parent 24+f).
     *
     * @param int $family Household number.
     * @return array<int, int> Parent numbers.
     */
    function demoDataFamilyParentNumbers(int $family): array {
        if ($family === 1) {
            return [1];
        }
        if ($family <= 10) {
            return [$family, 24 + $family];
        }
        return [$family];
    }
}

if (!function_exists('demoDataParentRelationships')) {
    /**
     * Relationship labels for a household's parents.
     *
     * @param int $family Household number.
     * @param array<int, int> $parentNumbers Parent numbers in display order.
     * @return array<int, string> Relationship labels.
     */
    function demoDataParentRelationships(int $family, array $parentNumbers): array {
        if (count($parentNumbers) === 2) {
            $first = $family % 2 === 0 ? 'Father' : 'Mother';
            return [$first, $first === 'Father' ? 'Mother' : 'Father'];
        }
        return [$parentNumbers[0] % 2 === 0 ? 'Mother' : 'Father'];
    }
}

if (!function_exists('demoDataBuildDirectory')) {
    /**
     * Build the full people directory (households, parents, students) deterministically.
     *
     * @param string $yearStart Academic year start date.
     * @return array<string, mixed> Directory with students, parents and families.
     */
    function demoDataBuildDirectory(string $yearStart): array {
        $assignments = demoDataBuildChildAssignments();
        $familyNames = demoDataFamilyLastNames();
        $studentNames = demoDataStudentFirstNames();
        $parentNames = demoDataParentFirstNames();
        $addresses = demoDataAddresses();
        $occupations = demoDataOccupations();
        $domain = demoDataEmailDomain();
        $startYear = (int)substr($yearStart, 0, 4);

        $families = [];
        for ($family = 1; $family <= 25; $family++) {
            $parentNumbers = demoDataFamilyParentNumbers($family);
            $relationships = demoDataParentRelationships($family, $parentNumbers);
            $address = $addresses[($family - 1) % count($addresses)];
            $parents = [];
            foreach ($parentNumbers as $index => $parentNumber) {
                $firstName = $parentNames[$parentNumber - 1];
                $parents[] = [
                    'parent_no' => $parentNumber,
                    'first_name' => $firstName,
                    'last_name' => $familyNames[$family - 1],
                    'name' => $firstName . ' ' . $familyNames[$family - 1],
                    'username' => 'parent.' . strtolower($firstName),
                    'email' => 'parent' . $parentNumber . '@' . $domain,
                    'occupation' => $occupations[($parentNumber - 1) % count($occupations)],
                    'phone' => sprintf('+2519%08d', 10000000 + $parentNumber * 137),
                    'address' => $address,
                    'relationship' => $relationships[$index],
                    'family' => $family,
                ];
            }
            $families[$family] = [
                'family' => $family,
                'last_name' => $familyNames[$family - 1],
                'address' => $address,
                'parents' => $parents,
                'children' => [],
            ];
        }

        $students = [];
        foreach ($assignments as $index => $assignment) {
            $number = $index + 1;
            $family = (int)$assignment['family'];
            $firstName = $studentNames[$number - 1];
            $lastName = $familyNames[$family - 1];
            $birthYear = $startYear - ((int)$assignment['grade'] + 5);
            $month = (($number * 5) % 12) + 1;
            $day = (($number * 7) % 27) + 1;
            $links = [];
            foreach ($families[$family]['parents'] as $parent) {
                $links[] = ['parent_no' => $parent['parent_no'], 'relationship' => $parent['relationship']];
            }
            $students[] = [
                'student_no' => $number,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'name' => $firstName . ' ' . $lastName,
                'username' => strtolower($firstName),
                'email' => 'student' . $number . '@' . $domain,
                'grade' => (int)$assignment['grade'],
                'slot' => (int)$assignment['slot'],
                'family' => $family,
                'gender' => $number % 2 === 0 ? 'Female' : 'Male',
                'date_of_birth' => sprintf('%04d-%02d-%02d', $birthYear, $month, $day),
                'address' => $families[$family]['address'],
                'enrollment_no' => sprintf('SMP-%d-%04d', $startYear, $number),
                'parent_links' => $links,
            ];
            $families[$family]['children'][] = $number;
        }

        $parents = [];
        foreach ($families as $family) {
            foreach ($family['parents'] as $parent) {
                $parent['children'] = $family['children'];
                $parents[$parent['parent_no']] = $parent;
            }
        }
        ksort($parents);
        return ['students' => $students, 'parents' => array_values($parents), 'families' => $families];
    }
}

if (!function_exists('demoDataEnsureTeachers')) {
    /**
     * Create the twelve demo teachers and their profiles.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<string, int> $roles Role ids.
     * @param array<string, array{id: int, name: string, code: string}> $subjects Subjects keyed by code.
     * @param string $passwordHash Shared demo password hash.
     * @param string $yearStart Academic year start date.
     * @return array{teachers: array<int, array<string, mixed>>, created: int} Teacher rows.
     */
    function demoDataEnsureTeachers(PDO $pdo, array $roles, array $subjects, string $passwordHash, string $yearStart): array {
        $definitions = demoDataTeacherDefinitionsForSubjects($subjects);
        $addresses = demoDataAddresses();
        $startYear = (int)substr($yearStart, 0, 4);
        $teachers = [];
        $created = 0;
        foreach ($definitions as $index => $definition) {
            $number = $index + 1;
            $subject = $subjects[$definition['subject_code']] ?? ['id' => 0, 'name' => $definition['subject_code'], 'code' => $definition['subject_code']];
            $user = demoDataEnsureUser($pdo, [
                'username' => $definition['username'],
                'email' => 'teacher' . $number . '@' . demoDataEmailDomain(),
                'first_name' => $definition['first_name'],
                'last_name' => $definition['last_name'],
                'role_id' => $roles['teacher'],
            ], $passwordHash);
            if ($user['created']) {
                $created++;
            }
            $profile = demoDataEnsureTeacher($pdo, $user['user_id'], [
                'qualification' => $definition['qualification'],
                'specialization' => $subject['name'],
                'date_of_birth' => sprintf('%04d-%02d-%02d', $startYear - 36 - $index, (($index * 3) % 12) + 1, (($index * 5) % 27) + 1),
                'gender' => $definition['gender'],
                'address' => $addresses[$index % count($addresses)],
            ]);
            $teachers[] = [
                'user_id' => $user['user_id'],
                'teacher_id' => $profile['id'],
                'username' => $user['username'],
                'name' => $definition['first_name'] . ' ' . $definition['last_name'],
                'subject_code' => $subject['code'],
                'subject_name' => $subject['name'],
                'subject_id' => $subject['id'],
            ];
        }
        return ['teachers' => $teachers, 'created' => $created];
    }
}

if (!function_exists('demoDataEnsureFamilies')) {
    /**
     * Create demo parent/student accounts, profiles and guardian links.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<string, mixed> $directory Output of demoDataBuildDirectory().
     * @param array<int, array{id: int, name: string, sections: array<int, array{id: int, name: string}>}> $classes Classes keyed by grade.
     * @param array<string, int> $roles Role ids.
     * @param string $passwordHash Shared demo password hash.
     * @return array<string, mixed> Parents, students and creation counters.
     */
    function demoDataEnsureFamilies(PDO $pdo, array $directory, array $classes, array $roles, string $passwordHash): array {
        $parentResults = [];
        $createdParents = 0;
        foreach ($directory['parents'] as $parent) {
            $user = demoDataEnsureUser($pdo, [
                'username' => $parent['username'],
                'email' => $parent['email'],
                'first_name' => $parent['first_name'],
                'last_name' => $parent['last_name'],
                'role_id' => $roles['parent'],
            ], $passwordHash);
            if ($user['created']) {
                $createdParents++;
            }
            $profile = demoDataEnsureParent($pdo, $user['user_id'], [
                'occupation' => $parent['occupation'],
                'address' => $parent['address'],
                'phone' => $parent['phone'],
            ]);
            $parentResults[$parent['parent_no']] = [
                'user_id' => $user['user_id'],
                'parent_id' => $profile['id'],
                'username' => $user['username'],
                'name' => $parent['name'],
                'student_ids' => [],
            ];
        }

        $createdStudents = 0;
        $createdLinks = 0;
        $students = [];
        foreach ($directory['students'] as $student) {
            $class = $classes[(int)$student['grade']];
            $sections = $class['sections'];
            $section = $sections[(int)$student['slot'] % count($sections)];
            $user = demoDataEnsureUser($pdo, [
                'username' => $student['username'],
                'email' => $student['email'],
                'first_name' => $student['first_name'],
                'last_name' => $student['last_name'],
                'role_id' => $roles['student'],
            ], $passwordHash);
            if ($user['created']) {
                $createdStudents++;
            }
            $profile = demoDataEnsureStudent($pdo, $user['user_id'], [
                'class_id' => $class['id'],
                'section_id' => $section['id'],
                'enrollment_no' => $student['enrollment_no'],
                'date_of_birth' => $student['date_of_birth'],
                'gender' => $student['gender'],
                'address' => $student['address'],
            ]);
            $parentUserIds = [];
            $parentIds = [];
            foreach ($student['parent_links'] as $link) {
                $parent = $parentResults[$link['parent_no']];
                if (demoDataEnsureParentLink($pdo, $profile['id'], $parent['parent_id'], $link['relationship'])) {
                    $createdLinks++;
                }
                $parentUserIds[] = $parent['user_id'];
                $parentIds[] = $parent['parent_id'];
                $parentResults[$link['parent_no']]['student_ids'][] = $profile['id'];
            }
            $students[] = [
                'student_id' => $profile['id'],
                'user_id' => $user['user_id'],
                'student_no' => $student['student_no'],
                'name' => $student['name'],
                'username' => $user['username'],
                'grade' => (int)$student['grade'],
                'slot' => (int)$student['slot'],
                'class_id' => $class['id'],
                'class_name' => $class['name'],
                'section_id' => $section['id'],
                'section_name' => $section['name'],
                'parent_user_ids' => $parentUserIds,
                'parent_ids' => $parentIds,
            ];
        }
        return [
            'parents' => array_values($parentResults),
            'students' => $students,
            'created_parents' => $createdParents,
            'created_students' => $createdStudents,
            'created_links' => $createdLinks,
        ];
    }
}

if (!function_exists('demoDataGroupStudentsByGrade')) {
    /**
     * Group demo students by grade for exam, attendance and fee generation.
     *
     * @param array<int, array<string, mixed>> $students Student rows.
     * @return array<int, array<int, array<string, mixed>>> Students keyed by grade.
     */
    function demoDataGroupStudentsByGrade(array $students): array {
        $grouped = [];
        foreach ($students as $student) {
            $grouped[(int)$student['grade']][] = $student;
        }
        ksort($grouped);
        return $grouped;
    }
}

if (!function_exists('demoDataUpsertClassSubjects')) {
    /**
     * Assign teachers to every class/subject for an academic year.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<int, array{id: int, name: string}> $classes Classes keyed by grade.
     * @param array<string, array{id: int, name: string, code: string}> $subjects Subjects keyed by code.
     * @param array<int, array<string, mixed>> $teachers Teacher rows.
     * @param string $year Academic year label.
     * @return int Number of class/subject assignments ensured.
     */
    function demoDataUpsertClassSubjects(PDO $pdo, array $classes, array $subjects, array $teachers, string $year): int {
        $teacherByCode = [];
        foreach ($teachers as $teacher) {
            $teacherByCode[$teacher['subject_code']] = (int)$teacher['teacher_id'];
        }
        $rows = [];
        foreach ($classes as $class) {
            foreach ($subjects as $subject) {
                $teacherId = $teacherByCode[$subject['code']] ?? 0;
                if ($teacherId === 0) {
                    continue;
                }
                $rows[] = [(int)$class['id'], (int)$subject['id'], $teacherId, $year];
            }
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            $find = $pdo->prepare('SELECT id FROM class_subjects WHERE class_id = ? AND subject_id = ? AND academic_year = ? LIMIT 1');
            $existing = [];
            foreach ($chunk as [$classId, $subjectId, , $academicYear]) {
                $find->execute([$classId, $subjectId, $academicYear]);
                $existing[$classId . '|' . $subjectId . '|' . $academicYear] = (int)($find->fetchColumn() ?: 0);
            }
            $placeholders = implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?)'));
            $sql = 'INSERT INTO class_subjects (class_id, subject_id, teacher_id, academic_year) VALUES ' . $placeholders
                . ' ON DUPLICATE KEY UPDATE teacher_id = IF(teacher_id IS NULL, VALUES(teacher_id), teacher_id)';
            $params = [];
            foreach ($chunk as $row) {
                foreach ($row as $value) {
                    $params[] = $value;
                }
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            foreach ($chunk as [$classId, $subjectId, , $academicYear]) {
                $find->execute([$classId, $subjectId, $academicYear]);
                $recordId = (int)($find->fetchColumn() ?: 0);
                if ($existing[$classId . '|' . $subjectId . '|' . $academicYear] === 0) {
                    demoDataTrackRecord($pdo, 'class_subjects', $recordId);
                }
            }
        }
        return count($rows);
    }
}

if (!function_exists('demoDataEnsureExams')) {
    /**
     * Create one exam per class, subject and term, reusing existing demo exams.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<int, array{id: int, name: string}> $classes Classes keyed by grade.
     * @param array<string, array{id: int, name: string, code: string}> $subjects Subjects keyed by code.
     * @param array<int, array{label: string, exam_date: string, due_date: string, index: int}> $terms Term metadata.
     * @param string $year Academic year label.
     * @param int $adminId Record owner.
     * @return array{exams: array<int, array<string, mixed>>, created: int} Exam rows and created count.
     */
    function demoDataEnsureExams(PDO $pdo, array $classes, array $subjects, array $terms, string $year, int $adminId): array {
        $find = $pdo->prepare('SELECT id, exam_name, class_id, subject_id, term FROM exams WHERE academic_year = ?');
        $find->execute([$year]);
        $existing = [];
        foreach ($find->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = (int)$row['class_id'] . '|' . (int)$row['subject_id'] . '|' . $row['term'] . '|' . $row['exam_name'];
            $existing[$key] = ['id' => (int)$row['id']];
        }
        $insert = $pdo->prepare('INSERT INTO exams (exam_name, exam_type, class_id, section_id, subject_id, academic_year, term, exam_date, max_marks, weight, created_by) VALUES (?, ?, ?, NULL, ?, ?, ?, ?, 100.00, 100.00, ?)');
        $exams = [];
        $created = 0;
        foreach ($classes as $grade => $class) {
            foreach ($subjects as $subject) {
                foreach ($terms as $term) {
                    $name = $class['name'] . ' ' . $subject['name'] . ' ' . $term['label'] . ' Exam';
                    $key = $class['id'] . '|' . $subject['id'] . '|' . $term['label'] . '|' . $name;
                    $examType = (int)$term['index'] === 2 ? 'Final' : 'Midterm';
                    if (isset($existing[$key])) {
                        $examId = $existing[$key]['id'];
                    } else {
                        $insert->execute([$name, $examType, $class['id'], $subject['id'], $year, $term['label'], $term['exam_date'], $adminId > 0 ? $adminId : null]);
                        $examId = (int)$pdo->lastInsertId();
                        demoDataTrackRecord($pdo, 'exams', $examId);
                        $existing[$key] = ['id' => $examId];
                        $created++;
                    }
                    $exams[] = [
                        'exam_id' => $examId,
                        'grade' => (int)$grade,
                        'subject_code' => $subject['code'],
                        'term_index' => (int)$term['index'],
                    ];
                }
            }
        }
        return ['exams' => $exams, 'created' => $created];
    }
}

if (!function_exists('demoDataSubjectAdjustment')) {
    /**
     * Subject difficulty offset applied to a student's baseline ability.
     *
     * @param string $subjectCode Subject code.
     * @return float Percentage offset.
     */
    function demoDataSubjectAdjustment(string $subjectCode): float {
        $map = [
            'ENG' => 2.0, 'MATH' => -4.0, 'PHY' => -6.0, 'CHEM' => -4.0, 'BIO' => -2.0, 'IT' => 1.0,
            'CIV' => 4.0, 'GEO' => 3.0, 'HIS' => 2.0, 'AMH' => 3.0, 'PE' => 7.0, 'BUS' => 1.0,
        ];
        return $map[$subjectCode] ?? 0.0;
    }
}

if (!function_exists('demoDataBandProfile')) {
    /**
     * Ability band profiles (one of each band per class for realistic spread).
     *
     * @param int $band Band index 0–4.
     * @return array{base: float, trend: float} Baseline and per-term trend.
     */
    function demoDataBandProfile(int $band): array {
        $profiles = [
            ['base' => 90.0, 'trend' => 1.5],
            ['base' => 81.0, 'trend' => 0.0],
            ['base' => 71.0, 'trend' => 2.5],
            ['base' => 63.0, 'trend' => -2.5],
            ['base' => 50.0, 'trend' => 1.0],
        ];
        return $profiles[$band % 5];
    }
}

if (!function_exists('demoDataMarks')) {
    /**
     * Deterministic percentage score for a student, subject and term.
     *
     * Ability bands are rotated by grade so siblings across grades have varied
     * profiles, and every class still contains one student of each band.
     *
     * @param int $studentNo Student number 1–60.
     * @param int $grade Grade 1–12.
     * @param int $slot Slot within the class 0–4.
     * @param string $subjectCode Subject code.
     * @param int $termIndex Term index 0–2.
     * @return float Percentage score between 28 and 99.
     */
    function demoDataMarks(int $studentNo, int $grade, int $slot, string $subjectCode, int $termIndex): float {
        $band = ($slot + $grade) % 5;
        $profile = demoDataBandProfile($band);
        $noise = demoDataNoise('marks|' . $studentNo . '|' . $subjectCode . '|' . $termIndex, 4);
        $value = $profile['base'] + demoDataSubjectAdjustment($subjectCode) + ($profile['trend'] * $termIndex) + $noise;
        return round(max(28.0, min(99.0, $value)), 1);
    }
}

if (!function_exists('demoDataResultRemark')) {
    /**
     * Teacher-style remark for a score.
     *
     * @param float $percentage Percentage score.
     * @return string Remark text.
     */
    function demoDataResultRemark(float $percentage): string {
        if ($percentage >= 90.0) {
            return 'Outstanding mastery of the concepts.';
        }
        if ($percentage >= 80.0) {
            return 'Strong performance; keep up the good work.';
        }
        if ($percentage >= 70.0) {
            return 'Good understanding; revise key topics.';
        }
        if ($percentage >= 60.0) {
            return 'Satisfactory; more practice recommended.';
        }
        if ($percentage >= 50.0) {
            return 'Needs improvement; attend remedial sessions.';
        }
        return 'Needs support and close follow-up.';
    }
}

if (!function_exists('demoDataBulkUpsertResults')) {
    /**
     * Insert or update exam results in chunks.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<int, array<string, mixed>> $rows Result rows.
     */
    function demoDataBulkUpsertResults(PDO $pdo, array $rows): void {
        foreach (array_chunk($rows, 100) as $chunk) {
            $existing = demoDataFindByKeys($pdo, 'exam_results', $chunk, ['exam_id', 'student_id']);
            $placeholders = implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?)'));
            $sql = 'INSERT IGNORE INTO exam_results (exam_id, student_id, marks_obtained, grade, remarks) VALUES ' . $placeholders;
            $params = [];
            foreach ($chunk as $row) {
                $params[] = $row['exam_id'];
                $params[] = $row['student_id'];
                $params[] = $row['marks'];
                $params[] = $row['grade'];
                $params[] = $row['remarks'];
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            demoDataTrackNewCompositeRows($pdo, 'exam_results', $chunk, ['exam_id', 'student_id'], $existing);
        }
    }
}

if (!function_exists('demoDataEnsureResults')) {
    /**
     * Generate and save marks for every student, subject and term.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<int, array<string, mixed>> $exams Exam rows.
     * @param array<int, array<int, array<string, mixed>>> $studentsByGrade Students keyed by grade.
     * @return array<int, array<string, mixed>> Result rows upserted.
     */
    function demoDataEnsureResults(PDO $pdo, array $exams, array $studentsByGrade): array {
        $rows = [];
        foreach ($exams as $exam) {
            foreach ($studentsByGrade[$exam['grade']] ?? [] as $student) {
                $marks = demoDataMarks(
                    (int)$student['student_no'],
                    (int)$exam['grade'],
                    (int)$student['slot'],
                    $exam['subject_code'],
                    (int)$exam['term_index']
                );
                $rows[] = [
                    'exam_id' => (int)$exam['exam_id'],
                    'student_id' => (int)$student['student_id'],
                    'marks' => $marks,
                    'grade' => demoDataGrade($marks),
                    'remarks' => demoDataResultRemark($marks),
                ];
            }
        }
        demoDataBulkUpsertResults($pdo, $rows);
        return $rows;
    }
}

if (!function_exists('demoDataAttendanceProfile')) {
    /**
     * Expected attendance percentage for a student.
     *
     * @param int $studentNo Student number.
     * @return int Present-rate baseline 76–94.
     */
    function demoDataAttendanceProfile(int $studentNo): int {
        $rates = [94, 91, 88, 84, 80, 76];
        return $rates[$studentNo % 6];
    }
}

if (!function_exists('demoDataAttendanceStatus')) {
    /**
     * Deterministic attendance status for a student/date.
     *
     * @param string $key Deterministic key.
     * @param int $presentRate Baseline present percentage.
     * @return string present, late, excused or absent.
     */
    function demoDataAttendanceStatus(string $key, int $presentRate): string {
        $roll = demoDataHashPercent($key);
        if ($roll < $presentRate) {
            return 'present';
        }
        if ($roll < $presentRate + 3) {
            return 'late';
        }
        if ($roll < $presentRate + 5) {
            return 'excused';
        }
        return 'absent';
    }
}

if (!function_exists('demoDataAttendanceRemark')) {
    /**
     * Remark text for an attendance status.
     *
     * @param string $status Attendance status.
     * @param string $key Deterministic key.
     * @return string Remark or empty string.
     */
    function demoDataAttendanceRemark(string $status, string $key): string {
        if ($status === 'present') {
            return '';
        }
        if ($status === 'late') {
            return 'Arrived late to class';
        }
        if ($status === 'excused') {
            return demoDataHashPercent('excused|' . $key) % 2 === 0 ? 'Excused — medical appointment' : 'Excused — family event';
        }
        return demoDataHashPercent('absent|' . $key) % 2 === 0 ? 'Unexcused absence' : 'Absent — no notice';
    }
}

if (!function_exists('demoDataBulkUpsertAttendance')) {
    /**
     * Insert or update attendance rows in chunks.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<int, array<string, mixed>> $rows Attendance rows.
     */
    function demoDataBulkUpsertAttendance(PDO $pdo, array $rows): void {
        foreach (array_chunk($rows, 100) as $chunk) {
            $existing = demoDataFindByKeys($pdo, 'attendance', $chunk, ['student_id', 'attendance_date']);
            $placeholders = implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?)'));
            $sql = 'INSERT IGNORE INTO attendance (student_id, class_id, section_id, attendance_date, status, remarks, marked_by) VALUES ' . $placeholders;
            $params = [];
            foreach ($chunk as $row) {
                $params[] = $row['student_id'];
                $params[] = $row['class_id'];
                $params[] = $row['section_id'];
                $params[] = $row['attendance_date'];
                $params[] = $row['status'];
                $params[] = $row['remarks'];
                $params[] = $row['marked_by'];
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            demoDataTrackNewCompositeRows($pdo, 'attendance', $chunk, ['student_id', 'attendance_date'], $existing);
        }
    }
}

if (!function_exists('demoDataEnsureAttendance')) {
    /**
     * Save attendance for the most recent school days of the academic year.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<int, array<int, array<string, mixed>>> $studentsByGrade Students keyed by grade.
     * @param array<int, array{id: int, name: string}> $classes Classes keyed by grade.
     * @param string $yearStart Academic year start date.
     * @param string $yearEnd Academic year end date.
     * @param string $today Today's date.
     * @param int $markedBy User id recorded as marker.
     * @return array<int, array<string, mixed>> Attendance rows upserted.
     */
    function demoDataEnsureAttendance(PDO $pdo, array $studentsByGrade, array $classes, string $yearStart, string $yearEnd, string $today, int $markedBy): array {
        $end = $today < $yearEnd ? $today : $yearEnd;
        $dates = demoDataSchoolDays($yearStart, $end, (int)demoDataPlan()['attendance_days']);
        if (!$dates) {
            return [];
        }
        $rows = [];
        foreach ($studentsByGrade as $grade => $students) {
            $class = $classes[$grade];
            foreach ($students as $student) {
                $rate = demoDataAttendanceProfile((int)$student['student_no']);
                foreach ($dates as $date) {
                    $key = $student['student_no'] . '|' . $date;
                    $status = demoDataAttendanceStatus($key, $rate);
                    $rows[] = [
                        'student_id' => (int)$student['student_id'],
                        'class_id' => (int)$class['id'],
                        'section_id' => (int)$student['section_id'],
                        'attendance_date' => $date,
                        'status' => $status,
                        'remarks' => demoDataAttendanceRemark($status, $key),
                        'marked_by' => $markedBy > 0 ? $markedBy : null,
                    ];
                }
            }
        }
        demoDataBulkUpsertAttendance($pdo, $rows);
        return $rows;
    }
}

if (!function_exists('demoDataTuitionAmount')) {
    /**
     * Tuition amount per term for a grade.
     *
     * @param int $grade Grade 1–12.
     * @return float Amount.
     */
    function demoDataTuitionAmount(int $grade): float {
        if ($grade <= 4) {
            return 1800.0;
        }
        if ($grade <= 8) {
            return 2200.0;
        }
        if ($grade <= 10) {
            return 2800.0;
        }
        return 3200.0;
    }
}

if (!function_exists('demoDataFeeStructureDefinitions')) {
    /**
     * Fee structure definitions for a class.
     *
     * @param int $grade Grade 1–12.
     * @param array<int, array{label: string, exam_date: string, due_date: string, index: int}> $terms Term metadata.
     * @param string $yearStart Academic year start date.
     * @return array<int, array<string, mixed>> Fee definitions.
     */
    function demoDataFeeStructureDefinitions(int $grade, array $terms, string $yearStart): array {
        $tuition = demoDataTuitionAmount($grade);
        return [
            ['fee_name' => 'Tuition Fee', 'term' => $terms[0]['label'], 'amount' => $tuition, 'due_date' => $terms[0]['due_date'], 'description' => 'Tuition for ' . $terms[0]['label']],
            ['fee_name' => 'Registration Fee', 'term' => $terms[0]['label'], 'amount' => 500.0, 'due_date' => demoDataDateAfter($yearStart, 15), 'description' => 'Annual registration and student records'],
            ['fee_name' => 'Tuition Fee', 'term' => $terms[1]['label'], 'amount' => $tuition, 'due_date' => $terms[1]['due_date'], 'description' => 'Tuition for ' . $terms[1]['label']],
            ['fee_name' => 'Lab & Library Fee', 'term' => $terms[1]['label'], 'amount' => 300.0, 'due_date' => $terms[1]['due_date'], 'description' => 'Laboratory, library and learning resources'],
            ['fee_name' => 'Tuition Fee', 'term' => $terms[2]['label'], 'amount' => $tuition, 'due_date' => $terms[2]['due_date'], 'description' => 'Tuition for ' . $terms[2]['label']],
        ];
    }
}

if (!function_exists('demoDataBulkUpsertFeeStructures')) {
    /**
     * Insert or update fee structures in chunks.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<int, array<string, mixed>> $rows Fee structure rows.
     */
    function demoDataBulkUpsertFeeStructures(PDO $pdo, array $rows): void {
        foreach (array_chunk($rows, 60) as $chunk) {
            $existing = demoDataFindByKeys($pdo, 'fee_structures', $chunk, ['class_id', 'fee_name', 'academic_year', 'term']);
            $placeholders = implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?)'));
            $sql = 'INSERT IGNORE INTO fee_structures (class_id, fee_name, amount, academic_year, term, due_date, description) VALUES ' . $placeholders;
            $params = [];
            foreach ($chunk as $row) {
                $params[] = $row['class_id'];
                $params[] = $row['fee_name'];
                $params[] = $row['amount'];
                $params[] = $row['academic_year'];
                $params[] = $row['term'];
                $params[] = $row['due_date'];
                $params[] = $row['description'];
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            demoDataTrackNewCompositeRows($pdo, 'fee_structures', $chunk, ['class_id', 'fee_name', 'academic_year', 'term'], $existing);
        }
    }
}

if (!function_exists('demoDataEnsureFeeStructures')) {
    /**
     * Create fee structures for every class and load them for payment generation.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<int, array{id: int, name: string}> $classes Classes keyed by grade.
     * @param array<int, array{label: string, exam_date: string, due_date: string, index: int}> $terms Term metadata.
     * @param string $year Academic year label.
     * @param string $yearStart Academic year start date.
     * @return array{rows: array<int, array<string, mixed>>, by_grade: array<int, array<int, array<string, mixed>>>} Structures.
     */
    function demoDataEnsureFeeStructures(PDO $pdo, array $classes, array $terms, string $year, string $yearStart): array {
        $rows = [];
        foreach ($classes as $grade => $class) {
            foreach (demoDataFeeStructureDefinitions((int)$grade, $terms, $yearStart) as $definition) {
                $rows[] = [
                    'class_id' => (int)$class['id'],
                    'fee_name' => $definition['fee_name'],
                    'amount' => $definition['amount'],
                    'academic_year' => $year,
                    'term' => $definition['term'],
                    'due_date' => $definition['due_date'],
                    'description' => $definition['description'],
                ];
            }
        }
        demoDataBulkUpsertFeeStructures($pdo, $rows);
        $classGrade = [];
        foreach ($classes as $grade => $class) {
            $classGrade[(int)$class['id']] = (int)$grade;
        }
        $find = $pdo->prepare('SELECT id, class_id, fee_name, term, amount, due_date FROM fee_structures WHERE academic_year = ? ORDER BY id ASC');
        $find->execute([$year]);
        $byGrade = [];
        foreach ($find->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $grade = $classGrade[(int)$row['class_id']] ?? 0;
            if ($grade === 0) {
                continue;
            }
            $byGrade[$grade][] = [
                'id' => (int)$row['id'],
                'fee_name' => $row['fee_name'],
                'term' => $row['term'],
                'amount' => (float)$row['amount'],
                'due_date' => $row['due_date'] ?? '',
            ];
        }
        return ['rows' => $rows, 'by_grade' => $byGrade];
    }
}

if (!function_exists('demoDataFeeDecision')) {
    /**
     * Decide whether a student pays a fee in full, partially or not at all.
     *
     * @param int $studentNo Student number.
     * @param int $feeIndex Fee index within the class list.
     * @param bool $payable Whether the fee is due soon enough to be paid.
     * @return string full, partial or none.
     */
    function demoDataFeeDecision(int $studentNo, int $feeIndex, bool $payable): string {
        if (!$payable) {
            return 'none';
        }
        $roll = demoDataHashPercent('fee|' . $studentNo . '|' . $feeIndex);
        if ($feeIndex === 1) {
            return $roll < 90 ? 'full' : 'partial';
        }
        if ($studentNo % 11 === 0) {
            return 'none';
        }
        if ($roll < 66) {
            return 'full';
        }
        if ($roll < 86) {
            return 'partial';
        }
        return 'none';
    }
}

if (!function_exists('demoDataPaymentDate')) {
    /**
     * Choose a realistic payment date before today.
     *
     * @param string $dueDate Fee due date.
     * @param string $today Today's date.
     * @param string $yearStart Academic year start date.
     * @param int $studentNo Student number.
     * @param int $feeIndex Fee index.
     * @return string Payment date.
     */
    function demoDataPaymentDate(string $dueDate, string $today, string $yearStart, int $studentNo, int $feeIndex): string {
        $base = $dueDate <= $today ? $dueDate : $today;
        $date = new DateTimeImmutable($base);
        $days = demoDataHashPercent('paydate|' . $studentNo . '|' . $feeIndex) % 16;
        $date = $date->modify('-' . $days . ' days');
        $start = new DateTimeImmutable($yearStart);
        $end = new DateTimeImmutable($today);
        if ($date < $start) {
            $date = $start;
        }
        if ($date > $end) {
            $date = $end;
        }
        return $date->format('Y-m-d');
    }
}

if (!function_exists('demoDataPaymentMethod')) {
    /**
     * Cycle payment methods across fee payments.
     *
     * @param int $studentNo Student number.
     * @param int $feeIndex Fee index.
     * @return string Payment method key.
     */
    function demoDataPaymentMethod(int $studentNo, int $feeIndex): string {
        $methods = ['cash', 'bank_transfer', 'telebirr', 'cbe_birr', 'card'];
        return $methods[($studentNo + $feeIndex) % count($methods)];
    }
}

if (!function_exists('demoDataBulkUpsertFeePayments')) {
    /**
     * Insert or update fee payments in chunks, keyed by receipt number.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<int, array<string, mixed>> $rows Payment rows.
     */
    function demoDataBulkUpsertFeePayments(PDO $pdo, array $rows): void {
        foreach (array_chunk($rows, 100) as $chunk) {
            $existing = demoDataFindByKeys($pdo, 'fee_payments', $chunk, ['receipt_no']);
            $placeholders = implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'));
            $sql = 'INSERT IGNORE INTO fee_payments (student_id, fee_structure_id, amount_paid, payment_date, academic_year, method, reference, receipt_no, notes, recorded_by) VALUES ' . $placeholders;
            $params = [];
            foreach ($chunk as $row) {
                $params[] = $row['student_id'];
                $params[] = $row['fee_structure_id'];
                $params[] = $row['amount_paid'];
                $params[] = $row['payment_date'];
                $params[] = $row['academic_year'];
                $params[] = $row['method'];
                $params[] = $row['reference'];
                $params[] = $row['receipt_no'];
                $params[] = $row['notes'];
                $params[] = $row['recorded_by'];
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            demoDataTrackNewCompositeRows($pdo, 'fee_payments', $chunk, ['receipt_no'], $existing);
        }
    }
}

if (!function_exists('demoDataEnsureFeePayments')) {
    /**
     * Generate paid, partial and outstanding payments for demo students.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<int, array<int, array<string, mixed>>> $studentsByGrade Students keyed by grade.
     * @param array<int, array<int, array<string, mixed>>> $feeByGrade Fee structures keyed by grade.
     * @param string $year Academic year label.
     * @param string $today Today's date.
     * @param string $yearStart Academic year start date.
     * @param int $adminId User recording payments.
     * @return array<int, array<string, mixed>> Payment rows upserted.
     */
    function demoDataEnsureFeePayments(PDO $pdo, array $studentsByGrade, array $feeByGrade, string $year, string $today, string $yearStart, int $adminId): array {
        $payableUntil = demoDataDateAfter($today, 45);
        $yearPrefix = substr($yearStart, 0, 4);
        $rows = [];
        foreach ($studentsByGrade as $grade => $students) {
            $fees = $feeByGrade[(int)$grade] ?? [];
            foreach ($students as $student) {
                foreach ($fees as $feeIndex => $fee) {
                    if ($fee['due_date'] > $payableUntil) {
                        continue;
                    }
                    $studentNo = (int)$student['student_no'];
                    $decision = demoDataFeeDecision($studentNo, (int)$feeIndex, true);
                    if ($decision === 'none') {
                        continue;
                    }
                    $ratio = $decision === 'full' ? 100 : 40 + (demoDataHashPercent('partial|' . $studentNo . '|' . $feeIndex) % 40);
                    $amount = round(((float)$fee['amount']) * $ratio / 100, 2);
                    if ($amount <= 0) {
                        continue;
                    }
                    $receipt = sprintf('DEMO-SMP-%s-%04d-%02d', $yearPrefix, $studentNo, (int)$feeIndex + 1);
                    $rows[] = [
                        'student_id' => (int)$student['student_id'],
                        'fee_structure_id' => (int)$fee['id'],
                        'amount_paid' => $amount,
                        'payment_date' => demoDataPaymentDate($fee['due_date'], $today, $yearStart, $studentNo, (int)$feeIndex),
                        'academic_year' => $year,
                        'method' => demoDataPaymentMethod($studentNo, (int)$feeIndex),
                        'reference' => 'REF-' . $studentNo . '-' . ((int)$feeIndex + 1),
                        'receipt_no' => $receipt,
                        'notes' => $decision === 'full' ? 'Paid in full for ' . $fee['fee_name'] : 'Partial payment — balance outstanding',
                        'recorded_by' => $adminId > 0 ? $adminId : null,
                    ];
                }
            }
        }
        demoDataBulkUpsertFeePayments($pdo, $rows);
        return $rows;
    }
}

if (!function_exists('demoDataMarkPresence')) {
    /**
     * Make a few demo accounts look recently active for the Active Users page.
     *
     * @param PDO $pdo Shared database connection.
     */
    function demoDataMarkPresence(PDO $pdo): void {
        $onlineEmails = [
            'teacher1@' . demoDataEmailDomain(),
            'parent1@' . demoDataEmailDomain(),
            'student1@' . demoDataEmailDomain(),
            'student41@' . demoDataEmailDomain(),
            'teacher2@' . demoDataEmailDomain(),
        ];
        $activate = $pdo->prepare(
            "UPDATE users u
             JOIN `demo_data_seed_records` tracked ON tracked.table_name = 'users' AND tracked.record_id = u.id
             SET u.online = 1, u.last_active = ?, u.last_login = COALESCE(u.last_login, ?)
             WHERE u.email = ? AND u.last_active IS NULL"
        );
        foreach ($onlineEmails as $index => $email) {
            $lastActive = date('Y-m-d H:i:s', time() - $index * 240);
            $activate->execute([$lastActive, $lastActive, $email]);
        }
        $recent = $pdo->prepare(
            "UPDATE users u
             JOIN `demo_data_seed_records` tracked ON tracked.table_name = 'users' AND tracked.record_id = u.id
             SET u.last_active = ?
             WHERE u.email LIKE ? AND u.online = 0 AND u.last_active IS NULL"
        );
        $recent->execute([date('Y-m-d H:i:s', time() - 86400), demoDataDemoEmailPattern()]);
    }
}

if (!function_exists('demoDataRunCrmSeeder')) {
    /**
     * Run the CRM/demo content module when it is installed.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<string, mixed> $context Demo context for the CRM module.
     * @return array<string, mixed> CRM module result.
     */
    function demoDataRunCrmSeeder(PDO $pdo, array $context): array {
        $empty = ['inserted' => [], 'updated' => [], 'totals' => [], 'notes' => []];
        if (!is_file(__DIR__ . '/demo_crm_engine.php')) {
            $empty['notes'][] = 'CRM content module (includes/demo_crm_engine.php) is not installed; only academic data was seeded.';
            return $empty;
        }
        require_once __DIR__ . '/demo_crm_engine.php';
        if (!function_exists('demoCrmSeed')) {
            $empty['notes'][] = 'CRM content module did not expose demoCrmSeed(); only academic data was seeded.';
            return $empty;
        }
        $result = demoCrmSeed($pdo, $context);
        return is_array($result) ? $result : $empty;
    }
}

if (!function_exists('demoDataBuildCrmContext')) {
    /**
     * Build the shared context passed to the CRM demo module.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<string, mixed> $meta Year/date metadata.
     * @param array<int, array<string, mixed>> $teachers Teacher rows.
     * @param array<int, array<string, mixed>> $parents Parent rows.
     * @param array<int, array<string, mixed>> $students Student rows.
     * @param int $adminId Admin user id.
     * @return array<string, mixed> CRM seeding context.
     */
    function demoDataBuildCrmContext(PDO $pdo, array $meta, array $teachers, array $parents, array $students, int $adminId): array {
        $teacherRows = [];
        $userIds = [];
        foreach ($teachers as $teacher) {
            $teacherRows[] = [
                'user_id' => (int)$teacher['user_id'],
                'teacher_id' => (int)$teacher['teacher_id'],
                'name' => $teacher['name'],
                'username' => $teacher['username'],
                'subject' => $teacher['subject_name'],
            ];
            $userIds[] = (int)$teacher['user_id'];
        }
        $parentRows = [];
        foreach ($parents as $parent) {
            $parentRows[] = [
                'user_id' => (int)$parent['user_id'],
                'parent_id' => (int)$parent['parent_id'],
                'name' => $parent['name'],
                'username' => $parent['username'],
                'student_ids' => array_map('intval', $parent['student_ids']),
            ];
            $userIds[] = (int)$parent['user_id'];
        }
        $studentRows = [];
        foreach ($students as $student) {
            $studentRows[] = [
                'student_id' => (int)$student['student_id'],
                'user_id' => (int)$student['user_id'],
                'name' => $student['name'],
                'username' => $student['username'],
                'class_name' => $student['class_name'],
                'section_name' => $student['section_name'],
                'parent_user_ids' => array_map('intval', $student['parent_user_ids']),
                'parent_ids' => array_map('intval', $student['parent_ids']),
            ];
            $userIds[] = (int)$student['user_id'];
        }
        $userIds = array_values(array_unique($userIds));
        sort($userIds);
        return [
            'admin_id' => $adminId,
            'admin_name' => demoDataUserName($pdo, $adminId),
            'year' => $meta['year'],
            'year_start' => $meta['year_start'],
            'year_end' => $meta['year_end'],
            'today' => $meta['today'],
            'teachers' => $teacherRows,
            'parents' => $parentRows,
            'students' => $studentRows,
            'demo_user_ids' => $userIds,
        ];
    }
}

if (!function_exists('demoDataResolveAdminId')) {
    /**
     * Choose the account that owns generated records.
     *
     * @param PDO $pdo Shared database connection.
     * @param int|null $adminUserId Explicit owner id, when supplied.
     * @return int Owner user id, or 0 when no account exists.
     */
    function demoDataResolveAdminId(PDO $pdo, ?int $adminUserId): int {
        if ($adminUserId !== null && $adminUserId > 0) {
            return $adminUserId;
        }
        return demoDataAdminId($pdo);
    }
}

if (!function_exists('demoDataApplyCore')) {
    /**
     * Run all seeding steps inside one transaction.
     *
     * @param PDO $pdo Shared database connection.
     * @param array<string, mixed> $ctx Seeding context built by demoDataSeed().
     * @return array<string, mixed> Intermediate results used for the summary.
     * @throws Throwable When a step fails; the transaction is rolled back.
     */
    function demoDataApplyCore(PDO $pdo, array $ctx): array {
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $teacherInfo = demoDataEnsureTeachers($pdo, $ctx['roles'], $ctx['subjects'], $ctx['password_hash'], $ctx['year_start']);
            $directory = demoDataBuildDirectory($ctx['year_start']);
            $familyInfo = demoDataEnsureFamilies($pdo, $directory, $ctx['classes'], $ctx['roles'], $ctx['password_hash']);
            $assignments = demoDataUpsertClassSubjects($pdo, $ctx['classes'], $ctx['subjects'], $teacherInfo['teachers'], $ctx['year']);
            $studentsByGrade = demoDataGroupStudentsByGrade($familyInfo['students']);
            $examInfo = demoDataEnsureExams($pdo, $ctx['classes'], $ctx['subjects'], $ctx['terms'], $ctx['year'], $ctx['admin_id']);
            $resultRows = demoDataEnsureResults($pdo, $examInfo['exams'], $studentsByGrade);
            $markerUserId = $teacherInfo['teachers'] ? (int)$teacherInfo['teachers'][0]['user_id'] : $ctx['admin_id'];
            $attendanceRows = demoDataEnsureAttendance($pdo, $studentsByGrade, $ctx['classes'], $ctx['year_start'], $ctx['year_end'], $ctx['today'], $markerUserId);
            $feeInfo = demoDataEnsureFeeStructures($pdo, $ctx['classes'], $ctx['terms'], $ctx['year'], $ctx['year_start']);
            $paymentRows = demoDataEnsureFeePayments($pdo, $studentsByGrade, $feeInfo['by_grade'], $ctx['year'], $ctx['today'], $ctx['year_start'], $ctx['admin_id']);
            $meta = ['year' => $ctx['year'], 'year_start' => $ctx['year_start'], 'year_end' => $ctx['year_end'], 'today' => $ctx['today']];
            $crmContext = demoDataBuildCrmContext($pdo, $meta, $teacherInfo['teachers'], $familyInfo['parents'], $familyInfo['students'], $ctx['admin_id']);
            $crmResult = demoDataRunCrmSeeder($pdo, $crmContext);
            demoDataMarkPresence($pdo);
            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return [
            'teachers' => $teacherInfo,
            'family' => $familyInfo,
            'assignments' => $assignments,
            'results' => $resultRows,
            'attendance' => $attendanceRows,
            'payments' => $paymentRows,
            'crm' => $crmResult,
        ];
    }
}

if (!function_exists('demoDataNormalizeCrmResult')) {
    /**
     * Normalise the CRM module result so missing keys never break the summary.
     *
     * @param mixed $crmResult Raw result from demoCrmSeed().
     * @return array{inserted: array<string, int>, updated: array<string, int>, totals: array<string, int>, notes: array<int, string>} Normalised result.
     */
    function demoDataNormalizeCrmResult($crmResult): array {
        $normalized = ['inserted' => [], 'updated' => [], 'totals' => [], 'notes' => []];
        if (!is_array($crmResult)) {
            return $normalized;
        }
        foreach ($normalized as $key => $empty) {
            if (isset($crmResult[$key]) && is_array($crmResult[$key])) {
                $normalized[$key] = $crmResult[$key];
            }
        }
        return $normalized;
    }
}

if (!function_exists('demoDataMergeCounts')) {
    /**
     * Merge one count map into another, casting values to integers.
     *
     * @param array<string, int> $target Target map (modified in place).
     * @param array<string, mixed> $source Source map.
     */
    function demoDataMergeCounts(array &$target, array $source): void {
        foreach ($source as $key => $value) {
            $target[$key] = (int)$value;
        }
    }
}

if (!function_exists('demoDataBuildSummary')) {
    /**
     * Combine before/after counts and CRM totals into the seeding summary.
     *
     * @param array<string, int> $before Academic counts before seeding.
     * @param array<string, int> $after Academic counts after seeding.
     * @param array<string, int> $people Demo account totals.
     * @param array<string, mixed> $run Results from demoDataApplyCore().
     * @param array<string, mixed> $crm Normalised CRM result.
     * @return array<string, mixed> Seeding summary.
     */
    function demoDataBuildSummary(array $before, array $after, array $people, array $run, array $crm): array {
        $academicKeys = ['class_subjects', 'exams', 'exam_results', 'attendance', 'fee_structures', 'fee_payments'];
        $inserted = [
            'students' => (int)$run['family']['created_students'],
            'teachers' => (int)$run['teachers']['created'],
            'parents' => (int)$run['family']['created_parents'],
            'parent_links' => (int)$run['family']['created_links'],
        ];
        $totals = [
            'students' => (int)$people['demo_students'],
            'teachers' => (int)$people['demo_teachers'],
            'parents' => (int)$people['demo_parents'],
            'parent_links' => (int)$people['demo_parent_links'],
        ];
        foreach ($academicKeys as $key) {
            $inserted[$key] = max(0, $after[$key] - $before[$key]);
            $totals[$key] = $after[$key];
        }
        $totals['class_subjects'] = max((int)$run['assignments'], $totals['class_subjects']);
        $totals['exam_results_planned'] = count($run['results']);
        $totals['attendance_planned'] = count($run['attendance']);
        $totals['fee_payments_planned'] = count($run['payments']);
        demoDataMergeCounts($inserted, $crm['inserted']);
        demoDataMergeCounts($totals, $crm['totals']);
        $notes = $crm['notes'];
        $notes[] = 'Existing records were kept; re-running Sample Data matches the demo rows and adds nothing twice.';
        return ['inserted' => $inserted, 'updated' => $crm['updated'], 'totals' => $totals, 'notes' => array_values($notes)];
    }
}

if (!function_exists('demoDataSeed')) {
    /**
     * Seed the complete demo dataset.
     *
     * Existing records are preserved. Demo rows are matched by stable keys
     * (reserved emails, exam names, receipt numbers, etc.) so re-running is
     * safe and never duplicates them.
     *
     * @param PDO $pdo Shared database connection.
     * @param int|null $adminUserId Optional owner id; defaults to the first admin.
     * @return array<string, mixed> Seeding summary with inserted/totals/notes.
     * @throws Throwable When a database step fails; the transaction is rolled back.
     */
    function demoDataSeed(PDO $pdo, ?int $adminUserId = null): array {
        demoDataAssertDemoEnvironment($pdo);
        demoDataEnsureManifest($pdo);
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $today = date('Y-m-d');
            demoDataCaptureAcademicYearState($pdo);
            $adminId = demoDataResolveAdminId($pdo, $adminUserId);
            $yearInfo = demoDataEnsureAcademicYear($pdo, $today);
            $ctx = [
                'roles' => demoDataEnsureRoles($pdo),
                'password_hash' => password_hash(demoDataPassword(), PASSWORD_DEFAULT),
                'subjects' => demoDataEnsureSubjects($pdo),
                'classes' => demoDataEnsureClasses($pdo),
                'terms' => demoDataTermMeta($yearInfo['start'], $yearInfo['end'], $today),
                'year' => $yearInfo['name'],
                'year_start' => $yearInfo['start'],
                'year_end' => $yearInfo['end'],
                'today' => $today,
                'admin_id' => $adminId,
            ];
            $before = demoDataAcademicTotals($pdo, $ctx['year'], $ctx['year_start'], $ctx['year_end']);
            $run = demoDataApplyCore($pdo, $ctx);
            $after = demoDataAcademicTotals($pdo, $ctx['year'], $ctx['year_start'], $ctx['year_end']);
            $people = demoDataDemoPeopleTotals($pdo);
            $crm = demoDataNormalizeCrmResult($run['crm']);
            $summary = demoDataBuildSummary($before, $after, $people, $run, $crm);
            $summary['meta'] = [
                'year' => $ctx['year'],
                'today' => $today,
                'attendance_days' => count(demoDataSchoolDays($ctx['year_start'], $today < $ctx['year_end'] ? $today : $ctx['year_end'], (int)demoDataPlan()['attendance_days'])),
            ];
            $summary['academic_year'] = $ctx['year'];
            $summary['admin_id'] = $adminId;
            if ($ownsTransaction) {
                $pdo->commit();
            }
            return $summary;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}

if (!function_exists('demoDataCredentials')) {
    /**
     * List generated demo accounts grouped by role.
     *
     * @param PDO $pdo Shared database connection.
     * @return array{students: array<int, array<string, mixed>>, teachers: array<int, array<string, mixed>>, parents: array<int, array<string, mixed>>} Grouped accounts.
     */
    function demoDataCredentials(PDO $pdo): array {
        $stmt = $pdo->prepare("SELECT u.username, u.email, u.first_name, u.last_name, r.role_name
            FROM users u LEFT JOIN roles r ON r.id = u.role_id
            WHERE u.email LIKE ? ORDER BY u.username ASC");
        $stmt->execute([demoDataDemoEmailPattern()]);
        $groups = ['students' => [], 'teachers' => [], 'parents' => []];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $role = strtolower($row['role_name'] ?? '');
            $key = $role . 's';
            if (!isset($groups[$key])) {
                continue;
            }
            $groups[$key][] = [
                'username' => $row['username'],
                'email' => $row['email'],
                'name' => trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
            ];
        }
        return $groups;
    }
}

if (!function_exists('demoDataKeyAccounts')) {
    /**
     * Pick a handful of representative demo accounts for quick sign-in cards.
     *
     * @param PDO $pdo Shared database connection.
     * @return array<int, array<string, string>> Key accounts with role and detail.
     */
    function demoDataKeyAccounts(PDO $pdo): array {
        $emails = [
            'teacher1' => 'Teacher — English, all grades',
            'parent1' => 'Parent — 3 children in Grades 1, 5 and 9',
            'student1' => 'Student — Grade 1',
            'student41' => 'Student — Grade 9',
            'student56' => 'Student — Grade 12',
        ];
        $stmt = $pdo->prepare("SELECT u.username, u.email, u.first_name, u.last_name, r.role_name, c.class_name, sec.section_name
            FROM users u
            LEFT JOIN roles r ON r.id = u.role_id
            LEFT JOIN students s ON s.user_id = u.id
            LEFT JOIN classes c ON c.id = s.class_id
            LEFT JOIN sections sec ON sec.id = s.section_id
            WHERE u.email LIKE ?");
        $stmt->execute([demoDataDemoEmailPattern()]);
        $byEmail = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byEmail[$row['email']] = $row;
        }
        $accounts = [];
        foreach ($emails as $prefix => $detail) {
            $email = $prefix . '@' . demoDataEmailDomain();
            if (!isset($byEmail[$email])) {
                continue;
            }
            $row = $byEmail[$email];
            $role = ucfirst(strtolower($row['role_name'] ?? 'demo'));
            $detailText = $detail;
            if (!empty($row['class_name'])) {
                $detailText = 'Student — ' . $row['class_name'] . ($row['section_name'] ? ' ' . $row['section_name'] : '');
            }
            $accounts[] = [
                'role' => $role,
                'name' => trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                'username' => $row['username'],
                'email' => $email,
                'detail' => $detailText,
            ];
        }
        return $accounts;
    }
}
