<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/mail.php';

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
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
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) $token)) {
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
