-- Evolutions uit EA (EA noemt het "Academy"): beschikbaar en live, uit de laatste club-scan.
-- Deze gegevens zijn van EA en worden bij elke import helemaal vervangen.
CREATE TABLE IF NOT EXISTS ea_evolutions (
    slot_id INT UNSIGNED PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    category VARCHAR(100) NULL,
    status VARCHAR(40) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    player_ea_item_id BIGINT UNSIGNED NULL,
    current_level TINYINT UNSIGNED NULL,
    total_levels TINYINT UNSIGNED NOT NULL DEFAULT 0,
    timed TINYINT(1) NOT NULL DEFAULT 0,
    ends_at DATETIME NULL,
    enroll_ends_at DATETIME NULL,
    repeatable TINYINT(1) NOT NULL DEFAULT 0,
    remaining_repetitions SMALLINT NULL,
    exclusivity VARCHAR(20) NOT NULL DEFAULT 'none',
    ovr_boost TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ovr_cap TINYINT UNSIGNED NULL,
    requirements TEXT NOT NULL,
    levels MEDIUMTEXT NOT NULL,
    playstyles TEXT NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Welke kaarten uit je club volgens EA aan de eisen van een evolution voldoen.
CREATE TABLE IF NOT EXISTS ea_evolution_eligible (
    slot_id INT UNSIGNED NOT NULL,
    ea_item_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (slot_id, ea_item_id),
    KEY idx_item (ea_item_id),
    FOREIGN KEY (slot_id) REFERENCES ea_evolutions(slot_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Stats van de kaart vóór EA-evo's (JSON), om te tonen wat een evo veranderde.
ALTER TABLE players ADD COLUMN ea_base_stats VARCHAR(255) NULL AFTER ea_base_rating;

-- Wanneer de evolutions voor het laatst gescand zijn.
CREATE TABLE IF NOT EXISTS app_state (
    name VARCHAR(50) PRIMARY KEY,
    value VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
