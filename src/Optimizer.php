<?php
declare(strict_types=1);

require_once __DIR__ . '/PositionCompatibility.php';

/**
 * Berekent de best mogelijke spelersindeling voor een formatie (of voor alle
 * formaties tegelijk) met behulp van het Hongaarse algoritme (assignment problem):
 * elke positie-slot krijgt de speler toegewezen die, gegeven alle andere slots,
 * de hoogst mogelijke totaalscore van het team oplevert. Dat is dus niet zomaar
 * "beste speler per positie apart", maar de combinatie die in totaal het best is.
 */
final class Optimizer
{
    /** Kunstmatig hoge kost voor een speler op een positie die niet realistisch is. */
    private const DISALLOWED_COST = 10_000_000;

    /**
     * @param array[] $players elke speler als array met o.a. 'name', de 6 stats, 'gk_rating', 'overall_rating',
     *                         'positions' (lijst met codes), optioneel 'always_starter' (moet in de basis staan)
     * @param array[] $slots lijst van ['position' => code, 'x' => .., 'y' => ..]
     * @throws InvalidArgumentException als er te weinig spelers zijn, of te veel "altijd in de basis"-spelers
     */
    public static function bestLineup(array $players, array $slots): array
    {
        $n = count($slots);
        $players = array_values($players);

        if (count($players) < $n) {
            throw new InvalidArgumentException(sprintf('Niet genoeg spelers (%d) voor deze formatie (%d plekken nodig).', count($players), $n));
        }

        $locked = array_values(array_filter($players, static fn($p) => !empty($p['always_starter'])));
        $unlocked = array_values(array_filter($players, static fn($p) => empty($p['always_starter'])));

        if (count($locked) > $n) {
            throw new InvalidArgumentException(sprintf(
                'Je hebt %d spelers als "altijd in de basis" gemarkeerd, maar deze formatie heeft maar %d plekken.',
                count($locked),
                $n
            ));
        }

        // Fase 1: vergrendelde spelers krijgen altijd een plek - onderling nog steeds zo optimaal
        // mogelijk verdeeld (spelers als rijen, slots als kolommen, dus elke speler wordt gebruikt).
        $slotPlayer = array_fill(0, $n, null); // 0-based slot-index => speler-array
        $slotScore = array_fill(0, $n, null);

        if ($locked) {
            $lockedCost = [];
            for ($i = 1; $i <= count($locked); $i++) {
                $player = $locked[$i - 1];
                for ($j = 1; $j <= $n; $j++) {
                    $lockedCost[$i][$j] = self::costFor($player, $slots[$j - 1]['position']);
                }
            }
            $assignedRowForColumn = self::hungarian($lockedCost, count($locked), $n);

            for ($j = 1; $j <= $n; $j++) {
                if ($assignedRowForColumn[$j] !== 0) {
                    $player = $locked[$assignedRowForColumn[$j] - 1];
                    $slotPlayer[$j - 1] = $player;
                    $slotScore[$j - 1] = PositionCompatibility::scoreForSlot($player, $player['positions'], $slots[$j - 1]['position']);
                }
            }
        }

        // Fase 2: de resterende slots vullen met de rest van de spelerspool, ook weer zo optimaal mogelijk.
        $remainingSlotIndexes = array_values(array_filter(range(0, $n - 1), static fn($i) => $slotPlayer[$i] === null));
        $remainingCount = count($remainingSlotIndexes);

        if (count($unlocked) < $remainingCount) {
            throw new InvalidArgumentException(sprintf(
                'Niet genoeg overige spelers (%d) om de resterende %d plekken te vullen naast de vergrendelde spelers.',
                count($unlocked),
                $remainingCount
            ));
        }

        $usedUnlockedIndexes = [];
        if ($remainingCount > 0) {
            $cost = [];
            for ($i = 1; $i <= $remainingCount; $i++) {
                $slotPosition = $slots[$remainingSlotIndexes[$i - 1]]['position'];
                for ($j = 1; $j <= count($unlocked); $j++) {
                    $cost[$i][$j] = self::costFor($unlocked[$j - 1], $slotPosition);
                }
            }
            $assignedRowForColumn = self::hungarian($cost, $remainingCount, count($unlocked));

            for ($j = 1; $j <= count($unlocked); $j++) {
                if ($assignedRowForColumn[$j] !== 0) {
                    $slotIndex = $remainingSlotIndexes[$assignedRowForColumn[$j] - 1];
                    $player = $unlocked[$j - 1];
                    $slotPlayer[$slotIndex] = $player;
                    $slotScore[$slotIndex] = PositionCompatibility::scoreForSlot($player, $player['positions'], $slots[$slotIndex]['position']);
                    $usedUnlockedIndexes[$j - 1] = true;
                }
            }
        }

        $assignments = [];
        $totalScore = 0.0;
        $warnings = [];

        for ($i = 0; $i < $n; $i++) {
            $slot = $slots[$i];
            $player = $slotPlayer[$i];
            $score = $slotScore[$i];

            if ($player !== null && $score === null) {
                $warnings[] = sprintf(
                    '%s staat op %s, maar heeft daar eigenlijk geen realistische positie voor.',
                    $player['name'],
                    $slot['position']
                );
                $score = 0.0;
            }

            $totalScore += $score ?? 0.0;

            $assignments[] = [
                'slot_index' => $i,
                'position' => $slot['position'],
                'x' => $slot['x'],
                'y' => $slot['y'],
                'player' => $player,
                'score' => $score,
                'role' => $player !== null ? PositionCompatibility::suggestRole($player, $slot['position']) : null,
            ];
        }

        $bench = [];
        foreach ($unlocked as $index => $player) {
            if (!isset($usedUnlockedIndexes[$index])) {
                $bench[] = $player;
            }
        }

        return [
            'total_score' => $totalScore,
            'average_score' => $n > 0 ? $totalScore / $n : 0.0,
            'assignments' => $assignments,
            'bench' => $bench,
            'warnings' => $warnings,
        ];
    }

    /** Kost (voor het Hongaars algoritme) van een speler op een positie-slot; hoe hoger de score, hoe lager de kost. */
    private static function costFor(array $player, string $slotPosition): int
    {
        $score = PositionCompatibility::scoreForSlot($player, $player['positions'], $slotPosition);
        return $score === null ? self::DISALLOWED_COST : (int) round((100 - $score) * 100);
    }

    /**
     * Loopt alle formaties af en geeft de formatie met de hoogste totaalscore terug.
     *
     * @param array<string, array> $formations naam => slots (zie Formations::all())
     */
    public static function bestFormation(array $players, array $formations): array
    {
        $best = null;
        $skipped = [];

        foreach ($formations as $name => $slots) {
            try {
                $result = self::bestLineup($players, $slots);
            } catch (InvalidArgumentException $e) {
                $skipped[$name] = $e->getMessage();
                continue;
            }
            $result['formation'] = $name;

            if ($best === null || $result['total_score'] > $best['total_score']) {
                $best = $result;
            }
        }

        if ($best === null) {
            throw new InvalidArgumentException('Geen enkele formatie kon gevuld worden met de huidige spelers.');
        }

        $best['skipped_formations'] = $skipped;

        return $best;
    }

    /**
     * Hongaars algoritme (Kuhn-Munkres), O(n^3), voor een n x m kostenmatrix met n <= m
     * (n = aantal posities/slots, m = aantal spelers). 1-indexed, zoals de klassieke
     * implementatie. Geeft per kolom (speler) de toegewezen rij (slot) terug, 0 = niet toegewezen.
     *
     * @param array<int, array<int, int>> $cost 1-indexed [rij][kolom] => kost
     * @return array<int, int> 1-indexed [kolom] => toegewezen rij (0 = geen)
     */
    private static function hungarian(array $cost, int $n, int $m): array
    {
        $INF = PHP_INT_MAX >> 2;
        $u = array_fill(0, $n + 1, 0);
        $v = array_fill(0, $m + 1, 0);
        $p = array_fill(0, $m + 1, 0);
        $way = array_fill(0, $m + 1, 0);

        for ($i = 1; $i <= $n; $i++) {
            $p[0] = $i;
            $j0 = 0;
            $minv = array_fill(0, $m + 1, $INF);
            $used = array_fill(0, $m + 1, false);

            do {
                $used[$j0] = true;
                $i0 = $p[$j0];
                $delta = $INF;
                $j1 = -1;

                for ($j = 1; $j <= $m; $j++) {
                    if (!$used[$j]) {
                        $cur = $cost[$i0][$j] - $u[$i0] - $v[$j];
                        if ($cur < $minv[$j]) {
                            $minv[$j] = $cur;
                            $way[$j] = $j0;
                        }
                        if ($minv[$j] < $delta) {
                            $delta = $minv[$j];
                            $j1 = $j;
                        }
                    }
                }

                for ($j = 0; $j <= $m; $j++) {
                    if ($used[$j]) {
                        $u[$p[$j]] += $delta;
                        $v[$j] -= $delta;
                    } else {
                        $minv[$j] -= $delta;
                    }
                }

                $j0 = $j1;
            } while ($p[$j0] !== 0);

            do {
                $j1 = $way[$j0];
                $p[$j0] = $p[$j1];
                $j0 = $j1;
            } while ($j0 !== 0);
        }

        return $p;
    }
}
