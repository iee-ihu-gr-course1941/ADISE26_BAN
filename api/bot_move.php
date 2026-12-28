<?php
require_once __DIR__ . '/common.php';
require_method('POST');

$input = get_input_data();
$token = trim((string)($input['token'] ?? ''));
$player = require_player($token);

$pdo = get_db();
$statusRow = $pdo->query('SELECT `status`, `p_turn` FROM `game_status` WHERE `id` = 1')->fetch();

if (!$statusRow) {
    send_json(['ok' => false, 'error' => 'Game status not found.'], 400);
}

$status = (string)$statusRow['status'];
if (in_array($status, ['ended', 'aborted', 'aborded'], true)) {
    send_json(['ok' => false, 'error' => 'Game is not active.'], 400);
}

if (!in_array($status, ['initialized', 'started'], true)) {
    send_json(['ok' => false, 'error' => 'Game is not ready for moves.'], 400);
}

$turnColor = ($statusRow['p_turn'] === 'B') ? 'B' : 'R';
//if (isset($player['piece_color']) && $player['piece_color'] !== $turnColor) {
    //send_json(['ok' => false, 'error' => 'Not this player\'s turn.'], 403);
//} θα δω αν δουλευει ετσι δεν ξερω

$botColor = $turnColor;
$enemyColor = ($botColor === 'R') ? 'B' : 'R';

$piecesStmt = $pdo->prepare('SELECT `x`, `y`, `piece_type` FROM `board` WHERE `piece_color` = :color');
$piecesStmt->execute([':color' => $botColor]);
$pieces = $piecesStmt->fetchAll();

$enemyStmt = $pdo->prepare('SELECT `x`, `y`, `piece_type` FROM `board` WHERE `piece_color` = :color');
$enemyStmt->execute([':color' => $enemyColor]);
$enemies = $enemyStmt->fetchAll();

$enemyMap = [];
foreach ($enemies as $e) {
    $enemyMap[(int)$e['x'] . ',' . (int)$e['y']] = $e['piece_type'];
}

$cardsStmt = $pdo->prepare('SELECT `card_id` FROM `game_cards` WHERE `holder` = :holder');
$cardsStmt->execute([':holder' => $botColor]);
$cards = $cardsStmt->fetchAll();

$candidates = [];
$highPriority = [];

foreach ($cards as $c) {
    $cardId = (int)$c['card_id'];
    foreach ($pieces as $p) {
        $fromX = (int)$p['x'];
        $fromY = (int)$p['y'];
        $pType = $p['piece_type'];

        $legal = get_legal_moves($botColor, $cardId, $fromX, $fromY);
        foreach ($legal as $m) {
            $toX = (int)$m['x'];
            $toY = (int)$m['y'];
            $moveItem = [
                'card_id' => $cardId,
                'from_x' => $fromX,
                'from_y' => $fromY,
                'to_x' => $toX,
                'to_y' => $toY,
            ];
            $candidates[] = $moveItem;

            $capturesMaster = (($enemyMap[$toX . ',' . $toY] ?? null) === 'M');
            $reachesTemple = (
                ($pType === 'M' && $botColor === 'R' && $toX === 3 && $toY === 5) ||
                ($pType === 'M' && $botColor === 'B' && $toX === 3 && $toY === 1)
            );

            if ($capturesMaster || $reachesTemple) {
                $highPriority[] = $moveItem;
            }
        }
    }
}

if (!empty($candidates)) {
    $pool = !empty($highPriority) ? $highPriority : $candidates;
    $chosen = $pool[array_rand($pool)];

    $res = execute_move(
        $botColor,
        $chosen['card_id'],
        $chosen['from_x'],
        $chosen['from_y'],
        $chosen['to_x'],
        $chosen['to_y']
    );

    if (!$res['ok']) {
        send_json($res, 400);
    }

    if (!array_key_exists('bot_move', $res)) {
        $res['bot_move'] = $chosen;
    }
    send_json($res, 200);
}

if (!empty($cards)) {
    $passCardId = (int)$cards[0]['card_id'];
    $passRes = pass_turn($botColor, $passCardId);
    if (!$passRes['ok']) {
        send_json($passRes, 400);
    }
    send_json($passRes, 200);
}

send_json(['ok' => false, 'error' => 'No moves or cards available for bot.'], 400);
