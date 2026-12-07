<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/shop.php';
require_once dirname(__DIR__) . '/includes/cart.php';

start_secure_session();
send_security_headers();

$pageTitle = 'Your cart | Everest Crate';
$pdo = db();
$cart = cart_contents();
$cartError = null;
$notice = $_SESSION['_cart_notice'] ?? null;
unset($_SESSION['_cart_notice']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = $_POST['action'] ?? null;
    $rawProductId = $_POST['product_id'] ?? null;
    $productId = is_string($rawProductId)
        ? filter_var($rawProductId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $cartError = 'We could not update your cart. Please try again.';
    } elseif (!is_string($action) || $productId === false) {
        $cartError = 'We could not update your cart. Check the product and quantity, then try again.';
    } elseif ($action === 'remove') {
        if (!array_key_exists($productId, $cart)) {
            $cartError = 'We could not update your cart. Check the product and quantity, then try again.';
        } else {
            unset($cart[$productId]);
            $_SESSION['cart'] = $cart;
            $_SESSION['_cart_notice'] = 'The item was removed from your cart.';
            header('Location: /cart.php', true, 303);
            exit;
        }
    } elseif ($action === 'add' || $action === 'update') {
        $rawQuantity = $_POST['quantity'] ?? null;
        $quantity = is_string($rawQuantity)
            ? filter_var(
                $rawQuantity,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 10]]
            )
            : false;

        if ($quantity === false) {
            $cartError = 'We could not update your cart. Check the product and quantity, then try again.';
        } elseif ($action === 'update' && !array_key_exists($productId, $cart)) {
            $cartError = 'We could not update your cart. Check the product and quantity, then try again.';
        } else {
            $findProduct = $pdo->prepare(
                'SELECT id, stock FROM products WHERE id = :id AND is_active = TRUE LIMIT 1'
            );
            $findProduct->execute(['id' => $productId]);
            $product = $findProduct->fetch();

            if ($product === false) {
                $cartError = 'We could not update your cart. Check the product and quantity, then try again.';
            } else {
                $stock = (int) $product['stock'];
                $newQuantity = $action === 'add'
                    ? ($cart[$productId] ?? 0) + $quantity
                    : $quantity;

                if ($stock < 1 || $newQuantity > min(10, $stock)) {
                    $cartError = 'We could not update your cart. Check the product and quantity, then try again.';
                } else {
                    $cart[$productId] = $newQuantity;
                    $_SESSION['cart'] = $cart;
                    $_SESSION['_cart_notice'] = $action === 'add'
                        ? 'The item was added to your cart.'
                        : 'Your cart was updated.';
                    header('Location: /cart.php', true, 303);
                    exit;
                }
            }
        }
    } else {
        $cartError = 'We could not update your cart. Check the product and quantity, then try again.';
    }
}

$cart = cart_contents();
$productsById = load_cart_products($pdo, $cart);
$missingProduct = false;

foreach ($cart as $productId => $quantity) {
    if (!isset($productsById[$productId])) {
        unset($cart[$productId]);
        $missingProduct = true;
    }
}

if ($missingProduct) {
    $_SESSION['cart'] = $cart;
    $notice = 'An unavailable item was removed from your cart.';
}

$grandTotalCents = cart_total_cents($cart, $productsById);

require dirname(__DIR__) . '/includes/header.php';
?>
<section class="shop-section" aria-labelledby="cart-heading">
    <div class="section-heading">
        <p class="hero__eyebrow">Your selection</p>
        <h1 id="cart-heading">Shopping cart</h1>
    </div>

    <?php if ($cartError !== null): ?>
        <p class="form-error" role="alert"><?= e($cartError) ?></p>
    <?php endif; ?>
    <?php if (is_string($notice) && $notice !== ''): ?>
        <p class="form-success" role="status"><?= e($notice) ?></p>
    <?php endif; ?>

    <?php if ($cart === []): ?>
        <p class="empty-state">
            Your cart is empty. <a href="/shop.php">Browse the shop</a> to find something you love.
        </p>
    <?php else: ?>
        <div class="cart-table-wrap">
            <table class="cart-table">
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">Unit price</th>
                        <th scope="col">Quantity</th>
                        <th scope="col">Line total</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $cartImageIndex = 0; ?>
                    <?php foreach ($cart as $productId => $quantity): ?>
                        <?php
                        $product = $productsById[$productId];
                        $stock = (int) $product['stock'];
                        $inStock = $stock > 0;
                        $unitPriceCents = product_price_cents($product['price']);
                        $lineTotalCents = $unitPriceCents * $quantity;
                        ?>
                        <tr>
                            <td data-label="Product">
                                <div class="cart-product">
                                    <img
                                        src="<?= e(product_image_source($product['image'] ?? null)) ?>"
                                        alt="<?= e('Product image for ' . (string) $product['name']) ?>"
                                        width="160"
                                        height="120"
                                        loading="<?= $cartImageIndex === 0 ? 'eager' : 'lazy' ?>"
                                    >
                                    <?php $cartImageIndex++; ?>
                                    <a href="/product.php?id=<?= e((string) $productId) ?>"><?= e($product['name']) ?></a>
                                    <?php if (!$inStock): ?>
                                        <span class="stock-label stock-label--unavailable">Out of stock</span>
                                    <?php elseif ($quantity > $stock): ?>
                                        <span class="field-error">Only <?= e((string) $stock) ?> currently in stock.</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td data-label="Unit price"><?= e(format_money_cents($unitPriceCents)) ?></td>
                            <td data-label="Quantity">
                                <form class="cart-quantity-form" action="/cart.php" method="post">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="product_id" value="<?= e((string) $productId) ?>">
                                    <label class="visually-hidden" for="quantity-<?= e((string) $productId) ?>">
                                        Quantity for <?= e($product['name']) ?>
                                    </label>
                                    <input
                                        id="quantity-<?= e((string) $productId) ?>"
                                        name="quantity"
                                        type="number"
                                        min="1"
                                        max="<?= e((string) min(10, max(1, $stock))) ?>"
                                        value="<?= e((string) $quantity) ?>"
                                        required
                                        <?= $inStock ? '' : 'disabled' ?>
                                    >
                                    <button class="button-secondary" type="submit" <?= $inStock ? '' : 'disabled' ?>>
                                        Update
                                    </button>
                                </form>
                            </td>
                            <td data-label="Line total"><?= e(format_money_cents($lineTotalCents)) ?></td>
                            <td data-label="Actions">
                                <form action="/cart.php" method="post">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="product_id" value="<?= e((string) $productId) ?>">
                                    <button class="button-secondary button-secondary--remove" type="submit">
                                        Remove
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="3" scope="row">Grand total</th>
                        <td colspan="2"><?= e(format_money_cents($grandTotalCents)) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div class="cart-actions">
            <a class="button-secondary" href="/shop.php">Continue shopping</a>
            <a class="button-link" href="/checkout.php">Proceed to checkout</a>
        </div>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
