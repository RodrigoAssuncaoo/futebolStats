<?php
// Página pública de rankings: melhores marcadores e jovens com mais minutos de uma competição.
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout_public.php';

$pdo = get_pdo();

// 1. Lista de competições para o <select>
$competitions = $pdo->query('
    SELECT id_competition, name
    FROM competition
    ORDER BY name
')->fetchAll();

// 2. Competição escolhida (por defeito, a primeira da lista)
$competitionId = parse_optional_int($_GET['competicao'] ?? '');
$competitionName = '';
foreach ($competitions as $c) {
    if ($competitionId === null) {
        $competitionId = (int)$c['id_competition'];
    }
    if ((int)$c['id_competition'] === $competitionId) {
        $competitionName = $c['name'];
    }
}

// 3. Melhores marcadores (stored procedure)
$stmt = $pdo->prepare('CALL sp_top_scorers_by_competition(:competition_id, 10)');
$stmt->execute([':competition_id' => $competitionId]);
$topScorers = $stmt->fetchAll();
$stmt->closeCursor();

// 4. Jovens (até 21 anos) com mais minutos (view vw_young_players)
$stmt = $pdo->prepare('
    SELECT player, age, main_position, team, minutes, goals
    FROM vw_young_players
    WHERE competition = :name
    ORDER BY minutes DESC
    LIMIT 10
');
$stmt->execute([':name' => $competitionName]);
$youngPlayers = $stmt->fetchAll();

// 5. Ids dos jogadores desta competição, para ligar cada nome à ficha (chave: jogador|equipa)
$stmt = $pdo->prepare('
    SELECT id_player, player, team
    FROM vw_player_overview
    WHERE id_competition = :competition_id
');
$stmt->execute([':competition_id' => $competitionId]);
$playerIds = [];
foreach ($stmt->fetchAll() as $row) {
    $playerIds[$row['player'] . '|' . $row['team']] = (int)$row['id_player'];
}

render_public_header('Rankings', 'rankings');
?>

<section class="card">
    <div class="card-header">
        <h2>Rankings — <?= e($competitionName) ?></h2>
    </div>
    <div class="card-body">
        <form method="get" action="<?= e(url('rankings.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label for="competicao">Competição</label>
                <select id="competicao" name="competicao" class="form-control">
                    <?php foreach ($competitions as $c): ?>
                        <option value="<?= (int)$c['id_competition'] ?>" <?= (int)$c['id_competition'] === $competitionId ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="flex:0 0 auto;">
                <button type="submit" class="btn btn-primary">Ver</button>
            </div>
        </form>
    </div>
</section>

<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2>Melhores marcadores</h2></div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="num">#</th>
                        <th>Jogador</th>
                        <th>Equipa</th>
                        <th>Nação</th>
                        <th>Pos.</th>
                        <th class="num">Golos</th>
                        <th class="num">Minutos</th>
                        <th class="num">Golos/90</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($topScorers as $i => $r): ?>
                        <tr>
                            <td class="num"><?= $i + 1 ?></td>
                            <td>
                                <a href="<?= e(url('jogador.php?id=' . ($playerIds[$r['player'] . '|' . $r['team']] ?? 0))) ?>">
                                    <strong><?= e($r['player']) ?></strong>
                                </a>
                            </td>
                            <td><?= e($r['team']) ?></td>
                            <td><?= e($r['nation'] ?? '—') ?></td>
                            <td><span class="badge <?= e(pos_badge_class($r['main_position'])) ?>"><?= e($r['main_position']) ?></span></td>
                            <td class="num"><strong><?= e($r['goals']) ?></strong></td>
                            <td class="num"><?= number_format((int)$r['minutes'], 0, ',', ' ') ?></td>
                            <td class="num"><?= e($r['goals_p90']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2>Jovens com mais minutos (até 21 anos)</h2></div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Jogador</th>
                        <th class="num">Idade</th>
                        <th>Equipa</th>
                        <th>Pos.</th>
                        <th class="num">Minutos</th>
                        <th class="num">Golos</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($youngPlayers as $r): ?>
                        <tr>
                            <td>
                                <a href="<?= e(url('jogador.php?id=' . ($playerIds[$r['player'] . '|' . $r['team']] ?? 0))) ?>">
                                    <strong><?= e($r['player']) ?></strong>
                                </a>
                            </td>
                            <td class="num"><?= (int)$r['age'] ?></td>
                            <td><?= e($r['team']) ?></td>
                            <td><span class="badge <?= e(pos_badge_class($r['main_position'])) ?>"><?= e($r['main_position']) ?></span></td>
                            <td class="num"><?= number_format((int)$r['minutes'], 0, ',', ' ') ?></td>
                            <td class="num"><?= e($r['goals'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php render_public_footer(); ?>
