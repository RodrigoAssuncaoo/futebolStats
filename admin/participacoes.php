<?php
// Painel admin: CRUD das tabelas participation e statistics (relação 1:0..1).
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
            // 1. Ler os dados da participação (campos vazios passam a 0, porque as colunas são NOT NULL)
            $playerId      = (int)($_POST['player_id'] ?? 0);
            $teamId        = (int)($_POST['team_id'] ?? 0);
            $age           = parse_optional_int($_POST['age'] ?? '');
            $matchesPlayed = parse_optional_int($_POST['matches_played'] ?? '') ?? 0;
            $starts        = parse_optional_int($_POST['starts'] ?? '') ?? 0;
            $minutes       = parse_optional_int($_POST['minutes'] ?? '') ?? 0;
            // nineties não é lido: é calculado pelo trigger da BD a partir dos minutos

            // 2. Ler as estatísticas (opcionais; vazio = 0)
            $incluirStats       = isset($_POST['incluir_estatistica']) && $_POST['incluir_estatistica'] === '1';
            $goals              = parse_optional_int($_POST['goals'] ?? '') ?? 0;
            $shots              = parse_optional_float($_POST['shots_p90'] ?? '') ?? 0;
            $shotsOnTarget      = parse_optional_float($_POST['shots_on_target_p90'] ?? '') ?? 0;
            $assists            = parse_optional_float($_POST['assists_p90'] ?? '') ?? 0;
            $passesCompleted    = parse_optional_float($_POST['passes_completed_p90'] ?? '') ?? 0;
            $passCompletionPct  = parse_optional_float($_POST['pass_completion_pct'] ?? '') ?? 0;
            $tackles            = parse_optional_float($_POST['tackles_p90'] ?? '') ?? 0;
            $interceptions      = parse_optional_float($_POST['interceptions_p90'] ?? '') ?? 0;
            $yellowCards        = parse_optional_float($_POST['yellow_cards_p90'] ?? '') ?? 0;
            $redCards           = parse_optional_float($_POST['red_cards_p90'] ?? '') ?? 0;

            // 3. Validar com as mesmas regras dos CHECK da base de dados
            $erro = '';
            if ($action === 'update' && (int)($_POST['id_participation'] ?? 0) <= 0) {
                $erro = 'ID de participação inválido.';
            } elseif ($playerId <= 0 || $teamId <= 0) {
                $erro = 'Selecione um jogador e uma equipa válidos.';
            } elseif ($age === null || $age < 14 || $age > 50) {
                $erro = 'A idade é obrigatória e tem de estar entre 14 e 50 anos.';
            } elseif ($matchesPlayed < 0 || $starts < 0 || $minutes < 0) {
                $erro = 'Jogos, titularidades e minutos não podem ser negativos.';
            } elseif ($starts > $matchesPlayed) {
                $erro = 'As titularidades não podem ser mais do que os jogos.';
            } elseif ($incluirStats && $goals < 0) {
                $erro = 'O número de golos não pode ser negativo.';
            } elseif ($incluirStats && ($passCompletionPct < 0 || $passCompletionPct > 100)) {
                $erro = 'A precisão de passe tem de estar entre 0 e 100%.';
            }

            if ($erro !== '') {
                flash_set('error', $erro);
            } else {
                $pdo->beginTransaction();

                // 4. Gravar a participação
                if ($action === 'create') {
                    $stmtP = $pdo->prepare(
                        'INSERT INTO participation (player_id, team_id, age, matches_played, starts, minutes)
                         VALUES (:player_id, :team_id, :age, :matches_played, :starts, :minutes)'
                    );
                    $stmtP->execute([
                        ':player_id' => $playerId,
                        ':team_id' => $teamId,
                        ':age' => $age,
                        ':matches_played' => $matchesPlayed,
                        ':starts' => $starts,
                        ':minutes' => $minutes,
                    ]);
                    $partId = (int)$pdo->lastInsertId();
                } else {
                    $partId = (int)($_POST['id_participation'] ?? 0);
                    $stmtP = $pdo->prepare(
                        'UPDATE participation
                         SET player_id = :player_id, team_id = :team_id, age = :age,
                             matches_played = :matches_played, starts = :starts, minutes = :minutes
                         WHERE id_participation = :id'
                    );
                    $stmtP->execute([
                        ':player_id' => $playerId,
                        ':team_id' => $teamId,
                        ':age' => $age,
                        ':matches_played' => $matchesPlayed,
                        ':starts' => $starts,
                        ':minutes' => $minutes,
                        ':id' => $partId,
                    ]);
                }

                // 5. Gravar as estatísticas (relação 1:0..1 pela coluna UNIQUE participation_id)
                if ($incluirStats) {
                    $stmtS = $pdo->prepare(
                        'INSERT INTO statistics
                         (participation_id, goals, shots_p90, shots_on_target_p90, assists_p90,
                          passes_completed_p90, pass_completion_pct, tackles_p90, interceptions_p90,
                          yellow_cards_p90, red_cards_p90)
                         VALUES (:participation_id, :goals, :shots, :shots_on_target, :assists,
                                 :passes_completed, :pass_pct, :tackles, :interceptions,
                                 :yellow_cards, :red_cards)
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
                        ':participation_id' => $partId,
                        ':goals' => $goals,
                        ':shots' => $shots,
                        ':shots_on_target' => $shotsOnTarget,
                        ':assists' => $assists,
                        ':passes_completed' => $passesCompleted,
                        ':pass_pct' => $passCompletionPct,
                        ':tackles' => $tackles,
                        ':interceptions' => $interceptions,
                        ':yellow_cards' => $yellowCards,
                        ':red_cards' => $redCards,
                    ]);
                } elseif ($action === 'update') {
                    $delS = $pdo->prepare('DELETE FROM statistics WHERE participation_id = :id');
                    $delS->execute([':id' => $partId]);
                }

                $pdo->commit();
                flash_set('success', $action === 'create'
                    ? 'Participação criada com sucesso.'
                    : 'Participação e estatísticas atualizadas com sucesso.');
            }
        } elseif ($action === 'delete') {
            $partId = (int)($_POST['id_participation'] ?? 0);
            if ($partId > 0) {
                // As estatísticas são apagadas automaticamente (ON DELETE CASCADE)
                $stmt = $pdo->prepare('DELETE FROM participation WHERE id_participation = :id');
                $stmt->execute([':id' => $partId]);
                flash_set('success', 'Participação eliminada com sucesso.');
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

// Listas para selects do formulário
$jogadoresOpts = $pdo->query('SELECT id_player, name, birth_year FROM player ORDER BY name ASC')->fetchAll();
$equipasOpts   = $pdo->query(
    'SELECT t.id_team, t.name, c.name AS competition
     FROM team t
     INNER JOIN competition c ON c.id_competition = t.competition_id
     ORDER BY c.name ASC, t.name ASC'
)->fetchAll();
$competicoes   = $pdo->query('SELECT id_competition, name FROM competition ORDER BY name ASC')->fetchAll();

// Modo edição
$editItem = null;
$editId = parse_optional_int($_GET['edit'] ?? '');
if ($editId !== null && $editId > 0) {
    $stmt = $pdo->prepare(
        'SELECT pa.id_participation, pa.player_id, pa.team_id, pa.age, pa.matches_played,
                pa.starts, pa.minutes, pa.nineties,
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

// Listagem com filtros e paginação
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
    $where[] = 't.competition_id = :competition_id';
    $params[':competition_id'] = $filterComp;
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
    "SELECT pa.id_participation, pa.matches_played, pa.minutes,
            p.name AS player, t.name AS team, c.name AS competition,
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
$participacoes = $stmtList->fetchAll();

$checkedStats = $editItem ? ($editItem['has_stat'] !== null) : true;

render_admin_header('Participações & Estatísticas (CRUD)', 'participacoes');
?>

<section class="card">
    <div class="card-header">
        <h2><?= $editItem ? 'Editar Participação #' . (int)$editItem['id_participation'] : 'Nova Participação & Estatística' ?></h2>
        <?php if ($editItem): ?>
            <a href="<?= e(url('admin/participacoes.php')) ?>" class="btn btn-outline btn-sm">Cancelar edição</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('admin/participacoes.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
            <?php if ($editItem): ?>
                <input type="hidden" name="id_participation" value="<?= (int)$editItem['id_participation'] ?>">
            <?php endif; ?>

            <div class="fieldset-title" style="margin-top:0;">Dados da Participação (Tabela <code>participation</code>)</div>
            <div class="form-grid">
                <div class="form-group">
                    <label for="player_id">Jogador *</label>
                    <select id="player_id" name="player_id" class="form-control" required>
                        <option value="">Selecione um jogador...</option>
                        <?php foreach ($jogadoresOpts as $jo): ?>
                            <option value="<?= (int)$jo['id_player'] ?>"
                                <?= (isset($editItem['player_id']) && (int)$editItem['player_id'] === (int)$jo['id_player']) ? 'selected' : '' ?>>
                                <?= e($jo['name']) ?> (<?= (int)$jo['birth_year'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="team_id">Equipa *</label>
                    <select id="team_id" name="team_id" class="form-control" required>
                        <option value="">Selecione uma equipa...</option>
                        <?php foreach ($equipasOpts as $eo): ?>
                            <option value="<?= (int)$eo['id_team'] ?>"
                                <?= (isset($editItem['team_id']) && (int)$editItem['team_id'] === (int)$eo['id_team']) ? 'selected' : '' ?>>
                                <?= e($eo['name']) ?> — <?= e($eo['competition']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="age">Idade *</label>
                    <input type="number" id="age" name="age" class="form-control" required min="14" max="50"
                           value="<?= e($editItem['age'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="matches_played">Jogos (MP)</label>
                    <input type="number" id="matches_played" name="matches_played" class="form-control" min="0"
                           value="<?= e($editItem['matches_played'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="starts">Titularidades</label>
                    <input type="number" id="starts" name="starts" class="form-control" min="0"
                           value="<?= e($editItem['starts'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="minutes">Minutos</label>
                    <input type="number" id="minutes" name="minutes" class="form-control" min="0"
                           value="<?= e($editItem['minutes'] ?? '') ?>">
                </div>
                <?php if ($editItem): ?>
                    <div class="form-group">
                        <label for="nineties">Jogos 90m (90s) — calculado</label>
                        <input type="text" id="nineties" class="form-control" readonly
                               value="<?= e($editItem['nineties'] ?? '') ?>">
                    </div>
                <?php endif; ?>
            </div>

            <div class="fieldset-title">
                <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;font-weight:700;">
                    <input type="checkbox" name="incluir_estatistica" value="1" <?= $checkedStats ? 'checked' : '' ?>>
                    Incluir Estatísticas (Tabela <code>statistics</code> — relação 1:0..1)
                </label>
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label for="goals">Golos</label>
                    <input type="number" id="goals" name="goals" class="form-control" min="0" value="<?= e($editItem['goals'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="shots_p90">Remates / 90m</label>
                    <input type="number" step="0.01" id="shots_p90" name="shots_p90" class="form-control" min="0" value="<?= e($editItem['shots_p90'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="shots_on_target_p90">Remates Alvo / 90m</label>
                    <input type="number" step="0.01" id="shots_on_target_p90" name="shots_on_target_p90" class="form-control" min="0" value="<?= e($editItem['shots_on_target_p90'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="assists_p90">Assistências / 90m</label>
                    <input type="number" step="0.01" id="assists_p90" name="assists_p90" class="form-control" min="0" value="<?= e($editItem['assists_p90'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="passes_completed_p90">Passes Comp. / 90m</label>
                    <input type="number" step="0.01" id="passes_completed_p90" name="passes_completed_p90" class="form-control" min="0" value="<?= e($editItem['passes_completed_p90'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="pass_completion_pct">Precisão Passe (%)</label>
                    <input type="number" step="0.1" id="pass_completion_pct" name="pass_completion_pct" class="form-control" min="0" max="100" value="<?= e($editItem['pass_completion_pct'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="tackles_p90">Desarmes / 90m</label>
                    <input type="number" step="0.01" id="tackles_p90" name="tackles_p90" class="form-control" min="0" value="<?= e($editItem['tackles_p90'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="interceptions_p90">Interceções / 90m</label>
                    <input type="number" step="0.01" id="interceptions_p90" name="interceptions_p90" class="form-control" min="0" value="<?= e($editItem['interceptions_p90'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="yellow_cards_p90">Amarelos / 90m</label>
                    <input type="number" step="0.01" id="yellow_cards_p90" name="yellow_cards_p90" class="form-control" min="0" value="<?= e($editItem['yellow_cards_p90'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="red_cards_p90">Vermelhos / 90m</label>
                    <input type="number" step="0.01" id="red_cards_p90" name="red_cards_p90" class="form-control" min="0" value="<?= e($editItem['red_cards_p90'] ?? '') ?>">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $editItem ? 'Guardar alterações' : 'Adicionar participação' ?></button>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Lista de Participações (<?= number_format($total, 0, ',', ' ') ?>)</h2>
    </div>
    <div class="card-body" style="padding-bottom:12px;">
        <form method="get" action="<?= e(url('admin/participacoes.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label for="q">Pesquisar jogador ou equipa</label>
                <input type="text" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Ex: Haaland, Chelsea...">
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
                <a href="<?= e(url('admin/participacoes.php')) ?>" class="btn btn-outline">Limpar</a>
            </div>
        </form>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Jogador</th>
                    <th>Equipa</th>
                    <th>Liga</th>
                    <th class="num">Jogos</th>
                    <th class="num">Min</th>
                    <th class="num">Golos</th>
                    <th class="num">Ast/90</th>
                    <th class="num">Passe %</th>
                    <th class="actions">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$participacoes): ?>
                    <tr><td colspan="10" class="muted" style="text-align:center;padding:20px;">Nenhuma participação encontrada.</td></tr>
                <?php else: ?>
                    <?php foreach ($participacoes as $p): ?>
                        <tr>
                            <td><?= (int)$p['id_participation'] ?></td>
                            <td><strong><?= e($p['player']) ?></strong></td>
                            <td><?= e($p['team']) ?></td>
                            <td class="muted"><?= e($p['competition']) ?></td>
                            <td class="num"><?= e($p['matches_played'] ?? '—') ?></td>
                            <td class="num"><?= e($p['minutes'] ?? '—') ?></td>
                            <td class="num"><strong><?= $p['has_stat'] !== null ? e($p['goals']) : '—' ?></strong></td>
                            <td class="num"><?= $p['has_stat'] !== null ? e($p['assists_p90'] ?? '—') : '—' ?></td>
                            <td class="num"><?= ($p['has_stat'] !== null) ? e($p['pass_completion_pct']) . '%' : '—' ?></td>
                            <td class="actions">
                                <a href="<?= e(url('admin/participacoes.php?edit=' . (int)$p['id_participation'])) ?>" class="btn btn-outline btn-sm">Editar</a>
                                <form method="post" action="<?= e(url('admin/participacoes.php')) ?>" class="inline-form"
                                      data-confirm="Eliminar a participação #<?= (int)$p['id_participation'] ?> de '<?= e($p['player']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_participation" value="<?= (int)$p['id_participation'] ?>">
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
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/participacoes.php') . query_with(['page' => 1])) ?>">&laquo;</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/participacoes.php') . query_with(['page' => $pg['page'] - 1])) ?>">&lsaquo; Anterior</a>
                <?php endif; ?>
                <?php if ($pg['page'] < $pg['total_pages']): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/participacoes.php') . query_with(['page' => $pg['page'] + 1])) ?>">Seguinte &rsaquo;</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/participacoes.php') . query_with(['page' => $pg['total_pages']])) ?>">&raquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php render_admin_footer(); ?>
