<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
    ? $_POST['csrf_token']
    : null;

if (!csrf_is_valid($submittedToken)) {
    http_response_code(403);
    exit('The form expired or its security token is invalid. Reload and try again.');
}

logout_admin();
set_flash('success', 'You have been signed out.');
header('Location: ' . app_url('admin/login.php'), true, 303);
exit;
