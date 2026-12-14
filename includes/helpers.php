<?php
declare(strict_types=1);

/**
 * Escape seguro de saída HTML (proteção contra XSS).
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Deteta automaticamente o caminho base web do projeto (funciona tanto na raiz
 * como em subpastas, ex: http://localhost:8000/projeto_final/ ou MAMP).
 */
function base_path(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $rootReal = str_replace('\\', '/', realpath(ROOT_PATH) ?: ROOT_PATH);
    $scriptFile = (string)($_SERVER['SCRIPT_FILENAME'] ?? '');
    $scriptReal = $scriptFile !== '' ? str_replace('\\', '/', realpath($scriptFile) ?: $scriptFile) : '';
    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));

    if ($scriptReal !== '' && $scriptName !== '' && str_starts_with($scriptReal, $rootReal)) {
        $relScript = substr($scriptReal, strlen($rootReal));
        if ($relScript !== '' && str_ends_with($scriptName, $relScript)) {
            $cached = rtrim(substr($scriptName, 0, -strlen($relScript)), '/');
            return $cached;
        }
    }

    $fromConfig = defined('APP_URL') ? (string)(parse_url((string)APP_URL, PHP_URL_PATH) ?: '') : '';
    $cached = rtrim($fromConfig, '/');
    return $cached;
}

/**
 * Constrói um URL absoluto (usado em emails de confirmação e recuperação).
 */
function app_url(string $path = ''): string
{
    $cleanPath = ltrim($path, '/');

    if (!empty($_SERVER['HTTP_HOST'])) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $scheme = $isHttps ? 'https' : 'http';
        $base = $scheme . '://' . $_SERVER['HTTP_HOST'] . base_path();
        return $cleanPath === '' ? $base . '/' : $base . '/' . $cleanPath;
    }

    $base = rtrim((string)(defined('APP_URL') ? APP_URL : ''), '/');
    if ($cleanPath === '') {
        return $base !== '' ? $base . '/' : '/';
    }
    return ($base !== '' ? $base : '') . '/' . $cleanPath;
}

/**
 * Caminho relativo à raiz da aplicação para assets (CSS/JS) e links internos.
 */
function url(string $path = ''): string
{
    $base = base_path();
    $cleanPath = ltrim($path, '/');
    if ($cleanPath === '') {
        return ($base === '' ? '' : $base) . '/';
    }
    return $base . '/' . $cleanPath;
}

/**
 * Redireciona e termina o script.
 */
function redirect(string $path): never
{
    $target = preg_match('#^https?://#i', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

/**
 * Gera ou obtém o token CSRF da sessão atual.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Campo hidden pronto a inserir em qualquer formulário POST.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Valida o token CSRF recebido num pedido POST.
 */
function verify_csrf(?string $token = null): bool
{
    $submitted = $token ?? ($_POST['csrf_token'] ?? '');
    $expected = $_SESSION['csrf_token'] ?? '';
    return is_string($submitted) && is_string($expected) && $expected !== '' && hash_equals($expected, $submitted);
}

/**
 * Exige token CSRF válido; caso contrário responde com 403.
 */
function require_csrf(): void
{
    if (!verify_csrf()) {
        http_response_code(403);
        exit('Pedido inválido: token CSRF em falta ou expirado. Volte atrás, recarregue a página e tente novamente.');
    }
}

/**
 * Mensagens flash armazenadas em sessão.
 */
function flash_set(string $type, string $message): void
{
    $_SESSION['flashes'][] = [
        'type' => $type, // success | error | warning | info
        'message' => $message,
    ];
}

function flash_get_all(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

/**
 * Obtém o endereço IP do cliente (para rate limiting).
 */
function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return substr((string)$ip, 0, 45);
}

/**
 * Converte erros comuns de PDO/MySQL em mensagens claras para o utilizador.
 */
function friendly_db_error(PDOException $e): string
{
    $code = (int)($e->errorInfo[1] ?? 0);
    return match ($code) {
        1062 => 'Já existe um registo com esses dados únicos na base de dados.',
        1451 => 'Não é possível eliminar este registo porque tem registos associados. Elimine primeiro esses registos (por exemplo, as participações do jogador ou da equipa).',
        1452 => 'Referência inválida: um dos registos associados selecionados não existe.',
        // 3819 = CHECK violado no MySQL; 4025 = CHECK violado no MariaDB
        3819, 4025 => 'Algum valor está fora dos limites permitidos.',
        default => (defined('APP_DEBUG') && APP_DEBUG)
            ? 'Erro na base de dados: ' . $e->getMessage()
            : 'Ocorreu um erro ao processar o pedido na base de dados.',
    };
}

/**
 * Calcula metadados de paginação.
 */
function pagination_meta(int $total, int $page, int $perPage = 25): array
{
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = max(1, min($page, $totalPages));
    $offset = ($page - 1) * $perPage;
    return [
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => $totalPages,
        'offset' => $offset,
    ];
}

/**
 * Constrói query string preservando filtros atuais na paginação.
 */
function query_with(array $overrides): string
{
    $params = array_merge($_GET, $overrides);
    $params = array_filter($params, static fn($v) => $v !== null && $v !== '');
    return $params ? '?' . http_build_query($params) : '';
}

/**
 * Converte string numérica opcional (aceita vírgula ou ponto) em float ou null.
 */
function parse_optional_float(mixed $value): ?float
{
    $str = trim((string)($value ?? ''));
    if ($str === '') {
        return null;
    }
    $str = str_replace(',', '.', $str);
    return is_numeric($str) ? (float)$str : null;
}

/**
 * Converte string inteira opcional em int ou null.
 */
function parse_optional_int(mixed $value): ?int
{
    $str = trim((string)($value ?? ''));
    if ($str === '') {
        return null;
    }
    return is_numeric($str) ? (int)$str : null;
}

// ---------------------------------------------------------------------
// Funções visuais (badges e avatares) — usadas só para escolher classes CSS
// ---------------------------------------------------------------------

/**
 * Devolve as iniciais (2 letras) do jogador, para mostrar dentro do avatar.
 */
function player_initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    if (count($parts) >= 2) {
        return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[count($parts) - 1], 0, 1));
    }
    return mb_strtoupper(mb_substr(trim($name), 0, 2));
}

/**
 * Devolve a classe CSS da cor do badge de uma posição (GK, DF, MF, FW).
 */
function pos_badge_class(?string $code): string
{
    return match (strtoupper((string)$code)) {
        'GK' => 'badge-pos-gk',
        'DF' => 'badge-pos-df',
        'MF' => 'badge-pos-mf',
        'FW' => 'badge-pos-fw',
        default => 'badge-pos',
    };
}

/**
 * Devolve a classe CSS do gradiente do avatar, conforme a posição.
 */
function pos_avatar_class(?string $code): string
{
    return match (strtoupper((string)$code)) {
        'GK' => 'avatar-gk',
        'DF' => 'avatar-df',
        'MF' => 'avatar-mf',
        'FW' => 'avatar-fw',
        default => 'avatar-default',
    };
}

/**
 * Devolve a classe CSS da cor do badge de uma liga (competição).
 */
function league_badge_class(?string $league): string
{
    return match ($league) {
        'Premier League' => 'badge-league-pl',
        'La Liga'        => 'badge-league-ll',
        'Serie A'        => 'badge-league-sa',
        'Bundesliga'     => 'badge-league-bl',
        'Ligue 1'        => 'badge-league-l1',
        default          => 'badge-league',
    };
}
