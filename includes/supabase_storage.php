<?php
declare(strict_types=1);

function supabase_project_url(): ?string
{
    $url = getenv('SUPABASE_URL');
    if ($url === false || trim($url) === '') {
        return null;
    }

    $url = rtrim(trim($url), '/');
    $parts = parse_url($url);

    if (
        !is_array($parts)
        || ($parts['scheme'] ?? null) !== 'https'
        || !isset($parts['host'])
        || preg_match('/\A[a-z0-9][a-z0-9-]*\.supabase\.co\z/i', $parts['host']) !== 1
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['port'])
        || isset($parts['query'])
        || isset($parts['fragment'])
        || (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/')
    ) {
        throw new RuntimeException('SUPABASE_URL must be the HTTPS URL of the Supabase project.');
    }

    return 'https://' . strtolower($parts['host']);
}

function supabase_project_host(): ?string
{
    $url = supabase_project_url();

    return $url === null ? null : (string) parse_url($url, PHP_URL_HOST);
}

function is_supabase_product_image_url(mixed $url): bool
{
    if (!is_string($url) || supabase_project_host() === null) {
        return false;
    }

    $parts = parse_url($url);

    return is_array($parts)
        && ($parts['scheme'] ?? null) === 'https'
        && strtolower((string) ($parts['host'] ?? '')) === supabase_project_host()
        && !isset($parts['user'])
        && !isset($parts['pass'])
        && !isset($parts['port'])
        && !isset($parts['query'])
        && !isset($parts['fragment'])
        && isset($parts['path'])
        && preg_match(
            '~\A/storage/v1/object/public/product-images/products/[a-f0-9]{32}\.(?:jpg|png|webp)\z~',
            rawurldecode($parts['path'])
        ) === 1;
}

function supabase_storage_credentials(): array
{
    $url = supabase_project_url();
    $serviceRoleKey = getenv('SUPABASE_SERVICE_ROLE_KEY');

    if ($url === null) {
        throw new RuntimeException('SUPABASE_URL is required for product image uploads.');
    }

    if ($serviceRoleKey === false || $serviceRoleKey === '') {
        throw new RuntimeException('SUPABASE_SERVICE_ROLE_KEY is required for product image uploads.');
    }

    return [$url, $serviceRoleKey];
}

function supabase_storage_request(string $url, string $method, array $headers, ?string $body = null): array
{
    if (!extension_loaded('curl')) {
        throw new RuntimeException('The PHP cURL extension is required for Supabase Storage.');
    }

    $handle = curl_init($url);
    if ($handle === false) {
        throw new RuntimeException('Unable to initialize the Supabase Storage request.');
    }

    $options = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXREDIRS => 0,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];

    if ($body !== null) {
        $options[CURLOPT_POSTFIELDS] = $body;
    }

    if (!curl_setopt_array($handle, $options)) {
        curl_close($handle);
        throw new RuntimeException('Unable to configure the Supabase Storage request.');
    }

    $response = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    if ($response === false) {
        $error = curl_error($handle);
        curl_close($handle);
        error_log('Supabase Storage request failed: ' . $error);
        throw new RuntimeException('The Supabase Storage request failed.');
    }

    curl_close($handle);

    return [$status, $response];
}

function supabase_storage_upload_image(string $temporaryPath, string $fileName, string $mimeType): string
{
    $allowedMimeTypes = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    if (
        !isset($allowedMimeTypes[$extension])
        || $allowedMimeTypes[$extension] !== $mimeType
        || preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $fileName) !== 1
        || !is_file($temporaryPath)
        || !is_readable($temporaryPath)
        || filesize($temporaryPath) > 2097152
    ) {
        throw new InvalidArgumentException('The validated image file is not available for upload.');
    }

    $contents = file_get_contents($temporaryPath);
    if (!is_string($contents)) {
        throw new RuntimeException('Unable to read the validated product image.');
    }

    [$projectUrl, $serviceRoleKey] = supabase_storage_credentials();
    $objectPath = 'products/' . $fileName;
    $encodedPath = implode('/', array_map('rawurlencode', explode('/', $objectPath)));
    $headers = [
        'Authorization: Bearer ' . $serviceRoleKey,
        'apikey: ' . $serviceRoleKey,
        'Content-Type: ' . $mimeType,
        'Cache-Control: max-age=3600',
        'x-upsert: false',
    ];
    [$status] = supabase_storage_request(
        $projectUrl . '/storage/v1/object/product-images/' . $encodedPath,
        'POST',
        $headers,
        $contents
    );

    if ($status < 200 || $status >= 300) {
        error_log('Supabase Storage upload returned HTTP ' . $status . '.');
        throw new RuntimeException('Supabase Storage rejected the product image upload.');
    }

    return $projectUrl . '/storage/v1/object/public/product-images/' . $encodedPath;
}

function supabase_storage_delete_image(string $url): void
{
    if (!is_supabase_product_image_url($url)) {
        $parts = parse_url($url);
        if (
            is_array($parts)
            && isset($parts['host'])
            && strtolower((string) $parts['host']) === supabase_project_host()
            && str_contains((string) ($parts['path'] ?? ''), '/storage/v1/object/public/product-images/')
        ) {
            throw new RuntimeException('The stored Supabase Storage image URL is invalid.');
        }

        return;
    }

    $parts = parse_url($url);
    $objectPath = substr(rawurldecode((string) $parts['path']), strlen('/storage/v1/object/public/product-images/'));
    [$projectUrl, $serviceRoleKey] = supabase_storage_credentials();
    $body = json_encode(['prefixes' => [$objectPath]], JSON_THROW_ON_ERROR);
    $headers = [
        'Authorization: Bearer ' . $serviceRoleKey,
        'apikey: ' . $serviceRoleKey,
        'Content-Type: application/json',
    ];
    [$status] = supabase_storage_request(
        $projectUrl . '/storage/v1/object/product-images',
        'DELETE',
        $headers,
        $body
    );

    if ($status < 200 || $status >= 300) {
        error_log('Supabase Storage delete returned HTTP ' . $status . '.');
        throw new RuntimeException('Supabase Storage could not delete the previous product image.');
    }
}
