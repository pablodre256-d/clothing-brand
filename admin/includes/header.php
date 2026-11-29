<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';

$pageTitle = isset($pageTitle) && is_string($pageTitle) ? $pageTitle : 'Admin';
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | Clothes Online Admin</title>
    <link rel="stylesheet" href="<?= e(app_url('public/assets/css/app.css?v=20261128-purchases-courier-demo')) ?>">
</head>
<body class="admin-body">
<header class="admin-header">
    <div class="container admin-header-content">
        <a class="brand" href="<?= e(app_url('admin/dashboard.php')) ?>">Clothes Online <span>Admin</span></a>
        <nav aria-label="Admin navigation">
            <?php if (admin_is_authenticated()): ?>
                <a href="<?= e(app_url('admin/dashboard.php')) ?>">Dashboard</a>
                <a href="<?= e(app_url('admin/products/index.php')) ?>">Products</a>
                <a href="<?= e(app_url('admin/categories/index.php')) ?>">Categories</a>
                <a href="<?= e(app_url('admin/orders/index.php')) ?>">Orders</a>
                <form method="post" action="<?= e(app_url('admin/logout.php')) ?>">
                    <?= csrf_field() ?>
                    <button class="admin-logout" type="submit">Log out</button>
                </form>
            <?php else: ?>
                <a href="<?= e(app_url('public/index.php')) ?>">View store</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main class="container admin-main">
    <?php if ($flash !== null): ?>
        <div class="flash-message flash-<?= e($flash['type']) ?>" role="status">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>
