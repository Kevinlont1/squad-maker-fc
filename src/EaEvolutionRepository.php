<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

/**
 * Evolutions zoals EA ze aanbiedt (uit de club-scan): beschikbaar, live, eisen,
 * beloningen per level, en welke kaarten uit je club eraan voldoen.
 * Los van EvolutionRepository, waarin je zelf evo's plant.
 */
final class EaEvolutionRepository
{
    /** @return array[] alle evo's, live eerst, met gedecodeerde JSON-velden */
    public static function all(): array
    {
        $rows = Database::connection()->query(
            'SELECT e.*, (d.slot_id IS NOT NULL) AS marked_done FROM ea_evolutions e
             LEFT JOIN ea_evolution_done d ON d.slot_id = e.slot_id ORDER BY e.sort_order'
        )->fetchAll();
        return array_map([self::class, 'decode'], $rows);
    }

    /** @return array<int, string[]> slot_id => lijst van EA-kaart-ID's */
    public static function eligibleBySlot(): array
    {
        $result = [];
        foreach (Database::connection()->query('SELECT slot_id, ea_item_id FROM ea_evolution_eligible') as $row) {
            $result[(int) $row['slot_id']][] = (string) $row['ea_item_id'];
        }
        return $result;
    }

    /** @return array[] evo's waar deze kaart nu in kan (niet de live evo's) */
    public static function availableForItem(string $eaItemId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT e.*, (d.slot_id IS NOT NULL) AS marked_done FROM ea_evolutions e
             JOIN ea_evolution_eligible el ON el.slot_id = e.slot_id
             LEFT JOIN ea_evolution_done d ON d.slot_id = e.slot_id
             WHERE el.ea_item_id = ? AND e.is_active = 0 AND d.slot_id IS NULL ORDER BY e.sort_order'
        );
        $stmt->execute([$eaItemId]);
        return array_map([self::class, 'decode'], $stmt->fetchAll());
    }

    public static function find(int $slotId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT e.*, (d.slot_id IS NOT NULL) AS marked_done FROM ea_evolutions e
             LEFT JOIN ea_evolution_done d ON d.slot_id = e.slot_id WHERE e.slot_id = ?'
        );
        $stmt->execute([$slotId]);
        $row = $stmt->fetch();
        return $row ? self::decode($row) : null;
    }

    /** Verwachte OVR na een evo: alle OVR-boosts tot de cap, nooit lager dan nu. */
    public static function expectedOvr(int $currentOvr, array $evo): int
    {
        $target = $currentOvr + (int) $evo['ovr_boost'];
        if ($evo['ovr_cap'] !== null) {
            $target = min($target, (int) $evo['ovr_cap']);
        }
        return max($currentOvr, $target);
    }

    /**
     * Spelers uit de app die aan een evo voldoen, grootste OVR-winst eerst
     * (bij gelijke winst de hoogste uitkomst).
     *
     * @param string[] $eligibleIds EA-kaart-ID's
     * @param array<string, array> $playersByEaId spelers uit PlayerRepository::all()
     * @return array<int, array{player: array, expected: int, gain: int}>
     */
    public static function candidates(array $evo, array $eligibleIds, array $playersByEaId): array
    {
        $list = [];
        foreach ($eligibleIds as $eaId) {
            if (!isset($playersByEaId[$eaId])) {
                continue;
            }
            $player = $playersByEaId[$eaId];
            $current = (int) ($player['base']['overall_rating'] ?? $player['overall_rating']);
            $expected = self::expectedOvr($current, $evo);
            $list[] = ['player' => $player, 'expected' => $expected, 'gain' => $expected - $current];
        }
        usort($list, static fn($a, $b) => [$b['gain'], $b['expected']] <=> [$a['gain'], $a['expected']]);
        return $list;
    }

    // ---- exacte previews (knop "Bekijk exact") ---------------------------

    /**
     * EA's preview geeft als startkaart de ruwe kaartgegevens; bij een kaart die al
     * in EA geëvolueerd is zijn dat de oude stats van vóór die evo (de levels zelf
     * bouwen wel voort op de geëvolueerde kaart). Daarom vervangen we de startkaart
     * door de kaart zoals hij nu in je club staat (uit de club-scan, zonder eigen
     * geplande evo's). WF/SM/PlayStyles kennen we alleen uit de preview; bij een
     * geëvolueerde kaart kunnen die verouderd zijn en tonen we ze niet.
     */
    public static function withCurrentCard(array $preview, array $player): array
    {
        if (empty($player['base']) || !isset($preview['base'])) {
            return $preview;
        }
        $current = $preview['base'];
        foreach (['overall_rating', 'pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat) {
            if (isset($player['base'][$stat])) {
                $current[$stat] = (int) $player['base'][$stat];
            }
        }
        if (!empty($player['base_positions'])) {
            $current['positions'] = array_values($player['base_positions']);
        }
        if (!empty($player['ea_evolved'])) {
            foreach (['weak_foot', 'skill_moves', 'playstyles', 'playstyles_plus'] as $field) {
                $current[$field] = null;
            }
        }
        $preview['base'] = $current;
        return $preview;
    }

    /** Slaat EA's preview op, na controle dat het de verwachte vorm heeft. */
    public static function savePreview(int $slotId, string $eaItemId, array $preview): void
    {
        if (!self::isValidPreview($preview)) {
            throw new InvalidArgumentException('Ongeldige preview.');
        }
        Database::connection()
            ->prepare('REPLACE INTO ea_evolution_previews (slot_id, ea_item_id, preview, fetched_at) VALUES (?, ?, ?, NOW())')
            ->execute([$slotId, $eaItemId, json_encode($preview)]);
    }

    /** @return array<string, array> EA-kaart-ID => preview (met 'fetched_at') */
    public static function previewsForSlot(int $slotId): array
    {
        $stmt = Database::connection()->prepare('SELECT ea_item_id, preview, fetched_at FROM ea_evolution_previews WHERE slot_id = ?');
        $stmt->execute([$slotId]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $preview = json_decode((string) $row['preview'], true);
            if (is_array($preview)) {
                $result[(string) $row['ea_item_id']] = $preview + ['fetched_at' => $row['fetched_at']];
            }
        }
        return $result;
    }

    /** @return array<int, array> slot_id => preview, alle opgevraagde previews van één kaart */
    public static function previewsForItem(string $eaItemId): array
    {
        $stmt = Database::connection()->prepare('SELECT slot_id, preview, fetched_at FROM ea_evolution_previews WHERE ea_item_id = ?');
        $stmt->execute([$eaItemId]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $preview = json_decode((string) $row['preview'], true);
            if (is_array($preview)) {
                $result[(int) $row['slot_id']] = $preview + ['fetched_at' => $row['fetched_at']];
            }
        }
        return $result;
    }

    /** @return array<int, array<string, true>> slot_id => [EA-kaart-ID => true], om snel te zien wat al opgevraagd is */
    public static function previewIndex(): array
    {
        $result = [];
        foreach (Database::connection()->query('SELECT slot_id, ea_item_id FROM ea_evolution_previews') as $row) {
            $result[(int) $row['slot_id']][(string) $row['ea_item_id']] = true;
        }
        return $result;
    }

    /**
     * Zet een preview om naar een geplande evo (voor EvolutionRepository::save):
     * boosts = eindkaart min startkaart, extra posities = nieuw in de eindkaart.
     *
     * @return array{data: array, positions: string[]}
     */
    public static function planFromPreview(array $evo, array $player, array $preview): array
    {
        $preview = self::withCurrentCard($preview, $player);
        $map = [
            'overall_rating' => 'overall_boost', 'pace' => 'pace_boost', 'shooting' => 'shooting_boost',
            'passing' => 'passing_boost', 'dribbling' => 'dribbling_boost', 'defending' => 'defending_boost',
            'physical' => 'physical_boost',
        ];
        $data = [
            'name' => mb_substr($evo['name'] . ' – ' . $player['name'], 0, 100),
            'notes' => mb_substr('Exact volgens EA (' . date('d-m-Y', strtotime($preview['fetched_at'] ?? 'now') ?: time()) . ')', 0, 255),
            'gk_boost' => 0,
        ];
        foreach ($map as $stat => $column) {
            $data[$column] = max(0, (int) $preview['final'][$stat] - (int) $preview['base'][$stat]);
        }
        if (!empty($player['gk_rating'])) {
            // Bij keepers is de OVR-winst ook de keeper-winst.
            $data['gk_boost'] = $data['overall_boost'];
        }
        $positions = array_values(array_diff($preview['final']['positions'], $preview['base']['positions']));

        return ['data' => $data, 'positions' => $positions];
    }

    private static function isValidPreview(array $preview): bool
    {
        foreach (['base', 'final'] as $key) {
            $card = $preview[$key] ?? null;
            if (!is_array($card) || !isset($card['positions']) || !is_array($card['positions'])) {
                return false;
            }
            foreach (['overall_rating', 'pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat) {
                if (!is_int($card[$stat] ?? null) || $card[$stat] < 1 || $card[$stat] > 99) {
                    return false;
                }
            }
        }
        return isset($preview['levels']) && is_array($preview['levels']) && $preview['levels'];
    }

    public static function lastScannedAt(): ?string
    {
        $value = Database::connection()->query("SELECT value FROM app_state WHERE name = 'evolutions_scanned_at'")->fetchColumn();
        return $value === false ? null : $value;
    }

    /**
     * Vervangt alle EA-evolutions door die uit de scan. Start zelf geen
     * transactie (ClubImport doet dat voor de hele import).
     *
     * @param array $evolutions het 'evolutions'-deel van de scan
     */
    public static function replaceAll(array $evolutions, string $scannedAt): void
    {
        $pdo = Database::connection();
        $pdo->exec('DELETE FROM ea_evolution_eligible');
        $pdo->exec('DELETE FROM ea_evolutions');
        $pdo->exec('DELETE FROM ea_evolution_previews'); // kaarten kunnen veranderd zijn: opnieuw opvragen

        $insert = $pdo->prepare(
            'INSERT INTO ea_evolutions (slot_id, name, description, category, status, is_active, player_ea_item_id, current_level,
                total_levels, timed, ends_at, enroll_ends_at, repeatable, remaining_repetitions, exclusivity, ovr_boost, ovr_cap,
                requirements, levels, playstyles, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $eligible = $pdo->prepare('INSERT IGNORE INTO ea_evolution_eligible (slot_id, ea_item_id) VALUES (?, ?)');

        foreach (array_values($evolutions['items'] ?? []) as $index => $evo) {
            $insert->execute([
                (int) $evo['ea_slot_id'],
                mb_substr((string) $evo['name'], 0, 150),
                $evo['description'] ?? null,
                $evo['category'] ?? null,
                $evo['status'] ?? null,
                !empty($evo['is_active']) ? 1 : 0,
                self::digitsOrNull($evo['player_ea_item_id'] ?? null),
                $evo['current_level'] ?? null,
                (int) ($evo['total_levels'] ?? 0),
                !empty($evo['timed']) ? 1 : 0,
                self::toDateTime($evo['ends_at'] ?? null),
                self::toDateTime($evo['enroll_ends_at'] ?? null),
                !empty($evo['repeatable']) ? 1 : 0,
                $evo['remaining_repetitions'] ?? null,
                in_array($evo['exclusivity'] ?? '', ['gk', 'outfield', 'none'], true) ? $evo['exclusivity'] : 'none',
                max(0, min(99, (int) ($evo['ovr_boost'] ?? 0))),
                isset($evo['ovr_cap']) ? (int) $evo['ovr_cap'] : null,
                json_encode(array_values($evo['requirements'] ?? []), JSON_UNESCAPED_UNICODE),
                json_encode(array_values($evo['levels'] ?? []), JSON_UNESCAPED_UNICODE),
                json_encode(array_values($evo['playstyles'] ?? []), JSON_UNESCAPED_UNICODE),
                $index,
            ]);
            foreach ($evo['eligible'] ?? [] as $eaItemId) {
                if (self::digitsOrNull($eaItemId) !== null) {
                    $eligible->execute([(int) $evo['ea_slot_id'], (string) $eaItemId]);
                }
            }
        }

        $pdo->prepare("REPLACE INTO app_state (name, value) VALUES ('evolutions_scanned_at', ?)")->execute([$scannedAt]);
    }

    private static function decode(array $row): array
    {
        foreach (['requirements', 'levels', 'playstyles'] as $field) {
            $row[$field] = json_decode((string) $row[$field], true) ?: [];
        }
        // Al gedaan: zelf afgevinkt, of volgens EA geen herhalingen meer over.
        $row['done'] = !empty($row['marked_done'])
            || (empty($row['repeatable']) && $row['remaining_repetitions'] !== null && (int) $row['remaining_repetitions'] === 0 && empty($row['is_active']));
        return $row;
    }

    // ---- zelf afgevinkt: "al gedaan" --------------------------------------

    public static function markDone(int $slotId, string $name, bool $done): void
    {
        $pdo = Database::connection();
        if ($done) {
            $pdo->prepare('REPLACE INTO ea_evolution_done (slot_id, name, marked_at) VALUES (?, ?, NOW())')
                ->execute([$slotId, mb_substr($name, 0, 150)]);
        } else {
            $pdo->prepare('DELETE FROM ea_evolution_done WHERE slot_id = ?')->execute([$slotId]);
        }
    }

    private static function toDateTime(?string $iso): ?string
    {
        if (!$iso) {
            return null;
        }
        $time = strtotime($iso);
        return $time ? date('Y-m-d H:i:s', $time) : null;
    }

    private static function digitsOrNull(mixed $value): ?string
    {
        return $value !== null && ctype_digit((string) $value) ? (string) $value : null;
    }
}
