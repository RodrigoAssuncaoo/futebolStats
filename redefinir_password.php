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
    flash_set('error', 'O link de recuperação é inválido, já foi utilizado ou expirou (validade máxima: 30 minutos).');
    redirect('recuperar_password.php');
}

$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $password = (string)($_POST['password'] ?? '');
    $confirmacao = (string)($_POST['password_confirm'] ?? '');

    if (strlen($password) < 8) {
        $erros[] = 'A nova palavra-passe deve ter pelo menos 8 caracteres.';
    }
    if ($password !== $confirmacao) {
        $erros[] = 'A confirmação da palavra-passe não coincide.';
    }

    if (!$erros) {
        $pdo = get_pdo();
        $pdo->beginTransaction();
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $pdo->prepare('UPDATE app_user SET password_hash = :hash WHERE id_app_user = :id');
            $upd->execute([
                ':hash' => $hash,
                ':id' => (int)$record['app_user_id'],
            ]);
            mark_token_used((int)$record['id_auth_token']);
            $pdo->commit();

            flash_set('success', 'Palavra-passe atualizada com sucesso! Já pode iniciar sessão.');
            redirect('login.php');
        } catch (Throwable $e) {
            $pdo->rollBack();
            $erros[] = 'Não foi possível atualizar a palavra-passe. Tente novamente.';
        }
    }
}

render_public_header('Redefinir Palavra-passe', 'login');
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h1>Redefinir Palavra-passe</h1>
        <p class="auth-subtitle">Defina uma nova palavra-passe para <strong><?= e($record['email']) ?></strong>.</p>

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
                <label for="password">Nova palavra-passe</label>
                <input type="password" id="password" name="password" class="form-control" required minlength="8" autofocus>
                <div class="form-hint">Mínimo de 8 caracteres.</div>
            </div>
            <div class="form-group">
                <label for="password_confirm">Confirmar nova palavra-passe</label>
                <input type="password" id="password_confirm" name="password_confirm" class="form-control" required minlength="8">
            </div>
            <button type="submit" class="btn btn-primary btn-block">Guardar nova palavra-passe</button>
        </form>
    </div>
</div>

<?php render_public_footer(); ?>
