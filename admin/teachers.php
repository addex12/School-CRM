<?php
/**
Developer: Adugna Gizaw
Email: gizawadugna@gmail.com
LinkedIn: https://www.linkedin.com/in/eleganceict
Twitter: https://twitter.com/eleganceict1
GitHub: https://github.com/addex12
 */
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$pageTitle = "Teachers";

// Ensure all users with teacher role are in teachers table
$teacherUsers = $pdo->query("SELECT u.id FROM users u LEFT JOIN roles r ON u.role_id = r.id WHERE r.role_name = 'teacher'")->fetchAll(PDO::FETCH_COLUMN);
foreach ($teacherUsers as $user_id) {
    $exists = $pdo->prepare("SELECT id FROM teachers WHERE user_id=?");
    $exists->execute([$user_id]);
    if (!$exists->fetchColumn()) {
        $pdo->prepare("INSERT INTO teachers (user_id, status) VALUES (?, 'active')")->execute([$user_id]);
    }
}

// Sorting logic
$sortable_columns = [
    'user_id' => 'u.id',
    'username' => 'u.username',
    'email' => 'u.email',
    'qualification' => 't.qualification',
    'subject_specialization' => 't.subject_specialization',
    'date_of_birth' => 't.date_of_birth',
    'gender' => 't.gender',
    'address' => 't.address',
    'status' => 't.status',
    'created_at' => 't.created_at'
];
$sort = $_GET['sort'] ?? 'username';
$order = strtolower($_GET['order'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
$sort_sql = $sortable_columns[$sort] ?? 'u.username';

// Fetch all users with teacher role (role_id = 2 or role_name = 'teacher')
$stmt = $pdo->query("
    SELECT 
        u.id AS user_id, u.username, u.email, 
        t.id AS teacher_id, t.qualification, t.subject_specialization, t.date_of_birth, t.gender, t.address, t.status, t.created_at
    FROM users u
    LEFT JOIN teachers t ON t.user_id = u.id
    LEFT JOIN roles r ON u.role_id = r.id
    WHERE r.role_name = 'teacher'
    ORDER BY $sort_sql $order
");
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle CRUD actions for teachers
// Handle delete teacher (delete from both teachers and users table)
if (isset($_GET['delete_teacher']) && is_numeric($_GET['delete_teacher'])) {
    $teacher_id = intval($_GET['delete_teacher']);
    // Get user_id before deleting
    $user_id = $pdo->query("SELECT user_id FROM teachers WHERE id=" . $teacher_id)->fetchColumn();
    if ($user_id) {
        $pdo->prepare("DELETE FROM teachers WHERE id=?")->execute([$teacher_id]);
        $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$user_id]);
    }
    schoolLogAction($pdo, 'Teacher deleted', 'Deleted teacher #' . $teacher_id);
    header("Location: teachers.php?msg=Teacher+deleted");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_teacher'])) {
    $teacher_id = intval($_POST['teacher_id']);
    $qualification = trim($_POST['qualification']);
    $subject_specialization = trim($_POST['subject_specialization']);
    $date_of_birth = trim($_POST['date_of_birth']);
    $gender = trim($_POST['gender']);
    $address = trim($_POST['address']);
    $status = trim($_POST['status']);
    $pdo->prepare("UPDATE teachers SET qualification=?, subject_specialization=?, date_of_birth=?, gender=?, address=?, status=? WHERE id=?")
        ->execute([$qualification, $subject_specialization, $date_of_birth, $gender, $address, $status, $teacher_id]);
    schoolLogAction($pdo, 'Teacher updated', 'Updated teacher #' . $teacher_id);
    header("Location: teachers.php?msg=Teacher+updated");
    exit;
}

// --- Bulk assign selected teachers to qualification/subject/other fields ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_assign_selected_teachers'])) {
    $selected_teachers = $_POST['selected_teachers'] ?? [];
    $qualification = trim($_POST['bulk_qualification'] ?? '');
    $subject_specialization = trim($_POST['bulk_subject_specialization'] ?? '');
    $status = trim($_POST['bulk_status'] ?? '');
    $assigned = 0;
    foreach ($selected_teachers as $teacher_id) {
        $teacher_id = intval($teacher_id);
        if (!$teacher_id) continue;
        $fields = [];
        $params = [];
        if ($qualification !== '') {
            $fields[] = "qualification=?";
            $params[] = $qualification;
        }
        if ($subject_specialization !== '') {
            $fields[] = "subject_specialization=?";
            $params[] = $subject_specialization;
        }
        if ($status !== '') {
            $fields[] = "status=?";
            $params[] = $status;
        }
        if ($fields) {
            $params[] = $teacher_id;
            $pdo->prepare("UPDATE teachers SET " . implode(',', $fields) . " WHERE id=?")->execute($params);
            $assigned++;
        }
    }
    $bulk_success = "$assigned teachers updated.";
}

// Helper
function esc($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function sort_link($col, $label, $current_sort, $current_order) {
    $next_order = ($current_sort === $col && $current_order === 'asc') ? 'desc' : 'asc';
    $arrow = '';
    if ($current_sort === $col) {
        $arrow = $current_order === 'asc' ? ' ▲' : ' ▼';
    }
    $params = $_GET;
    $params['sort'] = $col;
    $params['order'] = $next_order;
    $url = strtok($_SERVER["REQUEST_URI"], '?') . '?' . http_build_query($params);
    return '<a href="' . esc($url) . '" style="color:inherit;text-decoration:none;">' . esc($label) . $arrow . '</a>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= esc($pageTitle) ?> - Admin Panel</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Adugna Gizaw: All custom styles use adugna- prefix for patenting and clarity. Admin_sidebar/footer CSS untouched. */
        body { background: #f5f7fa; }
        .adugna-admin-main { margin-left: 250px; }
        .adugna-dashboard-section {
            background: #fff;
            border-radius: 0.7rem;
            box-shadow: 0 2px 12px 0 rgba(80, 112, 255, 0.08), 0 1.5px 6px 0 rgba(80, 112, 255, 0.03);
            border: 1px solid #e5e7eb;
            padding: 1.1rem 1.1rem;
            margin-bottom: 2rem;
            width: 100%;
            max-width: 1100px;
            animation: adugnaFadeIn 0.7s cubic-bezier(.4,0,.2,1);
        }
        .adugna-teachers-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.2rem;
        }
        .adugna-teachers-header h2 {
            margin: 0;
            font-size: 1.25rem;
            color: #215967;
            font-weight: 700;
        }
        .adugna-btn {
            background: linear-gradient(90deg, #4f46e5 0%, #4338ca 100%);
            color: #fff;
            border: none;
            border-radius: 0.4em;
            padding: 0.13rem 0.7rem;
            font-size: 0.92em;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.18s, box-shadow 0.18s, transform 0.12s;
            display: inline-flex;
            align-items: center;
            gap: 0.2em;
            box-shadow: 0 1px 4px rgba(44,62,80,0.07);
            text-decoration: none;
        }
        .adugna-btn i { font-size: 0.92em; }
        .adugna-btn:hover, .adugna-btn:focus {
            background: linear-gradient(90deg, #4338ca 0%, #4f46e5 100%);
            box-shadow: 0 4px 16px rgba(44,62,80,0.13);
            transform: translateY(-1px) scale(1.03);
        }
        .adugna-btn-success {
            background: #27ae60;
            color: #fff;
        }
        .adugna-btn-danger {
            background: #e74c3c;
            color: #fff;
        }
        .adugna-btn-secondary {
            background: #f3f4f6;
            color: #374151;
            border: 1px solid #e5e7eb;
        }
        .adugna-btn-secondary:hover {
            background: #e5e7eb;
            color: #22223b;
        }
        .adugna-btn-sm { padding: 0.12rem 0.5rem; font-size: 0.85em; }
        .adugna-table-responsive { width: 100%; overflow-x: auto; }
        .adugna-excel-table {
            border-collapse: collapse;
            width: 100%;
            background: #fff;
            font-size: 0.98em;
        }
        .adugna-excel-table th, .adugna-excel-table td {
            border: 1px solid #e5e7eb;
            padding: 8px 10px;
            text-align: left;
        }
        .adugna-excel-table th {
            background: #e2efda;
            color: #215967;
            font-weight: bold;
        }
        .adugna-excel-table tr:nth-child(even) { background: #f9f9f9; }
        .adugna-excel-table tr:hover { background: #f4f8fb; }
        .adugna-bulk-select-bar {
            background: #e2efda;
            border-radius: 6px;
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }
        .adugna-bulk-select-bar label {
            margin: 0 0.5rem 0 0;
            font-weight: 500;
            color: #215967;
        }
        .adugna-bulk-select-bar select, .adugna-bulk-select-bar input {
            min-width: 120px;
        }
        @media (max-width: 900px) {
            .adugna-dashboard-section { padding: 0.7rem; }
            .adugna-teachers-header { flex-direction: column; gap: 1rem; align-items: flex-start; }
        }
        @media (max-width: 600px) {
            .adugna-excel-table th, .adugna-excel-table td { padding: 7px 4px; font-size: 0.93em; }
            .adugna-admin-main { padding: 7px 2px 80px; }
        }
        @media (max-width: 400px) {
            .adugna-dashboard-section { padding: 2px; }
            .adugna-teachers-header h2 { font-size: 1em; }
        }
        @keyframes adugnaFadeIn {
            from { opacity: 0; transform: translateY(20px);}
            to { opacity: 1; transform: none;}
        }
    </style>
</head>
<body>
    <div class="admin-dashboard">
        <?php include 'includes/admin_sidebar.php'; ?>
        <div class="adugna-admin-main">
            <header class="admin-header">
                <h1 style="color:#215967; font-weight:700;">Teachers</h1>
            </header>
            <div class="content">
                <div class="adugna-dashboard-section">
                    <div class="adugna-teachers-header">
                        <h2>Teacher List</h2>
                        <div>
                            <a href="add_users.php?role=teacher" class="adugna-btn adugna-btn-sm adugna-btn-success"><i class="fas fa-plus"></i> Add Teacher</a>
                        </div>
                    </div>
                    <!-- Search bar -->
                    <div style="margin-bottom:1.2rem;display:flex;align-items:center;gap:1rem;">
                        <input type="text" id="teacherSearch" placeholder="Search teachers..." style="flex:1;padding:10px 16px;border:1px solid #e5e7eb;border-radius:6px;font-size:1rem;background:#f9fafb;">
                        <button class="adugna-btn adugna-btn-primary adugna-btn-sm" id="searchBtn"><i class="fas fa-search"></i> Search</button>
                        <button class="adugna-btn adugna-btn-secondary adugna-btn-sm" id="clearSearch">Clear</button>
                    </div>
                    <!-- Bulk selection bar -->
                    <form method="post" id="bulkAssignTeachersForm">
                        <div class="adugna-bulk-select-bar">
                            <label><input type="checkbox" id="select_all_teachers"> Select All</label>
                            <label>Qualification:
                                <input type="text" name="bulk_qualification" placeholder="Qualification">
                            </label>
                            <label>Subject Specialization:
                                <input type="text" name="bulk_subject_specialization" placeholder="Subject Specialization">
                            </label>
                            <label>Status:
                                <select name="bulk_status">
                                    <option value="">-- Status --</option>
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </label>
                            <button type="submit" name="bulk_assign_selected_teachers" class="adugna-btn adugna-btn-sm adugna-btn-success">Update Selected</button>
                        </div>
                        <div class="adugna-table-responsive">
                            <table class="adugna-excel-table" id="teachersTable">
                                <thead>
                                    <tr>
                                        <th></th>
                                        <th><?= sort_link('user_id', 'User ID', $sort, $order) ?></th>
                                        <th><?= sort_link('username', 'Username', $sort, $order) ?></th>
                                        <th><?= sort_link('email', 'Email', $sort, $order) ?></th>
                                        <th><?= sort_link('qualification', 'Qualification', $sort, $order) ?></th>
                                        <th><?= sort_link('subject_specialization', 'Subject Specialization', $sort, $order) ?></th>
                                        <th><?= sort_link('date_of_birth', 'Date of Birth', $sort, $order) ?></th>
                                        <th><?= sort_link('gender', 'Gender', $sort, $order) ?></th>
                                        <th><?= sort_link('address', 'Address', $sort, $order) ?></th>
                                        <th><?= sort_link('status', 'Status', $sort, $order) ?></th>
                                        <th><?= sort_link('created_at', 'Created At', $sort, $order) ?></th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="teachersTbody">
                                    <?php if (!empty($teachers)): ?>
                                        <?php foreach ($teachers as $teacher): ?>
                                            <tr>
                                                <td><input type="checkbox" name="selected_teachers[]" value="<?= esc($teacher['teacher_id']) ?>" class="teacher-checkbox"></td>
                                                <td><?= esc($teacher['user_id']) ?></td>
                                                <td><?= esc($teacher['username']) ?></td>
                                                <td><?= esc($teacher['email']) ?></td>
                                                <td><?= esc($teacher['qualification'] ?? '-') ?></td>
                                                <td><?= esc($teacher['subject_specialization'] ?? '-') ?></td>
                                                <td><?= esc($teacher['date_of_birth'] ?? '-') ?></td>
                                                <td><?= esc($teacher['gender'] ?? '-') ?></td>
                                                <td><?= esc($teacher['address'] ?? '-') ?></td>
                                                <td><?= esc($teacher['status'] ?? '-') ?></td>
                                                <td><?= esc($teacher['created_at'] ?? '-') ?></td>
                                                <td>
                                                    <a href="edit_user.php?id=<?= esc($teacher['user_id']) ?>" class="adugna-btn adugna-btn-sm adugna-btn-secondary">Edit</a>
                                                    <a href="teachers.php?delete_teacher=<?= esc($teacher['teacher_id']) ?>" class="adugna-btn adugna-btn-sm adugna-btn-danger" onclick="return confirm('Delete this teacher and user?')">Delete</a>
                                                </td>
                                            </tr>
                                            <?php if (isset($_GET['edit_teacher']) && $_GET['edit_teacher'] == $teacher['teacher_id']): ?>
                                            <tr>
                                                <td colspan="12">
                                                    <form method="post" style="display:flex;gap:1rem;align-items:center;">
                                                        <input type="hidden" name="teacher_id" value="<?= esc($teacher['teacher_id']) ?>">
                                                        <label>Qualification:
                                                            <input type="text" name="qualification" value="<?= esc($teacher['qualification']) ?>">
                                                        </label>
                                                        <label>Subject Specialization:
                                                            <input type="text" name="subject_specialization" value="<?= esc($teacher['subject_specialization']) ?>">
                                                        </label>
                                                        <label>Date of Birth:
                                                            <input type="date" name="date_of_birth" value="<?= esc($teacher['date_of_birth']) ?>">
                                                        </label>
                                                        <label>Gender:
                                                            <input type="text" name="gender" value="<?= esc($teacher['gender']) ?>">
                                                        </label>
                                                        <label>Address:
                                                            <input type="text" name="address" value="<?= esc($teacher['address']) ?>">
                                                        </label>
                                                        <label>Status:
                                                            <input type="text" name="status" value="<?= esc($teacher['status']) ?>">
                                                        </label>
                                                        <button type="submit" name="edit_teacher" class="adugna-btn adugna-btn-sm adugna-btn-success">Save</button>
                                                        <a href="teachers.php" class="adugna-btn adugna-btn-sm adugna-btn-secondary">Cancel</a>
                                                    </form>
                                                </td>
                                            </tr>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="12">No teachers found.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <script>
            // Adugna Gizaw: Bulk select all checkboxes for teachers
            document.addEventListener('DOMContentLoaded', function() {
                const selectAll = document.getElementById('select_all_teachers');
                const checkboxes = document.querySelectorAll('.teacher-checkbox');
                function toggleAll(checked) { checkboxes.forEach(cb => cb.checked = checked); }
                if (selectAll) selectAll.addEventListener('change', e => toggleAll(e.target.checked));
            });
            // Adugna Gizaw: Real-time search/filter functionality using JSON data
            document.addEventListener('DOMContentLoaded', function() {
                const searchInput = document.getElementById('teacherSearch');
                const searchBtn = document.getElementById('searchBtn');
                const clearBtn = document.getElementById('clearSearch');
                const tbody = document.getElementById('teachersTbody');
                // Prepare teachers data as JSON for client-side filtering
                const teachersData = <?=
                    json_encode(array_map(function($t) {
                        return [
                            'teacher_id' => $t['teacher_id'],
                            'user_id' => $t['user_id'],
                            'username' => $t['username'],
                            'email' => $t['email'],
                            'qualification' => $t['qualification'],
                            'subject_specialization' => $t['subject_specialization'],
                            'date_of_birth' => $t['date_of_birth'],
                            'gender' => $t['gender'],
                            'address' => $t['address'],
                            'status' => $t['status'],
                            'created_at' => $t['created_at']
                        ];
                    }, $teachers));
                ?>;
                function renderRows(filtered) {
                    if (!filtered.length) {
                        tbody.innerHTML = '<tr><td colspan="12">No teachers found.</td></tr>';
                        return;
                    }
                    tbody.innerHTML = filtered.map(function(t) {
                        return `<tr>
                            <td><input type="checkbox" name="selected_teachers[]" value="${t.teacher_id || ''}" class="teacher-checkbox"></td>
                            <td>${t.user_id || ''}</td>
                            <td>${t.username || ''}</td>
                            <td>${t.email || ''}</td>
                            <td>${t.qualification || '-'}</td>
                            <td>${t.subject_specialization || '-'}</td>
                            <td>${t.date_of_birth || '-'}</td>
                            <td>${t.gender || '-'}</td>
                            <td>${t.address || '-'}</td>
                            <td>${t.status || '-'}</td>
                            <td>${t.created_at || '-'}</td>
                            <td>
                                <a href="edit_user.php?id=${t.user_id}" class="adugna-btn adugna-btn-sm adugna-btn-secondary">Edit</a>
                                <a href="teachers.php?delete_teacher=${t.teacher_id}" class="adugna-btn adugna-btn-sm adugna-btn-danger" onclick="return confirm('Delete this teacher and user?')">Delete</a>
                            </td>
                        </tr>`;
                    }).join('');
                }
                function filterRows() {
                    const val = searchInput.value.toLowerCase();
                    const filtered = teachersData.filter(function(t) {
                        return Object.values(t).join(' ').toLowerCase().includes(val);
                    });
                    renderRows(filtered);
                }
                searchInput.addEventListener('input', filterRows);
                searchBtn.addEventListener('click', function(e) { e.preventDefault(); filterRows(); });
                clearBtn.addEventListener('click', function(e) { e.preventDefault(); searchInput.value = ''; renderRows(teachersData); });
                renderRows(teachersData);
            });
        </script>
        <?php include './includes/footer.php'; ?>
    </div>
</body>
</html>