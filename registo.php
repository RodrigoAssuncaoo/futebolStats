<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout_public.php';

if (is_logged_in()) {
    redirect('index.php');
}

$nome = '';
$email = '';
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $nome = trim((string)($_POST['nome'] ?? ''));
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $confirmacao = (string)($_POST['password_confirm'] ?? '');

    if (mb_strlen($nome) < 2 || mb_strlen($nome) > 100) {
        $erros[] = 'Name must be between 2 and 100 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Please enter a valid email address.';
    }
    if (strlen($password) < 8) {
        $erros[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirmacao) {
        $erros[] = 'Password confirmation does not match.';
    }

    if (!$erros) {
        $pdo = get_pdo();
        $chk = $pdo->prepare('SELECT id_app_user FROM app_user WHERE email = :email LIMIT 1');
        $chk->execute([':email' => $email]);
        if ($chk->fetch()) {
            $erros[] = 'An account with this email address already exists.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $pdo->prepare(
                'INSERT INTO app_user (name, email, password_hash, role, email_verified, active)
                 VALUES (:name, :email, :hash, :role, 0, 1)'
            );
            $ins->execute([
                ':name'  => $nome,
                ':email' => $email,
                ':hash'  => $hash,
                ':role'  => 'user',
            ]);
            $userId = (int)$pdo->lastInsertId();

            // Single-use verification token valid for 24 hours (1440 minutes)
            $token = create_auth_token($userId, 'email_verification', 1440);
            $link = app_url('confirmar_email.php?token=' . urlencode($token));

            $html = '<p>Hello ' . e($nome) . ',</p>'
                . '<p>Thank you for registering on <strong>' . e(APP_NAME) . '</strong>.</p>'
                . '<p>To verify your email address, click the single-use link below (valid for 24 hours):</p>'
                . '<p><a href="' . e($link) . '">' . e($link) . '</a></p>';

            $enviado = enviarMail($email, 'Verify your email — ' . APP_NAME, $html);

            if ($enviado) {
                flash_set('success', 'Account created! We sent a verification link to your email.');
            } else {
                flash_set('warning', 'Account created, but the verification email could not be sent. Please check the SMTP configuration.');
            }
            redirect('login.php');
        }
    }
}

render_public_header('Create Account', 'registo');
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h1>Create Account</h1>
        <p class="auth-subtitle">Sign up and confirm your email address to activate your account.</p>

        <?php if ($erros): ?>
            <div class="alert alert-error">
                <ul style="margin:0;padding-left:18px;">
                    <?php foreach ($erros as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('registo.php')) ?>">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="nome">Full Name</label>
                <input type="text" id="nome" name="nome" class="form-control" required maxlength="100" value="<?= e($nome) ?>">
            </div>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" class="form-control" required maxlength="190" value="<?= e($email) ?>">
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" class="form-control" required minlength="8">
                <div class="form-hint">Minimum of 8 characters.</div>
            </div>
            <div class="form-group">
                <label for="password_confirm">Confirm Password</label>
                <input type="password" id="password_confirm" name="password_confirm" class="form-control" required minlength="8">
            </div>
            <button type="submit" class="btn btn-primary btn-block">Create Account</button>
        </form>

        <div class="auth-links">
            <span class="muted">Already have an account?</span>
            <a href="<?= e(url('login.php')) ?>">Sign In</a>
        </div>
    </div>
</div>

<?php render_public_footer(); ?>
