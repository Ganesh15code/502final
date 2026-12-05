<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';

start_secure_session();
send_security_headers();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Method not allowed');
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Invalid form submission');
}

$_SESSION = [];
$cookie = session_get_cookie_params();

if (!setcookie(session_name(), '', [
    'expires' => time() - 42000,
    'path' => $cookie['path'] !== '' ? $cookie['path'] : '/',
    'domain' => $cookie['domain'],
    'secure' => $cookie['secure'],
    'httponly' => $cookie['httponly'],
    'samesite' => $cookie['samesite'] !== '' ? $cookie['samesite'] : 'Lax',
])) {
    throw new RuntimeException('Unable to expire the session cookie.');
}

if (!session_destroy()) {
    throw new RuntimeException('Unable to destroy the session.');
}

header('Location: /', true, 303);
exit;
