<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout_public.php';

$pdo = get_pdo();

$categories = [
    'goals' => [
        'label'    => 'Top Scorers',
        'metric'   => 'Goals',
        'subtitle' => 'Total goals scored across the 2022–2023 season.',
        'expr'     => 'COALESCE(s.goals, 0)',
        'min_min'  => 0,
        'decimals' => 0,
        'suffix'   => '',
    ],
    'assists' => [
        'label'    => 'Playmakers (Ast/90)',
        'metric'   => 'Assists / 90',
        'subtitle' => 'Highest assists per 90 minutes (minimum 450 minutes played).',
        'expr'     => 'COALESCE(s.assists_p90, 0)',
        'min_min'  => 450,
        'decimals' => 2,
        'suffix'   => '',
    ],
    'shots' => [
        'label'    => 'Shot Threat (Sh/90)',
        'metric'   => 'Shots / 90',
        'subtitle' => 'Most shots attempted per 90 minutes (minimum 450 minutes played).',
        'expr'     => 'COALESCE(s.shots_p90, 0)',
        'min_min'  => 450,
        'decimals' => 2,
        'suffix'   => '',
    ],
    'passing' => [
        'label'    => 'Passing Accuracy',
        'metric'   => 'Pass %',
        'subtitle' => 'Highest pass completion percentage (minimum 600 minutes played).',
        'expr'     => 'COALESCE(s.pass_completion_pct, 0)',
        'min_min'  => 600,
        'decimals' => 1,
        'suffix'   => '%',
    ],
    'defending' => [
        'label'    => 'Defensive Leaders',
        'metric'   => 'Tkl + Int / 90',
        'subtitle' => 'Combined tackles and interceptions per 90 minutes (minimum 450 minutes played).',
        'expr'     => '(COALESCE(s.tackles_p90, 0) + COALESCE(s.interceptions_p90, 0))',
        'min_min'  => 450,
        'decimals' => 2,
        'suffix'   => '',
    ],
    'minutes' => [
        'label'    => 'Iron Men (Minutes)',
        'metric'   => 'Minutes',
        'subtitle' => 'Most total minutes played in the 2022–2023 campaign.',
        'expr'     => 'COALESCE(pa.minutes, 0)',
        'min_min'  => 0,
        'decimals' => 0,
        'suffix'   => "'",
    ],
];

$catKey = (string)($_GET['cat'] ?? 'goals');
if (!isset($categories[$catKey])) {
    $catKey = 'goals';
}
$cat = $categories[$catKey];

$compId = parse_optional_int($_GET['competicao'] ?? '');
$posId  = parse_optional_int($_GET['posicao'] ?? '');

$competicoes = $pdo->query('SELECT id_competition, name FROM competition ORDER BY name')->fetchAll();
$posicoes    = $pdo->query('SELECT id_position, code, description FROM `position` ORDER BY id_position')->fetchAll();

$where  = ['pa.minutes >= :min_min'];
$params = [':min_min' => $cat['min_min']];

if ($compId !== null) {
    $where[] = 'c.id_competition = :comp';
    $params[':comp'] = $compId;
}
if ($posId !== null) {
    $where[] = '(p.main_position_id = :pos1 OR p.secondary_position_id = :pos2)';
    $params[':pos1'] = $posId;
    $params[':pos2'] = $posId;
}

$whereSql = 'WHERE ' . implode(' AND ', $where);
$metricExpr = $cat['expr'];

$sql = "
    SELECT
        pa.id_participation,
        p.id_player,
        p.name AS player_name,
        n.code AS nation,
        mp.code AS main_pos,
        t.name AS team_name,
        c.name AS competition_name,
        pa.age,
        pa.matches_played,
        pa.minutes,
        s.goals,
        s.assists_p90,
        s.pass_completion_pct,
        ($metricExpr) AS metric_val
    FROM participation pa
    INNER JOIN player p ON p.id_player = pa.player_id
    INNER JOIN `position` mp ON mp.id_position = p.main_position_id
    LEFT JOIN nation n ON n.id_nation = p.nation_id
    INNER JOIN team t ON t.id_team = pa.team_id
    INNER JOIN competition c ON c.id_competition = t.competition_id
    INNER JOIN statistics s ON s.participation_id = pa.id_participation
    $whereSql
    ORDER BY metric_val DESC, pa.minutes DESC
    LIMIT 25
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$leaders = $stmt->fetchAll();

$podium = array_slice($leaders, 0, 3);
$topVal = $leaders ? max(0.01, (float)$leaders[0]['metric_val']) : 1.0;

render_public_header($cat['label'] . ' — Rankings', 'rankings');
?>

<section class="hero-card">
    <div>
        <div class="hero-eyebrow">&#9733; Season Leaderboards</div>
        <h1><?= e($cat['label']) ?></h1>
        <p><?= e($cat['subtitle']) ?></p>
    </div>
    <div class="hero-actions">
        <a href="<?= e(url('comparar.php')) ?>" class="btn btn-primary">Compare Top Players</a>
        <a href="<?= e(url('index.php')) ?>" class="btn btn-glass">All Filters</a>
    </div>
</section>

<div class="pill-tabs">
    <?php foreach ($categories as $key => $info): ?>
        <?php
        $tabQuery = http_build_query(array_filter([
            'cat' => $key,
            'competicao' => $compId,
            'posicao' => $posId,
        ], static fn($v) => $v !== null && $v !== ''));
        ?>
        <a href="<?= e(url('rankings.php?' . $tabQuery)) ?>" class="pill-tab <?= $catKey === $key ? 'active' : '' ?>">
            <?= e($info['label']) ?>
        </a>
    <?php endforeach; ?>
</div>

<section class="card">
    <div class="card-body" style="padding:16px 22px;">
        <form method="get" action="<?= e(url('rankings.php')) ?>" class="filter-bar">
            <input type="hidden" name="cat" value="<?= e($catKey) ?>">
            <div class="form-group">
                <label for="competicao">Filter by League</label>
                <select id="competicao" name="competicao" class="form-control">
                    <option value="">All Big 5 Leagues</option>
                    <?php foreach ($competicoes as $c): ?>
                        <option value="<?= (int)$c['id_competition'] ?>" <?= $compId === (int)$c['id_competition'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="posicao">Filter by Position</label>
                <select id="posicao" name="posicao" class="form-control">
                    <option value="">All Positions</option>
                    <?php foreach ($posicoes as $pos): ?>
                        <option value="<?= (int)$pos['id_position'] ?>" <?= $posId === (int)$pos['id_position'] ? 'selected' : '' ?>>
                            <?= e($pos['code']) ?> — <?= e($pos['description']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Update Ranking</button>
                <a href="<?= e(url('rankings.php?cat=' . urlencode($catKey))) ?>" class="btn btn-outline">Reset</a>
            </div>
        </form>
    </div>
</section>

<?php if ($podium): ?>
<section class="podium-grid">
    <?php foreach ($podium as $idx => $p): ?>
        <?php
        $rank = $idx + 1;
        $formatted = number_format((float)$p['metric_val'], $cat['decimals']) . $cat['suffix'];
        ?>
        <div class="podium-card rank-<?= $rank ?>">
            <div style="display:flex;justify-content:space-between;align-items:center;">
                <span class="podium-rank">#<?= $rank ?></span>
                <span class="badge <?= e(league_badge_class($p['competition_name'])) ?>"><?= e($p['competition_name']) ?></span>
            </div>
            <div class="player-cell">
                <span class="avatar <?= e(pos_avatar_class($p['main_pos'])) ?>"><?= e(player_initials($p['player_name'])) ?></span>
                <div>
                    <a href="<?= e(url('jogador.php?id=' . (int)$p['id_player'])) ?>" class="player-name-link" style="font-size:1.05rem;">
                        <?= e($p['player_name']) ?>
                    </a>
                    <span class="player-sub">
                        <?= e($p['team_name']) ?> &middot; <?= e($p['main_pos']) ?><?= $p['nation'] ? ' &middot; ' . e($p['nation']) : '' ?>
                    </span>
                </div>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:flex-end;margin-top:4px;">
                <div>
                    <div class="podium-stat"><?= e($formatted) ?></div>
                    <div class="podium-stat-label"><?= e($cat['metric']) ?></div>
                </div>
                <a href="<?= e(url('comparar.php?p1=' . (int)$p['id_participation'])) ?>" class="btn btn-outline btn-xs">Compare</a>
            </div>
        </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="card">
    <div class="card-header">
        <h2>Top 25 — <?= e($cat['label']) ?></h2>
        <span class="muted">Sorted by <?= e($cat['metric']) ?></span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="num" style="width:52px;">#</th>
                    <th>Player</th>
                    <th>Pos</th>
                    <th>League</th>
                    <th class="num">Age</th>
                    <th class="num">MP</th>
                    <th class="num">Min</th>
                    <th class="num"><?= e($cat['metric']) ?></th>
                    <th class="actions">Scout</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$leaders): ?>
                    <tr><td colspan="9" class="muted" style="text-align:center;padding:28px;">No players match the selected filters.</td></tr>
                <?php else: ?>
                    <?php foreach ($leaders as $i => $row): ?>
                        <?php
                        $val = (float)$row['metric_val'];
                        $barPct = min(100, round(($val / $topVal) * 100, 1));
                        $formatted = number_format($val, $cat['decimals']) . $cat['suffix'];
                        ?>
                        <tr>
                            <td class="num"><strong><?= $i + 1 ?></strong></td>
                            <td>
                                <div class="player-cell">
                                    <span class="avatar <?= e(pos_avatar_class($row['main_pos'])) ?>"><?= e(player_initials($row['player_name'])) ?></span>
                                    <div>
                                        <a href="<?= e(url('jogador.php?id=' . (int)$row['id_player'])) ?>" class="player-name-link"><?= e($row['player_name']) ?></a>
                                        <span class="player-sub"><?= e($row['team_name']) ?><?= $row['nation'] ? ' &middot; ' . e($row['nation']) : '' ?></span>
                                    </div>
                                </div>
                            </td>
                            <td><span class="badge <?= e(pos_badge_class($row['main_pos'])) ?>"><?= e($row['main_pos']) ?></span></td>
                            <td><span class="badge <?= e(league_badge_class($row['competition_name'])) ?>"><?= e($row['competition_name']) ?></span></td>
                            <td class="num"><?= e($row['age']) ?></td>
                            <td class="num"><?= e($row['matches_played']) ?></td>
                            <td class="num"><?= number_format((int)$row['minutes']) ?></td>
                            <td class="num">
                                <div class="mini-bar-wrap">
                                    <div class="mini-bar" style="width:72px;">
                                        <div class="mini-bar-fill" style="width:<?= $barPct ?>%;"></div>
                                    </div>
                                    <strong><?= e($formatted) ?></strong>
                                </div>
                            </td>
                            <td class="actions">
                                <a href="<?= e(url('comparar.php?p1=' . (int)$row['id_participation'])) ?>" class="btn btn-outline btn-xs">Compare</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php render_public_footer(); ?>
