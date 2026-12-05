<?php
declare(strict_types=1);

http_response_code(404);
$pageTitle = 'Page not found | Everest Crate';
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="not-found-panel" aria-labelledby="not-found-heading">
    <p class="hero__eyebrow">404 - Not found</p>
    <h1 id="not-found-heading">We couldn't find that page</h1>
    <p>The page or product may have moved, or the link may be incorrect.</p>
    <a class="button-link" href="/shop.php">Browse the shop</a>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
