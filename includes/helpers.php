<?php
declare(strict_types=1);

/**
 * Safe HTML output escaping (XSS protection).
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Automatically detects the web base path of the project (works both at root
 * and in subfolders such as http://localhost:8080/projeto_final/ or MAMP).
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
 * Builds an absolute URL (used in confirmation and password reset emails).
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
 * Path relative to the application root for assets (CSS/JS) and internal links.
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
 * Redirects to a target URL and exits.
 */
function redirect(string $path): never
{
    $target = preg_match('#^https?://#i', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

/**
 * Generates or retrieves the current session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Hidden input field ready to include in any POST form.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Validates the submitted CSRF token.
 */
function verify_csrf(?string $token = null): bool
{
    $submitted = $token ?? ($_POST['csrf_token'] ?? '');
    $expected = $_SESSION['csrf_token'] ?? '';
    return is_string($submitted) && is_string($expected) && $expected !== '' && hash_equals($expected, $submitted);
}

/**
 * Requires a valid CSRF token or responds with HTTP 403.
 */
function require_csrf(): void
{
    if (!verify_csrf()) {
        http_response_code(403);
        exit('Invalid request: missing or expired CSRF token. Please go back, reload the page, and try again.');
    }
}

/**
 * Session flash messages.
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
 * Returns the client IP address (for rate limiting).
 */
function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return substr((string)$ip, 0, 45);
}

/**
 * Converts common PDO/MySQL errors into clear user-friendly messages.
 */
function friendly_db_error(PDOException $e): string
{
    $code = (int)($e->errorInfo[1] ?? 0);
    return match ($code) {
        1062 => 'A record with those unique values already exists in the database.',
        1451 => 'Cannot delete this record because other dependent records are linked to it.',
        1452 => 'Invalid reference: one of the selected related records does not exist.',
        3819 => 'Value violates a database validation rule (CHECK constraint). Please review your inputs.',
        default => (defined('APP_DEBUG') && APP_DEBUG)
            ? 'Database error: ' . $e->getMessage()
            : 'An error occurred while processing the database request.',
    };
}

/**
 * Computes pagination metadata.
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
 * Builds a query string preserving active filters during pagination.
 */
function query_with(array $overrides): string
{
    $params = array_merge($_GET, $overrides);
    $params = array_filter($params, static fn($v) => $v !== null && $v !== '');
    return $params ? '?' . http_build_query($params) : '';
}

/**
 * Parses an optional numeric string (accepts comma or dot) into float or null.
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
 * Parses an optional integer string into int or null.
 */
function parse_optional_int(mixed $value): ?int
{
    $str = trim((string)($value ?? ''));
    if ($str === '') {
        return null;
    }
    return is_numeric($str) ? (int)$str : null;
}

/**
 * Returns 2-letter initials for a player avatar.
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
 * Returns CSS color class for a position code (GK, DF, MF, FW).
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
 * Returns avatar gradient class for a position code.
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
 * Returns league color badge class.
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
