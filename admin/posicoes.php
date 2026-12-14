<?php
// Painel admin: CRUD da tabela position.
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_admin();
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $codigo = strtoupper(trim((string)($_POST['code'] ?? '')));
            $descricao = trim((string)($_POST['description'] ?? ''));

            if (!preg_match('/^[A-Z]{2}$/', $codigo) || $descricao === '' || mb_strlen($descricao) > 30) {
                flash_set('error', 'Indique um código de 2 letras (ex: GK, DF) e uma descrição (máx. 30 caracteres).');
            } else {
                $stmt = $pdo->prepare('INSERT INTO `position` (code, description) VALUES (:code, :description)');
                $stmt->execute([':code' => $codigo, ':description' => $descricao]);
                flash_set('success', 'Posição "' . $codigo . '" criada com sucesso.');
            }
        } elseif ($action === 'update') {
            $id = (int)($_POST['id_position'] ?? 0);
            $codigo = strtoupper(trim((string)($_POST['code'] ?? '')));
            $descricao = trim((string)($_POST['description'] ?? ''));

            if ($id <= 0 || !preg_match('/^[A-Z]{2}$/', $codigo) || $descricao === '' || mb_strlen($descricao) > 30) {
                flash_set('error', 'Dados inválidos para atualizar a posição.');
            } else {
                $stmt = $pdo->prepare('UPDATE `position` SET code = :code, description = :description WHERE id_position = :id');
                $stmt->execute([':code' => $codigo, ':description' => $descricao, ':id' => $id]);
                flash_set('success', 'Posição atualizada com sucesso.');
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id_position'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM `position` WHERE id_position = :id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'Posição eliminada com sucesso.');
            }
        }
    } catch (PDOException $e) {
        flash_set('error', friendly_db_error($e));
    }

    redirect('admin/posicoes.php');
}

$editItem = null;
$editId = parse_optional_int($_GET['edit'] ?? '');
if ($editId !== null && $editId > 0) {
    $stmt = $pdo->prepare('SELECT id_position, code, description FROM `position` WHERE id_position = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $editItem = $stmt->fetch() ?: null;
}

$posicoes = $pdo->query(
    'SELECT pos.id_position, pos.code, pos.description,
            (SELECT COUNT(*) FROM player p WHERE p.main_position_id = pos.id_position) AS total_main,
            (SELECT COUNT(*) FROM player p WHERE p.secondary_position_id = pos.id_position) AS total_secondary
     FROM `position` pos
     ORDER BY pos.id_position ASC'
)->fetchAll();

render_admin_header('Posições (CRUD)', 'posicoes');
?>

<section class="card">
    <div class="card-header">
        <h2><?= $editItem ? 'Editar Posição #' . (int)$editItem['id_position'] : 'Nova Posição' ?></h2>
        <?php if ($editItem): ?>
            <a href="<?= e(url('admin/posicoes.php')) ?>" class="btn btn-outline btn-sm">Cancelar edição</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('admin/posicoes.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
            <?php if ($editItem): ?>
                <input type="hidden" name="id_position" value="<?= (int)$editItem['id_position'] ?>">
            <?php endif; ?>

            <div class="form-grid" style="max-width:600px;">
                <div class="form-group">
                    <label for="code">Código (2 letras) *</label>
                    <input type="text" id="code" name="code" class="form-control" required maxlength="2" minlength="2"
                           pattern="[A-Za-z]{2}" style="text-transform:uppercase;"
                           value="<?= e($editItem['code'] ?? '') ?>" placeholder="Ex: GK">
                </div>
                <div class="form-group">
                    <label for="description">Descrição *</label>
                    <input type="text" id="description" name="description" class="form-control" required maxlength="30"
                           value="<?= e($editItem['description'] ?? '') ?>" placeholder="Ex: Guarda-redes">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editItem ? 'Guardar alterações' : 'Adicionar posição' ?></button>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Lista de Posições</h2>
        <span class="muted"><?= count($posicoes) ?> registo(s)</span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Código</th>
                    <th>Descrição</th>
                    <th class="num">Principal</th>
                    <th class="num">Secundária</th>
                    <th class="actions">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$posicoes): ?>
                    <tr><td colspan="6" class="muted" style="text-align:center;padding:20px;">Nenhuma posição registada.</td></tr>
                <?php else: ?>
                    <?php foreach ($posicoes as $p): ?>
                        <tr>
                            <td><?= (int)$p['id_position'] ?></td>
                            <td><span class="badge badge-pos"><?= e($p['code']) ?></span></td>
                            <td><strong><?= e($p['description']) ?></strong></td>
                            <td class="num"><?= (int)$p['total_main'] ?></td>
                            <td class="num"><?= (int)$p['total_secondary'] ?></td>
                            <td class="actions">
                                <a href="<?= e(url('admin/posicoes.php?edit=' . (int)$p['id_position'])) ?>" class="btn btn-outline btn-sm">Editar</a>
                                <form method="post" action="<?= e(url('admin/posicoes.php')) ?>" class="inline-form"
                                      data-confirm="Eliminar a posição '<?= e($p['code']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_position" value="<?= (int)$p['id_position'] ?>">
                                    <button type="submit" class="btn btn-danger-outline btn-sm">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php render_admin_footer(); ?>
