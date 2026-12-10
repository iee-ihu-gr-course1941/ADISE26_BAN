<?php
require_once __DIR__ . '/common.php';
require_method('POST');

$input = get_input_data();
$token = trim((string)($input['token'] ?? ''));
$player = require_player($token);

$cardId = filter_var($input['card_id'] ?? null, FILTER_VALIDATE_INT);
if ($cardId === false || $cardId === null) {
    send_json(['ok' => false, 'error' => 'Missing or invalid card_id.'], 400);
}

$res = pass_turn($player['piece_color'], (int)$cardId);

if (!$res['ok']) {
    send_json($res, 400);
}

send_json($res, 200);
