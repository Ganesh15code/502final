<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/shop.php';
require_once dirname(__DIR__) . '/includes/cart.php';

$passed = 0;
$failed = 0;
$results = [];

$assertSame = static function (mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException(
            $message . ' Expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true) . '.'
        );
    }
};

$assertTrue = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$tests = [
    'trusted reverse-proxy HTTPS detection' => static function () use ($assertSame, $assertTrue): void {
        $originalServer = $_SERVER;
        $originalTrustedProxies = getenv('TRUSTED_PROXY_IPS');
        $originalVercel = getenv('VERCEL');

        try {
            putenv('VERCEL');
            $_SERVER = [
                'REMOTE_ADDR' => '192.0.2.11',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_FOR' => '198.51.100.44',
            ];
            putenv('TRUSTED_PROXY_IPS=192.0.2.10');
            $assertSame(false, request_is_https(), 'An untrusted proxy must not control HTTPS detection.');
            $assertSame(
                '192.0.2.11',
                request_client_ip(),
                'An untrusted proxy must not control client IP detection.'
            );

            $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
            $assertTrue(request_is_https(), 'A trusted proxy may signal external HTTPS.');
            $assertSame(
                '198.51.100.44',
                request_client_ip(),
                'A trusted proxy may provide a single validated client IP.'
            );
            $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.45, 192.0.2.10';
            $assertSame(
                '198.51.100.45',
                request_client_ip(),
                'The first validated forwarded address must be used.'
            );

            putenv('VERCEL=1');
            $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
            $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.46, 203.0.113.9';
            $assertTrue(request_is_https(), 'Vercel proxy HTTPS should be recognized.');
            $assertSame(
                '198.51.100.46',
                request_client_ip(),
                'Vercel client IP should use the first validated forwarded address.'
            );
        } finally {
            $_SERVER = $originalServer;
            putenv(
                $originalTrustedProxies === false
                    ? 'TRUSTED_PROXY_IPS'
                    : 'TRUSTED_PROXY_IPS=' . $originalTrustedProxies
            );
            putenv(
                $originalVercel === false
                    ? 'VERCEL'
                    : 'VERCEL=' . $originalVercel
            );
        }
    },
    'password hashing and verification' => static function () use ($assertTrue): void {
        $password = 'Everest-Crate-Test-Password-42';
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $assertTrue(is_string($hash), 'password_hash must return a hash.');
        $assertTrue(password_verify($password, $hash), 'The original password must verify.');
        $assertTrue(!password_verify('incorrect-password', $hash), 'A different password must not verify.');
    },
    'HTML escaping' => static function () use ($assertSame): void {
        $assertSame(
            '&lt;script&gt;alert(1)&lt;/script&gt;',
            e('<script>alert(1)</script>'),
            'e() must escape script markup.'
        );
    },
    'input validators' => static function () use ($assertTrue): void {
        $assertTrue(is_valid_email('shopper@example.com'), 'A valid email should pass.');
        $assertTrue(!is_valid_email('not-an-email'), 'An invalid email should fail.');
        $assertTrue(is_valid_integer('12', 1, 20), 'An in-range integer should pass.');
        $assertTrue(!is_valid_integer('12x', 1, 20), 'A non-integer value should fail.');
        $assertTrue(is_valid_string_length('धन्यवाद', 1, 10), 'Unicode character length should be counted.');
        $assertTrue(!is_valid_string_length('a', 2, 10), 'A too-short string should fail.');
    },
    'CSRF token verification' => static function () use ($assertTrue): void {
        $token = csrf_token();
        $assertTrue(verify_csrf_token($token), 'The current token should verify.');
        $assertTrue(!verify_csrf_token($token . 'invalid'), 'A modified token should not verify.');
    },
    'cart total calculation' => static function () use ($assertSame): void {
        $total = cart_total_cents(
            [1 => 2, 2 => 3],
            [
                1 => ['price' => '12.50'],
                2 => ['price' => '0.99'],
            ]
        );
        $assertSame(2797, $total, 'Cart totals must use database product prices in cents.');
    },
    'Vercel Blob image host allowlist' => static function () use ($assertTrue): void {
        $originalHost = getenv('BLOB_PUBLIC_HOST');

        try {
            putenv('BLOB_PUBLIC_HOST=store-id.public.blob.vercel-storage.com');
            $assertTrue(
                is_vercel_blob_public_url(
                    'https://store-id.public.blob.vercel-storage.com/products/item.jpg'
                ),
                'The configured public Blob host should be allowed.'
            );
            $assertTrue(
                !is_vercel_blob_public_url(
                    'https://other-id.public.blob.vercel-storage.com/products/item.jpg'
                ),
                'A different Blob store host must not be allowed.'
            );
            $assertTrue(
                !is_vercel_blob_public_url(
                    'https://store-id.public.blob.vercel-storage.com.attacker.example/item.jpg'
                ),
                'A hostname suffix controlled by another domain must not be allowed.'
            );
            $deleteRejected = false;
            try {
                vercel_blob_delete_image(
                    'https://other-id.public.blob.vercel-storage.com/products/item.jpg'
                );
            } catch (RuntimeException) {
                $deleteRejected = true;
            }
            $assertTrue($deleteRejected, 'A Blob from another host must not be silently skipped during deletion.');
        } finally {
            putenv(
                $originalHost === false
                    ? 'BLOB_PUBLIC_HOST'
                    : 'BLOB_PUBLIC_HOST=' . $originalHost
            );
        }
    },
    'database session handler lifecycle' => static function () use ($assertSame, $assertTrue): void {
        $handler = new DatabaseSessionHandler(db(), SESSION_TIMEOUT_SECONDS);
        $sessionId = bin2hex(random_bytes(32));
        $sessionData = 'everest-session-test';

        $assertTrue($handler->write($sessionId, $sessionData), 'Session data should be saved.');
        $assertSame($sessionData, $handler->read($sessionId), 'Saved session data should be readable.');
        $assertTrue($handler->validateId($sessionId), 'A saved session ID should validate.');
        $assertTrue(
            $handler->updateTimestamp($sessionId, $sessionData),
            'An active session timestamp should be refreshed.'
        );
        $assertTrue($handler->destroy($sessionId), 'A session should be deletable.');
        $assertSame('', $handler->read($sessionId), 'A deleted session should no longer be readable.');
    },
];

foreach ($tests as $name => $test) {
    try {
        $test();
        $passed++;
        $results[] = ['name' => $name, 'passed' => true, 'message' => ''];
    } catch (Throwable $exception) {
        $failed++;
        $results[] = ['name' => $name, 'passed' => false, 'message' => $exception->getMessage()];
    }
}

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

foreach ($results as $result) {
    if ($result['passed']) {
        echo 'PASS: ' . $result['name'] . PHP_EOL;
    } else {
        fwrite(STDERR, 'FAIL: ' . $result['name'] . ' - ' . $result['message'] . PHP_EOL);
    }
}

echo sprintf('%d passed, %d failed.', $passed, $failed) . PHP_EOL;
exit($failed === 0 ? 0 : 1);
