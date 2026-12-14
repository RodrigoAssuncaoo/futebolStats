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
        $erro = 'Preencha o email e a palavra-passe.';
    } elseif (is_rate_limited('login', $email, $ip, 5, 15)) {
        $erro = 'Demasiadas tentativas falhadas. Aguarde 15 minutos antes de tentar novamente.';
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
            $erro = 'Credenciais inválidas.';
        } elseif ((int)$user['active'] !== 1) {
            record_attempt('login', $email, $ip, false);
            $erro = 'Esta conta encontra-se desativada. Contacte um administrador.';
        } elseif ((int)$user['email_verified'] !== 1) {
            record_attempt('login', $email, $ip, false);
            $erro = 'Confirme primeiro o seu endereço de email através do link enviado no registo.';
        } else {
            record_attempt('login', $email, $ip, true);
            login_session($user);
            flash_set('success', 'Sessão iniciada com sucesso. Bem-vindo(a), ' . $user['name'] . '!');
            redirect($user['role'] === 'admin' ? 'admin/index.php' : 'index.php');
        }
    }
}

render_public_header('Iniciar Sessão', 'login');
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h1>Iniciar Sessão</h1>
        <p class="auth-subtitle">Aceda à sua conta ou ao painel de administração CRUD.</p>

        <?php if ($erro !== ''): ?>
            <div class="alert alert-error"><?= e($erro) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('login.php')) ?>">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" class="form-control" required autofocus value="<?= e($email) ?>" placeholder="nome@exemplo.pt">
            </div>
            <div class="form-group">
                <label for="password">Palavra-passe</label>
                <input type="password" id="password" name="password" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Entrar</button>
        </form>

        <div class="auth-links">
            <a href="<?= e(url('recuperar_password.php')) ?>">Esqueci-me da palavra-passe</a>
            <a href="<?= e(url('registo.php')) ?>">Criar conta</a>
        </div>
    </div>
</div>

<?php render_public_footer(); ?>
