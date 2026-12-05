<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/cart.php';
start_secure_session();
send_security_headers();

$cartItemCount = cart_item_count();
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$currentPath = is_string($requestPath) ? $requestPath : '/';
$isLoggedIn = isset($_SESSION['user_id']);
$isAdmin = $isLoggedIn && ($_SESSION['role'] ?? null) === 'admin';
$documentTitle = isset($pageTitle) && is_string($pageTitle) ? $pageTitle : 'Everest Crate';

$renderNavLink = static function (string $href, string $label) use ($currentPath): void {
    $currentAttribute = $currentPath === $href ? ' aria-current="page"' : '';
    echo '<li><a href="' . e($href) . '"' . $currentAttribute . '>' . e($label) . '</a></li>';
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($documentTitle) ?></title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to main content</a>
    <header class="site-header">
        <div class="site-header__inner">
            <a class="site-brand" href="/" aria-label="Everest Crate home">
                <span class="site-brand__mark" aria-hidden="true">EC</span>
                <span>Everest Crate</span>
            </a>
            <nav class="site-nav" aria-label="Main navigation">
                <ul class="site-nav__list">
                    <?php $renderNavLink('/', 'Home'); ?>
                    <?php $renderNavLink('/shop.php', 'Shop'); ?>
                    <?php $renderNavLink('/cart.php', 'Cart (' . $cartItemCount . ')'); ?>
                    <?php if ($isLoggedIn): ?>
                        <?php $renderNavLink('/account.php', 'Account'); ?>
                        <?php $renderNavLink('/orders.php', 'My orders'); ?>
                        <?php if ($isAdmin): ?>
                            <?php $renderNavLink('/admin/', 'Admin'); ?>
                        <?php endif; ?>
                        <li>
                            <form class="logout-form" action="/logout.php" method="post">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <button class="nav-button" type="submit">Logout</button>
                            </form>
                        </li>
                    <?php else: ?>
                        <?php $renderNavLink('/login.php', 'Login'); ?>
                        <?php $renderNavLink('/register.php', 'Register'); ?>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
    </header>
    <main id="main-content" class="site-main">
