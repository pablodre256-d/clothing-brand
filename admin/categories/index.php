<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

require_admin();

$categories = db()->query(
    'SELECT c.id, c.name, c.slug, c.description, c.created_at, COUNT(p.id) AS product_count
     FROM categories AS c
     LEFT JOIN products AS p ON p.category_id = c.id
     GROUP BY c.id, c.name, c.slug, c.description, c.created_at
     ORDER BY c.name'
)->fetchAll();

$pageTitle = 'Categories';
require __DIR__ . '/../includes/header.php';
?>
<section class="admin-page-heading">
    <div>
        <p class="eyebrow">Catalog organization</p>
        <h1>Categories</h1>
    </div>
    <a class="button button-dark" href="<?= e(app_url('admin/categories/create.php')) ?>">Add category</a>
</section>

<section class="admin-panel">
    <?php if ($categories === []): ?>
        <p class="muted">No categories yet. Add a category before creating products.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Slug</th>
                        <th>Products</th>
                        <th>Description</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categories as $category): ?>
                        <tr>
                            <td><?= e($category['name']) ?></td>
                            <td><?= e($category['slug']) ?></td>
                            <td><?= e((int) $category['product_count']) ?></td>
                            <td><?= e($category['description']) ?></td>
                            <td>
                                <div class="admin-row-actions">
                                    <a class="text-link" href="<?= e(app_url('admin/categories/edit.php?id=' . (int) $category['id'])) ?>">Edit</a>
                                    <?php if ((int) $category['product_count'] === 0): ?>
                                        <form method="post" action="<?= e(app_url('admin/categories/delete.php')) ?>" onsubmit="return confirm('Delete this category?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="category_id" value="<?= e($category['id']) ?>">
                                            <button class="remove-button" type="submit">Delete</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="muted">In use</span>
                                    <?php endif; ?>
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
