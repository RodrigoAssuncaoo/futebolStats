<?php
// Painel admin: CRUD da tabela nation.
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
            if (!preg_match('/^[A-Z]{3}$/', $codigo)) {
                flash_set('error', 'O código da nação deve ter exatamente 3 letras (ex: POR, ESP, BRA).');
            } else {
                $stmt = $pdo->prepare('INSERT INTO nation (code) VALUES (:code)');
                $stmt->execute([':code' => $codigo]);
                flash_set('success', 'Nação "' . $codigo . '" criada com sucesso.');
            }
        } elseif ($action === 'update') {
            $id = (int)($_POST['id_nation'] ?? 0);
            $codigo = strtoupper(trim((string)($_POST['code'] ?? '')));
            if ($id <= 0 || !preg_match('/^[A-Z]{3}$/', $codigo)) {
                flash_set('error', 'Código inválido (deve ter exatamente 3 letras).');
            } else {
                $stmt = $pdo->prepare('UPDATE nation SET code = :code WHERE id_nation = :id');
                $stmt->execute([':code' => $codigo, ':id' => $id]);
                flash_set('success', 'Nação atualizada com sucesso.');
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id_nation'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM nation WHERE id_nation = :id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'Nação eliminada com sucesso (jogadores associados ficam sem nação).');
            }
        }
    } catch (PDOException $e) {
        flash_set('error', friendly_db_error($e));
    }

    redirect('admin/nacoes.php');
}

$editItem = null;
$editId = parse_optional_int($_GET['edit'] ?? '');
if ($editId !== null && $editId > 0) {
    $stmt = $pdo->prepare('SELECT id_nation, code FROM nation WHERE id_nation = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $editItem = $stmt->fetch() ?: null;
}

$q = strtoupper(trim((string)($_GET['q'] ?? '')));
$page = max(1, (int)($_GET['page'] ?? 1));

$whereSql = $q !== '' ? 'WHERE n.code LIKE :q' : '';
$params = $q !== '' ? [':q' => '%' . $q . '%'] : [];

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM nation n $whereSql");
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();
$pg = pagination_meta($total, $page, 25);

$stmtList = $pdo->prepare(
    "SELECT n.id_nation, n.code, COUNT(p.id_player) AS total_players
     FROM nation n
     LEFT JOIN player p ON p.nation_id = n.id_nation
     $whereSql
     GROUP BY n.id_nation, n.code
     ORDER BY n.code ASC
     LIMIT :limit OFFSET :offset"
);
foreach ($params as $k => $v) {
    $stmtList->bindValue($k, $v);
}
$stmtList->bindValue(':limit', $pg['per_page'], PDO::PARAM_INT);
$stmtList->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
$stmtList->execute();
$nacoes = $stmtList->fetchAll();

render_admin_header('Nações (CRUD)', 'nacoes');
?>

<section class="card">
    <div class="card-header">
        <h2><?= $editItem ? 'Editar Nação #' . (int)$editItem['id_nation'] : 'Nova Nação' ?></h2>
        <?php if ($editItem): ?>
            <a href="<?= e(url('admin/nacoes.php')) ?>" class="btn btn-outline btn-sm">Cancelar edição</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('admin/nacoes.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
            <?php if ($editItem): ?>
                <input type="hidden" name="id_nation" value="<?= (int)$editItem['id_nation'] ?>">
            <?php endif; ?>

            <div class="form-grid" style="max-width:340px;">
                <div class="form-group">
                    <label for="code">Código FIFA (3 letras) *</label>
                    <input type="text" id="code" name="code" class="form-control" required maxlength="3" minlength="3"
                           pattern="[A-Za-z]{3}" style="text-transform:uppercase;"
                           value="<?= e($editItem['code'] ?? '') ?>" placeholder="Ex: POR">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editItem ? 'Guardar alterações' : 'Adicionar nação' ?></button>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Lista de Nações</h2>
        <form method="get" action="<?= e(url('admin/nacoes.php')) ?>" class="inline-form" style="display:flex;gap:8px;">
            <input type="text" name="q" class="form-control" style="width:160px;" value="<?= e($q) ?>" placeholder="Filtrar código...">
            <button type="submit" class="btn btn-outline btn-sm">Filtrar</button>
            <?php if ($q !== ''): ?>
                <a href="<?= e(url('admin/nacoes.php')) ?>" class="btn btn-outline btn-sm">Limpar</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Código</th>
                    <th class="num">Jogadores</th>
                    <th class="actions">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$nacoes): ?>
                    <tr><td colspan="4" class="muted" style="text-align:center;padding:20px;">Nenhuma nação encontrada.</td></tr>
                <?php else: ?>
                    <?php foreach ($nacoes as $n): ?>
                        <tr>
                            <td><?= (int)$n['id_nation'] ?></td>
                            <td><span class="badge badge-nation"><?= e($n['code']) ?></span></td>
                            <td class="num"><?= (int)$n['total_players'] ?></td>
                            <td class="actions">
                                <a href="<?= e(url('admin/nacoes.php?edit=' . (int)$n['id_nation'])) ?>" class="btn btn-outline btn-sm">Editar</a>
                                <form method="post" action="<?= e(url('admin/nacoes.php')) ?>" class="inline-form"
                                      data-confirm="Eliminar a nação '<?= e($n['code']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_nation" value="<?= (int)$n['id_nation'] ?>">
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
            <span class="muted">Página <?= $pg['page'] ?> de <?= $pg['total_pages'] ?> (<?= $total ?> nações)</span>
            <div class="pagination-links">
                <?php if ($pg['page'] > 1): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/nacoes.php') . query_with(['page' => $pg['page'] - 1])) ?>">&lsaquo; Anterior</a>
                <?php endif; ?>
                <?php if ($pg['page'] < $pg['total_pages']): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/nacoes.php') . query_with(['page' => $pg['page'] + 1])) ?>">Seguinte &rsaquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php render_admin_footer(); ?>
