<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/db.php';

start_secure_session();
send_security_headers();

$pageTitle = 'Log in | Everest Crate';
$emailInput = $_POST['email'] ?? null;
$email = is_string($emailInput) ? $emailInput : '';
$normalizedEmail = strtolower(trim($email));
$returnToInput = $_POST['return_to'] ?? $_GET['return_to'] ?? null;
$returnTo = $returnToInput === '/checkout.php' ? '/checkout.php' : null;
$errorMessage = null;
$flashMessage = $_SESSION['flash_message'] ?? null;
unset($_SESSION['flash_message']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $passwordInput = $_POST['password'] ?? null;
    $passwordIsUsable = is_string($passwordInput) && strlen($passwordInput) <= 72;
    $password = $passwordIsUsable ? $passwordInput : '';

    if (
        !verify_csrf_token($_POST['csrf_token'] ?? null)
        || !is_valid_email($normalizedEmail)
    ) {
        $errorMessage = 'Invalid email or password';
    } else {
        $ipAddress = request_client_ip();

        $pdo = db();
        $attemptSummaryQuery = $pdo->prepare(
            "SELECT COUNT(*) AS attempt_count,
                    COALESCE(
                        CASE WHEN MAX(attempted_at) >= CURRENT_TIMESTAMP - INTERVAL '15 minutes'
                            THEN 1 ELSE 0 END,
                        0
                    ) AS latest_attempt_is_recent
             FROM login_attempts
             WHERE email = :email AND ip_address = :ip_address"
        );
        $attemptSummaryQuery->execute([
            'email' => $normalizedEmail,
            'ip_address' => $ipAddress,
        ]);
        $attemptSummary = $attemptSummaryQuery->fetch();
        $attemptCount = (int) $attemptSummary['attempt_count'];
        $isLocked = $attemptCount >= 5 && (int) $attemptSummary['latest_attempt_is_recent'] === 1;

        if ($isLocked) {
            $errorMessage = 'Invalid email or password';
        } else {
            $clearExpiredAttempts = $pdo->prepare(
                $attemptCount >= 5
                    ? 'DELETE FROM login_attempts WHERE email = :email AND ip_address = :ip_address'
                    : "DELETE FROM login_attempts
                       WHERE email = :email
                         AND ip_address = :ip_address
                         AND attempted_at < CURRENT_TIMESTAMP - INTERVAL '15 minutes'"
            );
            $clearExpiredAttempts->execute([
                'email' => $normalizedEmail,
                'ip_address' => $ipAddress,
            ]);

            $findUser = $pdo->prepare(
                'SELECT id, name, email, password_hash, role
                 FROM users
                 WHERE email = :email
                 LIMIT 1'
            );
            $findUser->execute(['email' => $normalizedEmail]);
            $user = $findUser->fetch();
            $dummyPasswordHash = '$2y$12$n9Rt2jHEdT5dea0QWFJRd.he60WY3fjYaOF7DoHTkNxPUQ6dQppbe';
            $storedHash = is_array($user)
                && is_string($user['password_hash'] ?? null)
                && $user['password_hash'] !== ''
                    ? $user['password_hash']
                    : $dummyPasswordHash;
            $passwordMatches = password_verify($password, $storedHash);
            $userId = is_array($user)
                ? filter_var($user['id'] ?? null, FILTER_VALIDATE_INT)
                : false;
            $userName = is_array($user) && is_string($user['name'] ?? null)
                ? $user['name']
                : null;
            $role = is_array($user) && is_string($user['role'] ?? null)
                ? $user['role']
                : null;

            if (
                is_array($user)
                && $passwordIsUsable
                && $passwordMatches
                && $userId !== false
                && $userId > 0
                && $userName !== null
                && in_array($role, ['customer', 'admin'], true)
            ) {
                $clearAttempts = $pdo->prepare(
                    'DELETE FROM login_attempts WHERE email = :email AND ip_address = :ip_address'
                );
                $clearAttempts->execute([
                    'email' => $normalizedEmail,
                    'ip_address' => $ipAddress,
                ]);

                if (!session_regenerate_id(true)) {
                    throw new RuntimeException('Unable to renew the session after login.');
                }

                $_SESSION['user_id'] = $userId;
                $_SESSION['user_name'] = $userName;
                $_SESSION['role'] = $role;
                $_SESSION['_last_activity'] = time();
                $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

                $destination = $role === 'admin' ? '/admin/' : ($returnTo ?? '/');
                header('Location: ' . $destination, true, 303);
                exit;
            }

            $recordFailedAttempt = $pdo->prepare(
                'INSERT INTO login_attempts (email, ip_address)
                 VALUES (:email, :ip_address)'
            );
            $recordFailedAttempt->execute([
                'email' => $normalizedEmail,
                'ip_address' => $ipAddress,
            ]);

            $errorMessage = 'Invalid email or password';
        }
    }
}

require dirname(__DIR__) . '/includes/header.php';
?>
<section class="form-panel" aria-labelledby="login-heading">
    <h1 id="login-heading">Log in</h1>

    <?php if (is_string($flashMessage) && $flashMessage !== ''): ?>
        <p class="form-success" role="status"><?= e($flashMessage) ?></p>
    <?php endif; ?>

    <?php if ($errorMessage !== null): ?>
        <p class="form-error" id="login-error" role="alert"><?= e($errorMessage) ?></p>
    <?php endif; ?>

    <form method="post" action="/login.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <?php if ($returnTo !== null): ?>
            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
        <?php endif; ?>

        <div class="form-field">
            <label for="email">Email address</label>
            <input
                id="email"
                name="email"
                type="email"
                autocomplete="username"
                autocapitalize="none"
                spellcheck="false"
                maxlength="254"
                required
                value="<?= e($email) ?>"
                <?= $errorMessage !== null ? 'aria-invalid="true" aria-describedby="login-error"' : '' ?>
            >
        </div>

        <div class="form-field">
            <label for="password">Password</label>
            <input
                id="password"
                name="password"
                type="password"
                autocomplete="current-password"
                required
                <?= $errorMessage !== null ? 'aria-invalid="true" aria-describedby="login-error"' : '' ?>
            >
        </div>

        <button class="button-link form-submit" type="submit">Log in</button>
    </form>

    <p>New to Everest Crate? <a href="/register.php">Create an account</a>.</p>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
