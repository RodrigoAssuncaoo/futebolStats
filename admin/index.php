<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_admin();
$pdo = get_pdo();

$counts = [
    'players'        => (int)$pdo->query('SELECT COUNT(*) FROM player')->fetchColumn(),
    'teams'          => (int)$pdo->query('SELECT COUNT(*) FROM team')->fetchColumn(),
    'competitions'   => (int)$pdo->query('SELECT COUNT(*) FROM competition')->fetchColumn(),
    'participations' => (int)$pdo->query('SELECT COUNT(*) FROM participation')->fetchColumn(),
    'statistics'     => (int)$pdo->query('SELECT COUNT(*) FROM statistics')->fetchColumn(),
    'nations'        => (int)$pdo->query('SELECT COUNT(*) FROM nation')->fetchColumn(),
    'positions'      => (int)$pdo->query('SELECT COUNT(*) FROM `position`')->fetchColumn(),
    'users'          => (int)$pdo->query('SELECT COUNT(*) FROM app_user')->fetchColumn(),
];

$topScorers = $pdo->query(
    'SELECT p.id_player, p.name AS player_name, mp.code AS pos, t.name AS team_name, c.name AS competition_name,
            pa.matches_played, s.goals, s.assists_p90
     FROM statistics s
     INNER JOIN participation pa ON pa.id_participation = s.participation_id
     INNER JOIN player p ON p.id_player = pa.player_id
     INNER JOIN `position` mp ON mp.id_position = p.main_position_id
     INNER JOIN team t ON t.id_team = pa.team_id
     INNER JOIN competition c ON c.id_competition = t.competition_id
     ORDER BY s.goals DESC, pa.minutes DESC
     LIMIT 8'
)->fetchAll();

$ligasResumo = $pdo->query(
    'SELECT c.id_competition, c.name, c.country,
            COUNT(DISTINCT t.id_team) AS total_teams,
            COUNT(pa.id_participation) AS total_participations
     FROM competition c
     LEFT JOIN team t ON t.competition_id = c.id_competition
     LEFT JOIN participation pa ON pa.team_id = t.id_team
     GROUP BY c.id_competition, c.name, c.country
     ORDER BY total_participations DESC, c.name ASC'
)->fetchAll();

$maxPart = 1;
foreach ($ligasResumo as $lr) {
    $maxPart = max($maxPart, (int)$lr['total_participations']);
}

$ultimasTentativas = $pdo->query(
    'SELECT action, email, ip, success, created_at
     FROM login_attempt
     ORDER BY id_login_attempt DESC
     LIMIT 8'
)->fetchAll();

render_admin_header('Dashboard', 'dashboard');
?>

<section class="kpi-grid">
    <a href="<?= e(url('admin/jogadores.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Players</div>
        <div class="kpi-value"><?= number_format($counts['players']) ?></div>
        <div class="kpi-sub">Manage CRUD &rarr;</div>
    </a>
    <a href="<?= e(url('admin/equipas.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Teams</div>
        <div class="kpi-value"><?= number_format($counts['teams']) ?></div>
        <div class="kpi-sub">Manage CRUD &rarr;</div>
    </a>
    <a href="<?= e(url('admin/competicoes.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Competitions</div>
        <div class="kpi-value"><?= number_format($counts['competitions']) ?></div>
        <div class="kpi-sub">Manage CRUD &rarr;</div>
    </a>
    <a href="<?= e(url('admin/participacoes.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Appearances / Stats</div>
        <div class="kpi-value"><?= number_format($counts['participations']) ?></div>
        <div class="kpi-sub"><?= number_format($counts['statistics']) ?> with stats &rarr;</div>
    </a>
    <a href="<?= e(url('admin/nacoes.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Nations</div>
        <div class="kpi-value"><?= number_format($counts['nations']) ?></div>
        <div class="kpi-sub">Manage CRUD &rarr;</div>
    </a>
    <a href="<?= e(url('admin/posicoes.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Positions</div>
        <div class="kpi-value"><?= number_format($counts['positions']) ?></div>
        <div class="kpi-sub">Manage CRUD &rarr;</div>
    </a>
    <a href="<?= e(url('admin/utilizadores.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Users</div>
        <div class="kpi-value"><?= number_format($counts['users']) ?></div>
        <div class="kpi-sub">Accounts &amp; roles &rarr;</div>
    </a>
</section>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h2>Top Scorers (2022–2023)</h2>
            <a href="<?= e(url('admin/participacoes.php')) ?>" class="btn btn-outline btn-sm">View appearances</a>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Player</th>
                        <th>League</th>
                        <th class="num">MP</th>
                        <th class="num">Goals</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$topScorers): ?>
                        <tr><td colspan="4" class="muted" style="text-align:center;">No statistics data available.</td></tr>
                    <?php else: ?>
                        <?php foreach ($topScorers as $s): ?>
                            <tr>
                                <td>
                                    <div class="player-cell">
                                        <span class="avatar <?= e(pos_avatar_class($s['pos'])) ?>"><?= e(player_initials($s['player_name'])) ?></span>
                                        <div>
                                            <a href="<?= e(url('admin/jogadores.php?edit=' . (int)$s['id_player'])) ?>" class="player-name-link">
                                                <?= e($s['player_name']) ?>
                                            </a>
                                            <span class="player-sub"><?= e($s['team_name']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge <?= e(league_badge_class($s['competition_name'])) ?>"><?= e($s['competition_name']) ?></span>
                                </td>
                                <td class="num"><?= e($s['matches_played']) ?></td>
                                <td class="num"><span class="stat-pill"><?= e($s['goals']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2>Dataset Distribution by League</h2>
            <a href="<?= e(url('admin/competicoes.php')) ?>" class="btn btn-outline btn-sm">Manage leagues</a>
        </div>
        <div class="card-body">
            <?php if (!$ligasResumo): ?>
                <p class="muted" style="text-align:center;">No competitions registered.</p>
            <?php else: ?>
                <div class="metric-bar-list">
                    <?php foreach ($ligasResumo as $l): ?>
                        <?php $barPct = min(100, round(((int)$l['total_participations'] / $maxPart) * 100, 1)); ?>
                        <div class="metric-bar-row">
                            <div class="metric-bar-head">
                                <span>
                                    <span class="badge <?= e(league_badge_class($l['name'])) ?>"><?= e($l['name']) ?></span>
                                    <span class="muted" style="margin-left:6px;font-weight:500;"><?= e($l['country']) ?> &middot; <?= (int)$l['total_teams'] ?> teams</span>
                                </span>
                                <span><?= number_format((int)$l['total_participations']) ?> records</span>
                            </div>
                            <div class="metric-bar-track">
                                <div class="metric-bar-fill" style="width:<?= $barPct ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<section class="card">
    <div class="card-header">
        <h2>Recent Authentication Attempts</h2>
        <span class="muted">Table <code>login_attempt</code> (rate limiting)</span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date / Time</th>
                    <th>Action</th>
                    <th>Email</th>
                    <th>IP</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$ultimasTentativas): ?>
                    <tr><td colspan="5" class="muted" style="text-align:center;">No authentication attempts logged yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($ultimasTentativas as $t): ?>
                        <tr>
                            <td><?= e($t['created_at']) ?></td>
                            <td><code><?= e($t['action']) ?></code></td>
                            <td><?= e($t['email']) ?></td>
                            <td><code><?= e($t['ip']) ?></code></td>
                            <td>
                                <?php if ((int)$t['success'] === 1): ?>
                                    <span class="badge badge-admin">Success</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Failed / Request</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php render_admin_footer(); ?>
