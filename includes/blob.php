<?php
declare(strict_types=1);

function vercel_blob_public_host(): ?string
{
    $host = getenv('BLOB_PUBLIC_HOST');

    if ($host === false || trim($host) === '') {
        return null;
    }

    $host = strtolower(trim($host));

    if (preg_match('/\A[a-z0-9][a-z0-9-]*\.public\.blob\.vercel-storage\.com\z/', $host) !== 1) {
        throw new RuntimeException('BLOB_PUBLIC_HOST must be the exact public Vercel Blob hostname.');
    }

    return $host;
}

function is_vercel_blob_public_url(mixed $url): bool
{
    if (!is_string($url) || vercel_blob_public_host() === null) {
        return false;
    }

    $parts = parse_url($url);

    return is_array($parts)
        && ($parts['scheme'] ?? null) === 'https'
        && ($parts['host'] ?? null) === vercel_blob_public_host()
        && !isset($parts['user'])
        && !isset($parts['pass'])
        && !isset($parts['port'])
        && isset($parts['path'])
        && str_starts_with($parts['path'], '/');
}

function vercel_blob_credentials(): array
{
    $token = getenv('BLOB_READ_WRITE_TOKEN');
    if ($token === false || $token === '') {
        throw new RuntimeException('BLOB_READ_WRITE_TOKEN is required for product image uploads.');
    }

    $parts = explode('_', $token);
    if (
        count($parts) < 5
        || $parts[0] !== 'vercel'
        || $parts[1] !== 'blob'
        || $parts[2] !== 'rw'
        || $parts[3] === ''
    ) {
        throw new RuntimeException('BLOB_READ_WRITE_TOKEN has an invalid format.');
    }

    return [$token, $parts[3]];
}

function vercel_blob_request(string $url, string $method, array $headers, $body = null): array
{
    if (!extension_loaded('curl')) {
        throw new RuntimeException('The PHP cURL extension is required for Vercel Blob.');
    }

    $handle = curl_init($url);
    if ($handle === false) {
        throw new RuntimeException('Unable to initialize the Vercel Blob request.');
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

    if (is_resource($body)) {
        $options[CURLOPT_UPLOAD] = true;
        $options[CURLOPT_INFILE] = $body;
        $options[CURLOPT_INFILESIZE] = (int) fstat($body)['size'];
    } elseif (is_string($body)) {
        $options[CURLOPT_POSTFIELDS] = $body;
    }

    if (!curl_setopt_array($handle, $options)) {
        curl_close($handle);
        throw new RuntimeException('Unable to configure the Vercel Blob request.');
    }

    $response = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    if ($response === false) {
        $error = curl_error($handle);
        curl_close($handle);
        error_log('Vercel Blob request failed: ' . $error);
        throw new RuntimeException('The Vercel Blob request failed.');
    }

    curl_close($handle);

    return [$status, $response];
}

function vercel_blob_upload_image(string $temporaryPath, string $fileName, string $mimeType): string
{
    $host = vercel_blob_public_host();
    if ($host === null) {
        throw new RuntimeException('BLOB_PUBLIC_HOST must be configured before uploading product images.');
    }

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
    ) {
        throw new InvalidArgumentException('The validated image file is not available for upload.');
    }

    [$token, $storeId] = vercel_blob_credentials();
    $query = http_build_query(
        ['pathname' => 'products/' . $fileName],
        '',
        '&',
        PHP_QUERY_RFC3986
    );
    $requestId = bin2hex(random_bytes(16));
    $headers = [
        'Authorization: Bearer ' . $token,
        'x-vercel-blob-store-id: ' . $storeId,
        'x-api-version: 13',
        'x-api-blob-request-id: ' . $requestId,
        'x-api-blob-request-attempt: 0',
        'x-vercel-blob-access: public',
        'x-add-random-suffix: 0',
        'x-allow-overwrite: 0',
        'x-content-type: ' . $mimeType,
        'Content-Type: application/octet-stream',
    ];
    $file = fopen($temporaryPath, 'rb');
    if ($file === false) {
        throw new RuntimeException('Unable to open the validated product image.');
    }

    try {
        [$status, $response] = vercel_blob_request(
            'https://vercel.com/api/blob/?' . $query,
            'PUT',
            $headers,
            $file
        );
    } finally {
        fclose($file);
    }

    if ($status < 200 || $status >= 300) {
        error_log('Vercel Blob upload returned HTTP ' . $status . '.');
        throw new RuntimeException('Vercel Blob rejected the product image upload.');
    }

    try {
        $result = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new RuntimeException('Vercel Blob returned an invalid upload response.', 0, $exception);
    }

    if (!is_array($result) || !is_vercel_blob_public_url($result['url'] ?? null)) {
        throw new RuntimeException('Vercel Blob returned an unexpected product image URL.');
    }

    return $result['url'];
}

function vercel_blob_delete_image(string $url): void
{
    $parts = parse_url($url);
    if (
        !is_array($parts)
        || ($parts['scheme'] ?? null) !== 'https'
        || !isset($parts['host'])
        || preg_match('/\A[a-z0-9][a-z0-9-]*\.public\.blob\.vercel-storage\.com\z/', $parts['host']) !== 1
    ) {
        return;
    }

    if (!is_vercel_blob_public_url($url)) {
        throw new RuntimeException('The stored Blob image host does not match BLOB_PUBLIC_HOST.');
    }

    [$token, $storeId] = vercel_blob_credentials();
    $body = json_encode(['urls' => [$url]], JSON_THROW_ON_ERROR);
    $headers = [
        'Authorization: Bearer ' . $token,
        'x-vercel-blob-store-id: ' . $storeId,
        'x-api-version: 13',
        'x-api-blob-request-id: ' . bin2hex(random_bytes(16)),
        'x-api-blob-request-attempt: 0',
        'Content-Type: application/json',
    ];
    [$status] = vercel_blob_request(
        'https://vercel.com/api/blob/delete',
        'POST',
        $headers,
        $body
    );

    if ($status < 200 || $status >= 300) {
        error_log('Vercel Blob delete returned HTTP ' . $status . '.');
        throw new RuntimeException('Vercel Blob could not delete the previous product image.');
    }
}
