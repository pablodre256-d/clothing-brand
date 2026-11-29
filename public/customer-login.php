<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/customer-auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../config/database.php';

start_app_session();
if (current_customer() !== null) {
    header('Location: ' . app_url('public/index.php'), true, 303);
    exit;
}

$email = '';
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = isset($_POST['email']) && is_string($_POST['email'])
        ? strtolower(trim($_POST['email']))
        : '';
    $password = isset($_POST['password']) && is_string($_POST['password'])
        ? $_POST['password']
        : '';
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
        && strlen($password) <= 4096
    ) {
        $statement = db()->prepare(
            'SELECT id, name, email, password_hash
             FROM customer_accounts
             WHERE email = :email
             LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $customer = $statement->fetch();
    } else {
        $customer = false;
    }

    if ($customer !== false && password_verify($password, (string) $customer['password_hash'])) {
        authenticate_customer(
            (int) $customer['id'],
            (string) $customer['name'],
            (string) $customer['email']
        );
        set_flash('success', 'You are signed in.');
        header('Location: ' . app_url('public/index.php'), true, 303);
        exit;
    }

    $errorMessage = 'The email or password is incorrect.';
}

$pageTitle = 'Sign in';
require __DIR__ . '/../includes/header.php';
?>
<section class="admin-login-card">
    <p class="eyebrow">Your account</p>
    <h1>Sign in</h1>
    <p class="muted">Sign in to link your orders to your account. Guest checkout is still available.</p>

    <?php if ($errorMessage !== ''): ?>
        <div class="flash-message flash-error" role="alert"><?= e($errorMessage) ?></div>
    <?php endif; ?>

    <form class="admin-form" method="post" action="<?= e(app_url('public/customer-login.php')) ?>">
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

    <p class="muted">New here? <a class="text-link" href="<?= e(app_url('public/register.php')) ?>">Create an account</a>.</p>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>