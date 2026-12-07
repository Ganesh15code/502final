<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
start_secure_session();
require_admin();
send_security_headers();
require_once dirname(__DIR__) . '/includes/db.php';
require_once __DIR__ . '/admin_helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Method not allowed');
}

$rawProductId = $_POST['product_id'] ?? null;
$productId = is_string($rawProductId)
    ? filter_var($rawProductId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if (!verify_csrf_token($_POST['csrf_token'] ?? null) || $productId === false) {
    $_SESSION['_admin_error'] = 'We could not remove that product. Please try again.';
    header('Location: /admin/products.php', true, 303);
    exit;
}

$pdo = db();
$oldImageUrl = null;
$productWasDeleted = false;

try {
    $pdo->beginTransaction();

    $findProduct = $pdo->prepare(
        'SELECT id, name, image, is_active FROM products WHERE id = :id FOR UPDATE'
    );
    $findProduct->execute(['id' => $productId]);
    $product = $findProduct->fetch();

    if ($product === false) {
        admin_rollback($pdo, 'delete or hide product');
        http_response_code(404);
        require dirname(__DIR__) . '/public/404.php';
        exit;
    }

    $countOrderItems = $pdo->prepare(
        'SELECT COUNT(*) FROM order_items WHERE product_id = :product_id'
    );
    $countOrderItems->execute(['product_id' => $productId]);
    $hasOrders = (int) $countOrderItems->fetchColumn() > 0;
    $oldImageUrl = $product['image'];

    if ($hasOrders) {
        if (database_boolean_is_true($product['is_active'])) {
            $hideProduct = $pdo->prepare('UPDATE products SET is_active = FALSE WHERE id = :id');
            $hideProduct->execute(['id' => $productId]);
            admin_log_action($pdo, 'product.hidden', 'product', $productId, [
                'name' => $product['name'],
                'reason' => 'Product is referenced by an order.',
            ]);
        }

        $pdo->commit();
        $_SESSION['_admin_notice'] = 'This product has order history, so it was hidden instead of deleted.';
    } else {
        $deleteProduct = $pdo->prepare('DELETE FROM products WHERE id = :id');
        $deleteProduct->execute(['id' => $productId]);
        admin_log_action($pdo, 'product.deleted', 'product', $productId, [
            'name' => $product['name'],
        ]);
        $pdo->commit();
        $productWasDeleted = true;
        $_SESSION['_admin_notice'] = 'Product deleted.';
    }
} catch (Throwable $exception) {
    admin_rollback($pdo, 'delete or hide product');

    admin_log_failure('delete or hide product', $exception);
    $_SESSION['_admin_error'] = 'We could not remove that product. Please try again.';
}

if ($productWasDeleted) {
    try {
        admin_remove_product_image($oldImageUrl);
    } catch (Throwable $exception) {
        admin_log_failure('remove deleted product image', $exception);
        $_SESSION['_admin_error'] = 'The product was deleted, but its image could not be removed from Supabase Storage. Check the Vercel logs and Storage bucket.';
    }
}

header('Location: /admin/products.php', true, 303);
exit;
