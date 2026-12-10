<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

$action = $_GET['action'] ?? '';

try {
    $pdo = getPDO();

    if ($action === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $body = json_body();
        $name = clean((string) ($body['name'] ?? ''));
        $email = strtolower(clean((string) ($body['email'] ?? '')));
        $password = (string) ($body['password'] ?? '');
        $strongPassword = strlen($password) >= 10
            && preg_match('/[a-z]/', $password)
            && preg_match('/[A-Z]/', $password)
            && preg_match('/[0-9]/', $password);
        if (strlen($name) < 2 || strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$strongPassword) {
            json_response(['error' => 'Informe nome válido e senha com 10 caracteres, incluindo letras maiúsculas, minúsculas e número'], 422);
        }
        $stmt = $pdo->prepare('INSERT INTO users (name,email,password_hash) VALUES (?,?,?)');
        try {
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        } catch (PDOException $e) {
            json_response(['error' => 'Este e-mail já está cadastrado'], 409);
        }
        $_SESSION['user_id'] = (int) $pdo->lastInsertId();
        json_response(['user' => current_user()]);
    }

    if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        if (!login_allowed()) {
            json_response(['error' => 'Muitas tentativas. Aguarde 15 minutos'], 429);
        }
        $body = json_body();
        $email = strtolower(clean((string) ($body['email'] ?? '')));
        $password = (string) ($body['password'] ?? '');
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            login_failed();
            json_response(['error' => 'E-mail ou senha incorretos'], 401);
        }
        login_succeeded();
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        json_response(['user' => current_user()]);
    }

    if ($action === 'logout') {
        require_method('POST');
        require_csrf();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        json_response(['ok' => true]);
    }

    if ($action === 'me') {
        $user = current_user();
        json_response(['user' => $user]);
    }

    $user = require_login();

    if ($action === 'events' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $from = clean((string) ($_GET['from'] ?? ''));
        $to = clean((string) ($_GET['to'] ?? ''));
        $params = [(int) $user['id'], (int) $user['id']];
        $period = '';
        if ($from !== '' && $to !== '') {
            $period = ' AND e.start_at < ? AND e.end_at > ?';
            $params[] = $to;
            $params[] = $from;
        }
        $stmt = $pdo->prepare("SELECT DISTINCT e.* FROM events e
            LEFT JOIN event_participants p ON p.event_id = e.id AND p.status = 'accepted'
            WHERE (e.owner_id = ? OR p.user_id = ?) $period
            ORDER BY e.start_at");
        $stmt->execute($params);
        $events = $stmt->fetchAll();
        foreach ($events as &$event) {
            $event['can_edit'] = can_edit_event($pdo, (int) $event['id'], (int) $user['id']);
        }
        json_response(['events' => $events]);
    }

    if ($action === 'event-save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $body = json_body();
        $id = (int) ($body['id'] ?? 0);
        $title = clean((string) ($body['title'] ?? ''));
        $start = clean((string) ($body['start_at'] ?? ''));
        $end = clean((string) ($body['end_at'] ?? ''));
        $description = clean((string) ($body['description'] ?? ''));
        $location = clean((string) ($body['location'] ?? ''));
        $color = clean((string) ($body['color'] ?? '#4f46e5'));
        if ($title === '' || strlen($title) > 180 || strlen($description) > 5000 || strlen($location) > 255 || !preg_match('/^#[0-9a-fA-F]{6}$/', $color) || !valid_datetime($start) || !valid_datetime($end)) {
            json_response(['error' => 'Dados do evento inválidos'], 422);
        }
        $startTimestamp = strtotime(str_replace('T', ' ', $start));
        $endTimestamp = strtotime(str_replace('T', ' ', $end));
        if ($endTimestamp <= $startTimestamp) {
            json_response(['error' => 'O fim deve ser posterior ao início'], 422);
        }
        if ($id && !can_edit_event($pdo, $id, (int) $user['id'])) {
            json_response(['error' => 'Você não pode editar este evento'], 403);
        }

        $isNew = $id === 0;
        $pdo->beginTransaction();
        if ($id) {
            $stmt = $pdo->prepare('UPDATE events SET title=?,description=?,location=?,start_at=?,end_at=?,color=? WHERE id=?');
            $stmt->execute([$title, clean((string) ($body['description'] ?? '')), clean((string) ($body['location'] ?? '')), date('Y-m-d H:i:s', strtotime($start)), date('Y-m-d H:i:s', strtotime($end)), clean((string) ($body['color'] ?? '#4f46e5')), $id]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO events (owner_id,title,description,location,start_at,end_at,color) VALUES (?,?,?,?,?,?,?)');
            $stmt->execute([(int) $user['id'], $title, clean((string) ($body['description'] ?? '')), clean((string) ($body['location'] ?? '')), date('Y-m-d H:i:s', strtotime($start)), date('Y-m-d H:i:s', strtotime($end)), clean((string) ($body['color'] ?? '#4f46e5'))]);
            $id = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO event_participants (event_id,user_id,email,role,status) VALUES (?,?,?,?,?)')->execute([$id, (int) $user['id'], $user['email'], 'owner', 'accepted']);
        }
        $pdo->prepare('INSERT INTO event_activity (event_id,user_id,action,details) VALUES (?,?,?,?)')
            ->execute([$id, (int) $user['id'], $isNew ? 'created' : 'updated', json_encode(['title' => $title])]);
        $pdo->commit();
        json_response(['id' => $id]);
    }

    if ($action === 'event-delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $body = json_body();
        $id = (int) ($body['id'] ?? 0);
        $role = event_role($pdo, $id, (int) $user['id']);
        if ($role !== 'owner') {
            json_response(['error' => 'Somente o proprietário pode excluir'], 403);
        }
        $pdo->prepare('DELETE FROM events WHERE id=?')->execute([$id]);
        json_response(['ok' => true]);
    }

    if ($action === 'participants' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $body = json_body();
        $eventId = (int) ($body['event_id'] ?? 0);
        if (!can_edit_event($pdo, $eventId, (int) $user['id'])) {
            json_response(['error' => 'Você não pode gerenciar participantes'], 403);
        }
        $email = strtolower(clean((string) ($body['email'] ?? '')));
        $role = (string) ($body['role'] ?? 'viewer');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ['editor', 'viewer'], true)) {
            json_response(['error' => 'E-mail ou permissão inválida'], 422);
        }
        $token = bin2hex(random_bytes(32));
        $stmt = $pdo->prepare('INSERT INTO event_participants (event_id,email,role,status,invitation_token) VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE role=VALUES(role),status="pending",invitation_token=VALUES(invitation_token),updated_at=CURRENT_TIMESTAMP');
        $stmt->execute([$eventId, $email, $role, 'pending', $token]);

        $participant = $pdo->prepare('SELECT id FROM event_participants WHERE event_id=? AND email=?');
        $participant->execute([$eventId, $email]);
        $participantId = (int) $participant->fetchColumn();
        $userStmt = $pdo->prepare('SELECT id FROM users WHERE email=?');
        $userStmt->execute([$email]);
        $participantUserId = $userStmt->fetchColumn();
        if ($participantUserId) {
            $pdo->prepare('UPDATE event_participants SET user_id=? WHERE id=?')->execute([(int) $participantUserId, $participantId]);
        }

        $pdo->prepare('INSERT INTO notifications (event_id,email,type,message) VALUES (?,?,?,?)')
            ->execute([$eventId, $email, 'invitation', 'Convite para participar de um evento']);

        $baseUrl = rtrim(getenv('APP_URL') ?: 'http://127.0.0.1:8000', '/');
        $base = $baseUrl . '/index.php?invite=' . $token;
        sendAppMail($email, 'Convite para evento', "Você recebeu um convite para participar de um evento.\n\nAbra: {$base}");
        json_response(['ok' => true]);
    }

    if ($action === 'notifications') {
        $stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id=? OR email=(SELECT email FROM users WHERE id=?) ORDER BY created_at DESC LIMIT 30');
        $stmt->execute([(int) $user['id'], (int) $user['id']]);
        json_response(['notifications' => $stmt->fetchAll()]);
    }

    if ($action === 'notification-read' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $body = json_body();
        $id = (int) ($body['id'] ?? 0);
        $pdo->prepare('UPDATE notifications n JOIN users u ON u.id=? SET n.is_read=1 WHERE n.id=? AND (n.user_id=? OR n.email=u.email)')
            ->execute([(int) $user['id'], $id, (int) $user['id']]);
        json_response(['ok' => true]);
    }

    if ($action === 'invite-accept' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $loggedUser = require_login();
        $body = json_body();
        $token = clean((string) ($body['token'] ?? ''));
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            json_response(['error' => 'Convite inválido'], 422);
        }
        $stmt = $pdo->prepare('SELECT * FROM event_participants WHERE invitation_token=? LIMIT 1');
        $stmt->execute([$token]);
        $participant = $stmt->fetch();
        if (!$participant) {
            json_response(['error' => 'Convite não encontrado'], 404);
        }
        if (strtolower((string) $participant['email']) !== strtolower((string) $loggedUser['email'])) {
            json_response(['error' => 'Este convite pertence a outro e-mail'], 403);
        }
        $pdo->prepare('UPDATE event_participants SET user_id=?,status="accepted",invitation_token=NULL,updated_at=CURRENT_TIMESTAMP WHERE id=?')
            ->execute([(int) $loggedUser['id'], (int) $participant['id']]);
        $pdo->prepare('INSERT INTO notifications (user_id,event_id,type,message,is_read) VALUES (?,?,?,?,1)')
            ->execute([(int) $loggedUser['id'], (int) $participant['event_id'], 'invitation_accepted', 'Convite aceito']);
        json_response(['ok' => true]);
    }

    json_response(['error' => 'Ação desconhecida'], 404);
} catch (Throwable $e) {
    error_log('Agenda server error: ' . $e->getMessage());
    json_response(['error' => 'Erro interno do servidor'], 500);
}
