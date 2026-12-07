<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/shop.php';

start_secure_session();
send_security_headers();

$pageTitle = 'Shop | Everest Crate';
$perPage = 9;
$queryError = null;
$categorySlug = '';
$categoryName = null;
$searchInput = '';
$searchTerm = '';
$page = 1;

if (array_key_exists('category', $_GET)) {
    $rawCategory = $_GET['category'];

    if (
        !is_string($rawCategory)
        || strlen($rawCategory) > 120
        || ($rawCategory !== '' && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $rawCategory) !== 1)
    ) {
        $queryError = 'The category filter is invalid.';
        http_response_code(400);
    } else {
        $categorySlug = $rawCategory;
    }
}

if (array_key_exists('q', $_GET)) {
    $rawSearch = $_GET['q'];

    if (!is_string($rawSearch) || !is_valid_string_length($rawSearch, 0, 100)) {
        $queryError = 'Search terms must be 100 characters or fewer.';
        http_response_code(400);
    } else {
        $searchInput = $rawSearch;
        $searchTerm = trim($rawSearch);
    }
}

if (array_key_exists('page', $_GET)) {
    $rawPage = $_GET['page'];
    $pageValue = is_string($rawPage)
        && preg_match('/\A[1-9][0-9]*\z/', $rawPage) === 1
            ? filter_var($rawPage, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

    if ($pageValue === false) {
        $queryError = 'The page number is invalid.';
        http_response_code(400);
    } else {
        $page = $pageValue;
    }
}

$pdo = db();
$categories = $pdo->query(
    'SELECT id, name, slug FROM categories ORDER BY name'
)->fetchAll();
$categoryId = null;

if ($queryError === null && $categorySlug !== '') {
    $findCategory = $pdo->prepare('SELECT id, name FROM categories WHERE slug = :slug LIMIT 1');
    $findCategory->execute(['slug' => $categorySlug]);
    $selectedCategory = $findCategory->fetch();

    if ($selectedCategory === false) {
        $queryError = 'That category could not be found.';
        http_response_code(404);
    } else {
        $categoryId = (int) $selectedCategory['id'];
        $categoryName = $selectedCategory['name'];
    }
}

$products = [];
$totalProducts = 0;
$totalPages = 0;

if ($queryError === null) {
    $conditions = ['p.is_active = TRUE'];
    $parameters = [];

    if ($categoryId !== null) {
        $conditions[] = 'p.category_id = :category_id';
        $parameters['category_id'] = $categoryId;
    }

    if ($searchTerm !== '') {
        $conditions[] = '(p.name ILIKE :name_search OR p.description ILIKE :description_search)';
        $searchPattern = '%' . $searchTerm . '%';
        $parameters['name_search'] = $searchPattern;
        $parameters['description_search'] = $searchPattern;
    }

    $whereClause = ' WHERE ' . implode(' AND ', $conditions);
    $countProducts = $pdo->prepare('SELECT COUNT(*) FROM products p' . $whereClause);
    $countProducts->execute($parameters);
    $totalProducts = (int) $countProducts->fetchColumn();
    $totalPages = intdiv($totalProducts, $perPage) + ($totalProducts % $perPage === 0 ? 0 : 1);

    if ($page <= max(1, $totalPages)) {
        $offset = ($page - 1) * $perPage;
        $listProducts = $pdo->prepare(
            'SELECT p.id, p.name, p.description, p.price, p.stock, p.image, c.name AS category_name
             FROM products p
             JOIN categories c ON c.id = p.category_id'
             . $whereClause
             . ' ORDER BY p.created_at DESC, p.id DESC
                LIMIT :limit OFFSET :offset'
        );

        foreach ($parameters as $key => $value) {
            $listProducts->bindValue(
                ':' . $key,
                $value,
                is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
            );
        }

        $listProducts->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $listProducts->bindValue(':offset', $offset, PDO::PARAM_INT);
        $listProducts->execute();
        $products = $listProducts->fetchAll();
    }
}

$pageTitle = $categoryName === null
    ? 'Shop | Everest Crate'
    : $categoryName . ' | Everest Crate';
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="shop-section" aria-labelledby="shop-heading">
    <div class="section-heading">
        <p class="hero__eyebrow">Explore the collection</p>
        <h1 id="shop-heading"><?= $categoryName === null ? 'Shop all products' : e($categoryName) ?></h1>
    </div>

    <form class="shop-filters" action="/shop.php" method="get">
        <div class="form-field">
            <label for="category">Filter by category</label>
            <select id="category" name="category">
                <option value="">All categories</option>
                <?php foreach ($categories as $category): ?>
                    <option
                        value="<?= e($category['slug']) ?>"
                        <?= $categorySlug === $category['slug'] ? 'selected' : '' ?>
                    ><?= e($category['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-field">
            <label for="q">Search products</label>
            <input
                id="q"
                name="q"
                type="search"
                maxlength="100"
                value="<?= e($searchInput) ?>"
            >
        </div>
        <button class="button-link form-submit" type="submit">Search</button>
    </form>

    <?php if ($queryError !== null): ?>
        <p class="form-error" role="alert"><?= e($queryError) ?></p>
    <?php elseif ($products === []): ?>
        <?php if ($totalPages > 0 && $page > $totalPages): ?>
            <p class="empty-state">
                There are no products on this page.
                <?php
                $firstPageParameters = [];
                if ($categorySlug !== '') {
                    $firstPageParameters['category'] = $categorySlug;
                }
                if ($searchTerm !== '') {
                    $firstPageParameters['q'] = $searchTerm;
                }
                $firstPageUrl = '/shop.php' . ($firstPageParameters === []
                    ? ''
                    : '?' . http_build_query($firstPageParameters, '', '&', PHP_QUERY_RFC3986));
                ?>
                <a href="<?= e($firstPageUrl) ?>">Go to the first page</a>.
            </p>
        <?php else: ?>
            <p class="empty-state">No products match your search. Try another word or category.</p>
        <?php endif; ?>
    <?php else: ?>
        <p class="results-summary">
            <?= e((string) $totalProducts) ?> product<?= $totalProducts === 1 ? '' : 's' ?> found.
        </p>
        <div class="product-grid">
            <?php foreach ($products as $productIndex => $product): ?>
                <?php $inStock = (int) $product['stock'] > 0; ?>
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
                        <p class="product-card__category"><?= e($product['category_name']) ?></p>
                        <h2><a href="/product.php?id=<?= e((string) $product['id']) ?>"><?= e($product['name']) ?></a></h2>
                        <p class="product-card__price"><?= e(format_product_price($product['price'] ?? null)) ?></p>
                        <p class="stock-label <?= $inStock ? 'stock-label--available' : 'stock-label--unavailable' ?>">
                            <?= $inStock ? 'In stock' : 'Out of stock' ?>
                        </p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <?php
            $paginationParameters = [];
            if ($categorySlug !== '') {
                $paginationParameters['category'] = $categorySlug;
            }
            if ($searchTerm !== '') {
                $paginationParameters['q'] = $searchTerm;
            }
            $pageUrl = static function (int $pageNumber) use ($paginationParameters): string {
                return '/shop.php?' . http_build_query(
                    $paginationParameters + ['page' => $pageNumber],
                    '',
                    '&',
                    PHP_QUERY_RFC3986
                );
            };
            ?>
            <nav class="pagination" aria-label="Product pages">
                <?php if ($page > 1): ?>
                    <a href="<?= e($pageUrl($page - 1)) ?>" rel="prev">Previous page</a>
                <?php endif; ?>
                <span aria-current="page">Page <?= e((string) $page) ?> of <?= e((string) $totalPages) ?></span>
                <?php if ($page < $totalPages): ?>
                    <a href="<?= e($pageUrl($page + 1)) ?>" rel="next">Next page</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
