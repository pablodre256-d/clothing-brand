<?php
declare(strict_types=1);

// Environment variables take precedence; local.php is convenient for XAMPP.
$localConfigPath = __DIR__ . '/local.php';
$localConfig = is_file($localConfigPath) ? require $localConfigPath : [];

if (!is_array($localConfig)) {
    throw new RuntimeException('config/local.php must return an array.');
}

$setting = static function (string $name, mixed $default = null) use ($localConfig): mixed {
    $value = getenv($name);

    if ($value !== false && $value !== '') {
        return $value;
    }

    return $localConfig[$name] ?? $default;
};

return [
    'environment' => (string) $setting('APP_ENV', 'development'),
    'base_url' => rtrim((string) $setting('APP_BASE_URL', 'http://localhost/clothes-online-ordering'), '/'),
    'session_name' => 'clothes_ordering_session',
    'database' => [
        'host' => (string) $setting('DB_HOST', '127.0.0.1'),
        'port' => (int) $setting('DB_PORT', 3306),
        'name' => (string) $setting('DB_NAME', 'clothes_online_ordering'),
        'username' => (string) $setting('DB_USER', 'root'),
        'password' => (string) $setting('DB_PASSWORD', ''),
    ],
    'paymongo' => [
        'secret_key' => (string) $setting('PAYMONGO_SECRET_KEY', ''),
        'webhook_secret' => (string) $setting('PAYMONGO_WEBHOOK_SECRET', ''),
    ],
];
