-- Squad Maker FC - database schema
-- Maak eerst de database aan (pas de naam evt. aan in config/config.php):
--   CREATE DATABASE squad_maker_fc CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- en importeer dan dit bestand:
--   mysql -u root squad_maker_fc < database/schema.sql

CREATE TABLE IF NOT EXISTS players (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    overall_rating TINYINT UNSIGNED NOT NULL,

    -- De 6 hoofdstats van de kaart (0-99), gebruikt voor de positie-specifieke score.
    pace TINYINT UNSIGNED NOT NULL DEFAULT 0,
    shooting TINYINT UNSIGNED NOT NULL DEFAULT 0,
    passing TINYINT UNSIGNED NOT NULL DEFAULT 0,
    dribbling TINYINT UNSIGNED NOT NULL DEFAULT 0,
    defending TINYINT UNSIGNED NOT NULL DEFAULT 0,
    physical TINYINT UNSIGNED NOT NULL DEFAULT 0,

    -- Aparte keeper-rating, alleen relevant als de speler op GK gezet kan worden.
    gk_rating TINYINT UNSIGNED NULL,

    -- Verplicht deze speler in de basisopstelling (welke positie precies bepaalt de Optimizer nog steeds).
    always_starter TINYINT(1) NOT NULL DEFAULT 0,

    club VARCHAR(100) NULL,
    league VARCHAR(100) NULL,
    nation VARCHAR(100) NULL,
    notes VARCHAR(255) NULL,

    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Posities die een speler kan spelen. Eén rij per positie, is_primary markeert de hoofdpositie
-- op de kaart; extra rijen zijn de (evolution-)posities die je zelf aanvinkt.
CREATE TABLE IF NOT EXISTS player_positions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    player_id INT UNSIGNED NOT NULL,
    position_code VARCHAR(4) NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_player_position (player_id, position_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
