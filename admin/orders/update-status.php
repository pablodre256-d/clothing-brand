<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/helpers.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
    ? $_POST['csrf_token']
    : null;
if (!csrf_is_valid($submittedToken)) {
    http_response_code(403);
    exit('The form expired or its security token is invalid.');
}

$orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$newStatus = isset($_POST['status']) && is_string($_POST['status']) ? $_POST['status'] : '';
if ($orderId === false) {
    http_response_code(400);
    exit('Invalid order.');
}

$connection = db();
$connection->beginTransaction();
$orderStatement = $connection->prepare(
    'SELECT o.id, o.status, p.provider, p.status AS payment_status
     FROM orders AS o
     LEFT JOIN payments AS p ON p.order_id = o.id
     WHERE o.id = :id
     FOR UPDATE'
);
$orderStatement->execute(['id' => $orderId]);
$order = $orderStatement->fetch();

if ($order === false) {
    $connection->rollBack();
    set_flash('error', 'Order not found.');
    header('Location: ' . app_url('admin/orders/index.php'));
    exit;
}

$currentStatus = (string) $order['status'];
if (!in_array($newStatus, allowed_order_status_transitions($currentStatus, $order['provider']), true)) {
    $connection->rollBack();
    set_flash('error', 'That order status change is not allowed.');
    header('Location: ' . app_url('admin/orders/view.php?id=' . (int) $orderId));
    exit;
}

if (
    $newStatus === 'Cancelled'
    && $order['payment_status'] === 'Pending'
    && in_array($order['provider'], ['GCash QR', 'Cash on Delivery', 'PayMongo Hosted Checkout'], true)
) {
    $itemsStatement = $connection->prepare(
        'SELECT variant_id, quantity
         FROM order_items
         WHERE order_id = :order_id
         FOR UPDATE'
    );
    $itemsStatement->execute(['order_id' => $orderId]);
    $restoreStock = $connection->prepare(
        'UPDATE product_variants
         SET stock_quantity = stock_quantity + :quantity
         WHERE id = :variant_id'
    );

    foreach ($itemsStatement->fetchAll() as $item) {
        if ($item['variant_id'] !== null) {
            $restoreStock->execute([
                'quantity' => $item['quantity'],
                'variant_id' => $item['variant_id'],
            ]);
        }
    }
}

$update = $connection->prepare('UPDATE orders SET status = :status WHERE id = :id');
$update->execute(['status' => $newStatus, 'id' => $orderId]);
$connection->commit();

$message = 'Order status updated to ' . $newStatus . '.';
if (
    $newStatus === 'Cancelled'
    && $order['payment_status'] === 'Pending'
    && in_array($order['provider'], ['GCash QR', 'Cash on Delivery', 'PayMongo Hosted Checkout'], true)
) {
    $message .= ' Reserved stock was returned to inventory.';
}
set_flash('success', $message);
header('Location: ' . app_url('admin/orders/view.php?id=' . (int) $orderId), true, 303);
exit;
