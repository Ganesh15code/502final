<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/shop.php';

start_secure_session();
send_security_headers();

$rawId = $_GET['id'] ?? null;
$productId = is_string($rawId)
    ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if ($productId === false) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$findProduct = db()->prepare(
    'SELECT p.id, p.name, p.description, p.price, p.stock, p.image, c.name AS category_name, c.slug AS category_slug
     FROM products p
     JOIN categories c ON c.id = p.category_id
     WHERE p.id = :id AND p.is_active = TRUE
     LIMIT 1'
);
$findProduct->execute(['id' => $productId]);
$product = $findProduct->fetch();

if ($product === false) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$inStock = (int) $product['stock'] > 0;
$pageTitle = (string) $product['name'] . ' | Everest Crate';
require dirname(__DIR__) . '/includes/header.php';
?>
<article class="product-detail" aria-labelledby="product-heading">
    <img
        class="product-detail__image"
        src="<?= e(product_image_source($product['image'] ?? null)) ?>"
        alt="<?= e('Product image for ' . (string) $product['name']) ?>"
        width="800"
        height="600"
        loading="eager"
    >
    <div class="product-detail__content">
        <p class="product-card__category">
            <a href="<?= e('/shop.php?category=' . rawurlencode((string) $product['category_slug'])) ?>">
                <?= e($product['category_name']) ?>
            </a>
        </p>
        <h1 id="product-heading"><?= e($product['name']) ?></h1>
        <p class="product-detail__price"><?= e(format_product_price($product['price'] ?? null)) ?></p>
        <p class="stock-label <?= $inStock ? 'stock-label--available' : 'stock-label--unavailable' ?>">
            <?= $inStock ? 'In stock' : 'Out of stock' ?>
        </p>
        <p class="product-detail__description"><?= e($product['description']) ?></p>

        <form class="add-to-cart-form" action="/cart.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="product_id" value="<?= e((string) $product['id']) ?>">
            <div class="form-field">
                <label for="quantity">Quantity</label>
                <input
                    id="quantity"
                    name="quantity"
                    type="number"
                    min="1"
                    max="<?= e((string) min(10, max(1, (int) $product['stock']))) ?>"
                    value="1"
                    required
                    <?= $inStock ? '' : 'disabled' ?>
                >
            </div>
            <button class="button-link form-submit" type="submit" <?= $inStock ? '' : 'disabled' ?>>
                Add to cart
            </button>
        </form>
    </div>
</article>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
