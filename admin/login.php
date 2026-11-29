<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../config/database.php';

start_app_session();
if (admin_is_authenticated()) {
    header('Location: ' . app_url('admin/dashboard.php'));
    exit;
}

$email = '';
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : null;

    if (!csrf_is_valid($submittedToken)) {
        http_response_code(403);
        exit('The form expired or its security token is invalid. Reload the login page and try again.');
    }

    if (
        strlen($email) <= 190
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        && $password !== ''
    ) {
        $statement = db()->prepare(
            'SELECT id, name, password_hash
             FROM admins
             WHERE email = :email
             LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $admin = $statement->fetch();
    } else {
        $admin = false;
    }

    if ($admin !== false && password_verify($password, $admin['password_hash'])) {
        authenticate_admin((int) $admin['id'], (string) $admin['name']);
        set_flash('success', 'You are signed in.');
        header('Location: ' . app_url('admin/dashboard.php'), true, 303);
        exit;
    }

    $errorMessage = 'The email or password is incorrect.';
}

$pageTitle = 'Admin login';
require __DIR__ . '/includes/header.php';
?>
<section class="admin-login-card">
    <p class="eyebrow">Store management</p>
    <h1>Administrator login</h1>
    <p class="muted">Sign in to manage products, inventory, and orders.</p>

    <?php if ($errorMessage !== ''): ?>
        <div class="flash-message flash-error" role="alert"><?= e($errorMessage) ?></div>
    <?php endif; ?>

    <form class="admin-form" method="post" action="<?= e(app_url('admin/login.php')) ?>">
        <?= csrf_field() ?>
        <label>
            <span>Email address</span>
            <input type="email" name="email" value="<?= e($email) ?>" maxlength="190" autocomplete="username" required>
        </label>
        <label>
            <span>Password</span>
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button class="button button-dark" type="submit">Sign in</button>
    </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
