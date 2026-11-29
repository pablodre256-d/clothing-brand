<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/helpers.php';

require_admin();

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim(substr($_GET['q'], 0, 100)) : '';
$selectedStatus = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
$statuses = ['Pending', 'Paid', 'Processing', 'Shipped', 'Completed', 'Cancelled'];
if (!in_array($selectedStatus, $statuses, true)) {
    $selectedStatus = '';
}

$conditions = [];
$parameters = [];
if ($search !== '') {
    $conditions[] = '(o.order_number LIKE :search_number OR o.customer_name LIKE :search_name OR o.customer_email LIKE :search_email)';
    $searchValue = '%' . $search . '%';
    $parameters['search_number'] = $searchValue;
    $parameters['search_name'] = $searchValue;
    $parameters['search_email'] = $searchValue;
}
if ($selectedStatus !== '') {
    $conditions[] = 'o.status = :status';
    $parameters['status'] = $selectedStatus;
}

$sql = '
    SELECT o.id, o.order_number, o.customer_name, o.customer_email,
           o.total_amount, o.status, o.created_at,
           p.provider, p.status AS payment_status
    FROM orders AS o
    LEFT JOIN payments AS p ON p.order_id = o.id'
    . ($conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '')
    . ' ORDER BY o.created_at DESC, o.id DESC LIMIT 100';

$statement = db()->prepare($sql);
$statement->execute($parameters);
$orders = $statement->fetchAll();

$pageTitle = 'Orders';
require __DIR__ . '/../includes/header.php';
?>
<section class="admin-page-heading">
    <div>
        <p class="eyebrow">Fulfillment</p>
        <h1>Orders</h1>
    </div>
</section>

<form class="catalog-filters admin-order-filters" method="get" action="<?= e(app_url('admin/orders/index.php')) ?>">
    <label>
        <span>Search orders</span>
        <input type="search" name="q" value="<?= e($search) ?>" maxlength="100" placeholder="Order number, customer, or email">
    </label>
    <label>
        <span>Status</span>
        <select name="status">
            <option value="">All statuses</option>
            <?php foreach ($statuses as $status): ?>
                <option value="<?= e($status) ?>" <?= $selectedStatus === $status ? 'selected' : '' ?>><?= e($status) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button class="button button-dark" type="submit">Filter</button>
</form>

<section class="admin-panel">
    <?php if ($orders === []): ?>
        <p class="muted">No matching orders.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Total</th>
                        <th>Order status</th>
                        <th>Payment</th>
                        <th>Created</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <?php $statusClass = strtolower(str_replace(' ', '-', (string) $order['status'])); ?>
                        <tr>
                            <td><?= e($order['order_number']) ?></td>
                            <td>
                                <?= e($order['customer_name']) ?>
                                <small class="table-subtext"><?= e($order['customer_email']) ?></small>
                            </td>
                            <td>PHP <?= e(format_cents(money_to_cents((string) $order['total_amount']))) ?></td>
                            <td><span class="status-badge status-<?= e($statusClass) ?>"><?= e($order['status']) ?></span></td>
                            <td>
                                <?= e($order['provider'] ?? 'Unavailable') ?>
                                <small class="table-subtext"><?= e($order['payment_status'] ?? 'Unavailable') ?></small>
                            </td>
                            <td><?= e($order['created_at']) ?></td>
                            <td><a class="text-link" href="<?= e(app_url('admin/orders/view.php?id=' . (int) $order['id'])) ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (count($orders) === 100): ?>
            <p class="muted table-note">Showing the latest 100 matching orders.</p>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
