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
        $erros[] = 'O nome deve ter entre 2 e 100 caracteres.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Indique um endereço de email válido.';
    }
    if (strlen($password) < 8) {
        $erros[] = 'A palavra-passe deve ter pelo menos 8 caracteres.';
    }
    if ($password !== $confirmacao) {
        $erros[] = 'A confirmação da palavra-passe não coincide.';
    }

    if (!$erros) {
        $pdo = get_pdo();
        $chk = $pdo->prepare('SELECT id_app_user FROM app_user WHERE email = :email LIMIT 1');
        $chk->execute([':email' => $email]);
        if ($chk->fetch()) {
            $erros[] = 'Já existe uma conta registada com esse endereço de email.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $pdo->prepare(
                'INSERT INTO app_user (name, email, password_hash, role, email_verified, active)
                 VALUES (:name, :email, :hash, :role, 0, 1)'
            );
            $ins->execute([
                ':name' => $nome,
                ':email' => $email,
                ':hash' => $hash,
                ':role' => 'user',
            ]);
            $userId = (int)$pdo->lastInsertId();

            // Token de uso único válido por 24 horas (1440 minutos)
            $token = create_auth_token($userId, 'email_verification', 1440);
            $link = app_url('confirmar_email.php?token=' . urlencode($token));

            $html = '<p>Olá ' . e($nome) . ',</p>'
                . '<p>Obrigado pelo registo em <strong>' . e(APP_NAME) . '</strong>.</p>'
                . '<p>Para confirmar o seu email, clique no link abaixo (uso único, válido por 24 horas):</p>'
                . '<p><a href="' . e($link) . '">' . e($link) . '</a></p>';

            $enviado = enviarMail($email, 'Confirme o seu email — ' . APP_NAME, $html);

            if ($enviado) {
                flash_set('success', 'Conta criada! Enviámos um link de confirmação para o seu email.');
            } else {
                flash_set('warning', 'Conta criada, mas não foi possível enviar o email de confirmação. Verifique a configuração SMTP.');
            }
            redirect('login.php');
        }
    }
}

render_public_header('Criar Conta', 'registo');
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h1>Criar Conta</h1>
        <p class="auth-subtitle">Registe-se e confirme o seu email para ativar a conta.</p>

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
                <label for="nome">Nome</label>
                <input type="text" id="nome" name="nome" class="form-control" required maxlength="100" value="<?= e($nome) ?>">
            </div>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" class="form-control" required maxlength="190" value="<?= e($email) ?>">
            </div>
            <div class="form-group">
                <label for="password">Palavra-passe</label>
                <input type="password" id="password" name="password" class="form-control" required minlength="8">
                <div class="form-hint">Mínimo de 8 caracteres.</div>
            </div>
            <div class="form-group">
                <label for="password_confirm">Confirmar palavra-passe</label>
                <input type="password" id="password_confirm" name="password_confirm" class="form-control" required minlength="8">
            </div>
            <button type="submit" class="btn btn-primary btn-block">Criar Conta</button>
        </form>

        <div class="auth-links">
            <span class="muted">Já tem conta?</span>
            <a href="<?= e(url('login.php')) ?>">Iniciar sessão</a>
        </div>
    </div>
</div>

<?php render_public_footer(); ?>
