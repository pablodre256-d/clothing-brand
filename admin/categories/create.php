<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../config/database.php';

require_admin();

$form = ['name' => '', 'slug' => '', 'description' => ''];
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
        $slugStatement = db()->prepare('SELECT id FROM categories WHERE slug = :slug LIMIT 1');
        $slugStatement->execute(['slug' => $slug]);
        $nameStatement = db()->prepare('SELECT id FROM categories WHERE name = :name LIMIT 1');
        $nameStatement->execute(['name' => $form['name']]);

        if ($slugStatement->fetchColumn() !== false) {
            $errorMessage = 'That category slug is already in use.';
        } elseif ($nameStatement->fetchColumn() !== false) {
            $errorMessage = 'A category with that name already exists.';
        } else {
            $insert = db()->prepare(
                'INSERT INTO categories (name, slug, description)
                 VALUES (:name, :slug, :description)'
            );
            $insert->execute([
                'name' => $form['name'],
                'slug' => $slug,
                'description' => $form['description'] !== '' ? $form['description'] : null,
            ]);
            set_flash('success', 'Category created.');
            header('Location: ' . app_url('admin/categories/index.php'), true, 303);
            exit;
        }
    }
}

$isEdit = false;
$actionUrl = app_url('admin/categories/create.php');
$pageTitle = 'Add category';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_form.php';
require __DIR__ . '/../includes/footer.php';
