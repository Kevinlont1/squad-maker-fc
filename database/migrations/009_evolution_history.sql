-- Welke evolutions een kaart heeft gehad. EA geeft dat niet door (alleen het eindresultaat),
-- dus de app houdt het zelf bij: bij elke import wie in welke live evo zit ('scan'), plus wat
-- je zelf toevoegt ('manual'). Los van ea_evolutions, zodat het een nieuwe scan overleeft.
CREATE TABLE IF NOT EXISTS ea_evolution_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ea_item_id BIGINT UNSIGNED NOT NULL,
    slot_id INT UNSIGNED NULL,
    name VARCHAR(150) NOT NULL,
    source VARCHAR(10) NOT NULL DEFAULT 'scan',
    last_level TINYINT UNSIGNED NULL,
    total_levels TINYINT UNSIGNED NULL,
    first_seen_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    finished_at DATETIME NULL,
    KEY idx_item (ea_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Wat nu al live loopt meteen meenemen.
INSERT INTO ea_evolution_history (ea_item_id, slot_id, name, source, last_level, total_levels, first_seen_at, last_seen_at)
SELECT e.player_ea_item_id, e.slot_id, e.name, 'scan', e.current_level, e.total_levels,
       COALESCE(s.value, NOW()), COALESCE(s.value, NOW())
  FROM ea_evolutions e
  LEFT JOIN app_state s ON s.name = 'evolutions_scanned_at'
 WHERE e.is_active = 1 AND e.player_ea_item_id IS NOT NULL;
