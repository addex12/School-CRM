<?php
/**
 * Shared helpers for School CRM academic, portal and CRM modules.
 * Keeps new modules consistent without duplicating queries or escaping code.
 */

if (!function_exists('schoolEsc')) {
    function schoolEsc($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('schoolRoleId')) {
    function schoolRoleId(): int {
        return isset($_SESSION['role_id']) ? (int)$_SESSION['role_id'] : 0;
    }
}

if (!function_exists('schoolIsAdmin')) {
    function schoolIsAdmin(): bool {
        return schoolRoleId() === 1;
    }
}

if (!function_exists('schoolLogAction')) {
    function schoolLogAction($pdo, string $action, string $description = ''): void {
        try {
            $stmt = $pdo->prepare("INSERT INTO system_logs (user_id, action, description, ip_address, created_at) VALUES (?, ?, ?, ?, NOW())");
            $stmt->execute([
                $_SESSION['user_id'] ?? null,
                $action,
                $description,
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
        } catch (Exception $e) {
            // Logging must never break the user action.
        }
    }
}

if (!function_exists('schoolNotify')) {
    function schoolNotify($pdo, int $userId, string $message, ?string $title = null, ?string $link = null, string $type = 'info'): void {
        try {
            $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, link, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$userId, $title, $message, $type, $link]);
        } catch (Exception $e) {
            // Notifications are optional.
        }
    }
}

if (!function_exists('schoolCurrentAcademicYear')) {
    function schoolCurrentAcademicYear($pdo): string {
        try {
            $current = $pdo->query("SELECT name FROM academic_years WHERE is_current = 1 ORDER BY id DESC LIMIT 1")->fetchColumn();
            if ($current) return (string)$current;
        } catch (Exception $e) {}
        $month = (int)date('n');
        $year = (int)date('Y');
        if ($month < 9) $year--;
        return $year . '/' . ($year + 1);
    }
}

if (!function_exists('schoolClasses')) {
    function schoolClasses($pdo): array {
        try {
            return $pdo->query("SELECT id, class_name FROM classes ORDER BY class_name")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) { return []; }
    }
}

if (!function_exists('schoolSections')) {
    function schoolSections($pdo, $classId = null): array {
        try {
            if ($classId) {
                $stmt = $pdo->prepare("SELECT id, class_id, section_name FROM sections WHERE class_id = ? ORDER BY section_name");
                $stmt->execute([(int)$classId]);
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            return $pdo->query("SELECT id, class_id, section_name FROM sections ORDER BY class_id, section_name")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) { return []; }
    }
}

if (!function_exists('schoolSubjects')) {
    function schoolSubjects($pdo): array {
        try {
            return $pdo->query("SELECT id, subject_name, subject_code FROM subjects ORDER BY subject_name")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) { return []; }
    }
}

if (!function_exists('schoolTeachers')) {
    function schoolTeachers($pdo): array {
        try {
            return $pdo->query("SELECT t.id, t.user_id, u.username, u.email, t.qualification, t.subject_specialization
                FROM teachers t JOIN users u ON u.id = t.user_id ORDER BY u.username")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) { return []; }
    }
}

if (!function_exists('schoolStudents')) {
    function schoolStudents($pdo, $classId = null, $sectionId = null, string $search = ''): array {
        $sql = "SELECT s.id AS student_id, s.user_id, s.class_id, s.section_id, s.enrollment_no, s.status,
                       s.date_of_birth, s.gender, s.address, u.username, u.email,
                       c.class_name, sec.section_name
                FROM students s
                JOIN users u ON u.id = s.user_id
                LEFT JOIN classes c ON c.id = s.class_id
                LEFT JOIN sections sec ON sec.id = s.section_id
                WHERE 1 = 1";
        $params = [];
        if ($classId) { $sql .= " AND s.class_id = ?"; $params[] = (int)$classId; }
        if ($sectionId) { $sql .= " AND s.section_id = ?"; $params[] = (int)$sectionId; }
        if ($search !== '') {
            $sql .= " AND (u.username LIKE CONCAT('%', ?, '%') OR u.email LIKE CONCAT('%', ?, '%'))";
            $params[] = $search;
            $params[] = $search;
        }
        $sql .= " ORDER BY u.username";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('schoolStudentIdsForUser')) {
    function schoolStudentIdsForUser($pdo, int $userId, int $roleId): array {
        try {
            if ($roleId === 4) {
                $stmt = $pdo->prepare("SELECT id FROM students WHERE user_id = ?");
                $stmt->execute([$userId]);
                return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            }
            if ($roleId === 3) {
                $stmt = $pdo->prepare("SELECT sp.student_id FROM student_parents sp JOIN parents p ON p.id = sp.parent_id WHERE p.user_id = ?");
                $stmt->execute([$userId]);
                return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            }
        } catch (Exception $e) {}
        return [];
    }
}

if (!function_exists('schoolGrade')) {
    function schoolGrade($percentage): string {
        $p = (float)$percentage;
        if ($p >= 90) return 'A';
        if ($p >= 80) return 'B';
        if ($p >= 70) return 'C';
        if ($p >= 60) return 'D';
        return 'F';
    }
}

if (!function_exists('schoolFeeSummary')) {
    function schoolFeeSummary($pdo, int $studentId, string $academicYear = ''): array {
        $total = 0.0;
        $paid = 0.0;
        try {
            $stmt = $pdo->prepare("SELECT class_id FROM students WHERE id = ?");
            $stmt->execute([$studentId]);
            $classId = $stmt->fetchColumn();
            if ($classId) {
                if ($academicYear !== '') {
                    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM fee_structures WHERE class_id = ? AND academic_year = ?");
                    $stmt->execute([$classId, $academicYear]);
                } else {
                    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM fee_structures WHERE class_id = ?");
                    $stmt->execute([$classId]);
                }
                $total = (float)$stmt->fetchColumn();
            }
            if ($academicYear !== '') {
                $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount_paid), 0) FROM fee_payments WHERE student_id = ? AND academic_year = ?");
                $stmt->execute([$studentId, $academicYear]);
            } else {
                $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount_paid), 0) FROM fee_payments WHERE student_id = ?");
                $stmt->execute([$studentId]);
            }
            $paid = (float)$stmt->fetchColumn();
        } catch (Exception $e) {}
        return ['total' => $total, 'paid' => $paid, 'balance' => $total - $paid];
    }
}

if (!function_exists('schoolMoney')) {
    function schoolMoney($amount): string {
        return number_format((float)$amount, 2);
    }
}

if (!function_exists('schoolOptions')) {
    function schoolOptions(array $rows, string $valueKey, string $labelKey, $selected = null, string $placeholder = ''): string {
        $html = $placeholder !== '' ? '<option value="">' . schoolEsc($placeholder) . '</option>' : '';
        foreach ($rows as $row) {
            $value = $row[$valueKey] ?? '';
            $label = $row[$labelKey] ?? $value;
            $isSelected = ($selected !== null && (string)$selected === (string)$value) ? ' selected' : '';
            $html .= '<option value="' . schoolEsc($value) . '"' . $isSelected . '>' . schoolEsc($label) . '</option>';
        }
        return $html;
    }
}

if (!function_exists('schoolAttendanceStatuses')) {
    function schoolAttendanceStatuses(): array {
        return ['present' => 'Present', 'absent' => 'Absent', 'late' => 'Late', 'excused' => 'Excused'];
    }
}

if (!function_exists('schoolPaymentMethods')) {
    function schoolPaymentMethods(): array {
        return ['cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'telebirr' => 'Telebirr', 'cbe_birr' => 'CBE Birr', 'card' => 'Card', 'cheque' => 'Cheque', 'other' => 'Other'];
    }
}

if (!function_exists('schoolFlash')) {
    function schoolFlash($pdo, string $action, string $description, string $successMessage): void {
        $_SESSION['success'] = $successMessage;
        schoolLogAction($pdo, $action, $description);
    }
}

if (!function_exists('schoolStudentProfile')) {
    function schoolStudentProfile($pdo, int $studentId): ?array {
        try {
            $stmt = $pdo->prepare("SELECT s.*, u.username, u.email, c.class_name, sec.section_name
                FROM students s JOIN users u ON u.id = s.user_id
                LEFT JOIN classes c ON c.id = s.class_id
                LEFT JOIN sections sec ON sec.id = s.section_id
                WHERE s.id = ?");
            $stmt->execute([$studentId]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Exception $e) { return null; }
    }
}

if (!function_exists('schoolStudentProfiles')) {
    function schoolStudentProfiles($pdo, array $studentIds): array {
        $out = [];
        foreach ($studentIds as $sid) {
            $profile = schoolStudentProfile($pdo, (int)$sid);
            if ($profile) $out[] = $profile;
        }
        return $out;
    }
}
