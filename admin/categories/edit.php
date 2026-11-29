<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../config/database.php';

require_admin();

$categoryId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($categoryId === false || $categoryId === null) {
    http_response_code(404);
    exit('Category not found.');
}

$categoryStatement = db()->prepare(
    'SELECT id, name, slug, description FROM categories WHERE id = :id LIMIT 1'
);
$categoryStatement->execute(['id' => $categoryId]);
$category = $categoryStatement->fetch();
if ($category === false) {
    http_response_code(404);
    exit('Category not found.');
}

$form = [
    'name' => (string) $category['name'],
    'slug' => (string) $category['slug'],
    'description' => (string) ($category['description'] ?? ''),
];
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : null;
    if (!csrf_is_valid($submittedToken)) {
        http_response_code(403);
        exit('The form expired or its security token is invalid.');
    }

    foreach ($form as $field => $value) {
        if (isset($_POST[$field]) && is_string($_POST[$field])) {
            $form[$field] = trim($_POST[$field]);
        }
    }

    $slug = $form['slug'] !== '' ? strtolower($form['slug']) : slug_from_name($form['name']);
    if (strlen($form['name']) < 2 || strlen($form['name']) > 100) {
        $errorMessage = 'Category name must be between 2 and 100 characters.';
    } elseif (strlen($slug) < 2 || strlen($slug) > 120 || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)) {
        $errorMessage = 'Enter a URL slug using lowercase letters, numbers, and hyphens.';
    } elseif (strlen($form['description']) > 500) {
        $errorMessage = 'Category description must be no more than 500 characters.';
    } else {
        $slugStatement = db()->prepare(
            'SELECT id FROM categories WHERE slug = :slug AND id <> :id LIMIT 1'
        );
        $slugStatement->execute(['slug' => $slug, 'id' => $categoryId]);
        $nameStatement = db()->prepare(
            'SELECT id FROM categories WHERE name = :name AND id <> :id LIMIT 1'
        );
        $nameStatement->execute(['name' => $form['name'], 'id' => $categoryId]);

        if ($slugStatement->fetchColumn() !== false) {
            $errorMessage = 'That category slug is already in use.';
        } elseif ($nameStatement->fetchColumn() !== false) {
            $errorMessage = 'A category with that name already exists.';
        } else {
            $update = db()->prepare(
                'UPDATE categories
                 SET name = :name, slug = :slug, description = :description
                 WHERE id = :id'
            );
            $update->execute([
                'name' => $form['name'],
                'slug' => $slug,
                'description' => $form['description'] !== '' ? $form['description'] : null,
                'id' => $categoryId,
            ]);
            set_flash('success', 'Category updated.');
            header('Location: ' . app_url('admin/categories/index.php'), true, 303);
            exit;
        }
    }
}

$isEdit = true;
$actionUrl = app_url('admin/categories/edit.php?id=' . $categoryId);
$pageTitle = 'Edit category';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_form.php';
require __DIR__ . '/../includes/footer.php';
