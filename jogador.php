<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout_public.php';

$pdo = get_pdo();
$id = parse_optional_int($_GET['id'] ?? '');

if ($id === null || $id <= 0) {
    flash_set('error', 'Invalid player ID.');
    redirect('index.php');
}

$stmt = $pdo->prepare(
    'SELECT p.*, n.code AS nation,
            mp.code AS main_pos_code, mp.description AS main_pos_desc,
            sp.code AS sec_pos_code, sp.description AS sec_pos_desc
     FROM player p
     LEFT JOIN nation n ON n.id_nation = p.nation_id
     INNER JOIN `position` mp ON mp.id_position = p.main_position_id
     LEFT JOIN `position` sp ON sp.id_position = p.secondary_position_id
     WHERE p.id_player = :id
     LIMIT 1'
);
$stmt->execute([':id' => $id]);
$player = $stmt->fetch();

if (!$player) {
    http_response_code(404);
    flash_set('error', 'Player not found.');
    redirect('index.php');
}

$stmtParts = $pdo->prepare(
    'SELECT pa.*, t.name AS team_name, c.name AS competition_name, c.country AS competition_country,
            s.goals, s.shots_p90, s.shots_on_target_p90, s.assists_p90,
            s.passes_completed_p90, s.pass_completion_pct, s.tackles_p90, s.interceptions_p90,
            s.yellow_cards_p90, s.red_cards_p90
     FROM participation pa
     INNER JOIN team t ON t.id_team = pa.team_id
     INNER JOIN competition c ON c.id_competition = t.competition_id
     LEFT JOIN statistics s ON s.participation_id = pa.id_participation
     WHERE pa.player_id = :id
     ORDER BY pa.minutes DESC'
);
$stmtParts->execute([':id' => $id]);
$participations = $stmtParts->fetchAll();

// Aggregate season totals across clubs (for players who transferred mid-season)
$totalGoals = 0;
$totalMP = 0;
$totalMin = 0;
$totalStarts = 0;
foreach ($participations as $p) {
    $totalGoals  += (int)($p['goals'] ?? 0);
    $totalMP     += (int)($p['matches_played'] ?? 0);
    $totalMin    += (int)($p['minutes'] ?? 0);
    $totalStarts += (int)($p['starts'] ?? 0);
}
$mainPart = $participations[0] ?? null;

render_public_header($player['name'] . ' — Scouting Profile', 'home');
?>

<p style="margin-bottom:14px;">
    <a href="<?= e(url('index.php')) ?>">&larr; Back to scouting directory</a>
</p>

<section class="profile-hero">
    <div class="profile-identity">
        <span class="avatar avatar-lg <?= e(pos_avatar_class($player['main_pos_code'])) ?>">
            <?= e(player_initials($player['name'])) ?>
        </span>
        <div>
            <h1><?= e($player['name']) ?></h1>
            <div class="profile-meta">
                <span class="badge <?= e(pos_badge_class($player['main_pos_code'])) ?>">
                    <?= e($player['main_pos_code']) ?> &mdash; <?= e($player['main_pos_desc']) ?>
                </span>
                <?php if ($player['sec_pos_code']): ?>
                    <span class="badge badge-user">
                        Secondary: <?= e($player['sec_pos_code']) ?> (<?= e($player['sec_pos_desc']) ?>)
                    </span>
                <?php endif; ?>
                <?php if ($player['nation']): ?>
                    <span class="badge badge-nation"><?= e($player['nation']) ?></span>
                <?php endif; ?>
                <span class="badge badge-user">Born <?= (int)$player['birth_year'] ?></span>
                <?php if ($mainPart): ?>
                    <span class="badge <?= e(league_badge_class($mainPart['competition_name'])) ?>">
                        <?= e($mainPart['team_name']) ?> &middot; <?= e($mainPart['competition_name']) ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="hero-actions">
        <?php if ($mainPart): ?>
            <a href="<?= e(url('comparar.php?p1=' . (int)$mainPart['id_participation'])) ?>" class="btn btn-primary btn-sm">
                Compare Player
            </a>
        <?php endif; ?>
        <?php if (is_admin()): ?>
            <a href="<?= e(url('admin/jogadores.php?edit=' . (int)$player['id_player'])) ?>" class="btn btn-glass btn-sm">
                Edit in Admin
            </a>
        <?php endif; ?>
    </div>
</section>

<section class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Season Goals</div>
        <div class="kpi-value"><?= $totalGoals ?></div>
        <div class="kpi-sub">Total across <?= count($participations) ?> club stint(s)</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Matches Played</div>
        <div class="kpi-value"><?= $totalMP ?></div>
        <div class="kpi-sub"><?= $totalStarts ?> start(s)</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Minutes Played</div>
        <div class="kpi-value"><?= number_format($totalMin) ?>'</div>
        <div class="kpi-sub"><?= $mainPart && $mainPart['nineties'] !== null ? e($mainPart['nineties']) . ' full 90s (primary stint)' : '2022–2023 season' ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Pass Accuracy</div>
        <div class="kpi-value"><?= ($mainPart && $mainPart['pass_completion_pct'] !== null) ? e($mainPart['pass_completion_pct']) . '%' : '—' ?></div>
        <div class="kpi-sub"><?= ($mainPart && $mainPart['passes_completed_p90'] !== null) ? e($mainPart['passes_completed_p90']) . ' completed / 90m' : 'No passing stats' ?></div>
    </div>
</section>

<?php if ($mainPart): ?>
<div class="grid-3" style="margin-bottom:22px;">
    <section class="card" style="margin-bottom:0;">
        <div class="card-header"><h3>Attacking Output (per 90)</h3></div>
        <div class="card-body">
            <div class="metric-bar-list">
                <?php
                $attMetrics = [
                    ['Shots / 90', (float)($mainPart['shots_p90'] ?? 0), 5.0, 'rose'],
                    ['Shots on Target / 90', (float)($mainPart['shots_on_target_p90'] ?? 0), 2.5, 'rose'],
                    ['Assists / 90', (float)($mainPart['assists_p90'] ?? 0), 0.7, ''],
                ];
                foreach ($attMetrics as [$lbl, $val, $cap, $cls]):
                    $pct = min(100, round(($val / $cap) * 100, 1));
                ?>
                <div class="metric-bar-row">
                    <div class="metric-bar-head"><span><?= e($lbl) ?></span><span><?= number_format($val, 2) ?></span></div>
                    <div class="metric-bar-track"><div class="metric-bar-fill <?= e($cls) ?>" style="width:<?= $pct ?>%;"></div></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="card" style="margin-bottom:0;">
        <div class="card-header"><h3>Passing &amp; Distribution</h3></div>
        <div class="card-body">
            <div class="metric-bar-list">
                <?php
                $passMetrics = [
                    ['Pass Accuracy', (float)($mainPart['pass_completion_pct'] ?? 0), 100.0, 'blue', '%'],
                    ['Passes Completed / 90', (float)($mainPart['passes_completed_p90'] ?? 0), 90.0, 'blue', ''],
                ];
                foreach ($passMetrics as [$lbl, $val, $cap, $cls, $suffix]):
                    $pct = min(100, round(($val / $cap) * 100, 1));
                ?>
                <div class="metric-bar-row">
                    <div class="metric-bar-head"><span><?= e($lbl) ?></span><span><?= number_format($val, 1) . $suffix ?></span></div>
                    <div class="metric-bar-track"><div class="metric-bar-fill <?= e($cls) ?>" style="width:<?= $pct ?>%;"></div></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="card" style="margin-bottom:0;">
        <div class="card-header"><h3>Defensive &amp; Discipline (per 90)</h3></div>
        <div class="card-body">
            <div class="metric-bar-list">
                <?php
                $defMetrics = [
                    ['Tackles / 90', (float)($mainPart['tackles_p90'] ?? 0), 4.5, ''],
                    ['Interceptions / 90', (float)($mainPart['interceptions_p90'] ?? 0), 3.0, ''],
                    ['Yellow Cards / 90', (float)($mainPart['yellow_cards_p90'] ?? 0), 0.8, 'amber'],
                ];
                foreach ($defMetrics as [$lbl, $val, $cap, $cls]):
                    $pct = min(100, round(($val / $cap) * 100, 1));
                ?>
                <div class="metric-bar-row">
                    <div class="metric-bar-head"><span><?= e($lbl) ?></span><span><?= number_format($val, 2) ?></span></div>
                    <div class="metric-bar-track"><div class="metric-bar-fill <?= e($cls) ?>" style="width:<?= $pct ?>%;"></div></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</div>
<?php endif; ?>

<section class="card">
    <div class="card-header">
        <h2>Full Breakdown by Club (2022–2023 Season)</h2>
        <span class="muted"><?= count($participations) ?> stint(s)</span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Team</th>
                    <th>Competition</th>
                    <th class="num">Age</th>
                    <th class="num">MP</th>
                    <th class="num">Starts</th>
                    <th class="num">Min</th>
                    <th class="num">90s</th>
                    <th class="num">Goals</th>
                    <th class="num">Sh/90</th>
                    <th class="num">SoT/90</th>
                    <th class="num">Ast/90</th>
                    <th class="num">Pass/90</th>
                    <th class="num">Pass %</th>
                    <th class="num">Tkl/90</th>
                    <th class="num">Int/90</th>
                    <th class="num">Yel/90</th>
                    <th class="num">Red/90</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$participations): ?>
                    <tr><td colspan="17" class="muted" style="text-align:center;padding:24px;">No appearances recorded.</td></tr>
                <?php else: ?>
                    <?php foreach ($participations as $p): ?>
                        <tr>
                            <td><strong><?= e($p['team_name']) ?></strong></td>
                            <td>
                                <span class="badge <?= e(league_badge_class($p['competition_name'])) ?>">
                                    <?= e($p['competition_name']) ?>
                                </span>
                            </td>
                            <td class="num"><?= e($p['age']) ?></td>
                            <td class="num"><?= e($p['matches_played']) ?></td>
                            <td class="num"><?= e($p['starts']) ?></td>
                            <td class="num"><?= e($p['minutes']) ?></td>
                            <td class="num"><?= e($p['nineties'] ?? '—') ?></td>
                            <td class="num"><strong><?= e($p['goals'] ?? '—') ?></strong></td>
                            <td class="num"><?= e($p['shots_p90'] ?? '—') ?></td>
                            <td class="num"><?= e($p['shots_on_target_p90'] ?? '—') ?></td>
                            <td class="num"><?= e($p['assists_p90'] ?? '—') ?></td>
                            <td class="num"><?= e($p['passes_completed_p90'] ?? '—') ?></td>
                            <td class="num"><?= $p['pass_completion_pct'] !== null ? e($p['pass_completion_pct']) . '%' : '—' ?></td>
                            <td class="num"><?= e($p['tackles_p90'] ?? '—') ?></td>
                            <td class="num"><?= e($p['interceptions_p90'] ?? '—') ?></td>
                            <td class="num"><?= e($p['yellow_cards_p90'] ?? '—') ?></td>
                            <td class="num"><?= e($p['red_cards_p90'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php render_public_footer(); ?>
