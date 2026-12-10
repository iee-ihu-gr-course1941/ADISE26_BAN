<?php
require_once __DIR__ . '/common.php';
require_method('POST');

$input = get_input_data();
$username = trim((string)($input['username'] ?? ''));
$preferredColor = strtoupper(trim((string)($input['color'] ?? '')));

if ($username === '') {
    send_json(['ok' => false, 'error' => 'Username is required.'], 400);
}

$pdo = get_db();

try {
    $pdo->beginTransaction();

    $players = $pdo->query('SELECT `piece_color`, `username`, `token` FROM `players` ORDER BY `piece_color` ASC')->fetchAll();
    $byColor = [];
    foreach ($players as $p) {
        $byColor[$p['piece_color']] = $p;
    }

    $assignedColor = null;

    if ($preferredColor === 'R' || $preferredColor === 'B') {
        if ($byColor[$preferredColor]['username'] !== null && $byColor[$preferredColor]['username'] !== $username) {
            $pdo->rollBack();
            send_json(['ok' => false, 'error' => 'Selected color is already taken.'], 409);
        }
        $assignedColor = $preferredColor;
    } else {
        if ($byColor['R']['username'] === null || $byColor['R']['username'] === $username) {
            $assignedColor = 'R';
        } elseif ($byColor['B']['username'] === null || $byColor['B']['username'] === $username) {
            $assignedColor = 'B';
        } else {
            $pdo->rollBack();
            send_json(['ok' => false, 'error' => 'Both player slots are already occupied.'], 409);
        }
    }

    $token = bin2hex(random_bytes(16));

    $updPlayer = $pdo->prepare('
        UPDATE `players`
        SET `username` = :username, `token` = :token, `last_action` = CURRENT_TIMESTAMP
        WHERE `piece_color` = :color
    ');
    $updPlayer->execute([
        ':username' => $username,
        ':token'    => $token,
        ':color'    => $assignedColor,
    ]);

    $updatedPlayers = $pdo->query('SELECT `piece_color`, `username`, `last_action` FROM `players`')->fetchAll();
    $activeCount = 0;
    foreach ($updatedPlayers as $up) {
        if ($up['username'] !== null) {
            $activeCount++;
        }
    }

    $statusRow = $pdo->query('SELECT `status`, `p_turn`, `result` FROM `game_status` WHERE `id` = 1')->fetch();

    if ($statusRow['status'] === 'not active' || $statusRow['status'] === 'ended' || $statusRow['status'] === 'aborded') {
        $pdo->commit();
        $resetRes = reset_board();
        if (!$resetRes['ok']) {
            send_json(['ok' => false, 'error' => $resetRes['error']], 500);
        }
        $pdo->beginTransaction();
    }

    if ($activeCount === 2) {
        $pdo->exec("UPDATE `game_status` SET `status` = 'started' WHERE `id` = 1 AND `status` != 'ended'");
    } else {
        $pdo->exec("UPDATE `game_status` SET `status` = 'initialized' WHERE `id` = 1 AND `status` = 'not active'");
    }

    $finalStatus = $pdo->query('SELECT `status`, `p_turn`, `result`, `last_change` FROM `game_status` WHERE `id` = 1')->fetch();

    $pdo->commit();

    send_json([
        'ok' => true,
        'player_color' => $assignedColor,
        'username' => $username,
        'token' => $token,
        'game_status' => $finalStatus,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    send_json(['ok' => false, 'error' => $e->getMessage()], 500);
}
