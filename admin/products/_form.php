<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/csrf.php';

if (
    !isset($form, $isEdit, $errorMessage, $actionUrl, $categories)
    || !is_array($form)
    || !array_key_exists('currentImage', get_defined_vars())
) {
    http_response_code(404);
    exit;
}
?>
<section class="admin-form-panel">
    <div class="admin-panel-heading">
        <p class="eyebrow"><?= $isEdit ? 'Update listing' : 'New listing' ?></p>
        <h1><?= $isEdit ? 'Edit product' : 'Add product' ?></h1>
    </div>

    <?php if ($errorMessage !== ''): ?>
        <div class="flash-message flash-error" role="alert"><?= e($errorMessage) ?></div>
    <?php endif; ?>

    <form class="admin-form product-admin-form" method="post" action="<?= e($actionUrl) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <label>
            <span>Product name</span>
            <input type="text" name="name" value="<?= e($form['name']) ?>" maxlength="160" required>
        </label>
        <label>
            <span>URL slug</span>
            <input type="text" name="slug" value="<?= e($form['slug']) ?>" maxlength="180" placeholder="Leave blank to generate from name">
        </label>
        <label>
            <span>Category</span>
            <select name="category_id" required>
                <option value="">Choose category</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e($category['id']) ?>" <?= (string) $form['category_id'] === (string) $category['id'] ? 'selected' : '' ?>>
                        <?= e($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span>Price (PHP)</span>
            <input type="number" name="price" value="<?= e($form['price']) ?>" min="0" max="99999999.99" step="0.01" required>
        </label>
        <label class="form-full-width">
            <span>Description</span>
            <textarea name="description" rows="5" maxlength="10000" required><?= e($form['description']) ?></textarea>
        </label>
        <label class="form-full-width">
            <span>Size and stock quantities</span>
            <textarea name="variants" rows="7" required><?= e($form['variants']) ?></textarea>
            <small>Enter one size per line as <code>Size, quantity</code>, such as XS, 4. Use One Size, 10 for one-size items.</small>
        </label>
        <label class="form-full-width">
            <span>Product image (JPG, PNG, or WebP; up to 5 MB)</span>
            <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
        </label>
        <?php if ($isEdit && $currentImage !== null): ?>
            <div class="current-image form-full-width">
                <img src="<?= e(product_image_url($currentImage)) ?>" alt="">
                <label class="checkbox-label">
                    <input type="checkbox" name="remove_image" value="1">
                    <span>Remove current image</span>
                </label>
            </div>
        <?php endif; ?>
        <label class="checkbox-label form-full-width">
            <input type="checkbox" name="is_active" value="1" <?= $form['is_active'] ? 'checked' : '' ?>>
            <span>Visible in the customer catalog</span>
        </label>
        <div class="form-actions form-full-width">
            <button class="button button-dark" type="submit"><?= $isEdit ? 'Save changes' : 'Create product' ?></button>
            <a class="text-link" href="<?= e(app_url('admin/products/index.php')) ?>">Cancel</a>
        </div>
    </form>
</section>
