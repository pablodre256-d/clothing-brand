<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/customer-auth.php';
require_once __DIR__ . '/../config/database.php';

require_customer();

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim(substr($_GET['q'], 0, 100)) : '';
$categorySlug = isset($_GET['category']) && is_string($_GET['category'])
    ? trim($_GET['category'])
    : '';

if ($categorySlug !== '' && !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $categorySlug)) {
    $categorySlug = '';
}

$categories = db()->query(
    'SELECT id, name, slug FROM categories ORDER BY name'
)->fetchAll();

$conditions = ['p.is_active = 1'];
$parameters = [];

if ($search !== '') {
    $conditions[] = 'p.name LIKE :search';
    $parameters['search'] = '%' . $search . '%';
}

if ($categorySlug !== '') {
    $conditions[] = 'c.slug = :category';
    $parameters['category'] = $categorySlug;
}

$sql = '
    SELECT
        p.id,
        p.name,
        p.slug,
        p.description,
        p.price,
        p.image_path,
        p.created_at,
        c.name AS category_name,
        COALESCE(SUM(v.stock_quantity), 0) AS stock_quantity
    FROM products AS p
    INNER JOIN categories AS c ON c.id = p.category_id
    LEFT JOIN product_variants AS v ON v.product_id = p.id
    WHERE ' . implode(' AND ', $conditions) . '
    GROUP BY p.id, p.name, p.slug, p.description, p.price, p.image_path, p.created_at, c.name
    ORDER BY p.created_at DESC, p.id DESC';

$statement = db()->prepare($sql);
$statement->execute($parameters);
$products = $statement->fetchAll();

$pageTitle = 'Shop';
require __DIR__ . '/../includes/header.php';
?>
<section class="hero">
    <div class="hero-content">
        <p class="eyebrow">Everyday essentials</p>
        <h1>Find your new favorite.</h1>
        <p>Comfortable, easy-to-wear pieces for wherever the day takes you.</p>
        <div class="hero-actions">
            <a class="hero-button hero-button-outline" href="#catalog">Explore collection</a>
        </div>
    </div>
</section>

<section id="catalog" aria-labelledby="catalog-heading">
    <div class="section-heading">
        <div>
            <p class="eyebrow">The collection</p>
            <h2 id="catalog-heading">Shop clothing</h2>
        </div>
        <span class="result-count"><?= count($products) ?> products</span>
    </div>

    <form class="catalog-filters" method="get" action="<?= e(app_url('public/index.php')) ?>">
        <label>
            <span>Search products</span>
            <input type="search" name="q" value="<?= e($search) ?>" maxlength="100" placeholder="Try a tee or jacket">
        </label>
        <label>
            <span>Category</span>
            <select name="category">
                <option value="">All categories</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e($category['slug']) ?>" <?= $categorySlug === $category['slug'] ? 'selected' : '' ?>>
                        <?= e($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="button button-dark" type="submit">Apply filters</button>
        <?php if ($search !== '' || $categorySlug !== ''): ?>
            <a class="clear-filters" href="<?= e(app_url('public/index.php')) ?>">Clear</a>
        <?php endif; ?>
    </form>

    <?php if ($products === []): ?>
        <div class="empty-state">
            <h3>No matching products</h3>
            <p>Try a different search or category.</p>
        </div>
    <?php else: ?>
        <div class="product-grid">
            <?php foreach ($products as $product): ?>
                <?php $inStock = (int) $product['stock_quantity'] > 0; ?>
                <article class="product-card">
                    <a class="product-image-link" href="<?= e(app_url('public/product.php?slug=' . rawurlencode($product['slug']))) ?>">
                        <img
                            src="<?= e(product_image_url($product['image_path'])) ?>"
                            alt="<?= e($product['name']) ?>"
                            loading="lazy"
                        >
                    </a>
                    <div class="product-card-content">
                        <p class="product-category"><?= e($product['category_name']) ?></p>
                        <h3>
                            <a href="<?= e(app_url('public/product.php?slug=' . rawurlencode($product['slug']))) ?>">
                                <?= e($product['name']) ?>
                            </a>
                        </h3>
                        <div class="product-card-bottom">
                            <span class="price">PHP <?= e(format_cents(money_to_cents((string) $product['price']))) ?></span>
                            <span class="stock-status <?= $inStock ? 'in-stock' : 'out-of-stock' ?>">
                                <?= $inStock ? 'In stock' : 'Out of stock' ?>
                            </span>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
