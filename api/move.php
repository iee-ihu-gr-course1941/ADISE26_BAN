<?php
require_once __DIR__ . '/common.php';
require_method('POST');

$input = get_input_data();
$token = trim((string)($input['token'] ?? ''));
$player = require_player($token);

$cardId = filter_var($input['card_id'] ?? null, FILTER_VALIDATE_INT);
$fromX = filter_var($input['from_x'] ?? null, FILTER_VALIDATE_INT);
$fromY = filter_var($input['from_y'] ?? null, FILTER_VALIDATE_INT);
$toX = filter_var($input['to_x'] ?? null, FILTER_VALIDATE_INT);
$toY = filter_var($input['to_y'] ?? null, FILTER_VALIDATE_INT);

if (
    $cardId === false || $cardId === null ||
    $fromX === false || $fromX === null ||
    $fromY === false || $fromY === null ||
    $toX === false || $toX === null ||
    $toY === false || $toY === null
) {
    send_json(['ok' => false, 'error' => 'Missing or invalid move parameters.'], 400);
}

$res = execute_move(
    $player['piece_color'],
    (int)$cardId,
    (int)$fromX,
    (int)$fromY,
    (int)$toX,
    (int)$toY
);

if (!$res['ok']) {
    send_json($res, 400);
}

send_json($res, 200);
