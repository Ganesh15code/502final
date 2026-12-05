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
     JOIN products p ON p.id = oi.product_id
     WHERE oi.order_id = :order_id
     ORDER BY oi.id'
);
$findItems->execute(['order_id' => $orderId]);
$orderItems = $findItems->fetchAll();

$pageTitle = 'Order confirmation | Everest Crate';
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="confirmation-panel" aria-labelledby="confirmation-heading">
    <p class="hero__eyebrow">Thank you for your order</p>
    <h1 id="confirmation-heading">Order #<?= e((string) $order['id']) ?> confirmed</h1>
    <p>
        Status: <strong><?= e(ucfirst((string) $order['status'])) ?></strong>
        <span aria-hidden="true"> · </span>
        Placed <?= e((string) $order['created_at']) ?>
    </p>

    <h2>Items</h2>
    <ul class="confirmation-items">
        <?php foreach ($orderItems as $item): ?>
            <?php
            $unitPriceCents = product_price_cents($item['unit_price']);
            $quantity = (int) $item['quantity'];
            ?>
            <li>
                <span><?= e($item['name']) ?> × <?= e((string) $quantity) ?></span>
                <span><?= e(format_money_cents($unitPriceCents * $quantity)) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>

    <p class="confirmation-total">
        <strong>Order total</strong>
        <strong><?= e(format_product_price($order['total'])) ?></strong>
    </p>

    <h2>Shipping address</h2>
    <p class="confirmation-address"><?= nl2br(e($order['shipping_address'])) ?></p>
    <a class="button-secondary" href="/shop.php">Continue shopping</a>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
