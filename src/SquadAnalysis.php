<?php
declare(strict_types=1);

require_once __DIR__ . '/PositionCompatibility.php';
require_once __DIR__ . '/Optimizer.php';

/**
 * Vergelijkt een EA-squad met wat de optimizer in precies dezelfde formatie zou
 * kiezen. Gebruikt dezelfde positiescore als de rest van de app, zodat de
 * getallen vergelijkbaar zijn (chemistry telt hier niet mee).
 */
final class SquadAnalysis
{
    /**
     * Plek op het veld (x, y in %) per EA-positie-ID. Zelfde oriëntatie als
     * Formations::all(): keeper onderaan, links = links.
     */
    public const PITCH = [
        0 => [50, 92],   // GK
        1 => [50, 84],   // SW
        2 => [88, 58],   // RWB
        3 => [84, 74],   // RB
        4 => [64, 79],   // RCB
        5 => [50, 79],   // CB
        6 => [36, 79],   // LCB
        7 => [16, 74],   // LB
        8 => [12, 58],   // LWB
        9 => [64, 61],   // RDM
        10 => [50, 61],  // CDM
        11 => [36, 61],  // LDM
        12 => [86, 42],  // RM
        13 => [66, 47],  // RCM
        14 => [50, 47],  // CM
        15 => [34, 47],  // LCM
        16 => [14, 42],  // LM
        17 => [68, 32],  // RAM
        18 => [50, 32],  // CAM
        19 => [32, 32],  // LAM
        20 => [66, 20],  // RF
        21 => [50, 22],  // CF
        22 => [34, 20],  // LF
        23 => [82, 18],  // RW
        24 => [62, 13],  // RS
        25 => [50, 12],  // ST
        26 => [38, 13],  // LS
        27 => [18, 18],  // LW
    ];

    /**
     * @param array $squad squad uit EaDataRepository::squads()
     * @param array<string, array> $playersByEaId spelers uit PlayerRepository::all(), op EA-kaart-ID
     * @return array{starters: array[], total: float, missing: int, best: ?array, best_error: ?string, swaps: array[]}
     */
    /**
     * De basisspelers van een squad met hun plek op het veld en hun speler uit de
     * app (null als die kaart niet geïmporteerd is). Zonder optimizer, dus licht
     * genoeg voor bv. de home-pagina.
     *
     * @return array[] starter + ['player' => ?array, 'x' => float, 'y' => float]
     */
    public static function placements(array $squad, array $playersByEaId): array
    {
        $placements = [];
        foreach ($squad['starters'] as $index => $starter) {
            [$x, $y] = self::PITCH[$starter['ea_position_id'] ?? -1] ?? self::fallbackXY($index);
            $player = isset($starter['ea_item_id']) ? ($playersByEaId[(string) $starter['ea_item_id']] ?? null) : null;
            $placements[] = $starter + ['player' => $player, 'x' => $x, 'y' => $y];
        }
        return $placements;
    }

    public static function analyze(array $squad, array $playersByEaId): array
    {
        $starters = [];
        $total = 0.0;
        $missing = 0;
        $slots = [];

        foreach (self::placements($squad, $playersByEaId) as $starter) {
            $code = $starter['position'] ?? null;
            $player = $starter['player'];
            $score = ($player && $code) ? PositionCompatibility::scoreForSlot($player, $player['positions'], $code) : null;

            if (($starter['ea_item_id'] ?? null) && !$player) {
                $missing++;
            }
            $total += $score ?? 0.0;
            $starters[] = $starter + ['score' => $score];
            if ($code) {
                $slots[] = ['position' => $code, 'x' => $starter['x'], 'y' => $starter['y']];
            }
        }

        $best = null;
        $bestError = null;
        $swaps = [];
        $moves = [];
        $out = [];
        if (count($slots) === count($squad['starters']) && $slots) {
            try {
                $best = Optimizer::bestLineup(array_values($playersByEaId), $slots);

                $currentIds = array_filter(array_map(static fn($s) => (string) ($s['ea_item_id'] ?? ''), $starters));
                $bestIds = [];
                foreach ($best['assignments'] as $i => $assignment) {
                    $suggested = $assignment['player'];
                    if (!$suggested) {
                        continue;
                    }
                    $id = (string) ($suggested['ea_item_id'] ?? '');
                    $bestIds[] = $id;
                    $entry = [
                        'position' => $assignment['position'],
                        'suggested' => $suggested,
                        'suggested_score' => $assignment['score'],
                        'current' => $starters[$i]['player'],
                        'current_score' => $starters[$i]['score'],
                    ];
                    if (!in_array($id, $currentIds, true)) {
                        $swaps[] = $entry;   // nieuwe speler in de basis
                    } elseif ($id !== (string) ($starters[$i]['ea_item_id'] ?? '')) {
                        $moves[] = $entry;   // staat er al in, maar op een andere plek
                    }
                }
                foreach ($starters as $starter) {
                    if ($starter['player'] && !in_array((string) $starter['ea_item_id'], $bestIds, true)) {
                        $out[] = $starter;
                    }
                }
            } catch (InvalidArgumentException $e) {
                $bestError = $e->getMessage();
            }
        }

        return [
            'starters' => $starters, 'total' => $total, 'missing' => $missing,
            'best' => $best, 'best_error' => $bestError,
            'swaps' => $swaps, 'moves' => $moves, 'out' => $out,
        ];
    }

    /** Noodplek als EA geen positie-ID gaf: een rij onderaan het veld. */
    private static function fallbackXY(int $index): array
    {
        return [10 + ($index % 11) * 8, 96];
    }
}
