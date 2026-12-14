<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout_public.php';

if (is_logged_in()) {
    redirect('index.php');
}

$email = '';
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $ip = client_ip();

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Please enter a valid email address.';
    } elseif (is_rate_limited('password_reset', $email, $ip, 5, 15)) {
        $erro = 'Too many recovery requests. Please wait 15 minutes and try again.';
    } else {
        // Record request for email and IP rate limiting
        record_attempt('password_reset', $email, $ip, false);

        $stmt = get_pdo()->prepare(
            'SELECT id_app_user, name, email, active FROM app_user WHERE email = :email LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user && (int)$user['active'] === 1) {
            // Single-use token valid for at most 30 minutes
            $token = create_auth_token((int)$user['id_app_user'], 'password_reset', 30);
            $link = app_url('redefinir_password.php?token=' . urlencode($token));

            $html = '<p>Hello ' . e($user['name']) . ',</p>'
                . '<p>We received a request to reset the password for your <strong>' . e(APP_NAME) . '</strong> account.</p>'
                . '<p>Click the link below to set a new password (single-use, valid for <strong>30 minutes</strong>):</p>'
                . '<p><a href="' . e($link) . '">' . e($link) . '</a></p>'
                . '<p>If you did not request this, you can safely ignore this email.</p>';

            enviarMail($user['email'], 'Password Reset — ' . APP_NAME, $html);
        }

        // Generic response to avoid exposing whether the email is registered
        flash_set('success', 'If an account exists for that email, a password reset link valid for 30 minutes has been sent.');
        redirect('login.php');
    }
}

render_public_header('Forgot Password', 'login');
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h1>Forgot Password</h1>
        <p class="auth-subtitle">We will send a single-use reset link valid for 30 minutes to your email.</p>

        <?php if ($erro !== ''): ?>
            <div class="alert alert-error"><?= e($erro) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('recuperar_password.php')) ?>">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="email">Account Email</label>
                <input type="email" id="email" name="email" class="form-control" required autofocus value="<?= e($email) ?>">
            </div>
            <button type="submit" class="btn btn-primary btn-block">Send Reset Link</button>
        </form>

        <div class="auth-links">
            <a href="<?= e(url('login.php')) ?>">&larr; Back to sign in</a>
        </div>
    </div>
</div>

<?php render_public_footer(); ?>
