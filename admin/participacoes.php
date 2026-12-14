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
            $playerId      = (int)($_POST['player_id'] ?? 0);
            $teamId        = (int)($_POST['team_id'] ?? 0);
            $age           = parse_optional_int($_POST['age'] ?? '');
            $matchesPlayed = parse_optional_int($_POST['matches_played'] ?? '') ?? 0;
            $starts        = parse_optional_int($_POST['starts'] ?? '') ?? 0;
            $minutes       = parse_optional_int($_POST['minutes'] ?? '') ?? 0;

            $includeStats  = isset($_POST['include_stats']) && $_POST['include_stats'] === '1';
            $goals         = parse_optional_int($_POST['goals'] ?? '') ?? 0;
            $shots         = parse_optional_float($_POST['shots_p90'] ?? '') ?? 0.0;
            $shotsOnTarget = parse_optional_float($_POST['shots_on_target_p90'] ?? '') ?? 0.0;
            $assists       = parse_optional_float($_POST['assists_p90'] ?? '') ?? 0.0;
            $passesCmp     = parse_optional_float($_POST['passes_completed_p90'] ?? '') ?? 0.0;
            $passPct       = parse_optional_float($_POST['pass_completion_pct'] ?? '') ?? 0.0;
            $tackles       = parse_optional_float($_POST['tackles_p90'] ?? '') ?? 0.0;
            $interceptions = parse_optional_float($_POST['interceptions_p90'] ?? '') ?? 0.0;
            $yellows       = parse_optional_float($_POST['yellow_cards_p90'] ?? '') ?? 0.0;
            $reds          = parse_optional_float($_POST['red_cards_p90'] ?? '') ?? 0.0;

            if ($playerId <= 0 || $teamId <= 0) {
                flash_set('error', 'Please select a valid player and team.');
            } elseif ($age === null || $age < 14 || $age > 50) {
                flash_set('error', 'Age is required and must be between 14 and 50.');
            } elseif ($starts > $matchesPlayed) {
                flash_set('error', 'Starts cannot exceed Matches Played.');
            } elseif ($passPct < 0 || $passPct > 100) {
                flash_set('error', 'Pass Accuracy (%) must be between 0 and 100.');
            } else {
                $pdo->beginTransaction();
                if ($action === 'create') {
                    // Trigger trg_participation_bi automatically computes nineties from minutes
                    $stmtP = $pdo->prepare(
                        'INSERT INTO participation (player_id, team_id, age, matches_played, starts, minutes)
                         VALUES (:player_id, :team_id, :age, :mp, :starts, :minutes)'
                    );
                    $stmtP->execute([
                        ':player_id' => $playerId,
                        ':team_id'   => $teamId,
                        ':age'       => $age,
                        ':mp'        => $matchesPlayed,
                        ':starts'    => $starts,
                        ':minutes'   => $minutes,
                    ]);
                    $partId = (int)$pdo->lastInsertId();

                    if ($includeStats) {
                        $stmtS = $pdo->prepare(
                            'INSERT INTO statistics
                             (participation_id, goals, shots_p90, shots_on_target_p90, assists_p90,
                              passes_completed_p90, pass_completion_pct, tackles_p90, interceptions_p90, yellow_cards_p90, red_cards_p90)
                             VALUES (:pid, :goals, :shots, :sot, :assists, :pcmp, :ppct, :tackles, :inter, :yel, :red)'
                        );
                        $stmtS->execute([
                            ':pid'     => $partId,
                            ':goals'   => $goals,
                            ':shots'   => $shots,
                            ':sot'     => $shotsOnTarget,
                            ':assists' => $assists,
                            ':pcmp'    => $passesCmp,
                            ':ppct'    => $passPct,
                            ':tackles' => $tackles,
                            ':inter'   => $interceptions,
                            ':yel'     => $yellows,
                            ':red'     => $reds,
                        ]);
                    }
                    $pdo->commit();
                    flash_set('success', 'Appearance created successfully (90s computed automatically by DB trigger).');
                } else {
                    $partId = (int)($_POST['id_participation'] ?? 0);
                    if ($partId <= 0) {
                        $pdo->rollBack();
                        flash_set('error', 'Invalid appearance ID.');
                    } else {
                        // Trigger trg_participation_bu automatically recalculates nineties from minutes
                        $stmtP = $pdo->prepare(
                            'UPDATE participation
                             SET player_id = :player_id, team_id = :team_id, age = :age,
                                 matches_played = :mp, starts = :starts, minutes = :minutes
                             WHERE id_participation = :id'
                        );
                        $stmtP->execute([
                            ':player_id' => $playerId,
                            ':team_id'   => $teamId,
                            ':age'       => $age,
                            ':mp'        => $matchesPlayed,
                            ':starts'    => $starts,
                            ':minutes'   => $minutes,
                            ':id'        => $partId,
                        ]);

                        if ($includeStats) {
                            $stmtS = $pdo->prepare(
                                'INSERT INTO statistics
                                 (participation_id, goals, shots_p90, shots_on_target_p90, assists_p90,
                                  passes_completed_p90, pass_completion_pct, tackles_p90, interceptions_p90, yellow_cards_p90, red_cards_p90)
                                 VALUES (:pid, :goals, :shots, :sot, :assists, :pcmp, :ppct, :tackles, :inter, :yel, :red)
                                 ON DUPLICATE KEY UPDATE
                                     goals = VALUES(goals),
                                     shots_p90 = VALUES(shots_p90),
                                     shots_on_target_p90 = VALUES(shots_on_target_p90),
                                     assists_p90 = VALUES(assists_p90),
                                     passes_completed_p90 = VALUES(passes_completed_p90),
                                     pass_completion_pct = VALUES(pass_completion_pct),
                                     tackles_p90 = VALUES(tackles_p90),
                                     interceptions_p90 = VALUES(interceptions_p90),
                                     yellow_cards_p90 = VALUES(yellow_cards_p90),
                                     red_cards_p90 = VALUES(red_cards_p90)'
                            );
                            $stmtS->execute([
                                ':pid'     => $partId,
                                ':goals'   => $goals,
                                ':shots'   => $shots,
                                ':sot'     => $shotsOnTarget,
                                ':assists' => $assists,
                                ':pcmp'    => $passesCmp,
                                ':ppct'    => $passPct,
                                ':tackles' => $tackles,
                                ':inter'   => $interceptions,
                                ':yel'     => $yellows,
                                ':red'     => $reds,
                            ]);
                        } else {
                            $delS = $pdo->prepare('DELETE FROM statistics WHERE participation_id = :pid');
                            $delS->execute([':pid' => $partId]);
                        }
                        $pdo->commit();
                        flash_set('success', 'Appearance and statistics updated successfully.');
                    }
                }
            }
        } elseif ($action === 'delete') {
            $partId = (int)($_POST['id_participation'] ?? 0);
            if ($partId > 0) {
                $stmt = $pdo->prepare('DELETE FROM participation WHERE id_participation = :id');
                $stmt->execute([':id' => $partId]);
                flash_set('success', 'Appearance deleted successfully.');
            }
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash_set('error', friendly_db_error($e));
    }

    redirect('admin/participacoes.php');
}

// Form dropdown options
$playersOpts  = $pdo->query('SELECT id_player, name, birth_year FROM player ORDER BY name ASC')->fetchAll();
$teamsOpts    = $pdo->query(
    'SELECT t.id_team, t.name, c.name AS competition
     FROM team t
     INNER JOIN competition c ON c.id_competition = t.competition_id
     ORDER BY c.name ASC, t.name ASC'
)->fetchAll();
$competitions = $pdo->query('SELECT id_competition, name FROM competition ORDER BY name ASC')->fetchAll();

// Edit mode
$editItem = null;
$editId = parse_optional_int($_GET['edit'] ?? '');
if ($editId !== null && $editId > 0) {
    $stmt = $pdo->prepare(
        'SELECT pa.*,
                s.id_statistics AS has_stat,
                s.goals, s.shots_p90, s.shots_on_target_p90, s.assists_p90,
                s.passes_completed_p90, s.pass_completion_pct, s.tackles_p90, s.interceptions_p90,
                s.yellow_cards_p90, s.red_cards_p90
         FROM participation pa
         LEFT JOIN statistics s ON s.participation_id = pa.id_participation
         WHERE pa.id_participation = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $editId]);
    $editItem = $stmt->fetch() ?: null;
}

// Listing with filters and pagination
$q = trim((string)($_GET['q'] ?? ''));
$filterComp = parse_optional_int($_GET['competicao'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(p.name LIKE :q1 OR t.name LIKE :q2)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
}
if ($filterComp !== null) {
    $where[] = 't.competition_id = :comp';
    $params[':comp'] = $filterComp;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmtCount = $pdo->prepare(
    "SELECT COUNT(*)
     FROM participation pa
     INNER JOIN player p ON p.id_player = pa.player_id
     INNER JOIN team t ON t.id_team = pa.team_id
     $whereSql"
);
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();
$pg = pagination_meta($total, $page, 25);

$stmtList = $pdo->prepare(
    "SELECT pa.*, p.name AS player_name, t.name AS team_name, c.name AS competition_name,
            s.id_statistics AS has_stat, s.goals, s.assists_p90, s.pass_completion_pct
     FROM participation pa
     INNER JOIN player p ON p.id_player = pa.player_id
     INNER JOIN team t ON t.id_team = pa.team_id
     INNER JOIN competition c ON c.id_competition = t.competition_id
     LEFT JOIN statistics s ON s.participation_id = pa.id_participation
     $whereSql
     ORDER BY pa.id_participation DESC
     LIMIT :limit OFFSET :offset"
);
foreach ($params as $k => $v) {
    $stmtList->bindValue($k, $v);
}
$stmtList->bindValue(':limit', $pg['per_page'], PDO::PARAM_INT);
$stmtList->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
$stmtList->execute();
$participations = $stmtList->fetchAll();

$checkedStats = $editItem ? ($editItem['has_stat'] !== null) : true;

render_admin_header('Appearances & Statistics (CRUD)', 'participacoes');
?>

<section class="card">
    <div class="card-header">
        <h2><?= $editItem ? 'Edit Appearance #' . (int)$editItem['id_participation'] : 'New Appearance & Statistics' ?></h2>
        <?php if ($editItem): ?>
            <a href="<?= e(url('admin/participacoes.php')) ?>" class="btn btn-outline btn-sm">Cancel edit</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('admin/participacoes.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
            <?php if ($editItem): ?>
                <input type="hidden" name="id_participation" value="<?= (int)$editItem['id_participation'] ?>">
            <?php endif; ?>

            <div class="fieldset-title" style="margin-top:0;">Appearance Details (Table <code>participation</code> — <code>nineties</code> auto-calculated by trigger)</div>
            <div class="form-grid">
                <div class="form-group">
                    <label for="player_id">Player *</label>
                    <select id="player_id" name="player_id" class="form-control" required>
                        <option value="">Select a player...</option>
                        <?php foreach ($playersOpts as $po): ?>
                            <option value="<?= (int)$po['id_player'] ?>"
                                <?= (isset($editItem['player_id']) && (int)$editItem['player_id'] === (int)$po['id_player']) ? 'selected' : '' ?>>
                                <?= e($po['name']) ?> (<?= (int)$po['birth_year'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="team_id">Team *</label>
                    <select id="team_id" name="team_id" class="form-control" required>
                        <option value="">Select a team...</option>
                        <?php foreach ($teamsOpts as $to): ?>
                            <option value="<?= (int)$to['id_team'] ?>"
                                <?= (isset($editItem['team_id']) && (int)$editItem['team_id'] === (int)$to['id_team']) ? 'selected' : '' ?>>
                                <?= e($to['name']) ?> — <?= e($to['competition']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="age">Age (14–50) *</label>
                    <input type="number" id="age" name="age" class="form-control" required min="14" max="50"
                           value="<?= e($editItem['age'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="matches_played">Matches (MP)</label>
                    <input type="number" id="matches_played" name="matches_played" class="form-control" min="0"
                           value="<?= e($editItem['matches_played'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="starts">Starts (&le; MP)</label>
                    <input type="number" id="starts" name="starts" class="form-control" min="0"
                           value="<?= e($editItem['starts'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="minutes">Minutes</label>
                    <input type="number" id="minutes" name="minutes" class="form-control" min="0"
                           value="<?= e($editItem['minutes'] ?? '0') ?>">
                </div>
            </div>

            <div class="fieldset-title">
                <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;font-weight:700;">
                    <input type="checkbox" name="include_stats" value="1" <?= $checkedStats ? 'checked' : '' ?>>
                    Include Statistics (Table <code>statistics</code> — 1:0..1 relationship)
                </label>
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label for="goals">Goals</label>
                    <input type="number" id="goals" name="goals" class="form-control" min="0" value="<?= e($editItem['goals'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="shots_p90">Shots / 90m</label>
                    <input type="number" step="0.01" id="shots_p90" name="shots_p90" class="form-control" min="0" value="<?= e($editItem['shots_p90'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="shots_on_target_p90">Shots on Target / 90m</label>
                    <input type="number" step="0.01" id="shots_on_target_p90" name="shots_on_target_p90" class="form-control" min="0" value="<?= e($editItem['shots_on_target_p90'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="assists_p90">Assists / 90m</label>
                    <input type="number" step="0.01" id="assists_p90" name="assists_p90" class="form-control" min="0" value="<?= e($editItem['assists_p90'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="passes_completed_p90">Passes Completed / 90m</label>
                    <input type="number" step="0.01" id="passes_completed_p90" name="passes_completed_p90" class="form-control" min="0" value="<?= e($editItem['passes_completed_p90'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="pass_completion_pct">Pass Accuracy (%)</label>
                    <input type="number" step="0.1" id="pass_completion_pct" name="pass_completion_pct" class="form-control" min="0" max="100" value="<?= e($editItem['pass_completion_pct'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="tackles_p90">Tackles / 90m</label>
                    <input type="number" step="0.01" id="tackles_p90" name="tackles_p90" class="form-control" min="0" value="<?= e($editItem['tackles_p90'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="interceptions_p90">Interceptions / 90m</label>
                    <input type="number" step="0.01" id="interceptions_p90" name="interceptions_p90" class="form-control" min="0" value="<?= e($editItem['interceptions_p90'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="yellow_cards_p90">Yellow Cards / 90m</label>
                    <input type="number" step="0.01" id="yellow_cards_p90" name="yellow_cards_p90" class="form-control" min="0" value="<?= e($editItem['yellow_cards_p90'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="red_cards_p90">Red Cards / 90m</label>
                    <input type="number" step="0.01" id="red_cards_p90" name="red_cards_p90" class="form-control" min="0" value="<?= e($editItem['red_cards_p90'] ?? '0') ?>">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editItem ? 'Save changes' : 'Add appearance' ?></button>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Appearances List (<?= number_format($total) ?>)</h2>
    </div>
    <div class="card-body" style="padding-bottom:12px;">
        <form method="get" action="<?= e(url('admin/participacoes.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label for="q">Search player or team</label>
                <input type="text" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="E.g. Haaland, Chelsea...">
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
                <a href="<?= e(url('admin/participacoes.php')) ?>" class="btn btn-outline">Reset</a>
            </div>
        </form>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Player</th>
                    <th>Team</th>
                    <th>League</th>
                    <th class="num">MP</th>
                    <th class="num">Min</th>
                    <th class="num">90s</th>
                    <th class="num">Goals</th>
                    <th class="num">Ast/90</th>
                    <th class="num">Pass %</th>
                    <th class="actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$participations): ?>
                    <tr><td colspan="11" class="muted" style="text-align:center;padding:20px;">No appearances found.</td></tr>
                <?php else: ?>
                    <?php foreach ($participations as $p): ?>
                        <tr>
                            <td><?= (int)$p['id_participation'] ?></td>
                            <td><strong><?= e($p['player_name']) ?></strong></td>
                            <td><?= e($p['team_name']) ?></td>
                            <td><span class="badge <?= e(league_badge_class($p['competition_name'])) ?>"><?= e($p['competition_name']) ?></span></td>
                            <td class="num"><?= e($p['matches_played']) ?></td>
                            <td class="num"><?= e($p['minutes']) ?></td>
                            <td class="num"><?= e($p['nineties'] ?? '—') ?></td>
                            <td class="num"><strong><?= $p['has_stat'] !== null ? e($p['goals']) : '—' ?></strong></td>
                            <td class="num"><?= $p['has_stat'] !== null ? e($p['assists_p90']) : '—' ?></td>
                            <td class="num"><?= $p['has_stat'] !== null ? e($p['pass_completion_pct']) . '%' : '—' ?></td>
                            <td class="actions">
                                <a href="<?= e(url('admin/participacoes.php?edit=' . (int)$p['id_participation'])) ?>" class="btn btn-outline btn-sm">Edit</a>
                                <form method="post" action="<?= e(url('admin/participacoes.php')) ?>" class="inline-form"
                                      data-confirm="Delete appearance #<?= (int)$p['id_participation'] ?> for '<?= e($p['player_name']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_participation" value="<?= (int)$p['id_participation'] ?>">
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
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/participacoes.php') . query_with(['page' => 1])) ?>">&laquo;</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/participacoes.php') . query_with(['page' => $pg['page'] - 1])) ?>">&lsaquo; Previous</a>
                <?php endif; ?>
                <?php if ($pg['page'] < $pg['total_pages']): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/participacoes.php') . query_with(['page' => $pg['page'] + 1])) ?>">Next &rsaquo;</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/participacoes.php') . query_with(['page' => $pg['total_pages']])) ?>">&raquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php render_admin_footer(); ?>
