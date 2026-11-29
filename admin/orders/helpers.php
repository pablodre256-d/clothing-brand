<?php
declare(strict_types=1);

/**
 * Return the fulfillment statuses an administrator may select next.
 *
 * Cash-on-delivery orders may enter fulfillment before payment is collected.
 *
 * @return list<string>
 */
function allowed_order_status_transitions(string $currentStatus, ?string $paymentProvider = null): array
{
    return match ($currentStatus) {
        'Pending' => $paymentProvider === 'Cash on Delivery'
            ? ['Processing', 'Cancelled']
            : ['Cancelled'],
        'Paid' => ['Processing', 'Cancelled'],
        'Processing' => ['Shipped', 'Cancelled'],
        'Shipped' => ['Completed'],
        'Completed', 'Cancelled' => [],
        default => [],
    };
}
