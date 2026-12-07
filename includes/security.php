<?php
declare(strict_types=1);

const SESSION_TIMEOUT_SECONDS = 1800;

require_once __DIR__ . '/supabase_storage.php';

function trusted_proxy_addresses(): array
{
    $setting = getenv('TRUSTED_PROXY_IPS');

    if ($setting === false || trim($setting) === '') {
        return [];
    }

    return array_values(array_filter(
        array_map('trim', explode(',', $setting)),
        static fn (string $address): bool => filter_var($address, FILTER_VALIDATE_IP) !== false
    ));
}

function is_trusted_proxy(mixed $address): bool
{
    return getenv('VERCEL') === '1'
        || (is_string($address)
        && filter_var($address, FILTER_VALIDATE_IP) !== false
        && in_array($address, trusted_proxy_addresses(), true));
}

function request_client_ip(): string
{
    $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? null;

    if (!is_string($remoteAddress) || filter_var($remoteAddress, FILTER_VALIDATE_IP) === false) {
        throw new RuntimeException('A valid client IP address is required.');
    }

    $forwardedAddress = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null;
    if (
        is_trusted_proxy($remoteAddress)
        && is_string($forwardedAddress)
    ) {
        $firstForwardedAddress = trim(explode(',', $forwardedAddress, 2)[0]);
        if (filter_var($firstForwardedAddress, FILTER_VALIDATE_IP) !== false) {
            return $firstForwardedAddress;
        }
    }

    return $remoteAddress;
}

function request_is_https(): bool
{
    $httpsEnabled = (
        isset($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== ''
        && strtolower((string) $_SERVER['HTTPS']) !== 'off'
    ) || (
        isset($_SERVER['SERVER_PORT'])
        && (string) $_SERVER['SERVER_PORT'] === '443'
    );

    if ($httpsEnabled) {
        return true;
    }

    $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    $forwardedProtocol = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;
    if (
        !is_string($remoteAddress)
        || filter_var($remoteAddress, FILTER_VALIDATE_IP) === false
        || $forwardedProtocol !== 'https'
    ) {
        return false;
    }

    return is_trusted_proxy($remoteAddress);
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    foreach ([
        'session.use_only_cookies' => '1',
        'session.use_strict_mode' => '1',
        'session.use_trans_sid' => '0',
        'session.gc_maxlifetime' => (string) SESSION_TIMEOUT_SECONDS,
    ] as $setting => $value) {
        $currentValue = ini_get($setting);
        if ($currentValue === false || ($currentValue !== $value && ini_set($setting, $value) === false)) {
            throw new RuntimeException("Unable to configure {$setting}.");
        }
    }

    session_name('EVERESTSESSID');

    if (!session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => request_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ])) {
        throw new RuntimeException('Unable to configure secure session cookies.');
    }

    require_once __DIR__ . '/db.php';
    require_once __DIR__ . '/database_session_handler.php';

    if (!session_set_save_handler(
        new DatabaseSessionHandler(db(), SESSION_TIMEOUT_SECONDS),
        true
    )) {
        throw new RuntimeException('Unable to configure database-backed sessions.');
    }

    if (!session_start()) {
        throw new RuntimeException('Unable to start the session.');
    }

    if (
        isset($_SESSION['_last_activity'])
        && is_int($_SESSION['_last_activity'])
        && $_SESSION['_last_activity'] < time() - SESSION_TIMEOUT_SECONDS
    ) {
        $_SESSION = [];

        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Unable to renew an expired session.');
        }
    }

    $_SESSION['_last_activity'] = time();
}

function csrf_token(): string
{
    start_secure_session();

    if (!isset($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf_token'];
}

function verify_csrf_token(mixed $token): bool
{
    start_secure_session();
    $sessionToken = $_SESSION['_csrf_token'] ?? null;

    return is_string($token)
        && is_string($sessionToken)
        && $sessionToken !== ''
        && hash_equals($sessionToken, $token);
}

function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function database_boolean_is_true(mixed $value): bool
{
    return $value === true
        || $value === 1
        || (is_string($value) && in_array(strtolower($value), ['1', 't', 'true'], true));
}

function is_valid_email(mixed $value): bool
{
    return is_string($value)
        && strlen($value) <= 254
        && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
}

function is_valid_string_length(mixed $value, int $minimum, int $maximum): bool
{
    if (!is_string($value) || $minimum < 0 || $maximum < $minimum) {
        return false;
    }

    $characters = [];
    $length = preg_match_all('/./us', $value, $characters);

    return $length !== false && $length >= $minimum && $length <= $maximum;
}

function is_valid_integer(mixed $value, ?int $minimum = null, ?int $maximum = null): bool
{
    if (
        (!is_int($value) && !is_string($value))
        || ($minimum !== null && $maximum !== null && $minimum > $maximum)
    ) {
        return false;
    }

    $integer = filter_var($value, FILTER_VALIDATE_INT);

    return $integer !== false
        && ($minimum === null || $integer >= $minimum)
        && ($maximum === null || $integer <= $maximum);
}

function request_exceeds_rate_limit(PDO $pdo, string $scope): bool
{
    $allowedScopes = ['registration', 'checkout'];
    if (!in_array($scope, $allowedScopes, true)) {
        throw new InvalidArgumentException('Unsupported request rate-limit scope.');
    }

    $remoteAddress = request_client_ip();

    $windowSeconds = 600;
    $windowStartedAt = intdiv(time(), $windowSeconds) * $windowSeconds;

    $cleanup = $pdo->prepare(
        'DELETE FROM request_rate_limits
         WHERE window_started_at < :oldest_window'
    );
    $cleanup->execute(['oldest_window' => $windowStartedAt - $windowSeconds]);

    $increment = $pdo->prepare(
        'INSERT INTO request_rate_limits (scope, ip_address, window_started_at, request_count)
         VALUES (:scope, :ip_address, :window_started_at, 1)
         ON CONFLICT (scope, ip_address, window_started_at)
         DO UPDATE SET request_count = LEAST(request_rate_limits.request_count + 1, 11)'
    );
    $increment->execute([
        'scope' => $scope,
        'ip_address' => $remoteAddress,
        'window_started_at' => $windowStartedAt,
    ]);

    $count = $pdo->prepare(
        'SELECT request_count
         FROM request_rate_limits
         WHERE scope = :scope
           AND ip_address = :ip_address
           AND window_started_at = :window_started_at'
    );
    $count->execute([
        'scope' => $scope,
        'ip_address' => $remoteAddress,
        'window_started_at' => $windowStartedAt,
    ]);

    return (int) $count->fetchColumn() > 10;
}

function send_security_headers(): void
{
    if (headers_sent($file, $line)) {
        throw new RuntimeException("Security headers must be sent before output ({$file}:{$line}).");
    }

    $imageSources = ["'self'"];
    $supabaseHost = supabase_project_host();
    if ($supabaseHost !== null) {
        $imageSources[] = 'https://' . $supabaseHost;
    }

    header(
        "Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; "
        . "frame-ancestors 'none'; object-src 'none'; img-src " . implode(' ', $imageSources) . '; '
        . "style-src 'self'; script-src 'self'"
    );
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');

    if (request_is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function require_login(?string $returnTo = null): void
{
    start_secure_session();
    $userId = $_SESSION['user_id'] ?? null;

    if (
        (!is_int($userId) && !is_string($userId))
        || filter_var($userId, FILTER_VALIDATE_INT) === false
        || (int) $userId < 1
    ) {
        send_security_headers();
        $loginUrl = '/login.php';

        if ($returnTo === '/checkout.php') {
            $loginUrl .= '?return_to=%2Fcheckout.php';
        }

        header('Location: ' . $loginUrl, true, 302);
        exit;
    }
}

function require_admin(): void
{
    require_login();

    if (($_SESSION['role'] ?? null) !== 'admin') {
        send_security_headers();
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Forbidden');
    }
}
