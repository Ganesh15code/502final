<?php
declare(strict_types=1);

function is_valid_checkout_phone(mixed $value): bool
{
    if (!is_string($value) || preg_match('/\A\+?[0-9(). -]{7,24}\z/', $value) !== 1) {
        return false;
    }

    $digits = preg_replace('/\D/', '', $value);

    return is_string($digits) && strlen($digits) >= 7 && strlen($digits) <= 15;
}

function is_valid_mock_card_number(mixed $value): bool
{
    if (!is_string($value) || preg_match('/\A[0-9][0-9 -]{11,21}[0-9]\z/', $value) !== 1) {
        return false;
    }

    $digits = str_replace([' ', '-'], '', $value);

    if (preg_match('/\A[0-9]{13,19}\z/', $digits) !== 1) {
        return false;
    }

    $sum = 0;
    $doubleDigit = false;

    for ($index = strlen($digits) - 1; $index >= 0; $index--) {
        $digit = (int) $digits[$index];

        if ($doubleDigit) {
            $digit *= 2;
            if ($digit > 9) {
                $digit -= 9;
            }
        }

        $sum += $digit;
        $doubleDigit = !$doubleDigit;
    }

    return $sum % 10 === 0;
}

function is_valid_mock_card_expiry(mixed $value): bool
{
    if (!is_string($value) || preg_match('/\A[0-9]{4}-(0[1-9]|1[0-2])\z/', $value) !== 1) {
        return false;
    }

    return $value >= date('Y-m');
}
