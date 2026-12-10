<?php
require_once __DIR__ . '/common.php';
require_method('GET');

$pdo = get_db();

$status = $pdo->query('SELECT `status`, `p_turn`, `result`, `last_change` FROM `game_status` WHERE `id` = 1')->fetch();
$players = $pdo->query('SELECT `piece_color`, `username`, `last_action` FROM `players` ORDER BY `piece_color` ASC')->fetchAll();

send_json([
    'ok' => true,
    'game_status' => $status,
    'players' => $players,
]);
