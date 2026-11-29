<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../config/database.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
    ? $_POST['csrf_token']
    : null;
if (!csrf_is_valid($submittedToken)) {
    http_response_code(403);
    exit('The form expired or its security token is invalid.');
}

$categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($categoryId === false) {
    http_response_code(400);
    exit('Invalid category.');
}

$connection = db();
$connection->beginTransaction();
$categoryStatement = $connection->prepare('SELECT id FROM categories WHERE id = :id FOR UPDATE');
$categoryStatement->execute(['id' => $categoryId]);
$category = $categoryStatement->fetch();

if ($category === false) {
    $connection->rollBack();
    set_flash('error', 'Category not found.');
    header('Location: ' . app_url('admin/categories/index.php'));
    exit;
}

$productCountStatement = $connection->prepare(
    'SELECT COUNT(*) FROM products WHERE category_id = :category_id'
);
$productCountStatement->execute(['category_id' => $categoryId]);

if ((int) $productCountStatement->fetchColumn() > 0) {
    $connection->rollBack();
    set_flash('error', 'This category still has products. Move or delete those products before removing it.');
    header('Location: ' . app_url('admin/categories/index.php'));
    exit;
}

$delete = $connection->prepare('DELETE FROM categories WHERE id = :id');
$delete->execute(['id' => $categoryId]);
$connection->commit();

set_flash('success', 'Category deleted.');
header('Location: ' . app_url('admin/categories/index.php'), true, 303);
exit;
