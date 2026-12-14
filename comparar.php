<?php
// Página pública de comparação: mostra dois jogadores lado a lado (época completa).
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout_public.php';

$pdo = get_pdo();

// 1. Ler os jogadores escolhidos (?a= e ?b=)
$idA = parse_optional_int($_GET['a'] ?? '');
$idB = parse_optional_int($_GET['b'] ?? '');

// Lista de jogadores para os dois <select>
$players = $pdo->query('
    SELECT id_player, name, birth_year
    FROM player
    ORDER BY name
')->fetchAll();

// 2. Chamar a procedure sp_compare_players quando os dois estão escolhidos
$rows = [];
if ($idA !== null && $idB !== null) {
    if ($idA === $idB) {
        flash_set('warning', 'Escolha dois jogadores diferentes.');
    } else {
        try {
            $stmt = $pdo->prepare('CALL sp_compare_players(:a, :b)');
            $stmt->execute([':a' => $idA, ':b' => $idB]);
            $rows = $stmt->fetchAll();
            $stmt->closeCursor();
        } catch (PDOException $e) {
            // A procedure faz SIGNAL (SQLSTATE 45000) 'Jogador inexistente.' quando um id não existe
            if ($e->getCode() === '45000') {
                flash_set('error', 'Jogador inexistente.');
            } else {
                flash_set('error', friendly_db_error($e));
            }
        }
    }
}

// Métricas a mostrar: texto da interface => coluna devolvida pela procedure
$metrics = [
    'Jogos'              => 'matches_played',
    'Titularidades'      => 'starts',
    'Minutos'            => 'minutes',
    'Golos'              => 'goals',
    'Golos / 90'         => 'goals_p90',
    'Remates / 90'       => 'shots_p90',
    'Assistências / 90'  => 'assists_p90',
    'Passes certos / 90' => 'passes_completed_p90',
    '% Passes'           => 'pass_completion_pct',
    'Desarmes / 90'      => 'tackles_p90',
    'Interceções / 90'   => 'interceptions_p90',
];

render_public_header('Comparar Jogadores', 'comparar');
?>

<section class="card">
    <div class="card-header"><h2>Comparar Jogadores</h2></div>
    <div class="card-body">
        <form method="get" action="<?= e(url('comparar.php')) ?>" class="filter-bar">
            <?php foreach (['a' => $idA, 'b' => $idB] as $field => $selectedId): ?>
                <div class="form-group">
                    <label for="<?= $field ?>">Jogador <?= strtoupper($field) ?></label>
                    <select id="<?= $field ?>" name="<?= $field ?>" class="form-control" required>
                        <option value="">Selecione...</option>
                        <?php foreach ($players as $p): ?>
                            <option value="<?= (int)$p['id_player'] ?>" <?= (int)$p['id_player'] === $selectedId ? 'selected' : '' ?>>
                                <?= e($p['name']) ?> (<?= (int)$p['birth_year'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endforeach; ?>
            <div class="form-group" style="flex:0 0 auto;">
                <button type="submit" class="btn btn-primary">Comparar</button>
            </div>
        </form>
    </div>
</section>

<?php if (count($rows) === 2): ?>
    <?php $a = $rows[0]; $b = $rows[1]; ?>
    <section class="card">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Métrica</th>
                        <th class="num"><a href="<?= e(url('jogador.php?id=' . (int)$a['id_player'])) ?>"><?= e($a['player']) ?></a></th>
                        <th class="num"><a href="<?= e(url('jogador.php?id=' . (int)$b['id_player'])) ?>"><?= e($b['player']) ?></a></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Posição</td>
                        <td class="num"><span class="badge <?= e(pos_badge_class($a['main_position'])) ?>"><?= e($a['main_position']) ?></span></td>
                        <td class="num"><span class="badge <?= e(pos_badge_class($b['main_position'])) ?>"><?= e($b['main_position']) ?></span></td>
                    </tr>
                    <tr>
                        <td>Equipas</td>
                        <td class="num"><?= e($a['teams']) ?></td>
                        <td class="num"><?= e($b['teams']) ?></td>
                    </tr>
                    <?php foreach ($metrics as $label => $column): ?>
                        <?php
                        // Destacar o valor mais alto da linha (em todas estas métricas, mais é melhor)
                        $valueA = (float)($a[$column] ?? 0);
                        $valueB = (float)($b[$column] ?? 0);
                        ?>
                        <tr>
                            <td><?= e($label) ?></td>
                            <td class="num <?= $valueA > $valueB ? 'best-value' : '' ?>"><?= e($a[$column] ?? '—') ?></td>
                            <td class="num <?= $valueB > $valueA ? 'best-value' : '' ?>"><?= e($b[$column] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php render_public_footer(); ?>
