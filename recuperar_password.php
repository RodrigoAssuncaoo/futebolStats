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
        $erro = 'Indique um endereço de email válido.';
    } elseif (is_rate_limited('password_reset', $email, $ip, 5, 15)) {
        $erro = 'Demasiados pedidos de recuperação. Aguarde 15 minutos e tente novamente.';
    } else {
        // Regista pedido para controlo de rate limit por email e por IP
        record_attempt('password_reset', $email, $ip, false);

        $stmt = get_pdo()->prepare(
            'SELECT id_app_user, name, email, active FROM app_user WHERE email = :email LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user && (int)$user['active'] === 1) {
            // Token de uso único válido por no máximo 30 minutos (requisito do projeto)
            $token = create_auth_token((int)$user['id_app_user'], 'password_reset', 30);
            $link = app_url('redefinir_password.php?token=' . urlencode($token));

            $html = '<p>Olá ' . e($user['name']) . ',</p>'
                . '<p>Recebemos um pedido para redefinir a palavra-passe da sua conta em <strong>' . e(APP_NAME) . '</strong>.</p>'
                . '<p>Clique no link abaixo para definir uma nova palavra-passe (uso único, válido por <strong>30 minutos</strong>):</p>'
                . '<p><a href="' . e($link) . '">' . e($link) . '</a></p>'
                . '<p>Se não fez este pedido, ignore este email.</p>';

            enviarMail($user['email'], 'Recuperação de palavra-passe — ' . APP_NAME, $html);
        }

        // Mensagem neutra para não expor se o email existe na base de dados
        flash_set('success', 'Se o email existir no sistema, receberá um link de recuperação válido por 30 minutos.');
        redirect('login.php');
    }
}

render_public_header('Recuperar Palavra-passe', 'login');
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h1>Recuperar Palavra-passe</h1>
        <p class="auth-subtitle">Enviaremos um link de uso único válido por 30 minutos para o seu email.</p>

        <?php if ($erro !== ''): ?>
            <div class="alert alert-error"><?= e($erro) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('recuperar_password.php')) ?>">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="email">Email da conta</label>
                <input type="email" id="email" name="email" class="form-control" required autofocus value="<?= e($email) ?>">
            </div>
            <button type="submit" class="btn btn-primary btn-block">Enviar link de recuperação</button>
        </form>

        <div class="auth-links">
            <a href="<?= e(url('login.php')) ?>">&larr; Voltar ao login</a>
        </div>
    </div>
</div>

<?php render_public_footer(); ?>
