<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
start_secure_session();
require_admin();
send_security_headers();
require_once dirname(__DIR__) . '/includes/db.php';
require_once __DIR__ . '/admin_helpers.php';

$pdo = db();
$formError = null;
$fieldError = null;
$nameInputValue = '';
$renameValues = [];
$renameErrors = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = $_POST['action'] ?? null;

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $formError = 'We could not save that category. Please try again.';
    } elseif (!is_string($action) || !in_array($action, ['create', 'rename', 'delete'], true)) {
        $formError = 'We could not save that category. Please try again.';
    } elseif ($action === 'delete') {
        $rawCategoryId = $_POST['category_id'] ?? null;
        $categoryId = is_string($rawCategoryId)
            ? filter_var($rawCategoryId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        if ($categoryId === false) {
            $formError = 'We could not delete that category. Please try again.';
        } else {
            try {
                $pdo->beginTransaction();
                $findCategory = $pdo->prepare(
                    'SELECT id, name FROM categories WHERE id = :id FOR UPDATE'
                );
                $findCategory->execute(['id' => $categoryId]);
                $category = $findCategory->fetch();

                if ($category === false) {
                    admin_rollback($pdo, 'delete category');
                    $formError = 'That category could not be found.';
                } else {
                    $countProducts = $pdo->prepare(
                        'SELECT COUNT(*) FROM products WHERE category_id = :category_id'
                    );
                    $countProducts->execute(['category_id' => $categoryId]);

                    if ((int) $countProducts->fetchColumn() > 0) {
                        admin_rollback($pdo, 'delete category');
                        $formError = 'This category still has products. Move or remove them before deleting it.';
                    } else {
                        $deleteCategory = $pdo->prepare('DELETE FROM categories WHERE id = :id');
                        $deleteCategory->execute(['id' => $categoryId]);
                        admin_log_action($pdo, 'category.deleted', 'category', $categoryId, [
                            'name' => $category['name'],
                        ]);
                        $pdo->commit();
                        $_SESSION['_admin_notice'] = 'Category deleted.';
                        header('Location: /admin/categories.php', true, 303);
                        exit;
                    }
                }
            } catch (Throwable $exception) {
                admin_rollback($pdo, 'delete category');
                admin_log_failure('delete category', $exception);
                $formError = 'We could not delete that category. Please try again.';
            }
        }
    } else {
        $nameInput = $_POST['name'] ?? null;
        $nameInputValue = is_string($nameInput) ? trim($nameInput) : '';
        $rawCategoryId = $_POST['category_id'] ?? null;
        $categoryId = $action === 'rename' && is_string($rawCategoryId)
            ? filter_var($rawCategoryId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : ($action === 'rename' ? false : null);

        if ($action === 'rename' && $categoryId === false) {
            $formError = 'We could not update that category. Please try again.';
        } elseif (!is_valid_string_length($nameInputValue, 2, 100)) {
            if ($action === 'rename' && is_int($categoryId)) {
                $renameValues[$categoryId] = $nameInputValue;
                $renameErrors[$categoryId] = 'Enter a category name between 2 and 100 characters.';
            } else {
                $fieldError = 'Enter a category name between 2 and 100 characters.';
            }
        }

        if ($fieldError === null && $formError === null && $renameErrors === []) {
            try {
                $pdo->beginTransaction();
                $lockedCategory = null;

                if ($action === 'rename') {
                    $findCategory = $pdo->prepare(
                        'SELECT id, name FROM categories WHERE id = :id FOR UPDATE'
                    );
                    $findCategory->execute(['id' => $categoryId]);
                    $lockedCategory = $findCategory->fetch();

                    if ($lockedCategory === false) {
                        admin_rollback($pdo, 'rename category');
                        $formError = 'That category could not be found.';
                    }
                }

                if ($formError === null) {
                    $slug = admin_unique_category_slug(
                        $pdo,
                        $nameInputValue,
                        $action === 'rename' ? $categoryId : null
                    );

                    if ($action === 'create') {
                        $saveCategory = $pdo->prepare(
                            'INSERT INTO categories (name, slug) VALUES (:name, :slug) RETURNING id'
                        );
                        $saveCategory->execute([
                            'name' => $nameInputValue,
                            'slug' => $slug,
                        ]);
                        $savedCategoryId = filter_var(
                            $saveCategory->fetchColumn(),
                            FILTER_VALIDATE_INT,
                            ['options' => ['min_range' => 1]]
                        );

                        if ($savedCategoryId === false) {
                            throw new RuntimeException('The new category did not return a valid ID.');
                        }

                        admin_log_action($pdo, 'category.created', 'category', $savedCategoryId, [
                            'name' => $nameInputValue,
                            'slug' => $slug,
                        ]);
                        $notice = 'Category added.';
                    } else {
                        $saveCategory = $pdo->prepare(
                            'UPDATE categories SET name = :name, slug = :slug WHERE id = :id'
                        );
                        $saveCategory->execute([
                            'name' => $nameInputValue,
                            'slug' => $slug,
                            'id' => $categoryId,
                        ]);
                        admin_log_action($pdo, 'category.renamed', 'category', $categoryId, [
                            'old_name' => $lockedCategory['name'],
                            'new_name' => $nameInputValue,
                            'slug' => $slug,
                        ]);
                        $notice = 'Category updated.';
                    }

                    $pdo->commit();
                    $_SESSION['_admin_notice'] = $notice;
                    header('Location: /admin/categories.php', true, 303);
                    exit;
                }
            } catch (PDOException $exception) {
                admin_rollback($pdo, $action . ' category');

                admin_log_failure($action . ' category', $exception);
                if ($exception->getCode() === '23505') {
                    if ($action === 'rename' && is_int($categoryId)) {
                        $renameValues[$categoryId] = $nameInputValue;
                        $renameErrors[$categoryId] = 'A category with that name already exists.';
                    } else {
                        $fieldError = 'A category with that name already exists.';
                    }
                } else {
                    $formError = 'We could not save that category. Please try again.';
                }
            } catch (Throwable $exception) {
                admin_rollback($pdo, $action . ' category');

                admin_log_failure($action . ' category', $exception);
                $formError = 'We could not save that category. Please try again.';
            }
        }
    }
}

$categories = $pdo->query(
    'SELECT c.id, c.name, c.slug, COUNT(p.id) AS product_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id
     GROUP BY c.id
     ORDER BY c.name'
)->fetchAll();
$notice = $_SESSION['_admin_notice'] ?? null;
unset($_SESSION['_admin_notice']);

$pageTitle = 'Categories';
require __DIR__ . '/admin_header.php';
?>
<section class="admin-section" aria-labelledby="categories-heading">
    <div class="section-heading">
        <p class="hero__eyebrow">Store organization</p>
        <h1 id="categories-heading">Categories</h1>
    </div>

    <?php if (is_string($notice) && $notice !== ''): ?>
        <p class="form-success" role="status"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if ($formError !== null): ?>
        <p class="form-error" role="alert"><?= e($formError) ?></p>
    <?php endif; ?>

    <form class="form-panel admin-form-panel" action="/admin/categories.php" method="post" novalidate>
        <h2>Add category</h2>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="create">
        <div class="form-field">
            <label for="new-category-name">Category name</label>
            <input
                id="new-category-name"
                name="name"
                type="text"
                minlength="2"
                maxlength="100"
                required
                value="<?= e($nameInputValue) ?>"
                <?= $fieldError !== null ? 'aria-invalid="true" aria-describedby="category-name-error"' : '' ?>
            >
            <?php if ($fieldError !== null): ?>
                <p class="field-error" id="category-name-error"><?= e($fieldError) ?></p>
            <?php endif; ?>
        </div>
        <button class="button-link form-submit" type="submit">Add category</button>
    </form>

    <section class="admin-section" aria-labelledby="category-list-heading">
        <h2 id="category-list-heading">All categories</h2>
        <?php if ($categories === []): ?>
            <p class="empty-state">There are no categories yet.</p>
        <?php else: ?>
            <div class="order-table-wrap">
                <table class="order-table">
                    <thead>
                        <tr>
                            <th scope="col">Name and slug</th>
                            <th scope="col">Products</th>
                            <th scope="col"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $category): ?>
                            <tr>
                                <th scope="row" data-label="Category">
                                    <?= e($category['name']) ?>
                                    <span class="field-hint">Slug: <?= e($category['slug']) ?></span>
                                </th>
                                <td data-label="Products"><?= e((string) $category['product_count']) ?></td>
                                <td data-label="Actions">
                                    <div class="admin-table-actions admin-category-actions">
                                        <form class="inline-admin-form" action="/admin/categories.php" method="post">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="rename">
                                            <input type="hidden" name="category_id" value="<?= e((string) $category['id']) ?>">
                                            <label class="visually-hidden" for="category-name-<?= e((string) $category['id']) ?>">
                                                Rename <?= e($category['name']) ?>
                                            </label>
                                            <input
                                                id="category-name-<?= e((string) $category['id']) ?>"
                                                name="name"
                                                type="text"
                                                minlength="2"
                                                maxlength="100"
                                                required
                                                value="<?= e($renameValues[(int) $category['id']] ?? $category['name']) ?>"
                                                <?= isset($renameErrors[(int) $category['id']]) ? 'aria-invalid="true" aria-describedby="rename-error-' . e((string) $category['id']) . '"' : '' ?>
                                            >
                                            <button class="button-secondary" type="submit">Rename</button>
                                            <?php if (isset($renameErrors[(int) $category['id']])): ?>
                                                <p class="field-error" id="rename-error-<?= e((string) $category['id']) ?>">
                                                    <?= e($renameErrors[(int) $category['id']]) ?>
                                                </p>
                                            <?php endif; ?>
                                        </form>
                                        <form action="/admin/categories.php" method="post">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="category_id" value="<?= e((string) $category['id']) ?>">
                                            <button
                                                class="button-secondary button-secondary--remove"
                                                type="submit"
                                                <?= (int) $category['product_count'] > 0 ? 'disabled aria-describedby="category-has-products-' . e((string) $category['id']) . '"' : '' ?>
                                            >
                                                Delete
                                            </button>
                                            <?php if ((int) $category['product_count'] > 0): ?>
                                                <span class="field-hint" id="category-has-products-<?= e((string) $category['id']) ?>">
                                                    Move or remove its products before deleting this category.
                                                </span>
                                            <?php endif; ?>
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
</section>
<?php require __DIR__ . '/admin_footer.php'; ?>
