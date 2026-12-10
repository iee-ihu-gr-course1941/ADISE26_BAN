<?php
require_once __DIR__ . '/common.php';
require_method('POST');

$input = get_input_data();
$token = trim((string)($input['token'] ?? ''));
if ($token !== '') {
    require_player($token);
}

$pdo = get_db();
$res = reset_board();

if (!$res['ok']) {
    send_json(['ok' => false, 'error' => $res['error']], 500);
}

$pdo->exec("UPDATE `players` SET `username` = NULL, `token` = NULL, `last_action` = NULL");

send_json($res, 200);
