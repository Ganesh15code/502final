<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/db.php';

start_secure_session();
send_security_headers();

$pageTitle = 'Create an account | Everest Crate';
$errors = [];
$name = '';
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $nameInput = $_POST['name'] ?? null;
    $emailInput = $_POST['email'] ?? null;
    $password = $_POST['password'] ?? null;
    $confirmPassword = $_POST['confirm_password'] ?? null;

    $name = is_string($nameInput) ? $nameInput : '';
    $email = is_string($emailInput) ? $emailInput : '';
    $normalizedName = trim($name);
    $normalizedEmail = strtolower(trim($email));
    $password = is_string($password) ? $password : '';
    $confirmPassword = is_string($confirmPassword) ? $confirmPassword : '';

    if (request_exceeds_rate_limit(db(), 'registration')) {
        http_response_code(429);
        $errors['_form'] = 'Too many registration attempts. Please wait before trying again.';
    } elseif (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors['_form'] = 'Your session expired. Please try again.';
    } else {
        if (!is_valid_string_length($normalizedName, 2, 60)) {
            $errors['name'] = 'Enter a name between 2 and 60 characters.';
        }

        if (!is_valid_email($normalizedEmail)) {
            $errors['email'] = 'Enter a valid email address.';
        }

        if (!is_valid_string_length($password, 10, PHP_INT_MAX)) {
            $errors['password'] = 'Use a password with at least 10 characters.';
        } elseif (strlen($password) > 72) {
            $errors['password'] = 'The password cannot exceed 72 bytes with the current hashing algorithm.';
        }

        if (!hash_equals($password, $confirmPassword)) {
            $errors['confirm_password'] = 'The passwords do not match.';
        }

        if ($errors === []) {
            $pdo = db();
            $existingUser = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $existingUser->execute(['email' => $normalizedEmail]);

            if ($existingUser->fetch() !== false) {
                $errors['email'] = 'An account with this email already exists.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                if (!is_string($passwordHash)) {
                    throw new RuntimeException('Unable to secure the password.');
                }

                try {
                    $insertUser = $pdo->prepare(
                        'INSERT INTO users (name, email, password_hash, role)
                         VALUES (:name, :email, :password_hash, :role)'
                    );
                    $insertUser->execute([
                        'name' => $normalizedName,
                        'email' => $normalizedEmail,
                        'password_hash' => $passwordHash,
                        'role' => 'customer',
                    ]);
                } catch (PDOException $exception) {
                    if (($exception->errorInfo[1] ?? null) !== 1062) {
                        throw $exception;
                    }

                    $errors['email'] = 'An account with this email already exists.';
                }

                if ($errors === []) {
                    $_SESSION['flash_message'] = 'Account created. You can now sign in.';
                    header('Location: /login.php', true, 303);
                    exit;
                }
            }
        }
    }
}

require dirname(__DIR__) . '/includes/header.php';
?>
<section class="form-panel" aria-labelledby="register-heading">
    <h1 id="register-heading">Create your account</h1>
    <p>Join Everest Crate to shop Nepali and Himalayan goods.</p>

    <?php if (isset($errors['_form'])): ?>
        <p class="form-error" role="alert"><?= e($errors['_form']) ?></p>
    <?php endif; ?>

    <form method="post" action="/register.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="form-field">
            <label for="name">Name</label>
            <input
                id="name"
                name="name"
                type="text"
                autocomplete="name"
                minlength="2"
                maxlength="60"
                required
                value="<?= e($name) ?>"
                <?= isset($errors['name']) ? 'aria-invalid="true" aria-describedby="name-error"' : '' ?>
            >
            <?php if (isset($errors['name'])): ?>
                <p class="field-error" id="name-error"><?= e($errors['name']) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-field">
            <label for="email">Email address</label>
            <input
                id="email"
                name="email"
                type="email"
                autocomplete="email"
                autocapitalize="none"
                spellcheck="false"
                maxlength="254"
                required
                value="<?= e($email) ?>"
                <?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>
            >
            <?php if (isset($errors['email'])): ?>
                <p class="field-error" id="email-error"><?= e($errors['email']) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-field">
            <label for="password">Password</label>
            <input
                id="password"
                name="password"
                type="password"
                autocomplete="new-password"
                minlength="10"
                required
                aria-describedby="password-hint<?= isset($errors['password']) ? ' password-error' : '' ?>"
                <?= isset($errors['password']) ? 'aria-invalid="true"' : '' ?>
            >
            <p class="field-hint" id="password-hint">
                Use at least 10 characters. The current hashing algorithm supports up to 72 bytes.
            </p>
            <?php if (isset($errors['password'])): ?>
                <p class="field-error" id="password-error"><?= e($errors['password']) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-field">
            <label for="confirm-password">Confirm password</label>
            <input
                id="confirm-password"
                name="confirm_password"
                type="password"
                autocomplete="new-password"
                required
                <?= isset($errors['confirm_password']) ? 'aria-invalid="true" aria-describedby="confirm-password-error"' : '' ?>
            >
            <?php if (isset($errors['confirm_password'])): ?>
                <p class="field-error" id="confirm-password-error">
                    <?= e($errors['confirm_password']) ?>
                </p>
            <?php endif; ?>
        </div>

        <button class="button-link form-submit" type="submit">Create account</button>
    </form>

    <p>Already have an account? <a href="/login.php">Log in</a>.</p>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
