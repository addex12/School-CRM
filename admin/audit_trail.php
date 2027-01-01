<?php
require_once '../includes/auth.php';
requireAdmin();
header('Location: audit_log.php');
exit;
