<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/customer-auth.php';
require_once __DIR__ . '/csrf.php';

$pageTitle = isset($pageTitle) && is_string($pageTitle) ? $pageTitle : 'Clothes Online';
$flash = get_flash();
$customer = current_customer();
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$isAccountPage = in_array($currentPage, ['register.php', 'customer-login.php'], true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Shop comfortable, everyday clothing online.">
    <title><?= e($pageTitle) ?> | Clothes Online</title>
    <link rel="stylesheet" href="<?= e(app_url('public/assets/css/app.css?v=20261129-customer-accounts')) ?>">
</head>
<body>
<header class="site-header">
    <div class="container header-content">
        <a class="brand" href="<?= e(app_url('public/index.php')) ?>">Clothes Online</a>
        <?php if ($customer !== null): ?>
            <nav aria-label="Main navigation">
                <a href="<?= e(app_url('public/index.php')) ?>">Shop</a>
                <a href="<?= e(app_url('public/cart.php')) ?>">Cart</a>
                <a href="<?= e(app_url('public/track-order.php')) ?>">Track order</a>
                <span>Hi, <?= e($customer['name']) ?></span>
                <form method="post" action="<?= e(app_url('public/logout.php')) ?>">
                    <?= csrf_field() ?>
                    <button class="header-link-button" type="submit">Sign out</button>
                </form>
            </nav>
        <?php elseif (!$isAccountPage): ?>
            <nav aria-label="Account navigation">
                <a href="<?= e(app_url('public/customer-login.php')) ?>">Sign in</a>
            </nav>
        <?php endif; ?>
    </div>
</header>
<main class="container">
    <?php if ($flash !== null): ?>
        <div class="flash-message flash-<?= e($flash['type']) ?>" role="status">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>
