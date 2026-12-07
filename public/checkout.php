<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/shop.php';
require_once dirname(__DIR__) . '/includes/cart.php';
require_once dirname(__DIR__) . '/includes/checkout.php';

start_secure_session();
require_login('/checkout.php');
send_security_headers();

$pageTitle = 'Checkout | Everest Crate';
$pdo = db();
$cart = cart_contents();
$productsById = load_cart_products($pdo, $cart);
$cartChanged = false;

foreach ($cart as $productId => $quantity) {
    if (!isset($productsById[$productId])) {
        unset($cart[$productId]);
        $cartChanged = true;
    }
}

if ($cartChanged) {
    $_SESSION['cart'] = $cart;
    $productsById = load_cart_products($pdo, $cart);
}

$fullName = is_string($_SESSION['user_name'] ?? null) ? $_SESSION['user_name'] : '';
$shippingAddress = '';
$phone = '';
$fieldErrors = [];
$checkoutError = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $nameInput = $_POST['full_name'] ?? null;
    $addressInput = $_POST['shipping_address'] ?? null;
    $phoneInput = $_POST['phone'] ?? null;
    $cardNumberInput = $_POST['mock_card_number'] ?? null;
    $cardExpiryInput = $_POST['mock_card_expiry'] ?? null;
    $cardCodeInput = $_POST['mock_card_code'] ?? null;
    unset($_POST['mock_card_number'], $_POST['mock_card_expiry'], $_POST['mock_card_code']);

    $fullName = is_string($nameInput) ? trim($nameInput) : '';
    $shippingAddress = is_string($addressInput) ? trim($addressInput) : '';
    $phone = is_string($phoneInput) ? trim($phoneInput) : '';
    $cardNumber = is_string($cardNumberInput) ? trim($cardNumberInput) : null;
    $cardExpiry = is_string($cardExpiryInput) ? $cardExpiryInput : null;
    $cardCode = is_string($cardCodeInput) ? $cardCodeInput : null;

    if (request_exceeds_rate_limit($pdo, 'checkout')) {
        http_response_code(429);
        $checkoutError = 'Too many checkout attempts. Please wait before trying again.';
    } elseif (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $checkoutError = 'We could not complete checkout. Please review your cart and try again.';
    } else {
        if (!is_valid_string_length($fullName, 2, 120)) {
            $fieldErrors['full_name'] = 'Enter your full name (2 to 120 characters).';
        }

        if (
            !is_valid_string_length($shippingAddress, 8, 500)
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $shippingAddress) === 1
        ) {
            $fieldErrors['shipping_address'] = 'Enter a shipping address (8 to 500 characters).';
        }

        if (!is_valid_checkout_phone($phone)) {
            $fieldErrors['phone'] = 'Enter a valid phone number with 7 to 15 digits.';
        }

        if (!is_valid_mock_card_number($cardNumber)) {
            $fieldErrors['mock_card_number'] = 'Enter a valid test card number.';
        }

        if (!is_valid_mock_card_expiry($cardExpiry)) {
            $fieldErrors['mock_card_expiry'] = 'Enter a valid expiry month that has not passed.';
        }

        if (!is_string($cardCode) || preg_match('/\A[0-9]{3,4}\z/', $cardCode) !== 1) {
            $fieldErrors['mock_card_code'] = 'Enter a 3 or 4 digit test security code.';
        }

        unset(
            $cardNumber,
            $cardExpiry,
            $cardCode,
            $cardNumberInput,
            $cardExpiryInput,
            $cardCodeInput
        );

        if ($cart === []) {
            $checkoutError = 'Your cart is empty. Add items before checking out.';
        } elseif ($fieldErrors === []) {
            $userId = filter_var(
                $_SESSION['user_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($userId === false) {
                throw new RuntimeException('An authenticated checkout requires a valid user ID.');
            }

            try {
                $pdo->beginTransaction();

                $productIds = array_keys($cart);
                sort($productIds, SORT_NUMERIC);
                $placeholders = [];
                $parameters = [];

                foreach ($productIds as $index => $productId) {
                    $placeholder = ':product_' . $index;
                    $placeholders[] = $placeholder;
                    $parameters[$placeholder] = $productId;
                }

                $lockProducts = $pdo->prepare(
                    'SELECT id, name, price, stock
                     FROM products
                     WHERE is_active = TRUE
                       AND id IN (' . implode(', ', $placeholders) . ')
                     ORDER BY id
                     FOR UPDATE'
                );
                foreach ($parameters as $placeholder => $productId) {
                    $lockProducts->bindValue($placeholder, $productId, PDO::PARAM_INT);
                }
                $lockProducts->execute();

                $lockedProducts = [];
                foreach ($lockProducts->fetchAll() as $product) {
                    $lockedProducts[(int) $product['id']] = $product;
                }

                if (count($lockedProducts) !== count($cart)) {
                    throw new RuntimeException('A cart product is no longer available.');
                }

                foreach ($cart as $productId => $quantity) {
                    if (!isset($lockedProducts[$productId])) {
                        throw new RuntimeException('A cart product is no longer available.');
                    }

                    if ((int) $lockedProducts[$productId]['stock'] < $quantity) {
                        throw new RuntimeException('Insufficient stock for product ' . $productId . '.');
                    }
                }

                $totalCents = cart_total_cents($cart, $lockedProducts);
                if ($totalCents > 9999999999) {
                    throw new RuntimeException('The order total exceeds the supported amount.');
                }

                $storedShippingAddress = $fullName . "\n" . $shippingAddress . "\nPhone: " . $phone;
                $insertOrder = $pdo->prepare(
                    'INSERT INTO orders (user_id, total, status, shipping_address)
                     VALUES (:user_id, :total, :status, :shipping_address)
                     RETURNING id'
                );
                $insertOrder->execute([
                    'user_id' => $userId,
                    'total' => sprintf('%d.%02d', intdiv($totalCents, 100), $totalCents % 100),
                    'status' => 'pending',
                    'shipping_address' => $storedShippingAddress,
                ]);
                $orderId = filter_var(
                    $insertOrder->fetchColumn(),
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 1]]
                );

                if ($orderId === false) {
                    throw new RuntimeException('The saved order did not return a valid order ID.');
                }

                $insertItem = $pdo->prepare(
                    'INSERT INTO order_items (order_id, product_id, quantity, unit_price)
                     VALUES (:order_id, :product_id, :quantity, :unit_price)'
                );
                $decreaseStock = $pdo->prepare(
                    'UPDATE products
                     SET stock = stock - :decrease_by
                     WHERE id = :id AND stock >= :minimum_stock'
                );

                foreach ($cart as $productId => $quantity) {
                    $unitPriceCents = product_price_cents($lockedProducts[$productId]['price']);
                    $insertItem->execute([
                        'order_id' => $orderId,
                        'product_id' => $productId,
                        'quantity' => $quantity,
                        'unit_price' => sprintf(
                            '%d.%02d',
                            intdiv($unitPriceCents, 100),
                            $unitPriceCents % 100
                        ),
                    ]);

                    $decreaseStock->execute([
                        'decrease_by' => $quantity,
                        'id' => $productId,
                        'minimum_stock' => $quantity,
                    ]);

                    if ($decreaseStock->rowCount() !== 1) {
                        throw new RuntimeException('Stock changed while saving order ' . $orderId . '.');
                    }
                }

                $pdo->commit();
                $_SESSION['cart'] = [];
                unset($_SESSION['_cart_notice']);
                header('Location: /order-confirmation.php?id=' . $orderId, true, 303);
                exit;
            } catch (Throwable $exception) {
                $rollbackException = null;
                if ($pdo->inTransaction()) {
                    try {
                        $pdo->rollBack();
                    } catch (Throwable $caughtRollbackException) {
                        $rollbackException = $caughtRollbackException;
                    }
                }

                error_log(
                    'Checkout transaction failed for user ' . $userId . ': '
                    . get_class($exception) . ': ' . $exception->getMessage()
                );
                if ($rollbackException instanceof Throwable) {
                    error_log(
                        'Checkout rollback failed for user ' . $userId . ': '
                        . get_class($rollbackException) . ': ' . $rollbackException->getMessage()
                    );
                }
                $checkoutError = 'We could not complete checkout. Please review your cart and try again.';
            }
        }
    }
}

$grandTotalCents = cart_total_cents($cart, $productsById);

require dirname(__DIR__) . '/includes/header.php';
?>
<section class="shop-section" aria-labelledby="checkout-heading">
    <div class="section-heading">
        <p class="hero__eyebrow">Almost there</p>
        <h1 id="checkout-heading">Checkout</h1>
    </div>

    <?php if ($checkoutError !== null): ?>
        <p class="form-error" role="alert"><?= e($checkoutError) ?></p>
    <?php endif; ?>

    <?php if ($cart === []): ?>
        <p class="empty-state">
            Your cart is empty. <a href="/shop.php">Browse the shop</a> to add products before checkout.
        </p>
    <?php else: ?>
        <div class="checkout-layout">
            <section class="checkout-summary" aria-labelledby="checkout-summary-heading">
                <h2 id="checkout-summary-heading">Order summary</h2>
                <ul class="checkout-summary__items">
                    <?php foreach ($cart as $productId => $quantity): ?>
                        <?php if (isset($productsById[$productId])): ?>
                            <?php
                            $product = $productsById[$productId];
                            $unitPriceCents = product_price_cents($product['price']);
                            ?>
                            <li>
                                <span><?= e($product['name']) ?> × <?= e((string) $quantity) ?></span>
                                <span><?= e(format_money_cents($unitPriceCents * $quantity)) ?></span>
                            </li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
                <p class="checkout-summary__total">
                    <strong>Total</strong>
                    <strong><?= e(format_money_cents($grandTotalCents)) ?></strong>
                </p>
            </section>

            <section class="form-panel checkout-form-panel" aria-labelledby="shipping-heading">
                <h2 id="shipping-heading">Shipping and mock payment</h2>
                <p class="field-hint">
                    This is a mock payment form. Use test details only; never enter real card information.
                    Card details are not saved.
                </p>

                <form action="/checkout.php" method="post" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div class="form-field">
                        <label for="full-name">Full name</label>
                        <input
                            id="full-name"
                            name="full_name"
                            type="text"
                            autocomplete="name"
                            minlength="2"
                            maxlength="120"
                            required
                            value="<?= e($fullName) ?>"
                            <?= isset($fieldErrors['full_name']) ? 'aria-invalid="true" aria-describedby="full-name-error"' : '' ?>
                        >
                        <?php if (isset($fieldErrors['full_name'])): ?>
                            <p class="field-error" id="full-name-error"><?= e($fieldErrors['full_name']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="form-field">
                        <label for="shipping-address">Shipping address</label>
                        <textarea
                            id="shipping-address"
                            name="shipping_address"
                            rows="4"
                            minlength="8"
                            maxlength="500"
                            autocomplete="street-address"
                            required
                            <?= isset($fieldErrors['shipping_address']) ? 'aria-invalid="true" aria-describedby="shipping-address-error"' : '' ?>
                        ><?= e($shippingAddress) ?></textarea>
                        <?php if (isset($fieldErrors['shipping_address'])): ?>
                            <p class="field-error" id="shipping-address-error"><?= e($fieldErrors['shipping_address']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="form-field">
                        <label for="phone">Phone number</label>
                        <input
                            id="phone"
                            name="phone"
                            type="tel"
                            inputmode="tel"
                            autocomplete="tel"
                            maxlength="25"
                            required
                            value="<?= e($phone) ?>"
                            <?= isset($fieldErrors['phone']) ? 'aria-invalid="true" aria-describedby="phone-error"' : '' ?>
                        >
                        <?php if (isset($fieldErrors['phone'])): ?>
                            <p class="field-error" id="phone-error"><?= e($fieldErrors['phone']) ?></p>
                        <?php endif; ?>
                    </div>

                    <fieldset class="mock-payment-fields">
                        <legend>Mock payment details</legend>
                        <p class="field-hint">Test card number: 4242 4242 4242 4242</p>

                        <div class="form-field">
                            <label for="mock-card-number">Test card number</label>
                            <input
                                id="mock-card-number"
                                name="mock_card_number"
                                type="text"
                                inputmode="numeric"
                                autocomplete="off"
                                maxlength="23"
                                required
                                <?= isset($fieldErrors['mock_card_number']) ? 'aria-invalid="true" aria-describedby="mock-card-number-error"' : '' ?>
                            >
                            <?php if (isset($fieldErrors['mock_card_number'])): ?>
                                <p class="field-error" id="mock-card-number-error"><?= e($fieldErrors['mock_card_number']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="mock-payment-fields__row">
                            <div class="form-field">
                                <label for="mock-card-expiry">Expiry month</label>
                                <input
                                    id="mock-card-expiry"
                                    name="mock_card_expiry"
                                    type="month"
                                    autocomplete="off"
                                    required
                                    <?= isset($fieldErrors['mock_card_expiry']) ? 'aria-invalid="true" aria-describedby="mock-card-expiry-error"' : '' ?>
                                >
                                <?php if (isset($fieldErrors['mock_card_expiry'])): ?>
                                    <p class="field-error" id="mock-card-expiry-error"><?= e($fieldErrors['mock_card_expiry']) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="form-field">
                                <label for="mock-card-code">Test security code</label>
                                <input
                                    id="mock-card-code"
                                    name="mock_card_code"
                                    type="password"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    minlength="3"
                                    maxlength="4"
                                    required
                                    <?= isset($fieldErrors['mock_card_code']) ? 'aria-invalid="true" aria-describedby="mock-card-code-error"' : '' ?>
                                >
                                <?php if (isset($fieldErrors['mock_card_code'])): ?>
                                    <p class="field-error" id="mock-card-code-error"><?= e($fieldErrors['mock_card_code']) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </fieldset>

                    <button class="button-link form-submit" type="submit">Place order</button>
                </form>
            </section>
        </div>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
