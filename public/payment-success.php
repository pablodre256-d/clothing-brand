<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/database.php';

$orderNumber = isset($_GET['order']) && is_string($_GET['order']) ? $_GET['order'] : '';
$order = null;

if (preg_match('/\AORD-[A-F0-9]{16}\z/', $orderNumber)) {
    $statement = db()->prepare(
        'SELECT o.order_number, o.status, p.status AS payment_status,
                p.provider, p.payment_reference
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

$pageTitle = 'Payment status';
require __DIR__ . '/../includes/header.php';
?>
<section class="payment-result">
    <?php if ($order === null): ?>
        <p class="eyebrow">Order not found</p>
        <h1>We could not find this order.</h1>
    <?php elseif ($order['payment_status'] === 'Paid'): ?>
        <p class="eyebrow">Payment confirmed</p>
        <h1>Thank you for your order.</h1>
        <p>Order <strong><?= e($order['order_number']) ?></strong> has confirmed payment and is <?= e($order['status']) ?>.</p>
    <?php elseif ($order['provider'] === 'GCash QR'): ?>
        <p class="eyebrow">Order received</p>
        <h1>Your GCash payment is awaiting verification.</h1>
        <p>Order <strong><?= e($order['order_number']) ?></strong> is saved as <?= e($order['status']) ?> and is not marked paid yet.</p>
        <p>Transaction reference: <strong><?= e($order['payment_reference'] ?? 'Not provided') ?></strong></p>
        <p>The store will verify your transfer before processing the order. Do not send the payment again.</p>
    <?php elseif ($order['provider'] === 'Cash on Delivery'): ?>
        <p class="eyebrow">Order received</p>
        <h1>Your order is confirmed for Cash on Delivery.</h1>
        <p>Order <strong><?= e($order['order_number']) ?></strong> is saved as <?= e($order['status']) ?>. Please pay the courier when your order arrives.</p>
    <?php elseif ($order['provider'] === 'PayMongo Hosted Checkout'): ?>
        <p class="eyebrow">Payment confirmation pending</p>
        <h1>We are waiting for PayMongo to confirm your payment.</h1>
        <p>Order <strong><?= e($order['order_number']) ?></strong> remains <?= e($order['status']) ?> until the signed PayMongo webhook confirms payment.</p>
        <p>This browser return does not confirm payment. You can refresh this page in a moment to check the status.</p>
    <?php else: ?>
        <p class="eyebrow">Payment processing</p>
        <h1>Your order is not marked paid yet.</h1>
        <p>Order <strong><?= e($order['order_number']) ?></strong> remains <?= e($order['status']) ?> until payment is confirmed.</p>
        <p>Returning here does not confirm payment.</p>
    <?php endif; ?>
    <?php if ($order !== null): ?>
        <a class="button button-dark" href="<?= e(app_url('public/track-order.php?order=' . rawurlencode((string) $order['order_number']))) ?>">Track this order</a>
    <?php endif; ?>
    <a class="button button-dark" href="<?= e(app_url('public/index.php')) ?>">Continue shopping</a>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
