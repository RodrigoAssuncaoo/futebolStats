<?php
// Painel admin: CRUD da tabela competition.
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_admin();
$pdo = get_pdo();

// ---------- Ações POST (Criar / Atualizar / Eliminar) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $nome = trim((string)($_POST['name'] ?? ''));
            $pais = trim((string)($_POST['country'] ?? ''));

            if ($nome === '' || mb_strlen($nome) > 50 || $pais === '' || mb_strlen($pais) > 50) {
                flash_set('error', 'Preencha corretamente o nome e o país da competição (máx. 50 caracteres).');
            } else {
                $stmt = $pdo->prepare('INSERT INTO competition (name, country) VALUES (:name, :country)');
                $stmt->execute([':name' => $nome, ':country' => $pais]);
                flash_set('success', 'Competição "' . $nome . '" criada com sucesso.');
            }
        } elseif ($action === 'update') {
            $id = (int)($_POST['id_competition'] ?? 0);
            $nome = trim((string)($_POST['name'] ?? ''));
            $pais = trim((string)($_POST['country'] ?? ''));

            if ($id <= 0 || $nome === '' || mb_strlen($nome) > 50 || $pais === '' || mb_strlen($pais) > 50) {
                flash_set('error', 'Dados inválidos para atualizar a competição.');
            } else {
                $stmt = $pdo->prepare('UPDATE competition SET name = :name, country = :country WHERE id_competition = :id');
                $stmt->execute([':name' => $nome, ':country' => $pais, ':id' => $id]);
                flash_set('success', 'Competição atualizada com sucesso.');
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id_competition'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM competition WHERE id_competition = :id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'Competição eliminada com sucesso.');
            }
        }
    } catch (PDOException $e) {
        flash_set('error', friendly_db_error($e));
    }

    redirect('admin/competicoes.php');
}

// ---------- Modo de edição ----------
$editItem = null;
$editId = parse_optional_int($_GET['edit'] ?? '');
if ($editId !== null && $editId > 0) {
    $stmt = $pdo->prepare('SELECT id_competition, name, country FROM competition WHERE id_competition = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $editItem = $stmt->fetch() ?: null;
}

// ---------- Listagem ----------
$competicoes = $pdo->query(
    'SELECT c.id_competition, c.name, c.country, COUNT(t.id_team) AS total_teams
     FROM competition c
     LEFT JOIN team t ON t.competition_id = c.id_competition
     GROUP BY c.id_competition, c.name, c.country
     ORDER BY c.name ASC'
)->fetchAll();

render_admin_header('Competições (CRUD)', 'competicoes');
?>

<section class="card">
    <div class="card-header">
        <h2><?= $editItem ? 'Editar Competição #' . (int)$editItem['id_competition'] : 'Nova Competição' ?></h2>
        <?php if ($editItem): ?>
            <a href="<?= e(url('admin/competicoes.php')) ?>" class="btn btn-outline btn-sm">Cancelar edição</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('admin/competicoes.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
            <?php if ($editItem): ?>
                <input type="hidden" name="id_competition" value="<?= (int)$editItem['id_competition'] ?>">
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="name">Nome da Competição *</label>
                    <input type="text" id="name" name="name" class="form-control" required maxlength="50"
                           value="<?= e($editItem['name'] ?? '') ?>" placeholder="Ex: Primeira Liga">
                </div>
                <div class="form-group">
                    <label for="country">País *</label>
                    <input type="text" id="country" name="country" class="form-control" required maxlength="50"
                           value="<?= e($editItem['country'] ?? '') ?>" placeholder="Ex: Portugal">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <?= $editItem ? 'Guardar alterações' : 'Adicionar competição' ?>
                </button>
                <?php if ($editItem): ?>
                    <a href="<?= e(url('admin/competicoes.php')) ?>" class="btn btn-outline">Cancelar</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Lista de Competições</h2>
        <span class="muted"><?= count($competicoes) ?> registo(s)</span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nome</th>
                    <th>País</th>
                    <th class="num">Equipas</th>
                    <th class="actions">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$competicoes): ?>
                    <tr><td colspan="5" class="muted" style="text-align:center;padding:20px;">Nenhuma competição registada.</td></tr>
                <?php else: ?>
                    <?php foreach ($competicoes as $c): ?>
                        <tr>
                            <td><?= (int)$c['id_competition'] ?></td>
                            <td><strong><?= e($c['name']) ?></strong></td>
                            <td><?= e($c['country']) ?></td>
                            <td class="num"><?= (int)$c['total_teams'] ?></td>
                            <td class="actions">
                                <a href="<?= e(url('admin/competicoes.php?edit=' . (int)$c['id_competition'])) ?>" class="btn btn-outline btn-sm">Editar</a>
                                <form method="post" action="<?= e(url('admin/competicoes.php')) ?>" class="inline-form"
                                      data-confirm="Eliminar a competição '<?= e($c['name']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_competition" value="<?= (int)$c['id_competition'] ?>">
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
