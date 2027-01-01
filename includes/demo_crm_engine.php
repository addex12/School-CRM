<?php
/**
 * Demo CRM seeding engine for School CRM.
 *
 * Seeds the communication and logging parts of the full demo dataset:
 * messages, announcements, events, notifications, support tickets, knowledge
 * base articles, feedback, e-mail templates, surveys and sample log rows.
 *
 * Every function is deterministic (no mt_rand/rand and no "now" dependent
 * values beyond the date supplied in the demo context) and idempotent: a
 * second run adds no duplicate rows. The module only declares functions and
 * performs no work when included.
 *
 * @package SchoolCRM\Demo
 */

function demoCrmTrackRecord(PDO $pdo, string $table, int $recordId): void
{
    if (!function_exists('demoDataTrackRecord')) {
        throw new RuntimeException('The academic demo-data engine must be loaded before the CRM demo-data engine.');
    }
    demoDataTrackRecord($pdo, $table, $recordId);
}

/**
 * Seed CRM/demo content.
 *
 * Runs every CRM seeder inside one transaction (or joins the caller's active
 * transaction) so an interrupted run leaves no partial demo data behind.
 *
 * @param PDO $pdo Shared database connection.
 * @param array<string, mixed> $context Demo context built by demo_data_engine.php.
 * @return array{inserted: array<string, int>, updated: array<string, int>, totals: array<string, int>, notes: array<int, string>}
 */
function demoCrmSeed(PDO $pdo, array $context): array
{
    $ctx = demoCrmPrepareContext($context);
    $result = demoCrmEmptyResult();
    $ownsTransaction = false;
    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
        $ownsTransaction = true;
    }

    try {
        $result = demoCrmMergeResult($result, demoCrmSeedMessages($pdo, $ctx));
        $result = demoCrmMergeResult($result, demoCrmSeedAnnouncements($pdo, $ctx));
        $result = demoCrmMergeResult($result, demoCrmSeedEvents($pdo, $ctx));
        $result = demoCrmMergeResult($result, demoCrmSeedNotifications($pdo, $ctx));
        $result = demoCrmMergeResult($result, demoCrmSeedTickets($pdo, $ctx));
        $result = demoCrmMergeResult($result, demoCrmSeedKnowledgeBase($pdo, $ctx));
        $result = demoCrmMergeResult($result, demoCrmSeedFeedback($pdo, $ctx));
        $result = demoCrmMergeResult($result, demoCrmSeedTemplates($pdo, $ctx));
        $result = demoCrmMergeResult($result, demoCrmSeedSurveys($pdo, $ctx));
        $result = demoCrmMergeResult($result, demoCrmSeedLogs($pdo, $ctx));
        if ($ownsTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $result['totals'] = demoCrmCollectTotals($pdo);
    return $result;
}

/**
 * Merge one seeder result into the accumulated result.
 *
 * @param array<string, mixed> $result Accumulated result.
 * @param array<string, mixed> $part Seeder result with inserted/updated/notes.
 * @return array<string, mixed>
 */
function demoCrmMergeResult(array $result, array $part): array
{
    $result['inserted'] = demoCrmAddCounts($result['inserted'], demoCrmRowValue($part, 'inserted', []));
    $result['updated'] = demoCrmAddCounts($result['updated'], demoCrmRowValue($part, 'updated', []));
    $notes = demoCrmRowValue($part, 'notes', []);
    if (is_array($notes) && $notes !== []) {
        $result['notes'] = array_merge($result['notes'], array_values($notes));
    }
    return $result;
}

/**
 * Add two count maps together.
 *
 * @param array<string, int> $base Base counts.
 * @param array<string, int> $extra Extra counts.
 * @return array<string, int>
 */
function demoCrmAddCounts(array $base, array $extra): array
{
    foreach ($extra as $key => $count) {
        $current = isset($base[$key]) ? $base[$key] : 0;
        $base[$key] = $current + demoCrmIntValue($count);
    }
    return $base;
}

/**
 * Build the empty result skeleton with every entity key present.
 *
 * @return array{inserted: array<string, int>, updated: array<string, int>, totals: array<string, int>, notes: array<int, string>}
 */
function demoCrmEmptyResult(): array
{
    $keys = [
        'messages', 'announcements', 'announcement_reads', 'events', 'notifications',
        'support_tickets', 'ticket_replies', 'knowledge_base', 'feedback', 'feedback_subjects',
        'templates', 'surveys', 'survey_categories', 'survey_fields', 'survey_roles',
        'survey_responses', 'response_data', 'audit_logs', 'system_logs', 'activity_logs',
    ];
    $zero = [];
    foreach ($keys as $key) {
        $zero[$key] = 0;
    }
    return ['inserted' => $zero, 'updated' => $zero, 'totals' => $zero, 'notes' => []];
}

/**
 * Read current row totals for every CRM table touched by this engine.
 *
 * @param PDO $pdo Database connection.
 * @return array<string, int>
 */
function demoCrmCollectTotals(PDO $pdo): array
{
    return [
        'messages' => (int)$pdo->query('SELECT COUNT(*) FROM messages')->fetchColumn(),
        'announcements' => (int)$pdo->query('SELECT COUNT(*) FROM announcements')->fetchColumn(),
        'announcement_reads' => (int)$pdo->query('SELECT COUNT(*) FROM announcement_reads')->fetchColumn(),
        'events' => (int)$pdo->query('SELECT COUNT(*) FROM events')->fetchColumn(),
        'notifications' => (int)$pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn(),
        'support_tickets' => (int)$pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn(),
        'ticket_replies' => (int)$pdo->query('SELECT COUNT(*) FROM ticket_replies')->fetchColumn(),
        'knowledge_base' => (int)$pdo->query('SELECT COUNT(*) FROM knowledge_base')->fetchColumn(),
        'feedback' => (int)$pdo->query('SELECT COUNT(*) FROM feedback')->fetchColumn(),
        'feedback_subjects' => (int)$pdo->query('SELECT COUNT(*) FROM feedback_subjects')->fetchColumn(),
        'templates' => (int)$pdo->query('SELECT COUNT(*) FROM templates')->fetchColumn(),
        'surveys' => (int)$pdo->query('SELECT COUNT(*) FROM surveys')->fetchColumn(),
        'survey_categories' => (int)$pdo->query('SELECT COUNT(*) FROM survey_categories')->fetchColumn(),
        'survey_fields' => (int)$pdo->query('SELECT COUNT(*) FROM survey_fields')->fetchColumn(),
        'survey_roles' => (int)$pdo->query('SELECT COUNT(*) FROM survey_roles')->fetchColumn(),
        'survey_responses' => (int)$pdo->query('SELECT COUNT(*) FROM survey_responses')->fetchColumn(),
        'response_data' => (int)$pdo->query('SELECT COUNT(*) FROM response_data')->fetchColumn(),
        'audit_logs' => (int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),
        'system_logs' => (int)$pdo->query('SELECT COUNT(*) FROM system_logs')->fetchColumn(),
        'activity_logs' => (int)$pdo->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn(),
    ];
}

/**
 * Normalise the demo context and pre-compute lookup maps.
 *
 * @param array<string, mixed> $context Raw demo context.
 * @return array<string, mixed>
 */
function demoCrmPrepareContext(array $context): array
{
    $today = demoCrmResolveDate(demoCrmRowValue($context, 'today', ''), date('Y-m-d'));
    $students = demoCrmNormaliseStudents(demoCrmRowValue($context, 'students', []));
    $ctx = [
        'admin_id' => demoCrmIntValue(demoCrmRowValue($context, 'admin_id', 0)),
        'admin_name' => demoCrmStringValue(demoCrmRowValue($context, 'admin_name', ''), 'School Administrator'),
        'year' => demoCrmStringValue(demoCrmRowValue($context, 'year', ''), 'this academic year'),
        'year_start' => demoCrmResolveDate(demoCrmRowValue($context, 'year_start', ''), $today),
        'year_end' => demoCrmResolveDate(demoCrmRowValue($context, 'year_end', ''), $today),
        'today' => $today,
        'teachers' => demoCrmNormalisePeople(demoCrmRowValue($context, 'teachers', []), 'teacher_id'),
        'parents' => demoCrmNormalisePeople(demoCrmRowValue($context, 'parents', []), 'parent_id'),
        'students' => $students,
        'demo_user_ids' => demoCrmIdList(demoCrmRowValue($context, 'demo_user_ids', [])),
    ];
    $ctx['student_names'] = demoCrmStudentNameMap($students);
    $ctx['creator_id'] = demoCrmResolveCreatorId($ctx);
    return $ctx;
}

/**
 * Read a key from an array without relying on null coalescing.
 *
 * @param array<string, mixed> $row Source array.
 * @param string $key Key to read.
 * @param mixed $default Fallback when the key is absent.
 * @return mixed
 */
function demoCrmRowValue(array $row, string $key, mixed $default): mixed
{
    return array_key_exists($key, $row) ? $row[$key] : $default;
}

/**
 * Coerce a mixed value to an integer.
 *
 * @param mixed $value Raw value.
 * @param int $default Fallback when the value is not numeric.
 * @return int
 */
function demoCrmIntValue(mixed $value, int $default = 0): int
{
    if (is_int($value)) {
        return $value;
    }
    if (is_numeric($value)) {
        return (int)$value;
    }
    return $default;
}

/**
 * Coerce a mixed value to a string.
 *
 * @param mixed $value Raw value.
 * @param string $default Fallback when the value is not scalar text.
 * @return string
 */
function demoCrmStringValue(mixed $value, string $default = ''): string
{
    if (is_string($value)) {
        return $value;
    }
    if (is_int($value) || is_float($value)) {
        return (string)$value;
    }
    return $default;
}

/**
 * Accept a YYYY-MM-DD date from the context, falling back when invalid.
 *
 * @param mixed $value Candidate date.
 * @param string $fallback Fallback date.
 * @return string
 */
function demoCrmResolveDate(mixed $value, string $fallback): string
{
    if (is_string($value) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $value) === 1) {
        return $value;
    }
    return $fallback;
}

/**
 * Normalise a list of integer ids.
 *
 * @param mixed $value Raw id list.
 * @return array<int, int>
 */
function demoCrmIdList(mixed $value): array
{
    if (!is_array($value)) {
        return [];
    }
    $ids = [];
    foreach ($value as $item) {
        $id = demoCrmIntValue($item);
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    return array_values(array_unique($ids));
}

/**
 * Normalise demo teachers or parents into uniform rows.
 *
 * @param mixed $rows Raw context list.
 * @param string $idKey Profile id key (teacher_id or parent_id).
 * @return array<int, array<string, mixed>>
 */
function demoCrmNormalisePeople(mixed $rows, string $idKey): array
{
    if (!is_array($rows)) {
        return [];
    }
    $people = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $userId = demoCrmIntValue(demoCrmRowValue($row, 'user_id', 0));
        if ($userId <= 0) {
            continue;
        }
        $person = $row;
        $person['user_id'] = $userId;
        $person['person_id'] = demoCrmIntValue(demoCrmRowValue($row, $idKey, 0));
        $person['name'] = demoCrmStringValue(demoCrmRowValue($row, 'name', ''), 'User ' . $userId);
        $person['username'] = demoCrmStringValue(demoCrmRowValue($row, 'username', ''));
        $person['subject'] = demoCrmStringValue(demoCrmRowValue($row, 'subject', ''), 'General Studies');
        $person['student_ids'] = demoCrmIdList(demoCrmRowValue($row, 'student_ids', []));
        $people[] = $person;
    }
    return $people;
}

/**
 * Normalise demo students into uniform rows.
 *
 * @param mixed $rows Raw context list.
 * @return array<int, array<string, mixed>>
 */
function demoCrmNormaliseStudents(mixed $rows): array
{
    if (!is_array($rows)) {
        return [];
    }
    $students = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $userId = demoCrmIntValue(demoCrmRowValue($row, 'user_id', 0));
        if ($userId <= 0) {
            continue;
        }
        $student = $row;
        $student['user_id'] = $userId;
        $student['student_id'] = demoCrmIntValue(demoCrmRowValue($row, 'student_id', 0));
        $student['name'] = demoCrmStringValue(demoCrmRowValue($row, 'name', ''), 'Student ' . $userId);
        $student['username'] = demoCrmStringValue(demoCrmRowValue($row, 'username', ''));
        $student['class_name'] = demoCrmStringValue(demoCrmRowValue($row, 'class_name', ''));
        $student['section_name'] = demoCrmStringValue(demoCrmRowValue($row, 'section_name', ''));
        $student['parent_user_ids'] = demoCrmIdList(demoCrmRowValue($row, 'parent_user_ids', []));
        $student['parent_ids'] = demoCrmIdList(demoCrmRowValue($row, 'parent_ids', []));
        $students[] = $student;
    }
    return $students;
}

/**
 * Map student profile ids to student display names.
 *
 * @param array<int, array<string, mixed>> $students Normalised students.
 * @return array<int, string>
 */
function demoCrmStudentNameMap(array $students): array
{
    $map = [];
    foreach ($students as $student) {
        $studentId = demoCrmIntValue(demoCrmRowValue($student, 'student_id', 0));
        if ($studentId > 0) {
            $map[$studentId] = $student['name'];
        }
    }
    return $map;
}

/**
 * Resolve a user id that can own announcements, events and surveys.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return int
 */
function demoCrmResolveCreatorId(array $ctx): int
{
    $adminId = demoCrmIntValue(demoCrmRowValue($ctx, 'admin_id', 0));
    if ($adminId > 0) {
        return $adminId;
    }
    foreach (['teachers', 'parents', 'students'] as $key) {
        $people = $ctx[$key];
        if ($people !== []) {
            return (int)$people[0]['user_id'];
        }
    }
    return 0;
}

/**
 * Build a deterministic datetime string relative to the context date.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param int $dayOffset Days relative to today (negative = past).
 * @param int $hour Hour of day (0-23).
 * @param int $minute Minute of hour (0-59).
 * @return string
 */
function demoCrmDate(array $ctx, int $dayOffset, int $hour = 9, int $minute = 0): string
{
    $base = new DateTimeImmutable($ctx['today'] . ' 00:00:00', new DateTimeZone('UTC'));
    $date = $base->modify($dayOffset . ' days');
    return $date->setTime($hour, $minute)->format('Y-m-d H:i:s');
}

/**
 * Deterministic pseudo-random integer for varied demo values.
 *
 * Uses a CRC32 hash instead of mt_rand/rand so repeated runs produce exactly
 * the same data. Not suitable for security purposes.
 *
 * @param int $seed Seed value.
 * @param int $min Minimum inclusive.
 * @param int $max Maximum inclusive.
 * @return int
 */
function demoCrmRand(int $seed, int $min, int $max): int
{
    if ($max <= $min) {
        return $min;
    }
    $hash = crc32('school-crm-demo-' . $seed);
    return $min + ($hash % ($max - $min + 1));
}

/**
 * Encode a value as JSON with a guaranteed-valid fallback.
 *
 * @param mixed $value Value to encode.
 * @param string $fallback JSON returned when encoding fails.
 * @return string
 */
function demoCrmJsonEncode(mixed $value, string $fallback): string
{
    $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);
    return is_string($encoded) ? $encoded : $fallback;
}

/**
 * Keep only printable ASCII characters for latin1 demo tables.
 *
 * @param string $value Text that may contain non-ASCII characters.
 * @return string
 */
function demoCrmAsciiText(string $value): string
{
    $clean = preg_replace('/[^\x20-\x7E]/', '', $value);
    return is_string($clean) ? $clean : '';
}

/**
 * Resolve the display name of a parent's child (or a sensible fallback).
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $parent Normalised parent row.
 * @param int $offset Child selector index.
 * @return string
 */
function demoCrmParentChildName(array $ctx, array $parent, int $offset = 0): string
{
    $studentIds = $parent['student_ids'];
    if ($studentIds === []) {
        return 'your child';
    }
    $studentId = $studentIds[$offset % count($studentIds)];
    if (isset($ctx['student_names'][$studentId])) {
        return $ctx['student_names'][$studentId];
    }
    return 'your child';
}

/**
 * Build one message row ready for insertion.
 *
 * @param int $senderId Sender user id.
 * @param int $receiverId Receiver user id.
 * @param string $subject Message subject.
 * @param string $content Message body.
 * @param string $sentAt Send datetime.
 * @param int $isRead 1 when the receiver already read it.
 * @return array<string, mixed>
 */
function demoCrmMessageRow(int $senderId, int $receiverId, string $subject, string $content, string $sentAt, int $isRead): array
{
    return [
        'sender_id' => $senderId,
        'receiver_id' => $receiverId,
        'subject' => $subject,
        'content' => $content,
        'sent_at' => $sentAt,
        'is_read' => $isRead,
        'deleted_by_sender' => 0,
        'deleted_by_receiver' => 0,
        'created_at' => $sentAt,
    ];
}

/**
 * Build every demo message row from the context.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmMessagesData(array $ctx): array
{
    $adminId = (int)$ctx['admin_id'];
    return array_merge(
        demoCrmMessagesAdminToTeachers($ctx, $adminId),
        demoCrmMessagesTeachersToAdmin($ctx, $adminId),
        demoCrmMessagesTeachersToParents($ctx),
        demoCrmMessagesParentsToTeachers($ctx),
        demoCrmMessagesTeachersToStudents($ctx),
        demoCrmMessagesStudentsToTeachers($ctx),
        demoCrmMessagesAdminToParents($ctx, $adminId),
        demoCrmMessagesParentsToAdmin($ctx, $adminId)
    );
}

/**
 * Admin to teacher welcome messages.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param int $adminId Admin user id.
 * @return array<int, array<string, mixed>>
 */
function demoCrmMessagesAdminToTeachers(array $ctx, int $adminId): array
{
    if ($adminId <= 0) {
        return [];
    }
    $teachers = array_slice($ctx['teachers'], 0, 8);
    $days = [44, 42, 40, 36, 30, 20, 10, 6];
    $read = [1, 1, 1, 1, 1, 1, 0, 0];
    $rows = [];
    foreach ($teachers as $index => $teacher) {
        $subject = 'Welcome to the ' . $ctx['year'] . ' academic year';
        $content = 'Dear ' . $teacher['name'] . ",\n\n"
            . 'Welcome to the ' . $ctx['year'] . ' academic year. Your teaching allocation for '
            . $teacher['subject'] . ' is ready, and the timetable has been shared on the staff portal. '
            . "Please review your class lists before the first staff meeting.\n\n"
            . "Best regards,\n" . $ctx['admin_name'];
        $sentAt = demoCrmDate($ctx, $days[$index], 8 + ($index % 4), ($index * 11) % 60);
        $rows[] = demoCrmMessageRow($adminId, (int)$teacher['user_id'], $subject, $content, $sentAt, $read[$index]);
    }
    return $rows;
}

/**
 * Teacher to admin weekly update messages (some unread for the admin badge).
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param int $adminId Admin user id.
 * @return array<int, array<string, mixed>>
 */
function demoCrmMessagesTeachersToAdmin(array $ctx, int $adminId): array
{
    if ($adminId <= 0) {
        return [];
    }
    $teachers = array_slice($ctx['teachers'], 0, 8);
    $days = [35, 31, 27, 22, 16, 12, 7, 3];
    $read = [1, 1, 1, 1, 0, 0, 0, 0];
    $rows = [];
    foreach ($teachers as $index => $teacher) {
        $subject = 'Weekly update for ' . $teacher['subject'];
        $content = 'Hello ' . $ctx['admin_name'] . ",\n\n"
            . 'Here is my weekly update for ' . $teacher['subject'] . '. '
            . 'Attendance was good and the planned lessons were completed. '
            . "Two students need extra support with the upcoming assessment, and I have shared their names with the class teacher.\n\n"
            . "Thank you,\n" . $teacher['name'];
        $sentAt = demoCrmDate($ctx, $days[$index], 9 + ($index % 6), ($index * 13) % 60);
        $rows[] = demoCrmMessageRow((int)$teacher['user_id'], $adminId, $subject, $content, $sentAt, $read[$index]);
    }
    return $rows;
}

/**
 * Teacher to parent progress update messages.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmMessagesTeachersToParents(array $ctx): array
{
    $teachers = $ctx['teachers'];
    $teacherCount = count($teachers);
    if ($teacherCount === 0) {
        return [];
    }
    $parents = array_slice($ctx['parents'], 0, 12);
    $days = [41, 39, 37, 33, 29, 25, 21, 18, 14, 11, 8, 5];
    $read = [1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0];
    $rows = [];
    foreach ($parents as $index => $parent) {
        $teacher = $teachers[$index % $teacherCount];
        $studentName = demoCrmParentChildName($ctx, $parent);
        $subject = 'Progress update: ' . $teacher['subject'] . ' - ' . $studentName;
        $variant = $index % 3;
        if ($variant === 0) {
            $content = 'Dear ' . $parent['name'] . ",\n\n" . $studentName . ' has made steady progress in '
                . $teacher['subject'] . ' this term. They are engaging well in class and completed the last assessment with confidence. '
                . "Please encourage them to keep up the good work at home.\n\nKind regards,\n" . $teacher['name'];
        } elseif ($variant === 1) {
            $content = 'Dear ' . $parent['name'] . ",\n\n" . 'I wanted to share a quick update about ' . $studentName
                . ' in ' . $teacher['subject'] . '. The recent assessment shows some gaps in key topics, so I have shared practice materials with the class. '
                . "I would be happy to discuss extra support at the next parent meeting.\n\nKind regards,\n" . $teacher['name'];
        } else {
            $content = 'Dear ' . $parent['name'] . ",\n\n" . 'I would like to invite you to a short meeting about '
                . $studentName . "'s progress in " . $teacher['subject']
                . ". Please let me know a time that works for you this week and I will arrange a slot.\n\nKind regards,\n" . $teacher['name'];
        }
        $sentAt = demoCrmDate($ctx, $days[$index], 10 + ($index % 7), ($index * 9) % 60);
        $rows[] = demoCrmMessageRow((int)$teacher['user_id'], (int)$parent['user_id'], $subject, $content, $sentAt, $read[$index]);
    }
    return $rows;
}

/**
 * Parent to teacher follow-up messages.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmMessagesParentsToTeachers(array $ctx): array
{
    $teachers = $ctx['teachers'];
    $teacherCount = count($teachers);
    if ($teacherCount === 0) {
        return [];
    }
    $parents = array_slice($ctx['parents'], 0, 6);
    $days = [26, 23, 19, 15, 9, 4];
    $read = [1, 1, 1, 0, 0, 0];
    $rows = [];
    foreach ($parents as $index => $parent) {
        $teacher = $teachers[$index % $teacherCount];
        $studentName = demoCrmParentChildName($ctx, $parent, $index);
        $subject = "Question about " . $studentName . "'s " . $teacher['subject'] . ' homework';
        $variant = $index % 3;
        if ($variant === 0) {
            $content = 'Dear ' . $teacher['name'] . ",\n\n" . 'Could you please clarify the homework task set for '
                . $studentName . ' in ' . $teacher['subject'] . '? We are not sure which exercises should be completed by Friday.'
                . "\n\nThank you,\n" . $parent['name'];
        } elseif ($variant === 1) {
            $content = 'Dear ' . $teacher['name'] . ",\n\n" . 'Thank you for the progress update about ' . $studentName
                . '. We would like to meet you next week to discuss how we can support learning at home.'
                . "\n\nBest regards,\n" . $parent['name'];
        } else {
            $content = 'Dear ' . $teacher['name'] . ",\n\n" . $studentName . ' mentioned that the ' . $teacher['subject']
                . ' revision notes were shared in class. Could you please confirm the topics for the next test so we can help with preparation?'
                . "\n\nMany thanks,\n" . $parent['name'];
        }
        $sentAt = demoCrmDate($ctx, $days[$index], 18 + ($index % 3), ($index * 17) % 60);
        $rows[] = demoCrmMessageRow((int)$parent['user_id'], (int)$teacher['user_id'], $subject, $content, $sentAt, $read[$index]);
    }
    return $rows;
}

/**
 * Teacher to student assignment feedback messages.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmMessagesTeachersToStudents(array $ctx): array
{
    $teachers = $ctx['teachers'];
    $teacherCount = count($teachers);
    if ($teacherCount === 0) {
        return [];
    }
    $students = array_slice($ctx['students'], 0, 8);
    $days = [24, 20, 17, 13, 10, 7, 5, 2];
    $read = [1, 1, 1, 1, 0, 0, 0, 0];
    $rows = [];
    foreach ($students as $index => $student) {
        $teacher = $teachers[$index % $teacherCount];
        $subject = 'Feedback on your ' . $teacher['subject'] . ' assignment';
        if ($index % 2 === 0) {
            $content = 'Hello ' . $student['name'] . ",\n\n" . 'Well done on your recent ' . $teacher['subject']
                . ' assignment. Your explanation was clear and your working was easy to follow. '
                . "Keep practising the problem-solving questions so you can improve even further.\n\n" . $teacher['name'];
        } else {
            $content = 'Hello ' . $student['name'] . ",\n\n" . 'Thank you for submitting your ' . $teacher['subject']
                . ' assignment. Some answers were incomplete, so please review the feedback notes and resubmit the final section by Friday. '
                . "Let me know if you would like help during office hours.\n\n" . $teacher['name'];
        }
        $sentAt = demoCrmDate($ctx, $days[$index], 14 + ($index % 4), ($index * 7) % 60);
        $rows[] = demoCrmMessageRow((int)$teacher['user_id'], (int)$student['user_id'], $subject, $content, $sentAt, $read[$index]);
    }
    return $rows;
}

/**
 * Student to teacher homework question messages.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmMessagesStudentsToTeachers(array $ctx): array
{
    $teachers = $ctx['teachers'];
    $teacherCount = count($teachers);
    if ($teacherCount === 0) {
        return [];
    }
    $students = array_slice($ctx['students'], 0, 4);
    $days = [21, 12, 6, 2];
    $read = [1, 1, 0, 0];
    $rows = [];
    foreach ($students as $index => $student) {
        $teacher = $teachers[$index % $teacherCount];
        $subject = 'Question about the ' . $teacher['subject'] . ' homework';
        $content = 'Hello ' . $teacher['name'] . ",\n\n" . 'I am working on the ' . $teacher['subject']
            . ' homework and I am not sure how to start question 3. Could you please explain the method in the next lesson?'
            . "\n\nThank you,\n" . $student['name'];
        $sentAt = demoCrmDate($ctx, $days[$index], 20, ($index * 29) % 60);
        $rows[] = demoCrmMessageRow((int)$student['user_id'], (int)$teacher['user_id'], $subject, $content, $sentAt, $read[$index]);
    }
    return $rows;
}

/**
 * Build the subject and body for an admin to parent message.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $parent Normalised parent row.
 * @param int $index Message variant index.
 * @return array{subject: string, content: string}
 */
function demoCrmAdminParentMessage(array $ctx, array $parent, int $index): array
{
    $adminName = $ctx['admin_name'];
    $parentName = $parent['name'];
    $studentName = demoCrmParentChildName($ctx, $parent);
    if ($index === 0) {
        return [
            'subject' => 'Fee reminder for the ' . $ctx['year'] . ' academic year',
            'content' => 'Dear ' . $parentName . ",\n\n" . 'The fee statement for ' . $studentName
                . ' currently shows an outstanding balance for this term. Please review the fee details in the parent portal and settle the amount before the deadline. '
                . "If you have already paid, kindly share the receipt with the accounts office.\n\nKind regards,\n" . $adminName,
        ];
    }
    if ($index === 1) {
        return [
            'subject' => 'Parent-teacher meeting invitation',
            'content' => 'Dear ' . $parentName . ",\n\n" . 'You are invited to the parent-teacher meeting to discuss '
                . $studentName . "'s progress this term. Please use the events page in the parent portal to choose a time slot. "
                . "We look forward to meeting you.\n\nKind regards,\n" . $adminName,
        ];
    }
    if ($index === 2) {
        return [
            'subject' => 'Term 1 report cards available',
            'content' => 'Dear ' . $parentName . ",\n\n" . 'Term 1 report cards for ' . $studentName
                . ' are now available in the parent portal. Please take a few minutes to review the grades and teacher comments, '
                . "and contact the class teacher if you have any questions.\n\nKind regards,\n" . $adminName,
        ];
    }
    return [
        'subject' => 'Annual sports day invitation',
        'content' => 'Dear ' . $parentName . ",\n\n" . 'Our annual sports day is coming up and we would love to see you there. '
            . $studentName . ' will be taking part in the house events, and the programme will be shared on the school calendar. '
            . "Please bring a water bottle and wear comfortable shoes.\n\nKind regards,\n" . $adminName,
    ];
}

/**
 * Admin to parent reminders and invitations.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param int $adminId Admin user id.
 * @return array<int, array<string, mixed>>
 */
function demoCrmMessagesAdminToParents(array $ctx, int $adminId): array
{
    if ($adminId <= 0) {
        return [];
    }
    $parents = array_slice($ctx['parents'], 0, 4);
    $days = [43, 28, 15, 4];
    $read = [1, 1, 0, 0];
    $rows = [];
    foreach ($parents as $index => $parent) {
        $message = demoCrmAdminParentMessage($ctx, $parent, $index);
        $sentAt = demoCrmDate($ctx, $days[$index], 9 + $index, ($index * 19) % 60);
        $rows[] = demoCrmMessageRow($adminId, (int)$parent['user_id'], $message['subject'], $message['content'], $sentAt, $read[$index]);
    }
    return $rows;
}

/**
 * Parent to admin messages (some unread for the admin badge).
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param int $adminId Admin user id.
 * @return array<int, array<string, mixed>>
 */
function demoCrmMessagesParentsToAdmin(array $ctx, int $adminId): array
{
    if ($adminId <= 0) {
        return [];
    }
    $parents = array_slice($ctx['parents'], 0, 3);
    $templates = [
        [
            'subject' => 'Fee payment confirmation',
            'days' => 10,
            'hour' => 11,
            'read' => 1,
            'body' => "Dear {admin},\n\nI have paid the school fees for {student} at the bank today. The receipt number is attached to my account in the parent portal. Please confirm that the payment has been recorded.\n\nThank you,\n{parent}",
        ],
        [
            'subject' => 'Leave request for {student}',
            'days' => 6,
            'hour' => 13,
            'read' => 0,
            'body' => "Dear {admin},\n\nI would like to request leave for {student} from Monday to Wednesday next week due to a family matter. Please let me know if any form needs to be completed.\n\nThank you,\n{parent}",
        ],
        [
            'subject' => 'School bus route enquiry',
            'days' => 2,
            'hour' => 15,
            'read' => 0,
            'body' => "Dear {admin},\n\nCould you please confirm whether the school bus still stops near the north gate? We moved house recently and would like to know if our child can use the same route.\n\nThank you,\n{parent}",
        ],
    ];
    $rows = [];
    foreach ($parents as $index => $parent) {
        $template = $templates[$index];
        $studentName = demoCrmParentChildName($ctx, $parent);
        $subject = str_replace('{student}', $studentName, $template['subject']);
        $content = str_replace(
            ['{admin}', '{parent}', '{student}'],
            [$ctx['admin_name'], $parent['name'], $studentName],
            $template['body']
        );
        $sentAt = demoCrmDate($ctx, $template['days'], $template['hour'], ($index * 23) % 60);
        $rows[] = demoCrmMessageRow((int)$parent['user_id'], $adminId, $subject, $content, $sentAt, $template['read']);
    }
    return $rows;
}

/**
 * Find an existing message id by its natural key.
 *
 * @param PDO $pdo Database connection.
 * @param int $senderId Sender user id.
 * @param int $receiverId Receiver user id.
 * @param string $subject Message subject.
 * @return int Existing id or 0.
 */
function demoCrmFindMessageId(PDO $pdo, int $senderId, int $receiverId, string $subject): int
{
    $stmt = $pdo->prepare('SELECT id FROM messages WHERE sender_id = ? AND receiver_id = ? AND subject = ? LIMIT 1');
    $stmt->execute([$senderId, $receiverId, $subject]);
    $id = $stmt->fetchColumn();
    return $id === false ? 0 : (int)$id;
}

/**
 * Insert one message when it does not exist yet.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $row Message row.
 * @return int 1 when inserted, 0 when it already existed.
 */
function demoCrmInsertMessage(PDO $pdo, array $row): int
{
    $existing = demoCrmFindMessageId($pdo, (int)$row['sender_id'], (int)$row['receiver_id'], $row['subject']);
    if ($existing > 0) {
        return 0;
    }
    $stmt = $pdo->prepare('INSERT INTO messages (sender_id, receiver_id, subject, content, sent_at, is_read, deleted_by_sender, deleted_by_receiver, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?)');
    $stmt->execute([
        (int)$row['sender_id'],
        (int)$row['receiver_id'],
        $row['subject'],
        $row['content'],
        $row['sent_at'],
        (int)$row['is_read'],
        $row['created_at'],
    ]);
    demoCrmTrackRecord($pdo, 'messages', (int)$pdo->lastInsertId());
    return 1;
}

/**
 * Seed demo messages between admin, teachers, parents and students.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedMessages(PDO $pdo, array $ctx): array
{
    $rows = demoCrmMessagesData($ctx);
    $inserted = 0;
    foreach ($rows as $row) {
        $inserted += demoCrmInsertMessage($pdo, $row);
    }
    $notes = [];
    if ($rows === []) {
        $notes[] = 'messages: skipped because the demo context has no admin, teachers, parents or students to message.';
    }
    return ['inserted' => ['messages' => $inserted], 'updated' => [], 'notes' => $notes];
}

/**
 * Build the announcement specs seeded by this engine.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmAnnouncementSpecs(array $ctx): array
{
    $year = $ctx['year'];
    $adminName = $ctx['admin_name'];
    return [
        [
            'title' => 'Welcome to the ' . $year . ' Academic Year',
            'content' => "Dear students, parents and staff,\n\nWelcome to the " . $year . " academic year. We are delighted to begin a new year of learning and look forward to working together to make it a successful one.\n\nPlease take a moment to review the school calendar, the updated timetable and the new term dates in the portal. Class lists will be shared by your class teacher during the first week.\n\nLet us make this year a memorable one.\n\n" . $adminName . "\nSchool Leadership Team",
            'target_roles' => '',
            'is_public' => 1,
            'start' => -14,
            'end' => 14,
            'audience' => 'all',
        ],
        [
            'title' => 'Term 1 Examination Timetable Released',
            'content' => "The Term 1 examination timetable is now available in the student and parent portals. Examinations begin in two weeks and run for five days.\n\nStudents should check their seat numbers and subject dates carefully. Revision sessions will be offered by subject teachers during the week before the examinations. Please bring your own stationery and arrive at least 20 minutes before each session.\n\nA printable version of the timetable is available from the school office.",
            'target_roles' => '3,4',
            'is_public' => 1,
            'start' => -7,
            'end' => 21,
            'audience' => 'all',
        ],
        [
            'title' => 'Parent-Teacher Meeting',
            'content' => "Our first parent-teacher meeting of the year will take place in the school hall from 9:00 AM to 12:00 PM.\n\nParents and guardians are invited to meet subject teachers, review their child's progress and discuss learning goals for the term. Please book a time slot through the events page in the parent portal so we can keep waiting times short.\n\nRefreshments will be available, and the school office will be open for fee and uniform enquiries.",
            'target_roles' => '3',
            'is_public' => 1,
            'start' => -3,
            'end' => 18,
            'audience' => 'parents',
        ],
        [
            'title' => 'Staff Meeting: Curriculum Planning',
            'content' => "All teaching staff are asked to attend a curriculum planning meeting in the staff room on Friday at 2:00 PM.\n\nWe will review the term scheme of work, agree on common assessment dates and plan the next round of parent updates. Subject leads should bring their draft lesson plans for the first three weeks.\n\nPlease confirm attendance with the academic office by Thursday.",
            'target_roles' => '2',
            'is_public' => 0,
            'start' => -4,
            'end' => 6,
            'audience' => 'staff',
        ],
        [
            'title' => 'Fee Payment Deadline Reminder',
            'content' => "This is a friendly reminder that Term 1 fees are due at the end of the month.\n\nPlease review your fee statement in the parent portal and settle any outstanding balance at the bank or through the accounts office. Parents who have arranged a payment plan may contact the accounts office to confirm the schedule.\n\nIf you have already paid, kindly share your receipt so we can update your record.",
            'target_roles' => '3',
            'is_public' => 0,
            'start' => -10,
            'end' => 5,
            'audience' => 'parents',
        ],
        [
            'title' => 'Student Council Elections',
            'content' => "Nominations for the student council are now open. Students in all grades are welcome to stand for election.\n\nCandidates should collect a nomination form from the class teacher and return it by Friday. Campaign speeches will be held in the school hall next week, followed by a whole-school vote.\n\nThe student council gives students a voice in school activities, events and improvements. We encourage everyone to participate.",
            'target_roles' => '4',
            'is_public' => 0,
            'start' => -5,
            'end' => 8,
            'audience' => 'students',
        ],
        [
            'title' => 'Mid-Term Break',
            'content' => "The mid-term break will begin after lessons on Friday and students will return to school on Monday of the following week.\n\nDuring the break, the school office will remain open from 8:00 AM to 1:00 PM for admissions and fee enquiries. Extra-curricular activities and sports practices will resume on the first day back.\n\nWe wish students and families a restful break.",
            'target_roles' => '2,3,4',
            'is_public' => 0,
            'start' => -2,
            'end' => 12,
            'audience' => 'all',
        ],
        [
            'title' => 'School Library Extended Hours',
            'content' => "Starting this week, the school library will remain open until 5:30 PM on weekdays to support study and reading.\n\nStudents in examination years may use the quiet study area and borrow additional reference books from the reserve collection. Library staff are available to help with research and referencing.\n\nPlease remember to bring your student ID card to borrow books.",
            'target_roles' => '',
            'is_public' => 0,
            'start' => -12,
            'end' => 10,
            'audience' => 'students',
        ],
        [
            'title' => 'Annual Sports Day',
            'content' => "Our annual sports day will be held on the school field in two weeks. Students will compete in track events, relay races and house games.\n\nParents and guardians are warmly invited to attend and cheer for their houses. The event will run from 8:00 AM to 4:00 PM, and a programme of events will be shared on the school calendar.\n\nStudents should wear their house colours and bring a water bottle.",
            'target_roles' => '2,3,4',
            'is_public' => 0,
            'start' => 3,
            'end' => 20,
            'audience' => '',
        ],
        [
            'title' => 'End-of-Term Report Cards',
            'content' => "End-of-term report cards will be published in the parent portal at the end of the term.\n\nReports include subject grades, attendance, teacher comments and a summary of learning goals for the next term. Parents are encouraged to review the report with their child and to contact the class teacher with any questions.\n\nPrinted copies can be requested from the school office.",
            'target_roles' => '3',
            'is_public' => 0,
            'start' => 8,
            'end' => 25,
            'audience' => '',
        ],
    ];
}

/**
 * Return user ids that should have already read an announcement audience.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param string $audience Audience key (all, staff, parents, students or empty).
 * @return array<int, int>
 */
function demoCrmAnnouncementReaderIds(array $ctx, string $audience): array
{
    $map = [
        'all' => [['teachers', 3], ['parents', 4], ['students', 5]],
        'staff' => [['teachers', 2]],
        'parents' => [['parents', 3]],
        'students' => [['students', 4]],
    ];
    $ids = [];
    $groups = isset($map[$audience]) ? $map[$audience] : [];
    foreach ($groups as $group) {
        $ids = array_merge($ids, demoCrmSparseUserIds($ctx[$group[0]], $group[1]));
    }
    return $ids;
}

/**
 * Pick every Nth user id from a people list.
 *
 * @param array<int, array<string, mixed>> $people Normalised people.
 * @param int $every Step size (at least 1).
 * @return array<int, int>
 */
function demoCrmSparseUserIds(array $people, int $every): array
{
    $ids = [];
    $step = max(1, $every);
    foreach ($people as $index => $person) {
        if ($index % $step === 0) {
            $ids[] = (int)$person['user_id'];
        }
    }
    return $ids;
}

/**
 * Find or insert one announcement by its title.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $spec Announcement spec.
 * @param int $creatorId Admin user id.
 * @return array{id: int, inserted: int}
 */
function demoCrmEnsureAnnouncement(PDO $pdo, array $ctx, array $spec, int $creatorId): array
{
    $stmt = $pdo->prepare('SELECT id FROM announcements WHERE title = ? ORDER BY id ASC LIMIT 1');
    $stmt->execute([$spec['title']]);
    $id = $stmt->fetchColumn();
    if ($id !== false) {
        return ['id' => (int)$id, 'inserted' => 0];
    }
    $stmt = $pdo->prepare('INSERT INTO announcements (title, content, created_by, target_roles, start_date, end_date, is_public, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $createdAt = demoCrmDate($ctx, $spec['start'] - 1, 9, 0);
    $stmt->execute([
        $spec['title'],
        $spec['content'],
        $creatorId,
        $spec['target_roles'],
        demoCrmDate($ctx, $spec['start'], 8, 0),
        demoCrmDate($ctx, $spec['end'], 18, 0),
        (int)$spec['is_public'],
        $createdAt,
        $createdAt,
    ]);
    $announcementId = (int)$pdo->lastInsertId();
    demoCrmTrackRecord($pdo, 'announcements', $announcementId);
    return ['id' => $announcementId, 'inserted' => 1];
}

/**
 * Mark an announcement as read for the deterministic reader subset.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $spec Announcement spec.
 * @param int $announcementId Announcement id.
 * @return int Rows inserted.
 */
function demoCrmSeedAnnouncementReads(PDO $pdo, array $ctx, array $spec, int $announcementId): int
{
    $userIds = demoCrmAnnouncementReaderIds($ctx, $spec['audience']);
    if ($userIds === []) {
        return 0;
    }
    $stmt = $pdo->prepare('INSERT IGNORE INTO announcement_reads (announcement_id, user_id, read_at) VALUES (?, ?, ?)');
    $inserted = 0;
    foreach ($userIds as $index => $userId) {
        $readAt = demoCrmDate($ctx, $spec['start'] + 1, 9 + ($index % 8), ($index * 7) % 60);
        $stmt->execute([$announcementId, $userId, $readAt]);
        if ($stmt->rowCount() > 0) {
            demoCrmTrackRecord($pdo, 'announcement_reads', (int)$pdo->lastInsertId());
            $inserted++;
        }
    }
    return $inserted;
}

/**
 * Seed demo announcements and their read receipts.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedAnnouncements(PDO $pdo, array $ctx): array
{
    $creatorId = (int)$ctx['creator_id'];
    if ($creatorId <= 0) {
        return ['inserted' => [], 'updated' => [], 'notes' => ['announcements: skipped because no user id is available to own them.']];
    }
    $created = 0;
    $reads = 0;
    foreach (demoCrmAnnouncementSpecs($ctx) as $spec) {
        $announcement = demoCrmEnsureAnnouncement($pdo, $ctx, $spec, $creatorId);
        $created += $announcement['inserted'];
        $reads += demoCrmSeedAnnouncementReads($pdo, $ctx, $spec, $announcement['id']);
    }
    return ['inserted' => ['announcements' => $created, 'announcement_reads' => $reads], 'updated' => [], 'notes' => []];
}

/**
 * Build the event specs seeded by this engine.
 *
 * @return array<int, array<string, mixed>>
 */
function demoCrmEventSpecs(): array
{
    return [
        [
            'creator' => 'admin',
            'teacher_index' => 0,
            'title' => 'Staff Planning Meeting',
            'description' => 'Planning session for the new term, including curriculum coverage, assessment dates and parent communication.',
            'start_day' => -30,
            'end_day' => -30,
            'start_hour' => 9,
            'end_hour' => 11,
        ],
        [
            'creator' => 'admin',
            'teacher_index' => 0,
            'title' => 'Term 1 Examinations',
            'description' => 'Term 1 examinations for all grades. Students should arrive 20 minutes before each session with their own stationery.',
            'start_day' => -21,
            'end_day' => -17,
            'start_hour' => 8,
            'end_hour' => 12,
        ],
        [
            'creator' => 'teacher',
            'teacher_index' => 0,
            'title' => 'Inter-House Sports Competition',
            'description' => 'Track and field events for all houses. Students compete in their house colours and parents are welcome to attend.',
            'start_day' => -14,
            'end_day' => -14,
            'start_hour' => 9,
            'end_hour' => 14,
        ],
        [
            'creator' => 'admin',
            'teacher_index' => 0,
            'title' => 'Parent-Teacher Meeting',
            'description' => 'An opportunity for parents and guardians to meet subject teachers and review student progress.',
            'start_day' => -9,
            'end_day' => -9,
            'start_hour' => 9,
            'end_hour' => 12,
        ],
        [
            'creator' => 'teacher',
            'teacher_index' => 1,
            'title' => 'Science and Innovation Exhibition',
            'description' => 'Students present science projects and experiments in the school hall. Parents and community members are welcome.',
            'start_day' => -3,
            'end_day' => -3,
            'start_hour' => 10,
            'end_hour' => 15,
        ],
        [
            'creator' => 'admin',
            'teacher_index' => 0,
            'title' => 'Examination Results Release',
            'description' => 'Term 1 results are released to students and parents through the portal.',
            'start_day' => 2,
            'end_day' => 2,
            'start_hour' => 9,
            'end_hour' => 13,
        ],
        [
            'creator' => 'teacher',
            'teacher_index' => 2,
            'title' => 'Staff Professional Development Workshop',
            'description' => 'Workshop on active learning and assessment for the new term.',
            'start_day' => 5,
            'end_day' => 5,
            'start_hour' => 9,
            'end_hour' => 15,
        ],
        [
            'creator' => 'admin',
            'teacher_index' => 0,
            'title' => 'Student Council Inauguration',
            'description' => 'Swearing-in ceremony for the newly elected student council members.',
            'start_day' => 9,
            'end_day' => 9,
            'start_hour' => 10,
            'end_hour' => 12,
        ],
        [
            'creator' => 'teacher',
            'teacher_index' => 3,
            'title' => 'Annual Sports Day',
            'description' => 'Whole-school sports day with track events, relays and house games.',
            'start_day' => 14,
            'end_day' => 14,
            'start_hour' => 8,
            'end_hour' => 16,
        ],
        [
            'creator' => 'teacher',
            'teacher_index' => 4,
            'title' => 'Cultural Day Celebrations',
            'description' => 'Celebration of music, dance, poetry and food from our school community.',
            'start_day' => 20,
            'end_day' => 20,
            'start_hour' => 9,
            'end_hour' => 15,
        ],
        [
            'creator' => 'admin',
            'teacher_index' => 0,
            'title' => 'Term 2 Opening Day',
            'description' => 'First day of Term 2. Students return to their normal timetables.',
            'start_day' => 28,
            'end_day' => 28,
            'start_hour' => 8,
            'end_hour' => 12,
        ],
        [
            'creator' => 'admin',
            'teacher_index' => 0,
            'title' => 'End-of-Year Awards Ceremony',
            'description' => 'Celebration of academic, sporting and community achievements.',
            'start_day' => 35,
            'end_day' => 35,
            'start_hour' => 9,
            'end_hour' => 12,
        ],
    ];
}

/**
 * Resolve which user owns an event spec.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $spec Event spec.
 * @param int $creatorId Fallback owner user id.
 * @return int
 */
function demoCrmEventOwner(array $ctx, array $spec, int $creatorId): int
{
    if ($spec['creator'] !== 'teacher') {
        return $creatorId;
    }
    $teachers = $ctx['teachers'];
    if ($teachers === []) {
        return $creatorId;
    }
    return (int)$teachers[$spec['teacher_index'] % count($teachers)]['user_id'];
}

/**
 * Insert one event when it does not exist yet.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $spec Event spec.
 * @param int $ownerId Event owner user id.
 * @return int 1 when inserted, 0 when it already existed.
 */
function demoCrmEnsureEvent(PDO $pdo, array $ctx, array $spec, int $ownerId): int
{
    $startDate = demoCrmDate($ctx, $spec['start_day'], $spec['start_hour'], 0);
    $endDate = demoCrmDate($ctx, $spec['end_day'], $spec['end_hour'], 0);
    $stmt = $pdo->prepare('SELECT id FROM events WHERE user_id = ? AND title = ? AND start_date = ? LIMIT 1');
    $stmt->execute([$ownerId, $spec['title'], $startDate]);
    if ($stmt->fetchColumn() !== false) {
        return 0;
    }
    $createdDay = $spec['start_day'] > 0 ? -5 : $spec['start_day'] - 7;
    $stmt = $pdo->prepare('INSERT INTO events (user_id, title, description, start_date, end_date, created_at) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $ownerId,
        $spec['title'],
        $spec['description'],
        $startDate,
        $endDate,
        demoCrmDate($ctx, $createdDay, 9, 0),
    ]);
    demoCrmTrackRecord($pdo, 'events', (int)$pdo->lastInsertId());
    return 1;
}

/**
 * Seed demo calendar events (past and upcoming).
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedEvents(PDO $pdo, array $ctx): array
{
    $creatorId = (int)$ctx['creator_id'];
    if ($creatorId <= 0) {
        return ['inserted' => [], 'updated' => [], 'notes' => ['events: skipped because no user id is available to own them.']];
    }
    $inserted = 0;
    foreach (demoCrmEventSpecs() as $spec) {
        $inserted += demoCrmEnsureEvent($pdo, $ctx, $spec, demoCrmEventOwner($ctx, $spec, $creatorId));
    }
    return ['inserted' => ['events' => $inserted], 'updated' => [], 'notes' => []];
}

/**
 * Build one notification row.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param int $userId Recipient user id.
 * @param string $title Notification title.
 * @param string $message Notification body.
 * @param string $type Notification type slug.
 * @param string $link Relative link shown in the notification.
 * @param int $daysAgo Days before today the notification was created.
 * @param bool $read Whether the recipient has read it.
 * @return array<string, mixed>
 */
function demoCrmNotificationRow(
    array $ctx,
    int $userId,
    string $title,
    string $message,
    string $type,
    string $link,
    int $daysAgo,
    bool $read
): array {
    return [
        'user_id' => $userId,
        'title' => $title,
        'message' => $message,
        'type' => $type,
        'link' => $link,
        'created_at' => demoCrmDate($ctx, -$daysAgo, 9, 0),
        'read_at' => $read ? demoCrmDate($ctx, -$daysAgo, 15, 0) : null,
    ];
}

/**
 * Build the admin notifications (two unread so the bell has content).
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmAdminNotifications(array $ctx): array
{
    $adminId = (int)$ctx['admin_id'];
    if ($adminId <= 0) {
        return [];
    }
    return [
        demoCrmNotificationRow($ctx, $adminId, 'Welcome to the School CRM demo', 'Your demo dataset is ready. Explore messages, surveys, support tickets and reports from the admin dashboard.', 'info', 'admin/dashboard.php', 45, true),
        demoCrmNotificationRow($ctx, $adminId, 'New support ticket awaiting triage', 'A parent has submitted a new support ticket. Review it from the Support Tickets page.', 'warning', 'admin/support_tickets.php', 1, false),
        demoCrmNotificationRow($ctx, $adminId, 'Low attendance alert', 'One or more students are below the 90% attendance threshold this term. Check the attendance report.', 'warning', 'admin/attendance.php', 2, false),
        demoCrmNotificationRow($ctx, $adminId, 'Survey responses are coming in', 'New survey responses have been recorded. Review participation from Survey Statistics.', 'info', 'admin/survey_statistics.php', 4, true),
    ];
}

/**
 * Build title, message, type and link for a teacher notification variant.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $teacher Normalised teacher row.
 * @param int $index Notification variant index.
 * @return array{title: string, message: string, type: string, link: string}
 */
function demoCrmTeacherNotificationContent(array $ctx, array $teacher, int $index): array
{
    $events = ['Annual Sports Day', 'Staff Professional Development Workshop', 'Cultural Day Celebrations'];
    $variant = $index % 4;
    if ($variant === 0) {
        return [
            'title' => 'Exam results published',
            'message' => 'Results for ' . $teacher['subject'] . ' have been published. Please review the marks and share feedback with students.',
            'type' => 'exam',
            'link' => 'user/results.php',
        ];
    }
    if ($variant === 1) {
        return [
            'title' => 'Event reminder',
            'message' => 'Reminder: ' . $events[$index % 3] . ' is coming up. Please check the school calendar for details.',
            'type' => 'event',
            'link' => 'user/events.php',
        ];
    }
    if ($variant === 2) {
        return [
            'title' => 'Attendance alert',
            'message' => 'A student in your class has been marked absent for three consecutive days. Please follow up with the class teacher.',
            'type' => 'attendance',
            'link' => 'user/attendance.php',
        ];
    }
    return [
        'title' => 'Welcome to the ' . $ctx['year'] . ' academic year',
        'message' => 'Your teacher account is ready. Review your classes and timetable before the first lesson.',
        'type' => 'info',
        'link' => 'user/dashboard.php',
    ];
}

/**
 * Build teacher notifications for the first seven demo teachers.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmTeacherNotifications(array $ctx): array
{
    $teachers = array_slice($ctx['teachers'], 0, 7);
    $days = [30, 24, 18, 12, 8, 5, 2];
    $read = [1, 1, 1, 1, 1, 0, 0];
    $rows = [];
    foreach ($teachers as $index => $teacher) {
        $content = demoCrmTeacherNotificationContent($ctx, $teacher, $index);
        $rows[] = demoCrmNotificationRow($ctx, (int)$teacher['user_id'], $content['title'], $content['message'], $content['type'], $content['link'], $days[$index], $read[$index] === 1);
    }
    return $rows;
}

/**
 * Build title, message, type and link for a parent notification variant.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $parent Normalised parent row.
 * @param int $index Notification variant index.
 * @return array{title: string, message: string, type: string, link: string}
 */
function demoCrmParentNotificationContent(array $ctx, array $parent, int $index): array
{
    $studentName = demoCrmParentChildName($ctx, $parent);
    $variant = $index % 4;
    if ($variant === 0) {
        return [
            'title' => 'Fee reminder',
            'message' => 'The Term 1 fee balance for ' . $studentName . ' is due soon. Please review the fee statement and pay before the deadline.',
            'type' => 'fee',
            'link' => 'user/fees.php',
        ];
    }
    if ($variant === 1) {
        return [
            'title' => 'Exam results published',
            'message' => 'Term 1 results for ' . $studentName . ' are now available on the parent portal.',
            'type' => 'exam',
            'link' => 'user/results.php',
        ];
    }
    if ($variant === 2) {
        return [
            'title' => 'Attendance alert',
            'message' => $studentName . ' was marked absent recently. Please contact the class teacher if this was unexpected.',
            'type' => 'attendance',
            'link' => 'user/attendance.php',
        ];
    }
    return [
        'title' => 'Parent-teacher meeting invitation',
        'message' => 'You are invited to meet ' . $studentName . "'s teachers. Book a slot from the events page.",
        'type' => 'event',
        'link' => 'user/events.php',
    ];
}

/**
 * Build parent notifications for the first eight demo parents.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmParentNotifications(array $ctx): array
{
    $parents = array_slice($ctx['parents'], 0, 8);
    $days = [40, 33, 27, 21, 16, 11, 7, 3];
    $read = [1, 1, 1, 1, 1, 1, 0, 0];
    $rows = [];
    foreach ($parents as $index => $parent) {
        $content = demoCrmParentNotificationContent($ctx, $parent, $index);
        $rows[] = demoCrmNotificationRow($ctx, (int)$parent['user_id'], $content['title'], $content['message'], $content['type'], $content['link'], $days[$index], $read[$index] === 1);
    }
    return $rows;
}

/**
 * Build title, message, type and link for a student notification variant.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param int $index Notification variant index.
 * @return array{title: string, message: string, type: string, link: string}
 */
function demoCrmStudentNotificationContent(array $ctx, int $index): array
{
    $events = ['Annual Sports Day', 'Cultural Day Celebrations', 'Science and Innovation Exhibition'];
    $variant = $index % 4;
    if ($variant === 0) {
        return [
            'title' => 'Welcome to the ' . $ctx['year'] . ' academic year',
            'message' => 'Your student account is ready. Check your timetable and class materials on the portal.',
            'type' => 'info',
            'link' => 'user/dashboard.php',
        ];
    }
    if ($variant === 1) {
        return [
            'title' => 'Exam results published',
            'message' => 'Your Term 1 results are now available. Review your marks and talk to your teacher about next steps.',
            'type' => 'exam',
            'link' => 'user/results.php',
        ];
    }
    if ($variant === 2) {
        return [
            'title' => 'Event reminder',
            'message' => "Don't miss the upcoming " . $events[$index % 3] . '. Check the events page for the time and venue.',
            'type' => 'event',
            'link' => 'user/events.php',
        ];
    }
    return [
        'title' => 'Attendance alert',
        'message' => 'Your attendance is below 90% this term. Please attend all classes and speak to your class teacher if you need help.',
        'type' => 'attendance',
        'link' => 'user/attendance.php',
    ];
}

/**
 * Build student notifications for the first seven demo students.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmStudentNotifications(array $ctx): array
{
    $students = array_slice($ctx['students'], 0, 7);
    $days = [35, 26, 20, 14, 9, 6, 2];
    $read = [1, 1, 1, 1, 1, 0, 0];
    $rows = [];
    foreach ($students as $index => $student) {
        $content = demoCrmStudentNotificationContent($ctx, $index);
        $rows[] = demoCrmNotificationRow($ctx, (int)$student['user_id'], $content['title'], $content['message'], $content['type'], $content['link'], $days[$index], $read[$index] === 1);
    }
    return $rows;
}

/**
 * Build every demo notification row from the context.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmNotificationRows(array $ctx): array
{
    return array_merge(
        demoCrmAdminNotifications($ctx),
        demoCrmTeacherNotifications($ctx),
        demoCrmParentNotifications($ctx),
        demoCrmStudentNotifications($ctx)
    );
}

/**
 * Find an existing notification id by its natural key.
 *
 * @param PDO $pdo Database connection.
 * @param int $userId Recipient user id.
 * @param string $title Notification title.
 * @param string $message Notification message.
 * @return int Existing id or 0.
 */
function demoCrmFindNotificationId(PDO $pdo, int $userId, string $title, string $message): int
{
    $stmt = $pdo->prepare('SELECT id FROM notifications WHERE user_id = ? AND title = ? AND message = ? LIMIT 1');
    $stmt->execute([$userId, $title, $message]);
    $id = $stmt->fetchColumn();
    return $id === false ? 0 : (int)$id;
}

/**
 * Seed demo notifications for admin, teachers, parents and students.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedNotifications(PDO $pdo, array $ctx): array
{
    $rows = demoCrmNotificationRows($ctx);
    $inserted = 0;
    $stmt = $pdo->prepare('INSERT INTO notifications (user_id, title, message, type, link, read_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ($rows as $row) {
        if (demoCrmFindNotificationId($pdo, (int)$row['user_id'], $row['title'], $row['message']) > 0) {
            continue;
        }
        $stmt->execute([
            (int)$row['user_id'],
            $row['title'],
            $row['message'],
            $row['type'],
            $row['link'],
            $row['read_at'],
            $row['created_at'],
        ]);
        demoCrmTrackRecord($pdo, 'notifications', (int)$pdo->lastInsertId());
        $inserted++;
    }
    $notes = [];
    if ($rows === []) {
        $notes[] = 'notifications: skipped because the demo context has no admin, teachers, parents or students.';
    }
    return ['inserted' => ['notifications' => $inserted], 'updated' => [], 'notes' => $notes];
}

/**
 * Resolve a demo user id from a role list, falling back to any other demo role.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param string $kind Role key: parent, teacher or student.
 * @param int $index Preferred position inside the role list.
 * @return int User id or 0 when no demo people exist.
 */
function demoCrmDemoUserId(array $ctx, string $kind, int $index): int
{
    $lists = ['parent' => $ctx['parents'], 'teacher' => $ctx['teachers'], 'student' => $ctx['students']];
    $preferred = isset($lists[$kind]) ? $lists[$kind] : [];
    if ($preferred !== []) {
        return (int)$preferred[$index % count($preferred)]['user_id'];
    }
    foreach ($lists as $people) {
        if ($people !== []) {
            return (int)$people[0]['user_id'];
        }
    }
    return 0;
}

/**
 * Build the support ticket specs seeded by this engine.
 *
 * @return array<int, array<string, mixed>>
 */
function demoCrmTicketSpecs(): array
{
    return [
        [
            'owner_kind' => 'parent',
            'owner_index' => 0,
            'ticket_number' => 'DEMO-TKT-0001',
            'subject' => 'Fee receipt not showing in the parent portal',
            'message' => "Good morning. I paid the Term 1 fees at the bank last week, but the payment is not showing in the parent portal. Could you please check whether the receipt was recorded? Thank you.",
            'priority' => 'medium',
            'status' => 'resolved',
            'days_ago' => 38,
            'hour' => 9,
            'replies' => [
                ['by' => 'admin', 'message' => 'Thank you for reporting this. We have located your payment and updated the fee record. The receipt is now visible in the portal.', 'days_ago' => 37, 'hour' => 11, 'read' => 1],
                ['by' => 'owner', 'message' => 'I can see the receipt now. Thank you for the quick help.', 'days_ago' => 36, 'hour' => 8, 'read' => 1],
            ],
        ],
        [
            'owner_kind' => 'parent',
            'owner_index' => 1,
            'ticket_number' => 'DEMO-TKT-0002',
            'subject' => 'Unable to log in to the parent portal',
            'message' => "Hello, I have been trying to log in to the parent portal since yesterday, but the page keeps saying the password is incorrect. I have already tried resetting it once. Please help.",
            'priority' => 'high',
            'status' => 'resolved',
            'days_ago' => 34,
            'hour' => 14,
            'replies' => [
                ['by' => 'admin', 'message' => 'We have reset your portal password and sent a temporary password to your registered e-mail address. Please change it after your first login.', 'days_ago' => 33, 'hour' => 10, 'read' => 1],
                ['by' => 'owner', 'message' => 'The new password works. Thank you.', 'days_ago' => 33, 'hour' => 16, 'read' => 1],
            ],
        ],
        [
            'owner_kind' => 'teacher',
            'owner_index' => 0,
            'ticket_number' => 'DEMO-TKT-0003',
            'subject' => 'Projector not working in Room 12',
            'message' => "The projector in Room 12 does not turn on and shows a red light on the power button. I have two lessons that need slides this week. Could maintenance take a look?",
            'priority' => 'medium',
            'status' => 'in_progress',
            'days_ago' => 28,
            'hour' => 8,
            'replies' => [
                ['by' => 'admin', 'message' => 'Thank you for reporting this. We have logged a maintenance request for Room 12 and will update you once it is repaired.', 'days_ago' => 27, 'hour' => 9, 'read' => 0],
                ['by' => 'admin', 'message' => 'Maintenance will replace the projector lamp tomorrow morning and test the unit before the first lesson.', 'days_ago' => 25, 'hour' => 15, 'read' => 0],
            ],
        ],
        [
            'owner_kind' => 'parent',
            'owner_index' => 2,
            'ticket_number' => 'DEMO-TKT-0004',
            'subject' => 'Request for a school bus route change',
            'message' => "We have moved to a new address and would like to request a change to the bus route for our child. The new address is closer to the north gate. Please let us know what documents are needed.",
            'priority' => 'low',
            'status' => 'open',
            'days_ago' => 22,
            'hour' => 11,
            'replies' => [
                ['by' => 'admin', 'message' => 'Thank you for your request. Please send the new address proof to the transport office and we will review the route change this week.', 'days_ago' => 21, 'hour' => 10, 'read' => 0],
            ],
        ],
        [
            'owner_kind' => 'student',
            'owner_index' => 0,
            'ticket_number' => 'DEMO-TKT-0005',
            'subject' => 'Exam timetable clash',
            'message' => "I have two exams scheduled at the same time on the Term 1 timetable, Mathematics and Physics. Could you please confirm which one I should attend?",
            'priority' => 'high',
            'status' => 'in_progress',
            'days_ago' => 18,
            'hour' => 13,
            'replies' => [
                ['by' => 'admin', 'message' => 'Thank you for flagging this. We are checking the timetable with the examinations office and will publish a corrected schedule shortly.', 'days_ago' => 17, 'hour' => 9, 'read' => 1],
                ['by' => 'owner', 'message' => 'Thank you, I will keep checking the notice board.', 'days_ago' => 16, 'hour' => 10, 'read' => 1],
            ],
        ],
        [
            'owner_kind' => 'teacher',
            'owner_index' => 1,
            'ticket_number' => 'DEMO-TKT-0006',
            'subject' => 'Need access to the lab inventory system',
            'message' => "I have been asked to update the science lab inventory, but I do not have access to the inventory module. Could my account be given the required permission?",
            'priority' => 'medium',
            'status' => 'on_hold',
            'days_ago' => 15,
            'hour' => 10,
            'replies' => [
                ['by' => 'admin', 'message' => 'Your request has been forwarded to the system administrator. We are waiting for approval before granting access.', 'days_ago' => 14, 'hour' => 12, 'read' => 1],
            ],
        ],
        [
            'owner_kind' => 'parent',
            'owner_index' => 3,
            'ticket_number' => 'DEMO-TKT-0007',
            'subject' => 'Concern about an attendance record',
            'message' => "The portal shows my child absent on a day when they were at school. I would like the attendance record to be reviewed because the absence is affecting their attendance percentage.",
            'priority' => 'high',
            'status' => 'open',
            'days_ago' => 12,
            'hour' => 9,
            'replies' => [
                ['by' => 'admin', 'message' => 'Thank you for letting us know. We have asked the class teacher to verify the register and will update you within two working days.', 'days_ago' => 11, 'hour' => 14, 'read' => 0],
            ],
        ],
        [
            'owner_kind' => 'parent',
            'owner_index' => 4,
            'ticket_number' => 'DEMO-TKT-0008',
            'subject' => 'School uniform sizing question',
            'message' => "Could you advise where we can buy the school uniform and whether the sizes run small? We would like to order two sets before the new term.",
            'priority' => 'low',
            'status' => 'resolved',
            'days_ago' => 10,
            'hour' => 15,
            'replies' => [
                ['by' => 'admin', 'message' => 'School uniforms are available from the school shop on weekdays between 8:00 AM and 4:00 PM. Our staff can help you choose the right size.', 'days_ago' => 9, 'hour' => 10, 'read' => 1],
            ],
        ],
        [
            'owner_kind' => 'student',
            'owner_index' => 1,
            'ticket_number' => 'DEMO-TKT-0009',
            'subject' => 'Library book return date extension',
            'message' => "I borrowed a library book for my project, but the return date is before my presentation. Could I have a short extension?",
            'priority' => 'low',
            'status' => 'open',
            'days_ago' => 7,
            'hour' => 12,
            'replies' => [
                ['by' => 'admin', 'message' => 'We have noted your request. Please visit the library desk and the librarian will confirm the extension.', 'days_ago' => 6, 'hour' => 9, 'read' => 0],
            ],
        ],
        [
            'owner_kind' => 'teacher',
            'owner_index' => 2,
            'ticket_number' => 'DEMO-TKT-0010',
            'subject' => 'Parent-teacher meeting scheduling issue',
            'message' => "The scheduling form for the parent-teacher meeting is not saving my time slots. I tried twice with different browsers. Could you check the form?",
            'priority' => 'medium',
            'status' => 'resolved',
            'days_ago' => 5,
            'hour' => 11,
            'replies' => [
                ['by' => 'admin', 'message' => 'Thank you for reporting this. The form has been reset and your slots have been saved manually. Please log in and confirm.', 'days_ago' => 4, 'hour' => 10, 'read' => 1],
                ['by' => 'owner', 'message' => 'I have confirmed the slots. Thank you.', 'days_ago' => 4, 'hour' => 15, 'read' => 1],
            ],
        ],
        [
            'owner_kind' => 'parent',
            'owner_index' => 5,
            'ticket_number' => 'DEMO-TKT-0011',
            'subject' => 'Payment plan enquiry for Term 2',
            'message' => "We would like to ask whether the Term 2 fees can be paid in three instalments. Could you send us the details of the payment plan process?",
            'priority' => 'high',
            'status' => 'open',
            'days_ago' => 2,
            'hour' => 10,
            'replies' => [
                ['by' => 'admin', 'message' => 'Thank you for your enquiry. The accounts office will send you the payment plan form today. Please complete and return it by the end of the week.', 'days_ago' => 1, 'hour' => 9, 'read' => 0],
            ],
        ],
        [
            'owner_kind' => 'student',
            'owner_index' => 2,
            'ticket_number' => 'DEMO-TKT-0012',
            'subject' => 'Lost student ID card',
            'message' => "I lost my student ID card in the sports hall yesterday. How can I request a replacement and is there a fee?",
            'priority' => 'low',
            'status' => 'in_progress',
            'days_ago' => 1,
            'hour' => 9,
            'replies' => [
                ['by' => 'admin', 'message' => 'Please report the loss to the school office tomorrow morning. A replacement card will be printed within two working days.', 'days_ago' => 1, 'hour' => 11, 'read' => 0],
            ],
        ],
    ];
}

/**
 * Resolve the author of a ticket reply.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param string $by Author kind: admin, teacher or owner.
 * @param int $ownerId Ticket owner user id.
 * @return int User id or 0 when none is available.
 */
function demoCrmReplyAuthor(array $ctx, string $by, int $ownerId): int
{
    if ($by === 'owner') {
        return $ownerId;
    }
    if ($by === 'teacher') {
        $teachers = $ctx['teachers'];
        if ($teachers !== []) {
            return (int)$teachers[0]['user_id'];
        }
        return (int)$ctx['creator_id'];
    }
    if ((int)$ctx['admin_id'] > 0) {
        return (int)$ctx['admin_id'];
    }
    return (int)$ctx['creator_id'];
}

/**
 * Find or insert one support ticket by ticket number.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $spec Ticket spec.
 * @param int $ownerId Ticket owner user id.
 * @return array{id: int, inserted: int}
 */
function demoCrmEnsureTicket(PDO $pdo, array $ctx, array $spec, int $ownerId): array
{
    $stmt = $pdo->prepare('SELECT id FROM support_tickets WHERE ticket_number = ? LIMIT 1');
    $stmt->execute([$spec['ticket_number']]);
    $id = $stmt->fetchColumn();
    if ($id !== false) {
        return ['id' => (int)$id, 'inserted' => 0];
    }
    $stmt = $pdo->prepare('INSERT INTO support_tickets (user_id, ticket_number, subject, message, priority, status, attachment, created_at) VALUES (?, ?, ?, ?, ?, ?, NULL, ?)');
    $stmt->execute([
        $ownerId,
        $spec['ticket_number'],
        $spec['subject'],
        $spec['message'],
        $spec['priority'],
        $spec['status'],
        demoCrmDate($ctx, -$spec['days_ago'], $spec['hour'], 0),
    ]);
    $ticketId = (int)$pdo->lastInsertId();
    demoCrmTrackRecord($pdo, 'support_tickets', $ticketId);
    return ['id' => $ticketId, 'inserted' => 1];
}

/**
 * Insert one ticket reply when it does not exist yet.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @param int $ticketId Ticket id.
 * @param array<string, mixed> $reply Reply spec.
 * @param int $authorId Reply author user id.
 * @return int 1 when inserted, 0 when it already existed.
 */
function demoCrmEnsureTicketReply(PDO $pdo, array $ctx, int $ticketId, array $reply, int $authorId): int
{
    $stmt = $pdo->prepare('SELECT id FROM ticket_replies WHERE ticket_id = ? AND message = ? LIMIT 1');
    $stmt->execute([$ticketId, $reply['message']]);
    if ($stmt->fetchColumn() !== false) {
        return 0;
    }
    $stmt = $pdo->prepare('INSERT INTO ticket_replies (ticket_id, user_id, message, is_read_by_user, created_at) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([
        $ticketId,
        $authorId,
        $reply['message'],
        (int)$reply['read'],
        demoCrmDate($ctx, -$reply['days_ago'], $reply['hour'], 0),
    ]);
    demoCrmTrackRecord($pdo, 'ticket_replies', (int)$pdo->lastInsertId());
    return 1;
}

/**
 * Seed demo support tickets and their replies.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedTickets(PDO $pdo, array $ctx): array
{
    if ($ctx['teachers'] === [] && $ctx['parents'] === [] && $ctx['students'] === []) {
        return ['inserted' => [], 'updated' => [], 'notes' => ['support tickets: skipped because the demo context has no teachers, parents or students.']];
    }
    $tickets = 0;
    $replies = 0;
    foreach (demoCrmTicketSpecs() as $spec) {
        $ownerId = demoCrmDemoUserId($ctx, $spec['owner_kind'], $spec['owner_index']);
        if ($ownerId <= 0) {
            continue;
        }
        $ticket = demoCrmEnsureTicket($pdo, $ctx, $spec, $ownerId);
        $tickets += $ticket['inserted'];
        foreach ($spec['replies'] as $reply) {
            $authorId = demoCrmReplyAuthor($ctx, $reply['by'], $ownerId);
            if ($authorId <= 0) {
                continue;
            }
            $replies += demoCrmEnsureTicketReply($pdo, $ctx, $ticket['id'], $reply, $authorId);
        }
    }
    return ['inserted' => ['support_tickets' => $tickets, 'ticket_replies' => $replies], 'updated' => [], 'notes' => []];
}

/**
 * Build the knowledge base articles seeded by this engine.
 *
 * @return array<int, array<string, mixed>>
 */
function demoCrmKnowledgeBaseSpecs(): array
{
    return [
        [
            'title' => 'How to Apply for Admission',
            'content' => "Applications for admission are accepted throughout the academic year, although places for the new term are confirmed in the final two weeks before classes begin.\n\nTo apply, complete the online admission form and upload a copy of the student's birth certificate, the most recent school report and a passport-size photograph. The admissions office will contact you within three working days to schedule a short placement assessment.\n\nFamilies who need help with the form can visit the school office between 8:00 AM and 4:00 PM, Monday to Friday. Late applications are considered when places remain available.",
            'created_days_ago' => 45,
            'updated_days_ago' => 40,
        ],
        [
            'title' => 'Understanding School Fees and Payment Options',
            'content' => "School fees cover tuition, learning materials, examinations and basic co-curricular activities. The fee structure for each grade is published at the start of the academic year and is available in the parent portal.\n\nFees can be paid at the bank using the school account details on your fee statement, or directly at the accounts office. Always keep your receipt and share a copy with the accounts office so your record is updated quickly.\n\nFamilies who need support can ask about instalment plans. Please contact the accounts office before the payment deadline to agree a schedule.",
            'created_days_ago' => 44,
            'updated_days_ago' => 35,
        ],
        [
            'title' => 'Attendance Policy and Absence Reporting',
            'content' => "Regular attendance is essential for learning. Students are expected to attend all lessons and to arrive at school at least ten minutes before the first bell.\n\nWhen a student is absent, a parent or guardian should inform the class teacher on the first day of absence and provide a written note when the student returns. Planned absences, such as family travel, should be requested at least one week in advance.\n\nAttendance is recorded daily and shown in the parent and student portals. Students whose attendance falls below 90% may be invited to a meeting with the class teacher.",
            'created_days_ago' => 42,
            'updated_days_ago' => 32,
        ],
        [
            'title' => "How to Read Your Child's Report Card",
            'content' => "The report card is published in the parent portal at the end of each term. It summarises subject grades, marks achieved in each assessment, attendance and teacher comments.\n\nRead the subject sections first and look at the progress trend across terms rather than a single score. The teacher comment explains strengths and the next steps for improvement.\n\nIf you have questions about a grade, contact the subject teacher through the messages page or request a short meeting during parent-teacher days.",
            'created_days_ago' => 40,
            'updated_days_ago' => 30,
        ],
        [
            'title' => 'Examination Guidelines and Timetables',
            'content' => "Examination timetables are published in the student and parent portals at least two weeks before the examination period. Students should confirm their seat number and subject dates in advance.\n\nStudents must arrive at least 20 minutes before each session and bring their own stationery. Mobile phones and smart watches are not allowed in the examination room.\n\nIf a student is ill during the examination period, the family should contact the school office before the start of the session with a medical note so that alternative arrangements can be considered.",
            'created_days_ago' => 38,
            'updated_days_ago' => 28,
        ],
        [
            'title' => 'Using the Parent and Student Portals',
            'content' => "The parent and student portals give access to attendance, fee statements, results, surveys, announcements and messages. Each user receives their own login details from the school office.\n\nTo sign in, open the login page, enter your username and password and select the correct role. Parents can switch between linked children on the dashboard. If you forget your password, use the forgot password link or contact the school office for a reset.\n\nPlease do not share your login details with anyone. Sign out when you finish using a shared computer.",
            'created_days_ago' => 36,
            'updated_days_ago' => 25,
        ],
        [
            'title' => 'Data Privacy and Account Security',
            'content' => "The school collects and stores student and family information only for educational and administrative purposes. Access is limited to staff who need the information to support students.\n\nKeep your portal password private and choose a strong password that is not used on other websites. If you believe your account has been accessed without permission, change your password immediately and contact the school office.\n\nPersonal data is handled in line with the school privacy policy. Requests to review or correct your information can be sent to the school office.",
            'created_days_ago' => 34,
            'updated_days_ago' => 22,
        ],
        [
            'title' => 'Contacting the School and Support Channels',
            'content' => "The school office is open from 8:00 AM to 4:00 PM, Monday to Friday. You can call or visit for admissions, fees, transport and general enquiries.\n\nFor academic questions, contact the subject teacher through the messages page in the portal. For account or portal issues, submit a support ticket from the contact page so that the request is tracked and answered.\n\nUrgent safety or safeguarding concerns should always be reported to the school office by phone rather than through the portal.",
            'created_days_ago' => 32,
            'updated_days_ago' => 20,
        ],
        [
            'title' => 'Transport and Bus Route Information',
            'content' => "School bus routes serve the main neighbourhoods around the school. The current route list and estimated pickup times are available from the transport office and are shared at the start of each term.\n\nParents should ensure that students arrive at the pickup stop five minutes early and that the driver has the correct contact details. Changes of address or route requests should be submitted as a support ticket so the transport office can review availability.\n\nIf a bus is delayed by more than 15 minutes, the school will send a notification through the portal where possible.",
            'created_days_ago' => 30,
            'updated_days_ago' => 15,
        ],
        [
            'title' => 'Co-Curricular Activities and Clubs',
            'content' => "Students can join a range of clubs and activities, including sports, debate, music and drama, science and community service. Most clubs meet after lessons during the week and are supervised by teachers.\n\nSign-up forms are shared at the start of each term and places are allocated on a first-come basis. Students are expected to attend regularly once they have joined a club.\n\nParents are welcome to attend club showcases and school events. For questions about a specific activity, contact the club coordinator through the school office.",
            'created_days_ago' => 28,
            'updated_days_ago' => 10,
        ],
    ];
}

/**
 * Insert one knowledge base article when its title is not present yet.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $spec Article spec.
 * @return int 1 when inserted, 0 when it already existed.
 */
function demoCrmEnsureKnowledgeBaseArticle(PDO $pdo, array $ctx, array $spec): int
{
    $stmt = $pdo->prepare('SELECT id FROM knowledge_base WHERE title = ? LIMIT 1');
    $stmt->execute([$spec['title']]);
    if ($stmt->fetchColumn() !== false) {
        return 0;
    }
    $stmt = $pdo->prepare('INSERT INTO knowledge_base (title, content, created_at, updated_at) VALUES (?, ?, ?, ?)');
    $stmt->execute([
        $spec['title'],
        $spec['content'],
        demoCrmDate($ctx, -$spec['created_days_ago'], 10, 0),
        demoCrmDate($ctx, -$spec['updated_days_ago'], 11, 0),
    ]);
    demoCrmTrackRecord($pdo, 'knowledge_base', (int)$pdo->lastInsertId());
    return 1;
}

/**
 * Seed practical knowledge base help articles.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedKnowledgeBase(PDO $pdo, array $ctx): array
{
    $inserted = 0;
    foreach (demoCrmKnowledgeBaseSpecs() as $spec) {
        $inserted += demoCrmEnsureKnowledgeBaseArticle($pdo, $ctx, $spec);
    }
    return ['inserted' => ['knowledge_base' => $inserted], 'updated' => [], 'notes' => []];
}

/**
 * Ensure the demo feedback subjects exist.
 *
 * @param PDO $pdo Database connection.
 * @return int Number of subjects inserted.
 */
function demoCrmEnsureFeedbackSubjects(PDO $pdo): int
{
    $added = 0;
    $stmt = $pdo->prepare("INSERT IGNORE INTO feedback_subjects (subject, status) VALUES (?, 'active')");
    foreach (['Academic', 'Facilities', 'Transport', 'Communication'] as $subject) {
        $stmt->execute([$subject]);
        $added += $stmt->rowCount();
    }
    return $added;
}

/**
 * Build the feedback entries seeded by this engine.
 *
 * @return array<int, array<string, mixed>>
 */
function demoCrmFeedbackSpecs(): array
{
    return [
        [
            'owner_kind' => 'parent',
            'owner_index' => 0,
            'subject' => 'Communication',
            'message' => 'The new parent portal is easy to use and I can see announcements, fees and results in one place. Thank you to the team for the clear updates.',
            'rating' => 5,
            'status' => 'resolved',
            'admin_reply' => 'Thank you for the kind words. We have shared your feedback with the communications team and the class teachers.',
            'user_reply' => null,
            'admin_notes' => 'Positive feedback; shared with staff.',
            'days_ago' => 41,
            'hour' => 10,
        ],
        [
            'owner_kind' => 'parent',
            'owner_index' => 1,
            'subject' => 'Academic',
            'message' => 'The homework load in Grade 8 seems heavier than last term. Could the school share a weekly homework schedule so families can plan better?',
            'rating' => 4,
            'status' => 'in_progress',
            'admin_reply' => 'Thank you for raising this. The academic team is reviewing homework loads for each grade and will share a weekly homework schedule by e-mail.',
            'user_reply' => 'Thank you, I will look out for the e-mail.',
            'admin_notes' => 'Forwarded to the academic coordinator.',
            'days_ago' => 35,
            'hour' => 11,
        ],
        [
            'owner_kind' => 'parent',
            'owner_index' => 2,
            'subject' => 'Facilities',
            'message' => 'The water fountains near the primary block were out of order for two days last week. Could they be checked more often?',
            'rating' => 3,
            'status' => 'resolved',
            'admin_reply' => 'The maintenance team repaired the fountains on Friday. Thank you for reporting the issue.',
            'user_reply' => null,
            'admin_notes' => 'Facilities ticket closed.',
            'days_ago' => 30,
            'hour' => 9,
        ],
        [
            'owner_kind' => 'parent',
            'owner_index' => 3,
            'subject' => 'Transport',
            'message' => 'The morning bus has been arriving about 15 minutes late this month, which makes it difficult for parents to reach work on time.',
            'rating' => 3,
            'status' => 'in_progress',
            'admin_reply' => 'We are reviewing the morning route timing with the transport provider and will update parents this week.',
            'user_reply' => null,
            'admin_notes' => 'Transport team investigating route timing.',
            'days_ago' => 26,
            'hour' => 14,
        ],
        [
            'owner_kind' => 'teacher',
            'owner_index' => 0,
            'subject' => 'Academic',
            'message' => 'More planning time during the week would help us prepare practical lessons and give timely feedback on assessments.',
            'rating' => 4,
            'status' => 'open',
            'admin_reply' => null,
            'user_reply' => null,
            'admin_notes' => null,
            'days_ago' => 22,
            'hour' => 16,
        ],
        [
            'owner_kind' => 'parent',
            'owner_index' => 4,
            'subject' => 'Communication',
            'message' => 'It would help to receive school announcements by SMS as well as e-mail, especially for changes to events and transport.',
            'rating' => 4,
            'status' => 'resolved',
            'admin_reply' => 'We have added SMS notifications to the communications plan for next term.',
            'user_reply' => null,
            'admin_notes' => 'Approved for next term.',
            'days_ago' => 19,
            'hour' => 10,
        ],
        [
            'owner_kind' => 'student',
            'owner_index' => 0,
            'subject' => 'Facilities',
            'message' => 'The library could stay open longer during exam weeks so that students can revise in a quiet place after lessons.',
            'rating' => 4,
            'status' => 'resolved',
            'admin_reply' => 'The library will be open until 6:00 PM during examination weeks. The schedule is posted on the library notice board.',
            'user_reply' => null,
            'admin_notes' => 'Library hours updated.',
            'days_ago' => 16,
            'hour' => 12,
        ],
        [
            'owner_kind' => 'parent',
            'owner_index' => 5,
            'subject' => 'Fee Request',
            'message' => 'Could the school provide a breakdown of the Term 2 fee items? The total was higher than we expected.',
            'rating' => 3,
            'status' => 'in_progress',
            'admin_reply' => 'The accounts office is preparing an itemised breakdown and will e-mail it to you this week.',
            'user_reply' => 'Thank you, that would be very helpful.',
            'admin_notes' => 'Accounts to follow up.',
            'days_ago' => 13,
            'hour' => 9,
        ],
        [
            'owner_kind' => 'teacher',
            'owner_index' => 1,
            'subject' => 'Communication',
            'message' => 'The staff bulletin is very useful. Could it be shared on Monday instead of Friday so we can plan the week ahead?',
            'rating' => 4,
            'status' => 'open',
            'admin_reply' => null,
            'user_reply' => null,
            'admin_notes' => null,
            'days_ago' => 10,
            'hour' => 15,
        ],
        [
            'owner_kind' => 'parent',
            'owner_index' => 6,
            'subject' => 'General',
            'message' => 'Thank you to the teachers who supported the science exhibition. It was well organised and the students were very proud of their projects.',
            'rating' => 5,
            'status' => 'resolved',
            'admin_reply' => 'Thank you for the wonderful feedback. We will pass it on to the science department.',
            'user_reply' => null,
            'admin_notes' => 'Shared with staff.',
            'days_ago' => 7,
            'hour' => 11,
        ],
        [
            'owner_kind' => 'student',
            'owner_index' => 1,
            'subject' => 'Technical Request',
            'message' => 'The student portal sometimes logs me out when I open the results page on my phone. Could this be checked?',
            'rating' => 2,
            'status' => 'open',
            'admin_reply' => null,
            'user_reply' => null,
            'admin_notes' => 'Reported to IT support; awaiting browser details.',
            'days_ago' => 5,
            'hour' => 17,
        ],
        [
            'owner_kind' => 'parent',
            'owner_index' => 7,
            'subject' => 'Complaint',
            'message' => 'The pickup area is very crowded at the end of the day and it is hard to find the bus safely. Could traffic be managed better?',
            'rating' => 2,
            'status' => 'in_progress',
            'admin_reply' => 'Thank you for raising this safety concern. We are trialling a new pickup lane arrangement this week and will review it with parents.',
            'user_reply' => null,
            'admin_notes' => 'Safety committee reviewing pickup flow.',
            'days_ago' => 3,
            'hour' => 13,
        ],
    ];
}

/**
 * Check whether a feedback entry already exists.
 *
 * @param PDO $pdo Database connection.
 * @param int $userId Feedback author user id.
 * @param string $subject Feedback subject.
 * @param string $message Feedback message.
 * @return bool
 */
function demoCrmFeedbackExists(PDO $pdo, int $userId, string $subject, string $message): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM feedback WHERE user_id = ? AND subject = ? AND message = ?');
    $stmt->execute([$userId, $subject, $message]);
    return (int)$stmt->fetchColumn() > 0;
}

/**
 * Insert one feedback entry with an explicit id.
 *
 * The feedback table does not define AUTO_INCREMENT on its id column in the
 * bundled schema, so the seeder assigns ids after the current maximum.
 *
 * @param PDO $pdo Database connection.
 * @param int $feedbackId Explicit feedback id.
 * @param int $userId Feedback author user id.
 * @param array<string, mixed> $spec Feedback spec.
 * @param string $createdAt Creation datetime.
 * @return void
 */
function demoCrmInsertFeedback(PDO $pdo, int $feedbackId, int $userId, array $spec, string $createdAt): void
{
    $stmt = $pdo->prepare('INSERT INTO feedback (id, user_id, subject, message, rating, admin_reply, user_reply, status, admin_notes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $feedbackId,
        $userId,
        $spec['subject'],
        $spec['message'],
        (int)$spec['rating'],
        $spec['admin_reply'],
        $spec['user_reply'],
        $spec['status'],
        $spec['admin_notes'],
        $createdAt,
    ]);
    demoCrmTrackRecord($pdo, 'feedback', $feedbackId);
}

/**
 * Seed feedback subjects and feedback entries from demo users.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedFeedback(PDO $pdo, array $ctx): array
{
    $subjectsAdded = demoCrmEnsureFeedbackSubjects($pdo);
    if ($ctx['teachers'] === [] && $ctx['parents'] === [] && $ctx['students'] === []) {
        return [
            'inserted' => ['feedback_subjects' => $subjectsAdded],
            'updated' => [],
            'notes' => ['feedback: subjects were ensured but entries were skipped because the demo context has no teachers, parents or students.'],
        ];
    }
    $nextId = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM feedback')->fetchColumn();
    $inserted = 0;
    foreach (demoCrmFeedbackSpecs() as $spec) {
        $userId = demoCrmDemoUserId($ctx, $spec['owner_kind'], $spec['owner_index']);
        if ($userId <= 0) {
            continue;
        }
        if (demoCrmFeedbackExists($pdo, $userId, $spec['subject'], $spec['message'])) {
            continue;
        }
        $nextId++;
        demoCrmInsertFeedback($pdo, $nextId, $userId, $spec, demoCrmDate($ctx, -$spec['days_ago'], $spec['hour'], 0));
        $inserted++;
    }
    return ['inserted' => ['feedback' => $inserted, 'feedback_subjects' => $subjectsAdded], 'updated' => [], 'notes' => []];
}

/**
 * Build the e-mail template specs seeded by this engine.
 *
 * @return array<int, array<string, mixed>>
 */
function demoCrmTemplateSpecs(): array
{
    return [
        [
            'name' => 'Demo — Fee Reminder',
            'subject' => 'Fee payment reminder for {{student_name}}',
            'placeholders' => '{{parent_name}}, {{student_name}}, {{balance}}, {{due_date}}, {{school_name}}',
            'content' => "Dear {{parent_name}},\n\nThis is a friendly reminder that the outstanding fee balance for {{student_name}} is {{balance}}. Please settle the amount by {{due_date}} to avoid late payment charges.\n\nIf you have already paid, please share the receipt with the accounts office so we can update your record.\n\nKind regards,\n{{school_name}} Accounts Office",
        ],
        [
            'name' => 'Demo — Exam Results Published',
            'subject' => 'Term results for {{student_name}} are now available',
            'placeholders' => '{{parent_name}}, {{student_name}}, {{term}}, {{academic_year}}, {{school_name}}',
            'content' => "Dear {{parent_name}},\n\nThe {{term}} results for {{student_name}} for the {{academic_year}} academic year have been published in the parent portal.\n\nPlease review the subject grades, teacher comments and attendance summary with your child. If you would like to discuss the results, contact the class teacher to arrange a short meeting.\n\nKind regards,\n{{school_name}} Academic Office",
        ],
        [
            'name' => 'Demo — Parent-Teacher Meeting',
            'subject' => 'Invitation: Parent-Teacher Meeting on {{meeting_date}}',
            'placeholders' => '{{parent_name}}, {{student_name}}, {{meeting_date}}, {{meeting_time}}, {{venue}}, {{school_name}}',
            'content' => "Dear {{parent_name}},\n\nYou are invited to meet {{student_name}}'s teachers on {{meeting_date}} at {{meeting_time}} in the {{venue}}.\n\nThis is a valuable opportunity to review progress, ask questions and agree on learning goals for the term. Please book a time slot in the parent portal so we can keep waiting times short.\n\nWe look forward to meeting you.\n\nKind regards,\n{{school_name}}",
        ],
        [
            'name' => 'Demo — Attendance Notice',
            'subject' => 'Attendance notice for {{student_name}}',
            'placeholders' => '{{parent_name}}, {{student_name}}, {{attendance_rate}}, {{term}}, {{school_name}}',
            'content' => "Dear {{parent_name}},\n\nWe are writing to let you know that {{student_name}}'s attendance for {{term}} is currently {{attendance_rate}}.\n\nRegular attendance is important for learning and for keeping up with assessments. Please contact the class teacher if there are circumstances affecting attendance so that we can offer support.\n\nThank you for your partnership.\n\nKind regards,\n{{school_name}}",
        ],
        [
            'name' => 'Demo — Welcome Email',
            'subject' => 'Welcome to {{school_name}} - {{academic_year}}',
            'placeholders' => '{{full_name}}, {{username}}, {{role}}, {{school_name}}, {{academic_year}}',
            'content' => "Dear {{full_name}},\n\nWelcome to {{school_name}} for the {{academic_year}} academic year. Your account has been created with the role of {{role}}.\n\nYour username is {{username}}. Please sign in to the portal and change your password after your first login. From the portal you can access announcements, messages, fees, results and surveys.\n\nIf you need help, contact the school office or submit a support ticket.\n\nKind regards,\n{{school_name}}",
        ],
        [
            'name' => 'Demo — Event Announcement',
            'subject' => 'Upcoming school event: {{event_name}}',
            'placeholders' => '{{recipient_name}}, {{event_name}}, {{event_date}}, {{event_time}}, {{venue}}, {{school_name}}',
            'content' => "Dear {{recipient_name}},\n\nWe are pleased to invite you to {{event_name}} on {{event_date}} at {{event_time}} in the {{venue}}.\n\nPlease check the school calendar for the full programme and arrival details. We look forward to seeing you there.\n\nKind regards,\n{{school_name}}",
        ],
    ];
}

/**
 * Insert one e-mail template by its unique name when it is missing.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $spec Template spec.
 * @return array{inserted: int, updated: int}
 */
function demoCrmEnsureTemplate(PDO $pdo, array $ctx, array $spec): array
{
    $stmt = $pdo->prepare('SELECT id, subject, placeholders, content FROM templates WHERE name = ? LIMIT 1');
    $stmt->execute([$spec['name']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
        $stmt = $pdo->prepare('INSERT INTO templates (name, subject, placeholders, content, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $spec['name'],
            $spec['subject'],
            $spec['placeholders'],
            $spec['content'],
            demoCrmDate($ctx, -40, 9, 0),
            demoCrmDate($ctx, -20, 10, 0),
        ]);
        demoCrmTrackRecord($pdo, 'templates', (int)$pdo->lastInsertId());
        return ['inserted' => 1, 'updated' => 0];
    }
    return ['inserted' => 0, 'updated' => 0];
}

/**
 * Seed demo e-mail templates (names are unique).
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedTemplates(PDO $pdo, array $ctx): array
{
    $inserted = 0;
    $updated = 0;
    foreach (demoCrmTemplateSpecs() as $spec) {
        $result = demoCrmEnsureTemplate($pdo, $ctx, $spec);
        $inserted += $result['inserted'];
        $updated += $result['updated'];
    }
    return ['inserted' => ['templates' => $inserted], 'updated' => ['templates' => $updated], 'notes' => []];
}

/**
 * Build every survey spec seeded by this engine.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmSurveySpecs(array $ctx): array
{
    return [
        demoCrmParentSurveySpec($ctx),
        demoCrmStudentSurveySpec($ctx),
        demoCrmTeacherSurveySpec($ctx),
        demoCrmPublicSurveySpec($ctx),
    ];
}

/**
 * Build the Parent Satisfaction Survey spec.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmParentSurveySpec(array $ctx): array
{
    return [
        'title' => 'Parent Satisfaction Survey',
        'description' => "We value your feedback on your child's school experience. Your responses help us improve teaching, communication and school facilities. This short survey takes about three minutes to complete.",
        'category' => 'Parent Engagement',
        'category_description' => 'Feedback from parents and guardians about school life.',
        'roles' => [3],
        'is_public' => 0,
        'is_anonymous' => 0,
        'starts' => -12,
        'ends' => 32,
        'created' => -15,
        'fields' => [
            [
                'type' => 'rating',
                'label' => 'How satisfied are you with the overall school experience for your child?',
                'name' => 'overall_satisfaction',
                'options' => [],
                'scale' => ['5', '5', '4', '4', '4', '3', '5', '4', '5', '3', '4', '5'],
                'required' => true,
                'order' => 0,
            ],
            [
                'type' => 'radio',
                'label' => 'How satisfied are you with communication from teachers?',
                'name' => 'teacher_communication',
                'options' => ['Very Satisfied', 'Satisfied', 'Neutral', 'Dissatisfied', 'Very Dissatisfied'],
                'picks' => [0, 0, 1, 1, 1, 2, 2, 3, 4],
                'required' => true,
                'order' => 1,
            ],
            [
                'type' => 'checkbox',
                'label' => 'Which channels do you prefer for school updates?',
                'name' => 'preferred_channels',
                'options' => ['Email', 'SMS', 'Mobile App', 'Printed Newsletter', 'Phone Call'],
                'required' => true,
                'order' => 2,
            ],
            [
                'type' => 'select',
                'label' => 'Which area should the school prioritise next year?',
                'name' => 'priority_area',
                'options' => ['Academic Support', 'Facilities', 'Co-Curricular Activities', 'Technology', 'Student Wellbeing'],
                'picks' => [0, 0, 1, 1, 2, 2, 3, 4],
                'required' => true,
                'order' => 3,
            ],
            [
                'type' => 'textarea',
                'label' => "What improvements would you suggest to enhance your child's learning experience?",
                'name' => 'improvement_suggestions',
                'options' => [],
                'samples' => [
                    'More practical activities and field trips.',
                    'Smaller group work in mathematics lessons.',
                    'More regular updates about homework and assessments.',
                    'Keep the current teachers and add more reading materials.',
                    'More after-school clubs for younger students.',
                ],
                'required' => false,
                'order' => 4,
            ],
            [
                'type' => 'text',
                'label' => 'Any other comments for the school leadership team?',
                'name' => 'additional_comments',
                'options' => [],
                'samples' => [
                    'Thank you for the support this term.',
                    'Please share the school calendar earlier next term.',
                    'The new parent portal has been very helpful.',
                    'More parking space at the main gate would help.',
                    'Keep up the good work.',
                ],
                'required' => false,
                'order' => 5,
            ],
        ],
        'respondents' => demoCrmDemoRespondents($ctx, 'parents', 12, 10),
    ];
}

/**
 * Build the Student Experience Survey spec.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmStudentSurveySpec(array $ctx): array
{
    return [
        'title' => 'Student Experience Survey',
        'description' => 'Tell us what school is really like for you. Your honest answers help us make lessons, clubs and school life better for every student. This survey is anonymous.',
        'category' => 'Student Experience',
        'category_description' => 'Student views on learning, activities and school life.',
        'roles' => [4],
        'is_public' => 0,
        'is_anonymous' => 1,
        'starts' => -10,
        'ends' => 25,
        'created' => -13,
        'fields' => [
            [
                'type' => 'rating',
                'label' => 'How would you rate your overall learning experience this year?',
                'name' => 'learning_experience',
                'options' => [],
                'scale' => ['5', '4', '4', '5', '3', '4', '4', '5', '3', '4', '5', '4', '5', '4'],
                'required' => true,
                'order' => 0,
            ],
            [
                'type' => 'radio',
                'label' => 'I feel comfortable asking my teachers for help when I need it.',
                'name' => 'ask_teachers_for_help',
                'options' => ['Strongly Agree', 'Agree', 'Neutral', 'Disagree', 'Strongly Disagree'],
                'picks' => [0, 0, 1, 1, 1, 2, 2, 3, 4],
                'required' => true,
                'order' => 1,
            ],
            [
                'type' => 'checkbox',
                'label' => 'Which school activities do you enjoy the most?',
                'name' => 'favourite_activities',
                'options' => ['Sports', 'Clubs', 'Debate', 'Music and Drama', 'Science Fair'],
                'required' => true,
                'order' => 2,
            ],
            [
                'type' => 'select',
                'label' => 'Which subject do you find most challenging?',
                'name' => 'challenging_subject',
                'options' => ['Mathematics', 'English', 'Physics', 'Chemistry', 'Biology', 'History'],
                'picks' => [0, 0, 1, 1, 2, 2, 3, 3, 4, 5],
                'required' => true,
                'order' => 3,
            ],
            [
                'type' => 'textarea',
                'label' => 'What would make school more enjoyable for you?',
                'name' => 'enjoyment_suggestions',
                'options' => [],
                'samples' => [
                    'More sports lessons and outdoor activities.',
                    'Fewer tests in the same week.',
                    'More choices for clubs.',
                    'More time for creative projects.',
                    'Better cafeteria food.',
                ],
                'required' => false,
                'order' => 4,
            ],
            [
                'type' => 'text',
                'label' => 'One thing you would change about your school day',
                'name' => 'one_change',
                'options' => [],
                'samples' => [
                    'Start later in the morning.',
                    'Longer lunch break.',
                    'More group work in class.',
                    'More library time.',
                    'More art lessons.',
                ],
                'required' => false,
                'order' => 5,
            ],
        ],
        'respondents' => demoCrmDemoRespondents($ctx, 'students', 14, 9),
    ];
}

/**
 * Build the Teacher Workload and Wellbeing Survey spec.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmTeacherSurveySpec(array $ctx): array
{
    return [
        'title' => 'Teacher Workload & Wellbeing Survey',
        'description' => 'This survey helps school leadership understand workload, planning time and the support teachers need. Your responses are anonymous and will be reviewed by the staff wellbeing committee.',
        'category' => 'Staff Wellbeing',
        'category_description' => 'Teacher workload, support and wellbeing.',
        'roles' => [2],
        'is_public' => 0,
        'is_anonymous' => 1,
        'starts' => -8,
        'ends' => 20,
        'created' => -11,
        'fields' => [
            [
                'type' => 'rating',
                'label' => 'How manageable is your current teaching workload?',
                'name' => 'workload_manageable',
                'options' => [],
                'scale' => ['4', '3', '4', '2', '3', '4', '3', '4', '2', '3', '4', '3'],
                'required' => true,
                'order' => 0,
            ],
            [
                'type' => 'rating',
                'label' => 'How supported do you feel by school leadership?',
                'name' => 'leadership_support',
                'options' => [],
                'scale' => ['5', '4', '4', '3', '4', '5', '3', '4', '4', '3', '5', '4'],
                'required' => true,
                'order' => 1,
            ],
            [
                'type' => 'radio',
                'label' => 'Do you feel you have adequate planning time during the school day?',
                'name' => 'planning_time',
                'options' => ['Yes', 'Sometimes', 'No'],
                'picks' => [0, 1, 1, 2, 2, 1, 1, 2, 0],
                'required' => true,
                'order' => 2,
            ],
            [
                'type' => 'checkbox',
                'label' => 'Which resources or tools would help you be more effective in the classroom?',
                'name' => 'classroom_resources',
                'options' => ['Interactive Boards', 'Laptops and Tablets', 'Printed Materials', 'Lab Equipment', 'Software Licences'],
                'required' => true,
                'order' => 3,
            ],
            [
                'type' => 'select',
                'label' => 'What is your biggest challenge this academic year?',
                'name' => 'biggest_challenge',
                'options' => ['Student Engagement', 'Workload and Time Management', 'Classroom Behaviour', 'Lack of Resources', 'Parent Communication'],
                'picks' => [0, 1, 1, 2, 3, 3, 4, 4, 1],
                'required' => true,
                'order' => 4,
            ],
            [
                'type' => 'textarea',
                'label' => 'What support would you like from school leadership next term?',
                'name' => 'support_request',
                'options' => [],
                'samples' => [
                    'More planning time and fewer meetings.',
                    'Additional classroom materials for practical lessons.',
                    'Professional development on student engagement.',
                    'A clear assessment calendar for the term.',
                    'More teaching assistants in large classes.',
                ],
                'required' => false,
                'order' => 5,
            ],
        ],
        'respondents' => demoCrmDemoRespondents($ctx, 'teachers', 9, 7),
    ];
}

/**
 * Build the public Community Open Feedback Survey spec.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmPublicSurveySpec(array $ctx): array
{
    return [
        'title' => 'Community Open Feedback Survey',
        'description' => 'This open survey is for parents, alumni and community members. Share your views on our school and help us plan community events and engagement for the coming year.',
        'category' => 'Community Feedback',
        'category_description' => 'Open feedback from parents, alumni and the wider community.',
        'roles' => [],
        'is_public' => 1,
        'is_anonymous' => 0,
        'starts' => -9,
        'ends' => 27,
        'created' => -12,
        'fields' => [
            [
                'type' => 'rating',
                'label' => "How would you rate the school's reputation in the community?",
                'name' => 'community_reputation',
                'options' => [],
                'scale' => ['5', '4', '4', '5', '3', '4', '5', '4', '4', '5'],
                'required' => true,
                'order' => 0,
            ],
            [
                'type' => 'radio',
                'label' => 'Have you attended any school event in the past 12 months?',
                'name' => 'attended_event',
                'options' => ['Yes', 'No'],
                'picks' => [0, 0, 0, 1, 0, 1, 0, 0, 1, 0],
                'required' => true,
                'order' => 1,
            ],
            [
                'type' => 'select',
                'label' => 'Which age group is your primary interest in the school?',
                'name' => 'interest_group',
                'options' => ['Early Years', 'Primary', 'Middle School', 'High School', 'Alumni and Community'],
                'picks' => [0, 1, 1, 2, 2, 3, 3, 4, 4, 0],
                'required' => true,
                'order' => 2,
            ],
            [
                'type' => 'checkbox',
                'label' => 'Which topics would you like us to share more updates about?',
                'name' => 'preferred_topics',
                'options' => ['Academics', 'Sports', 'Arts and Culture', 'Admissions', 'School Events'],
                'required' => true,
                'order' => 3,
            ],
            [
                'type' => 'textarea',
                'label' => 'What would you like the community to know about our school?',
                'name' => 'community_message',
                'options' => [],
                'samples' => [
                    'The teachers are dedicated and the students are confident.',
                    'The school events are well organised and welcoming.',
                    'The new facilities have made a real difference to families.',
                    'The science exhibition showed great student creativity.',
                    'Communication with parents has improved a lot.',
                ],
                'required' => false,
                'order' => 4,
            ],
            [
                'type' => 'text',
                'label' => 'Any suggestions for community engagement?',
                'name' => 'engagement_suggestions',
                'options' => [],
                'samples' => [
                    'Share a monthly community newsletter.',
                    'Invite local businesses to school events.',
                    'Publish the school calendar in the local noticeboard.',
                    'Organise an open day for prospective families.',
                    'More community sports events.',
                ],
                'required' => false,
                'order' => 5,
            ],
        ],
        'respondents' => demoCrmPublicRespondents($ctx),
    ];
}

/**
 * Build deterministic responses for demo users of one role.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param string $kind Context key: teachers, parents or students.
 * @param int $count Maximum number of respondents.
 * @param int $maxDays Most recent offset window in days.
 * @return array<int, array<string, mixed>>
 */
function demoCrmDemoRespondents(array $ctx, string $kind, int $count, int $maxDays): array
{
    $people = $ctx[$kind];
    $total = min($count, count($people));
    $rows = [];
    for ($index = 0; $index < $total; $index++) {
        $daysAgo = $maxDays - ($index % $maxDays);
        $rows[] = [
            'user_id' => (int)$people[$index]['user_id'],
            'email' => null,
            'submitted_at' => demoCrmDate($ctx, -$daysAgo, 9 + ($index % 8), ($index * 7) % 60),
        ];
    }
    return $rows;
}

/**
 * Build public e-mail-only responses with deterministic synthetic addresses.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmEmailRespondents(array $ctx): array
{
    $emails = [
        'guest.parent@example.com',
        'community.friend@example.com',
        'alumni.2020@example.com',
        'local.business@example.com',
        'neighbour@example.com',
        'prospective.parent@example.com',
    ];
    $rows = [];
    foreach ($emails as $index => $email) {
        $rows[] = [
            'user_id' => null,
            'email' => $email,
            'submitted_at' => demoCrmDate($ctx, -(9 - $index), 10 + ($index % 6), ($index * 9) % 60),
        ];
    }
    return $rows;
}

/**
 * Build public survey respondents: e-mail-only guests plus a few demo users.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<int, array<string, mixed>>
 */
function demoCrmPublicRespondents(array $ctx): array
{
    $rows = demoCrmEmailRespondents($ctx);
    $demo = [
        ['parents', 0, 6, 11],
        ['parents', 1, 5, 12],
        ['students', 0, 4, 13],
        ['students', 1, 3, 14],
    ];
    foreach ($demo as $entry) {
        $people = $ctx[$entry[0]];
        if (!isset($people[$entry[1]])) {
            continue;
        }
        $rows[] = [
            'user_id' => (int)$people[$entry[1]]['user_id'],
            'email' => null,
            'submitted_at' => demoCrmDate($ctx, -$entry[2], $entry[3], 20),
        ];
    }
    return $rows;
}

/**
 * Build a stable respondent key used to seed answer generation.
 *
 * @param array<string, mixed> $respondent Respondent spec.
 * @return string
 */
function demoCrmRespondentKey(array $respondent): string
{
    if ($respondent['user_id'] !== null) {
        return 'u' . $respondent['user_id'];
    }
    return 'e' . $respondent['email'];
}

/**
 * Pick a deterministic string value from a list.
 *
 * @param array<int, mixed> $values Candidate values.
 * @param int $seed Seed value.
 * @return string
 */
function demoCrmPickString(array $values, int $seed): string
{
    if ($values === []) {
        return '';
    }
    return demoCrmStringValue($values[demoCrmRand($seed, 0, count($values) - 1)], '');
}

/**
 * Pick a deterministic option for a radio or select field.
 *
 * @param array<string, mixed> $spec Field spec.
 * @param int $seed Seed value.
 * @return string
 */
function demoCrmPickOption(array $spec, int $seed): string
{
    $options = $spec['options'];
    $picks = $spec['picks'];
    if ($options === [] || $picks === []) {
        return '';
    }
    $index = (int)$picks[demoCrmRand($seed, 0, count($picks) - 1)];
    return demoCrmStringValue($options[$index % count($options)], '');
}

/**
 * Pick one to three deterministic checkbox values.
 *
 * @param array<int, string> $options Available options.
 * @param int $seed Seed value.
 * @return array<int, string>
 */
function demoCrmPickCheckbox(array $options, int $seed): array
{
    $total = count($options);
    if ($total === 0) {
        return [];
    }
    $wanted = demoCrmRand($seed, 1, min(3, $total));
    $chosen = [];
    for ($i = 0; $i < $wanted; $i++) {
        $value = demoCrmStringValue($options[demoCrmRand($seed + ($i * 17), 0, $total - 1)], '');
        if ($value === '' || in_array($value, $chosen, true)) {
            continue;
        }
        $chosen[] = $value;
    }
    if ($chosen === []) {
        $chosen[] = demoCrmStringValue($options[0], '');
    }
    return $chosen;
}

/**
 * Pick a deterministic free-text answer, sometimes leaving optional fields blank.
 *
 * @param array<string, mixed> $spec Field spec.
 * @param int $seed Seed value.
 * @return string
 */
function demoCrmPickText(array $spec, int $seed): string
{
    if ($spec['required'] === false && demoCrmRand($seed, 0, 3) === 0) {
        return '';
    }
    return demoCrmPickString($spec['samples'], $seed);
}

/**
 * Generate the answer value for one survey field.
 *
 * @param array<string, mixed> $spec Field spec.
 * @param int $seed Seed value.
 * @return mixed String for scalar fields, list for checkbox fields.
 */
function demoCrmAnswerForField(array $spec, int $seed): mixed
{
    $type = $spec['type'];
    if ($type === 'rating') {
        return demoCrmPickString($spec['scale'], $seed);
    }
    if ($type === 'radio' || $type === 'select') {
        return demoCrmPickOption($spec, $seed);
    }
    if ($type === 'checkbox') {
        return demoCrmPickCheckbox($spec['options'], $seed);
    }
    if ($type === 'textarea' || $type === 'text') {
        return demoCrmPickText($spec, $seed);
    }
    return '';
}

/**
 * Build the answers JSON map and the flat response_data values for one response.
 *
 * @param array<int, array<string, mixed>> $fields Field rows with id and spec.
 * @param array<string, mixed> $respondent Respondent spec.
 * @param string $surveyTitle Survey title used as a seed salt.
 * @return array{answers: array<int, mixed>, values: array<int, string>}
 */
function demoCrmBuildSurveyAnswers(array $fields, array $respondent, string $surveyTitle): array
{
    $key = demoCrmRespondentKey($respondent);
    $answers = [];
    $values = [];
    foreach ($fields as $field) {
        $salt = $surveyTitle . '|' . $field['spec']['name'] . '|' . $key;
        $value = demoCrmAnswerForField($field['spec'], (int)crc32($salt));
        $answers[$field['id']] = $value;
        if (is_array($value)) {
            $values[$field['id']] = demoCrmJsonEncode($value, '[]');
        } elseif ($value !== '') {
            $values[$field['id']] = $value;
        }
    }
    return ['answers' => $answers, 'values' => $values];
}

/**
 * Find or insert a survey category by name.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $spec Survey spec with category metadata.
 * @return array{id: int, inserted: int}
 */
function demoCrmEnsureSurveyCategory(PDO $pdo, array $ctx, array $spec): array
{
    $stmt = $pdo->prepare('SELECT id FROM survey_categories WHERE name = ? ORDER BY id ASC LIMIT 1');
    $stmt->execute([$spec['category']]);
    $id = $stmt->fetchColumn();
    if ($id !== false) {
        return ['id' => (int)$id, 'inserted' => 0];
    }
    $stmt = $pdo->prepare('INSERT INTO survey_categories (name, description, created_at) VALUES (?, ?, ?)');
    $stmt->execute([
        $spec['category'],
        $spec['category_description'],
        demoCrmDate($ctx, -20, 10, 0),
    ]);
    $categoryId = (int)$pdo->lastInsertId();
    demoCrmTrackRecord($pdo, 'survey_categories', $categoryId);
    return ['id' => $categoryId, 'inserted' => 1];
}

/**
 * Find or insert a survey by title.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @param array<string, mixed> $spec Survey spec.
 * @param int $creatorId Survey owner user id.
 * @param int $categoryId Survey category id.
 * @return array{id: int, inserted: int}
 */
function demoCrmEnsureSurvey(PDO $pdo, array $ctx, array $spec, int $creatorId, int $categoryId): array
{
    $stmt = $pdo->prepare('SELECT id FROM surveys WHERE title = ? ORDER BY id ASC LIMIT 1');
    $stmt->execute([$spec['title']]);
    $id = $stmt->fetchColumn();
    if ($id !== false) {
        return ['id' => (int)$id, 'inserted' => 0];
    }
    $stmt = $pdo->prepare('INSERT INTO surveys (title, description, category_id, status, created_by, starts_at, ends_at, is_anonymous, is_active, is_public, created_at) VALUES (?, ?, ?, 2, ?, ?, ?, ?, 1, ?, ?)');
    $stmt->execute([
        $spec['title'],
        $spec['description'],
        $categoryId,
        $creatorId,
        demoCrmDate($ctx, $spec['starts'], 0, 0),
        demoCrmDate($ctx, $spec['ends'], 23, 59),
        $spec['is_anonymous'] ? 1 : 0,
        $spec['is_public'] ? 1 : 0,
        demoCrmDate($ctx, $spec['created'], 10, 0),
    ]);
    $surveyId = (int)$pdo->lastInsertId();
    demoCrmTrackRecord($pdo, 'surveys', $surveyId);
    return ['id' => $surveyId, 'inserted' => 1];
}

/**
 * Ensure a survey role row exists.
 *
 * @param PDO $pdo Database connection.
 * @param int $surveyId Survey id.
 * @param int $roleId Role id.
 * @return int 1 when inserted, 0 when it already existed.
 */
function demoCrmEnsureSurveyRole(PDO $pdo, int $surveyId, int $roleId): int
{
    $stmt = $pdo->prepare('SELECT id FROM survey_roles WHERE survey_id = ? AND role_id = ? LIMIT 1');
    $stmt->execute([$surveyId, $roleId]);
    if ($stmt->fetchColumn() !== false) {
        return 0;
    }
    $stmt = $pdo->prepare('INSERT INTO survey_roles (survey_id, role_id) VALUES (?, ?)');
    $stmt->execute([$surveyId, $roleId]);
    demoCrmTrackRecord($pdo, 'survey_roles', (int)$pdo->lastInsertId());
    return 1;
}

/**
 * Find or insert a survey field by survey id and field name.
 *
 * @param PDO $pdo Database connection.
 * @param int $surveyId Survey id.
 * @param array<string, mixed> $spec Field spec.
 * @return array{id: int, inserted: int}
 */
function demoCrmEnsureSurveyField(PDO $pdo, int $surveyId, array $spec): array
{
    $stmt = $pdo->prepare('SELECT id FROM survey_fields WHERE survey_id = ? AND field_name = ? LIMIT 1');
    $stmt->execute([$surveyId, $spec['name']]);
    $id = $stmt->fetchColumn();
    if ($id !== false) {
        return ['id' => (int)$id, 'inserted' => 0];
    }
    $options = $spec['options'];
    $encoded = $options === [] ? '[]' : demoCrmJsonEncode($options, '[]');
    $stmt = $pdo->prepare('INSERT INTO survey_fields (survey_id, field_type, field_label, field_name, field_options, is_required, display_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $surveyId,
        $spec['type'],
        $spec['label'],
        $spec['name'],
        $encoded,
        $spec['required'] ? 1 : 0,
        (int)$spec['order'],
    ]);
    $fieldId = (int)$pdo->lastInsertId();
    demoCrmTrackRecord($pdo, 'survey_fields', $fieldId);
    return ['id' => $fieldId, 'inserted' => 1];
}

/**
 * Find an existing survey response id for a respondent.
 *
 * @param PDO $pdo Database connection.
 * @param int $surveyId Survey id.
 * @param array<string, mixed> $respondent Respondent spec.
 * @return int Existing response id or 0.
 */
function demoCrmFindSurveyResponseId(PDO $pdo, int $surveyId, array $respondent): int
{
    if ($respondent['user_id'] !== null) {
        $stmt = $pdo->prepare('SELECT id FROM survey_responses WHERE survey_id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$surveyId, (int)$respondent['user_id']]);
    } else {
        $stmt = $pdo->prepare('SELECT id FROM survey_responses WHERE survey_id = ? AND email = ? LIMIT 1');
        $stmt->execute([$surveyId, $respondent['email']]);
    }
    $id = $stmt->fetchColumn();
    return $id === false ? 0 : (int)$id;
}

/**
 * Ensure one response_data row exists for a response and field.
 *
 * @param PDO $pdo Database connection.
 * @param int $responseId Survey response id.
 * @param int $surveyId Survey id.
 * @param int $fieldId Survey field id.
 * @param string $value Field value.
 * @return int 1 when inserted, 0 when it already existed.
 */
function demoCrmEnsureResponseData(PDO $pdo, int $responseId, int $surveyId, int $fieldId, string $value): int
{
    $stmt = $pdo->prepare('SELECT id FROM response_data WHERE response_id = ? AND field_id = ? LIMIT 1');
    $stmt->execute([$responseId, $fieldId]);
    if ($stmt->fetchColumn() !== false) {
        return 0;
    }
    $stmt = $pdo->prepare('INSERT INTO response_data (response_id, survey_id, field_id, field_value) VALUES (?, ?, ?, ?)');
    $stmt->execute([$responseId, $surveyId, $fieldId, $value]);
    demoCrmTrackRecord($pdo, 'response_data', (int)$pdo->lastInsertId());
    return 1;
}

/**
 * Insert one survey response and its response_data rows when missing.
 *
 * @param PDO $pdo Database connection.
 * @param int $surveyId Survey id.
 * @param string $surveyTitle Survey title used as a seed salt.
 * @param array<int, array<string, mixed>> $fields Field rows with id and spec.
 * @param array<string, mixed> $respondent Respondent spec.
 * @return array{id: int, inserted: int, response_data: int}
 */
function demoCrmEnsureSurveyResponse(PDO $pdo, int $surveyId, string $surveyTitle, array $fields, array $respondent): array
{
    $existing = demoCrmFindSurveyResponseId($pdo, $surveyId, $respondent);
    if ($existing > 0) {
        return ['id' => $existing, 'inserted' => 0, 'response_data' => 0];
    }
    $built = demoCrmBuildSurveyAnswers($fields, $respondent, $surveyTitle);
    $stmt = $pdo->prepare('INSERT INTO survey_responses (survey_id, user_id, email, submitted_at, answers) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([
        $surveyId,
        $respondent['user_id'],
        $respondent['email'],
        $respondent['submitted_at'],
        demoCrmJsonEncode($built['answers'], '{}'),
    ]);
    $responseId = (int)$pdo->lastInsertId();
    demoCrmTrackRecord($pdo, 'survey_responses', $responseId);
    $dataRows = 0;
    foreach ($built['values'] as $fieldId => $value) {
        $dataRows += demoCrmEnsureResponseData($pdo, $responseId, $surveyId, $fieldId, $value);
    }
    return ['id' => $responseId, 'inserted' => 1, 'response_data' => $dataRows];
}

/**
 * Seed demo surveys with fields, target roles, responses and response data.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedSurveys(PDO $pdo, array $ctx): array
{
    $creatorId = (int)$ctx['creator_id'];
    if ($creatorId <= 0) {
        return ['inserted' => [], 'updated' => [], 'notes' => ['surveys: skipped because no user id is available to own them.']];
    }
    $counts = [
        'surveys' => 0,
        'survey_categories' => 0,
        'survey_fields' => 0,
        'survey_roles' => 0,
        'survey_responses' => 0,
        'response_data' => 0,
    ];
    foreach (demoCrmSurveySpecs($ctx) as $spec) {
        $category = demoCrmEnsureSurveyCategory($pdo, $ctx, $spec);
        $counts['survey_categories'] += $category['inserted'];
        $survey = demoCrmEnsureSurvey($pdo, $ctx, $spec, $creatorId, $category['id']);
        $counts['surveys'] += $survey['inserted'];
        $surveyId = $survey['id'];
        foreach ($spec['roles'] as $roleId) {
            $counts['survey_roles'] += demoCrmEnsureSurveyRole($pdo, $surveyId, $roleId);
        }
        $fields = [];
        foreach ($spec['fields'] as $fieldSpec) {
            $field = demoCrmEnsureSurveyField($pdo, $surveyId, $fieldSpec);
            $counts['survey_fields'] += $field['inserted'];
            $fields[] = ['id' => $field['id'], 'spec' => $fieldSpec];
        }
        foreach ($spec['respondents'] as $respondent) {
            $response = demoCrmEnsureSurveyResponse($pdo, $surveyId, $spec['title'], $fields, $respondent);
            $counts['survey_responses'] += $response['inserted'];
            $counts['response_data'] += $response['response_data'];
        }
    }
    return ['inserted' => $counts, 'updated' => [], 'notes' => []];
}

/**
 * Resolve the actor shown in a demo log row.
 *
 * @param array<string, mixed> $ctx Normalised context.
 * @param string $kind Actor kind: admin, teacher, parent or student.
 * @param int $index Preferred position inside the role list.
 * @return array{id: int, username: string, role: string}
 */
function demoCrmActorInfo(array $ctx, string $kind, int $index): array
{
    $fallback = [
        'id' => (int)$ctx['creator_id'],
        'username' => $ctx['admin_name'],
        'role' => 'admin',
    ];
    if ($kind === 'admin') {
        return $fallback;
    }
    $lists = ['teacher' => $ctx['teachers'], 'parent' => $ctx['parents'], 'student' => $ctx['students']];
    $people = isset($lists[$kind]) ? $lists[$kind] : [];
    if ($people === []) {
        return $fallback;
    }
    $person = $people[$index % count($people)];
    $username = $person['username'] !== '' ? $person['username'] : $person['name'];
    return [
        'id' => (int)$person['user_id'],
        'username' => $username,
        'role' => $kind,
    ];
}

/**
 * Build the audit log specs seeded by this engine.
 *
 * @return array<int, array<string, mixed>>
 */
function demoCrmAuditSpecs(): array
{
    return [
        ['actor' => 'admin', 'index' => 0, 'action' => 'login', 'details' => 'Administrator signed in successfully.', 'days_ago' => 30, 'hour' => 8, 'minute' => 15, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'update_user', 'details' => 'Updated contact details for a parent account.', 'days_ago' => 29, 'hour' => 9, 'minute' => 30, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'create_user', 'details' => 'Created 12 teacher accounts for the new academic year.', 'days_ago' => 28, 'hour' => 10, 'minute' => 5, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'create_announcement', 'details' => 'Published announcement: Welcome to the new academic year.', 'days_ago' => 27, 'hour' => 11, 'minute' => 20, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'update_announcement', 'details' => 'Updated the parent-teacher meeting announcement.', 'days_ago' => 25, 'hour' => 14, 'minute' => 10, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'settings_update', 'details' => 'Updated school profile and contact settings.', 'days_ago' => 24, 'hour' => 9, 'minute' => 45, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'create_user', 'details' => 'Created 34 parent accounts and linked them to students.', 'days_ago' => 22, 'hour' => 10, 'minute' => 15, 'ip' => '192.168.1.10'],
        ['actor' => 'teacher', 'index' => 0, 'action' => 'login', 'details' => 'Teacher signed in for the morning session.', 'days_ago' => 20, 'hour' => 7, 'minute' => 55, 'ip' => '10.0.0.15'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'export_data', 'details' => 'Exported the student attendance report as CSV.', 'days_ago' => 18, 'hour' => 15, 'minute' => 30, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'update_user', 'details' => 'Updated teacher subject allocations.', 'days_ago' => 16, 'hour' => 11, 'minute' => 5, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'create_announcement', 'details' => 'Published announcement: Term 1 examination timetable.', 'days_ago' => 14, 'hour' => 8, 'minute' => 40, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'permission_change', 'details' => 'Granted the academic coordinator access to exam results.', 'days_ago' => 12, 'hour' => 13, 'minute' => 20, 'ip' => '192.168.1.10'],
        ['actor' => 'teacher', 'index' => 1, 'action' => 'login_failed', 'details' => 'Failed sign-in attempt with an incorrect password.', 'days_ago' => 11, 'hour' => 21, 'minute' => 10, 'ip' => '203.0.113.24'],
        ['actor' => 'parent', 'index' => 0, 'action' => 'login', 'details' => 'Parent signed in to the parent portal.', 'days_ago' => 9, 'hour' => 18, 'minute' => 25, 'ip' => '203.0.113.24'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'reset_password', 'details' => 'Reset the portal password for a parent account.', 'days_ago' => 8, 'hour' => 10, 'minute' => 50, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'db_backup', 'details' => 'Automatic database backup completed successfully.', 'days_ago' => 6, 'hour' => 2, 'minute' => 0, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'update_announcement', 'details' => 'Updated the annual sports day announcement.', 'days_ago' => 5, 'hour' => 16, 'minute' => 15, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'export_data', 'details' => 'Exported term 1 examination results as CSV.', 'days_ago' => 4, 'hour' => 14, 'minute' => 40, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'logout', 'details' => 'Administrator signed out.', 'days_ago' => 2, 'hour' => 17, 'minute' => 35, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'login', 'details' => 'Administrator signed in successfully.', 'days_ago' => 1, 'hour' => 8, 'minute' => 5, 'ip' => '192.168.1.10'],
    ];
}

/**
 * Seed sample audit log rows for the admin audit page.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedAuditLogs(PDO $pdo, array $ctx): array
{
    if ((int)$ctx['creator_id'] <= 0) {
        return ['inserted' => [], 'updated' => [], 'notes' => ['audit_logs: skipped because no user id is available.']];
    }
    $insert = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?)');
    $check = $pdo->prepare('SELECT id FROM audit_logs WHERE user_id = ? AND action = ? AND details = ? AND created_at = ? LIMIT 1');
    $inserted = 0;
    foreach (demoCrmAuditSpecs() as $spec) {
        $actor = demoCrmActorInfo($ctx, $spec['actor'], $spec['index']);
        $createdAt = demoCrmDate($ctx, -$spec['days_ago'], $spec['hour'], $spec['minute']);
        $check->execute([$actor['id'], $spec['action'], $spec['details'], $createdAt]);
        if ($check->fetchColumn() !== false) {
            continue;
        }
        $insert->execute([$actor['id'], $spec['action'], $spec['details'], $spec['ip'], $createdAt]);
        demoCrmTrackRecord($pdo, 'audit_logs', (int)$pdo->lastInsertId());
        $inserted++;
    }
    return ['inserted' => ['audit_logs' => $inserted], 'updated' => [], 'notes' => []];
}

/**
 * Build the system log specs seeded by this engine.
 *
 * @return array<int, array<string, mixed>>
 */
function demoCrmSystemLogSpecs(): array
{
    return [
        ['actor' => 'admin', 'index' => 0, 'action' => 'User Login', 'description' => 'Administrator signed in from the admin panel.', 'days_ago' => 30, 'hour' => 8, 'minute' => 15, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'Teacher Accounts Created', 'description' => '12 new teacher accounts were added for the new academic year.', 'days_ago' => 28, 'hour' => 10, 'minute' => 6, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'Student Records Created', 'description' => '60 student records were created and enrolled in their classes.', 'days_ago' => 27, 'hour' => 10, 'minute' => 35, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'Parent Accounts Linked', 'description' => '34 parent accounts were linked to their children.', 'days_ago' => 26, 'hour' => 11, 'minute' => 10, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'Announcement Published', 'description' => 'Published 10 school announcements for staff, parents and students.', 'days_ago' => 24, 'hour' => 9, 'minute' => 20, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'Exam Results Published', 'description' => 'Term 1 examination results were published for all classes.', 'days_ago' => 21, 'hour' => 16, 'minute' => 45, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'Fee Structure Updated', 'description' => 'Term 2 fee structure was reviewed and published.', 'days_ago' => 19, 'hour' => 12, 'minute' => 10, 'ip' => '192.168.1.10'],
        ['actor' => 'teacher', 'index' => 0, 'action' => 'Attendance Record Updated', 'description' => 'Attendance was recorded for the morning register.', 'days_ago' => 17, 'hour' => 8, 'minute' => 50, 'ip' => '10.0.0.15'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'Backup Completed', 'description' => 'Nightly database backup completed successfully.', 'days_ago' => 14, 'hour' => 2, 'minute' => 0, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'Survey Published', 'description' => 'Published the Parent Satisfaction Survey.', 'days_ago' => 12, 'hour' => 10, 'minute' => 30, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'Survey Published', 'description' => 'Published the Student Experience Survey.', 'days_ago' => 11, 'hour' => 10, 'minute' => 35, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'Email Template Updated', 'description' => 'Updated the Demo Fee Reminder email template.', 'days_ago' => 9, 'hour' => 13, 'minute' => 15, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'Support Ticket Resolved', 'description' => 'Resolved a parent support ticket about a missing fee receipt.', 'days_ago' => 7, 'hour' => 15, 'minute' => 20, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'System Settings Updated', 'description' => 'Updated the school contact details and portal notice.', 'days_ago' => 4, 'hour' => 11, 'minute' => 45, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'User Login', 'description' => 'Administrator signed in from the admin panel.', 'days_ago' => 1, 'hour' => 8, 'minute' => 5, 'ip' => '192.168.1.10'],
    ];
}

/**
 * Seed sample system log rows for the admin system log page.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedSystemLogs(PDO $pdo, array $ctx): array
{
    if ((int)$ctx['creator_id'] <= 0) {
        return ['inserted' => [], 'updated' => [], 'notes' => ['system_logs: skipped because no user id is available.']];
    }
    $insert = $pdo->prepare('INSERT INTO system_logs (user_id, action, description, ip_address, created_at) VALUES (?, ?, ?, ?, ?)');
    $check = $pdo->prepare('SELECT id FROM system_logs WHERE user_id = ? AND action = ? AND description = ? AND created_at = ? LIMIT 1');
    $inserted = 0;
    foreach (demoCrmSystemLogSpecs() as $spec) {
        $actor = demoCrmActorInfo($ctx, $spec['actor'], $spec['index']);
        $createdAt = demoCrmDate($ctx, -$spec['days_ago'], $spec['hour'], $spec['minute']);
        $check->execute([$actor['id'], $spec['action'], $spec['description'], $createdAt]);
        if ($check->fetchColumn() !== false) {
            continue;
        }
        $insert->execute([$actor['id'], $spec['action'], $spec['description'], $spec['ip'], $createdAt]);
        demoCrmTrackRecord($pdo, 'system_logs', (int)$pdo->lastInsertId());
        $inserted++;
    }
    return ['inserted' => ['system_logs' => $inserted], 'updated' => [], 'notes' => []];
}

/**
 * Build the activity log specs seeded by this engine.
 *
 * @return array<int, array<string, mixed>>
 */
function demoCrmActivitySpecs(): array
{
    return [
        ['actor' => 'admin', 'index' => 0, 'action' => 'login', 'page' => 'admin/dashboard.php', 'days_ago' => 30, 'hour' => 8, 'minute' => 15, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'page_view', 'page' => 'admin/users.php', 'days_ago' => 30, 'hour' => 8, 'minute' => 16, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'form_submission', 'page' => 'admin/add_users.php', 'element' => 'add_user_form', 'element_id' => 'user_form', 'text' => 'Created teacher accounts', 'value' => '12', 'days_ago' => 28, 'hour' => 10, 'minute' => 4, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'page_view', 'page' => 'admin/announcements.php', 'days_ago' => 27, 'hour' => 11, 'minute' => 18, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'button_click', 'page' => 'admin/announcements.php', 'element' => 'publish_announcement', 'element_id' => 'announcement', 'text' => 'Published announcement', 'days_ago' => 27, 'hour' => 11, 'minute' => 19, 'ip' => '192.168.1.10'],
        ['actor' => 'teacher', 'index' => 0, 'action' => 'login', 'page' => 'user/dashboard.php', 'days_ago' => 25, 'hour' => 7, 'minute' => 50, 'ip' => '10.0.0.15'],
        ['actor' => 'teacher', 'index' => 0, 'action' => 'page_view', 'page' => 'user/teaching.php', 'days_ago' => 25, 'hour' => 7, 'minute' => 52, 'ip' => '10.0.0.15'],
        ['actor' => 'teacher', 'index' => 0, 'action' => 'form_submission', 'page' => 'user/teaching.php', 'element' => 'marks_form', 'text' => 'Submitted marks', 'value' => '38', 'days_ago' => 24, 'hour' => 14, 'minute' => 20, 'ip' => '10.0.0.15'],
        ['actor' => 'parent', 'index' => 0, 'action' => 'login', 'page' => 'user/dashboard.php', 'days_ago' => 23, 'hour' => 18, 'minute' => 10, 'ip' => '203.0.113.24'],
        ['actor' => 'parent', 'index' => 0, 'action' => 'page_view', 'page' => 'user/fees.php', 'days_ago' => 23, 'hour' => 18, 'minute' => 12, 'ip' => '203.0.113.24'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'search', 'page' => 'admin/students.php', 'element' => 'student_search', 'value' => 'Grade 9', 'days_ago' => 20, 'hour' => 9, 'minute' => 35, 'ip' => '192.168.1.10'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'export', 'page' => 'admin/export.php', 'element' => 'export_csv', 'text' => 'Exported attendance report', 'value' => 'attendance_term1.csv', 'days_ago' => 18, 'hour' => 15, 'minute' => 28, 'ip' => '192.168.1.10'],
        ['actor' => 'teacher', 'index' => 1, 'action' => 'login', 'page' => 'user/dashboard.php', 'days_ago' => 16, 'hour' => 7, 'minute' => 45, 'ip' => '10.0.0.15'],
        ['actor' => 'teacher', 'index' => 1, 'action' => 'form_submission', 'page' => 'user/attendance.php', 'element' => 'attendance_form', 'text' => 'Marked attendance', 'value' => '42', 'days_ago' => 16, 'hour' => 8, 'minute' => 10, 'ip' => '10.0.0.15'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'page_view', 'page' => 'admin/survey_statistics.php', 'days_ago' => 14, 'hour' => 10, 'minute' => 15, 'ip' => '192.168.1.10'],
        ['actor' => 'parent', 'index' => 1, 'action' => 'login', 'page' => 'user/dashboard.php', 'days_ago' => 12, 'hour' => 19, 'minute' => 5, 'ip' => '203.0.113.24'],
        ['actor' => 'parent', 'index' => 1, 'action' => 'form_submission', 'page' => 'user/feedback.php', 'element' => 'feedback_form', 'text' => 'Submitted feedback', 'value' => '5', 'days_ago' => 12, 'hour' => 19, 'minute' => 12, 'ip' => '203.0.113.24'],
        ['actor' => 'student', 'index' => 0, 'action' => 'login', 'page' => 'user/dashboard.php', 'days_ago' => 10, 'hour' => 8, 'minute' => 20, 'ip' => '198.51.100.7'],
        ['actor' => 'student', 'index' => 0, 'action' => 'page_view', 'page' => 'user/results.php', 'days_ago' => 10, 'hour' => 8, 'minute' => 22, 'ip' => '198.51.100.7'],
        ['actor' => 'admin', 'index' => 0, 'action' => 'logout', 'page' => 'admin/dashboard.php', 'days_ago' => 2, 'hour' => 17, 'minute' => 35, 'ip' => '192.168.1.10'],
    ];
}

/**
 * Seed sample activity log rows for the admin activity views.
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedActivityLogs(PDO $pdo, array $ctx): array
{
    if ((int)$ctx['creator_id'] <= 0) {
        return ['inserted' => [], 'updated' => [], 'notes' => ['activity_logs: skipped because no user id is available.']];
    }
    $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';
    $insert = $pdo->prepare('INSERT INTO activity_logs (user_id, username, role, action, element, element_id, element_class, text, value, href, page, ip_address, user_agent, timestamp, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $check = $pdo->prepare('SELECT id FROM activity_logs WHERE user_id = ? AND action = ? AND page = ? AND timestamp = ? LIMIT 1');
    $inserted = 0;
    foreach (demoCrmActivitySpecs() as $spec) {
        $actor = demoCrmActorInfo($ctx, $spec['actor'], $spec['index']);
        $timestamp = demoCrmDate($ctx, -$spec['days_ago'], $spec['hour'], $spec['minute']);
        $userId = (string)$actor['id'];
        $username = demoCrmAsciiText($actor['username']);
        $check->execute([$userId, $spec['action'], $spec['page'], $timestamp]);
        if ($check->fetchColumn() !== false) {
            continue;
        }
        $insert->execute([
            $userId,
            $username,
            $actor['role'],
            $spec['action'],
            demoCrmRowValue($spec, 'element', null),
            demoCrmRowValue($spec, 'element_id', null),
            null,
            demoCrmRowValue($spec, 'text', null),
            demoCrmRowValue($spec, 'value', null),
            null,
            $spec['page'],
            $spec['ip'],
            $userAgent,
            $timestamp,
            $timestamp,
        ]);
        demoCrmTrackRecord($pdo, 'activity_logs', (int)$pdo->lastInsertId());
        $inserted++;
    }
    return ['inserted' => ['activity_logs' => $inserted], 'updated' => [], 'notes' => []];
}

/**
 * Seed all sample log tables (audit, system and activity logs).
 *
 * @param PDO $pdo Database connection.
 * @param array<string, mixed> $ctx Normalised context.
 * @return array<string, mixed>
 */
function demoCrmSeedLogs(PDO $pdo, array $ctx): array
{
    $result = ['inserted' => [], 'updated' => [], 'notes' => []];
    $result = demoCrmMergeResult($result, demoCrmSeedAuditLogs($pdo, $ctx));
    $result = demoCrmMergeResult($result, demoCrmSeedSystemLogs($pdo, $ctx));
    $result = demoCrmMergeResult($result, demoCrmSeedActivityLogs($pdo, $ctx));
    return $result;
}
