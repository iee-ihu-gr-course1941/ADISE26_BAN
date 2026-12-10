<?php
require_once __DIR__ . '/../lib/game_engine.php';

header('Content-Type: application/json; charset=utf-8');

function send_json(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function get_input_data(): array {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw ?: '', true);
    if (is_array($json) && !empty($json)) {
        return array_merge($_GET, $_POST, $json);
    }
    return array_merge($_GET, $_POST);
}

function require_method(string $method): void {
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== strtoupper($method)) {
        send_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
    }
}

function get_player_by_token(?string $token): ?array {
    if (!$token) {
        return null;
    }
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT `piece_color`, `username`, `token`, `last_action` FROM `players` WHERE `token` = :token LIMIT 1');
    $stmt->execute([':token' => $token]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function require_player(?string $token): array {
    $player = get_player_by_token($token);
    if (!$player) {
        send_json(['ok' => false, 'error' => 'Invalid or missing token.'], 401);
    }
    $pdo = get_db();
    $upd = $pdo->prepare('UPDATE `players` SET `last_action` = CURRENT_TIMESTAMP WHERE `piece_color` = :color');
    $upd->execute([':color' => $player['piece_color']]);
    return $player;
}
