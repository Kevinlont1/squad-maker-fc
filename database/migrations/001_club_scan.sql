-- Koppeling met je EA-club: elke gescande kaart wordt herkend aan zijn EA-kaart-ID.
ALTER TABLE players
    ADD COLUMN ea_item_id BIGINT UNSIGNED NULL AFTER id,
    ADD COLUMN ea_definition_id INT UNSIGNED NULL AFTER ea_item_id,
    ADD COLUMN is_loan TINYINT(1) NOT NULL DEFAULT 0 AFTER always_starter,
    ADD COLUMN ea_evolved TINYINT(1) NOT NULL DEFAULT 0 AFTER is_loan,
    ADD COLUMN ea_base_rating TINYINT UNSIGNED NULL AFTER ea_evolved,
    ADD COLUMN last_scanned_at DATETIME NULL AFTER ea_base_rating,
    ADD UNIQUE KEY uniq_ea_item (ea_item_id);
