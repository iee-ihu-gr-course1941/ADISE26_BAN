<?php
require_once __DIR__ . '/config.example.php';

function get_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function reset_board(): array {
    $pdo = get_db();
    $pdo->beginTransaction();

    try {
        $pdo->exec('DELETE FROM `board`');
        $pdo->exec('INSERT INTO `board` (`x`, `y`, `piece_color`, `piece_type`) SELECT `x`, `y`, `piece_color`, `piece_type` FROM `board_empty`');

        $stmt = $pdo->query('SELECT `card_id`, `first_player` FROM `cards_catalog` ORDER BY RAND() LIMIT 5');
        $fiveCards = $stmt->fetchAll();

        if (count($fiveCards) < 5) {
            throw new RuntimeException('Missing cards in cards_catalog.');
        }

        $pdo->exec('DELETE FROM `game_cards`');
        $insCard = $pdo->prepare('INSERT INTO `game_cards` (`card_id`, `holder`) VALUES (:card_id, :holder)');

        $holders = ['R', 'R', 'B', 'B', 'NEUTRAL'];
        foreach ($fiveCards as $i => $card) {
            $insCard->execute([
                ':card_id' => (int)$card['card_id'],
                ':holder'  => $holders[$i],
            ]);
        }

        $firstTurn = $fiveCards[4]['first_player'];

        $updStatus = $pdo->prepare('UPDATE `game_status` SET `status` = :status, `p_turn` = :p_turn, `result` = NULL WHERE `id` = 1');
        $updStatus->execute([
            ':status' => 'initialized',
            ':p_turn' => $firstTurn,
        ]);

        $pdo->commit();

        return [
            'ok' => true,
            'first_turn' => $firstTurn,
            'neutral_card_id' => (int)$fiveCards[4]['card_id'],
        ];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return [
            'ok' => false,
            'error' => $e->getMessage(),
        ];
    }
}

function get_legal_moves(string $color, int $cardId, int $fromX, int $fromY): array {
    $pdo = get_db();

    $stmtCell = $pdo->prepare('SELECT `piece_color`, `piece_type` FROM `board` WHERE `x` = :x AND `y` = :y');
    $stmtCell->execute([':x' => $fromX, ':y' => $fromY]);
    $cell = $stmtCell->fetch();

    if (!$cell || $cell['piece_color'] !== $color) {
        return [];
    }

    $stmtCard = $pdo->prepare('
        SELECT c.`moves`, gc.`holder`
        FROM `cards_catalog` c
        JOIN `game_cards` gc ON gc.`card_id` = c.`card_id`
        WHERE c.`card_id` = :card_id
    ');
    $stmtCard->execute([':card_id' => $cardId]);
    $card = $stmtCard->fetch();

    if (!$card || $card['holder'] !== $color) {
        return [];
    }

    $moves = json_decode($card['moves'], true);
    if (!is_array($moves)) {
        return [];
    }

    $boardRows = $pdo->query('SELECT `x`, `y`, `piece_color` FROM `board`')->fetchAll();
    $grid = [];
    foreach ($boardRows as $r) {
        $grid[(int)$r['x']][(int)$r['y']] = $r['piece_color'];
    }

    $legal = [];
    foreach ($moves as $delta) {
        $dx = (int)$delta[0];
        $dy = (int)$delta[1];

        if ($color === 'B') {
            $dx = -$dx;
            $dy = -$dy;
        }

        $toX = $fromX + $dx;
        $toY = $fromY + $dy;

        if ($toX < 1 || $toX > 5 || $toY < 1 || $toY > 5) {
            continue;
        }

        if (($grid[$toX][$toY] ?? null) === $color) {
            continue;
        }

        $legal[] = ['x' => $toX, 'y' => $toY];
    }

    return $legal;
}

function execute_move(string $color, int $cardId, int $fromX, int $fromY, int $toX, int $toY): array {
    $pdo = get_db();

    $statusRow = $pdo->query('SELECT `status`, `p_turn` FROM `game_status` WHERE `id` = 1')->fetch();
    if (!$statusRow || $statusRow['p_turn'] !== $color || in_array($statusRow['status'], ['ended', 'aborded'], true)) {
        return ['ok' => false, 'error' => 'Not player turn or game ended.'];
    }

    $legalMoves = get_legal_moves($color, $cardId, $fromX, $fromY);
    $isLegal = false;
    foreach ($legalMoves as $m) {
        if ($m['x'] === $toX && $m['y'] === $toY) {
            $isLegal = true;
            break;
        }
    }

    if (!$isLegal) {
        return ['ok' => false, 'error' => 'Illegal move.'];
    }

    $pdo->beginTransaction();
    try {
        $selFrom = $pdo->prepare('SELECT `piece_color`, `piece_type` FROM `board` WHERE `x` = :x AND `y` = :y');
        $selFrom->execute([':x' => $fromX, ':y' => $fromY]);
        $piece = $selFrom->fetch();

        $updTo = $pdo->prepare('UPDATE `board` SET `piece_color` = :c, `piece_type` = :t WHERE `x` = :x AND `y` = :y');
        $updTo->execute([
            ':c' => $piece['piece_color'],
            ':t' => $piece['piece_type'],
            ':x' => $toX,
            ':y' => $toY,
        ]);

        $updFrom = $pdo->prepare('UPDATE `board` SET `piece_color` = NULL, `piece_type` = NULL WHERE `x` = :x AND `y` = :y');
        $updFrom->execute([':x' => $fromX, ':y' => $fromY]);

        $neutralRow = $pdo->query("SELECT `card_id` FROM `game_cards` WHERE `holder` = 'NEUTRAL' LIMIT 1")->fetch();
        $neutralCardId = (int)$neutralRow['card_id'];

        $updNeutral = $pdo->prepare('UPDATE `game_cards` SET `holder` = :color WHERE `card_id` = :cid');
        $updNeutral->execute([':color' => $color, ':cid' => $neutralCardId]);

        $updPlayed = $pdo->prepare("UPDATE `game_cards` SET `holder` = 'NEUTRAL' WHERE `card_id` = :cid");
        $updPlayed->execute([':cid' => $cardId]);

        $win = check_win_condition();
        $nextTurn = ($color === 'R') ? 'B' : 'R';

        if ($win['winner'] !== null) {
            $updGame = $pdo->prepare("UPDATE `game_status` SET `status` = 'ended', `p_turn` = NULL, `result` = :res WHERE `id` = 1");
            $updGame->execute([':res' => $win['winner']]);
        } else {
            $updGame = $pdo->prepare("UPDATE `game_status` SET `status` = 'started', `p_turn` = :turn WHERE `id` = 1");
            $updGame->execute([':turn' => $nextTurn]);
        }

        $pdo->commit();

        return [
            'ok' => true,
            'winner' => $win['winner'],
            'win_reason' => $win['reason'],
            'next_turn' => $win['winner'] ? null : $nextTurn,
        ];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function check_win_condition(): array {
    $pdo = get_db();

    $stmt = $pdo->prepare('SELECT `x`, `y`, `piece_color`, `piece_type` FROM `board` WHERE `piece_type` = "M"');
    $stmt->execute();
    $masters = $stmt->fetchAll();

    $rMasterAlive = false;
    $bMasterAlive = false;

    foreach ($masters as $m) {
        if ($m['piece_color'] === 'R') {
            $rMasterAlive = true;
            if ((int)$m['x'] === 3 && (int)$m['y'] === 5) {
                return ['winner' => 'R', 'reason' => 'Way of the Stream'];
            }
        } elseif ($m['piece_color'] === 'B') {
            $bMasterAlive = true;
            if ((int)$m['x'] === 3 && (int)$m['y'] === 1) {
                return ['winner' => 'B', 'reason' => 'Way of the Stream'];
            }
        }
    }

    if (!$bMasterAlive && $rMasterAlive) {
        return ['winner' => 'R', 'reason' => 'Way of the Stone'];
    }
    if (!$rMasterAlive && $bMasterAlive) {
        return ['winner' => 'B', 'reason' => 'Way of the Stone'];
    }

    return ['winner' => null, 'reason' => null];
}

function has_any_legal_move(string $color): bool {
    $pdo = get_db();

    $stmtPieces = $pdo->prepare('SELECT `x`, `y` FROM `board` WHERE `piece_color` = :color');
    $stmtPieces->execute([':color' => $color]);
    $pieces = $stmtPieces->fetchAll();

    $stmtCards = $pdo->prepare('SELECT `card_id` FROM `game_cards` WHERE `holder` = :holder');
    $stmtCards->execute([':holder' => $color]);
    $cards = $stmtCards->fetchAll();

    foreach ($cards as $c) {
        $cardId = (int)$c['card_id'];
        foreach ($pieces as $p) {
            $moves = get_legal_moves($color, $cardId, (int)$p['x'], (int)$p['y']);
            if (!empty($moves)) {
                return true;
            }
        }
    }

    return false;
}

function pass_turn(string $color, int $cardId): array {
    $pdo = get_db();

    $statusRow = $pdo->query('SELECT `status`, `p_turn` FROM `game_status` WHERE `id` = 1')->fetch();
    if (!$statusRow || $statusRow['p_turn'] !== $color || in_array($statusRow['status'], ['ended', 'aborded'], true)) {
        return ['ok' => false, 'error' => 'Not player turn or game ended.'];
    }

    if (has_any_legal_move($color)) {
        return ['ok' => false, 'error' => 'Legal move available; pass not allowed.'];
    }

    $stmtCard = $pdo->prepare('SELECT `holder` FROM `game_cards` WHERE `card_id` = :cid');
    $stmtCard->execute([':cid' => $cardId]);
    $card = $stmtCard->fetch();
    if (!$card || $card['holder'] !== $color) {
        return ['ok' => false, 'error' => 'Card not owned by player.'];
    }

    $pdo->beginTransaction();
    try {
        $neutralRow = $pdo->query("SELECT `card_id` FROM `game_cards` WHERE `holder` = 'NEUTRAL' LIMIT 1")->fetch();
        $neutralCardId = (int)$neutralRow['card_id'];

        $updNeutral = $pdo->prepare('UPDATE `game_cards` SET `holder` = :color WHERE `card_id` = :cid');
        $updNeutral->execute([':color' => $color, ':cid' => $neutralCardId]);

        $updPlayed = $pdo->prepare("UPDATE `game_cards` SET `holder` = 'NEUTRAL' WHERE `card_id` = :cid");
        $updPlayed->execute([':cid' => $cardId]);

        $nextTurn = ($color === 'R') ? 'B' : 'R';
        $updGame = $pdo->prepare("UPDATE `game_status` SET `status` = 'started', `p_turn` = :turn WHERE `id` = 1");
        $updGame->execute([':turn' => $nextTurn]);

        $pdo->commit();
        return ['ok' => true, 'passed' => true, 'next_turn' => $nextTurn];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}