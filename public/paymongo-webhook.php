<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/paymongo.php';
require_once __DIR__ . '/../includes/functions.php';

$respond = static function (int $status, string $message): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['received' => $status >= 200 && $status < 300, 'message' => $message]);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    $respond(405, 'Method not allowed.');
}

$rawBody = file_get_contents('php://input');
if (!is_string($rawBody) || strlen($rawBody) > 1_048_576) {
    $respond(413, 'Request body is missing or too large.');
}

$signatureHeader = isset($_SERVER['HTTP_PAYMONGO_SIGNATURE'])
    && is_string($_SERVER['HTTP_PAYMONGO_SIGNATURE'])
    ? $_SERVER['HTTP_PAYMONGO_SIGNATURE']
    : null;

if (!verify_paymongo_webhook_signature($rawBody, $signatureHeader)) {
    $respond(401, 'Invalid webhook signature.');
}

try {
    $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
    $respond(400, 'Invalid JSON payload.');
}

$event = is_array($payload) ? ($payload['data'] ?? null) : null;
if (!is_array($event) || !isset($event['type']) || !is_string($event['type'])) {
    $respond(400, 'Invalid webhook event.');
}

if ($event['type'] !== 'checkout_session.payment.paid') {
    $respond(200, 'Event ignored.');
}

$credentials = paymongo_credentials();
$configuredLiveMode = str_starts_with($credentials['secret_key'], 'sk_live_');
if (!is_bool($event['livemode'] ?? null) || $event['livemode'] !== $configuredLiveMode) {
    error_log('Ignored a PayMongo webhook whose mode does not match the configured API key.');
    $respond(200, 'Event ignored.');
}

$session = $event['data'] ?? null;
$attributes = is_array($session) ? ($session['attributes'] ?? null) : null;
$sessionId = is_array($session) ? ($session['id'] ?? null) : null;
$orderNumber = is_array($attributes) ? ($attributes['reference_number'] ?? null) : null;
$payments = is_array($attributes) ? ($attributes['payments'] ?? null) : null;

if (
    !is_string($sessionId)
    || !preg_match('/\Acs_[A-Za-z0-9_-]+\z/', $sessionId)
    || !is_string($orderNumber)
    || !preg_match('/\AORD-[A-F0-9]{16}\z/', $orderNumber)
    || !is_array($payments)
) {
    $respond(400, 'Checkout session data is incomplete.');
}

$paidPayment = null;
foreach ($payments as $payment) {
    $paymentAttributes = is_array($payment) ? ($payment['attributes'] ?? null) : null;

    if (is_array($paymentAttributes) && ($paymentAttributes['status'] ?? null) === 'paid') {
        $paidPayment = $paymentAttributes;
        break;
    }
}

if ($paidPayment === null) {
    $respond(400, 'No successful payment was included in the event.');
}

$paidAmount = $paidPayment['amount'] ?? null;
$paidCurrency = $paidPayment['currency'] ?? null;
$paymentIntent = is_array($attributes['payment_intent'] ?? null)
    ? ($attributes['payment_intent']['id'] ?? null)
    : null;

if (!is_int($paidAmount) || $paidAmount <= 0 || !is_string($paidCurrency)) {
    $respond(400, 'Payment amount or currency is invalid.');
}

$connection = db();
$connection->beginTransaction();

try {
    $orderStatement = $connection->prepare(
        'SELECT
            o.id,
            o.status AS order_status,
            o.total_amount,
            o.currency AS order_currency,
            p.status AS payment_status,
            p.provider AS payment_provider,
            p.amount AS payment_amount,
            p.currency AS payment_currency
         FROM orders AS o
         INNER JOIN payments AS p ON p.order_id = o.id
         WHERE o.order_number = :order_number
           AND p.checkout_session_id = :session_id
         LIMIT 1
         FOR UPDATE'
    );
    $orderStatement->execute([
        'order_number' => $orderNumber,
        'session_id' => $sessionId,
    ]);
    $order = $orderStatement->fetch();

    if ($order === false) {
        $connection->rollBack();
        error_log('PayMongo webhook did not match a local order: ' . $orderNumber);
        $respond(200, 'No matching order; event recorded.');
    }

    $expectedAmount = money_to_cents((string) $order['total_amount']);
    $storedPaymentAmount = money_to_cents((string) $order['payment_amount']);

    if (
        $paidAmount !== $expectedAmount
        || $storedPaymentAmount !== $expectedAmount
        || $paidCurrency !== $order['order_currency']
        || $paidCurrency !== $order['payment_currency']
    ) {
        $connection->rollBack();
        error_log('PayMongo webhook amount or currency mismatch for ' . $orderNumber);
        $respond(200, 'Payment requires manual review.');
    }

    if ($order['payment_status'] === 'Paid') {
        $connection->commit();
        $respond(200, 'Payment was already recorded.');
    }

    if ($order['order_status'] !== 'Cancelled' && $order['payment_provider'] !== 'PayMongo Hosted Checkout') {
        $itemsStatement = $connection->prepare(
            'SELECT variant_id, quantity
             FROM order_items
             WHERE order_id = :order_id
             ORDER BY id
             FOR UPDATE'
        );
        $itemsStatement->execute(['order_id' => $order['id']]);
        $orderItems = $itemsStatement->fetchAll();
        $inventoryIsAvailable = $orderItems !== [];
        $lockedVariants = [];
        $variantStatement = $connection->prepare(
            'SELECT stock_quantity
             FROM product_variants
             WHERE id = :variant_id
             FOR UPDATE'
        );

        foreach ($orderItems as $item) {
            if ($item['variant_id'] === null) {
                $inventoryIsAvailable = false;
                continue;
            }

            $variantStatement->execute(['variant_id' => $item['variant_id']]);
            $variant = $variantStatement->fetch();

            if ($variant === false || (int) $variant['stock_quantity'] < (int) $item['quantity']) {
                $inventoryIsAvailable = false;
                continue;
            }

            $lockedVariants[] = [
                'variant_id' => (int) $item['variant_id'],
                'quantity' => (int) $item['quantity'],
            ];
        }

        if ($inventoryIsAvailable) {
            $decrementStatement = $connection->prepare(
                'UPDATE product_variants
                 SET stock_quantity = stock_quantity - :quantity
                 WHERE id = :variant_id AND stock_quantity >= :quantity'
            );

            foreach ($lockedVariants as $variant) {
                $decrementStatement->execute([
                    'quantity' => $variant['quantity'],
                    'variant_id' => $variant['variant_id'],
                ]);

                if ($decrementStatement->rowCount() !== 1) {
                    throw new RuntimeException('Inventory changed while confirming a paid order.');
                }
            }
        } else {
            error_log('Paid order has insufficient stock and needs manual fulfillment: ' . $orderNumber);
        }
    }

    $paymentIntentId = is_string($paymentIntent) ? $paymentIntent : null;
    $paymentUpdate = $connection->prepare(
        'UPDATE payments
         SET status = \'Paid\', payment_intent_id = :payment_intent_id, paid_at = NOW()
         WHERE order_id = :order_id AND status <> \'Paid\''
    );
    $paymentUpdate->execute([
        'payment_intent_id' => $paymentIntentId,
        'order_id' => $order['id'],
    ]);

    if ($order['order_status'] !== 'Cancelled') {
        $orderUpdate = $connection->prepare(
            'UPDATE orders SET status = \'Paid\', paid_at = NOW() WHERE id = :order_id'
        );
        $orderUpdate->execute(['order_id' => $order['id']]);
    }
    $connection->commit();

    if ($order['order_status'] === 'Cancelled') {
        error_log('PayMongo payment received for a cancelled order; review or refund required: ' . $orderNumber);
        $respond(200, 'Payment received for a cancelled order; manual review is required.');
    }
} catch (Throwable $exception) {
    if ($connection->inTransaction()) {
        $connection->rollBack();
    }

    throw $exception;
}

$respond(200, 'Payment confirmed.');
