<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/customer-auth.php';
require_once __DIR__ . '/../config/database.php';

require_customer();

header('Cache-Control: private, no-store');

$orderNumber = isset($_GET['order']) && is_string($_GET['order'])
    ? strtoupper(trim($_GET['order']))
    : '';
$validOrderNumber = preg_match('/\AORD-[A-F0-9]{16}\z/', $orderNumber) === 1;
$order = null;

if ($validOrderNumber) {
    $statement = db()->prepare(
        'SELECT order_number, delivery_address, status
         FROM orders
         WHERE order_number = :order_number
         LIMIT 1'
    );
    $statement->execute(['order_number' => $orderNumber]);
    $order = $statement->fetch() ?: null;
}

$steps = ['Order placed', 'Processing', 'Shipped', 'Completed'];
$currentStep = match ($order['status'] ?? '') {
    'Pending', 'Paid' => 0,
    'Processing' => 1,
    'Shipped' => 2,
    'Completed' => 3,
    default => -1,
};

$pageTitle = 'Track order';
require __DIR__ . '/../includes/header.php';
?>
<section class="page-heading">
    <p class="eyebrow">Delivery updates</p>
    <h1>Track your order</h1>
    <p>Enter the order number from your order confirmation to see its latest status.</p>
</section>

<form class="tracking-search" method="get" action="<?= e(app_url('public/track-order.php')) ?>">
    <label for="tracking-order-number">Order number</label>
    <div>
        <input
            id="tracking-order-number"
            name="order"
            type="text"
            value="<?= e($validOrderNumber ? $orderNumber : '') ?>"
            placeholder="ORD-0123456789ABCDEF"
            pattern="ORD-[A-Fa-f0-9]{16}"
            maxlength="20"
            autocomplete="off"
            required
        >
        <button class="button button-dark" type="submit">Track order</button>
    </div>
</form>

<?php if (isset($_GET['order']) && (!$validOrderNumber || $order === null)): ?>
    <p class="tracking-not-found" role="status">We could not find an order with that number. Check it and try again.</p>
<?php elseif ($order !== null): ?>
    <section class="tracking-card" aria-labelledby="tracking-result-title">
        <div class="tracking-card-heading">
            <div>
                <p class="eyebrow">Order <?= e($order['order_number']) ?></p>
                <h2 id="tracking-result-title">Current status: <?= e($order['status']) ?></h2>
            </div>
            <p class="muted">Refresh this page to see the latest update.</p>
        </div>

        <?php if ($order['status'] === 'Cancelled'): ?>
            <p class="tracking-cancelled">This order was cancelled and will not be delivered.</p>
        <?php else: ?>
            <ol class="tracking-steps" aria-label="Order progress">
                <?php foreach ($steps as $index => $step): ?>
                    <?php
                    $stepClass = $index < $currentStep
                        ? 'is-complete'
                        : ($index === $currentStep ? 'is-current' : '');
                    ?>
                    <li class="<?= e($stepClass) ?>" <?= $index === $currentStep ? 'aria-current="step"' : '' ?>>
                        <span><?= e($step) ?></span>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>

        <?php if ($order['status'] !== 'Cancelled'): ?>
            <?php if ($order['status'] === 'Shipped'): ?>
                <section class="demo-courier-panel" aria-labelledby="demo-courier-title">
                    <p class="eyebrow">Courier location &middot; demo simulation</p>
                    <h3 id="demo-courier-title">Simulated delivery progress</h3>
                    <p class="muted">This looping animation is not a real courier or GPS reading. The route is illustrative and does not represent actual streets or distance.</p>
                    <div class="demo-courier-map">
                        <svg viewBox="0 0 640 280" role="img" aria-labelledby="demo-map-title demo-map-description">
                            <title id="demo-map-title">Illustrative simulated delivery route</title>
                            <desc id="demo-map-description">A simulated marker moves from the shop to your delivery address.</desc>
                            <rect width="640" height="280" rx="12" fill="#edf0e7"></rect>
                            <path class="demo-map-street" d="M-20 66 C120 102 152 6 292 43 S490 115 660 52"></path>
                            <path class="demo-map-street" d="M-20 190 C102 154 164 247 288 204 S465 157 660 222"></path>
                            <path class="demo-map-street" d="M162 -20 C197 62 126 116 171 300"></path>
                            <path class="demo-map-street" d="M420 -20 C378 66 492 132 444 300"></path>
                            <path class="demo-courier-route" data-demo-route d="M70 218 C174 218 150 112 273 132 S428 69 570 62"></path>
                            <circle cx="70" cy="218" r="13" class="demo-map-endpoint"></circle>
                            <circle cx="570" cy="62" r="13" class="demo-map-endpoint"></circle>
                            <circle cx="70" cy="218" r="5" class="demo-map-point"></circle>
                            <circle cx="570" cy="62" r="5" class="demo-map-point"></circle>
                            <circle cx="70" cy="218" r="11" class="demo-courier-marker" data-demo-courier></circle>
                            <text x="52" y="250" class="demo-map-label">Shop</text>
                            <text x="454" y="38" class="demo-map-label">Delivery address</text>
                        </svg>
                    </div>
                    <p class="demo-courier-live" data-demo-status role="status">Simulated location is moving along the illustrative route.</p>
                </section>
                <script>
                    (() => {
                        const route = document.querySelector('[data-demo-route]');
                        const courier = document.querySelector('[data-demo-courier]');
                        const status = document.querySelector('[data-demo-status]');
                        if (!route || !courier || !status || typeof route.getTotalLength !== 'function') {
                            return;
                        }

                        const routeLength = route.getTotalLength();
                        const duration = 90000;
                        const startedAt = Date.now();
                        let lastAnnouncedProgress = -1;
                        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

                        function updateCourier() {
                            const progress = reducedMotion
                                ? 1
                                : ((Date.now() - startedAt) % duration) / duration;
                            const point = route.getPointAtLength(routeLength * progress);
                            courier.setAttribute('cx', String(point.x));
                            courier.setAttribute('cy', String(point.y));

                            const progressBand = Math.floor(progress * 10);
                            if (progressBand !== lastAnnouncedProgress) {
                                status.textContent = `Simulated demo marker is ${Math.round(progress * 100)}% along the illustrative route.`;
                                lastAnnouncedProgress = progressBand;
                            }

                            if (!reducedMotion) {
                                window.requestAnimationFrame(updateCourier);
                            }
                        }

                        updateCourier();
                    })();
                </script>
            <?php endif; ?>
            <div class="tracking-map">
                <div>
                    <h3>Delivery destination</h3>
                    <p class="muted">Open directions to your saved delivery address in Google Maps. Your address is shared with Google only when you choose to open the map.</p>
                </div>
                <a
                    class="button button-dark"
                    href="https://www.google.com/maps/dir/?api=1&amp;destination=<?= e(rawurlencode((string) $order['delivery_address'])) ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                >Open delivery map</a>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
