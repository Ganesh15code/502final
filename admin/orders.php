<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
start_secure_session();
require_admin();
send_security_headers();
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/shop.php';
require_once __DIR__ . '/admin_helpers.php';

$statusFilter = '';
$filterError = null;
$rawStatus = $_GET['status'] ?? '';

if (
    !is_string($rawStatus)
    || ($rawStatus !== '' && !in_array($rawStatus, ADMIN_ORDER_STATUSES, true))
) {
    $filterError = 'Choose a valid order status filter.';
    http_response_code(400);
} else {
    $statusFilter = $rawStatus;
}

$orders = [];

if ($filterError === null) {
    $sql = 'SELECT o.id, o.created_at, o.status, o.total, u.name AS customer_name, u.email AS customer_email
            FROM orders o
            JOIN users u ON u.id = o.user_id';
    $parameters = [];

    if ($statusFilter !== '') {
        $sql .= ' WHERE o.status = :status';
        $parameters['status'] = $statusFilter;
    }

    $sql .= ' ORDER BY o.created_at DESC, o.id DESC';
    $findOrders = db()->prepare($sql);
    $findOrders->execute($parameters);
    $orders = $findOrders->fetchAll();
}

$pageTitle = 'Orders';
require __DIR__ . '/admin_header.php';
?>
<section class="admin-section" aria-labelledby="admin-orders-heading">
    <div class="section-heading">
        <p class="hero__eyebrow">Store fulfillment</p>
        <h1 id="admin-orders-heading">Orders</h1>
    </div>

    <form class="shop-filters admin-order-filter" action="/admin/orders.php" method="get">
        <div class="form-field">
            <label for="status">Filter by status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <?php foreach (ADMIN_ORDER_STATUSES as $status): ?>
                    <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                        <?= e(ucfirst($status)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="button-link form-submit" type="submit">Filter orders</button>
    </form>

    <?php if ($filterError !== null): ?>
        <p class="form-error" role="alert"><?= e($filterError) ?></p>
    <?php elseif ($orders === []): ?>
        <p class="empty-state">No orders match this filter.</p>
    <?php else: ?>
        <div class="order-table-wrap">
            <table class="order-table">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Customer</th>
                        <th scope="col">Date</th>
                        <th scope="col">Status</th>
                        <th scope="col">Total</th>
                        <th scope="col"><span class="visually-hidden">Details</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <?php
                        $status = (string) $order['status'];
                        $statusClass = in_array($status, ADMIN_ORDER_STATUSES, true) ? $status : 'unknown';
                        ?>
                        <tr>
                            <th scope="row" data-label="Order">#<?= e((string) $order['id']) ?></th>
                            <td data-label="Customer">
                                <?= e($order['customer_name']) ?><br>
                                <span class="field-hint"><?= e($order['customer_email']) ?></span>
                            </td>
                            <td data-label="Date"><?= e($order['created_at']) ?></td>
                            <td data-label="Status">
                                <span class="status-badge status-badge--<?= e($statusClass) ?>">
                                    <?= e(ucfirst($status)) ?>
                                </span>
                            </td>
                            <td data-label="Total"><?= e(format_product_price($order['total'])) ?></td>
                            <td data-label="Details">
                                <a href="/admin/order.php?id=<?= e((string) $order['id']) ?>">View order</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/admin_footer.php'; ?>
