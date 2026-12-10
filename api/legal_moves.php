<?php
require_once __DIR__ . '/common.php';
require_method('GET');

$input = get_input_data();
$token = trim((string)($input['token'] ?? ''));
$player = require_player($token);

$cardId = filter_var($input['card_id'] ?? null, FILTER_VALIDATE_INT);
$x = filter_var($input['x'] ?? null, FILTER_VALIDATE_INT);
$y = filter_var($input['y'] ?? null, FILTER_VALIDATE_INT);

if ($cardId === false || $cardId === null || $x === false || $x === null || $y === false || $y === null) {
    send_json(['ok' => false, 'error' => 'Missing or invalid parameters (card_id, x, y).'], 400);
}

$moves = get_legal_moves($player['piece_color'], (int)$cardId, (int)$x, (int)$y);

send_json([
    'ok' => true,
    'player_color' => $player['piece_color'],
    'card_id' => (int)$cardId,
    'from' => ['x' => (int)$x, 'y' => (int)$y],
    'legal_moves' => $moves,
]);
