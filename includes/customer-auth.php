<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Return the signed-in customer's account ID, if present.
 */
function current_customer_account_id(): ?int
{
    start_app_session();
    $customerId = $_SESSION['customer_id'] ?? null;

    return is_int($customerId) && $customerId > 0 ? $customerId : null;
}

/**
 * Return the current customer profile stored in the session.
 *
 * @return array{id: int, name: string, email: string}|null
 */
function current_customer(): ?array
{
    $customerId = current_customer_account_id();
    if ($customerId === null) {
        return null;
    }

    $name = $_SESSION['customer_name'] ?? null;
    $email = $_SESSION['customer_email'] ?? null;
    if (!is_string($name) || !is_string($email)) {
        logout_customer();
        return null;
    }

    return ['id' => $customerId, 'name' => $name, 'email' => $email];
}

/**
 * Require a customer account before accessing the shop.
 */
function require_customer(): void
{
    if (current_customer() === null) {
        set_flash('error', 'Create an account or sign in to browse the shop.');
        header('Location: ' . app_url('public/register.php'), true, 303);
        exit;
    }
}

/**
 * Start a customer session and rotate its ID to prevent session fixation.
 */
function authenticate_customer(int $customerId, string $name, string $email): void
{
    start_app_session();
    session_regenerate_id(true);
    $_SESSION['customer_id'] = $customerId;
    $_SESSION['customer_name'] = $name;
    $_SESSION['customer_email'] = $email;
}

/**
 * Clear the customer session and rotate its ID on logout.
 */
function logout_customer(): void
{
    start_app_session();
    unset($_SESSION['customer_id'], $_SESSION['customer_name'], $_SESSION['customer_email']);
    session_regenerate_id(true);
}
