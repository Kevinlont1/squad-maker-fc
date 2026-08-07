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
     * @param array[] $players elke speler als array met o.a. 'name', de 6 stats, 'gk_rating', 'overall_rating', 'positions' (lijst met codes)
     * @param array[] $slots lijst van ['position' => code, 'x' => .., 'y' => ..]
     * @throws InvalidArgumentException als er te weinig spelers zijn voor de formatie
     */
    public static function bestLineup(array $players, array $slots): array
    {
        $n = count($slots);
        $m = count($players);

        if ($m < $n) {
            throw new InvalidArgumentException("Niet genoeg spelers ($m) voor deze formatie ($n plekken nodig).");
        }

        $players = array_values($players);

        $cost = [];
        $rawScore = [];
        for ($i = 1; $i <= $n; $i++) {
            $slotPosition = $slots[$i - 1]['position'];
            for ($j = 1; $j <= $m; $j++) {
                $player = $players[$j - 1];
                $score = PositionCompatibility::scoreForSlot($player, $player['positions'], $slotPosition);
                if ($score === null) {
                    $cost[$i][$j] = self::DISALLOWED_COST;
                    $rawScore[$i][$j] = null;
                } else {
                    $cost[$i][$j] = (int) round((100 - $score) * 100);
                    $rawScore[$i][$j] = $score;
                }
            }
        }

        $assignedRowForColumn = self::hungarian($cost, $n, $m);

        $slotAssignment = array_fill(1, $n, 0);
        for ($j = 1; $j <= $m; $j++) {
            if ($assignedRowForColumn[$j] !== 0) {
                $slotAssignment[$assignedRowForColumn[$j]] = $j;
            }
        }

        $assignments = [];
        $usedPlayerIndexes = [];
        $totalScore = 0.0;
        $warnings = [];

        for ($i = 1; $i <= $n; $i++) {
            $slot = $slots[$i - 1];
            $j = $slotAssignment[$i];
            $player = $j !== 0 ? $players[$j - 1] : null;
            $score = $j !== 0 ? $rawScore[$i][$j] : null;

            if ($player !== null) {
                $usedPlayerIndexes[$j] = true;
                if ($score === null) {
                    $warnings[] = sprintf(
                        '%s staat op %s, maar heeft daar eigenlijk geen realistische positie voor.',
                        $player['name'],
                        $slot['position']
                    );
                    $score = 0.0;
                }
            }

            $totalScore += $score ?? 0.0;

            $assignments[] = [
                'slot_index' => $i - 1,
                'position' => $slot['position'],
                'x' => $slot['x'],
                'y' => $slot['y'],
                'player' => $player,
                'score' => $score,
            ];
        }

        $bench = [];
        foreach ($players as $index => $player) {
            $j = $index + 1;
            if (!isset($usedPlayerIndexes[$j])) {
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
