<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/shop.php';

start_secure_session();
require_login();
send_security_headers();

$userId = filter_var(
    $_SESSION['user_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$rawPage = $_GET['page'] ?? '1';
$maximumPage = intdiv(PHP_INT_MAX, 10) + 1;
$page = is_string($rawPage)
    ? filter_var(
        $rawPage,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => $maximumPage]]
    )
    : false;

if ($userId === false || $page === false) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$pdo = db();
$countOrders = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE user_id = :user_id');
$countOrders->execute(['user_id' => $userId]);
$orderCount = (int) $countOrders->fetchColumn();
$totalPages = max(1, (int) ceil($orderCount / 10));

if ($page > $totalPages) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$findOrders = $pdo->prepare(
    'SELECT id, created_at, status, total
     FROM orders
     WHERE user_id = :user_id
     ORDER BY created_at DESC, id DESC
     LIMIT :page_size OFFSET :offset'
);
$findOrders->bindValue(':user_id', $userId, PDO::PARAM_INT);
$findOrders->bindValue(':page_size', 10, PDO::PARAM_INT);
$findOrders->bindValue(':offset', ($page - 1) * 10, PDO::PARAM_INT);
$findOrders->execute();
$orders = $findOrders->fetchAll();

$pageTitle = 'My orders | Everest Crate';
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="shop-section" aria-labelledby="orders-heading">
    <div class="section-heading">
        <p class="hero__eyebrow">Your purchases</p>
        <h1 id="orders-heading">My orders</h1>
    </div>

    <?php if ($orders === []): ?>
        <p class="empty-state">
            You have no orders yet. <a href="/shop.php">Visit the shop</a> to find something special.
        </p>
    <?php else: ?>
        <div class="order-table-wrap">
            <table class="order-table">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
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
                        $statusClass = in_array(
                            $status,
                            ['pending', 'paid', 'shipped', 'delivered', 'cancelled'],
                            true
                        ) ? $status : 'unknown';
                        ?>
                        <tr>
                            <th scope="row" data-label="Order">#<?= e((string) $order['id']) ?></th>
                            <td data-label="Date"><?= e($order['created_at']) ?></td>
                            <td data-label="Status">
                                <span class="status-badge status-badge--<?= e($statusClass) ?>">
                                    <?= e(ucfirst($status)) ?>
                                </span>
                            </td>
                            <td data-label="Total"><?= e(format_product_price($order['total'])) ?></td>
                            <td data-label="Details">
                                <a href="/order.php?id=<?= e((string) $order['id']) ?>">View order</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Order history pages">
                <?php if ($page > 1): ?>
                    <a href="/orders.php?page=<?= e((string) ($page - 1)) ?>">Previous</a>
                <?php endif; ?>
                <span aria-current="page">Page <?= e((string) $page) ?> of <?= e((string) $totalPages) ?></span>
                <?php if ($page < $totalPages): ?>
                    <a href="/orders.php?page=<?= e((string) ($page + 1)) ?>">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
