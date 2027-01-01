<?php
/**
Developer: Adugna Gizaw
Email: gizawadugna@gmail.com
LinkedIn: https://www.linkedin.com/in/eleganceict
Twitter: https://twitter.com/eleganceict1
GitHub: https://github.com/addex12
*/
// Adugna Gizaw: Import CSV templates
$type = $_GET['type'] ?? 'users';
header('Content-Type: text/csv; charset=utf-8');
$output = fopen('php://output', 'w');
if ($type === 'students_assign') {
    header('Content-Disposition: attachment; filename="students_assign_template.csv"');
    fputcsv($output, ['username', 'class_name', 'section_name']);
    fputcsv($output, ['student1', 'Grade 9', 'A']);
    fputcsv($output, ['student2', 'Grade 10', 'B']);
} else {
    header('Content-Disposition: attachment; filename="user_import_template.csv"');
    fputcsv($output, ['username', 'email', 'role']);
    fputcsv($output, ['adugna', 'adugna@example.com', 'teacher']);
}
fclose($output);
exit();
// ...no UI, just CSV download...