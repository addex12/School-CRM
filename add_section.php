<?php
$qs = isset($_GET['class_id']) ? '?class_id=' . urlencode($_GET['class_id']) : '';
header('Location: admin/add_section.php' . $qs);
exit;
