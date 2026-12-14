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
            $code = strtoupper(trim((string)($_POST['code'] ?? '')));
            $description = trim((string)($_POST['description'] ?? ''));

            if (!preg_match('/^[A-Z]{2}$/', $code) || $description === '' || mb_strlen($description) > 30) {
                flash_set('error', 'Enter a 2-letter code (e.g. GK, DF) and a description (max 30 characters).');
            } else {
                $stmt = $pdo->prepare('INSERT INTO `position` (code, description) VALUES (:code, :description)');
                $stmt->execute([':code' => $code, ':description' => $description]);
                flash_set('success', 'Position "' . $code . '" created successfully.');
            }
        } elseif ($action === 'update') {
            $id = (int)($_POST['id_position'] ?? 0);
            $code = strtoupper(trim((string)($_POST['code'] ?? '')));
            $description = trim((string)($_POST['description'] ?? ''));

            if ($id <= 0 || !preg_match('/^[A-Z]{2}$/', $code) || $description === '' || mb_strlen($description) > 30) {
                flash_set('error', 'Invalid data provided to update the position.');
            } else {
                $stmt = $pdo->prepare('UPDATE `position` SET code = :code, description = :description WHERE id_position = :id');
                $stmt->execute([':code' => $code, ':description' => $description, ':id' => $id]);
                flash_set('success', 'Position updated successfully.');
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id_position'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM `position` WHERE id_position = :id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'Position deleted successfully.');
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
    $stmt = $pdo->prepare('SELECT * FROM `position` WHERE id_position = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $editItem = $stmt->fetch() ?: null;
}

$positions = $pdo->query(
    'SELECT pos.*,
            (SELECT COUNT(*) FROM player p WHERE p.main_position_id = pos.id_position) AS total_primary,
            (SELECT COUNT(*) FROM player p WHERE p.secondary_position_id = pos.id_position) AS total_secondary
     FROM `position` pos
     ORDER BY pos.id_position ASC'
)->fetchAll();

render_admin_header('Positions (CRUD)', 'posicoes');
?>

<section class="card">
    <div class="card-header">
        <h2><?= $editItem ? 'Edit Position #' . (int)$editItem['id_position'] : 'New Position' ?></h2>
        <?php if ($editItem): ?>
            <a href="<?= e(url('admin/posicoes.php')) ?>" class="btn btn-outline btn-sm">Cancel edit</a>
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
                    <label for="code">Code (2 letters) *</label>
                    <input type="text" id="code" name="code" class="form-control" required maxlength="2" minlength="2"
                           pattern="[A-Za-z]{2}" style="text-transform:uppercase;"
                           value="<?= e($editItem['code'] ?? '') ?>" placeholder="E.g. GK">
                </div>
                <div class="form-group">
                    <label for="description">Description *</label>
                    <input type="text" id="description" name="description" class="form-control" required maxlength="30"
                           value="<?= e($editItem['description'] ?? '') ?>" placeholder="E.g. Goalkeeper">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editItem ? 'Save changes' : 'Add position' ?></button>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Positions List</h2>
        <span class="muted"><?= count($positions) ?> record(s)</span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Code</th>
                    <th>Description</th>
                    <th class="num">Primary</th>
                    <th class="num">Secondary</th>
                    <th class="actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$positions): ?>
                    <tr><td colspan="6" class="muted" style="text-align:center;padding:20px;">No positions found.</td></tr>
                <?php else: ?>
                    <?php foreach ($positions as $p): ?>
                        <tr>
                            <td><?= (int)$p['id_position'] ?></td>
                            <td><span class="badge <?= e(pos_badge_class($p['code'])) ?>"><?= e($p['code']) ?></span></td>
                            <td><strong><?= e($p['description']) ?></strong></td>
                            <td class="num"><?= (int)$p['total_primary'] ?></td>
                            <td class="num"><?= (int)$p['total_secondary'] ?></td>
                            <td class="actions">
                                <a href="<?= e(url('admin/posicoes.php?edit=' . (int)$p['id_position'])) ?>" class="btn btn-outline btn-sm">Edit</a>
                                <form method="post" action="<?= e(url('admin/posicoes.php')) ?>" class="inline-form"
                                      data-confirm="Delete position '<?= e($p['code']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_position" value="<?= (int)$p['id_position'] ?>">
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
