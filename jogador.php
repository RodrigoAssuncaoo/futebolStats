<?php
// Ficha pública de um jogador: dados pessoais e participações por equipa.
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout_public.php';

$pdo = get_pdo();
$id = parse_optional_int($_GET['id'] ?? '');

if ($id === null || $id <= 0) {
    flash_set('error', 'Jogador inválido.');
    redirect('index.php');
}

// 1. Dados do jogador
$stmt = $pdo->prepare(
    'SELECT p.id_player, p.name, p.birth_year,
            n.code AS nation,
            mp.code AS main_position_code, mp.description AS main_position_description,
            sp.code AS secondary_position_code, sp.description AS secondary_position_description
     FROM player p
     LEFT JOIN nation n ON n.id_nation = p.nation_id
     INNER JOIN `position` mp ON mp.id_position = p.main_position_id
     LEFT JOIN `position` sp ON sp.id_position = p.secondary_position_id
     WHERE p.id_player = :id
     LIMIT 1'
);
$stmt->execute([':id' => $id]);
$jogador = $stmt->fetch();

if (!$jogador) {
    http_response_code(404);
    flash_set('error', 'Jogador não encontrado.');
    redirect('index.php');
}

// 2. Participações do jogador (uma por equipa) com as estatísticas
$stmtParts = $pdo->prepare(
    'SELECT pa.age, pa.matches_played, pa.starts, pa.minutes, pa.nineties,
            t.name AS team, c.name AS competition, c.country AS competition_country,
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
$participacoes = $stmtParts->fetchAll();

render_public_header($jogador['name'], 'home');
?>

<p style="margin-bottom:14px;">
    <a href="<?= e(url('index.php')) ?>">&larr; Voltar à lista de jogadores</a>
</p>

<section class="card">
    <div class="card-body profile-header">
        <div>
            <h1 style="margin:0;"><?= e($jogador['name']) ?></h1>
            <div class="profile-meta">
                <?php if ($jogador['nation']): ?>
                    <span class="badge badge-nation">Nação: <?= e($jogador['nation']) ?></span>
                <?php endif; ?>
                <span class="badge <?= e(pos_badge_class($jogador['main_position_code'])) ?>">
                    <?= e($jogador['main_position_code']) ?> — <?= e($jogador['main_position_description']) ?>
                </span>
                <?php if ($jogador['secondary_position_code']): ?>
                    <span class="badge badge-user">
                        Secundária: <?= e($jogador['secondary_position_code']) ?> — <?= e($jogador['secondary_position_description']) ?>
                    </span>
                <?php endif; ?>
                <span class="badge badge-user">Ano de nascimento: <?= (int)$jogador['birth_year'] ?></span>
            </div>
        </div>
        <div>
            <a href="<?= e(url('comparar.php?a=' . (int)$jogador['id_player'])) ?>" class="btn btn-primary btn-sm">
                Comparar
            </a>
            <?php if (is_admin()): ?>
                <a href="<?= e(url('admin/jogadores.php?edit=' . (int)$jogador['id_player'])) ?>" class="btn btn-outline btn-sm">
                    Editar no Painel Admin
                </a>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Participações &amp; Estatísticas (Época 2022–2023)</h2>
        <span class="muted"><?= count($participacoes) ?> registo(s)</span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Equipa</th>
                    <th>Competição</th>
                    <th class="num">Idade</th>
                    <th class="num">Jogos</th>
                    <th class="num">Titular</th>
                    <th class="num">Min</th>
                    <th class="num">90s</th>
                    <th class="num">Golos</th>
                    <th class="num">Rem/90</th>
                    <th class="num">Alvo/90</th>
                    <th class="num">Ast/90</th>
                    <th class="num">Passes/90</th>
                    <th class="num">Passe %</th>
                    <th class="num">Des/90</th>
                    <th class="num">Int/90</th>
                    <th class="num">Amar/90</th>
                    <th class="num">Verm/90</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$participacoes): ?>
                    <tr><td colspan="17" class="muted" style="text-align:center;padding:24px;">Sem participações registadas.</td></tr>
                <?php else: ?>
                    <?php foreach ($participacoes as $p): ?>
                        <tr>
                            <td><strong><?= e($p['team']) ?></strong></td>
                            <td><span class="badge <?= e(league_badge_class($p['competition'])) ?>"><?= e($p['competition']) ?></span> (<?= e($p['competition_country']) ?>)</td>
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
