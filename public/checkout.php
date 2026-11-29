<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/customer-auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/paymongo.php';

start_app_session();
require_customer();
$customerAccountId = current_customer_account_id();
$paymongoConfigured = false;
try {
    paymongo_credentials();
    $paymongoConfigured = true;
} catch (PayMongoConfigurationException) {
    $paymongoConfigured = false;
}
$gcashQrFile = __DIR__ . '/assets/images/gcash-qr.jpg';
$gcashQrAvailable = is_file($gcashQrFile);
$cart = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? $_SESSION['cart'] : [];

if ($cart === []) {
    set_flash('error', 'Your cart is empty.');
    header('Location: ' . app_url('public/cart.php'));
    exit;
}

$validCart = [];
foreach ($cart as $variantId => $quantity) {
    $validId = filter_var((string) $variantId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $validQuantity = filter_var($quantity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($validId !== false && $validQuantity !== false) {
        $validCart[(string) $validId] = $validQuantity;
    }
}
$_SESSION['cart'] = $validCart;
$cart = $validCart;

if ($cart === []) {
    set_flash('error', 'Your cart is empty.');
    header('Location: ' . app_url('public/cart.php'));
    exit;
}

$cartIds = array_map('intval', array_keys($cart));
$placeholders = implode(', ', array_fill(0, count($cartIds), '?'));
$cartStatement = db()->prepare(
    'SELECT v.id AS variant_id, v.size_label, v.stock_quantity, p.name, p.price
     FROM product_variants AS v
     INNER JOIN products AS p ON p.id = v.product_id
     WHERE v.id IN (' . $placeholders . ') AND p.is_active = 1'
);
$cartStatement->execute($cartIds);
$checkoutLines = $cartStatement->fetchAll();

if (count($checkoutLines) !== count($cart)) {
    set_flash('error', 'Some cart items are no longer available. Review your cart before checking out.');
    header('Location: ' . app_url('public/cart.php'));
    exit;
}

$checkoutTotalCents = 0;
$stockIsAvailable = true;
foreach ($checkoutLines as &$line) {
    $line['quantity'] = $cart[(string) $line['variant_id']];
    $line['line_total_cents'] = money_to_cents((string) $line['price']) * $line['quantity'];
    $checkoutTotalCents += $line['line_total_cents'];

    if ((int) $line['stock_quantity'] < $line['quantity']) {
        $stockIsAvailable = false;
    }
}
unset($line);

$form = [
    'full_name' => $customerAccountId === null ? '' : (current_customer()['name'] ?? ''),
    'phone' => '',
    'email' => $customerAccountId === null ? '' : (current_customer()['email'] ?? ''),
    'address' => '',
];
$errorMessage = '';
$paymentMethod = $gcashQrAvailable ? 'gcash' : 'cod';
$paymentReference = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $field => $default) {
        if (isset($_POST[$field]) && is_string($_POST[$field])) {
            $form[$field] = trim($_POST[$field]);
        }
    }
    $paymentMethod = isset($_POST['payment_method']) && is_string($_POST['payment_method'])
        ? $_POST['payment_method']
        : '';
    $paymentReference = isset($_POST['payment_reference']) && is_string($_POST['payment_reference'])
        ? trim($_POST['payment_reference'])
        : '';

    $submittedCsrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : null;
    $submittedNonce = isset($_POST['checkout_nonce']) && is_string($_POST['checkout_nonce'])
        ? $_POST['checkout_nonce']
        : null;

    if (!csrf_is_valid($submittedCsrf)) {
        http_response_code(403);
        exit('The form expired or its security token is invalid. Return to checkout and try again.');
    }

    $knownNonce = $_SESSION['checkout_nonce'] ?? null;
    if (!is_string($knownNonce) || !is_string($submittedNonce) || !hash_equals($knownNonce, $submittedNonce)) {
        http_response_code(400);
        exit('This checkout form has already been submitted. Reload checkout to start again.');
    }

    $phoneDigits = preg_replace('/\D+/', '', $form['phone']);
    $validName = strlen($form['full_name']) >= 2 && strlen($form['full_name']) <= 160;
    $validPhone = preg_match('/\A[0-9+(). -]{7,40}\z/', $form['phone']) === 1
        && is_string($phoneDigits)
        && strlen($phoneDigits) >= 7
        && strlen($phoneDigits) <= 15;
    $validEmail = strlen($form['email']) <= 190 && filter_var($form['email'], FILTER_VALIDATE_EMAIL) !== false;
    $validAddress = strlen($form['address']) >= 10 && strlen($form['address']) <= 2000;

    if (!$validName || !$validPhone || !$validEmail || !$validAddress) {
        $errorMessage = 'Check your name, phone number, email address, and delivery address.';
    } elseif (!$stockIsAvailable) {
        $errorMessage = 'One or more quantities exceed current stock. Update your cart and try again.';
    } elseif (!in_array($paymentMethod, ['gcash', 'cod', 'paymongo'], true)) {
        $errorMessage = 'Choose a valid payment method.';
    } elseif ($paymentMethod === 'paymongo' && !$paymongoConfigured) {
        $errorMessage = 'PayMongo online payment is not set up yet. Choose another payment method or contact the store.';
        $paymentMethod = 'cod';
    } elseif ($paymentMethod === 'gcash' && !$gcashQrAvailable) {
        $errorMessage = 'GCash QR payment is not set up yet. Choose Cash on Delivery instead.';
    } elseif (
        $paymentMethod === 'gcash'
        && (strlen($paymentReference) < 5
            || strlen($paymentReference) > 120
            || preg_match('/\A[A-Za-z0-9][A-Za-z0-9 -]*\z/', $paymentReference) !== 1)
    ) {
        $errorMessage = 'Enter the transaction reference shown in your GCash receipt.';
    }

    if ($errorMessage === '') {
        unset($_SESSION['checkout_nonce']);
        $orderNumber = 'ORD-' . strtoupper(bin2hex(random_bytes(8)));
        $paymongoSession = null;
        $connection = db();

        try {
            if ($paymentMethod === 'paymongo') {
                $lineItems = [];
                foreach ($checkoutLines as $line) {
                    $lineItems[] = [
                        'name' => (string) $line['name'] . ' - Size ' . (string) $line['size_label'],
                        'amount' => money_to_cents((string) $line['price']),
                        'currency' => 'PHP',
                        'quantity' => (int) $line['quantity'],
                    ];
                }

                $paymongoSession = create_paymongo_checkout_session([
                    'line_items' => $lineItems,
                    'payment_method_types' => ['card', 'gcash', 'qrph'],
                    'success_url' => app_url('public/payment-success.php?order=' . rawurlencode($orderNumber)),
                    'cancel_url' => app_url('public/payment-cancel.php?order=' . rawurlencode($orderNumber)),
                    'reference_number' => $orderNumber,
                    'send_email_receipt' => true,
                ]);
            }

            $connection->beginTransaction();

            // Lock each selected size while checking stock and creating the order.
            $lockedStatement = $connection->prepare(
                'SELECT
                    v.id AS variant_id,
                    v.size_label,
                    v.stock_quantity,
                    p.id AS product_id,
                    p.name,
                    p.price
                 FROM product_variants AS v
                 INNER JOIN products AS p ON p.id = v.product_id
                 WHERE v.id IN (' . $placeholders . ') AND p.is_active = 1
                 FOR UPDATE'
            );
            $lockedStatement->execute($cartIds);
            $lockedLines = $lockedStatement->fetchAll();

            if (count($lockedLines) !== count($cart)) {
                $connection->rollBack();
                $errorMessage = 'Some cart items are no longer available. Return to your cart and review it.';
            } else {
                $lockedTotalCents = 0;
                foreach ($lockedLines as &$lockedLine) {
                    $lockedLine['quantity'] = $cart[(string) $lockedLine['variant_id']];
                    $lockedLine['unit_price_cents'] = money_to_cents((string) $lockedLine['price']);
                    $lockedLine['line_total_cents'] = $lockedLine['unit_price_cents'] * $lockedLine['quantity'];
                    $lockedTotalCents += $lockedLine['line_total_cents'];

                    if ((int) $lockedLine['stock_quantity'] < $lockedLine['quantity']) {
                        $stockIsAvailable = false;
                    }
                }
                unset($lockedLine);

                if (!$stockIsAvailable) {
                    $connection->rollBack();
                    $errorMessage = 'Stock changed while you were checking out. Update your cart and try again.';
                } elseif ($paymentMethod === 'paymongo' && $lockedTotalCents !== $checkoutTotalCents) {
                    $connection->rollBack();
                    $errorMessage = 'The cart total changed while online checkout was starting. Review your cart and try again.';
                } else {
                    $orderStatement = $connection->prepare(
                        'INSERT INTO orders (
                            order_number, customer_name, customer_phone, customer_email, customer_account_id,
                            delivery_address, total_amount, currency
                         ) VALUES (
                            :order_number, :customer_name, :customer_phone, :customer_email, :customer_account_id,
                            :delivery_address, :total_amount, \'PHP\'
                         )'
                    );
                    $orderStatement->bindValue(':order_number', $orderNumber);
                    $orderStatement->bindValue(':customer_name', $form['full_name']);
                    $orderStatement->bindValue(':customer_phone', $form['phone']);
                    $orderStatement->bindValue(':customer_email', $form['email']);
                    $orderStatement->bindValue(
                        ':customer_account_id',
                        $customerAccountId,
                        $customerAccountId === null ? PDO::PARAM_NULL : PDO::PARAM_INT
                    );
                    $orderStatement->bindValue(':delivery_address', $form['address']);
                    $orderStatement->bindValue(':total_amount', cents_to_decimal($lockedTotalCents));
                    $orderStatement->execute();
                    $orderId = (int) $connection->lastInsertId();

                    $itemStatement = $connection->prepare(
                        'INSERT INTO order_items (
                            order_id, product_id, variant_id, product_name, size_label,
                            unit_price, quantity, line_total
                         ) VALUES (
                            :order_id, :product_id, :variant_id, :product_name, :size_label,
                            :unit_price, :quantity, :line_total
                         )'
                    );

                    foreach ($lockedLines as $lockedLine) {
                        $itemStatement->execute([
                            'order_id' => $orderId,
                            'product_id' => $lockedLine['product_id'],
                            'variant_id' => $lockedLine['variant_id'],
                            'product_name' => $lockedLine['name'],
                            'size_label' => $lockedLine['size_label'],
                            'unit_price' => cents_to_decimal($lockedLine['unit_price_cents']),
                            'quantity' => $lockedLine['quantity'],
                            'line_total' => cents_to_decimal($lockedLine['line_total_cents']),
                        ]);
                    }

                    $provider = match ($paymentMethod) {
                        'gcash' => 'GCash QR',
                        'cod' => 'Cash on Delivery',
                        'paymongo' => 'PayMongo Hosted Checkout',
                    };
                    $paymentStatement = $connection->prepare(
                        'INSERT INTO payments (
                            order_id, provider, payment_reference, checkout_session_id, checkout_url,
                            status, amount, currency
                         ) VALUES (
                            :order_id, :provider, :payment_reference, :checkout_session_id, :checkout_url,
                            \'Pending\', :amount, \'PHP\'
                         )'
                    );
                    $paymentStatement->execute([
                        'order_id' => $orderId,
                        'provider' => $provider,
                        'payment_reference' => $paymentMethod === 'gcash' ? $paymentReference : null,
                        'checkout_session_id' => $paymongoSession['id'] ?? null,
                        'checkout_url' => $paymongoSession['checkout_url'] ?? null,
                        'amount' => cents_to_decimal($lockedTotalCents),
                    ]);

                    $reserveStatement = $connection->prepare(
                        'UPDATE product_variants
                         SET stock_quantity = stock_quantity - :decrease_quantity
                         WHERE id = :variant_id AND stock_quantity >= :minimum_quantity'
                    );
                    foreach ($lockedLines as $lockedLine) {
                        $reserveStatement->execute([
                            'decrease_quantity' => $lockedLine['quantity'],
                            'variant_id' => $lockedLine['variant_id'],
                            'minimum_quantity' => $lockedLine['quantity'],
                        ]);
                        if ($reserveStatement->rowCount() !== 1) {
                            throw new RuntimeException('Inventory changed while reserving a checkout order.');
                        }
                    }

                    $connection->commit();
                    unset($_SESSION['cart']);
                    if ($paymongoSession !== null) {
                        header('Location: ' . $paymongoSession['checkout_url'], true, 303);
                        exit;
                    }
                    header(
                        'Location: ' . app_url('public/payment-success.php?order=' . rawurlencode($orderNumber)),
                        true,
                        303
                    );
                    exit;
                }
            }
        } catch (PayMongoConfigurationException | PayMongoApiException $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }

            error_log('PayMongo hosted checkout failed: ' . $exception->getMessage());
            $errorMessage = 'Online payment could not be started. Try again or choose another payment method.';
        } catch (Throwable $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }

            throw $exception;
        }
    }
}

if (!isset($_SESSION['checkout_nonce']) || !is_string($_SESSION['checkout_nonce'])) {
    $_SESSION['checkout_nonce'] = bin2hex(random_bytes(32));
}

$pageTitle = 'Checkout';
require __DIR__ . '/../includes/header.php';
?>
<section class="page-heading">
    <p class="eyebrow">Almost yours</p>
    <h1>Checkout</h1>
    <p>Choose GCash QR, Cash on Delivery, or secure online checkout with PayMongo. PayMongo payments are confirmed by a signed webhook.</p>
</section>

<?php if ($errorMessage !== ''): ?>
    <div class="flash-message flash-error" role="alert"><?= e($errorMessage) ?></div>
<?php endif; ?>

<div class="checkout-layout">
    <form class="checkout-form" method="post" action="<?= e(app_url('public/checkout.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="checkout_nonce" value="<?= e($_SESSION['checkout_nonce']) ?>">
        <h2>Delivery details</h2>
        <label>
            <span>Full name</span>
            <input type="text" name="full_name" value="<?= e($form['full_name']) ?>" maxlength="160" autocomplete="name" required>
        </label>
        <label>
            <span>Phone number</span>
            <input type="tel" name="phone" value="<?= e($form['phone']) ?>" maxlength="40" autocomplete="tel" required>
        </label>
        <label>
            <span>Email address</span>
            <input type="email" name="email" value="<?= e($form['email']) ?>" maxlength="190" autocomplete="email" required>
        </label>
        <label>
            <span>Delivery address</span>
            <textarea name="address" rows="4" maxlength="2000" autocomplete="street-address" required><?= e($form['address']) ?></textarea>
        </label>
        <fieldset class="payment-methods">
            <legend>Payment method</legend>
            <label class="payment-option">
                <input type="radio" name="payment_method" value="gcash" <?= $paymentMethod === 'gcash' ? 'checked' : '' ?> <?= !$gcashQrAvailable ? 'disabled' : '' ?>>
                <span>GCash QR</span>
            </label>
            <?php if (!$gcashQrAvailable): ?>
                <p class="muted">GCash QR is not available yet. Choose Cash on Delivery until the store QR image is added.</p>
            <?php endif; ?>
            <label class="payment-option">
                <input type="radio" name="payment_method" value="cod" <?= $paymentMethod === 'cod' ? 'checked' : '' ?>>
                <span>Cash on Delivery</span>
            </label>
            <label class="payment-option">
                <input type="radio" name="payment_method" value="paymongo" <?= $paymentMethod === 'paymongo' ? 'checked' : '' ?> <?= !$paymongoConfigured ? 'disabled' : '' ?>>
                <span>Pay online with PayMongo (cards, GCash, QR Ph)</span>
            </label>
            <?php if (!$paymongoConfigured): ?>
                <p class="muted">PayMongo is unavailable until the store configures its API key and webhook secret.</p>
            <?php endif; ?>
            <div class="gcash-payment-details" data-gcash-details <?= $paymentMethod !== 'gcash' ? 'hidden' : '' ?>>
                <?php if ($gcashQrAvailable): ?>
                    <p>Scan this code in GCash, complete the transfer, then enter the transaction reference from your receipt.</p>
                    <img class="gcash-qr" src="<?= e(app_url('public/assets/images/gcash-qr.jpg')) ?>" alt="Store GCash payment QR code">
                    <label>
                        <span>GCash transaction reference</span>
                        <input type="text" name="payment_reference" value="<?= e($paymentReference) ?>" maxlength="120" autocomplete="off">
                    </label>
                    <p class="muted">Your payment stays pending until the store verifies the reference. Do not send payment more than once.</p>
                <?php endif; ?>
            </div>
            <p class="muted">For Cash on Delivery, pay the courier when your order arrives.</p>
        </fieldset>
        <button class="button button-dark checkout-button" type="submit" data-checkout-button <?= !$stockIsAvailable ? 'disabled' : '' ?>>
            Place order
        </button>
        <p class="muted">Items are reserved when you place an order. Unpaid orders can be canceled by the store.</p>
    </form>

    <aside class="cart-summary">
        <h2>Order summary</h2>
        <?php foreach ($checkoutLines as $line): ?>
            <div class="checkout-line">
                <span><?= e($line['name']) ?> × <?= e($line['quantity']) ?><small>Size <?= e($line['size_label']) ?></small></span>
                <strong>PHP <?= e(format_cents($line['line_total_cents'])) ?></strong>
            </div>
            <?php if ((int) $line['stock_quantity'] < $line['quantity']): ?>
                <p class="out-of-stock">Only <?= e((int) $line['stock_quantity']) ?> in stock for this size.</p>
            <?php endif; ?>
        <?php endforeach; ?>
        <div class="summary-row">
            <span>Total</span>
            <strong>PHP <?= e(format_cents($checkoutTotalCents)) ?></strong>
        </div>
        <a class="text-link" href="<?= e(app_url('public/cart.php')) ?>">Return to cart</a>
    </aside>
</div>
<script>
    const paymentChoices = document.querySelectorAll('input[name="payment_method"]');
    const gcashDetails = document.querySelector('[data-gcash-details]');
    const gcashReference = document.querySelector('input[name="payment_reference"]');
    const checkoutButton = document.querySelector('[data-checkout-button]');

    function updatePaymentDetails() {
        const selectedPayment = document.querySelector('input[name="payment_method"]:checked');
        const useGcash = selectedPayment !== null && selectedPayment.value === 'gcash';
        const usePayMongo = selectedPayment !== null && selectedPayment.value === 'paymongo';
        if (gcashDetails) {
            gcashDetails.hidden = !useGcash;
        }
        if (gcashReference) {
            gcashReference.required = useGcash;
            gcashReference.disabled = !useGcash;
        }
        if (checkoutButton) {
            checkoutButton.textContent = usePayMongo ? 'Continue to secure payment' : 'Place order';
        }
    }

    paymentChoices.forEach((choice) => choice.addEventListener('change', updatePaymentDetails));
    updatePaymentDetails();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
