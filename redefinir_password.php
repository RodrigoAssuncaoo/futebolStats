<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout_public.php';

if (is_logged_in()) {
    redirect('index.php');
}

$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$record = find_valid_token($token, 'password_reset');

if (!$record) {
    flash_set('error', 'The password reset link is invalid, has already been used, or has expired (max validity: 30 minutes).');
    redirect('recuperar_password.php');
}

$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $password = (string)($_POST['password'] ?? '');
    $confirmacao = (string)($_POST['password_confirm'] ?? '');

    if (strlen($password) < 8) {
        $erros[] = 'The new password must be at least 8 characters long.';
    }
    if ($password !== $confirmacao) {
        $erros[] = 'Password confirmation does not match.';
    }

    if (!$erros) {
        $pdo = get_pdo();
        $pdo->beginTransaction();
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $pdo->prepare('UPDATE app_user SET password_hash = :hash WHERE id_app_user = :id');
            $upd->execute([
                ':hash' => $hash,
                ':id'   => (int)$record['app_user_id'],
            ]);
            mark_token_used((int)$record['id_auth_token']);
            $pdo->commit();

            flash_set('success', 'Password updated successfully! You can now sign in.');
            redirect('login.php');
        } catch (Throwable $e) {
            $pdo->rollBack();
            $erros[] = 'Could not update your password. Please try again.';
        }
    }
}

render_public_header('Reset Password', 'login');
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h1>Reset Password</h1>
        <p class="auth-subtitle">Choose a new password for <strong><?= e($record['email']) ?></strong>.</p>

        <?php if ($erros): ?>
            <div class="alert alert-error">
                <ul style="margin:0;padding-left:18px;">
                    <?php foreach ($erros as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('redefinir_password.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <div class="form-group">
                <label for="password">New Password</label>
                <input type="password" id="password" name="password" class="form-control" required minlength="8" autofocus>
                <div class="form-hint">Minimum of 8 characters.</div>
            </div>
            <div class="form-group">
                <label for="password_confirm">Confirm New Password</label>
                <input type="password" id="password_confirm" name="password_confirm" class="form-control" required minlength="8">
            </div>
            <button type="submit" class="btn btn-primary btn-block">Save New Password</button>
        </form>
    </div>
</div>

<?php render_public_footer(); ?>
