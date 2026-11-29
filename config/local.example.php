<?php
declare(strict_types=1);

// Copy this file to local.php and set your local database and application URL.
// config/local.php is ignored by Git and must never be committed.
return [
    'APP_BASE_URL' => 'http://localhost/clothes-online-ordering',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => 3306,
    'DB_NAME' => 'clothes_online_ordering',
    'DB_USER' => 'root',
    'DB_PASSWORD' => '',
    'PAYMONGO_SECRET_KEY' => 'sk_test_replace_with_your_test_secret_key',
    'PAYMONGO_WEBHOOK_SECRET' => 'replace_with_your_test_webhook_secret',
];
