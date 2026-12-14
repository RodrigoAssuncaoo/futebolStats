<?php
// Painel admin: CRUD da tabela player.
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_admin();
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create' || $action === 'update') {
            $nome = trim((string)($_POST['name'] ?? ''));
            $anoNasc = parse_optional_int($_POST['birth_year'] ?? '');
            $idNacao = parse_optional_int($_POST['nation_id'] ?? '');
            $posPri = (int)($_POST['main_position_id'] ?? 0);
            $posSec = parse_optional_int($_POST['secondary_position_id'] ?? '');

            if ($posSec !== null && $posSec === $posPri) {
                $posSec = null;
            }

            if ($nome === '' || mb_strlen($nome) > 100 || $anoNasc === null || $anoNasc < 1970 || $anoNasc > 2010 || $posPri <= 0) {
                flash_set('error', 'Preencha corretamente o nome, ano de nascimento (1970–2010) e posição principal.');
            } elseif ($action === 'create') {
                $stmt = $pdo->prepare(
                    'INSERT INTO player (name, birth_year, nation_id, main_position_id, secondary_position_id)
                     VALUES (:name, :birth_year, :nation, :main_position, :secondary_position)'
                );
                $stmt->execute([
                    ':name' => $nome,
                    ':birth_year' => $anoNasc,
                    ':nation' => $idNacao,
                    ':main_position' => $posPri,
                    ':secondary_position' => $posSec,
                ]);
                flash_set('success', 'Jogador "' . $nome . '" criado com sucesso.');
            } else {
                $id = (int)($_POST['id_player'] ?? 0);
                if ($id <= 0) {
                    flash_set('error', 'ID de jogador inválido.');
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE player
                         SET name = :name, birth_year = :birth_year, nation_id = :nation,
                             main_position_id = :main_position, secondary_position_id = :secondary_position
                         WHERE id_player = :id'
                    );
                    $stmt->execute([
                        ':name' => $nome,
                        ':birth_year' => $anoNasc,
                        ':nation' => $idNacao,
                        ':main_position' => $posPri,
                        ':secondary_position' => $posSec,
                        ':id' => $id,
                    ]);
                    flash_set('success', 'Jogador atualizado com sucesso.');
                }
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id_player'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM player WHERE id_player = :id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'Jogador eliminado com sucesso.');
            }
        }
    } catch (PDOException $e) {
        flash_set('error', friendly_db_error($e));
    }

    redirect('admin/jogadores.php');
}

$nacoes = $pdo->query('SELECT id_nation, code FROM nation ORDER BY code ASC')->fetchAll();
$posicoes = $pdo->query('SELECT id_position, code, description FROM `position` ORDER BY id_position ASC')->fetchAll();

$editItem = null;
$editId = parse_optional_int($_GET['edit'] ?? '');
if ($editId !== null && $editId > 0) {
    $stmt = $pdo->prepare('SELECT id_player, name, birth_year, nation_id, main_position_id, secondary_position_id
         FROM player
         WHERE id_player = :id
         LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $editItem = $stmt->fetch() ?: null;
}

$q = trim((string)($_GET['q'] ?? ''));
$filterNacao = parse_optional_int($_GET['nation'] ?? '');
$filterPos = parse_optional_int($_GET['posicao'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = 'p.name LIKE :q';
    $params[':q'] = '%' . $q . '%';
}
if ($filterNacao !== null) {
    $where[] = 'p.nation_id = :nation';
    $params[':nation'] = $filterNacao;
}
if ($filterPos !== null) {
    $where[] = '(p.main_position_id = :pos1 OR p.secondary_position_id = :pos2)';
    $params[':pos1'] = $filterPos;
    $params[':pos2'] = $filterPos;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM player p $whereSql");
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();
$pg = pagination_meta($total, $page, 25);

$stmtList = $pdo->prepare(
    "SELECT p.id_player, p.name, p.birth_year,
            n.code AS nation, mp.code AS main_position, sp.code AS secondary_position,
            (SELECT COUNT(*) FROM participation pa WHERE pa.player_id = p.id_player) AS total_participations
     FROM player p
     LEFT JOIN nation n ON n.id_nation = p.nation_id
     INNER JOIN `position` mp ON mp.id_position = p.main_position_id
     LEFT JOIN `position` sp ON sp.id_position = p.secondary_position_id
     $whereSql
     ORDER BY p.id_player DESC
     LIMIT :limit OFFSET :offset"
);
foreach ($params as $k => $v) {
    $stmtList->bindValue($k, $v);
}
$stmtList->bindValue(':limit', $pg['per_page'], PDO::PARAM_INT);
$stmtList->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
$stmtList->execute();
$jogadores = $stmtList->fetchAll();

render_admin_header('Jogadores (CRUD)', 'jogadores');
?>

<section class="card">
    <div class="card-header">
        <h2><?= $editItem ? 'Editar Jogador #' . (int)$editItem['id_player'] : 'Novo Jogador' ?></h2>
        <?php if ($editItem): ?>
            <a href="<?= e(url('admin/jogadores.php')) ?>" class="btn btn-outline btn-sm">Cancelar edição</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('admin/jogadores.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
            <?php if ($editItem): ?>
                <input type="hidden" name="id_player" value="<?= (int)$editItem['id_player'] ?>">
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="name">Nome Completo *</label>
                    <input type="text" id="name" name="name" class="form-control" required maxlength="100"
                           value="<?= e($editItem['name'] ?? '') ?>" placeholder="Ex: Bruno Fernandes">
                </div>
                <div class="form-group">
                    <label for="birth_year">Ano de Nascimento *</label>
                    <input type="number" id="birth_year" name="birth_year" class="form-control" required min="1970" max="2010"
                           value="<?= e($editItem['birth_year'] ?? '2000') ?>">
                </div>
                <div class="form-group">
                    <label for="nation_id">Nação (opcional)</label>
                    <select id="nation_id" name="nation_id" class="form-control">
                        <option value="">Sem nação</option>
                        <?php foreach ($nacoes as $n): ?>
                            <option value="<?= (int)$n['id_nation'] ?>"
                                <?= (isset($editItem['nation_id']) && (int)$editItem['nation_id'] === (int)$n['id_nation']) ? 'selected' : '' ?>>
                                <?= e($n['code']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="main_position_id">Posição Principal *</label>
                    <select id="main_position_id" name="main_position_id" class="form-control" required>
                        <option value="">Selecione...</option>
                        <?php foreach ($posicoes as $p): ?>
                            <option value="<?= (int)$p['id_position'] ?>"
                                <?= (isset($editItem['main_position_id']) && (int)$editItem['main_position_id'] === (int)$p['id_position']) ? 'selected' : '' ?>>
                                <?= e($p['code']) ?> — <?= e($p['description']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="secondary_position_id">Posição Secundária (opcional)</label>
                    <select id="secondary_position_id" name="secondary_position_id" class="form-control">
                        <option value="">Nenhuma</option>
                        <?php foreach ($posicoes as $p): ?>
                            <option value="<?= (int)$p['id_position'] ?>"
                                <?= (isset($editItem['secondary_position_id']) && (int)$editItem['secondary_position_id'] === (int)$p['id_position']) ? 'selected' : '' ?>>
                                <?= e($p['code']) ?> — <?= e($p['description']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editItem ? 'Guardar alterações' : 'Adicionar jogador' ?></button>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Lista de Jogadores (<?= number_format($total, 0, ',', ' ') ?>)</h2>
    </div>
    <div class="card-body" style="padding-bottom:12px;">
        <form method="get" action="<?= e(url('admin/jogadores.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label for="q">Pesquisar nome</label>
                <input type="text" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Ex: Mbappé, Saka...">
            </div>
            <div class="form-group">
                <label for="f_nacao">Nação</label>
                <select id="f_nacao" name="nation" class="form-control">
                    <option value="">Todas</option>
                    <?php foreach ($nacoes as $n): ?>
                        <option value="<?= (int)$n['id_nation'] ?>" <?= $filterNacao === (int)$n['id_nation'] ? 'selected' : '' ?>>
                            <?= e($n['code']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="f_pos">Posição</label>
                <select id="f_pos" name="posicao" class="form-control">
                    <option value="">Todas</option>
                    <?php foreach ($posicoes as $p): ?>
                        <option value="<?= (int)$p['id_position'] ?>" <?= $filterPos === (int)$p['id_position'] ? 'selected' : '' ?>>
                            <?= e($p['code']) ?> — <?= e($p['description']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="flex:0 0 auto;">
                <button type="submit" class="btn btn-primary">Filtrar</button>
                <a href="<?= e(url('admin/jogadores.php')) ?>" class="btn btn-outline">Limpar</a>
            </div>
        </form>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nome</th>
                    <th class="num">Nascimento</th>
                    <th>Nação</th>
                    <th>Posição</th>
                    <th class="num">Participações</th>
                    <th class="actions">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$jogadores): ?>
                    <tr><td colspan="7" class="muted" style="text-align:center;padding:20px;">Nenhum jogador encontrado.</td></tr>
                <?php else: ?>
                    <?php foreach ($jogadores as $j): ?>
                        <tr>
                            <td><?= (int)$j['id_player'] ?></td>
                            <td>
                                <a href="<?= e(url('jogador.php?id=' . (int)$j['id_player'])) ?>" target="_blank">
                                    <strong><?= e($j['name']) ?></strong>
                                </a>
                            </td>
                            <td class="num"><?= (int)$j['birth_year'] ?></td>
                            <td>
                                <?php if ($j['nation']): ?>
                                    <span class="badge badge-nation"><?= e($j['nation']) ?></span>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-pos">
                                    <?= e($j['main_position']) ?><?= $j['secondary_position'] ? '/' . e($j['secondary_position']) : '' ?>
                                </span>
                            </td>
                            <td class="num"><?= (int)$j['total_participations'] ?></td>
                            <td class="actions">
                                <a href="<?= e(url('admin/jogadores.php?edit=' . (int)$j['id_player'])) ?>" class="btn btn-outline btn-sm">Editar</a>
                                <form method="post" action="<?= e(url('admin/jogadores.php')) ?>" class="inline-form"
                                      data-confirm="Eliminar o jogador '<?= e($j['name']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_player" value="<?= (int)$j['id_player'] ?>">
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
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/jogadores.php') . query_with(['page' => 1])) ?>">&laquo;</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/jogadores.php') . query_with(['page' => $pg['page'] - 1])) ?>">&lsaquo; Anterior</a>
                <?php endif; ?>
                <?php if ($pg['page'] < $pg['total_pages']): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/jogadores.php') . query_with(['page' => $pg['page'] + 1])) ?>">Seguinte &rsaquo;</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/jogadores.php') . query_with(['page' => $pg['total_pages']])) ?>">&raquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php render_admin_footer(); ?>
