<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_admin();

$totalProducts = (int) db()->query(
    'SELECT COUNT(*) FROM products WHERE is_active = 1'
)->fetchColumn();

$lowStockStatement = db()->prepare(
    'SELECT COUNT(*)
     FROM (
        SELECT p.id
        FROM products AS p
        LEFT JOIN product_variants AS v ON v.product_id = p.id
        WHERE p.is_active = 1
        GROUP BY p.id
        HAVING COALESCE(SUM(v.stock_quantity), 0) <= :threshold
     ) AS low_stock_products'
);
$lowStockStatement->execute(['threshold' => 5]);
$lowStockProducts = (int) $lowStockStatement->fetchColumn();

$recentOrders = db()->query(
    'SELECT order_number, customer_name, total_amount, status, created_at
     FROM orders
     ORDER BY created_at DESC, id DESC
     LIMIT 5'
)->fetchAll();

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>
<section class="admin-page-heading">
    <div>
        <p class="eyebrow">Store overview</p>
        <h1>Dashboard</h1>
        <p>Welcome, <?= e($_SESSION['admin_name'] ?? 'Administrator') ?>.</p>
    </div>
    <a class="button button-dark" href="<?= e(app_url('admin/orders/index.php')) ?>">View all orders</a>
</section>

<section class="dashboard-stats" aria-label="Store statistics">
    <article class="dashboard-stat">
        <span>Active products</span>
        <strong><?= e($totalProducts) ?></strong>
    </article>
    <article class="dashboard-stat">
        <span>Low-stock products <small>(5 or fewer)</small></span>
        <strong><?= e($lowStockProducts) ?></strong>
    </article>
    <article class="dashboard-stat">
        <span>Recent orders</span>
        <strong><?= e(count($recentOrders)) ?></strong>
    </article>
</section>

<section class="admin-panel">
    <div class="admin-panel-heading">
        <div>
            <p class="eyebrow">Latest activity</p>
            <h2>Recent orders</h2>
        </div>
    </div>

    <?php if ($recentOrders === []): ?>
        <p class="muted">No orders have been placed yet.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentOrders as $order): ?>
                        <?php $statusClass = strtolower(str_replace(' ', '-', (string) $order['status'])); ?>
                        <tr>
                            <td><?= e($order['order_number']) ?></td>
                            <td><?= e($order['customer_name']) ?></td>
                            <td>PHP <?= e(format_cents(money_to_cents((string) $order['total_amount']))) ?></td>
                            <td><span class="status-badge status-<?= e($statusClass) ?>"><?= e($order['status']) ?></span></td>
                            <td><?= e($order['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
