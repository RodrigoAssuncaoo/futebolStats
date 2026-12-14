<?php
// Painel admin: dashboard com totais, top de marcadores e últimas tentativas de login.
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_admin();
$pdo = get_pdo();

// 1. Totais de cada tabela
$counts = [
    'jogadores'    => (int)$pdo->query('SELECT COUNT(*) FROM player')->fetchColumn(),
    'equipas'      => (int)$pdo->query('SELECT COUNT(*) FROM team')->fetchColumn(),
    'competicoes'  => (int)$pdo->query('SELECT COUNT(*) FROM competition')->fetchColumn(),
    'participacoes'=> (int)$pdo->query('SELECT COUNT(*) FROM participation')->fetchColumn(),
    'estatisticas' => (int)$pdo->query('SELECT COUNT(*) FROM statistics')->fetchColumn(),
    'nacoes'       => (int)$pdo->query('SELECT COUNT(*) FROM nation')->fetchColumn(),
    'posicoes'     => (int)$pdo->query('SELECT COUNT(*) FROM `position`')->fetchColumn(),
    'utilizadores' => (int)$pdo->query('SELECT COUNT(*) FROM app_user')->fetchColumn(),
];

// 2. Top de marcadores (todas as ligas) a partir da view vw_top_scorers
$topScorers = $pdo->query(
    'SELECT player, team, competition, goals, minutes
     FROM vw_top_scorers
     ORDER BY goals DESC, goals_p90 DESC
     LIMIT 8'
)->fetchAll();

// 3. Número de equipas e participações por competição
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

// 4. Últimas tentativas de autenticação (rate limiting)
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
        <div class="kpi-label">Jogadores</div>
        <div class="kpi-value"><?= number_format($counts['jogadores'], 0, ',', ' ') ?></div>
        <div class="kpi-sub">Gerir CRUD &rarr;</div>
    </a>
    <a href="<?= e(url('admin/equipas.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Equipas</div>
        <div class="kpi-value"><?= number_format($counts['equipas'], 0, ',', ' ') ?></div>
        <div class="kpi-sub">Gerir CRUD &rarr;</div>
    </a>
    <a href="<?= e(url('admin/competicoes.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Competições</div>
        <div class="kpi-value"><?= number_format($counts['competicoes'], 0, ',', ' ') ?></div>
        <div class="kpi-sub">Gerir CRUD &rarr;</div>
    </a>
    <a href="<?= e(url('admin/participacoes.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Participações / Stats</div>
        <div class="kpi-value"><?= number_format($counts['participacoes'], 0, ',', ' ') ?></div>
        <div class="kpi-sub"><?= number_format($counts['estatisticas'], 0, ',', ' ') ?> c/ estatísticas &rarr;</div>
    </a>
    <a href="<?= e(url('admin/nacoes.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Nações</div>
        <div class="kpi-value"><?= number_format($counts['nacoes'], 0, ',', ' ') ?></div>
        <div class="kpi-sub">Gerir CRUD &rarr;</div>
    </a>
    <a href="<?= e(url('admin/posicoes.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Posições</div>
        <div class="kpi-value"><?= number_format($counts['posicoes'], 0, ',', ' ') ?></div>
        <div class="kpi-sub">Gerir CRUD &rarr;</div>
    </a>
    <a href="<?= e(url('admin/utilizadores.php')) ?>" class="kpi-card" style="color:inherit;text-decoration:none;">
        <div class="kpi-label">Utilizadores</div>
        <div class="kpi-value"><?= number_format($counts['utilizadores'], 0, ',', ' ') ?></div>
        <div class="kpi-sub">Contas e permissões &rarr;</div>
    </a>
</section>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h2>Top Marcadores (2022–2023)</h2>
            <a href="<?= e(url('admin/participacoes.php')) ?>" class="btn btn-outline btn-sm">Ver participações</a>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Jogador</th>
                        <th>Equipa</th>
                        <th class="num">Minutos</th>
                        <th class="num">Golos</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$topScorers): ?>
                        <tr><td colspan="4" class="muted" style="text-align:center;">Sem dados de estatísticas.</td></tr>
                    <?php else: ?>
                        <?php foreach ($topScorers as $s): ?>
                            <tr>
                                <td><strong><?= e($s['player']) ?></strong></td>
                                <td><?= e($s['team']) ?></td>
                                <td class="num"><?= number_format((int)$s['minutes'], 0, ',', ' ') ?></td>
                                <td class="num"><strong><?= e($s['goals']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2>Distribuição por Competição</h2>
            <a href="<?= e(url('admin/competicoes.php')) ?>" class="btn btn-outline btn-sm">Gerir ligas</a>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Competição</th>
                        <th>País</th>
                        <th class="num">Equipas</th>
                        <th class="num">Participações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ligasResumo): ?>
                        <tr><td colspan="4" class="muted" style="text-align:center;">Sem competições registadas.</td></tr>
                    <?php else: ?>
                        <?php foreach ($ligasResumo as $l): ?>
                            <tr>
                                <td><strong><?= e($l['name']) ?></strong></td>
                                <td><?= e($l['country']) ?></td>
                                <td class="num"><?= (int)$l['total_teams'] ?></td>
                                <td class="num"><?= (int)$l['total_participations'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<section class="card">
    <div class="card-header">
        <h2>Registo Recente de Tentativas de Autenticação</h2>
        <span class="muted">Tabela <code>login_attempt</code> (rate limiting)</span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Data / Hora</th>
                    <th>Ação</th>
                    <th>Email</th>
                    <th>IP</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$ultimasTentativas): ?>
                    <tr><td colspan="5" class="muted" style="text-align:center;">Ainda não existem tentativas registadas.</td></tr>
                <?php else: ?>
                    <?php foreach ($ultimasTentativas as $t): ?>
                        <tr>
                            <td><?= e($t['created_at']) ?></td>
                            <td><code><?= e($t['action']) ?></code></td>
                            <td><?= e($t['email']) ?></td>
                            <td><code><?= e($t['ip']) ?></code></td>
                            <td>
                                <?php if ((int)$t['success'] === 1): ?>
                                    <span class="badge badge-admin">Sucesso</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Falha / Pedido</span>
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
