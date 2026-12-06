-- Je squads uit EA (uit de laatste club-scan). Worden bij elke import vervangen.
CREATE TABLE IF NOT EXISTS ea_squads (
    squad_id SMALLINT UNSIGNED PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    formation VARCHAR(30) NULL,
    formation_code VARCHAR(20) NULL,
    rating TINYINT UNSIGNED NULL,
    chemistry TINYINT UNSIGNED NULL,
    captain_ea_item_id BIGINT UNSIGNED NULL,
    starters TEXT NOT NULL,
    subs TEXT NOT NULL,
    reserves TEXT NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Objectives uit EA: Ultimate Team-categorieën en FC Hub. Worden bij elke import vervangen.
CREATE TABLE IF NOT EXISTS ea_objective_groups (
    group_id VARCHAR(80) PRIMARY KEY,
    source VARCHAR(10) NOT NULL,
    category VARCHAR(100) NULL,
    title VARCHAR(200) NOT NULL,
    subtitle TEXT NULL,
    status VARCHAR(20) NOT NULL,
    ends_at DATETIME NULL,
    repeatable TINYINT(1) NOT NULL DEFAULT 0,
    tasks_done SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    tasks_total SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    tasks MEDIUMTEXT NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- app_state bewaart ook het seizoen (JSON), dus meer ruimte.
ALTER TABLE app_state MODIFY value TEXT NULL;
