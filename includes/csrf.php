<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Return the current session's CSRF token, generating one when needed.
 */
function csrf_token(): string
{
    start_app_session();

    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Render a CSRF hidden field for an HTML form.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Compare a submitted token without leaking comparison timing.
 */
function csrf_is_valid(?string $submittedToken): bool
{
    start_app_session();
    $knownToken = $_SESSION['csrf_token'] ?? null;

    return is_string($knownToken)
        && is_string($submittedToken)
        && hash_equals($knownToken, $submittedToken);
}
