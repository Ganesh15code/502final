<?php
declare(strict_types=1);

function cart_contents(): array
{
    start_secure_session();
    $storedCart = $_SESSION['cart'] ?? [];

    if (!is_array($storedCart)) {
        $_SESSION['cart'] = [];
        return [];
    }

    $cart = [];

    foreach ($storedCart as $productId => $quantity) {
        $validProductId = filter_var(
            $productId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $validQuantity = filter_var(
            $quantity,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 10]]
        );

        if ($validProductId !== false && $validQuantity !== false) {
            $cart[$validProductId] = $validQuantity;
        }
    }

    $_SESSION['cart'] = $cart;

    return $cart;
}

function cart_item_count(): int
{
    return array_sum(cart_contents());
}

function cart_total_cents(array $cart, array $productsById): int
{
    $totalCents = 0;

    foreach ($cart as $productId => $quantity) {
        if (
            !is_int($quantity)
            || $quantity < 1
            || $quantity > 10
            || !isset($productsById[$productId]['price'])
        ) {
            throw new InvalidArgumentException('The cart contains an invalid product or quantity.');
        }

        $totalCents += product_price_cents($productsById[$productId]['price']) * $quantity;
    }

    return $totalCents;
}

function load_cart_products(PDO $pdo, array $cart): array
{
    if ($cart === []) {
        return [];
    }

    $productIds = array_keys($cart);
    sort($productIds, SORT_NUMERIC);
    $placeholders = [];
    $parameters = [];

    foreach ($productIds as $index => $productId) {
        $placeholder = ':product_' . $index;
        $placeholders[] = $placeholder;
        $parameters[$placeholder] = $productId;
    }

    $statement = $pdo->prepare(
        'SELECT id, name, price, stock, image
         FROM products
         WHERE is_active = TRUE
           AND id IN (' . implode(', ', $placeholders) . ')'
    );

    foreach ($parameters as $placeholder => $productId) {
        $statement->bindValue($placeholder, $productId, PDO::PARAM_INT);
    }

    $statement->execute();
    $products = [];

    foreach ($statement->fetchAll() as $product) {
        $products[(int) $product['id']] = $product;
    }

    return $products;
}
