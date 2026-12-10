<?php
declare(strict_types=1);

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
header('Cross-Origin-Opener-Policy: same-origin');
$cspNonce = base64_encode(random_bytes(16));
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$cspNonce}'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/mail.php';

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function require_csrf(): void
{
    $originOk = true;
    if (isset($_SERVER['HTTP_ORIGIN'])) {
        $origin = parse_url((string) $_SERVER['HTTP_ORIGIN']);
        $host = parse_url((string) ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
        $originOk = ($origin['host'] ?? '') === $host;
    }

    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$originOk || !hash_equals($_SESSION['csrf'] ?? '', (string) $token)) {
        json_response(['error' => 'Requisição inválida'], 419);
    }
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT id, name, email FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        json_response(['error' => 'Você precisa entrar'], 401);
    }
    return $user;
}

function event_role(PDO $pdo, int $eventId, int $userId): ?string
{
    $stmt = $pdo->prepare('SELECT role FROM event_participants WHERE event_id = ? AND user_id = ? AND status = ? LIMIT 1');
    $stmt->execute([$eventId, $userId, 'accepted']);
    $role = $stmt->fetchColumn();

    if (!$role) {
        $stmt = $pdo->prepare('SELECT 1 FROM events WHERE id = ? AND owner_id = ?');
        $stmt->execute([$eventId, $userId]);
        $role = $stmt->fetchColumn() ? 'owner' : null;
    }
    return $role ? (string) $role : null;
}

function can_edit_event(PDO $pdo, int $eventId, int $userId): bool
{
    $role = event_role($pdo, $eventId, $userId);
    return in_array($role, ['owner', 'editor'], true);
}

function clean(string $value): string
{
    return trim($value);
}

function login_allowed(): bool
{
    $now = time();
    if (isset($_SESSION['login_block_until']) && $_SESSION['login_block_until'] > $now) {
        return false;
    }
    if (isset($_SESSION['login_block_until']) && $_SESSION['login_block_until'] <= $now) {
        unset($_SESSION['login_block_until'], $_SESSION['login_failures']);
    }
    return true;
}

function login_failed(): void
{
    $_SESSION['login_failures'] = ((int) ($_SESSION['login_failures'] ?? 0)) + 1;
    if ($_SESSION['login_failures'] >= 5) {
        $_SESSION['login_block_until'] = time() + 900;
    }
}

function login_succeeded(): void
{
    unset($_SESSION['login_failures'], $_SESSION['login_block_until']);
}

function require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $method) {
        json_response(['error' => 'Método não permitido'], 405);
    }
}

function json_body(): array
{
    $body = json_decode((string) file_get_contents('php://input'), true);
    return is_array($body) ? $body : [];
}

function valid_datetime(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d\TH:i', $value);
    return $date !== false && $date->format('Y-m-d\TH:i') === $value;
}

if ($isHttps) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
