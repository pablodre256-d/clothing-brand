<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/helpers.php';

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

$productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($productId === false) {
    http_response_code(400);
    exit('Invalid product.');
}

$connection = db();
$connection->beginTransaction();
$productStatement = $connection->prepare('SELECT image_path FROM products WHERE id = :id FOR UPDATE');
$productStatement->execute(['id' => $productId]);
$product = $productStatement->fetch();

if ($product === false) {
    $connection->rollBack();
    set_flash('error', 'Product not found.');
    header('Location: ' . app_url('admin/products/index.php'));
    exit;
}

$deleteStatement = $connection->prepare('DELETE FROM products WHERE id = :id');
$deleteStatement->execute(['id' => $productId]);
$connection->commit();

delete_product_image(is_string($product['image_path']) ? $product['image_path'] : null);
set_flash('success', 'Product deleted. Existing order item descriptions were retained.');
header('Location: ' . app_url('admin/products/index.php'), true, 303);
exit;
