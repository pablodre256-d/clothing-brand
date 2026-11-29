<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

require_admin();

$products = db()->query(
    'SELECT
        p.id,
        p.name,
        p.slug,
        p.price,
        p.image_path,
        p.is_active,
        p.created_at,
        c.name AS category_name,
        COALESCE(SUM(v.stock_quantity), 0) AS stock_quantity
     FROM products AS p
     INNER JOIN categories AS c ON c.id = p.category_id
     LEFT JOIN product_variants AS v ON v.product_id = p.id
     GROUP BY p.id, p.name, p.slug, p.price, p.image_path, p.is_active, p.created_at, c.name
     ORDER BY p.created_at DESC, p.id DESC'
)->fetchAll();

$pageTitle = 'Products';
require __DIR__ . '/../includes/header.php';
?>
<section class="admin-page-heading">
    <div>
        <p class="eyebrow">Inventory</p>
        <h1>Products</h1>
    </div>
    <a class="button button-dark" href="<?= e(app_url('admin/products/create.php')) ?>">Add product</a>
</section>

<section class="admin-panel">
    <?php if ($products === []): ?>
        <p class="muted">No products yet. Add your first product to get started.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Image</th>
                        <th>Product</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Total stock</th>
                        <th>Visibility</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $product): ?>
                        <tr>
                            <td>
                                <img class="admin-product-thumb" src="<?= e(product_image_url($product['image_path'])) ?>" alt="">
                            </td>
                            <td><?= e($product['name']) ?></td>
                            <td><?= e($product['category_name']) ?></td>
                            <td>PHP <?= e(format_cents(money_to_cents((string) $product['price']))) ?></td>
                            <td><?= e((int) $product['stock_quantity']) ?></td>
                            <td><?= (int) $product['is_active'] === 1 ? 'Active' : 'Hidden' ?></td>
                            <td>
                                <div class="admin-row-actions">
                                    <a class="text-link" href="<?= e(app_url('admin/products/edit.php?id=' . (int) $product['id'])) ?>">Edit</a>
                                    <form method="post" action="<?= e(app_url('admin/products/delete.php')) ?>" onsubmit="return confirm('Delete this product? Order history will be retained.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="product_id" value="<?= e($product['id']) ?>">
                                        <button class="remove-button" type="submit">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
