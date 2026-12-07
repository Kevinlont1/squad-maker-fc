<?php
declare(strict_types=1);

require_once __DIR__ . '/CardStyle.php';

/**
 * Chemistry en teamrating van een basiself, volgens de regels van EA FC Ultimate Team:
 *
 * - Elke speler heeft 0-3 chemistry; het team maximaal 33.
 * - Alleen spelers op een van hun eigen posities krijgen chemistry en tellen mee voor
 *   de anderen. Een speler buiten zijn positie heeft 0.
 * - Punten per gedeelde club (2/4/7 spelers = 1/2/3), competitie (3/5/8) en land (2/5/8),
 *   opgeteld en afgekapt op 3.
 * - Icons en Heroes hebben altijd 3 chemistry (als ze op positie staan). Een Icon telt
 *   dubbel voor zijn land en telt mee voor elke competitie in het team. Een Hero telt
 *   gewoon één keer voor zijn competitie en land (zo rekent EA het in je gescande squads).
 * - De manager telt één keer mee voor zijn land en zijn competitie.
 * - Speciale kaarten met extra links (bv. captains) telt de app niet mee.
 */
final class Chemistry
{
    private const CLUB = [7 => 3, 4 => 2, 2 => 1];
    private const LEAGUE = [8 => 3, 5 => 2, 3 => 1];
    private const NATION = [8 => 3, 5 => 2, 2 => 1];

    /**
     * @param array $lineup lijst van ['position' => code, 'player' => ?array]
     * @param string $positionsKey welke positielijst van de speler telt ('positions' incl. geplande evo's,
     *                             'base_positions' voor de kaart zoals hij nu is)
     * @param ?array $manager ['nation' => .., 'league' => ..] van de manager, of null
     * @return array{total: int, per_slot: array<int, ?int>}
     */
    public static function forLineup(array $lineup, string $positionsKey = 'positions', ?array $manager = null): array
    {
        $entries = [];
        foreach (array_values($lineup) as $index => $slot) {
            $player = $slot['player'] ?? null;
            if (!$player) {
                $entries[$index] = null;
                continue;
            }
            $positions = $player[$positionsKey] ?? $player['positions'] ?? [];
            $entries[$index] = self::meta($player) + ['on' => in_array($slot['position'], $positions, true)];
        }
        return self::compute($entries, $manager);
    }

    /**
     * Wat er van een speler meetelt voor chemistry: genormaliseerde club, competitie, land
     * en soort kaart ('icon', 'hero' of null). Los op te vragen zodat de optimizer het
     * maar één keer per speler hoeft te bepalen.
     *
     * @return array{club: string, league: string, nation: string, kind: ?string}
     */
    public static function meta(array $player): array
    {
        $key = CardStyle::for($player)['key'];
        return [
            'club' => self::norm($player['club'] ?? null),
            'league' => self::norm($player['league'] ?? null),
            'nation' => self::norm($player['nation'] ?? null),
            'kind' => in_array($key, ['icon', 'hero'], true) ? $key : null,
        ];
    }

    /**
     * De eigenlijke berekening.
     *
     * @param array<int, ?array> $entries per slot: null (leeg) of meta() + ['on' => staat op eigen positie]
     * @return array{total: int, per_slot: array<int, ?int>}
     */
    public static function compute(array $entries, ?array $manager = null): array
    {
        $counts = self::counts($entries, $manager);

        $perSlot = [];
        $total = 0;
        foreach ($entries as $index => $entry) {
            if ($entry === null) {
                $perSlot[$index] = null;
                continue;
            }
            $chem = $entry['on'] ? self::playerChem($entry, $counts) : 0;
            $perSlot[$index] = $chem;
            $total += $chem;
        }

        return ['total' => $total, 'per_slot' => $perSlot];
    }

    /**
     * Aantallen per club/competitie/land van de spelers die op positie staan.
     *
     * @return array{club: array<string, int>, league: array<string, int>, nation: array<string, int>}
     */
    public static function counts(array $entries, ?array $manager = null): array
    {
        $counts = ['club' => [], 'league' => [], 'nation' => []];
        $icons = 0;
        foreach ($entries as $entry) {
            if ($entry === null || !$entry['on']) {
                continue;
            }
            if ($entry['kind'] === null && $entry['club'] !== '') {
                $counts['club'][$entry['club']] = ($counts['club'][$entry['club']] ?? 0) + 1;
            }
            if ($entry['kind'] === 'icon') {
                $icons++;
            } elseif ($entry['league'] !== '') {
                $counts['league'][$entry['league']] = ($counts['league'][$entry['league']] ?? 0) + 1;
            }
            if ($entry['nation'] !== '') {
                $counts['nation'][$entry['nation']] = ($counts['nation'][$entry['nation']] ?? 0) + ($entry['kind'] === 'icon' ? 2 : 1);
            }
        }
        // Icons tellen mee voor elke competitie.
        foreach ($counts['league'] as $league => $count) {
            $counts['league'][$league] = $count + $icons;
        }
        // De manager telt één keer mee voor zijn land en competitie.
        if ($manager) {
            foreach (['nation', 'league'] as $type) {
                $key = self::norm($manager[$type] ?? null);
                if ($key !== '') {
                    $counts[$type][$key] = ($counts[$type][$key] ?? 0) + 1;
                }
            }
        }
        return $counts;
    }

    /**
     * Chemistry (0-3) van één speler op positie, gegeven de aantallen.
     * Met $extra telt de speler zelf er nog bij (voor een speler die nog niet in de opstelling staat).
     */
    public static function playerChem(array $meta, array $counts, int $extra = 0): int
    {
        if ($meta['kind'] !== null) {
            return 3;
        }
        $count = static fn(string $type, string $key) => $key === '' ? 0 : ($counts[$type][$key] ?? 0) + $extra;
        return min(3,
            self::points(self::CLUB, $count('club', $meta['club']))
            + self::points(self::LEAGUE, $count('league', $meta['league']))
            + self::points(self::NATION, $count('nation', $meta['nation'])));
    }

    /**
     * Teamrating zoals EA die berekent: het gemiddelde van basis + wissels, plus een
     * correctie voor spelers die boven dat gemiddelde zitten. Klopt met de ratings van je
     * gescande EA-squads (11 basisspelers + 7 wissels).
     *
     * @param int[] $ratings OVR van de basisspelers en wissels
     */
    public static function teamRating(array $ratings): int
    {
        $ratings = array_values(array_map('intval', $ratings));
        if (!$ratings) {
            return 0;
        }
        $sum = array_sum($ratings);
        $average = $sum / count($ratings);
        $correction = 0.0;
        foreach ($ratings as $rating) {
            $correction += max(0.0, $rating - $average);
        }
        return (int) floor(round($sum + $correction, 6) / count($ratings));
    }

    private static function points(array $thresholds, int $count): int
    {
        foreach ($thresholds as $needed => $points) {
            if ($count >= $needed) {
                return $points;
            }
        }
        return 0;
    }

    private static function norm(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
    }
}
