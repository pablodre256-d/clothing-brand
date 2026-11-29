<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/database.php';

$orderNumber = isset($_GET['order']) && is_string($_GET['order']) ? $_GET['order'] : '';
$order = null;

if (preg_match('/\AORD-[A-F0-9]{16}\z/', $orderNumber)) {
    $statement = db()->prepare(
        'SELECT o.order_number, o.status, p.status AS payment_status,
                p.provider, p.checkout_url
         FROM orders AS o
         LEFT JOIN payments AS p ON p.order_id = o.id
         WHERE o.order_number = :order_number
         LIMIT 1'
    );
    $statement->execute(['order_number' => $orderNumber]);
    $order = $statement->fetch() ?: null;
}

if ($order !== null && $order['payment_status'] === 'Paid') {
    start_app_session();
    unset($_SESSION['cart']);
}

$paymongoResumeUrl = null;
if (
    $order !== null
    && $order['provider'] === 'PayMongo Hosted Checkout'
    && $order['payment_status'] === 'Pending'
    && $order['status'] !== 'Cancelled'
    && is_string($order['checkout_url'])
) {
    $urlParts = parse_url($order['checkout_url']);
    if (
        is_array($urlParts)
        && ($urlParts['scheme'] ?? '') === 'https'
        && ($urlParts['host'] ?? '') === 'checkout.paymongo.com'
    ) {
        $paymongoResumeUrl = $order['checkout_url'];
    }
}
$pageTitle = 'Payment cancelled';
require __DIR__ . '/../includes/header.php';
?>
<section class="payment-result">
    <?php if ($order !== null && $order['payment_status'] === 'Paid'): ?>
        <p class="eyebrow">Payment confirmed</p>
        <h1>Your order was paid successfully.</h1>
    <?php else: ?>
        <p class="eyebrow">Checkout not completed</p>
        <h1>Your payment was not confirmed.</h1>
    <?php endif; ?>
    <?php if ($order !== null): ?>
        <?php if ($order['payment_status'] === 'Paid'): ?>
            <p>Order <strong><?= e($order['order_number']) ?></strong> has confirmed payment and is <?= e($order['status']) ?>.</p>
        <?php else: ?>
            <p>Order <strong><?= e($order['order_number']) ?></strong> remains <?= e($order['status']) ?>. It is not marked paid.</p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($paymongoResumeUrl !== null): ?>
        <p>Your PayMongo order is still pending. You can return to the secure checkout below. If you already paid, allow time for confirmation; do not create a duplicate order.</p>
    <?php elseif ($order !== null && $order['provider'] === 'PayMongo Hosted Checkout' && $order['status'] === 'Cancelled' && $order['payment_status'] !== 'Paid'): ?>
        <p>This order was cancelled. If you completed payment before it was cancelled, contact the store to have the payment reviewed.</p>
    <?php elseif ($order === null || $order['payment_status'] !== 'Paid'): ?>
        <p>Your payment was not confirmed. You can return to the store to choose another payment method.</p>
    <?php endif; ?>
    <?php if ($paymongoResumeUrl !== null): ?>
        <a class="button button-dark" href="<?= e($paymongoResumeUrl) ?>" target="_blank" rel="noopener noreferrer">Return to secure checkout</a>
    <?php endif; ?>
    <a class="button button-dark" href="<?= e(app_url('public/index.php')) ?>">Continue shopping</a>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
