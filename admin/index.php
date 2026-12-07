<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
start_secure_session();
require_admin();
send_security_headers();
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/shop.php';
require_once __DIR__ . '/admin_helpers.php';

$pdo = db();
$totalProducts = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
$lowStockProducts = (int) $pdo->query(
    'SELECT COUNT(*) FROM products WHERE stock < 5'
)->fetchColumn();
$totalOrders = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$pendingOrders = (int) $pdo->query(
    "SELECT COUNT(*) FROM orders WHERE status = 'pending'"
)->fetchColumn();
$revenueCentsValue = $pdo->query(
    "SELECT CAST(COALESCE(ROUND(SUM(total) * 100), 0) AS BIGINT)
     FROM orders
     WHERE status IN ('paid', 'shipped', 'delivered')"
)->fetchColumn();
$revenueCents = filter_var(
    $revenueCentsValue,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 0]]
);

if ($revenueCents === false) {
    throw new UnexpectedValueException('The revenue total is outside the supported display range.');
}

$recentOrders = $pdo->query(
    'SELECT o.id, o.created_at, o.status, o.total, u.name AS customer_name, u.email AS customer_email
     FROM orders o
     JOIN users u ON u.id = o.user_id
     ORDER BY o.created_at DESC, o.id DESC
     LIMIT 5'
)->fetchAll();

$pageTitle = 'Dashboard';
require __DIR__ . '/admin_header.php';
?>
<section class="admin-section" aria-labelledby="dashboard-heading">
    <div class="section-heading">
        <p class="hero__eyebrow">Store overview</p>
        <h1 id="dashboard-heading">Admin dashboard</h1>
    </div>

    <div class="admin-stat-grid">
        <article class="admin-stat-card">
            <h2>Total products</h2>
            <p><?= e((string) $totalProducts) ?></p>
            <a href="/admin/products.php">Manage products</a>
        </article>
        <article class="admin-stat-card">
            <h2>Low stock <span class="admin-stat-card__hint">(below 5)</span></h2>
            <p><?= e((string) $lowStockProducts) ?></p>
            <a href="/admin/products.php">Review stock</a>
        </article>
        <article class="admin-stat-card">
            <h2>Total orders</h2>
            <p><?= e((string) $totalOrders) ?></p>
            <a href="/admin/orders.php">View orders</a>
        </article>
        <article class="admin-stat-card">
            <h2>Pending orders</h2>
            <p><?= e((string) $pendingOrders) ?></p>
            <a href="/admin/orders.php?status=pending">Review pending</a>
        </article>
        <article class="admin-stat-card">
            <h2>Revenue <span class="admin-stat-card__hint">(paid and fulfilled)</span></h2>
            <p><?= e(format_money_cents($revenueCents)) ?></p>
            <span>Paid, shipped, and delivered orders</span>
        </article>
    </div>

    <section class="admin-section" aria-labelledby="recent-orders-heading">
        <div class="section-heading admin-section-heading">
            <h2 id="recent-orders-heading">Five most recent orders</h2>
            <a class="button-secondary" href="/admin/orders.php">All orders</a>
        </div>

        <?php if ($recentOrders === []): ?>
            <p class="empty-state">There are no orders yet.</p>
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
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentOrders as $order): ?>
                            <?php
                            $status = (string) $order['status'];
                            $statusClass = in_array(
                                $status,
                                ['pending', 'paid', 'shipped', 'delivered', 'cancelled'],
                                true
                            ) ? $status : 'unknown';
                            ?>
                            <tr>
                                <th scope="row" data-label="Order">
                                    <a href="/admin/order.php?id=<?= e((string) $order['id']) ?>">
                                        #<?= e((string) $order['id']) ?>
                                    </a>
                                </th>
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
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</section>
<?php require __DIR__ . '/admin_footer.php'; ?>
