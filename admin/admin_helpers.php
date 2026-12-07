<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/db.php';

start_secure_session();
require_admin();
send_security_headers();

const ADMIN_ORDER_STATUSES = ['pending', 'paid', 'shipped', 'delivered', 'cancelled'];

function admin_log_action(
    PDO $pdo,
    string $action,
    string $entityType,
    ?int $entityId,
    array $details = []
): void {
    $adminUserId = filter_var(
        $_SESSION['user_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($adminUserId === false) {
        throw new RuntimeException('An admin action requires a valid user ID.');
    }

    $encodedDetails = json_encode(
        $details,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
    );
    $insertLog = $pdo->prepare(
        'INSERT INTO admin_log (admin_user_id, action, entity_type, entity_id, details)
         VALUES (:admin_user_id, :action, :entity_type, :entity_id, :details)'
    );
    $insertLog->execute([
        'admin_user_id' => $adminUserId,
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'details' => $encodedDetails,
    ]);
}

function admin_log_failure(string $operation, Throwable $exception): void
{
    error_log(
        'Admin operation failed (' . $operation . '): '
        . get_class($exception) . ': ' . $exception->getMessage()
    );
}

function admin_rollback(PDO $pdo, string $operation): void
{
    if (!$pdo->inTransaction()) {
        return;
    }

    try {
        $pdo->rollBack();
    } catch (Throwable $exception) {
        admin_log_failure($operation . ' rollback', $exception);
    }
}

function admin_remove_product_image(mixed $image): void
{
    if (is_string($image) && filter_var($image, FILTER_VALIDATE_URL) !== false) {
        supabase_storage_delete_image($image);
    }
}

function admin_category_slug_base(string $name): string
{
    $slug = strtolower($name);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = is_string($slug) ? trim($slug, '-') : '';

    if ($slug === '') {
        $slug = 'category-' . bin2hex(random_bytes(5));
    }

    return substr($slug, 0, 120);
}

function admin_unique_category_slug(PDO $pdo, string $name, ?int $exceptCategoryId = null): string
{
    $baseSlug = admin_category_slug_base($name);

    for ($suffix = 1; $suffix <= 10000; $suffix++) {
        $suffixText = $suffix === 1 ? '' : '-' . $suffix;
        $candidate = substr($baseSlug, 0, 120 - strlen($suffixText)) . $suffixText;
        $sql = 'SELECT id FROM categories WHERE slug = :slug';
        $parameters = ['slug' => $candidate];

        if ($exceptCategoryId !== null) {
            $sql .= ' AND id <> :except_category_id';
            $parameters['except_category_id'] = $exceptCategoryId;
        }

        $findSlug = $pdo->prepare($sql . ' LIMIT 1');
        $findSlug->execute($parameters);

        if ($findSlug->fetchColumn() === false) {
            return $candidate;
        }
    }

    throw new RuntimeException('Unable to generate a unique category slug.');
}
