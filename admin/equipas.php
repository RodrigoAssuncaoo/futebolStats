<?php
// Painel admin: CRUD da tabela team.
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
            $nome = trim((string)($_POST['name'] ?? ''));
            $compId = (int)($_POST['competition_id'] ?? 0);

            if ($nome === '' || mb_strlen($nome) > 60 || $compId <= 0) {
                flash_set('error', 'Indique o nome da equipa (máx. 60 caracteres) e selecione a competição.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO team (name, competition_id) VALUES (:name, :competition_id)');
                $stmt->execute([':name' => $nome, ':competition_id' => $compId]);
                flash_set('success', 'Equipa "' . $nome . '" criada com sucesso.');
            }
        } elseif ($action === 'update') {
            $id = (int)($_POST['id_team'] ?? 0);
            $nome = trim((string)($_POST['name'] ?? ''));
            $compId = (int)($_POST['competition_id'] ?? 0);

            if ($id <= 0 || $nome === '' || mb_strlen($nome) > 60 || $compId <= 0) {
                flash_set('error', 'Dados inválidos para atualizar a equipa.');
            } else {
                $stmt = $pdo->prepare('UPDATE team SET name = :name, competition_id = :competition_id WHERE id_team = :id');
                $stmt->execute([':name' => $nome, ':competition_id' => $compId, ':id' => $id]);
                flash_set('success', 'Equipa atualizada com sucesso.');
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id_team'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM team WHERE id_team = :id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'Equipa eliminada com sucesso.');
            }
        }
    } catch (PDOException $e) {
        flash_set('error', friendly_db_error($e));
    }

    redirect('admin/equipas.php');
}

$competicoes = $pdo->query('SELECT id_competition, name, country FROM competition ORDER BY name ASC')->fetchAll();

$editItem = null;
$editId = parse_optional_int($_GET['edit'] ?? '');
if ($editId !== null && $editId > 0) {
    $stmt = $pdo->prepare('SELECT id_team, name, competition_id FROM team WHERE id_team = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $editItem = $stmt->fetch() ?: null;
}

$q = trim((string)($_GET['q'] ?? ''));
$filterComp = parse_optional_int($_GET['competicao'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = 't.name LIKE :q';
    $params[':q'] = '%' . $q . '%';
}
if ($filterComp !== null) {
    $where[] = 't.competition_id = :competition_id';
    $params[':competition_id'] = $filterComp;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM team t $whereSql");
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();
$pg = pagination_meta($total, $page, 25);

$stmtList = $pdo->prepare(
    "SELECT t.id_team, t.name, c.name AS competition, c.country AS competition_country,
            COUNT(pa.id_participation) AS total_participations
     FROM team t
     INNER JOIN competition c ON c.id_competition = t.competition_id
     LEFT JOIN participation pa ON pa.team_id = t.id_team
     $whereSql
     GROUP BY t.id_team, t.name, c.name, c.country
     ORDER BY c.name ASC, t.name ASC
     LIMIT :limit OFFSET :offset"
);
foreach ($params as $k => $v) {
    $stmtList->bindValue($k, $v);
}
$stmtList->bindValue(':limit', $pg['per_page'], PDO::PARAM_INT);
$stmtList->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
$stmtList->execute();
$equipas = $stmtList->fetchAll();

render_admin_header('Equipas (CRUD)', 'equipas');
?>

<section class="card">
    <div class="card-header">
        <h2><?= $editItem ? 'Editar Equipa #' . (int)$editItem['id_team'] : 'Nova Equipa' ?></h2>
        <?php if ($editItem): ?>
            <a href="<?= e(url('admin/equipas.php')) ?>" class="btn btn-outline btn-sm">Cancelar edição</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('admin/equipas.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
            <?php if ($editItem): ?>
                <input type="hidden" name="id_team" value="<?= (int)$editItem['id_team'] ?>">
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="name">Nome da Equipa *</label>
                    <input type="text" id="name" name="name" class="form-control" required maxlength="60"
                           value="<?= e($editItem['name'] ?? '') ?>" placeholder="Ex: Arsenal">
                </div>
                <div class="form-group">
                    <label for="competition_id">Competição *</label>
                    <select id="competition_id" name="competition_id" class="form-control" required>
                        <option value="">Selecione uma competição...</option>
                        <?php foreach ($competicoes as $c): ?>
                            <option value="<?= (int)$c['id_competition'] ?>"
                                <?= (isset($editItem['competition_id']) && (int)$editItem['competition_id'] === (int)$c['id_competition']) ? 'selected' : '' ?>>
                                <?= e($c['name']) ?> (<?= e($c['country']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editItem ? 'Guardar alterações' : 'Adicionar equipa' ?></button>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Lista de Equipas (<?= $total ?>)</h2>
    </div>
    <div class="card-body" style="padding-bottom:12px;">
        <form method="get" action="<?= e(url('admin/equipas.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label for="q">Pesquisar equipa</label>
                <input type="text" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Ex: Barcelona, Milan...">
            </div>
            <div class="form-group">
                <label for="f_comp">Competição</label>
                <select id="f_comp" name="competicao" class="form-control">
                    <option value="">Todas</option>
                    <?php foreach ($competicoes as $c): ?>
                        <option value="<?= (int)$c['id_competition'] ?>" <?= $filterComp === (int)$c['id_competition'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="flex:0 0 auto;">
                <button type="submit" class="btn btn-primary">Filtrar</button>
                <a href="<?= e(url('admin/equipas.php')) ?>" class="btn btn-outline">Limpar</a>
            </div>
        </form>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Equipa</th>
                    <th>Competição</th>
                    <th class="num">Participações</th>
                    <th class="actions">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$equipas): ?>
                    <tr><td colspan="5" class="muted" style="text-align:center;padding:20px;">Nenhuma equipa encontrada.</td></tr>
                <?php else: ?>
                    <?php foreach ($equipas as $eq): ?>
                        <tr>
                            <td><?= (int)$eq['id_team'] ?></td>
                            <td><strong><?= e($eq['name']) ?></strong></td>
                            <td><?= e($eq['competition']) ?> <span class="muted">(<?= e($eq['competition_country']) ?>)</span></td>
                            <td class="num"><?= (int)$eq['total_participations'] ?></td>
                            <td class="actions">
                                <a href="<?= e(url('admin/equipas.php?edit=' . (int)$eq['id_team'])) ?>" class="btn btn-outline btn-sm">Editar</a>
                                <form method="post" action="<?= e(url('admin/equipas.php')) ?>" class="inline-form"
                                      data-confirm="Eliminar a equipa '<?= e($eq['name']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_team" value="<?= (int)$eq['id_team'] ?>">
                                    <button type="submit" class="btn btn-danger-outline btn-sm">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pg['total_pages'] > 1): ?>
        <div class="pagination">
            <span class="muted">Página <?= $pg['page'] ?> de <?= $pg['total_pages'] ?></span>
            <div class="pagination-links">
                <?php if ($pg['page'] > 1): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/equipas.php') . query_with(['page' => $pg['page'] - 1])) ?>">&lsaquo; Anterior</a>
                <?php endif; ?>
                <?php if ($pg['page'] < $pg['total_pages']): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/equipas.php') . query_with(['page' => $pg['page'] + 1])) ?>">Seguinte &rsaquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php render_admin_footer(); ?>
