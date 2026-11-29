<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/helpers.php';

require_admin();

$form = [
    'name' => '',
    'slug' => '',
    'category_id' => '',
    'price' => '',
    'description' => '',
    'variants' => "XS, 0\nS, 0\nM, 0\nL, 0\nXL, 0",
    'is_active' => true,
];
$categories = db()->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : null;
    if (!csrf_is_valid($submittedToken)) {
        http_response_code(403);
        exit('The form expired or its security token is invalid.');
    }

    foreach (['name', 'slug', 'category_id', 'price', 'description', 'variants'] as $field) {
        if (isset($_POST[$field]) && is_string($_POST[$field])) {
            $form[$field] = trim($_POST[$field]);
        }
    }
    $form['is_active'] = isset($_POST['is_active']);

    $name = $form['name'];
    $slug = $form['slug'] !== '' ? strtolower($form['slug']) : slug_from_name($name);
    $categoryId = filter_var($form['category_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    try {
        $variants = parse_product_variants($form['variants']);

        if (strlen($name) < 2 || strlen($name) > 160) {
            throw new InvalidArgumentException('Product name must be between 2 and 160 characters.');
        }
        if (strlen($slug) < 2 || strlen($slug) > 180 || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)) {
            throw new InvalidArgumentException('Enter a URL slug using lowercase letters, numbers, and hyphens.');
        }
        if ($categoryId === false) {
            throw new InvalidArgumentException('Choose a valid category.');
        }
        if (strlen($form['description']) < 5 || strlen($form['description']) > 10000) {
            throw new InvalidArgumentException('Description must be between 5 and 10,000 characters.');
        }
        if (!preg_match('/\A\d{1,8}(?:\.\d{1,2})?\z/', $form['price'])) {
            throw new InvalidArgumentException('Enter a valid price with no more than two decimal places.');
        }

        $categoryStatement = db()->prepare('SELECT id FROM categories WHERE id = :id');
        $categoryStatement->execute(['id' => $categoryId]);
        if ($categoryStatement->fetchColumn() === false) {
            throw new InvalidArgumentException('Choose an existing category.');
        }

        $slugStatement = db()->prepare('SELECT id FROM products WHERE slug = :slug LIMIT 1');
        $slugStatement->execute(['slug' => $slug]);
        if ($slugStatement->fetchColumn() !== false) {
            throw new InvalidArgumentException('That product slug is already in use.');
        }

        $imagePath = upload_product_image($_FILES['image'] ?? null);
        $connection = db();

        try {
            $connection->beginTransaction();
            $insertProduct = $connection->prepare(
                'INSERT INTO products (category_id, name, slug, description, price, image_path, is_active)
                 VALUES (:category_id, :name, :slug, :description, :price, :image_path, :is_active)'
            );
            $insertProduct->execute([
                'category_id' => $categoryId,
                'name' => $name,
                'slug' => $slug,
                'description' => $form['description'],
                'price' => cents_to_decimal(money_to_cents($form['price'])),
                'image_path' => $imagePath,
                'is_active' => $form['is_active'] ? 1 : 0,
            ]);
            $productId = (int) $connection->lastInsertId();
            $insertVariant = $connection->prepare(
                'INSERT INTO product_variants (product_id, size_label, stock_quantity)
                 VALUES (:product_id, :size_label, :stock_quantity)'
            );

            foreach ($variants as $variant) {
                $insertVariant->execute([
                    'product_id' => $productId,
                    'size_label' => $variant['size_label'],
                    'stock_quantity' => $variant['stock_quantity'],
                ]);
            }

            $connection->commit();
        } catch (PDOException $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            delete_product_image($imagePath);
            throw $exception;
        }

        set_flash('success', 'Product created.');
        header('Location: ' . app_url('admin/products/index.php'), true, 303);
        exit;
    } catch (InvalidArgumentException | ProductUploadException $exception) {
        $errorMessage = $exception->getMessage();
    }
}

$currentImage = null;
$isEdit = false;
$actionUrl = app_url('admin/products/create.php');
$pageTitle = 'Add product';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_form.php';
require __DIR__ . '/../includes/footer.php';
