<?php
declare(strict_types=1);

/**
 * Returns the currently authenticated user (or null if not logged in).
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
 * Requires an authenticated user; redirects to login otherwise.
 */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        flash_set('warning', 'Please sign in to access this page.');
        redirect('login.php');
    }
    return $user;
}

/**
 * Requires administrator privileges; redirects with 403 otherwise.
 */
function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        flash_set('error', 'Access restricted to administrators.');
        redirect('index.php');
    }
    return $user;
}

/**
 * Starts a secure session after valid authentication.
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
 * Completely destroys the current session and its cookie.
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
 * Checks whether the email or IP exceeded the allowed attempts within the time window.
 * Actions: 'login' | 'password_reset'
 */
function is_rate_limited(string $action, string $email, string $ip, int $maxAttempts = 5, int $windowMinutes = 15): bool
{
    $pdo = get_pdo();
    $since = date('Y-m-d H:i:s', time() - ($windowMinutes * 60));

    $stmtEmail = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempt
         WHERE action = :action AND email = :email AND success = 0 AND created_at >= :since'
    );
    $stmtEmail->execute([
        ':action' => $action,
        ':email'  => mb_strtolower(trim($email)),
        ':since'  => $since,
    ]);
    if ((int)$stmtEmail->fetchColumn() >= $maxAttempts) {
        return true;
    }

    $stmtIp = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempt
         WHERE action = :action AND ip = :ip AND success = 0 AND created_at >= :since'
    );
    $stmtIp->execute([
        ':action' => $action,
        ':ip'     => $ip,
        ':since'  => $since,
    ]);
    return (int)$stmtIp->fetchColumn() >= ($maxAttempts * 2);
}

/**
 * Records a login attempt or password recovery request in login_attempt.
 */
function record_attempt(string $action, string $email, string $ip, bool $success): void
{
    $stmt = get_pdo()->prepare(
        'INSERT INTO login_attempt (action, email, ip, success) VALUES (:action, :email, :ip, :success)'
    );
    $stmt->execute([
        ':action'  => $action,
        ':email'   => mb_strtolower(trim($email)),
        ':ip'      => $ip,
        ':success' => $success ? 1 : 0,
    ]);
}

/**
 * Creates a single-use token (stored as SHA-256 hash in auth_token) with expiry in minutes.
 * Types: 'email_verification' | 'password_reset'
 */
function create_auth_token(int $userId, string $type, int $validMinutes): string
{
    $pdo = get_pdo();

    // Invalidate previous unused tokens of the same type
    $inv = $pdo->prepare(
        'UPDATE auth_token SET used_at = NOW()
         WHERE app_user_id = :uid AND type = :type AND used_at IS NULL'
    );
    $inv->execute([':uid' => $userId, ':type' => $type]);

    $rawToken  = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $expiresAt = date('Y-m-d H:i:s', time() + ($validMinutes * 60));

    $ins = $pdo->prepare(
        'INSERT INTO auth_token (app_user_id, type, token_hash, expires_at)
         VALUES (:uid, :type, :hash, :expires)'
    );
    $ins->execute([
        ':uid'     => $userId,
        ':type'    => $type,
        ':hash'    => $tokenHash,
        ':expires' => $expiresAt,
    ]);

    return $rawToken;
}

/**
 * Finds a token that exists, has not been used, and has not expired.
 */
function find_valid_token(string $rawToken, string $type): ?array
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
        ':type' => $type,
    ]);

    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Marks a token as consumed (single-use).
 */
function mark_token_used(int $tokenId): void
{
    $stmt = get_pdo()->prepare('UPDATE auth_token SET used_at = NOW() WHERE id_auth_token = :id');
    $stmt->execute([':id' => $tokenId]);
}
