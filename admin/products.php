<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
start_secure_session();
require_admin();
send_security_headers();
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/shop.php';
require_once __DIR__ . '/admin_helpers.php';

$pdo = db();
$products = $pdo->query(
    'SELECT p.id, p.name, p.price, p.stock, p.image, p.is_active, c.name AS category_name
     FROM products p
     JOIN categories c ON c.id = p.category_id
     ORDER BY p.created_at DESC, p.id DESC'
)->fetchAll();
$notice = $_SESSION['_admin_notice'] ?? null;
$errorNotice = $_SESSION['_admin_error'] ?? null;
unset($_SESSION['_admin_notice']);
unset($_SESSION['_admin_error']);

$pageTitle = 'Products';
require __DIR__ . '/admin_header.php';
?>
<section class="admin-section" aria-labelledby="products-heading">
    <div class="section-heading admin-section-heading">
        <div>
            <p class="hero__eyebrow">Store inventory</p>
            <h1 id="products-heading">Products</h1>
        </div>
        <a class="button-link" href="/admin/product-form.php">Add product</a>
    </div>

    <?php if (is_string($notice) && $notice !== ''): ?>
        <p class="form-success" role="status"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if (is_string($errorNotice) && $errorNotice !== ''): ?>
        <p class="form-error" role="alert"><?= e($errorNotice) ?></p>
    <?php endif; ?>

    <?php if ($products === []): ?>
        <p class="empty-state">There are no products yet. Add one to get started.</p>
    <?php else: ?>
        <div class="order-table-wrap">
            <table class="order-table admin-products-table">
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">Category</th>
                        <th scope="col">Price</th>
                        <th scope="col">Stock</th>
                        <th scope="col">Visibility</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $productIndex => $product): ?>
                        <?php $isActive = database_boolean_is_true($product['is_active']); ?>
                        <tr>
                            <th scope="row" data-label="Product">
                                <span class="admin-product-summary">
                                    <img
                                        src="<?= e(product_image_source($product['image'])) ?>"
                                        alt="<?= e('Product image for ' . (string) $product['name']) ?>"
                                        width="80"
                                        height="60"
                                        loading="<?= $productIndex === 0 ? 'eager' : 'lazy' ?>"
                                    >
                                    <span><?= e($product['name']) ?></span>
                                </span>
                            </th>
                            <td data-label="Category"><?= e($product['category_name']) ?></td>
                            <td data-label="Price"><?= e(format_product_price($product['price'])) ?></td>
                            <td data-label="Stock"><?= e((string) $product['stock']) ?></td>
                            <td data-label="Visibility">
                                <span class="status-badge <?= $isActive ? 'status-badge--paid' : 'status-badge--cancelled' ?>">
                                    <?= $isActive ? 'Active' : 'Hidden' ?>
                                </span>
                            </td>
                            <td data-label="Actions">
                                <div class="admin-table-actions">
                                    <a class="button-secondary" href="/admin/product-form.php?id=<?= e((string) $product['id']) ?>">
                                        Edit
                                    </a>
                                    <form action="/admin/product-delete.php" method="post">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="product_id" value="<?= e((string) $product['id']) ?>">
                                        <button class="button-secondary button-secondary--remove" type="submit">
                                            Delete / hide
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/admin_footer.php'; ?>
