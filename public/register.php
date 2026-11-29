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

$name = '';
$email = '';
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = isset($_POST['name']) && is_string($_POST['name'])
        ? trim($_POST['name'])
        : '';
    $email = isset($_POST['email']) && is_string($_POST['email'])
        ? strtolower(trim($_POST['email']))
        : '';
    $password = isset($_POST['password']) && is_string($_POST['password'])
        ? $_POST['password']
        : '';
    $passwordConfirmation = isset($_POST['password_confirmation']) && is_string($_POST['password_confirmation'])
        ? $_POST['password_confirmation']
        : '';
    $submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : null;

    if (!csrf_is_valid($submittedToken)) {
        http_response_code(403);
        exit('The form expired or its security token is invalid. Reload the sign-up page and try again.');
    }

    if (strlen($name) < 2 || strlen($name) > 120) {
        $errorMessage = 'Enter a name between 2 and 120 characters.';
    } elseif (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errorMessage = 'Enter a valid email address.';
    } elseif (strlen($password) < 12 || strlen($password) > 72) {
        $errorMessage = 'Choose a password between 12 and 72 characters.';
    } elseif (!hash_equals($password, $passwordConfirmation)) {
        $errorMessage = 'The password confirmation does not match.';
    } else {
        try {
            $statement = db()->prepare(
                'INSERT INTO customer_accounts (name, email, password_hash)
                 VALUES (:name, :email, :password_hash)'
            );
            $statement->execute([
                'name' => $name,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);

            authenticate_customer((int) db()->lastInsertId(), $name, $email);
            set_flash('success', 'Your account has been created.');
            header('Location: ' . app_url('public/index.php'), true, 303);
            exit;
        } catch (PDOException $exception) {
            if ($exception->getCode() !== '23000') {
                throw $exception;
            }

            $errorMessage = 'An account with that email address already exists. Sign in instead.';
        }
    }
}

$pageTitle = 'Create account';
require __DIR__ . '/../includes/header.php';
?>
<section class="admin-login-card">
    <p class="eyebrow">Join Clothes Online</p>
    <h1>Create an account</h1>
    <p class="muted">Your account links future orders to your email address.</p>

    <?php if ($errorMessage !== ''): ?>
        <div class="flash-message flash-error" role="alert"><?= e($errorMessage) ?></div>
    <?php endif; ?>

    <form class="admin-form" method="post" action="<?= e(app_url('public/register.php')) ?>">
        <?= csrf_field() ?>
        <label>
            <span>Name</span>
            <input type="text" name="name" value="<?= e($name) ?>" maxlength="120" autocomplete="name" required>
        </label>
        <label>
            <span>Email address</span>
            <input type="email" name="email" value="<?= e($email) ?>" maxlength="190" autocomplete="email" required>
        </label>
        <label>
            <span>Password (at least 12 characters)</span>
            <input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password" required>
        </label>
        <label>
            <span>Confirm password</span>
            <input type="password" name="password_confirmation" minlength="12" maxlength="72" autocomplete="new-password" required>
        </label>
        <button class="button button-dark" type="submit">Create account</button>
    </form>

    <p class="muted">Already have an account? <a class="text-link" href="<?= e(app_url('public/customer-login.php')) ?>">Sign in</a>.</p>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>