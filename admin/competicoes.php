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
            $country = trim((string)($_POST['country'] ?? ''));

            if ($name === '' || mb_strlen($name) > 50 || $country === '' || mb_strlen($country) > 50) {
                flash_set('error', 'Please enter a valid competition name and country (max 50 characters).');
            } else {
                $stmt = $pdo->prepare('INSERT INTO competition (name, country) VALUES (:name, :country)');
                $stmt->execute([':name' => $name, ':country' => $country]);
                flash_set('success', 'Competition "' . $name . '" created successfully.');
            }
        } elseif ($action === 'update') {
            $id = (int)($_POST['id_competition'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $country = trim((string)($_POST['country'] ?? ''));

            if ($id <= 0 || $name === '' || mb_strlen($name) > 50 || $country === '' || mb_strlen($country) > 50) {
                flash_set('error', 'Invalid data provided to update the competition.');
            } else {
                $stmt = $pdo->prepare('UPDATE competition SET name = :name, country = :country WHERE id_competition = :id');
                $stmt->execute([':name' => $name, ':country' => $country, ':id' => $id]);
                flash_set('success', 'Competition updated successfully.');
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id_competition'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM competition WHERE id_competition = :id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'Competition deleted successfully.');
            }
        }
    } catch (PDOException $e) {
        flash_set('error', friendly_db_error($e));
    }

    redirect('admin/competicoes.php');
}

$editItem = null;
$editId = parse_optional_int($_GET['edit'] ?? '');
if ($editId !== null && $editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM competition WHERE id_competition = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $editItem = $stmt->fetch() ?: null;
}

$competitions = $pdo->query(
    'SELECT c.*, COUNT(t.id_team) AS total_teams
     FROM competition c
     LEFT JOIN team t ON t.competition_id = c.id_competition
     GROUP BY c.id_competition
     ORDER BY c.name ASC'
)->fetchAll();

render_admin_header('Competitions (CRUD)', 'competicoes');
?>

<section class="card">
    <div class="card-header">
        <h2><?= $editItem ? 'Edit Competition #' . (int)$editItem['id_competition'] : 'New Competition' ?></h2>
        <?php if ($editItem): ?>
            <a href="<?= e(url('admin/competicoes.php')) ?>" class="btn btn-outline btn-sm">Cancel edit</a>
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
                    <label for="name">Competition Name *</label>
                    <input type="text" id="name" name="name" class="form-control" required maxlength="50"
                           value="<?= e($editItem['name'] ?? '') ?>" placeholder="E.g. Primeira Liga">
                </div>
                <div class="form-group">
                    <label for="country">Country *</label>
                    <input type="text" id="country" name="country" class="form-control" required maxlength="50"
                           value="<?= e($editItem['country'] ?? '') ?>" placeholder="E.g. Portugal">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <?= $editItem ? 'Save changes' : 'Add competition' ?>
                </button>
                <?php if ($editItem): ?>
                    <a href="<?= e(url('admin/competicoes.php')) ?>" class="btn btn-outline">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Competitions List</h2>
        <span class="muted"><?= count($competitions) ?> record(s)</span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Country</th>
                    <th class="num">Teams</th>
                    <th class="actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$competitions): ?>
                    <tr><td colspan="5" class="muted" style="text-align:center;padding:20px;">No competitions found.</td></tr>
                <?php else: ?>
                    <?php foreach ($competitions as $c): ?>
                        <tr>
                            <td><?= (int)$c['id_competition'] ?></td>
                            <td><span class="badge <?= e(league_badge_class($c['name'])) ?>"><?= e($c['name']) ?></span></td>
                            <td><?= e($c['country']) ?></td>
                            <td class="num"><?= (int)$c['total_teams'] ?></td>
                            <td class="actions">
                                <a href="<?= e(url('admin/competicoes.php?edit=' . (int)$c['id_competition'])) ?>" class="btn btn-outline btn-sm">Edit</a>
                                <form method="post" action="<?= e(url('admin/competicoes.php')) ?>" class="inline-form"
                                      data-confirm="Delete competition '<?= e($c['name']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_competition" value="<?= (int)$c['id_competition'] ?>">
                                    <button type="submit" class="btn btn-danger-outline btn-sm">Delete</button>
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
