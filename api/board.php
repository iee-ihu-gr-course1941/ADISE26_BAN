<?php
require_once __DIR__ . '/common.php';
require_method('GET');

$pdo = get_db();

$board = $pdo->query('SELECT `x`, `y`, `piece_color`, `piece_type` FROM `board` ORDER BY `y` DESC, `x` ASC')->fetchAll();

$cardsStmt = $pdo->query('
    SELECT c.`card_id`, c.`name`, c.`moves`, c.`first_player`, gc.`holder`
    FROM `game_cards` gc
    JOIN `cards_catalog` c ON c.`card_id` = gc.`card_id`
    ORDER BY c.`card_id` ASC
');
$cardsRaw = $cardsStmt->fetchAll();

$cards = [];
foreach ($cardsRaw as $c) {
    $cards[] = [
        'card_id' => (int)$c['card_id'],
        'name' => $c['name'],
        'moves' => json_decode($c['moves'], true),
        'first_player' => $c['first_player'],
        'holder' => $c['holder'],
    ];
}

$status = $pdo->query('SELECT `status`, `p_turn`, `result`, `last_change` FROM `game_status` WHERE `id` = 1')->fetch();
$players = $pdo->query('SELECT `piece_color`, `username`, `last_action` FROM `players` ORDER BY `piece_color` ASC')->fetchAll();

send_json([
    'ok' => true,
    'game_status' => $status,
    'players' => $players,
    'board' => $board,
    'cards' => $cards,
]);
