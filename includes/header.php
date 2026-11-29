<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$pageTitle = isset($pageTitle) && is_string($pageTitle) ? $pageTitle : 'Clothes Online';
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Shop comfortable, everyday clothing online.">
    <title><?= e($pageTitle) ?> | Clothes Online</title>
    <link rel="stylesheet" href="<?= e(app_url('public/assets/css/app.css?v=20261128-storefront')) ?>">
</head>
<body>
<header class="site-header">
    <div class="container header-content">
        <a class="brand" href="<?= e(app_url('public/index.php')) ?>">Clothes Online</a>
        <nav aria-label="Main navigation">
            <a href="<?= e(app_url('public/index.php')) ?>">Shop</a>
            <a href="<?= e(app_url('public/cart.php')) ?>">Cart</a>
            <a href="<?= e(app_url('public/track-order.php')) ?>">Track order</a>
        </nav>
    </div>
</header>
<main class="container">
    <?php if ($flash !== null): ?>
        <div class="flash-message flash-<?= e($flash['type']) ?>" role="status">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>
