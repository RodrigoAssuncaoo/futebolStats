<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout_public.php';

$pdo = get_pdo();

// Database overview counts
$totais = [
    'players'      => (int)$pdo->query('SELECT COUNT(*) FROM player')->fetchColumn(),
    'teams'        => (int)$pdo->query('SELECT COUNT(*) FROM team')->fetchColumn(),
    'competitions' => (int)$pdo->query('SELECT COUNT(*) FROM competition')->fetchColumn(),
    'nations'      => (int)$pdo->query('SELECT COUNT(*) FROM nation')->fetchColumn(),
];

// Scouting filters (league, position, nation, age, minimum minutes, sort)
$q        = trim((string)($_GET['q'] ?? ''));
$compId   = parse_optional_int($_GET['competicao'] ?? '');
$posId    = parse_optional_int($_GET['posicao'] ?? '');
$nacaoId  = parse_optional_int($_GET['nacao'] ?? '');
$minAge   = parse_optional_int($_GET['min_age'] ?? '');
$maxAge   = parse_optional_int($_GET['max_age'] ?? '');
$minMin   = parse_optional_int($_GET['min_min'] ?? '');
$ordenar  = (string)($_GET['ordenar'] ?? 'goals');
$page     = max(1, (int)($_GET['page'] ?? 1));

$competicoes = $pdo->query('SELECT id_competition, name, country FROM competition ORDER BY name')->fetchAll();
$posicoes    = $pdo->query('SELECT id_position, code, description FROM `position` ORDER BY id_position')->fetchAll();
$nacoes      = $pdo->query('SELECT id_nation, code FROM nation ORDER BY code')->fetchAll();

$where  = [];
$params = [];

if ($q !== '') {
    $where[] = '(p.name LIKE :q1 OR t.name LIKE :q2 OR n.code LIKE :q3)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
}
if ($compId !== null) {
    $where[] = 'c.id_competition = :comp';
    $params[':comp'] = $compId;
}
if ($posId !== null) {
    $where[] = '(p.main_position_id = :pos1 OR p.secondary_position_id = :pos2)';
    $params[':pos1'] = $posId;
    $params[':pos2'] = $posId;
}
if ($nacaoId !== null) {
    $where[] = 'p.nation_id = :nacao';
    $params[':nacao'] = $nacaoId;
}
if ($minAge !== null) {
    $where[] = 'pa.age >= :min_age';
    $params[':min_age'] = $minAge;
}
if ($maxAge !== null) {
    $where[] = 'pa.age <= :max_age';
    $params[':max_age'] = $maxAge;
}
if ($minMin !== null) {
    $where[] = 'pa.minutes >= :min_min';
    $params[':min_min'] = $minMin;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$orderMap = [
    'goals'   => 'COALESCE(s.goals, 0) DESC, pa.minutes DESC',
    'assists' => 'COALESCE(s.assists_p90, 0) DESC, pa.minutes DESC',
    'shots'   => 'COALESCE(s.shots_p90, 0) DESC, pa.minutes DESC',
    'passing' => 'COALESCE(s.pass_completion_pct, 0) DESC, pa.minutes DESC',
    'tackles' => 'COALESCE(s.tackles_p90, 0) DESC, pa.minutes DESC',
    'minutes' => 'pa.minutes DESC, p.name ASC',
    'age'     => 'pa.age ASC, pa.minutes DESC',
    'name'    => 'p.name ASC',
];
$orderSql = $orderMap[$ordenar] ?? $orderMap['goals'];

$countSql = "
    SELECT COUNT(*)
    FROM participation pa
    INNER JOIN player p ON p.id_player = pa.player_id
    INNER JOIN team t ON t.id_team = pa.team_id
    INNER JOIN competition c ON c.id_competition = t.competition_id
    LEFT JOIN nation n ON n.id_nation = p.nation_id
    $whereSql
";
$stmtCount = $pdo->prepare($countSql);
$stmtCount->execute($params);
$totalRows = (int)$stmtCount->fetchColumn();

$pg = pagination_meta($totalRows, $page, 20);

$listSql = "
    SELECT
        pa.id_participation,
        p.id_player,
        p.name AS player_name,
        n.code AS nation,
        mp.code AS main_pos,
        sp.code AS sec_pos,
        t.name AS team_name,
        c.name AS competition_name,
        pa.age,
        pa.matches_played,
        pa.minutes,
        s.goals,
        s.assists_p90,
        s.pass_completion_pct
    FROM participation pa
    INNER JOIN player p ON p.id_player = pa.player_id
    INNER JOIN `position` mp ON mp.id_position = p.main_position_id
    LEFT JOIN `position` sp ON sp.id_position = p.secondary_position_id
    LEFT JOIN nation n ON n.id_nation = p.nation_id
    INNER JOIN team t ON t.id_team = pa.team_id
    INNER JOIN competition c ON c.id_competition = t.competition_id
    LEFT JOIN statistics s ON s.participation_id = pa.id_participation
    $whereSql
    ORDER BY $orderSql
    LIMIT :limit OFFSET :offset
";
$stmtList = $pdo->prepare($listSql);
foreach ($params as $k => $v) {
    $stmtList->bindValue($k, $v);
}
$stmtList->bindValue(':limit', $pg['per_page'], PDO::PARAM_INT);
$stmtList->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
$stmtList->execute();
$registos = $stmtList->fetchAll();

render_public_header('Scout Players — 2022–2023 Database', 'home');
?>

<section class="hero-card">
    <div>
        <div class="hero-eyebrow">&#9917; Big 5 European Leagues &middot; 2022–2023</div>
        <h1>Football Scouting Database</h1>
        <p>
            Discover, filter, rank, and compare players across the Premier League, La Liga,
            Serie A, Bundesliga, and Ligue 1 — backed by a normalized MySQL database and full CRUD admin panel.
        </p>
    </div>
    <div class="hero-actions">
        <a href="<?= e(url('rankings.php')) ?>" class="btn btn-primary">Explore Rankings</a>
        <a href="<?= e(url('comparar.php')) ?>" class="btn btn-glass">Compare Players</a>
        <?php if (is_admin()): ?>
            <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-glass">Admin Panel &rarr;</a>
        <?php endif; ?>
    </div>
</section>

<section class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Scouted Players</div>
        <div class="kpi-value"><?= number_format($totais['players']) ?></div>
        <div class="kpi-sub">Unique profiles in <code>player</code></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Clubs</div>
        <div class="kpi-value"><?= number_format($totais['teams']) ?></div>
        <div class="kpi-sub">Teams across top divisions</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Competitions</div>
        <div class="kpi-value"><?= number_format($totais['competitions']) ?></div>
        <div class="kpi-sub">Big 5 European leagues</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Nationalities</div>
        <div class="kpi-value"><?= number_format($totais['nations']) ?></div>
        <div class="kpi-sub">FIFA nation codes represented</div>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Advanced Scouting Filters</h2>
        <span class="muted"><strong><?= number_format($totalRows) ?></strong> matching player record(s)</span>
    </div>
    <div class="card-body">
        <form method="get" action="<?= e(url('index.php')) ?>" class="filter-bar">
            <div class="form-group filter-wide">
                <label for="q">Player, Team, or Nation</label>
                <input type="text" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Search e.g. Haaland, Bellingham, Arsenal, POR...">
            </div>
            <div class="form-group">
                <label for="competicao">League</label>
                <select id="competicao" name="competicao" class="form-control">
                    <option value="">All leagues</option>
                    <?php foreach ($competicoes as $c): ?>
                        <option value="<?= (int)$c['id_competition'] ?>" <?= $compId === (int)$c['id_competition'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="posicao">Position</label>
                <select id="posicao" name="posicao" class="form-control">
                    <option value="">All positions</option>
                    <?php foreach ($posicoes as $pos): ?>
                        <option value="<?= (int)$pos['id_position'] ?>" <?= $posId === (int)$pos['id_position'] ? 'selected' : '' ?>>
                            <?= e($pos['code']) ?> — <?= e($pos['description']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="nacao">Nationality</label>
                <select id="nacao" name="nacao" class="form-control">
                    <option value="">All nations</option>
                    <?php foreach ($nacoes as $n): ?>
                        <option value="<?= (int)$n['id_nation'] ?>" <?= $nacaoId === (int)$n['id_nation'] ? 'selected' : '' ?>>
                            <?= e($n['code']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="min_age">Min Age</label>
                <input type="number" id="min_age" name="min_age" class="form-control" min="15" max="45" value="<?= e($minAge ?? '') ?>" placeholder="15">
            </div>
            <div class="form-group">
                <label for="max_age">Max Age</label>
                <input type="number" id="max_age" name="max_age" class="form-control" min="15" max="45" value="<?= e($maxAge ?? '') ?>" placeholder="41">
            </div>
            <div class="form-group">
                <label for="min_min">Min Minutes</label>
                <input type="number" id="min_min" name="min_min" class="form-control" min="0" step="90" value="<?= e($minMin ?? '') ?>" placeholder="e.g. 450">
            </div>
            <div class="form-group">
                <label for="ordenar">Sort By</label>
                <select id="ordenar" name="ordenar" class="form-control">
                    <option value="goals" <?= $ordenar === 'goals' ? 'selected' : '' ?>>Most Goals</option>
                    <option value="assists" <?= $ordenar === 'assists' ? 'selected' : '' ?>>Assists / 90</option>
                    <option value="shots" <?= $ordenar === 'shots' ? 'selected' : '' ?>>Shots / 90</option>
                    <option value="passing" <?= $ordenar === 'passing' ? 'selected' : '' ?>>Pass Accuracy %</option>
                    <option value="tackles" <?= $ordenar === 'tackles' ? 'selected' : '' ?>>Tackles / 90</option>
                    <option value="minutes" <?= $ordenar === 'minutes' ? 'selected' : '' ?>>Most Minutes</option>
                    <option value="age" <?= $ordenar === 'age' ? 'selected' : '' ?>>Youngest</option>
                    <option value="name" <?= $ordenar === 'name' ? 'selected' : '' ?>>Name (A–Z)</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="<?= e(url('index.php')) ?>" class="btn btn-outline">Reset</a>
            </div>
        </form>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Player</th>
                    <th>Pos</th>
                    <th>League</th>
                    <th class="num">Age</th>
                    <th class="num">MP</th>
                    <th class="num">Min</th>
                    <th class="num">Goals</th>
                    <th class="num">Ast/90</th>
                    <th class="num">Pass %</th>
                    <th class="actions">Scout</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$registos): ?>
                    <tr>
                        <td colspan="10" class="muted" style="text-align:center;padding:34px;">
                            No players matched your scouting criteria. Try broadening your filters.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($registos as $r): ?>
                        <?php $pct = $r['pass_completion_pct'] !== null ? min(100, max(0, (float)$r['pass_completion_pct'])) : null; ?>
                        <tr>
                            <td>
                                <div class="player-cell">
                                    <span class="avatar <?= e(pos_avatar_class($r['main_pos'])) ?>">
                                        <?= e(player_initials($r['player_name'])) ?>
                                    </span>
                                    <div>
                                        <a href="<?= e(url('jogador.php?id=' . (int)$r['id_player'])) ?>" class="player-name-link">
                                            <?= e($r['player_name']) ?>
                                        </a>
                                        <span class="player-sub">
                                            <?= e($r['team_name']) ?>
                                            <?php if ($r['nation']): ?>
                                                &middot; <?= e($r['nation']) ?>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e(pos_badge_class($r['main_pos'])) ?>">
                                    <?= e($r['main_pos']) ?><?= $r['sec_pos'] ? '/' . e($r['sec_pos']) : '' ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= e(league_badge_class($r['competition_name'])) ?>">
                                    <?= e($r['competition_name']) ?>
                                </span>
                            </td>
                            <td class="num"><?= e($r['age']) ?></td>
                            <td class="num"><?= e($r['matches_played']) ?></td>
                            <td class="num"><?= number_format((int)$r['minutes']) ?></td>
                            <td class="num">
                                <?php if ($r['goals'] !== null && (int)$r['goals'] > 0): ?>
                                    <span class="stat-pill"><?= (int)$r['goals'] ?></span>
                                <?php else: ?>
                                    <span class="muted"><?= e($r['goals'] ?? '—') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?= $r['assists_p90'] !== null ? e($r['assists_p90']) : '—' ?></td>
                            <td class="num">
                                <?php if ($pct !== null): ?>
                                    <div class="mini-bar-wrap">
                                        <div class="mini-bar">
                                            <div class="mini-bar-fill" style="width:<?= $pct ?>%;"></div>
                                        </div>
                                        <span><?= e($r['pass_completion_pct']) ?>%</span>
                                    </div>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="actions">
                                <a href="<?= e(url('comparar.php?p1=' . (int)$r['id_participation'])) ?>" class="btn btn-outline btn-xs" title="Compare this player">Compare</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pg['total_pages'] > 1): ?>
        <div class="pagination">
            <span class="muted">Page <strong><?= $pg['page'] ?></strong> of <strong><?= $pg['total_pages'] ?></strong></span>
            <div class="pagination-links">
                <?php if ($pg['page'] > 1): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('index.php') . query_with(['page' => 1])) ?>">&laquo; First</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('index.php') . query_with(['page' => $pg['page'] - 1])) ?>">&lsaquo; Previous</a>
                <?php endif; ?>
                <?php if ($pg['page'] < $pg['total_pages']): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('index.php') . query_with(['page' => $pg['page'] + 1])) ?>">Next &rsaquo;</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('index.php') . query_with(['page' => $pg['total_pages']])) ?>">Last &raquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php render_public_footer(); ?>
