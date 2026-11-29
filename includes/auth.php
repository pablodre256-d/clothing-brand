<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Check whether an administrator is signed in.
 */
function admin_is_authenticated(): bool
{
    start_app_session();

    return isset($_SESSION['admin_id']) && is_int($_SESSION['admin_id']);
}

/**
 * Redirect unauthenticated requests to the admin login page.
 */
function require_admin(): void
{
    if (!admin_is_authenticated()) {
        header('Location: ' . app_url('admin/login.php'));
        exit;
    }
}

/**
 * Replace the session ID after a successful login to prevent fixation.
 */
function authenticate_admin(int $adminId, string $adminName): void
{
    start_app_session();
    session_regenerate_id(true);
    $_SESSION['admin_id'] = $adminId;
    $_SESSION['admin_name'] = $adminName;
}

/**
 * Clear the administrator session and rotate its ID on logout.
 */
function logout_admin(): void
{
    start_app_session();
    unset($_SESSION['admin_id'], $_SESSION['admin_name']);
    session_regenerate_id(true);
}
