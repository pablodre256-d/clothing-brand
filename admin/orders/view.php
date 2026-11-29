<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/helpers.php';

require_admin();

$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($orderId === false || $orderId === null) {
    http_response_code(404);
    exit('Order not found.');
}

$orderStatement = db()->prepare(
    'SELECT
        o.id, o.order_number, o.customer_name, o.customer_phone, o.customer_email,
        o.delivery_address, o.status, o.currency, o.total_amount, o.paid_at,
        o.created_at, p.status AS payment_status, p.provider,
        p.payment_reference, p.checkout_session_id, p.payment_intent_id, p.checkout_url,
        p.amount AS payment_amount,
        p.currency AS payment_currency, p.paid_at AS payment_paid_at
     FROM orders AS o
     LEFT JOIN payments AS p ON p.order_id = o.id
     WHERE o.id = :id
     LIMIT 1'
);
$orderStatement->execute(['id' => $orderId]);
$order = $orderStatement->fetch();
if ($order === false) {
    http_response_code(404);
    exit('Order not found.');
}

$itemsStatement = db()->prepare(
    'SELECT product_name, size_label, unit_price, quantity, line_total
     FROM order_items
     WHERE order_id = :order_id
     ORDER BY id'
);
$itemsStatement->execute(['order_id' => $orderId]);
$items = $itemsStatement->fetchAll();
$nextStatuses = allowed_order_status_transitions((string) $order['status'], $order['provider']);

$pageTitle = 'Order ' . $order['order_number'];
require __DIR__ . '/../includes/header.php';
?>
<section class="admin-page-heading">
    <div>
        <p class="eyebrow">Order details</p>
        <h1><?= e($order['order_number']) ?></h1>
    </div>
    <a class="text-link" href="<?= e(app_url('admin/orders/index.php')) ?>">Back to orders</a>
</section>

<div class="order-detail-grid">
    <section class="admin-panel">
        <div class="admin-panel-heading">
            <p class="eyebrow">Customer</p>
            <h2>Delivery details</h2>
        </div>
        <dl class="detail-list">
            <div><dt>Name</dt><dd><?= e($order['customer_name']) ?></dd></div>
            <div><dt>Phone</dt><dd><?= e($order['customer_phone']) ?></dd></div>
            <div><dt>Email</dt><dd><?= e($order['customer_email']) ?></dd></div>
            <div><dt>Address</dt><dd><?= nl2br(e($order['delivery_address'])) ?></dd></div>
            <div><dt>Placed</dt><dd><?= e($order['created_at']) ?></dd></div>
        </dl>
    </section>

    <section class="admin-panel">
        <div class="admin-panel-heading">
            <p class="eyebrow">Payment</p>
            <h2><?= e($order['payment_status'] ?? 'Unavailable') ?></h2>
        </div>
        <dl class="detail-list">
            <div><dt>Provider</dt><dd><?= e($order['provider'] ?? 'N/A') ?></dd></div>
            <div><dt>Amount</dt><dd>PHP <?= e(format_cents(money_to_cents((string) ($order['payment_amount'] ?? $order['total_amount'])))) ?></dd></div>
            <?php if ($order['provider'] === 'GCash QR'): ?>
                <div><dt>GCash transaction reference</dt><dd><?= e($order['payment_reference'] ?? 'Not provided') ?></dd></div>
            <?php endif; ?>
            <?php if ($order['provider'] === 'PayMongo'): ?>
                <div><dt>Legacy checkout session</dt><dd><?= e($order['checkout_session_id'] ?? 'Not created') ?></dd></div>
                <div><dt>Legacy payment intent</dt><dd><?= e($order['payment_intent_id'] ?? 'Not available') ?></dd></div>
            <?php endif; ?>
            <?php if ($order['provider'] === 'PayMongo Hosted Checkout'): ?>
                <div><dt>Checkout session</dt><dd><?= e($order['checkout_session_id'] ?? 'Not available') ?></dd></div>
                <div><dt>Payment intent</dt><dd><?= e($order['payment_intent_id'] ?? 'Not available') ?></dd></div>
                <?php if (is_string($order['checkout_url']) && $order['checkout_url'] !== ''): ?>
                    <div><dt>Hosted checkout</dt><dd><a class="text-link" href="<?= e($order['checkout_url']) ?>" target="_blank" rel="noopener noreferrer">Open PayMongo checkout</a></dd></div>
                <?php endif; ?>
            <?php endif; ?>
            <div><dt>Paid at</dt><dd><?= e($order['payment_paid_at'] ?? 'Not paid') ?></dd></div>
        </dl>
        <?php if ($order['payment_status'] === 'Pending' && $order['status'] !== 'Cancelled' && in_array($order['provider'], ['GCash QR', 'Cash on Delivery'], true)): ?>
            <form method="post" action="<?= e(app_url('admin/orders/confirm-payment.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="order_id" value="<?= e($order['id']) ?>">
                <button class="button button-dark" type="submit">
                    <?= $order['provider'] === 'GCash QR' ? 'Confirm GCash payment' : 'Confirm COD cash received' ?>
                </button>
            </form>
            <?php if ($order['provider'] === 'GCash QR'): ?>
                <p class="muted">Verify the transfer in your GCash account before confirming. The customer-entered reference alone is not proof of payment.</p>
            <?php else: ?>
                <p class="muted">Confirm only after the courier has collected the cash.</p>
            <?php endif; ?>
        <?php elseif ($order['provider'] === 'PayMongo'): ?>
            <p class="muted">This is a legacy PayMongo order. Its payment is confirmed only by its signed webhook.</p>
        <?php elseif ($order['provider'] === 'PayMongo Hosted Checkout'): ?>
            <p class="muted">Only the signed PayMongo webhook confirms payment. A browser redirect does not prove that the payment succeeded.</p>
        <?php endif; ?>
    </section>
</div>

<section class="admin-panel">
    <div class="admin-panel-heading">
        <p class="eyebrow">Items</p>
        <h2>Order items</h2>
    </div>
    <div class="table-scroll">
        <table class="admin-table">
            <thead>
                <tr><th>Product</th><th>Size</th><th>Unit price</th><th>Quantity</th><th>Line total</th></tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td><?= e($item['product_name']) ?></td>
                        <td><?= e($item['size_label']) ?></td>
                        <td>PHP <?= e(format_cents(money_to_cents((string) $item['unit_price']))) ?></td>
                        <td><?= e($item['quantity']) ?></td>
                        <td>PHP <?= e(format_cents(money_to_cents((string) $item['line_total']))) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr><th colspan="4">Order total</th><th>PHP <?= e(format_cents(money_to_cents((string) $order['total_amount']))) ?></th></tr>
            </tfoot>
        </table>
    </div>
</section>

<section class="admin-panel order-status-panel">
    <div class="admin-panel-heading">
        <p class="eyebrow">Fulfillment</p>
        <h2>Order status: <?= e($order['status']) ?></h2>
    </div>
    <?php if ($nextStatuses !== []): ?>
        <form class="status-update-form" method="post" action="<?= e(app_url('admin/orders/update-status.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="order_id" value="<?= e($order['id']) ?>">
            <label>
                <span>Move to</span>
                <select name="status" required>
                    <option value="">Choose next status</option>
                    <?php foreach ($nextStatuses as $status): ?>
                        <option value="<?= e($status) ?>"><?= e($status) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="button button-dark" type="submit">Update status</button>
        </form>
        <?php if ($order['provider'] === 'Cash on Delivery' && $order['payment_status'] === 'Pending'): ?>
            <p class="muted">COD orders can move to Processing before payment; confirm the payment only after cash is collected.</p>
        <?php else: ?>
            <p class="muted">Order status changes do not issue refunds or confirm payment.</p>
        <?php endif; ?>
    <?php else: ?>
        <p class="muted">This order is in a final status and has no available transitions.</p>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
