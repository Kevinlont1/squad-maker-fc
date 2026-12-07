<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/EvolutionRepository.php';

/**
 * CRUD voor spelers + hun posities en evolutions. Geeft spelers altijd terug
 * met een 'positions' key (lijst van position codes) erbij en met de stats
 * inclusief evo's, klaar voor de Optimizer. De kaart zonder evo's staat onder
 * 'base' / 'base_positions' (zie EvolutionRepository::applyTo()).
 */
final class PlayerRepository
{
    public static function all(): array
    {
        $pdo = Database::connection();
        $players = $pdo->query('SELECT * FROM players ORDER BY overall_rating DESC, name ASC')->fetchAll();

        if (!$players) {
            return [];
        }

        $ids = array_column($players, 'id');
        $positionsByPlayer = self::positionsByPlayer($ids);
        $evolutionsByPlayer = EvolutionRepository::forPlayers($ids);

        foreach ($players as &$player) {
            $player['positions'] = $positionsByPlayer[$player['id']]['codes'] ?? [];
            $player['primary_position'] = $positionsByPlayer[$player['id']]['primary'] ?? null;
            $player = EvolutionRepository::applyTo($player, $evolutionsByPlayer[$player['id']] ?? []);
        }
        unset($player);

        // Sorteren op OVR inclusief evo's.
        usort($players, static fn($a, $b) => [$b['overall_rating'], $a['name']] <=> [$a['overall_rating'], $b['name']]);

        return $players;
    }

    public static function find(int $id): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM players WHERE id = ?');
        $stmt->execute([$id]);
        $player = $stmt->fetch();
        if (!$player) {
            return null;
        }

        $positions = self::positionsByPlayer([$id]);
        $player['positions'] = $positions[$id]['codes'] ?? [];
        $player['primary_position'] = $positions[$id]['primary'] ?? null;

        return EvolutionRepository::applyTo($player, EvolutionRepository::forPlayers([$id])[$id] ?? []);
    }

    /**
     * @param string[] $positions position codes
     * @param string|null $primaryPosition moet in $positions zitten (of null)
     * @param int[] $evolutionIds evo's die op deze speler staan
     */
    public static function create(array $data, array $positions, ?string $primaryPosition, array $evolutionIds = []): int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO players (name, overall_rating, pace, shooting, passing, dribbling, defending, physical, gk_rating, always_starter, club, league, nation, notes)
                 VALUES (:name, :overall_rating, :pace, :shooting, :passing, :dribbling, :defending, :physical, :gk_rating, :always_starter, :club, :league, :nation, :notes)'
            );
            $stmt->execute(self::bindValues($data));
            $playerId = (int) $pdo->lastInsertId();

            self::savePositions($playerId, $positions, $primaryPosition);
            EvolutionRepository::setForPlayer($playerId, $evolutionIds);

            $pdo->commit();
            return $playerId;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function update(int $id, array $data, array $positions, ?string $primaryPosition, array $evolutionIds = []): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'UPDATE players SET name = :name, overall_rating = :overall_rating, pace = :pace, shooting = :shooting,
                 passing = :passing, dribbling = :dribbling, defending = :defending, physical = :physical,
                 gk_rating = :gk_rating, always_starter = :always_starter, club = :club, league = :league, nation = :nation, notes = :notes
                 WHERE id = :id'
            );
            $values = self::bindValues($data);
            $values['id'] = $id;
            $stmt->execute($values);

            $pdo->prepare('DELETE FROM player_positions WHERE player_id = ?')->execute([$id]);
            self::savePositions($id, $positions, $primaryPosition);
            EvolutionRepository::setForPlayer($id, $evolutionIds);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function delete(int $id): void
    {
        $pdo = Database::connection();
        $pdo->prepare('DELETE FROM players WHERE id = ?')->execute([$id]);
    }

    /**
     * Slaat een gescande EA-kaart op (nieuw als $id null is). Werkt alleen de
     * kaartgegevens bij: "altijd in de basis", notities en geplande evolutions
     * blijven zoals je ze zelf hebt ingesteld. Start zelf geen transactie, dat
     * doet ClubImport voor de hele import in één keer.
     *
     * @param array $card speler uit storage/club-scan.json
     */
    public static function saveFromScan(?int $id, array $card, string $scannedAt): int
    {
        $pdo = Database::connection();
        $values = [
            'ea_item_id' => $card['ea_item_id'],
            'ea_definition_id' => $card['ea_definition_id'] ?? null,
            'name' => $card['name'],
            'overall_rating' => $card['overall_rating'],
            'pace' => $card['pace'],
            'shooting' => $card['shooting'],
            'passing' => $card['passing'],
            'dribbling' => $card['dribbling'],
            'defending' => $card['defending'],
            'physical' => $card['physical'],
            'gk_rating' => $card['gk_rating'] ?? null,
            'club' => $card['club'] ?? null,
            'league' => $card['league'] ?? null,
            'nation' => $card['nation'] ?? null,
            'is_loan' => !empty($card['is_loan']) ? 1 : 0,
            'ea_evolved' => !empty($card['ea_evolved']) ? 1 : 0,
            'ea_base_rating' => $card['ea_base_rating'] ?? null,
            'ea_base_stats' => self::encodeBaseStats($card),
            'card_rarity' => self::cardRarity($card),
            'card_type' => self::cardType($card),
            'last_scanned_at' => $scannedAt,
        ];
        $columns = array_keys($values);

        if ($id === null) {
            $pdo->prepare('INSERT INTO players (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')
                ->execute($values);
            $id = (int) $pdo->lastInsertId();
        } else {
            $set = implode(', ', array_map(static fn($c) => "$c = :$c", $columns));
            $values['id'] = $id;
            $pdo->prepare("UPDATE players SET $set WHERE id = :id")->execute($values);
            $pdo->prepare('DELETE FROM player_positions WHERE player_id = ?')->execute([$id]);
        }

        self::savePositions($id, $card['positions'], $card['primary_position']);

        return $id;
    }

    /**
     * Werkt voor een ongewijzigde kaart alleen de achtergrondgegevens bij
     * (scantijd, EA-evo-info), zonder posities e.d. opnieuw te schrijven.
     */
    public static function refreshScanMeta(int $id, array $card, string $scannedAt): void
    {
        static $stmt = null;
        $stmt ??= Database::connection()->prepare(
            'UPDATE players SET last_scanned_at = ?, ea_definition_id = ?, ea_evolved = ?, ea_base_rating = ?, ea_base_stats = ?,
                card_rarity = ?, card_type = ? WHERE id = ?'
        );
        $stmt->execute([
            $scannedAt,
            $card['ea_definition_id'] ?? null,
            !empty($card['ea_evolved']) ? 1 : 0,
            $card['ea_base_rating'] ?? null,
            self::encodeBaseStats($card),
            self::cardRarity($card),
            self::cardType($card),
            $id,
        ]);
    }

    private static function cardRarity(array $card): ?int
    {
        $flag = $card['card_rarity'] ?? null;
        return is_int($flag) && $flag >= 0 && $flag < 10000 ? $flag : null;
    }

    private static function cardType(array $card): ?string
    {
        $type = trim((string) ($card['card_type'] ?? ''));
        return $type !== '' ? mb_substr($type, 0, 60) : null;
    }

    private static function encodeBaseStats(array $card): ?string
    {
        $stats = $card['ea_base_stats'] ?? null;
        if (!is_array($stats)) {
            return null;
        }
        $clean = [];
        foreach (['pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat) {
            if (!isset($stats[$stat]) || !is_int($stats[$stat])) {
                return null;
            }
            $clean[$stat] = $stats[$stat];
        }
        return json_encode($clean);
    }

    /** @param int[] $ids */
    public static function deleteMany(array $ids): void
    {
        if (!$ids) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        Database::connection()
            ->prepare("DELETE FROM players WHERE id IN ($placeholders)")
            ->execute(array_map('intval', $ids));
    }

    private static function bindValues(array $data): array
    {
        return [
            'name' => $data['name'],
            'overall_rating' => $data['overall_rating'],
            'pace' => $data['pace'],
            'shooting' => $data['shooting'],
            'passing' => $data['passing'],
            'dribbling' => $data['dribbling'],
            'defending' => $data['defending'],
            'physical' => $data['physical'],
            'gk_rating' => $data['gk_rating'] !== '' ? $data['gk_rating'] : null,
            'always_starter' => !empty($data['always_starter']) ? 1 : 0,
            'club' => $data['club'] !== '' ? $data['club'] : null,
            'league' => $data['league'] !== '' ? $data['league'] : null,
            'nation' => $data['nation'] !== '' ? $data['nation'] : null,
            'notes' => $data['notes'] !== '' ? $data['notes'] : null,
        ];
    }

    private static function savePositions(int $playerId, array $positions, ?string $primaryPosition): void
    {
        if (!$positions) {
            return;
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO player_positions (player_id, position_code, is_primary) VALUES (?, ?, ?)'
        );
        foreach (array_unique($positions) as $code) {
            $stmt->execute([$playerId, $code, $code === $primaryPosition ? 1 : 0]);
        }
    }

    /**
     * @param int[] $playerIds
     * @return array<int, array{codes: string[], primary: ?string}>
     */
    private static function positionsByPlayer(array $playerIds): array
    {
        if (!$playerIds) {
            return [];
        }

        $pdo = Database::connection();
        $placeholders = implode(',', array_fill(0, count($playerIds), '?'));
        $stmt = $pdo->prepare("SELECT player_id, position_code, is_primary FROM player_positions WHERE player_id IN ($placeholders)");
        $stmt->execute($playerIds);

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $pid = (int) $row['player_id'];
            $result[$pid]['codes'][] = $row['position_code'];
            if ((int) $row['is_primary'] === 1) {
                $result[$pid]['primary'] = $row['position_code'];
            }
        }

        return $result;
    }
}
