<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

/**
 * Evolutions: CRUD voor de evo-catalogus, koppeling speler <-> evo, en het
 * toepassen van evo's op een speler (basisstats + boosts, extra posities).
 */
final class EvolutionRepository
{
    /** Spelerstat => kolom met de boost in de evolutions-tabel. */
    public const STAT_BOOSTS = [
        'overall_rating' => 'overall_boost',
        'pace' => 'pace_boost',
        'shooting' => 'shooting_boost',
        'passing' => 'passing_boost',
        'dribbling' => 'dribbling_boost',
        'defending' => 'defending_boost',
        'physical' => 'physical_boost',
        'gk_rating' => 'gk_boost',
    ];

    /** Korte labels voor de UI. */
    public const SHORT_LABELS = [
        'overall_rating' => 'OVR',
        'pace' => 'PAC',
        'shooting' => 'SHO',
        'passing' => 'PAS',
        'dribbling' => 'DRI',
        'defending' => 'DEF',
        'physical' => 'PHY',
        'gk_rating' => 'GK',
    ];

    public static function all(): array
    {
        $pdo = Database::connection();
        $evolutions = $pdo->query(
            'SELECT e.*, (SELECT COUNT(*) FROM player_evolutions pe WHERE pe.evolution_id = e.id) AS player_count
             FROM evolutions e ORDER BY e.name ASC'
        )->fetchAll();

        return self::attachPositions($evolutions);
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM evolutions WHERE id = ?');
        $stmt->execute([$id]);
        $evolution = $stmt->fetch();

        return $evolution ? self::attachPositions([$evolution])[0] : null;
    }

    /** @param string[] $positions */
    public static function save(?int $id, array $data, array $positions): int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $columns = array_merge(['name', 'notes'], array_values(self::STAT_BOOSTS));
            $values = ['name' => $data['name'], 'notes' => $data['notes'] !== '' ? $data['notes'] : null];
            foreach (self::STAT_BOOSTS as $column) {
                $values[$column] = (int) $data[$column];
            }

            if ($id) {
                $set = implode(', ', array_map(static fn($c) => "$c = :$c", $columns));
                $values['id'] = $id;
                $pdo->prepare("UPDATE evolutions SET $set WHERE id = :id")->execute($values);
                $pdo->prepare('DELETE FROM evolution_positions WHERE evolution_id = ?')->execute([$id]);
            } else {
                $placeholders = implode(', ', array_map(static fn($c) => ":$c", $columns));
                $pdo->prepare('INSERT INTO evolutions (' . implode(', ', $columns) . ") VALUES ($placeholders)")->execute($values);
                $id = (int) $pdo->lastInsertId();
            }

            $stmt = $pdo->prepare('INSERT INTO evolution_positions (evolution_id, position_code) VALUES (?, ?)');
            foreach (array_unique($positions) as $code) {
                $stmt->execute([$id, $code]);
            }

            $pdo->commit();
            return $id;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM evolutions WHERE id = ?')->execute([$id]);
    }

    /** Voegt één evo toe aan een speler; zijn andere evo's blijven staan. */
    public static function attachToPlayer(int $playerId, int $evolutionId): void
    {
        Database::connection()
            ->prepare('INSERT IGNORE INTO player_evolutions (player_id, evolution_id) VALUES (?, ?)')
            ->execute([$playerId, $evolutionId]);
    }

    /** @param int[] $evolutionIds vervangt de huidige evo's van de speler */
    public static function setForPlayer(int $playerId, array $evolutionIds): void
    {
        $pdo = Database::connection();
        $pdo->prepare('DELETE FROM player_evolutions WHERE player_id = ?')->execute([$playerId]);

        $stmt = $pdo->prepare('INSERT INTO player_evolutions (player_id, evolution_id) VALUES (?, ?)');
        foreach (array_unique(array_map('intval', $evolutionIds)) as $evolutionId) {
            if ($evolutionId > 0) {
                $stmt->execute([$playerId, $evolutionId]);
            }
        }
    }

    /**
     * @param int[] $playerIds
     * @return array<int, array[]> player_id => lijst van evo's (met 'positions')
     */
    public static function forPlayers(array $playerIds): array
    {
        if (!$playerIds) {
            return [];
        }

        $pdo = Database::connection();
        $placeholders = implode(',', array_fill(0, count($playerIds), '?'));
        $stmt = $pdo->prepare(
            "SELECT pe.player_id, e.* FROM player_evolutions pe
             JOIN evolutions e ON e.id = pe.evolution_id
             WHERE pe.player_id IN ($placeholders)
             ORDER BY e.name ASC"
        );
        $stmt->execute(array_values($playerIds));
        $rows = self::attachPositions($stmt->fetchAll());

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['player_id']][] = $row;
        }

        return $result;
    }

    /**
     * Past evo's toe op een speler. De stats in de teruggegeven array zijn de
     * stats inclusief evo's (max 99), zodat de rest van de app (optimizer, AI)
     * er gewoon mee rekent. De originele kaart blijft beschikbaar onder 'base'
     * en 'base_positions'.
     *
     * @param array[] $evolutions
     */
    public static function applyTo(array $player, array $evolutions): array
    {
        $player['base'] = [];
        foreach (array_keys(self::STAT_BOOSTS) as $stat) {
            $player['base'][$stat] = $player[$stat];
        }
        $player['base_positions'] = $player['positions'];
        $player['evolutions'] = $evolutions;
        $player['evo_positions'] = [];
        $player['boosts'] = [];

        foreach (self::STAT_BOOSTS as $stat => $column) {
            $boost = array_sum(array_map(static fn($e) => (int) $e[$column], $evolutions));
            if ($boost === 0 || $player[$stat] === null || $player[$stat] === '') {
                continue;
            }
            $player[$stat] = max(1, min(99, (int) $player[$stat] + $boost));
            $player['boosts'][$stat] = $player[$stat] - (int) $player['base'][$stat];
        }

        foreach ($evolutions as $evolution) {
            foreach ($evolution['positions'] as $code) {
                if (!in_array($code, $player['positions'], true)) {
                    $player['positions'][] = $code;
                    $player['evo_positions'][] = $code;
                }
            }
        }

        return $player;
    }

    /** Korte omschrijving, bv. "+2 OVR, +5 PAC, +LW". */
    public static function describe(array $evolution): string
    {
        $parts = [];
        foreach (self::STAT_BOOSTS as $stat => $column) {
            $boost = (int) $evolution[$column];
            if ($boost !== 0) {
                $parts[] = sprintf('%+d %s', $boost, self::SHORT_LABELS[$stat]);
            }
        }
        foreach ($evolution['positions'] as $code) {
            $parts[] = '+' . $code;
        }

        return $parts ? implode(', ', $parts) : 'geen boosts';
    }

    private static function attachPositions(array $evolutions): array
    {
        if (!$evolutions) {
            return [];
        }

        $ids = array_values(array_unique(array_map(static fn($e) => (int) $e['id'], $evolutions)));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT evolution_id, position_code FROM evolution_positions WHERE evolution_id IN ($placeholders)"
        );
        $stmt->execute($ids);

        $byEvolution = [];
        foreach ($stmt->fetchAll() as $row) {
            $byEvolution[(int) $row['evolution_id']][] = $row['position_code'];
        }

        foreach ($evolutions as &$evolution) {
            $evolution['positions'] = $byEvolution[(int) $evolution['id']] ?? [];
        }
        unset($evolution);

        return $evolutions;
    }
}
