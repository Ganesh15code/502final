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
$rawId = $_GET['id'] ?? null;
$productId = null;
$existingProduct = null;

if ($rawId !== null) {
    $productId = is_string($rawId)
        ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;

    if ($productId === false) {
        http_response_code(404);
        require dirname(__DIR__) . '/public/404.php';
        exit;
    }

    $findProduct = $pdo->prepare(
        'SELECT id, name, category_id, description, price, stock, image, is_active
         FROM products
         WHERE id = :id
         LIMIT 1'
    );
    $findProduct->execute(['id' => $productId]);
    $existingProduct = $findProduct->fetch();

    if ($existingProduct === false) {
        http_response_code(404);
        require dirname(__DIR__) . '/public/404.php';
        exit;
    }
}

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$name = is_array($existingProduct) ? (string) $existingProduct['name'] : '';
$categoryId = is_array($existingProduct) ? (string) $existingProduct['category_id'] : '';
$description = is_array($existingProduct) ? (string) $existingProduct['description'] : '';
$price = is_array($existingProduct) ? (string) $existingProduct['price'] : '';
$stock = is_array($existingProduct) ? (string) $existingProduct['stock'] : '0';
$imageUrl = is_array($existingProduct) && is_string($existingProduct['image'])
    ? $existingProduct['image']
    : null;
$isActive = !is_array($existingProduct) || database_boolean_is_true($existingProduct['is_active']);
$errors = [];
$formError = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $nameInput = $_POST['name'] ?? null;
    $categoryInput = $_POST['category_id'] ?? null;
    $descriptionInput = $_POST['description'] ?? null;
    $priceInput = $_POST['price'] ?? null;
    $stockInput = $_POST['stock'] ?? null;
    $activeInput = $_POST['is_active'] ?? '0';

    $name = is_string($nameInput) ? trim($nameInput) : '';
    $categoryId = is_string($categoryInput) ? $categoryInput : '';
    $description = is_string($descriptionInput) ? trim($descriptionInput) : '';
    $price = is_string($priceInput) ? trim($priceInput) : '';
    $stock = is_string($stockInput) ? $stockInput : '';

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $formError = 'We could not save the product. Please review the form and try again.';
    } else {
        if (!is_valid_string_length($name, 2, 100)) {
            $errors['name'] = 'Enter a product name between 2 and 100 characters.';
        }

        if (!is_valid_string_length($description, 0, 5000)) {
            $errors['description'] = 'Description must be 5,000 characters or fewer.';
        }

        $categoryValue = is_string($categoryInput)
            ? filter_var($categoryInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($categoryValue === false) {
            $errors['category_id'] = 'Choose a valid category.';
        } else {
            $findCategory = $pdo->prepare('SELECT id FROM categories WHERE id = :id LIMIT 1');
            $findCategory->execute(['id' => $categoryValue]);
            if ($findCategory->fetch() === false) {
                $errors['category_id'] = 'Choose a valid category.';
            } else {
                $categoryId = (string) $categoryValue;
            }
        }

        $priceCents = false;
        if (
            !is_string($priceInput)
            || preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $price) !== 1
        ) {
            $errors['price'] = 'Enter a price greater than zero with up to two decimal places.';
        } else {
            $priceCents = product_price_cents($price);
            if ($priceCents < 1) {
                $errors['price'] = 'Price must be greater than zero.';
            }
        }

        $stockValue = is_string($stockInput)
            ? filter_var(
                $stockInput,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0, 'max_range' => 2147483647]]
            )
            : false;
        if ($stockValue === false) {
            $errors['stock'] = 'Enter a whole-number stock amount of zero or more.';
        } else {
            $stock = (string) $stockValue;
        }

        if (!is_string($activeInput) || !in_array($activeInput, ['0', '1'], true)) {
            $errors['is_active'] = 'Choose whether the product is active.';
        } else {
            $isActive = $activeInput === '1';
        }

        $uploadError = null;
        $temporaryImagePath = null;
        $imageExtension = null;
        $imageMimeType = null;
        $upload = $_FILES['image'] ?? null;

        if ($upload !== null && !is_array($upload)) {
            $errors['image'] = 'We could not read that image upload.';
            $uploadError = 'The uploaded image data was malformed.';
        } elseif (is_array($upload)) {
            $uploadStatus = $upload['error'] ?? null;

            if (!is_int($uploadStatus)) {
                $errors['image'] = 'We could not read that image upload.';
                $uploadError = 'The upload error code was malformed.';
            } elseif ($uploadStatus === UPLOAD_ERR_INI_SIZE || $uploadStatus === UPLOAD_ERR_FORM_SIZE) {
                $errors['image'] = 'Choose a JPG, PNG, or WebP image no larger than 2 MB.';
                $uploadError = 'The uploaded image exceeded the allowed size.';
            } elseif ($uploadStatus !== UPLOAD_ERR_NO_FILE && $uploadStatus !== UPLOAD_ERR_OK) {
                $errors['image'] = 'We could not receive that image. Please try another file.';
                $uploadError = 'The image upload did not complete successfully.';
            } elseif ($uploadStatus === UPLOAD_ERR_OK) {
                $temporaryPath = $upload['tmp_name'] ?? null;
                $reportedSize = $upload['size'] ?? null;

                if (
                    !is_string($temporaryPath)
                    || !is_int($reportedSize)
                    || $reportedSize < 1
                    || $reportedSize > 2097152
                    || !is_uploaded_file($temporaryPath)
                ) {
                    $errors['image'] = 'Choose a JPG, PNG, or WebP image no larger than 2 MB.';
                    $uploadError = 'The image upload failed its size or upload-origin check.';
                } else {
                    $actualSize = filesize($temporaryPath);
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $detectedMime = $finfo->file($temporaryPath);
                    $imageInfo = getimagesize($temporaryPath);
                    $allowedMimeTypes = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp',
                    ];

                    if (
                        !is_int($actualSize)
                        || $actualSize < 1
                        || $actualSize > 2097152
                        || !is_string($detectedMime)
                        || !isset($allowedMimeTypes[$detectedMime])
                        || !is_array($imageInfo)
                        || ($imageInfo['mime'] ?? null) !== $detectedMime
                    ) {
                        $errors['image'] = 'Choose a valid JPG, PNG, or WebP image no larger than 2 MB.';
                        $uploadError = 'The uploaded file was not a supported image.';
                    } else {
                        $temporaryImagePath = $temporaryPath;
                        $imageExtension = $allowedMimeTypes[$detectedMime];
                        $imageMimeType = $detectedMime;
                    }
                }
            }
        }

        if ($uploadError !== null) {
            admin_log_failure('product image upload validation', new RuntimeException($uploadError));
        }

        if ($errors === []) {
            $newImageUrl = $imageUrl;
            $newImageWasUploaded = false;

            try {
                if (
                    $temporaryImagePath !== null
                    && $imageExtension !== null
                    && $imageMimeType !== null
                ) {
                    $fileName = bin2hex(random_bytes(16)) . '.' . $imageExtension;
                    $newImageUrl = supabase_storage_upload_image(
                        $temporaryImagePath,
                        $fileName,
                        $imageMimeType
                    );
                    $newImageWasUploaded = true;
                }

                $priceForDatabase = sprintf('%d.%02d', intdiv($priceCents, 100), $priceCents % 100);
                $pdo->beginTransaction();

                if ($productId !== null) {
                    $lockProduct = $pdo->prepare(
                        'SELECT image FROM products WHERE id = :id FOR UPDATE'
                    );
                    $lockProduct->execute(['id' => $productId]);
                    $lockedProduct = $lockProduct->fetch();

                    if ($lockedProduct === false) {
                        throw new RuntimeException('The product being edited no longer exists.');
                    }

                    $oldImageUrl = $lockedProduct['image'];
                    if ($temporaryImagePath === null) {
                        $newImageUrl = is_string($oldImageUrl) ? $oldImageUrl : null;
                    }

                    $saveProduct = $pdo->prepare(
                        'UPDATE products
                         SET category_id = :category_id, name = :name, description = :description,
                             price = :price, stock = :stock, image = :image, is_active = :is_active
                         WHERE id = :id'
                    );
                    $saveProduct->execute([
                        'category_id' => $categoryValue,
                        'name' => $name,
                        'description' => $description,
                        'price' => $priceForDatabase,
                        'stock' => $stockValue,
                        'image' => $newImageUrl,
                        'is_active' => $isActive ? 'true' : 'false',
                        'id' => $productId,
                    ]);
                    admin_log_action($pdo, 'product.updated', 'product', $productId, [
                        'name' => $name,
                        'is_active' => $isActive,
                        'image_replaced' => $temporaryImagePath !== null,
                    ]);
                } else {
                    $oldImageUrl = null;
                    $insertProduct = $pdo->prepare(
                        'INSERT INTO products
                            (category_id, name, description, price, stock, image, is_active)
                         VALUES
                            (:category_id, :name, :description, :price, :stock, :image, :is_active)
                         RETURNING id'
                    );
                    $insertProduct->execute([
                        'category_id' => $categoryValue,
                        'name' => $name,
                        'description' => $description,
                        'price' => $priceForDatabase,
                        'stock' => $stockValue,
                        'image' => $newImageUrl,
                        'is_active' => $isActive ? 'true' : 'false',
                    ]);
                    $newProductId = filter_var(
                        $insertProduct->fetchColumn(),
                        FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 1]]
                    );

                    if ($newProductId === false) {
                        throw new RuntimeException('The new product did not return a valid ID.');
                    }

                    admin_log_action($pdo, 'product.created', 'product', $newProductId, [
                        'name' => $name,
                        'is_active' => $isActive,
                        'image_added' => $temporaryImagePath !== null,
                    ]);
                }

                $pdo->commit();
            } catch (Throwable $exception) {
                admin_rollback($pdo, 'save product');

                if ($newImageWasUploaded && is_string($newImageUrl)) {
                    try {
                        admin_remove_product_image($newImageUrl);
                    } catch (Throwable $cleanupException) {
                        admin_log_failure('remove uncommitted product image', $cleanupException);
                    }
                }

                admin_log_failure('save product', $exception);
                $formError = 'We could not save the product. Please try again.';
            }

            if ($formError === null) {
                $oldImageRemovalFailed = false;
                if (
                    $productId !== null
                    && $temporaryImagePath !== null
                    && $oldImageUrl !== $newImageUrl
                ) {
                    try {
                        admin_remove_product_image($oldImageUrl);
                    } catch (Throwable $exception) {
                        admin_log_failure('remove replaced product image', $exception);
                        $oldImageRemovalFailed = true;
                    }
                }

                $_SESSION['_admin_notice'] = $productId === null
                    ? 'Product added.'
                    : 'Product updated.';
                if ($oldImageRemovalFailed) {
                    $_SESSION['_admin_error'] = 'The product was saved, but its previous image could not be removed from Supabase Storage. Check the Vercel logs and Storage bucket.';
                }
                header('Location: /admin/products.php', true, 303);
                exit;
            }
        }
    }
}

$pageTitle = $productId === null ? 'Add product' : 'Edit product';
require __DIR__ . '/admin_header.php';
?>
<section class="admin-section" aria-labelledby="product-form-heading">
    <div class="section-heading">
        <p class="hero__eyebrow">Store inventory</p>
        <h1 id="product-form-heading"><?= $productId === null ? 'Add product' : 'Edit product' ?></h1>
    </div>

    <?php if ($formError !== null): ?>
        <p class="form-error" role="alert"><?= e($formError) ?></p>
    <?php endif; ?>

    <form class="form-panel admin-form-panel" action="/admin/product-form.php<?= $productId === null ? '' : '?id=' . e((string) $productId) ?>" method="post" enctype="multipart/form-data" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="form-field">
            <label for="name">Product name</label>
            <input
                id="name"
                name="name"
                type="text"
                maxlength="100"
                minlength="2"
                required
                value="<?= e($name) ?>"
                <?= isset($errors['name']) ? 'aria-invalid="true" aria-describedby="name-error"' : '' ?>
            >
            <?php if (isset($errors['name'])): ?>
                <p class="field-error" id="name-error"><?= e($errors['name']) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-field">
            <label for="category-id">Category</label>
            <select
                id="category-id"
                name="category_id"
                required
                <?= isset($errors['category_id']) ? 'aria-invalid="true" aria-describedby="category-error"' : '' ?>
            >
                <option value="">Choose a category</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e((string) $category['id']) ?>" <?= $categoryId === (string) $category['id'] ? 'selected' : '' ?>>
                        <?= e($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['category_id'])): ?>
                <p class="field-error" id="category-error"><?= e($errors['category_id']) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-field">
            <label for="description">Description</label>
            <textarea
                id="description"
                name="description"
                rows="5"
                maxlength="5000"
                aria-describedby="description-hint<?= isset($errors['description']) ? ' description-error' : '' ?>"
                <?= isset($errors['description']) ? 'aria-invalid="true"' : '' ?>
            ><?= e($description) ?></textarea>
            <p class="field-hint" id="description-hint">Up to 5,000 characters.</p>
            <?php if (isset($errors['description'])): ?>
                <p class="field-error" id="description-error"><?= e($errors['description']) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-field">
            <label for="price">Price</label>
            <input
                id="price"
                name="price"
                type="number"
                min="0.01"
                max="99999999.99"
                step="0.01"
                required
                value="<?= e($price) ?>"
                <?= isset($errors['price']) ? 'aria-invalid="true" aria-describedby="price-error"' : '' ?>
            >
            <?php if (isset($errors['price'])): ?>
                <p class="field-error" id="price-error"><?= e($errors['price']) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-field">
            <label for="stock">Stock</label>
            <input
                id="stock"
                name="stock"
                type="number"
                min="0"
                step="1"
                required
                value="<?= e($stock) ?>"
                <?= isset($errors['stock']) ? 'aria-invalid="true" aria-describedby="stock-error"' : '' ?>
            >
            <?php if (isset($errors['stock'])): ?>
                <p class="field-error" id="stock-error"><?= e($errors['stock']) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-field">
            <label for="image">Product image (optional, JPG/PNG/WebP, max 2 MB)</label>
            <input
                id="image"
                name="image"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                aria-describedby="image-hint<?= isset($errors['image']) ? ' image-error' : '' ?>"
                <?= isset($errors['image']) ? 'aria-invalid="true"' : '' ?>
            >
            <p class="field-hint" id="image-hint">The image is checked by its actual content, not its filename.</p>
            <?php if (isset($errors['image'])): ?>
                <p class="field-error" id="image-error"><?= e($errors['image']) ?></p>
            <?php endif; ?>
            <?php if ($imageUrl !== null): ?>
                <img
                    class="admin-image-preview"
                    src="<?= e(product_image_source($imageUrl)) ?>"
                    alt="<?= e('Current product image for ' . $name) ?>"
                    width="160"
                    height="120"
                >
            <?php endif; ?>
        </div>

        <div class="form-field">
            <label class="checkbox-label" for="is-active">
                <input
                    id="is-active"
                    name="is_active"
                    type="checkbox"
                    value="1"
                    <?= $isActive ? 'checked' : '' ?>
                    <?= isset($errors['is_active']) ? 'aria-invalid="true" aria-describedby="is-active-error"' : '' ?>
                >
                Product is active and visible in the shop
            </label>
            <?php if (isset($errors['is_active'])): ?>
                <p class="field-error" id="is-active-error"><?= e($errors['is_active']) ?></p>
            <?php endif; ?>
        </div>

        <div class="admin-form-actions">
            <button class="button-link form-submit" type="submit">Save product</button>
            <a class="button-secondary" href="/admin/products.php">Cancel</a>
        </div>
    </form>
</section>
<?php require __DIR__ . '/admin_footer.php'; ?>
