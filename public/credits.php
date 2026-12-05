<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/shop.php';

start_secure_session();
send_security_headers();

$creditsPath = __DIR__ . '/assets/images/products/credits.json';
$photos = [];
$creditsError = false;

if (!is_file($creditsPath) || !is_readable($creditsPath)) {
    error_log('Image credits file is missing or unreadable.');
    $creditsError = true;
} else {
    $creditsJson = file_get_contents($creditsPath);
    if (!is_string($creditsJson)) {
        error_log('Unable to read the image credits file.');
        $creditsError = true;
    } else {
        try {
            $creditsData = json_decode($creditsJson, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($creditsData) || !isset($creditsData['photos']) || !is_array($creditsData['photos'])) {
                throw new UnexpectedValueException('The image credits structure is invalid.');
            }

            foreach ($creditsData['photos'] as $photo) {
                if (!is_array($photo)) {
                    continue;
                }

                $photoUrl = $photo['photo_page_url'] ?? null;
                $photographerUrl = $photo['photographer_url'] ?? null;
                $imagePath = $photo['image_path'] ?? null;
                $productName = $photo['product_name'] ?? null;
                $photographer = $photo['photographer'] ?? null;
                $license = $photo['license'] ?? null;
                $licenseUrl = $photo['license_url'] ?? null;
                if (
                    !is_string($photoUrl)
                    || !is_string($photographerUrl)
                    || !is_string($imagePath)
                    || !is_string($productName)
                    || !is_string($photographer)
                    || !is_string($license)
                    || !is_string($licenseUrl)
                    || parse_url($photoUrl, PHP_URL_SCHEME) !== 'https'
                    || parse_url($photoUrl, PHP_URL_HOST) !== 'commons.wikimedia.org'
                    || parse_url($photographerUrl, PHP_URL_SCHEME) !== 'https'
                    || parse_url($photographerUrl, PHP_URL_HOST) !== 'commons.wikimedia.org'
                    || parse_url($licenseUrl, PHP_URL_SCHEME) !== 'https'
                    || !in_array(
                        parse_url($licenseUrl, PHP_URL_HOST),
                        ['creativecommons.org', 'commons.wikimedia.org'],
                        true
                    )
                    || preg_match('~\A/assets/images/products/[a-z0-9-]+\.(?:jpg|png|webp)\z~', $imagePath) !== 1
                ) {
                    error_log('An image credit entry has an invalid URL or local image path.');
                    continue;
                }

                $photos[] = $photo;
            }
        } catch (JsonException | UnexpectedValueException $exception) {
            error_log('Unable to parse image credits: ' . $exception->getMessage());
            $creditsError = true;
        }
    }
}

$pageTitle = 'Image credits | Everest Crate';
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="shop-section" aria-labelledby="credits-heading">
    <div class="section-heading">
        <p class="hero__eyebrow">With appreciation</p>
        <h1 id="credits-heading">Image credits</h1>
    </div>
    <p>
        Product images are stored locally. Photos from
        <a href="https://commons.wikimedia.org/" rel="noopener noreferrer">Wikimedia Commons</a>
        are listed here with their contributor and licence details.
    </p>

    <?php if ($creditsError): ?>
        <p class="form-error" role="alert">Image credits are temporarily unavailable.</p>
    <?php elseif ($photos === []): ?>
        <p class="empty-state">There are no Wikimedia Commons photos in use right now.</p>
    <?php else: ?>
        <div class="credit-grid">
            <?php foreach ($photos as $index => $photo): ?>
                <article class="credit-card">
                    <?php
                    $productName = (string) $photo['product_name'];
                    $photographer = (string) $photo['photographer'];
                    ?>
                    <img
                        class="credit-card__image"
                        src="<?= e(product_image_source($photo['image_path'])) ?>"
                        alt="<?= e('Product photo for ' . $productName) ?>"
                        width="640"
                        height="480"
                        loading="<?= $index === 0 ? 'eager' : 'lazy' ?>"
                    >
                    <div class="credit-card__body">
                        <h2><?= e($productName) ?></h2>
                        <p>
                            Image by
                            <a href="<?= e($photo['photographer_url']) ?>" rel="noopener noreferrer">
                                <?= e($photographer) ?>
                            </a>
                            under
                            <a href="<?= e($photo['license_url']) ?>" rel="noopener noreferrer">
                                <?= e($photo['license']) ?>
                            </a>.
                        </p>
                        <a href="<?= e($photo['photo_page_url']) ?>" rel="noopener noreferrer">
                            View original file page on Wikimedia Commons
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
