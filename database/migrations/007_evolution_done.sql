-- Evo's die je zelf als "al gedaan" hebt afgevinkt. Los van ea_evolutions, zodat het
-- vinkje blijft staan als die tabel bij een nieuwe scan vervangen wordt.
CREATE TABLE IF NOT EXISTS ea_evolution_done (
    slot_id INT UNSIGNED PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    marked_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
