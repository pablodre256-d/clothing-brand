<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/customer-auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../config/database.php';

require_customer();

$slug = isset($_GET['slug']) && is_string($_GET['slug']) ? trim($_GET['slug']) : '';

if ($slug === '' || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)) {
    http_response_code(404);
    $product = null;
} else {
    $statement = db()->prepare(
        'SELECT p.id, p.name, p.slug, p.description, p.price, p.image_path, c.name AS category_name
         FROM products AS p
         INNER JOIN categories AS c ON c.id = p.category_id
         WHERE p.slug = :slug AND p.is_active = 1
         LIMIT 1'
    );
    $statement->execute(['slug' => $slug]);
    $product = $statement->fetch() ?: null;

    if ($product === null) {
        http_response_code(404);
    }
}

$variants = [];
$totalStock = 0;

if ($product !== null) {
    $variantStatement = db()->prepare(
        'SELECT id, size_label, stock_quantity
         FROM product_variants
         WHERE product_id = :product_id
         ORDER BY FIELD(size_label, "XS", "S", "M", "L", "XL", "XXL", "One Size"), size_label'
    );
    $variantStatement->execute(['product_id' => $product['id']]);
    $variants = $variantStatement->fetchAll();
    $totalStock = array_sum(array_map(
        static fn (array $variant): int => (int) $variant['stock_quantity'],
        $variants
    ));
}

$pageTitle = $product !== null ? (string) $product['name'] : 'Product not found';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($product === null): ?>
    <section class="empty-state product-not-found">
        <p class="eyebrow">404</p>
        <h1>Product not found</h1>
        <p>This product may have been removed or is no longer available.</p>
        <a class="button button-dark" href="<?= e(app_url('public/index.php')) ?>">Back to shop</a>
    </section>
<?php else: ?>
    <nav class="breadcrumbs" aria-label="Breadcrumb">
        <a href="<?= e(app_url('public/index.php')) ?>">Shop</a>
        <span aria-hidden="true">/</span>
        <span><?= e($product['name']) ?></span>
    </nav>

    <article class="product-detail">
        <div class="detail-image">
            <img src="<?= e(product_image_url($product['image_path'])) ?>" alt="<?= e($product['name']) ?>">
        </div>
        <div class="detail-content">
            <p class="eyebrow"><?= e($product['category_name']) ?></p>
            <h1><?= e($product['name']) ?></h1>
            <p class="detail-price">PHP <?= e(format_cents(money_to_cents((string) $product['price']))) ?></p>
            <p class="detail-description"><?= nl2br(e($product['description'])) ?></p>

            <section class="size-section" aria-labelledby="sizes-heading">
                <h2 id="sizes-heading">Available sizes</h2>
                <?php if ($variants === []): ?>
                    <p class="muted">No sizes are currently listed.</p>
                <?php else: ?>
                    <ul class="size-list">
                        <?php foreach ($variants as $variant): ?>
                            <li class="<?= (int) $variant['stock_quantity'] > 0 ? '' : 'size-unavailable' ?>">
                                <span><?= e($variant['size_label']) ?></span>
                                <span>
                                    <?= (int) $variant['stock_quantity'] > 0
                                        ? e((int) $variant['stock_quantity']) . ' available'
                                        : 'Out of stock' ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <p class="stock-summary <?= $totalStock > 0 ? 'in-stock' : 'out-of-stock' ?>">
                <?= $totalStock > 0 ? 'In stock' : 'Currently out of stock' ?>
            </p>
            <?php if ($totalStock > 0): ?>
                <form class="add-to-cart-form" method="post" action="<?= e(app_url('public/cart.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add">
                    <label>
                        <span>Size</span>
                        <select name="variant_id" required>
                            <?php foreach ($variants as $variant): ?>
                                <?php if ((int) $variant['stock_quantity'] > 0): ?>
                                    <option value="<?= e($variant['id']) ?>">
                                        <?= e($variant['size_label']) ?> — <?= e((int) $variant['stock_quantity']) ?> available
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span>Quantity</span>
                        <input type="number" name="quantity" min="1" max="<?= e($totalStock) ?>" value="1" required>
                    </label>
                    <button class="button button-dark" type="submit">Add to cart</button>
                </form>
            <?php endif; ?>
            <a class="text-link" href="<?= e(app_url('public/index.php')) ?>">Return to the collection</a>
        </div>
    </article>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
