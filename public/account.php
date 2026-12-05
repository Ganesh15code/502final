<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/db.php';

start_secure_session();
require_login();
send_security_headers();

$userId = filter_var(
    $_SESSION['user_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($userId === false) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$pdo = db();
$findUser = $pdo->prepare(
    'SELECT name, email, password_hash
     FROM users
     WHERE id = :user_id
     LIMIT 1'
);
$findUser->execute(['user_id' => $userId]);
$user = $findUser->fetch();

if ($user === false) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$pageTitle = 'Your account | Everest Crate';
$errors = [];
$name = (string) $user['name'];
$successMessage = $_SESSION['_account_success'] ?? null;
unset($_SESSION['_account_success']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $nameInput = $_POST['name'] ?? null;
    $currentPasswordInput = $_POST['current_password'] ?? null;
    $newPasswordInput = $_POST['new_password'] ?? null;
    $confirmPasswordInput = $_POST['confirm_password'] ?? null;

    $name = is_string($nameInput) ? trim($nameInput) : '';
    $currentPassword = is_string($currentPasswordInput) ? $currentPasswordInput : '';
    $newPassword = is_string($newPasswordInput) ? $newPasswordInput : '';
    $confirmPassword = is_string($confirmPasswordInput) ? $confirmPasswordInput : '';

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors['_form'] = 'Your session expired. Please try again.';
    } else {
        if (!is_valid_string_length($name, 2, 60)) {
            $errors['name'] = 'Enter a name between 2 and 60 characters.';
        }

        if (!is_string($currentPasswordInput) || strlen($currentPasswordInput) > 72) {
            $errors['current_password'] = 'The current password is incorrect.';
        } elseif (!password_verify($currentPassword, (string) $user['password_hash'])) {
            $errors['current_password'] = 'The current password is incorrect.';
        }

        if (!is_string($newPasswordInput)) {
            $errors['new_password'] = 'Enter a valid new password.';
        }

        if (!is_string($confirmPasswordInput)) {
            $errors['confirm_password'] = 'Enter a valid password confirmation.';
        }

        if (is_string($newPasswordInput) && is_string($confirmPasswordInput)) {
            if ($newPassword !== '') {
                if (!is_valid_string_length($newPassword, 10, PHP_INT_MAX)) {
                    $errors['new_password'] = 'Use a new password with at least 10 characters.';
                } elseif (strlen($newPassword) > 72) {
                    $errors['new_password'] = 'The password cannot exceed 72 bytes with the current hashing algorithm.';
                }

                if (!hash_equals($newPassword, $confirmPassword)) {
                    $errors['confirm_password'] = 'The passwords do not match.';
                }
            } elseif ($confirmPassword !== '') {
                $errors['confirm_password'] = 'Enter a new password before confirming it.';
            }
        }

        if ($errors === []) {
            $parameters = [
                'name' => $name,
                'user_id' => $userId,
            ];
            $sql = 'UPDATE users SET name = :name';

            if ($newPassword !== '') {
                $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

                if (!is_string($passwordHash)) {
                    throw new RuntimeException('Unable to secure the new password.');
                }

                if (!session_regenerate_id(true)) {
                    throw new RuntimeException('Unable to renew the session after a password change.');
                }

                $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
                $sql .= ', password_hash = :password_hash';
                $parameters['password_hash'] = $passwordHash;
            }

            $sql .= ' WHERE id = :user_id';
            $updateUser = $pdo->prepare($sql);
            $updateUser->execute($parameters);

            $_SESSION['user_name'] = $name;
            $_SESSION['_account_success'] = 'Your account details were updated.';
            header('Location: /account.php', true, 303);
            exit;
        }
    }
}

require dirname(__DIR__) . '/includes/header.php';
?>
<section class="account-panel" aria-labelledby="account-heading">
    <p class="hero__eyebrow">Your Everest Crate profile</p>
    <h1 id="account-heading">Account</h1>

    <dl class="account-details">
        <div>
            <dt>Name</dt>
            <dd><?= e($user['name']) ?></dd>
        </div>
        <div>
            <dt>Email</dt>
            <dd><?= e($user['email']) ?></dd>
        </div>
    </dl>

    <nav class="account-links" aria-label="Account options">
        <a class="button-secondary" href="/orders.php">Order history</a>
        <form class="logout-form" action="/logout.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button class="button-secondary" type="submit">Logout</button>
        </form>
    </nav>

    <?php if (is_string($successMessage) && $successMessage !== ''): ?>
        <p class="form-success" role="status"><?= e($successMessage) ?></p>
    <?php endif; ?>

    <section class="account-edit" aria-labelledby="account-edit-heading">
        <h2 id="account-edit-heading">Update account details</h2>
        <p class="field-hint">Enter your current password to save a name change or set a new password.</p>

        <?php if (isset($errors['_form'])): ?>
            <p class="form-error" role="alert"><?= e($errors['_form']) ?></p>
        <?php endif; ?>

        <form action="/account.php" method="post" novalidate>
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
                <label for="current-password">Current password</label>
                <input
                    id="current-password"
                    name="current_password"
                    type="password"
                    autocomplete="current-password"
                    required
                    <?= isset($errors['current_password']) ? 'aria-invalid="true" aria-describedby="current-password-error"' : '' ?>
                >
                <?php if (isset($errors['current_password'])): ?>
                    <p class="field-error" id="current-password-error">
                        <?= e($errors['current_password']) ?>
                    </p>
                <?php endif; ?>
            </div>

            <div class="form-field">
                <label for="new-password">New password (optional)</label>
                <input
                    id="new-password"
                    name="new_password"
                    type="password"
                    autocomplete="new-password"
                    minlength="10"
                    aria-describedby="new-password-hint<?= isset($errors['new_password']) ? ' new-password-error' : '' ?>"
                    <?= isset($errors['new_password']) ? 'aria-invalid="true"' : '' ?>
                >
                <p class="field-hint" id="new-password-hint">
                    Leave blank to keep your current password. If changing it, use at least 10 characters.
                </p>
                <?php if (isset($errors['new_password'])): ?>
                    <p class="field-error" id="new-password-error"><?= e($errors['new_password']) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-field">
                <label for="confirm-password">Confirm new password</label>
                <input
                    id="confirm-password"
                    name="confirm_password"
                    type="password"
                    autocomplete="new-password"
                    <?= isset($errors['confirm_password']) ? 'aria-invalid="true" aria-describedby="confirm-password-error"' : '' ?>
                >
                <?php if (isset($errors['confirm_password'])): ?>
                    <p class="field-error" id="confirm-password-error">
                        <?= e($errors['confirm_password']) ?>
                    </p>
                <?php endif; ?>
            </div>

            <button class="button-link form-submit" type="submit">Save account changes</button>
        </form>
    </section>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
