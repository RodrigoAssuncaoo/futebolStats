<?php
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
            $name = trim((string)($_POST['name'] ?? ''));
            $birthYear = parse_optional_int($_POST['birth_year'] ?? '');
            $nationId = parse_optional_int($_POST['nation_id'] ?? '');
            $mainPos = (int)($_POST['main_position_id'] ?? 0);
            $secPos = parse_optional_int($_POST['secondary_position_id'] ?? '');

            if ($secPos !== null && $secPos === $mainPos) {
                $secPos = null;
            }

            // Matches CHECK (birth_year BETWEEN 1970 AND 2010) in database.sql
            if ($name === '' || mb_strlen($name) > 100 || $birthYear === null || $birthYear < 1970 || $birthYear > 2010 || $mainPos <= 0) {
                flash_set('error', 'Please enter a valid name, birth year (1970–2010), and primary position.');
            } elseif ($action === 'create') {
                $stmt = $pdo->prepare(
                    'INSERT INTO player (name, birth_year, nation_id, main_position_id, secondary_position_id)
                     VALUES (:name, :birth_year, :nation, :main_pos, :sec_pos)'
                );
                $stmt->execute([
                    ':name'       => $name,
                    ':birth_year' => $birthYear,
                    ':nation'     => $nationId,
                    ':main_pos'   => $mainPos,
                    ':sec_pos'    => $secPos,
                ]);
                flash_set('success', 'Player "' . $name . '" created successfully.');
            } else {
                $id = (int)($_POST['id_player'] ?? 0);
                if ($id <= 0) {
                    flash_set('error', 'Invalid player ID.');
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE player
                         SET name = :name, birth_year = :birth_year, nation_id = :nation,
                             main_position_id = :main_pos, secondary_position_id = :sec_pos
                         WHERE id_player = :id'
                    );
                    $stmt->execute([
                        ':name'       => $name,
                        ':birth_year' => $birthYear,
                        ':nation'     => $nationId,
                        ':main_pos'   => $mainPos,
                        ':sec_pos'    => $secPos,
                        ':id'         => $id,
                    ]);
                    flash_set('success', 'Player updated successfully.');
                }
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id_player'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM player WHERE id_player = :id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'Player deleted successfully.');
            }
        }
    } catch (PDOException $e) {
        flash_set('error', friendly_db_error($e));
    }

    redirect('admin/jogadores.php');
}

$nations   = $pdo->query('SELECT id_nation, code FROM nation ORDER BY code ASC')->fetchAll();
$positions = $pdo->query('SELECT id_position, code, description FROM `position` ORDER BY id_position ASC')->fetchAll();

$editItem = null;
$editId = parse_optional_int($_GET['edit'] ?? '');
if ($editId !== null && $editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM player WHERE id_player = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $editItem = $stmt->fetch() ?: null;
}

$q = trim((string)($_GET['q'] ?? ''));
$filterNation = parse_optional_int($_GET['nacao'] ?? '');
$filterPos = parse_optional_int($_GET['posicao'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = 'p.name LIKE :q';
    $params[':q'] = '%' . $q . '%';
}
if ($filterNation !== null) {
    $where[] = 'p.nation_id = :nation';
    $params[':nation'] = $filterNation;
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
    "SELECT p.*, n.code AS nation,
            mp.code AS main_pos, sp.code AS sec_pos,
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
$players = $stmtList->fetchAll();

render_admin_header('Players (CRUD)', 'jogadores');
?>

<section class="card">
    <div class="card-header">
        <h2><?= $editItem ? 'Edit Player #' . (int)$editItem['id_player'] : 'New Player' ?></h2>
        <?php if ($editItem): ?>
            <a href="<?= e(url('admin/jogadores.php')) ?>" class="btn btn-outline btn-sm">Cancel edit</a>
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
                    <label for="name">Full Name *</label>
                    <input type="text" id="name" name="name" class="form-control" required maxlength="100"
                           value="<?= e($editItem['name'] ?? '') ?>" placeholder="E.g. Bruno Fernandes">
                </div>
                <div class="form-group">
                    <label for="birth_year">Birth Year (1970–2010) *</label>
                    <input type="number" id="birth_year" name="birth_year" class="form-control" required min="1970" max="2010"
                           value="<?= e($editItem['birth_year'] ?? '2000') ?>">
                </div>
                <div class="form-group">
                    <label for="nation_id">Nation (optional)</label>
                    <select id="nation_id" name="nation_id" class="form-control">
                        <option value="">None</option>
                        <?php foreach ($nations as $n): ?>
                            <option value="<?= (int)$n['id_nation'] ?>"
                                <?= (isset($editItem['nation_id']) && (int)$editItem['nation_id'] === (int)$n['id_nation']) ? 'selected' : '' ?>>
                                <?= e($n['code']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="main_position_id">Primary Position *</label>
                    <select id="main_position_id" name="main_position_id" class="form-control" required>
                        <option value="">Select...</option>
                        <?php foreach ($positions as $p): ?>
                            <option value="<?= (int)$p['id_position'] ?>"
                                <?= (isset($editItem['main_position_id']) && (int)$editItem['main_position_id'] === (int)$p['id_position']) ? 'selected' : '' ?>>
                                <?= e($p['code']) ?> — <?= e($p['description']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="secondary_position_id">Secondary Position (optional)</label>
                    <select id="secondary_position_id" name="secondary_position_id" class="form-control">
                        <option value="">None</option>
                        <?php foreach ($positions as $p): ?>
                            <option value="<?= (int)$p['id_position'] ?>"
                                <?= (isset($editItem['secondary_position_id']) && (int)$editItem['secondary_position_id'] === (int)$p['id_position']) ? 'selected' : '' ?>>
                                <?= e($p['code']) ?> — <?= e($p['description']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editItem ? 'Save changes' : 'Add player' ?></button>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Players List (<?= number_format($total) ?>)</h2>
    </div>
    <div class="card-body" style="padding-bottom:12px;">
        <form method="get" action="<?= e(url('admin/jogadores.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label for="q">Search name</label>
                <input type="text" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="E.g. Mbappé, Saka...">
            </div>
            <div class="form-group">
                <label for="f_nacao">Nation</label>
                <select id="f_nacao" name="nacao" class="form-control">
                    <option value="">All</option>
                    <?php foreach ($nations as $n): ?>
                        <option value="<?= (int)$n['id_nation'] ?>" <?= $filterNation === (int)$n['id_nation'] ? 'selected' : '' ?>>
                            <?= e($n['code']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="f_pos">Position</label>
                <select id="f_pos" name="posicao" class="form-control">
                    <option value="">All</option>
                    <?php foreach ($positions as $p): ?>
                        <option value="<?= (int)$p['id_position'] ?>" <?= $filterPos === (int)$p['id_position'] ? 'selected' : '' ?>>
                            <?= e($p['code']) ?> — <?= e($p['description']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?= e(url('admin/jogadores.php')) ?>" class="btn btn-outline">Reset</a>
            </div>
        </form>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th class="num">Born</th>
                    <th>Nation</th>
                    <th>Position</th>
                    <th class="num">Appearances</th>
                    <th class="actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$players): ?>
                    <tr><td colspan="7" class="muted" style="text-align:center;padding:20px;">No players found.</td></tr>
                <?php else: ?>
                    <?php foreach ($players as $j): ?>
                        <tr>
                            <td><?= (int)$j['id_player'] ?></td>
                            <td>
                                <a href="<?= e(url('jogador.php?id=' . (int)$j['id_player'])) ?>" target="_blank" class="player-name-link">
                                    <?= e($j['name']) ?>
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
                                <span class="badge <?= e(pos_badge_class($j['main_pos'])) ?>">
                                    <?= e($j['main_pos']) ?><?= $j['sec_pos'] ? '/' . e($j['sec_pos']) : '' ?>
                                </span>
                            </td>
                            <td class="num"><?= (int)$j['total_participations'] ?></td>
                            <td class="actions">
                                <a href="<?= e(url('admin/jogadores.php?edit=' . (int)$j['id_player'])) ?>" class="btn btn-outline btn-sm">Edit</a>
                                <form method="post" action="<?= e(url('admin/jogadores.php')) ?>" class="inline-form"
                                      data-confirm="Delete player '<?= e($j['name']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_player" value="<?= (int)$j['id_player'] ?>">
                                    <button type="submit" class="btn btn-danger-outline btn-sm">Delete</button>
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
            <span class="muted">Page <?= $pg['page'] ?> of <?= $pg['total_pages'] ?></span>
            <div class="pagination-links">
                <?php if ($pg['page'] > 1): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/jogadores.php') . query_with(['page' => 1])) ?>">&laquo;</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/jogadores.php') . query_with(['page' => $pg['page'] - 1])) ?>">&lsaquo; Previous</a>
                <?php endif; ?>
                <?php if ($pg['page'] < $pg['total_pages']): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/jogadores.php') . query_with(['page' => $pg['page'] + 1])) ?>">Next &rsaquo;</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/jogadores.php') . query_with(['page' => $pg['total_pages']])) ?>">&raquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php render_admin_footer(); ?>
