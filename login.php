<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout_public.php';

if (is_logged_in()) {
    redirect(is_admin() ? 'admin/index.php' : 'index.php');
}

$email = '';
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $ip = client_ip();

    if ($email === '' || $password === '') {
        $erro = 'Please enter both your email address and password.';
    } elseif (is_rate_limited('login', $email, $ip, 5, 15)) {
        $erro = 'Too many failed attempts. Please wait 15 minutes before trying again.';
    } else {
        $stmt = get_pdo()->prepare(
            'SELECT id_app_user, name, email, password_hash, role, email_verified, active
             FROM app_user
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            record_attempt('login', $email, $ip, false);
            $erro = 'Invalid email or password.';
        } elseif ((int)$user['active'] !== 1) {
            record_attempt('login', $email, $ip, false);
            $erro = 'This account has been deactivated. Please contact an administrator.';
        } elseif ((int)$user['email_verified'] !== 1) {
            record_attempt('login', $email, $ip, false);
            $erro = 'Please verify your email address first using the link sent during registration.';
        } else {
            record_attempt('login', $email, $ip, true);
            login_session($user);
            flash_set('success', 'Signed in successfully. Welcome back, ' . $user['name'] . '!');
            redirect($user['role'] === 'admin' ? 'admin/index.php' : 'index.php');
        }
    }
}

render_public_header('Sign In', 'login');
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h1>Sign In</h1>
        <p class="auth-subtitle">Access your account or the CRUD administration panel.</p>

        <?php if ($erro !== ''): ?>
            <div class="alert alert-error"><?= e($erro) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('login.php')) ?>">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" class="form-control" required autofocus value="<?= e($email) ?>" placeholder="name@example.com">
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Sign In</button>
        </form>

        <div class="auth-links">
            <a href="<?= e(url('recuperar_password.php')) ?>">Forgot password?</a>
            <a href="<?= e(url('registo.php')) ?>">Create account</a>
        </div>
    </div>
</div>

<?php render_public_footer(); ?>
