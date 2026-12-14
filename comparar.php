<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout_public.php';

$pdo = get_pdo();

// Fetch selectable players (participations with stats)
$allPlayers = $pdo->query(
    'SELECT pa.id_participation, p.name AS player_name, t.name AS team_name, c.name AS competition_name, mp.code AS pos
     FROM participation pa
     INNER JOIN player p ON p.id_player = pa.player_id
     INNER JOIN `position` mp ON mp.id_position = p.main_position_id
     INNER JOIN team t ON t.id_team = pa.team_id
     INNER JOIN competition c ON c.id_competition = t.competition_id
     INNER JOIN statistics s ON s.participation_id = pa.id_participation
     ORDER BY p.name ASC, pa.minutes DESC'
)->fetchAll();

// Default to the top 2 scorers if no players are specified
$p1Id = parse_optional_int($_GET['p1'] ?? '');
$p2Id = parse_optional_int($_GET['p2'] ?? '');

if ($p1Id === null || $p2Id === null) {
    $defaults = $pdo->query(
        'SELECT pa.id_participation
         FROM participation pa
         INNER JOIN statistics s ON s.participation_id = pa.id_participation
         ORDER BY COALESCE(s.goals, 0) DESC, pa.minutes DESC
         LIMIT 2'
    )->fetchAll(PDO::FETCH_COLUMN);

    if ($p1Id === null && isset($defaults[0])) {
        $p1Id = (int)$defaults[0];
    }
    if ($p2Id === null && isset($defaults[1])) {
        $p2Id = (int)$defaults[1];
    }
    if ($p1Id !== null && $p2Id === $p1Id && isset($defaults[0]) && (int)$defaults[0] !== $p1Id) {
        $p2Id = (int)$defaults[0];
    }
}

$fetchPlayer = static function (PDO $pdo, ?int $partId): ?array {
    if ($partId === null || $partId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare(
        'SELECT pa.*, p.id_player, p.name AS player_name, p.birth_year,
                n.code AS nation, mp.code AS main_pos, mp.description AS pos_desc, sp.code AS sec_pos,
                t.name AS team_name, c.name AS competition_name,
                s.goals, s.shots_p90, s.shots_on_target_p90, s.assists_p90,
                s.passes_completed_p90, s.pass_completion_pct, s.tackles_p90, s.interceptions_p90,
                s.yellow_cards_p90, s.red_cards_p90
         FROM participation pa
         INNER JOIN player p ON p.id_player = pa.player_id
         INNER JOIN `position` mp ON mp.id_position = p.main_position_id
         LEFT JOIN `position` sp ON sp.id_position = p.secondary_position_id
         LEFT JOIN nation n ON n.id_nation = p.nation_id
         INNER JOIN team t ON t.id_team = pa.team_id
         INNER JOIN competition c ON c.id_competition = t.competition_id
         LEFT JOIN statistics s ON s.participation_id = pa.id_participation
         WHERE pa.id_participation = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $partId]);
    return $stmt->fetch() ?: null;
};

$playerA = $fetchPlayer($pdo, $p1Id);
$playerB = $fetchPlayer($pdo, $p2Id);

// Build SVG Radar Chart polygon coordinates (6 normalized axes)
$radarAxes = [
    ['key' => 'goals',               'label' => 'Goals',        'max' => 25.0],
    ['key' => 'shots_p90',           'label' => 'Shots/90',     'max' => 5.0],
    ['key' => 'assists_p90',         'label' => 'Assists/90',   'max' => 0.8],
    ['key' => 'pass_completion_pct', 'label' => 'Pass %',       'max' => 100.0],
    ['key' => 'tackles_p90',         'label' => 'Tackles/90',   'max' => 4.5],
    ['key' => 'interceptions_p90',   'label' => 'Intercept/90', 'max' => 3.0],
];

$buildPolygon = static function (array $player, array $axes, float $cx, float $cy, float $radius): string {
    $points = [];
    $count = count($axes);
    foreach ($axes as $i => $axis) {
        $angle = (-M_PI / 2) + (2 * M_PI * $i / $count);
        $raw = (float)($player[$axis['key']] ?? 0);
        $norm = min(1.0, max(0.06, $raw / $axis['max']));
        $x = $cx + $radius * $norm * cos($angle);
        $y = $cy + $radius * $norm * sin($angle);
        $points[] = round($x, 1) . ',' . round($y, 1);
    }
    return implode(' ', $points);
};

render_public_header('Compare Players — Head-to-Head', 'compare');
?>

<section class="hero-card">
    <div>
        <div class="hero-eyebrow">&#9878; Head-to-Head Scouting</div>
        <h1>Player Comparison</h1>
        <p>
            Select any two players from the 2022–2023 Big 5 leagues to compare their radar profiles,
            attacking output, passing accuracy, and defensive contributions side by side.
        </p>
    </div>
    <div class="hero-actions">
        <a href="<?= e(url('rankings.php')) ?>" class="btn btn-glass">View Rankings</a>
        <a href="<?= e(url('index.php')) ?>" class="btn btn-glass">Scout Directory</a>
    </div>
</section>

<section class="card">
    <div class="card-body">
        <form method="get" action="<?= e(url('comparar.php')) ?>" class="filter-bar">
            <div class="form-group filter-wide">
                <label for="p1" style="color:#059669;">Player A (Emerald)</label>
                <select id="p1" name="p1" class="form-control" required>
                    <?php foreach ($allPlayers as $opt): ?>
                        <option value="<?= (int)$opt['id_participation'] ?>" <?= $p1Id === (int)$opt['id_participation'] ? 'selected' : '' ?>>
                            <?= e($opt['player_name']) ?> — <?= e($opt['team_name']) ?> (<?= e($opt['pos']) ?>, <?= e($opt['competition_name']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group filter-wide">
                <label for="p2" style="color:#2563eb;">Player B (Blue)</label>
                <select id="p2" name="p2" class="form-control" required>
                    <?php foreach ($allPlayers as $opt): ?>
                        <option value="<?= (int)$opt['id_participation'] ?>" <?= $p2Id === (int)$opt['id_participation'] ? 'selected' : '' ?>>
                            <?= e($opt['player_name']) ?> — <?= e($opt['team_name']) ?> (<?= e($opt['pos']) ?>, <?= e($opt['competition_name']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Compare</button>
                <?php if ($p1Id && $p2Id): ?>
                    <a href="<?= e(url('comparar.php?p1=' . $p2Id . '&p2=' . $p1Id)) ?>" class="btn btn-outline">Swap</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</section>

<?php if ($playerA && $playerB): ?>
<div class="compare-grid">
    <div class="compare-player-card">
        <div class="player-cell">
            <span class="avatar avatar-lg <?= e(pos_avatar_class($playerA['main_pos'])) ?>"><?= e(player_initials($playerA['player_name'])) ?></span>
            <div>
                <a href="<?= e(url('jogador.php?id=' . (int)$playerA['id_player'])) ?>" class="player-name-link" style="font-size:1.25rem;">
                    <?= e($playerA['player_name']) ?>
                </a>
                <div class="profile-meta" style="margin-top:6px;">
                    <span class="badge <?= e(pos_badge_class($playerA['main_pos'])) ?>"><?= e($playerA['main_pos']) ?><?= $playerA['sec_pos'] ? '/' . e($playerA['sec_pos']) : '' ?></span>
                    <span class="badge <?= e(league_badge_class($playerA['competition_name'])) ?>"><?= e($playerA['team_name']) ?></span>
                    <?php if ($playerA['nation']): ?>
                        <span class="badge badge-nation"><?= e($playerA['nation']) ?></span>
                    <?php endif; ?>
                    <span class="badge badge-user">Age <?= e($playerA['age']) ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="compare-player-card player-b">
        <div class="player-cell">
            <span class="avatar avatar-lg <?= e(pos_avatar_class($playerB['main_pos'])) ?>"><?= e(player_initials($playerB['player_name'])) ?></span>
            <div>
                <a href="<?= e(url('jogador.php?id=' . (int)$playerB['id_player'])) ?>" class="player-name-link" style="font-size:1.25rem;">
                    <?= e($playerB['player_name']) ?>
                </a>
                <div class="profile-meta" style="margin-top:6px;">
                    <span class="badge <?= e(pos_badge_class($playerB['main_pos'])) ?>"><?= e($playerB['main_pos']) ?><?= $playerB['sec_pos'] ? '/' . e($playerB['sec_pos']) : '' ?></span>
                    <span class="badge <?= e(league_badge_class($playerB['competition_name'])) ?>"><?= e($playerB['team_name']) ?></span>
                    <?php if ($playerB['nation']): ?>
                        <span class="badge badge-nation"><?= e($playerB['nation']) ?></span>
                    <?php endif; ?>
                    <span class="badge badge-user">Age <?= e($playerB['age']) ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h2>Scouting Radar (Normalized 6-Axis)</h2>
        </div>
        <div class="card-body radar-wrap">
            <?php
            $cx = 180.0;
            $cy = 165.0;
            $rad = 115.0;
            $polyA = $buildPolygon($playerA, $radarAxes, $cx, $cy, $rad);
            $polyB = $buildPolygon($playerB, $radarAxes, $cx, $cy, $rad);
            ?>
            <svg viewBox="0 0 360 330" width="100%" style="max-width:390px;height:auto;" role="img" aria-label="Player radar comparison chart">
                <?php foreach ([0.25, 0.5, 0.75, 1.0] as $ring): ?>
                    <?php
                    $rPts = [];
                    foreach ($radarAxes as $i => $_) {
                        $a = (-M_PI / 2) + (2 * M_PI * $i / count($radarAxes));
                        $rPts[] = round($cx + $rad * $ring * cos($a), 1) . ',' . round($cy + $rad * $ring * sin($a), 1);
                    }
                    ?>
                    <polygon points="<?= implode(' ', $rPts) ?>" fill="none" stroke="#e2e8f0" stroke-width="1"/>
                <?php endforeach; ?>

                <?php foreach ($radarAxes as $i => $axis): ?>
                    <?php
                    $a = (-M_PI / 2) + (2 * M_PI * $i / count($radarAxes));
                    $x2 = $cx + $rad * cos($a);
                    $y2 = $cy + $rad * sin($a);
                    $lx = $cx + ($rad + 24) * cos($a);
                    $ly = $cy + ($rad + 20) * sin($a);
                    ?>
                    <line x1="<?= $cx ?>" y1="<?= $cy ?>" x2="<?= round($x2, 1) ?>" y2="<?= round($y2, 1) ?>" stroke="#cbd5e1" stroke-width="1"/>
                    <text x="<?= round($lx, 1) ?>" y="<?= round($ly, 1) ?>" text-anchor="middle" dominant-baseline="middle" fill="#475569" font-size="11" font-weight="700"><?= e($axis['label']) ?></text>
                <?php endforeach; ?>

                <polygon points="<?= e($polyA) ?>" fill="rgba(16, 185, 129, 0.25)" stroke="#10b981" stroke-width="2.5"/>
                <polygon points="<?= e($polyB) ?>" fill="rgba(59, 130, 246, 0.22)" stroke="#3b82f6" stroke-width="2.5"/>
            </svg>
            <div class="radar-legend">
                <span><span class="legend-dot" style="background:#10b981;"></span><?= e($playerA['player_name']) ?></span>
                <span><span class="legend-dot" style="background:#3b82f6;"></span><?= e($playerB['player_name']) ?></span>
            </div>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2>Metric-by-Metric Breakdown</h2>
            <span class="muted">Higher value highlighted</span>
        </div>
        <div class="card-body">
            <?php
            $metrics = [
                ['Matches',          'matches_played',       0, '',  true],
                ['Minutes',          'minutes',              0, "'", true],
                ['Goals',            'goals',                0, '',  true],
                ['Shots / 90',       'shots_p90',            2, '',  true],
                ['Shots on Target',  'shots_on_target_p90',  2, '',  true],
                ['Assists / 90',     'assists_p90',          2, '',  true],
                ['Passes / 90',      'passes_completed_p90', 1, '',  true],
                ['Pass Accuracy',    'pass_completion_pct',  1, '%', true],
                ['Tackles / 90',     'tackles_p90',          2, '',  true],
                ['Interceptions/90', 'interceptions_p90',    2, '',  true],
                ['Yellow Cards/90',  'yellow_cards_p90',     2, '',  false],
            ];
            foreach ($metrics as [$label, $key, $dec, $suffix, $higherIsBetter]):
                $va = (float)($playerA[$key] ?? 0);
                $vb = (float)($playerB[$key] ?? 0);
                $maxPair = max(0.01, $va, $vb);
                $pctA = min(100, round(($va / $maxPair) * 100, 1));
                $pctB = min(100, round(($vb / $maxPair) * 100, 1));
                $winA = $higherIsBetter ? ($va > $vb) : ($va < $vb);
                $winB = $higherIsBetter ? ($vb > $va) : ($vb < $va);
            ?>
            <div class="compare-row">
                <div class="compare-val left <?= $winA ? 'winner-a' : '' ?>"><?= number_format($va, $dec) . $suffix ?></div>
                <div class="compare-bar-left"><div class="fill" style="width:<?= $pctA ?>%;"></div></div>
                <div class="compare-label"><?= e($label) ?></div>
                <div class="compare-bar-right"><div class="fill" style="width:<?= $pctB ?>%;"></div></div>
                <div class="compare-val right <?= $winB ? 'winner-b' : '' ?>"><?= number_format($vb, $dec) . $suffix ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<?php else: ?>
    <div class="alert alert-info">Import the dataset first to compare players.</div>
<?php endif; ?>

<?php render_public_footer(); ?>
