<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

/**
 * Start a hardened session once for the current request.
 */
function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $config = require __DIR__ . '/../config/app.php';
    $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name($config['session_name']);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (!session_start()) {
        throw new RuntimeException('Unable to start the application session.');
    }
}

/**
 * Escape dynamic values before placing them in HTML.
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Convert a database DECIMAL amount to cents without floating-point arithmetic.
 */
function money_to_cents(string $amount): int
{
    if (!preg_match('/\A\d+(?:\.\d{1,2})?\z/', $amount)) {
        throw new UnexpectedValueException('Invalid monetary amount returned by the database.');
    }

    [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');
    return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
}

/**
 * Format a non-negative amount in cents for display.
 */
function format_cents(int $cents): string
{
    if ($cents < 0) {
        throw new InvalidArgumentException('A monetary amount cannot be negative.');
    }

    return number_format(intdiv($cents, 100), 0, '.', ',')
        . '.'
        . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Format cents as a database DECIMAL string.
 */
function cents_to_decimal(int $cents): string
{
    if ($cents < 0) {
        throw new InvalidArgumentException('A monetary amount cannot be negative.');
    }

    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Build an application URL from APP_BASE_URL and an app-relative path.
 */
function app_url(string $path = ''): string
{
    $config = require __DIR__ . '/../config/app.php';
    return $config['base_url'] . '/' . ltrim($path, '/');
}

/**
 * Use only a server-generated product image filename; otherwise show a placeholder.
 */
function product_image_url(?string $imagePath): string
{
    if (
        is_string($imagePath)
        && preg_match('/\Auploads\/products\/([A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp))\z/i', $imagePath, $matches)
    ) {
        return app_url('uploads/products/' . $matches[1]);
    }

    return app_url('public/assets/images/placeholder.svg');
}

/**
 * Build a URL-safe slug from a name.
 */
function slug_from_name(string $name): string
{
    $slug = strtolower(trim($name));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    return trim($slug, '-');
}

/**
 * Save a one-time message for display on the next request.
 */
function set_flash(string $type, string $message): void
{
    start_app_session();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Read and remove a one-time message.
 *
 * @return array{type: string, message: string}|null
 */
function get_flash(): ?array
{
    start_app_session();
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    if (!is_array($flash) || !isset($flash['type'], $flash['message'])) {
        return null;
    }

    return ['type' => (string) $flash['type'], 'message' => (string) $flash['message']];
}
