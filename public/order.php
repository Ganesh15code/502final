<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/shop.php';

start_secure_session();
require_login();
send_security_headers();

$rawId = $_GET['id'] ?? null;
$orderId = is_string($rawId)
    ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$userId = filter_var(
    $_SESSION['user_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($orderId === false || $userId === false) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$pdo = db();
$findOrder = $pdo->prepare(
    'SELECT id, total, status, shipping_address, created_at
     FROM orders
     WHERE id = :order_id AND user_id = :user_id
     LIMIT 1'
);
$findOrder->execute([
    'order_id' => $orderId,
    'user_id' => $userId,
]);
$order = $findOrder->fetch();

if ($order === false) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$findItems = $pdo->prepare(
    'SELECT oi.quantity, oi.unit_price, p.name
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     JOIN products p ON p.id = oi.product_id
     WHERE oi.order_id = :order_id AND o.user_id = :user_id
     ORDER BY oi.id'
);
$findItems->execute([
    'order_id' => $orderId,
    'user_id' => $userId,
]);
$orderItems = $findItems->fetchAll();

$status = (string) $order['status'];
$statusClass = in_array(
    $status,
    ['pending', 'paid', 'shipped', 'delivered', 'cancelled'],
    true
) ? $status : 'unknown';
$pageTitle = 'Order #' . (string) $order['id'] . ' | Everest Crate';
require dirname(__DIR__) . '/includes/header.php';
?>
<article class="order-detail-panel" aria-labelledby="order-heading">
    <p class="hero__eyebrow">Order details</p>
    <h1 id="order-heading">Order #<?= e((string) $order['id']) ?></h1>
    <p class="order-detail-meta">
        <span>Placed <?= e($order['created_at']) ?></span>
        <span class="status-badge status-badge--<?= e($statusClass) ?>"><?= e(ucfirst($status)) ?></span>
    </p>

    <h2>Items</h2>
    <div class="order-table-wrap">
        <table class="order-items-table">
            <thead>
                <tr>
                    <th scope="col">Product</th>
                    <th scope="col">Quantity</th>
                    <th scope="col">Unit price</th>
                    <th scope="col">Line total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orderItems as $item): ?>
                    <?php
                    $quantity = (int) $item['quantity'];
                    $unitPriceCents = product_price_cents($item['unit_price']);
                    ?>
                    <tr>
                        <th scope="row" data-label="Product"><?= e($item['name']) ?></th>
                        <td data-label="Quantity"><?= e((string) $quantity) ?></td>
                        <td data-label="Unit price"><?= e(format_money_cents($unitPriceCents)) ?></td>
                        <td data-label="Line total">
                            <?= e(format_money_cents($unitPriceCents * $quantity)) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <p class="order-detail-total">
        <strong>Order total</strong>
        <strong><?= e(format_product_price($order['total'])) ?></strong>
    </p>

    <h2>Shipping address</h2>
    <p class="confirmation-address"><?= nl2br(e($order['shipping_address'])) ?></p>
    <a class="button-secondary" href="/orders.php">Back to order history</a>
</article>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
