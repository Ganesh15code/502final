<?php
declare(strict_types=1);

require_once __DIR__ . '/supabase_storage.php';

function product_image_source(mixed $image): string
{
    $placeholder = '/assets/images/product-placeholder.svg';

    if (!is_string($image) || trim($image) === '') {
        return $placeholder;
    }

    $image = trim($image);

    if (is_supabase_product_image_url($image)) {
        return $image;
    }

    if (
        preg_match(
            '~\A/assets/images/(?:products/)?[A-Za-z0-9][A-Za-z0-9._-]*\.(?:avif|jpe?g|png|webp)\z~i',
            $image
        ) !== 1
    ) {
        return $placeholder;
    }

    return $image;
}

function format_product_price(mixed $price): string
{
    return format_money_cents(product_price_cents($price));
}

function product_price_cents(mixed $price): int
{
    if ((!is_string($price) && !is_int($price)) || preg_match('/\A([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/', (string) $price, $matches) !== 1) {
        throw new UnexpectedValueException('The product has an invalid price.');
    }

    $cents = str_pad($matches[2] ?? '', 2, '0');

    return ((int) $matches[1] * 100) + (int) $cents;
}

function format_money_cents(int $cents): string
{
    if ($cents < 0) {
        throw new UnexpectedValueException('The amount cannot be negative.');
    }

    return '$'
        . number_format(intdiv($cents, 100), 0, '.', ',')
        . '.'
        . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}
