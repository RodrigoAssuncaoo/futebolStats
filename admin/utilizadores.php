<?php
// Painel admin: gestão das contas da tabela app_user.
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout_admin.php';

$me = require_admin();
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $nome = trim((string)($_POST['name'] ?? ''));
            $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');
            $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';

            if (mb_strlen($nome) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
                flash_set('error', 'Indique nome válido, email válido e palavra-passe com pelo menos 8 caracteres.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO app_user (name, email, password_hash, role, email_verified, active)
                     VALUES (:name, :email, :hash, :role, 1, 1)'
                );
                $stmt->execute([
                    ':name' => $nome,
                    ':email' => $email,
                    ':hash' => password_hash($password, PASSWORD_DEFAULT),
                    ':role' => $role,
                ]);
                flash_set('success', 'Utilizador "' . $nome . '" criado e verificado com sucesso.');
            }
        } elseif ($action === 'update_role') {
            $id = (int)($_POST['id_app_user'] ?? 0);
            $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';

            if ($id === (int)$me['id_app_user']) {
                flash_set('warning', 'Não pode alterar o seu próprio perfil de administrador.');
            } elseif ($id > 0) {
                $stmt = $pdo->prepare('UPDATE app_user SET role = :role WHERE id_app_user = :id');
                $stmt->execute([':role' => $role, ':id' => $id]);
                flash_set('success', 'Perfil do utilizador atualizado.');
            }
        } elseif ($action === 'toggle_ativo') {
            $id = (int)($_POST['id_app_user'] ?? 0);
            if ($id === (int)$me['id_app_user']) {
                flash_set('warning', 'Não pode desativar a sua própria conta.');
            } elseif ($id > 0) {
                $stmt = $pdo->prepare('UPDATE app_user SET active = IF(active = 1, 0, 1) WHERE id_app_user = :id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'Estado da conta atualizado.');
            }
        } elseif ($action === 'verify_email') {
            $id = (int)($_POST['id_app_user'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE app_user SET email_verified = 1 WHERE id_app_user = :id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'Email marcado como verificado.');
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id_app_user'] ?? 0);
            if ($id === (int)$me['id_app_user']) {
                flash_set('warning', 'Não pode eliminar a sua própria conta.');
            } elseif ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM app_user WHERE id_app_user = :id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'Utilizador eliminado com sucesso.');
            }
        }
    } catch (PDOException $e) {
        flash_set('error', friendly_db_error($e));
    }

    redirect('admin/utilizadores.php');
}

$utilizadores = $pdo->query(
    'SELECT id_app_user, name, email, role, email_verified, active, created_at, last_login
     FROM app_user
     ORDER BY id_app_user ASC'
)->fetchAll();

render_admin_header('Utilizadores (Gestão)', 'utilizadores');
?>

<section class="card">
    <div class="card-header">
        <h2>Novo Utilizador</h2>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('admin/utilizadores.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="form-grid">
                <div class="form-group">
                    <label for="name">Nome *</label>
                    <input type="text" id="name" name="name" class="form-control" required maxlength="100">
                </div>
                <div class="form-group">
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" class="form-control" required maxlength="190">
                </div>
                <div class="form-group">
                    <label for="password">Palavra-passe *</label>
                    <input type="password" id="password" name="password" class="form-control" required minlength="8">
                </div>
                <div class="form-group">
                    <label for="role">Perfil *</label>
                    <select id="role" name="role" class="form-control">
                        <option value="user">Utilizador</option>
                        <option value="admin">Administrador</option>
                    </select>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Criar utilizador</button>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Contas Registadas (<?= count($utilizadores) ?>)</h2>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nome</th>
                    <th>Email</th>
                    <th>Perfil</th>
                    <th>Email Verificado</th>
                    <th>Estado</th>
                    <th>Último Login</th>
                    <th class="actions">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($utilizadores as $u): ?>
                    <?php $isSelf = (int)$u['id_app_user'] === (int)$me['id_app_user']; ?>
                    <tr>
                        <td><?= (int)$u['id_app_user'] ?></td>
                        <td><strong><?= e($u['name']) ?></strong> <?= $isSelf ? '<span class="muted">(tu)</span>' : '' ?></td>
                        <td><?= e($u['email']) ?></td>
                        <td>
                            <span class="badge <?= $u['role'] === 'admin' ? 'badge-admin' : 'badge-user' ?>">
                                <?= e($u['role']) ?>
                            </span>
                        </td>
                        <td>
                            <?php if ((int)$u['email_verified'] === 1): ?>
                                <span class="badge badge-admin">Sim</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Pendente</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ((int)$u['active'] === 1): ?>
                                <span class="badge badge-admin">Ativo</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Inativo</span>
                            <?php endif; ?>
                        </td>
                        <td class="muted"><?= e($u['last_login'] ?? 'Nunca') ?></td>
                        <td class="actions">
                            <?php if ((int)$u['email_verified'] === 0): ?>
                                <form method="post" action="<?= e(url('admin/utilizadores.php')) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="verify_email">
                                    <input type="hidden" name="id_app_user" value="<?= (int)$u['id_app_user'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">Verificar</button>
                                </form>
                            <?php endif; ?>

                            <?php if (!$isSelf): ?>
                                <form method="post" action="<?= e(url('admin/utilizadores.php')) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_role">
                                    <input type="hidden" name="id_app_user" value="<?= (int)$u['id_app_user'] ?>">
                                    <input type="hidden" name="role" value="<?= $u['role'] === 'admin' ? 'user' : 'admin' ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">
                                        <?= $u['role'] === 'admin' ? 'Tornar User' : 'Tornar Admin' ?>
                                    </button>
                                </form>
                                <form method="post" action="<?= e(url('admin/utilizadores.php')) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_ativo">
                                    <input type="hidden" name="id_app_user" value="<?= (int)$u['id_app_user'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">
                                        <?= (int)$u['active'] === 1 ? 'Desativar' : 'Ativar' ?>
                                    </button>
                                </form>
                                <form method="post" action="<?= e(url('admin/utilizadores.php')) ?>" class="inline-form"
                                      data-confirm="Eliminar a conta de '<?= e($u['email']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_app_user" value="<?= (int)$u['id_app_user'] ?>">
                                    <button type="submit" class="btn btn-danger-outline btn-sm">Eliminar</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php render_admin_footer(); ?>
