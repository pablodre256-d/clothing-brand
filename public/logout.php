<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/customer-auth.php';
require_once __DIR__ . '/../includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('public/index.php'), true, 303);
    exit;
}

$submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
    ? $_POST['csrf_token']
    : null;

if (!csrf_is_valid($submittedToken)) {
    http_response_code(403);
    exit('The form expired or its security token is invalid. Return to the store and try again.');
}

logout_customer();
set_flash('success', 'You have been signed out.');
header('Location: ' . app_url('public/index.php'), true, 303);
exit;