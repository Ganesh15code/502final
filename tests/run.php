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
    'Supabase Storage image host allowlist' => static function () use ($assertTrue): void {
        $originalUrl = getenv('SUPABASE_URL');

        try {
            putenv('SUPABASE_URL=https://test-project.supabase.co');
            $validImageUrl = 'https://test-project.supabase.co/storage/v1/object/public/product-images/products/'
                . str_repeat('a', 32) . '.jpg';
            $assertTrue(
                is_supabase_product_image_url($validImageUrl),
                'The configured Supabase project image URL should be allowed.'
            );
            $assertTrue(
                !is_supabase_product_image_url(
                    'https://other-project.supabase.co/storage/v1/object/public/product-images/products/'
                    . str_repeat('a', 32) . '.jpg'
                ),
                'A different Supabase project host must not be allowed.'
            );
            $assertTrue(
                !is_supabase_product_image_url(
                    'https://test-project.supabase.co.attacker.example/storage/v1/object/public/product-images/products/'
                    . str_repeat('a', 32) . '.jpg'
                ),
                'A hostname suffix controlled by another domain must not be allowed.'
            );
            $invalidImageRejected = false;
            try {
                supabase_storage_delete_image(
                    'https://test-project.supabase.co/storage/v1/object/public/product-images/not-a-product.jpg'
                );
            } catch (RuntimeException) {
                $invalidImageRejected = true;
            }
            $assertTrue($invalidImageRejected, 'An invalid image path on the configured project must be rejected.');
        } finally {
            putenv(
                $originalUrl === false
                    ? 'SUPABASE_URL'
                    : 'SUPABASE_URL=' . $originalUrl
            );
        }
    },
    'PostgreSQL returned IDs, boolean fields, and JSON writes' => static function () use ($assertTrue): void {
        $pdo = db();
        $suffix = bin2hex(random_bytes(6));
        $pdo->beginTransaction();

        try {
            $insertCategory = $pdo->prepare(
                'INSERT INTO categories (name, slug) VALUES (:name, :slug) RETURNING id'
            );
            $insertCategory->execute([
                'name' => 'Test Category ' . $suffix,
                'slug' => 'test-category-' . $suffix,
            ]);
            $categoryId = filter_var(
                $insertCategory->fetchColumn(),
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            $assertTrue($categoryId !== false, 'A PostgreSQL INSERT must return a usable category ID.');

            $insertProduct = $pdo->prepare(
                'INSERT INTO products
                    (category_id, name, description, price, stock, is_active)
                 VALUES (:category_id, :name, :description, :price, :stock, :is_active)
                 RETURNING id'
            );
            $insertProduct->execute([
                'category_id' => $categoryId,
                'name' => 'Test Product ' . $suffix,
                'description' => 'Temporary database test product.',
                'price' => '1.25',
                'stock' => 1,
                'is_active' => 'false',
            ]);
            $productId = filter_var(
                $insertProduct->fetchColumn(),
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            $assertTrue($productId !== false, 'A PostgreSQL INSERT must return a usable product ID.');

            $findProduct = $pdo->prepare('SELECT is_active FROM products WHERE id = :id');
            $findProduct->execute(['id' => $productId]);
            $assertTrue(
                !database_boolean_is_true($findProduct->fetchColumn()),
                'A false PostgreSQL boolean must remain false in application code.'
            );

            $adminUserId = $pdo->query(
                "SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1"
            )->fetchColumn();
            $insertOrder = $pdo->prepare(
                'INSERT INTO orders (user_id, total, status, shipping_address)
                 VALUES (:user_id, :total, :status, :shipping_address)
                 RETURNING id'
            );
            $insertOrder->execute([
                'user_id' => $adminUserId,
                'total' => '1.25',
                'status' => 'pending',
                'shipping_address' => 'Temporary test address',
            ]);
            $orderId = $insertOrder->fetchColumn();
            $assertTrue(
                filter_var($orderId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false,
                'A PostgreSQL order INSERT must return a usable order ID.'
            );

            $insertLog = $pdo->prepare(
                'INSERT INTO admin_log (admin_user_id, action, entity_type, details)
                 VALUES (:admin_user_id, :action, :entity_type, :details)'
            );
            $insertLog->execute([
                'admin_user_id' => $adminUserId,
                'action' => 'test.' . $suffix,
                'entity_type' => 'test',
                'details' => '{"ok":true}',
            ]);
        } finally {
            $pdo->rollBack();
        }
    },
    'PostgreSQL request rate-limit upsert' => static function () use ($assertSame, $assertTrue): void {
        $originalServer = $_SERVER;
        $originalVercel = getenv('VERCEL');
        $pdo = db();
        $ipAddress = '203.0.113.78';
        $windowStartedAt = intdiv(time(), 600) * 600;

        try {
            putenv('VERCEL');
            $_SERVER = ['REMOTE_ADDR' => $ipAddress];
            $pdo->prepare(
                'DELETE FROM request_rate_limits
                 WHERE scope = :scope AND ip_address = :ip_address AND window_started_at = :window_started_at'
            )->execute([
                'scope' => 'registration',
                'ip_address' => $ipAddress,
                'window_started_at' => $windowStartedAt,
            ]);

            for ($attempt = 1; $attempt <= 10; $attempt++) {
                $assertSame(
                    false,
                    request_exceeds_rate_limit($pdo, 'registration'),
                    'The first ten registration requests should be allowed.'
                );
            }

            $assertTrue(
                request_exceeds_rate_limit($pdo, 'registration'),
                'The eleventh registration request should be throttled.'
            );
        } finally {
            $pdo->prepare(
                'DELETE FROM request_rate_limits
                 WHERE scope = :scope AND ip_address = :ip_address AND window_started_at = :window_started_at'
            )->execute([
                'scope' => 'registration',
                'ip_address' => $ipAddress,
                'window_started_at' => $windowStartedAt,
            ]);
            $_SERVER = $originalServer;
            putenv($originalVercel === false ? 'VERCEL' : 'VERCEL=' . $originalVercel);
        }
    },
    'database session handler lifecycle' => static function () use ($assertSame, $assertTrue): void {
        $handler = new DatabaseSessionHandler(db(), SESSION_TIMEOUT_SECONDS);
        $sessionId = bin2hex(random_bytes(32));
        $sessionData = 'everest-session-test';

        $assertTrue($handler->write($sessionId, $sessionData), 'Session data should be saved.');
        $assertTrue($handler->write($sessionId, $sessionData . '-updated'), 'An existing session should update.');
        $sessionData .= '-updated';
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
