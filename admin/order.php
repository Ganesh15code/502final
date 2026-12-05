<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
start_secure_session();
require_admin();
send_security_headers();
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/shop.php';
require_once __DIR__ . '/admin_helpers.php';

$rawId = $_GET['id'] ?? null;
$orderId = is_string($rawId)
    ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if ($orderId === false) {
    http_response_code(404);
    require dirname(__DIR__) . '/public/404.php';
    exit;
}

$pdo = db();
$formError = null;
$notice = $_SESSION['_admin_notice'] ?? null;
unset($_SESSION['_admin_notice']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = $_POST['action'] ?? null;
    $statusInput = $_POST['status'] ?? null;

    if (
        !verify_csrf_token($_POST['csrf_token'] ?? null)
        || $action !== 'change_status'
        || !is_string($statusInput)
        || !in_array($statusInput, ADMIN_ORDER_STATUSES, true)
    ) {
        $formError = 'We could not update the order status. Choose a valid status and try again.';
    } else {
        try {
            $pdo->beginTransaction();
            $lockOrder = $pdo->prepare(
                'SELECT id, status FROM orders WHERE id = :id FOR UPDATE'
            );
            $lockOrder->execute(['id' => $orderId]);
            $lockedOrder = $lockOrder->fetch();

            if ($lockedOrder === false) {
                admin_rollback($pdo, 'change order status');
                http_response_code(404);
                require dirname(__DIR__) . '/public/404.php';
                exit;
            }

            $oldStatus = (string) $lockedOrder['status'];
            if ($oldStatus !== $statusInput) {
                $updateStatus = $pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
                $updateStatus->execute([
                    'status' => $statusInput,
                    'id' => $orderId,
                ]);
                admin_log_action($pdo, 'order.status_changed', 'order', $orderId, [
                    'from' => $oldStatus,
                    'to' => $statusInput,
                ]);
            }

            $pdo->commit();
            $_SESSION['_admin_notice'] = $oldStatus === $statusInput
                ? 'The order already has that status.'
                : 'Order status updated.';
            header('Location: /admin/order.php?id=' . $orderId, true, 303);
            exit;
        } catch (Throwable $exception) {
            admin_rollback($pdo, 'change order status');
            admin_log_failure('change order status', $exception);
            $formError = 'We could not update the order status. Please try again.';
        }
    }
}

$findOrder = $pdo->prepare(
    'SELECT o.id, o.user_id, o.created_at, o.status, o.total, o.shipping_address,
            u.name AS customer_name, u.email AS customer_email
     FROM orders o
     JOIN users u ON u.id = o.user_id
     WHERE o.id = :id
     LIMIT 1'
);
$findOrder->execute(['id' => $orderId]);
$order = $findOrder->fetch();

if ($order === false) {
    http_response_code(404);
    require dirname(__DIR__) . '/public/404.php';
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
$items = $findItems->fetchAll();
$currentStatus = (string) $order['status'];
$statusClass = in_array($currentStatus, ADMIN_ORDER_STATUSES, true) ? $currentStatus : 'unknown';

$pageTitle = 'Order #' . (string) $order['id'];
require __DIR__ . '/admin_header.php';
?>
<section class="admin-section" aria-labelledby="admin-order-heading">
    <div class="section-heading">
        <p class="hero__eyebrow">Order management</p>
        <h1 id="admin-order-heading">Order #<?= e((string) $order['id']) ?></h1>
    </div>

    <?php if (is_string($notice) && $notice !== ''): ?>
        <p class="form-success" role="status"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if ($formError !== null): ?>
        <p class="form-error" role="alert"><?= e($formError) ?></p>
    <?php endif; ?>

    <div class="admin-order-details">
        <section class="admin-order-card" aria-labelledby="customer-heading">
            <h2 id="customer-heading">Customer</h2>
            <p><strong><?= e($order['customer_name']) ?></strong></p>
            <p><a href="mailto:<?= e($order['customer_email']) ?>"><?= e($order['customer_email']) ?></a></p>
        </section>
        <section class="admin-order-card" aria-labelledby="order-status-heading">
            <h2 id="order-status-heading">Order status</h2>
            <p>
                <span class="status-badge status-badge--<?= e($statusClass) ?>">
                    <?= e(ucfirst($currentStatus)) ?>
                </span>
            </p>
            <p>Placed <?= e($order['created_at']) ?></p>
            <form action="/admin/order.php?id=<?= e((string) $orderId) ?>" method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="change_status">
                <div class="form-field">
                    <label for="status">Change status</label>
                    <select id="status" name="status" required>
                        <?php foreach (ADMIN_ORDER_STATUSES as $status): ?>
                            <option value="<?= e($status) ?>" <?= $currentStatus === $status ? 'selected' : '' ?>>
                                <?= e(ucfirst($status)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="button-link form-submit" type="submit">Save status</button>
            </form>
        </section>
        <section class="admin-order-card" aria-labelledby="shipping-heading">
            <h2 id="shipping-heading">Shipping address</h2>
            <p class="confirmation-address"><?= nl2br(e($order['shipping_address'])) ?></p>
        </section>
    </div>

    <section class="admin-section" aria-labelledby="admin-order-items-heading">
        <h2 id="admin-order-items-heading">Items</h2>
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
                    <?php foreach ($items as $item): ?>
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
        <a class="button-secondary" href="/admin/orders.php">Back to orders</a>
    </section>
</section>
<?php require __DIR__ . '/admin_footer.php'; ?>
