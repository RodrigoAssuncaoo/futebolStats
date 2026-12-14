<?php
declare(strict_types=1);

/**
 * Obtém os dados do utilizador autenticado atual (ou null se não autenticado).
 */
function current_user(): ?array
{
    static $loaded = false;
    static $user = null;

    if ($loaded) {
        return $user;
    }
    $loaded = true;

    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) && !ctype_digit((string)$userId)) {
        return null;
    }

    $stmt = get_pdo()->prepare(
        'SELECT id_app_user, name, email, role, email_verified, active, created_at, last_login
         FROM app_user
         WHERE id_app_user = :id AND active = 1
         LIMIT 1'
    );
    $stmt->execute([':id' => (int)$userId]);
    $row = $stmt->fetch();

    if (!$row) {
        unset($_SESSION['user_id']);
        return null;
    }

    $user = $row;
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $user = current_user();
    return $user !== null && $user['role'] === 'admin';
}

/**
 * Exige utilizador autenticado; redireciona para login caso contrário.
 */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        flash_set('warning', 'Inicie sessão para aceder a esta página.');
        redirect('login.php');
    }
    return $user;
}

/**
 * Exige perfil de administrador; redireciona ou devolve 403.
 */
function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        flash_set('error', 'Acesso restrito a administradores.');
        redirect('index.php');
    }
    return $user;
}

/**
 * Inicia sessão de forma segura após autenticação válida.
 */
function login_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id_app_user'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $stmt = get_pdo()->prepare('UPDATE app_user SET last_login = NOW() WHERE id_app_user = :id');
    $stmt->execute([':id' => (int)$user['id_app_user']]);
}

/**
 * Termina e destrói a sessão completamente.
 */
function logout_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    session_destroy();
}

/**
 * Verifica se o email ou IP excedeu o limite de tentativas na janela temporal.
 */
function is_rate_limited(string $acao, string $email, string $ip, int $maxTentativas = 5, int $janelaMinutos = 15): bool
{
    $pdo = get_pdo();
    $limiteTempo = date('Y-m-d H:i:s', time() - ($janelaMinutos * 60));

    $stmtEmail = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempt
         WHERE action = :action AND email = :email AND success = 0 AND created_at >= :since'
    );
    $stmtEmail->execute([
        ':action' => $acao,
        ':email' => mb_strtolower(trim($email)),
        ':since' => $limiteTempo,
    ]);
    if ((int)$stmtEmail->fetchColumn() >= $maxTentativas) {
        return true;
    }

    $stmtIp = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempt
         WHERE action = :action AND ip = :ip AND success = 0 AND created_at >= :since'
    );
    $stmtIp->execute([
        ':action' => $acao,
        ':ip' => $ip,
        ':since' => $limiteTempo,
    ]);
    return (int)$stmtIp->fetchColumn() >= ($maxTentativas * 2);
}

/**
 * Regista tentativa de login ou pedido de recuperação na tabela login_attempt.
 */
function record_attempt(string $acao, string $email, string $ip, bool $sucesso): void
{
    $stmt = get_pdo()->prepare(
        'INSERT INTO login_attempt (action, email, ip, success) VALUES (:action, :email, :ip, :success)'
    );
    $stmt->execute([
        ':action' => $acao,
        ':email' => mb_strtolower(trim($email)),
        ':ip' => $ip,
        ':success' => $sucesso ? 1 : 0,
    ]);
}

/**
 * Cria token de uso único (guardado com hash SHA-256 na BD) com validade definida em minutos.
 */
function create_auth_token(int $userId, string $tipo, int $validadeMinutos): string
{
    $pdo = get_pdo();

    // Invalida tokens anteriores do mesmo tipo ainda por usar
    $inv = $pdo->prepare(
        'UPDATE auth_token SET used_at = NOW()
         WHERE app_user_id = :uid AND type = :type AND used_at IS NULL'
    );
    $inv->execute([':uid' => $userId, ':type' => $tipo]);

    $rawToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $expiraEm = date('Y-m-d H:i:s', time() + ($validadeMinutos * 60));

    $ins = $pdo->prepare(
        'INSERT INTO auth_token (app_user_id, type, token_hash, expires_at)
         VALUES (:uid, :type, :hash, :expires_at)'
    );
    $ins->execute([
        ':uid' => $userId,
        ':type' => $tipo,
        ':hash' => $tokenHash,
        ':expires_at' => $expiraEm,
    ]);

    return $rawToken;
}

/**
 * Verifica se um token existe, não foi usado e ainda está dentro da validade.
 */
function find_valid_token(string $rawToken, string $tipo): ?array
{
    if ($rawToken === '' || strlen($rawToken) > 128) {
        return null;
    }

    $stmt = get_pdo()->prepare(
        'SELECT t.id_auth_token, t.app_user_id, t.expires_at, u.name, u.email, u.active
         FROM auth_token t
         INNER JOIN app_user u ON u.id_app_user = t.app_user_id
         WHERE t.token_hash = :hash
           AND t.type = :type
           AND t.used_at IS NULL
           AND t.expires_at >= NOW()
         LIMIT 1'
    );
    $stmt->execute([
        ':hash' => hash('sha256', $rawToken),
        ':type' => $tipo,
    ]);

    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Marca um token como consumido (uso único).
 */
function mark_token_used(int $tokenId): void
{
    $stmt = get_pdo()->prepare('UPDATE auth_token SET used_at = NOW() WHERE id_auth_token = :id');
    $stmt->execute([':id' => $tokenId]);
}
