<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
start_secure_session();
require_admin();
send_security_headers();

$adminTitle = isset($pageTitle) && is_string($pageTitle)
    ? $pageTitle . ' | Everest Crate Admin'
    : 'Everest Crate Admin';
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/admin/', PHP_URL_PATH);
$adminPath = is_string($requestPath) ? $requestPath : '/admin/';
$renderAdminLink = static function (string $href, string $label) use ($adminPath): void {
    $currentAttribute = $adminPath === $href ? ' aria-current="page"' : '';
    echo '<li><a href="' . e($href) . '"' . $currentAttribute . '>' . e($label) . '</a></li>';
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($adminTitle) ?></title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
    <a class="skip-link" href="#admin-main">Skip to admin content</a>
    <header class="site-header admin-header">
        <div class="site-header__inner">
            <a class="site-brand" href="/admin/" aria-label="Everest Crate admin dashboard">
                <span class="site-brand__mark" aria-hidden="true">EC</span>
                <span>Everest Crate Admin</span>
            </a>
            <nav class="site-nav" aria-label="Admin navigation">
                <ul class="site-nav__list">
                    <?php $renderAdminLink('/admin/', 'Dashboard'); ?>
                    <?php $renderAdminLink('/admin/products.php', 'Products'); ?>
                    <?php $renderAdminLink('/admin/categories.php', 'Categories'); ?>
                    <?php $renderAdminLink('/admin/orders.php', 'Orders'); ?>
                    <?php $renderAdminLink('/', 'Back to store'); ?>
                </ul>
            </nav>
        </div>
    </header>
    <main id="admin-main" class="site-main admin-main">
