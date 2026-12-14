<?php
// Página inicial pública: resumo da BD e pesquisa de jogadores com filtros de scouting.
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout_public.php';

$pdo = get_pdo();

// 1. Resumo numérico da base de dados
$totais = [
    'jogadores'    => (int)$pdo->query('SELECT COUNT(*) FROM player')->fetchColumn(),
    'equipas'      => (int)$pdo->query('SELECT COUNT(*) FROM team')->fetchColumn(),
    'competicoes'  => (int)$pdo->query('SELECT COUNT(*) FROM competition')->fetchColumn(),
    'participacoes'=> (int)$pdo->query('SELECT COUNT(*) FROM participation')->fetchColumn(),
];

// 2. Ler os filtros do formulário
$q          = trim((string)($_GET['q'] ?? ''));
$compId     = parse_optional_int($_GET['competicao'] ?? '');
$posCode    = trim((string)($_GET['posicao'] ?? ''));
$minAge     = parse_optional_int($_GET['idade_min'] ?? '');
$maxAge     = parse_optional_int($_GET['idade_max'] ?? '');
$minMinutes = parse_optional_int($_GET['minutos_min'] ?? '');
$ordenar    = (string)($_GET['ordenar'] ?? 'golos');
$page       = max(1, (int)($_GET['page'] ?? 1));

// Listas para os <select> do formulário
$competitions = $pdo->query('
    SELECT id_competition, name, country
    FROM competition
    ORDER BY name
')->fetchAll();
$positions = $pdo->query('
    SELECT id_position, code, description
    FROM `position`
    ORDER BY id_position
')->fetchAll();

// 3. Montar o WHERE só com os filtros preenchidos
$where  = [];
$params = [];

if ($q !== '') {
    $where[] = '(player LIKE :q1 OR team LIKE :q2 OR nation LIKE :q3)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
}
if ($compId !== null) {
    $where[] = 'id_competition = :competition_id';
    $params[':competition_id'] = $compId;
}
if ($posCode !== '') {
    $where[] = '(main_position = :pos1 OR secondary_position = :pos2)';
    $params[':pos1'] = $posCode;
    $params[':pos2'] = $posCode;
}
if ($minAge !== null) {
    $where[] = 'age >= :min_age';
    $params[':min_age'] = $minAge;
}
if ($maxAge !== null) {
    $where[] = 'age <= :max_age';
    $params[':max_age'] = $maxAge;
}
if ($minMinutes !== null) {
    $where[] = 'minutes >= :min_minutes';
    $params[':min_minutes'] = $minMinutes;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Ordenações permitidas (lista fechada, nunca vem diretamente do utilizador)
$orderMap = [
    'golos'        => 'goals DESC, minutes DESC',
    'assistencias' => 'assists_p90 DESC, minutes DESC',
    'minutos'      => 'minutes DESC, player ASC',
    'nome'         => 'player ASC',
];
$orderSql = $orderMap[$ordenar] ?? $orderMap['golos'];

// 4. Contar os resultados (para a paginação)
$stmtCount = $pdo->prepare("
    SELECT COUNT(*)
    FROM vw_player_overview
    $whereSql
");
$stmtCount->execute($params);
$totalRows = (int)$stmtCount->fetchColumn();

$pg = pagination_meta($totalRows, $page, 20);

// 5. Consultar a view vw_player_overview (uma linha por jogador e equipa)
$stmtList = $pdo->prepare("
    SELECT id_player, player, nation, main_position, secondary_position,
           team, competition, age, matches_played, minutes,
           goals, assists_p90, pass_completion_pct
    FROM vw_player_overview
    $whereSql
    ORDER BY $orderSql
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) {
    $stmtList->bindValue($k, $v);
}
$stmtList->bindValue(':limit', $pg['per_page'], PDO::PARAM_INT);
$stmtList->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
$stmtList->execute();
$players = $stmtList->fetchAll();

render_public_header('Base de Dados de Futebol 2022–2023', 'home');
?>

<section class="hero-card">
    <div>
        <h1>Estatísticas de Futebol 2022–2023</h1>
        <p>
            Consulta pública da base de dados relacional das 5 principais ligas europeias
            (Premier League, La Liga, Serie A, Bundesliga e Ligue 1), integrada com sistema de
            autenticação e painel de administração CRUD completo.
        </p>
    </div>
    <div>
        <?php if (is_admin()): ?>
            <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-primary">Abrir Painel Admin &rarr;</a>
        <?php else: ?>
            <a href="<?= e(url('login.php')) ?>" class="btn btn-primary">Entrar no Painel Admin</a>
        <?php endif; ?>
    </div>
</section>

<section class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Jogadores</div>
        <div class="kpi-value"><?= number_format($totais['jogadores'], 0, ',', ' ') ?></div>
        <div class="kpi-sub">Tabela <code>player</code></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Equipas</div>
        <div class="kpi-value"><?= number_format($totais['equipas'], 0, ',', ' ') ?></div>
        <div class="kpi-sub">Tabela <code>team</code></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Competições</div>
        <div class="kpi-value"><?= number_format($totais['competicoes'], 0, ',', ' ') ?></div>
        <div class="kpi-sub">Tabela <code>competition</code></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Participações</div>
        <div class="kpi-value"><?= number_format($totais['participacoes'], 0, ',', ' ') ?></div>
        <div class="kpi-sub"><code>participation</code> + <code>statistics</code></div>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2>Pesquisar Jogadores &amp; Estatísticas</h2>
        <span class="muted"><?= number_format($totalRows, 0, ',', ' ') ?> resultado(s)</span>
    </div>
    <div class="card-body">
        <form method="get" action="<?= e(url('index.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label for="q">Pesquisa (jogador, equipa ou nação)</label>
                <input type="text" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Ex: Haaland, Arsenal, POR...">
            </div>
            <div class="form-group">
                <label for="competicao">Competição</label>
                <select id="competicao" name="competicao" class="form-control">
                    <option value="">Todas as ligas</option>
                    <?php foreach ($competitions as $c): ?>
                        <option value="<?= (int)$c['id_competition'] ?>" <?= $compId === (int)$c['id_competition'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?> (<?= e($c['country']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="posicao">Posição</label>
                <select id="posicao" name="posicao" class="form-control">
                    <option value="">Todas</option>
                    <?php foreach ($positions as $pos): ?>
                        <option value="<?= e($pos['code']) ?>" <?= $posCode === $pos['code'] ? 'selected' : '' ?>>
                            <?= e($pos['code']) ?> — <?= e($pos['description']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="idade_min">Idade mín.</label>
                <input type="number" id="idade_min" name="idade_min" class="form-control" min="14" max="50" value="<?= e($minAge) ?>">
            </div>
            <div class="form-group">
                <label for="idade_max">Idade máx.</label>
                <input type="number" id="idade_max" name="idade_max" class="form-control" min="14" max="50" value="<?= e($maxAge) ?>">
            </div>
            <div class="form-group">
                <label for="minutos_min">Minutos mín.</label>
                <input type="number" id="minutos_min" name="minutos_min" class="form-control" min="0" value="<?= e($minMinutes) ?>">
            </div>
            <div class="form-group">
                <label for="ordenar">Ordenar por</label>
                <select id="ordenar" name="ordenar" class="form-control">
                    <option value="golos" <?= $ordenar === 'golos' ? 'selected' : '' ?>>Mais golos</option>
                    <option value="assistencias" <?= $ordenar === 'assistencias' ? 'selected' : '' ?>>Assistências / 90m</option>
                    <option value="minutos" <?= $ordenar === 'minutos' ? 'selected' : '' ?>>Mais minutos</option>
                    <option value="nome" <?= $ordenar === 'nome' ? 'selected' : '' ?>>Nome (A–Z)</option>
                </select>
            </div>
            <div class="form-group" style="flex:0 0 auto;">
                <button type="submit" class="btn btn-primary">Filtrar</button>
                <a href="<?= e(url('index.php')) ?>" class="btn btn-outline">Limpar</a>
            </div>
        </form>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Jogador</th>
                    <th>Nação</th>
                    <th>Posição</th>
                    <th>Equipa</th>
                    <th>Competição</th>
                    <th class="num">Jogos</th>
                    <th class="num">Minutos</th>
                    <th class="num">Golos</th>
                    <th class="num">Ast/90</th>
                    <th class="num">Passe %</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$players): ?>
                    <tr>
                        <td colspan="10" class="muted" style="text-align:center;padding:28px;">
                            Nenhum registo encontrado. Importe <code>sql/02_insert_data.sql</code> ou ajuste os filtros.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($players as $r): ?>
                        <tr>
                            <td>
                                <a href="<?= e(url('jogador.php?id=' . (int)$r['id_player'])) ?>">
                                    <strong><?= e($r['player']) ?></strong>
                                </a>
                            </td>
                            <td>
                                <?php if ($r['nation']): ?>
                                    <span class="badge badge-nation"><?= e($r['nation']) ?></span>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e(pos_badge_class($r['main_position'])) ?>">
                                    <?= e($r['main_position']) ?><?= $r['secondary_position'] ? '/' . e($r['secondary_position']) : '' ?>
                                </span>
                            </td>
                            <td><?= e($r['team']) ?></td>
                            <td><span class="badge <?= e(league_badge_class($r['competition'])) ?>"><?= e($r['competition']) ?></span></td>
                            <td class="num"><?= e($r['matches_played']) ?></td>
                            <td class="num"><?= number_format((int)$r['minutes'], 0, ',', ' ') ?></td>
                            <td class="num"><strong><?= e($r['goals'] ?? '—') ?></strong></td>
                            <td class="num"><?= $r['assists_p90'] !== null ? e($r['assists_p90']) : '—' ?></td>
                            <td class="num"><?= $r['pass_completion_pct'] !== null ? e($r['pass_completion_pct']) . '%' : '—' ?></td>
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
                    <a class="btn btn-outline btn-sm" href="<?= e(url('index.php') . query_with(['page' => 1])) ?>">&laquo; Primeira</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('index.php') . query_with(['page' => $pg['page'] - 1])) ?>">&lsaquo; Anterior</a>
                <?php endif; ?>
                <?php if ($pg['page'] < $pg['total_pages']): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('index.php') . query_with(['page' => $pg['page'] + 1])) ?>">Seguinte &rsaquo;</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('index.php') . query_with(['page' => $pg['total_pages']])) ?>">Última &raquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php render_public_footer(); ?>
