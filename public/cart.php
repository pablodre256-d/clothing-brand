<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/customer-auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../config/database.php';

require_customer();

start_app_session();
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

/**
 * Redirect after a cart operation to prevent form resubmission.
 */
$redirectToCart = static function (): void {
    header('Location: ' . app_url('public/cart.php'));
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : null;

    if (!csrf_is_valid($submittedToken)) {
        http_response_code(403);
        exit('The form expired or its security token is invalid. Return to the page and try again.');
    }

    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    $variantId = filter_var(
        $_POST['variant_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($variantId === false) {
        set_flash('error', 'Choose a valid product size.');
        $redirectToCart();
    }

    if ($action === 'remove') {
        unset($_SESSION['cart'][(string) $variantId], $_SESSION['cart'][$variantId]);
        set_flash('success', 'Item removed from your cart.');
        $redirectToCart();
    }

    if (!in_array($action, ['add', 'update'], true)) {
        http_response_code(400);
        exit('Invalid cart action.');
    }

    $quantity = filter_var(
        $_POST['quantity'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($quantity === false) {
        set_flash('error', 'Enter a quantity of at least one.');
        $redirectToCart();
    }

    $variantStatement = db()->prepare(
        'SELECT v.id, v.stock_quantity, p.name
         FROM product_variants AS v
         INNER JOIN products AS p ON p.id = v.product_id
         WHERE v.id = :variant_id AND p.is_active = 1
         LIMIT 1'
    );
    $variantStatement->execute(['variant_id' => $variantId]);
    $variant = $variantStatement->fetch();

    if ($variant === false) {
        set_flash('error', 'That product size is no longer available.');
        $redirectToCart();
    }

    $cartKey = (string) $variantId;
    $currentQuantity = $action === 'add'
        ? (int) ($_SESSION['cart'][$cartKey] ?? 0)
        : 0;
    $requestedQuantity = $currentQuantity + $quantity;

    if ($requestedQuantity > (int) $variant['stock_quantity']) {
        set_flash('error', 'Only ' . (int) $variant['stock_quantity'] . ' item(s) are currently available.');
        $redirectToCart();
    }

    $_SESSION['cart'][$cartKey] = $requestedQuantity;
    set_flash('success', $action === 'add' ? 'Item added to your cart.' : 'Cart quantity updated.');
    $redirectToCart();
}

// Keep only well-formed session entries before using them in the database query.
$cart = [];
foreach ($_SESSION['cart'] as $variantId => $quantity) {
    $validId = filter_var((string) $variantId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $validQuantity = filter_var($quantity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($validId !== false && $validQuantity !== false) {
        $cart[(string) $validId] = $validQuantity;
    }
}
$_SESSION['cart'] = $cart;

$cartLines = [];
$removedStaleItems = false;

if ($cart !== []) {
    $variantIds = array_map('intval', array_keys($cart));
    $placeholders = implode(', ', array_fill(0, count($variantIds), '?'));
    $lineStatement = db()->prepare(
        'SELECT
            v.id AS variant_id,
            v.size_label,
            v.stock_quantity,
            p.id AS product_id,
            p.name,
            p.slug,
            p.price,
            p.image_path
         FROM product_variants AS v
         INNER JOIN products AS p ON p.id = v.product_id
         WHERE v.id IN (' . $placeholders . ') AND p.is_active = 1'
    );
    $lineStatement->execute($variantIds);

    foreach ($lineStatement->fetchAll() as $line) {
        $variantKey = (string) $line['variant_id'];
        $line['quantity'] = $cart[$variantKey];
        $line['line_total_cents'] = money_to_cents((string) $line['price']) * $line['quantity'];
        $line['available'] = (int) $line['stock_quantity'] >= $line['quantity'];
        $cartLines[] = $line;
        unset($cart[$variantKey]);
    }

    if ($cart !== []) {
        $removedStaleItems = true;
        $_SESSION['cart'] = $cart;
    }
}

$cartTotalCents = array_sum(array_column($cartLines, 'line_total_cents'));
$pageTitle = 'Shopping cart';
require __DIR__ . '/../includes/header.php';
?>
<section class="page-heading">
    <p class="eyebrow">Your selection</p>
    <h1>Shopping cart</h1>
    <p>Review sizes and quantities before checking out.</p>
</section>

<?php if ($removedStaleItems): ?>
    <div class="flash-message flash-error" role="status">
        Some cart items were removed because the product or size is no longer available.
    </div>
<?php endif; ?>

<?php if ($cartLines === []): ?>
    <section class="empty-state">
        <h2>Your cart is empty</h2>
        <p>Browse the collection and add something you love.</p>
        <a class="button button-dark" href="<?= e(app_url('public/index.php')) ?>">Continue shopping</a>
    </section>
<?php else: ?>
    <div class="cart-layout">
        <section class="cart-items" aria-label="Cart items">
            <?php foreach ($cartLines as $line): ?>
                <article class="cart-item">
                    <a class="cart-item-image" href="<?= e(app_url('public/product.php?slug=' . rawurlencode($line['slug']))) ?>">
                        <img src="<?= e(product_image_url($line['image_path'])) ?>" alt="<?= e($line['name']) ?>">
                    </a>
                    <div class="cart-item-details">
                        <p class="product-category"><?= e($line['size_label']) ?></p>
                        <h2>
                            <a href="<?= e(app_url('public/product.php?slug=' . rawurlencode($line['slug']))) ?>">
                                <?= e($line['name']) ?>
                            </a>
                        </h2>
                        <p class="price">PHP <?= e(format_cents(money_to_cents((string) $line['price']))) ?> each</p>
                        <?php if (!$line['available']): ?>
                            <p class="out-of-stock">Only <?= e((int) $line['stock_quantity']) ?> currently available. Update quantity or remove this item.</p>
                        <?php endif; ?>
                        <div class="cart-item-actions">
                            <form method="post" action="<?= e(app_url('public/cart.php')) ?>" class="quantity-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="variant_id" value="<?= e($line['variant_id']) ?>">
                                <label>
                                    <span class="visually-hidden">Quantity for <?= e($line['name']) ?></span>
                                    <input
                                        type="number"
                                        name="quantity"
                                        min="1"
                                        max="<?= e(max(1, (int) $line['stock_quantity'])) ?>"
                                        value="<?= e($line['quantity']) ?>"
                                        required
                                    >
                                </label>
                                <button class="button button-light" type="submit">Update</button>
                            </form>
                            <form method="post" action="<?= e(app_url('public/cart.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="variant_id" value="<?= e($line['variant_id']) ?>">
                                <button class="remove-button" type="submit">Remove</button>
                            </form>
                        </div>
                    </div>
                    <p class="cart-line-total">PHP <?= e(format_cents($line['line_total_cents'])) ?></p>
                </article>
            <?php endforeach; ?>
        </section>

        <aside class="cart-summary">
            <h2>Order summary</h2>
            <div class="summary-row">
                <span>Subtotal</span>
                <strong>PHP <?= e(format_cents($cartTotalCents)) ?></strong>
            </div>
            <p class="muted">Delivery and final stock are confirmed at checkout.</p>
            <a class="button button-dark checkout-button" href="<?= e(app_url('public/checkout.php')) ?>">Continue to checkout</a>
            <a class="text-link" href="<?= e(app_url('public/index.php')) ?>">Continue shopping</a>
        </aside>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
