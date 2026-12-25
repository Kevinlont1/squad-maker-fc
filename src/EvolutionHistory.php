<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

/**
 * Welke evolutions een kaart heeft gehad. EA geeft dat niet door: een kaart kent
 * alleen zijn eindresultaat en afgeronde evo's verdwijnen uit de hub. Daarom
 * onthoudt de app bij elke import wie in welke live evo zit; verdwijnt die, dan
 * staat de evo als afgerond. Eerdere evo's kun je zelf toevoegen.
 */
final class EvolutionHistory
{
    /** @return array<string, array[]> ea_item_id => evo's, oudste eerst */
    public static function byItem(): array
    {
        $result = [];
        $rows = Database::connection()->query('SELECT * FROM ea_evolution_history ORDER BY first_seen_at, id');
        foreach ($rows as $row) {
            $result[(string) $row['ea_item_id']][] = $row;
        }
        return $result;
    }

    /**
     * Wat er moet gebeuren met de geschiedenis na een scan (zonder database, te testen).
     *
     * @param array[] $open  scan-rijen zonder finished_at: id, ea_item_id, slot_id
     * @param array[] $live  live evo's uit de scan: slot_id, ea_item_id, name, current_level, total_levels
     * @return array{update: array<int, array>, insert: array[], finish: int[]}
     */
    public static function plan(array $open, array $live): array
    {
        $openByKey = [];
        foreach ($open as $row) {
            $openByKey[$row['ea_item_id'] . ':' . $row['slot_id']] = (int) $row['id'];
        }
        $update = [];
        $insert = [];
        foreach ($live as $evo) {
            $key = $evo['ea_item_id'] . ':' . $evo['slot_id'];
            if (isset($openByKey[$key])) {
                $update[$openByKey[$key]] = $evo;
                unset($openByKey[$key]);
            } else {
                $insert[$key] = $evo;
            }
        }
        return ['update' => $update, 'insert' => array_values($insert), 'finish' => array_values($openByKey)];
    }

    /**
     * Na een import: live evo's bijwerken, nieuwe toevoegen en verdwenen evo's als
     * afgerond zetten. Start zelf geen transactie (ClubImport doet dat).
     */
    public static function recordScan(array $evolutions, string $scannedAt): void
    {
        $live = [];
        foreach ($evolutions['items'] ?? [] as $evo) {
            $itemId = (string) ($evo['player_ea_item_id'] ?? '');
            if (!empty($evo['is_active']) && ctype_digit($itemId)) {
                $live[] = [
                    'slot_id' => (int) $evo['ea_slot_id'],
                    'ea_item_id' => $itemId,
                    'name' => mb_substr((string) $evo['name'], 0, 150),
                    'current_level' => isset($evo['current_level']) ? (int) $evo['current_level'] : null,
                    'total_levels' => (int) ($evo['total_levels'] ?? 0),
                ];
            }
        }

        $pdo = Database::connection();
        $open = $pdo->query("SELECT id, ea_item_id, slot_id FROM ea_evolution_history WHERE source = 'scan' AND finished_at IS NULL")
            ->fetchAll(PDO::FETCH_ASSOC);
        $plan = self::plan($open, $live);

        $update = $pdo->prepare('UPDATE ea_evolution_history SET name = ?, last_level = ?, total_levels = ?, last_seen_at = ? WHERE id = ?');
        foreach ($plan['update'] as $id => $evo) {
            $update->execute([$evo['name'], $evo['current_level'], $evo['total_levels'], $scannedAt, $id]);
        }
        $insert = $pdo->prepare(
            "INSERT INTO ea_evolution_history (ea_item_id, slot_id, name, source, last_level, total_levels, first_seen_at, last_seen_at)
             VALUES (?, ?, ?, 'scan', ?, ?, ?, ?)"
        );
        foreach ($plan['insert'] as $evo) {
            $insert->execute([$evo['ea_item_id'], $evo['slot_id'], $evo['name'], $evo['current_level'], $evo['total_levels'], $scannedAt, $scannedAt]);
        }
        $finish = $pdo->prepare('UPDATE ea_evolution_history SET finished_at = ? WHERE id = ?');
        foreach ($plan['finish'] as $id) {
            $finish->execute([$scannedAt, $id]);
        }
    }

    /** Zelf een eerdere evo bij een kaart zetten. */
    public static function addManual(string $eaItemId, string $name, ?int $slotId): void
    {
        Database::connection()->prepare(
            "INSERT INTO ea_evolution_history (ea_item_id, slot_id, name, source, first_seen_at, last_seen_at, finished_at)
             VALUES (?, ?, ?, 'manual', NOW(), NOW(), NOW())"
        )->execute([$eaItemId, $slotId, mb_substr($name, 0, 150)]);
    }

    public static function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM ea_evolution_history WHERE id = ?')->execute([$id]);
    }

    /** Namen om uit te kiezen bij handmatig toevoegen: alle bekende evo's. */
    public static function knownNames(): array
    {
        $names = Database::connection()->query(
            'SELECT name FROM ea_evolutions UNION SELECT name FROM ea_evolution_done UNION SELECT name FROM ea_evolution_history'
        )->fetchAll(PDO::FETCH_COLUMN);
        $names = array_values(array_unique(array_map('strval', $names)));
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);
        return $names;
    }
}
