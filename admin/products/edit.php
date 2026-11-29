<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/helpers.php';

require_admin();

$productId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($productId === false || $productId === null) {
    http_response_code(404);
    exit('Product not found.');
}

$productStatement = db()->prepare(
    'SELECT id, category_id, name, slug, description, price, image_path, is_active
     FROM products
     WHERE id = :id
     LIMIT 1'
);
$productStatement->execute(['id' => $productId]);
$product = $productStatement->fetch();
if ($product === false) {
    http_response_code(404);
    exit('Product not found.');
}

$variantStatement = db()->prepare(
    'SELECT size_label, stock_quantity
     FROM product_variants
     WHERE product_id = :product_id
     ORDER BY id'
);
$variantStatement->execute(['product_id' => $productId]);
$existingVariants = $variantStatement->fetchAll();
$variantLines = array_map(
    static fn (array $variant): string => $variant['size_label'] . ', ' . $variant['stock_quantity'],
    $existingVariants
);
$form = [
    'name' => (string) $product['name'],
    'slug' => (string) $product['slug'],
    'category_id' => (string) $product['category_id'],
    'price' => (string) $product['price'],
    'description' => (string) $product['description'],
    'variants' => implode("\n", $variantLines),
    'is_active' => (bool) $product['is_active'],
];
$currentImage = is_string($product['image_path']) ? $product['image_path'] : null;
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
    $removeImage = isset($_POST['remove_image']);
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

        $slugStatement = db()->prepare(
            'SELECT id FROM products WHERE slug = :slug AND id <> :id LIMIT 1'
        );
        $slugStatement->execute(['slug' => $slug, 'id' => $productId]);
        if ($slugStatement->fetchColumn() !== false) {
            throw new InvalidArgumentException('That product slug is already in use.');
        }

        $newImagePath = upload_product_image($_FILES['image'] ?? null);
        $imagePath = $newImagePath ?? ($removeImage ? null : $currentImage);
        $connection = db();

        try {
            $connection->beginTransaction();
            $updateProduct = $connection->prepare(
                'UPDATE products
                 SET category_id = :category_id, name = :name, slug = :slug,
                     description = :description, price = :price, image_path = :image_path,
                     is_active = :is_active
                 WHERE id = :id'
            );
            $updateProduct->execute([
                'category_id' => $categoryId,
                'name' => $name,
                'slug' => $slug,
                'description' => $form['description'],
                'price' => cents_to_decimal(money_to_cents($form['price'])),
                'image_path' => $imagePath,
                'is_active' => $form['is_active'] ? 1 : 0,
                'id' => $productId,
            ]);

            $existingStatement = $connection->prepare(
                'SELECT id, size_label FROM product_variants WHERE product_id = :product_id FOR UPDATE'
            );
            $existingStatement->execute(['product_id' => $productId]);
            $existingBySize = [];
            foreach ($existingStatement->fetchAll() as $existingVariant) {
                $existingBySize[strtolower($existingVariant['size_label'])] = $existingVariant;
            }

            $keepVariantIds = [];
            $updateVariant = $connection->prepare(
                'UPDATE product_variants
                 SET size_label = :size_label, stock_quantity = :stock_quantity
                 WHERE id = :id'
            );
            $insertVariant = $connection->prepare(
                'INSERT INTO product_variants (product_id, size_label, stock_quantity)
                 VALUES (:product_id, :size_label, :stock_quantity)'
            );

            foreach ($variants as $variant) {
                $sizeKey = strtolower($variant['size_label']);
                if (isset($existingBySize[$sizeKey])) {
                    $variantId = (int) $existingBySize[$sizeKey]['id'];
                    $updateVariant->execute([
                        'size_label' => $variant['size_label'],
                        'stock_quantity' => $variant['stock_quantity'],
                        'id' => $variantId,
                    ]);
                    $keepVariantIds[] = $variantId;
                } else {
                    $insertVariant->execute([
                        'product_id' => $productId,
                        'size_label' => $variant['size_label'],
                        'stock_quantity' => $variant['stock_quantity'],
                    ]);
                    $keepVariantIds[] = (int) $connection->lastInsertId();
                }
            }

            $removeVariantIds = array_values(array_diff(
                array_map(static fn (array $variant): int => (int) $variant['id'], $existingBySize),
                $keepVariantIds
            ));

            if ($removeVariantIds !== []) {
                $deletePlaceholders = implode(', ', array_fill(0, count($removeVariantIds), '?'));
                $deleteVariants = $connection->prepare(
                    'DELETE FROM product_variants WHERE product_id = ? AND id IN (' . $deletePlaceholders . ')'
                );
                $deleteVariants->execute(array_merge([$productId], $removeVariantIds));
            }

            $connection->commit();
        } catch (PDOException $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            delete_product_image($newImagePath);
            throw $exception;
        }

        if ($newImagePath !== null || $removeImage) {
            delete_product_image($currentImage);
        }

        set_flash('success', 'Product updated.');
        header('Location: ' . app_url('admin/products/index.php'), true, 303);
        exit;
    } catch (InvalidArgumentException | ProductUploadException $exception) {
        $errorMessage = $exception->getMessage();
    }
}

$isEdit = true;
$actionUrl = app_url('admin/products/edit.php?id=' . $productId);
$pageTitle = 'Edit product';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_form.php';
require __DIR__ . '/../includes/footer.php';
