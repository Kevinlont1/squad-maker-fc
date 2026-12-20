-- Spelers buiten de club: SBC-opslag (dubbele spelers) en "niet toegewezen" items.
-- Ze staan los van players, omdat je ze niet in een squad kunt zetten. Bij elke import vervangen.
CREATE TABLE IF NOT EXISTS ea_extra_players (
    ea_item_id BIGINT UNSIGNED PRIMARY KEY,
    ea_definition_id BIGINT UNSIGNED NULL,
    name VARCHAR(100) NOT NULL,
    overall_rating TINYINT UNSIGNED NOT NULL,
    primary_position VARCHAR(5) NOT NULL,
    positions VARCHAR(100) NOT NULL,
    club VARCHAR(100) NULL,
    league VARCHAR(100) NULL,
    nation VARCHAR(100) NULL,
    card_rarity SMALLINT NULL,
    card_type VARCHAR(60) NULL,
    location VARCHAR(20) NOT NULL,
    in_club TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
