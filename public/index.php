<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/shop.php';

start_secure_session();
send_security_headers();

$pdo = db();
$categories = $pdo->query(
    'SELECT id, name, slug FROM categories ORDER BY name'
)->fetchAll();
$featuredProducts = $pdo->query(
    'SELECT id, name, price, image
     FROM products
     WHERE is_active = TRUE
     ORDER BY created_at DESC, id DESC
     LIMIT 6'
)->fetchAll();

$pageTitle = 'Everest Crate | Nepali and Himalayan Goods';
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="hero" aria-labelledby="welcome-heading">
    <p class="hero__eyebrow">From the Himalayas, with care</p>
    <h1 id="welcome-heading">Everest Crate</h1>
    <p>
        Discover thoughtful teas, spices, clothing, handicrafts, and gifts inspired by Nepal and the Himalayas.
    </p>
    <a class="button-link" href="/shop.php">Explore the shop</a>
</section>

<section class="shop-section" aria-labelledby="categories-heading">
    <div class="section-heading">
        <p class="hero__eyebrow">Explore</p>
        <h2 id="categories-heading">Shop by category</h2>
    </div>
    <?php if ($categories === []): ?>
        <p class="empty-state">Categories will appear here soon.</p>
    <?php else: ?>
        <div class="category-grid">
            <?php foreach ($categories as $category): ?>
                <?php
                $categoryUrl = '/shop.php?category=' . rawurlencode((string) $category['slug']);
                ?>
                <a class="category-card" href="<?= e($categoryUrl) ?>">
                    <span class="category-card__name"><?= e($category['name']) ?></span>
                    <span class="category-card__action">Browse category <span aria-hidden="true">&rarr;</span></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="shop-section" aria-labelledby="featured-heading">
    <div class="section-heading">
        <p class="hero__eyebrow">Handpicked for you</p>
        <h2 id="featured-heading">Featured products</h2>
    </div>
    <?php if ($featuredProducts === []): ?>
        <p class="empty-state">Products will appear here soon.</p>
    <?php else: ?>
        <div class="product-grid">
            <?php foreach ($featuredProducts as $productIndex => $product): ?>
                <article class="product-card">
                    <a class="product-card__image-link" href="/product.php?id=<?= e((string) $product['id']) ?>">
                        <img
                            class="product-card__image"
                            src="<?= e(product_image_source($product['image'] ?? null)) ?>"
                            alt="<?= e('Product image for ' . (string) $product['name']) ?>"
                            width="640"
                            height="480"
                            loading="<?= $productIndex === 0 ? 'eager' : 'lazy' ?>"
                        >
                    </a>
                    <div class="product-card__body">
                        <h3><a href="/product.php?id=<?= e((string) $product['id']) ?>"><?= e($product['name']) ?></a></h3>
                        <p class="product-card__price"><?= e(format_product_price($product['price'] ?? null)) ?></p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
