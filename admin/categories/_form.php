<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/csrf.php';
?>
<section class="admin-form-panel">
    <div class="admin-panel-heading">
        <p class="eyebrow"><?= $isEdit ? 'Update catalog group' : 'New catalog group' ?></p>
        <h1><?= $isEdit ? 'Edit category' : 'Add category' ?></h1>
    </div>

    <?php if ($errorMessage !== ''): ?>
        <div class="flash-message flash-error" role="alert"><?= e($errorMessage) ?></div>
    <?php endif; ?>

    <form class="admin-form" method="post" action="<?= e($actionUrl) ?>">
        <?= csrf_field() ?>
        <label>
            <span>Category name</span>
            <input type="text" name="name" value="<?= e($form['name']) ?>" maxlength="100" required>
        </label>
        <label>
            <span>URL slug</span>
            <input type="text" name="slug" value="<?= e($form['slug']) ?>" maxlength="120" placeholder="Leave blank to generate from name">
        </label>
        <label>
            <span>Description (optional)</span>
            <textarea name="description" rows="4" maxlength="500"><?= e($form['description']) ?></textarea>
        </label>
        <div class="form-actions">
            <button class="button button-dark" type="submit"><?= $isEdit ? 'Save changes' : 'Create category' ?></button>
            <a class="text-link" href="<?= e(app_url('admin/categories/index.php')) ?>">Cancel</a>
        </div>
    </form>
</section>
