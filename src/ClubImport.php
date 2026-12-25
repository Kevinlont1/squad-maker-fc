<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/PlayerRepository.php';
require_once __DIR__ . '/PositionCompatibility.php';
require_once __DIR__ . '/EaEvolutionRepository.php';
require_once __DIR__ . '/EvolutionHistory.php';
require_once __DIR__ . '/EaDataRepository.php';

/**
 * Importeert een club-scan (storage/club-scan.json, gemaakt door scanner/scan.js).
 *
 * Werkt in twee stappen: plan() berekent zonder iets op te slaan wat er nieuw,
 * gewijzigd en verdwenen is (zodat je dat eerst kunt bekijken), apply() voert
 * dat plan in één transactie uit. Kaarten worden herkend aan hun EA-kaart-ID.
 */
final class ClubImport
{
    public const SCAN_PATH = __DIR__ . '/../storage/club-scan.json';

    /** Velden die we vergelijken, met een kort label voor de UI. */
    public const COMPARED = [
        'name' => 'Naam',
        'overall_rating' => 'OVR',
        'pace' => 'PAC',
        'shooting' => 'SHO',
        'passing' => 'PAS',
        'dribbling' => 'DRI',
        'defending' => 'DEF',
        'physical' => 'PHY',
        'gk_rating' => 'GK',
        'primary_position' => 'Hoofdpositie',
        'positions' => 'Posities',
        'club' => 'Club',
        'league' => 'Competitie',
        'nation' => 'Land',
        'is_loan' => 'Leen',
    ];

    /**
     * Leest en controleert het scanbestand.
     *
     * @return array|null null als er nog geen scan is
     * @throws RuntimeException als het bestand niet te lezen of ongeldig is
     */
    public static function loadScan(string $path = self::SCAN_PATH): ?array
    {
        if (!is_file($path)) {
            return null;
        }

        try {
            $scan = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('Het scanbestand is beschadigd. Scan je club opnieuw.');
        }

        if (!in_array($scan['version'] ?? null, [1, 2, 3], true) || !isset($scan['players']) || !is_array($scan['players'])) {
            throw new RuntimeException('Het scanbestand heeft een onbekend formaat. Scan je club opnieuw.');
        }

        $scan['players'] = array_values(array_filter($scan['players'], [self::class, 'isValidCard']));
        // Onderdelen die ontbreken (oudere scan, of mislukt) zijn null: die laat de import dan ongemoeid.
        $scan['evolutions'] = isset($scan['evolutions']['items']) && is_array($scan['evolutions']['items'])
            ? $scan['evolutions']
            : null;
        $scan['squads'] = isset($scan['squads']) && is_array($scan['squads']) ? $scan['squads'] : null;
        // Spelers in SBC-opslag en niet toegewezen (sinds deze versie van de scanner; ouder: null).
        $scan['extras'] = isset($scan['extras']) && is_array($scan['extras']) ? $scan['extras'] : null;
        $scan['objectives'] = isset($scan['objectives']['groups']) && is_array($scan['objectives']['groups'])
            ? $scan['objectives']
            : null;
        $scan['fingerprint'] = sha1_file($path);

        return $scan;
    }

    /**
     * Korte samenvatting van een scan voor de melding na het scannen: alleen wat je
     * moet weten (aantallen, wat je kunt claimen, en wat er misging).
     */
    public static function summary(array $scan): string
    {
        $counts = $scan['counts'] ?? [];
        $parts = [count($scan['players']) . ' spelers'];
        if ($scan['evolutions'] !== null) {
            $parts[] = count($scan['evolutions']['items']) . ' evolutions';
        }
        if ($scan['squads'] !== null) {
            $parts[] = count($scan['squads']) . ' squads';
        }
        if (!empty($scan['extras'])) {
            $duplicates = count(array_filter($scan['extras'], static fn($p) => !empty($p['in_club'])));
            $parts[] = count($scan['extras']) . ' spelers in SBC-opslag/niet toegewezen'
                . ($duplicates ? ' (' . $duplicates . ' dubbel)' : '');
        }
        if ($scan['objectives'] !== null) {
            $parts[] = count($scan['objectives']['groups']) . ' objectives';
        }
        $last = array_pop($parts);
        $lines = ['Scan klaar: ' . ($parts ? implode(', ', $parts) . ' en ' : '') . $last . '.'];

        $claimable = (int) ($counts['objectives_claimable'] ?? 0);
        if ($claimable > 0) {
            $lines[] = $claimable === 1 ? '1 objective is klaar om te claimen.' : $claimable . ' objectives zijn klaar om te claimen.';
        }
        // Na de overgeslagen kaarten staan in 'problems' de onderdelen die niet gelezen konden worden.
        foreach (array_slice((array) ($scan['problems'] ?? []), (int) ($counts['skipped'] ?? 0)) as $warning) {
            $lines[] = 'Let op: ' . lcfirst((string) $warning);
        }
        if (($scan['complete'] ?? true) === false) {
            $lines[] = 'Let op: niet alles kon gelezen worden, scan eventueel nog eens.';
        }
        $lines[] = 'Controleer hieronder de wijzigingen en klik op importeren.';

        return implode("
", $lines);
    }

    /**
     * @param array[] $cards gescande spelers
     * @param array[] $existing spelers uit PlayerRepository::all()
     * @return array{new: array[], changed: array[], unchanged: array[], missing: array[], skipped_loans: int}
     */
    public static function plan(array $cards, array $existing, bool $includeLoans): array
    {
        $byEaId = [];
        foreach ($existing as $player) {
            if (!empty($player['ea_item_id'])) {
                $byEaId[(string) $player['ea_item_id']] = $player;
            }
        }

        $plan = ['new' => [], 'changed' => [], 'unchanged' => [], 'missing' => [], 'skipped_loans' => 0];
        $seen = [];

        foreach ($cards as $card) {
            $eaId = (string) $card['ea_item_id'];
            $seen[$eaId] = true;
            $current = $byEaId[$eaId] ?? null;

            if (!$includeLoans && !empty($card['is_loan']) && $current === null) {
                $plan['skipped_loans']++;
                continue;
            }

            if ($current === null) {
                $plan['new'][] = $card;
                continue;
            }

            $changes = self::diff($current, $card);
            if ($changes) {
                $plan['changed'][] = ['card' => $card, 'player' => $current, 'changes' => $changes];
            } else {
                $plan['unchanged'][] = ['card' => $card, 'player' => $current];
            }
        }

        foreach ($byEaId as $eaId => $player) {
            if (!isset($seen[$eaId])) {
                $plan['missing'][] = $player;
            }
        }

        return $plan;
    }

    /**
     * Voert een plan uit in één transactie.
     *
     * @param int[] $deleteIds spelers uit $plan['missing'] die weg mogen
     * @param array $scan de scan uit loadScan(); onderdelen die null zijn blijven ongemoeid
     * @return array{created: int, updated: int, deleted: int}
     */
    public static function apply(array $plan, array $deleteIds, string $scannedAt, array $scan = []): array
    {
        $scannedAt = date('Y-m-d H:i:s', strtotime($scannedAt) ?: time());
        $allowedDeletes = array_map(static fn($p) => (int) $p['id'], $plan['missing']);
        $deleteIds = array_values(array_intersect(array_map('intval', $deleteIds), $allowedDeletes));

        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            foreach ($plan['new'] as $card) {
                PlayerRepository::saveFromScan(null, $card, $scannedAt);
            }
            foreach ($plan['changed'] as $change) {
                PlayerRepository::saveFromScan((int) $change['player']['id'], $change['card'], $scannedAt);
            }
            foreach ($plan['unchanged'] as $same) {
                PlayerRepository::refreshScanMeta((int) $same['player']['id'], $same['card'], $scannedAt);
            }
            PlayerRepository::deleteMany($deleteIds);
            if (($scan['evolutions'] ?? null) !== null) {
                EaEvolutionRepository::replaceAll($scan['evolutions'], $scannedAt);
                EvolutionHistory::recordScan($scan['evolutions'], $scannedAt);
            }
            if (($scan['extras'] ?? null) !== null) {
                EaDataRepository::replaceExtraPlayers($scan['extras']);
                EaDataRepository::markScanned('extras', $scannedAt);
            }
            if (($scan['squads'] ?? null) !== null) {
                EaDataRepository::replaceSquads($scan['squads']);
                EaDataRepository::markScanned('squads', $scannedAt);
            }
            if (($scan['objectives'] ?? null) !== null) {
                EaDataRepository::replaceObjectives($scan['objectives']);
                EaDataRepository::markScanned('objectives', $scannedAt);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return ['created' => count($plan['new']), 'updated' => count($plan['changed']), 'deleted' => count($deleteIds)];
    }

    /**
     * Verschillen tussen de opgeslagen kaart (zonder app-evolutions) en de scan.
     *
     * @return array<string, array{0: mixed, 1: mixed}> veld => [oud, nieuw]
     */
    public static function diff(array $player, array $card): array
    {
        $base = $player['base'] ?? [];
        $current = [
            'name' => $player['name'],
            'primary_position' => $player['primary_position'],
            'positions' => $player['base_positions'] ?? $player['positions'],
            'club' => $player['club'],
            'league' => $player['league'],
            'nation' => $player['nation'],
            'is_loan' => (bool) ($player['is_loan'] ?? false),
        ];
        foreach (['overall_rating', 'pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical', 'gk_rating'] as $stat) {
            $current[$stat] = $base[$stat] ?? $player[$stat];
        }

        $changes = [];
        foreach (array_keys(self::COMPARED) as $field) {
            $old = self::normalize($field, $current[$field] ?? null);
            $new = self::normalize($field, $card[$field] ?? null);
            if ($old !== $new) {
                $changes[$field] = [$old, $new];
            }
        }

        return $changes;
    }

    /** Leesbare weergave van een waarde voor de UI. */
    public static function format(string $field, mixed $value): string
    {
        return match (true) {
            $value === null => '–',
            $field === 'positions' => implode('/', (array) $value),
            $field === 'is_loan' => $value ? 'ja' : 'nee',
            default => (string) $value,
        };
    }

    private static function normalize(string $field, mixed $value): mixed
    {
        return match (true) {
            $field === 'positions' => self::sortedPositions((array) $value),
            $field === 'is_loan' => (bool) $value,
            $value === null || $value === '' => null,
            is_numeric($value) && $field !== 'name' => (int) $value,
            default => trim((string) $value),
        };
    }

    private static function sortedPositions(array $codes): array
    {
        $order = array_flip(array_keys(PositionCompatibility::LABELS));
        $codes = array_values(array_unique($codes));
        usort($codes, static fn($a, $b) => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));
        return $codes;
    }

    private static function isValidCard(mixed $card): bool
    {
        if (!is_array($card) || empty($card['ea_item_id']) || !ctype_digit((string) $card['ea_item_id']) || trim((string) ($card['name'] ?? '')) === '') {
            return false;
        }
        foreach (['overall_rating', 'pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat) {
            if (!is_int($card[$stat] ?? null) || $card[$stat] < 1 || $card[$stat] > 99) {
                return false;
            }
        }
        $positions = $card['positions'] ?? null;
        if (!is_array($positions) || !$positions || array_diff($positions, array_keys(PositionCompatibility::LABELS))) {
            return false;
        }

        return in_array($card['primary_position'] ?? null, $positions, true);
    }
}
