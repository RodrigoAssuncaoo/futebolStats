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
        if ($action === 'create') {
            $name = trim((string)($_POST['name'] ?? ''));
            $compId = (int)($_POST['competition_id'] ?? 0);

            if ($name === '' || mb_strlen($name) > 60 || $compId <= 0) {
                flash_set('error', 'Enter a team name (max 60 characters) and select a competition.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO team (name, competition_id) VALUES (:name, :comp)');
                $stmt->execute([':name' => $name, ':comp' => $compId]);
                flash_set('success', 'Team "' . $name . '" created successfully.');
            }
        } elseif ($action === 'update') {
            $id = (int)($_POST['id_team'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $compId = (int)($_POST['competition_id'] ?? 0);

            if ($id <= 0 || $name === '' || mb_strlen($name) > 60 || $compId <= 0) {
                flash_set('error', 'Invalid data provided to update the team.');
            } else {
                $stmt = $pdo->prepare('UPDATE team SET name = :name, competition_id = :comp WHERE id_team = :id');
                $stmt->execute([':name' => $name, ':comp' => $compId, ':id' => $id]);
                flash_set('success', 'Team updated successfully.');
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id_team'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM team WHERE id_team = :id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'Team deleted successfully.');
            }
        }
    } catch (PDOException $e) {
        flash_set('error', friendly_db_error($e));
    }

    redirect('admin/equipas.php');
}

$competitions = $pdo->query('SELECT id_competition, name, country FROM competition ORDER BY name ASC')->fetchAll();

$editItem = null;
$editId = parse_optional_int($_GET['edit'] ?? '');
if ($editId !== null && $editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM team WHERE id_team = :id LIMIT 1');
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
    $where[] = 't.competition_id = :comp';
    $params[':comp'] = $filterComp;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM team t $whereSql");
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();
$pg = pagination_meta($total, $page, 25);

$stmtList = $pdo->prepare(
    "SELECT t.*, c.name AS competition_name, c.country AS competition_country,
            COUNT(pa.id_participation) AS total_participations
     FROM team t
     INNER JOIN competition c ON c.id_competition = t.competition_id
     LEFT JOIN participation pa ON pa.team_id = t.id_team
     $whereSql
     GROUP BY t.id_team
     ORDER BY c.name ASC, t.name ASC
     LIMIT :limit OFFSET :offset"
);
foreach ($params as $k => $v) {
    $stmtList->bindValue($k, $v);
}
$stmtList->bindValue(':limit', $pg['per_page'], PDO::PARAM_INT);
$stmtList->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
$stmtList->execute();
$teams = $stmtList->fetchAll();

render_admin_header('Teams (CRUD)', 'equipas');
?>

<section class="card">
    <div class="card-header">
        <h2><?= $editItem ? 'Edit Team #' . (int)$editItem['id_team'] : 'New Team' ?></h2>
        <?php if ($editItem): ?>
            <a href="<?= e(url('admin/equipas.php')) ?>" class="btn btn-outline btn-sm">Cancel edit</a>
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
                    <label for="name">Team Name *</label>
                    <input type="text" id="name" name="name" class="form-control" required maxlength="60"
                           value="<?= e($editItem['name'] ?? '') ?>" placeholder="E.g. Arsenal">
                </div>
                <div class="form-group">
                    <label for="competition_id">Competition *</label>
                    <select id="competition_id" name="competition_id" class="form-control" required>
                        <option value="">Select a competition...</option>
                        <?php foreach ($competitions as $c): ?>
                            <option value="<?= (int)$c['id_competition'] ?>"
                                <?= (isset($editItem['competition_id']) && (int)$editItem['competition_id'] === (int)$c['id_competition']) ? 'selected' : '' ?>>
                                <?= e($c['name']) ?> (<?= e($c['country']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editItem ? 'Save changes' : 'Add team' ?></button>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Teams List (<?= $total ?>)</h2>
    </div>
    <div class="card-body" style="padding-bottom:12px;">
        <form method="get" action="<?= e(url('admin/equipas.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label for="q">Search team</label>
                <input type="text" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="E.g. Barcelona, Milan...">
            </div>
            <div class="form-group">
                <label for="f_comp">Competition</label>
                <select id="f_comp" name="competicao" class="form-control">
                    <option value="">All</option>
                    <?php foreach ($competitions as $c): ?>
                        <option value="<?= (int)$c['id_competition'] ?>" <?= $filterComp === (int)$c['id_competition'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?= e(url('admin/equipas.php')) ?>" class="btn btn-outline">Reset</a>
            </div>
        </form>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Team</th>
                    <th>Competition</th>
                    <th class="num">Appearances</th>
                    <th class="actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$teams): ?>
                    <tr><td colspan="5" class="muted" style="text-align:center;padding:20px;">No teams found.</td></tr>
                <?php else: ?>
                    <?php foreach ($teams as $t): ?>
                        <tr>
                            <td><?= (int)$t['id_team'] ?></td>
                            <td><strong><?= e($t['name']) ?></strong></td>
                            <td>
                                <span class="badge <?= e(league_badge_class($t['competition_name'])) ?>"><?= e($t['competition_name']) ?></span>
                                <span class="muted">(<?= e($t['competition_country']) ?>)</span>
                            </td>
                            <td class="num"><?= (int)$t['total_participations'] ?></td>
                            <td class="actions">
                                <a href="<?= e(url('admin/equipas.php?edit=' . (int)$t['id_team'])) ?>" class="btn btn-outline btn-sm">Edit</a>
                                <form method="post" action="<?= e(url('admin/equipas.php')) ?>" class="inline-form"
                                      data-confirm="Delete team '<?= e($t['name']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_team" value="<?= (int)$t['id_team'] ?>">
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
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/equipas.php') . query_with(['page' => $pg['page'] - 1])) ?>">&lsaquo; Previous</a>
                <?php endif; ?>
                <?php if ($pg['page'] < $pg['total_pages']): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/equipas.php') . query_with(['page' => $pg['page'] + 1])) ?>">Next &rsaquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php render_admin_footer(); ?>
