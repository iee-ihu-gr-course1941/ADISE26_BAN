

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `game_cards`;
DROP TABLE IF EXISTS `board`;
DROP TABLE IF EXISTS `board_empty`;
DROP TABLE IF EXISTS `cards_catalog`;
DROP TABLE IF EXISTS `players`;
DROP TABLE IF EXISTS `game_status`;

SET FOREIGN_KEY_CHECKS = 1;


CREATE TABLE `cards_catalog` (
  `card_id` TINYINT UNSIGNED NOT NULL,
  `name` VARCHAR(32) NOT NULL,
  `moves` JSON NOT NULL COMMENT 'Array of [dx, dy] relative to Red player',
  `first_player` ENUM('R', 'B') NOT NULL COMMENT 'Stamp color determining starting player',
  PRIMARY KEY (`card_id`),
  UNIQUE KEY `uq_card_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `board` (
  `x` TINYINT UNSIGNED NOT NULL,
  `y` TINYINT UNSIGNED NOT NULL,
  `piece_color` ENUM('R', 'B') DEFAULT NULL,
  `piece_type` ENUM('M', 'S') DEFAULT NULL COMMENT 'M = Master, S = Student',
  PRIMARY KEY (`x`, `y`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `board_empty` (
  `x` TINYINT UNSIGNED NOT NULL,
  `y` TINYINT UNSIGNED NOT NULL,
  `piece_color` ENUM('R', 'B') DEFAULT NULL,
  `piece_type` ENUM('M', 'S') DEFAULT NULL,
  PRIMARY KEY (`x`, `y`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `game_cards` (
  `card_id` TINYINT UNSIGNED NOT NULL,
  `holder` ENUM('R', 'B', 'NEUTRAL') NOT NULL,
  PRIMARY KEY (`card_id`),
  CONSTRAINT `fk_game_cards_catalog`
    FOREIGN KEY (`card_id`) REFERENCES `cards_catalog` (`card_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `players` (
  `piece_color` ENUM('R', 'B') NOT NULL,
  `username` VARCHAR(64) DEFAULT NULL,
  `token` VARCHAR(64) DEFAULT NULL,
  `last_action` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`piece_color`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `game_status` (
  `id` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `status` ENUM('not active', 'initialized', 'started', 'ended', 'aborded') NOT NULL DEFAULT 'not active',
  `p_turn` ENUM('R', 'B') DEFAULT NULL,
  `result` ENUM('R', 'B', 'D') DEFAULT NULL,
  `last_change` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


INSERT INTO `players` (`piece_color`, `username`, `token`, `last_action`) VALUES
('R', NULL, NULL, NULL),
('B', NULL, NULL, NULL);

INSERT INTO `game_status` (`id`, `status`, `p_turn`, `result`) VALUES
(1, 'not active', NULL, NULL);


INSERT INTO `board_empty` (`x`, `y`, `piece_color`, `piece_type`) VALUES
-- Γραμμή 1: Red Base (Master στο 3,1)
(1, 1, 'R', 'S'), (2, 1, 'R', 'S'), (3, 1, 'R', 'M'), (4, 1, 'R', 'S'), (5, 1, 'R', 'S'),
-- Γραμμές 2-4: Κενά τετράγωνα
(1, 2, NULL, NULL), (2, 2, NULL, NULL), (3, 2, NULL, NULL), (4, 2, NULL, NULL), (5, 2, NULL, NULL),
(1, 3, NULL, NULL), (2, 3, NULL, NULL), (3, 3, NULL, NULL), (4, 3, NULL, NULL), (5, 3, NULL, NULL),
(1, 4, NULL, NULL), (2, 4, NULL, NULL), (3, 4, NULL, NULL), (4, 4, NULL, NULL), (5, 4, NULL, NULL),
-- Γραμμή 5: Blue Base (Master στο 3,5)
(1, 5, 'B', 'S'), (2, 5, 'B', 'S'), (3, 5, 'B', 'M'), (4, 5, 'B', 'S'), (5, 5, 'B', 'S');

INSERT INTO `board` (`x`, `y`, `piece_color`, `piece_type`)
SELECT `x`, `y`, `piece_color`, `piece_type` FROM `board_empty`;


INSERT INTO `cards_catalog` (`card_id`, `name`, `moves`, `first_player`) VALUES
(1,  'Tiger',    '[[0, 2], [0, -1]]',                         'B'),
(2,  'Dragon',   '[[-2, 1], [2, 1], [-1, -1], [1, -1]]',      'R'),
(3,  'Frog',     '[[-2, 0], [-1, 1], [1, -1]]',               'R'),
(4,  'Rabbit',   '[[2, 0], [1, 1], [-1, -1]]',                'B'),
(5,  'Crab',     '[[-2, 0], [2, 0], [0, 1]]',                 'B'),
(6,  'Elephant', '[[-1, 0], [1, 0], [-1, 1], [1, 1]]',        'R'),
(7,  'Goose',    '[[-1, 0], [-1, 1], [1, 0], [1, -1]]',       'B'),
(8,  'Rooster',  '[[1, 0], [1, 1], [-1, 0], [-1, -1]]',       'R'),
(9,  'Monkey',   '[[-1, 1], [1, 1], [-1, -1], [1, -1]]',      'B'),
(10, 'Mantis',   '[[-1, 1], [1, 1], [0, -1]]',                'R'),
(11, 'Horse',    '[[-1, 0], [0, 1], [0, -1]]',                'R'),
(12, 'Ox',       '[[1, 0], [0, 1], [0, -1]]',                 'B'),
(13, 'Crane',    '[[0, 1], [-1, -1], [1, -1]]',               'B'),
(14, 'Boar',     '[[-1, 0], [1, 0], [0, 1]]',                 'R'),
(15, 'Eel',      '[[-1, 1], [-1, -1], [1, 0]]',               'B'),
(16, 'Cobra',    '[[1, 1], [1, -1], [-1, 0]]',                'R');
