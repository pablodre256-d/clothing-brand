<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../config/database.php';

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
if ($orderId === false) {
    http_response_code(400);
    exit('Invalid order.');
}

$connection = db();
$connection->beginTransaction();

try {
    $orderStatement = $connection->prepare(
        'SELECT o.id, o.status AS order_status, p.provider, p.status AS payment_status,
                p.payment_reference
         FROM orders AS o
         INNER JOIN payments AS p ON p.order_id = o.id
         WHERE o.id = :id
         FOR UPDATE'
    );
    $orderStatement->execute(['id' => $orderId]);
    $order = $orderStatement->fetch();

    if ($order === false) {
        $connection->rollBack();
        set_flash('error', 'Order or payment record not found.');
        header('Location: ' . app_url('admin/orders/index.php'));
        exit;
    }

    if (
        !in_array($order['provider'], ['GCash QR', 'Cash on Delivery'], true)
        || $order['payment_status'] !== 'Pending'
        || $order['order_status'] === 'Cancelled'
    ) {
        $connection->rollBack();
        set_flash('error', 'This payment cannot be confirmed.');
        header('Location: ' . app_url('admin/orders/view.php?id=' . (int) $orderId));
        exit;
    }

    if ($order['provider'] === 'GCash QR' && trim((string) $order['payment_reference']) === '') {
        $connection->rollBack();
        set_flash('error', 'This GCash order has no transaction reference to verify.');
        header('Location: ' . app_url('admin/orders/view.php?id=' . (int) $orderId));
        exit;
    }

    $paymentUpdate = $connection->prepare(
        'UPDATE payments
         SET status = \'Paid\', paid_at = NOW()
         WHERE order_id = :order_id AND status = \'Pending\''
    );
    $paymentUpdate->execute(['order_id' => $orderId]);
    if ($paymentUpdate->rowCount() !== 1) {
        throw new RuntimeException('Payment status changed while it was being confirmed.');
    }

    $orderUpdate = $connection->prepare(
        'UPDATE orders
         SET status = CASE WHEN status = \'Pending\' THEN \'Paid\' ELSE status END,
             paid_at = NOW()
         WHERE id = :order_id AND status <> \'Cancelled\''
    );
    $orderUpdate->execute(['order_id' => $orderId]);
    $connection->commit();
} catch (Throwable $exception) {
    if ($connection->inTransaction()) {
        $connection->rollBack();
    }

    throw $exception;
}

$message = $order['provider'] === 'GCash QR'
    ? 'GCash payment manually verified and recorded.'
    : 'Cash-on-delivery payment received and recorded.';
set_flash('success', $message);
header('Location: ' . app_url('admin/orders/view.php?id=' . (int) $orderId), true, 303);
exit;
