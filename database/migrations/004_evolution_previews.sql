-- EA's exacte resultaat van een evolution voor één kaart (opgevraagd met de knop
-- "Bekijk exact"). Wordt bij een nieuwe import gewist, omdat de kaart dan veranderd kan zijn.
CREATE TABLE IF NOT EXISTS ea_evolution_previews (
    slot_id INT UNSIGNED NOT NULL,
    ea_item_id BIGINT UNSIGNED NOT NULL,
    preview TEXT NOT NULL,
    fetched_at DATETIME NOT NULL,
    PRIMARY KEY (slot_id, ea_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
