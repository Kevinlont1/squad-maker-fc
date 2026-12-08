<?php
declare(strict_types=1);

require_once __DIR__ . '/EvoRequirements.php';
require_once __DIR__ . '/EaEvolutionRepository.php';

/**
 * Evo-chain: meerdere evolutions na elkaar op één kaart.
 *
 * De eerste stap kan exact zijn (EA's preview). EA kan alleen rekenen met kaarten die echt
 * bestaan, dus voor de stappen daarna schat de app het resultaat met de beloningen van de evo:
 *  - OVR-boosts per level, tot de max van die boost;
 *  - sub-stat-boosts (bv. "+4 Sprint Speed (max 86)") omgerekend naar de hoofdstats met EA's
 *    wegingen. De sub-stats zelf kennen we niet; we nemen de hoofdstat als benadering
 *    (dus "tot de max" is een schatting);
 *  - nieuwe posities, PlayStyles, Weak Foot en Skill Moves.
 */
final class EvoChain
{
    /** Sub-stat => [hoofdstat, gewicht] (EA's formules voor de zes kaartstats). */
    private const SUBSTATS = [
        'Acceleration' => ['pace', 0.45], 'Sprint Speed' => ['pace', 0.55],
        'Finishing' => ['shooting', 0.45], 'Long Shots' => ['shooting', 0.20], 'Shot Power' => ['shooting', 0.20],
        'Att. Position' => ['shooting', 0.05], 'Penalties' => ['shooting', 0.05], 'Volleys' => ['shooting', 0.05],
        'Short Pass' => ['passing', 0.35], 'Vision' => ['passing', 0.20], 'Crossing' => ['passing', 0.20],
        'Long Pass' => ['passing', 0.15], 'FK Acc.' => ['passing', 0.05], 'Curve' => ['passing', 0.05],
        'Dribbling' => ['dribbling', 0.50], 'Ball Control' => ['dribbling', 0.30], 'Agility' => ['dribbling', 0.10],
        'Balance' => ['dribbling', 0.05], 'Reactions' => ['dribbling', 0.05],
        'Def. Aware' => ['defending', 0.30], 'Stand Tackle' => ['defending', 0.30], 'Interceptions' => ['defending', 0.20],
        'Slide Tackle' => ['defending', 0.10], 'Heading Acc.' => ['defending', 0.10],
        'Strength' => ['physical', 0.50], 'Stamina' => ['physical', 0.25], 'Aggression' => ['physical', 0.20],
        'Jumping' => ['physical', 0.05],
    ];
    /** Bij keepers zijn de zes kaartstats DIV/HAN/KIC/REF/SPD/POS (in de velden pace..physical). */
    private const GK_SUBSTATS = [
        'GK Diving' => ['pace', 1.0], 'GK Handling' => ['shooting', 1.0], 'GK Kicking' => ['passing', 1.0],
        'GK Reflexes' => ['dribbling', 1.0], 'Acceleration' => ['defending', 0.45], 'Sprint Speed' => ['defending', 0.55],
        'Positioning' => ['physical', 1.0],
    ];
    private const STATS = ['overall_rating', 'pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'];

    /**
     * De kaart zoals hij nu in je club staat, in preview-formaat. WF/SM/PlayStyles komen uit een
     * eerder opgevraagde EA-preview van deze kaart (als die er is).
     */
    public static function startCard(array $player, array $previewsForItem = []): array
    {
        $card = ['positions' => array_values($player['base_positions'] ?? $player['positions'])];
        foreach (self::STATS as $stat) {
            $card[$stat] = (int) ($player['base'][$stat] ?? $player[$stat]);
        }
        $card += ['weak_foot' => null, 'skill_moves' => null, 'playstyles' => null, 'playstyles_plus' => null];
        if (empty($player['ea_evolved'])) {
            foreach ($previewsForItem as $preview) {
                foreach (['weak_foot', 'skill_moves', 'playstyles', 'playstyles_plus'] as $field) {
                    if (($preview['base'][$field] ?? null) !== null) {
                        $card[$field] = (int) $preview['base'][$field];
                    }
                }
            }
        }
        $card['card_type'] = $player['card_type'] ?? null;
        $card['card_style'] = class_exists('CardStyle') ? CardStyle::for($player)['key'] : null;
        return $card;
    }

    /** Geschatte kaart na het volledig afronden van een evo. */
    public static function estimate(array $card, array $evo): array
    {
        $fractional = array_fill_keys(self::STATS, 0.0);
        $substats = in_array('GK', $card['positions'], true) ? self::GK_SUBSTATS : self::SUBSTATS;
        $proxy = [];   // geschatte waarde van elke sub-stat (start: de hoofdstat)

        foreach ($evo['levels'] as $level) {
            foreach ($level['rewards'] as $reward) {
                $reward = (string) $reward;
                if (preg_match('/^\+(\d+) OVR(?: \(max (\d+)\))?$/u', $reward, $m)) {
                    $card['overall_rating'] = self::boost((int) $card['overall_rating'], (int) $m[1], isset($m[2]) ? (int) $m[2] : null);
                } elseif (preg_match('/^\+(\d+) Weak Foot/u', $reward, $m)) {
                    $card['weak_foot'] = $card['weak_foot'] === null ? null : self::boost((int) $card['weak_foot'], (int) $m[1], self::starCap($reward));
                } elseif (preg_match('/^\+(\d+) Skill Moves/u', $reward, $m)) {
                    $card['skill_moves'] = $card['skill_moves'] === null ? null : self::boost((int) $card['skill_moves'], (int) $m[1], self::starCap($reward));
                } elseif (preg_match('/^\+(\d+) (.+?)(?: \(max (\d+)\))?$/u', $reward, $m) && isset($substats[$m[2]])) {
                    [$stat, $weight] = $substats[$m[2]];
                    $current = $proxy[$m[2]] ?? (float) $card[$stat];
                    $new = isset($m[3]) ? max($current, min($current + (int) $m[1], (float) $m[3])) : $current + (int) $m[1];
                    $proxy[$m[2]] = min(99.0, $new);
                    $fractional[$stat] += ($proxy[$m[2]] - $current) * $weight;
                } elseif (preg_match('/^Positie (\w+)$/u', $reward, $m)) {
                    if (!in_array($m[1], $card['positions'], true)) {
                        $card['positions'][] = $m[1];
                    }
                } elseif (str_starts_with($reward, 'PlayStyle+ ')) {
                    $card['playstyles_plus'] = $card['playstyles_plus'] === null ? null : $card['playstyles_plus'] + 1;
                } elseif (str_starts_with($reward, 'PlayStyle ')) {
                    $card['playstyles'] = $card['playstyles'] === null ? null : $card['playstyles'] + 1;
                }
            }
        }
        foreach (['pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat) {
            $card[$stat] = min(99, (int) round($card[$stat] + $fractional[$stat]));
        }
        $card['card_style'] = in_array($card['card_style'] ?? null, ['icon', 'hero'], true) ? $card['card_style'] : 'evo';
        return $card;
    }

    /**
     * Rekent een hele chain door.
     *
     * @param array[] $evos de evo's in volgorde
     * @param ?array $exactFirst EA-preview van de eerste evo voor deze kaart (dan is stap 1 exact)
     * @return array<int, array{evo: array, before: array, after: array, exact: bool, requirements: array}>
     */
    public static function run(array $start, array $evos, ?array $exactFirst = null): array
    {
        $steps = [];
        $card = $start;
        foreach (array_values($evos) as $index => $evo) {
            $requirements = EvoRequirements::check($evo['requirements'], $card);
            if ($index === 0 && $exactFirst !== null) {
                $after = $exactFirst['final'] + ['card_type' => $card['card_type'] ?? null, 'card_style' => 'evo'];
                if (in_array($card['card_style'] ?? null, ['icon', 'hero'], true)) {
                    $after['card_style'] = $card['card_style'];
                }
                $exact = true;
            } else {
                $after = self::estimate($card, $evo);
                $exact = false;
            }
            $steps[] = ['evo' => $evo, 'before' => $card, 'after' => $after, 'exact' => $exact, 'requirements' => $requirements];
            $card = $after;
        }
        return $steps;
    }

    /**
     * Evo's die deze kaart hierna nog kan doen: alle eisen gehaald (of niet te controleren),
     * niet al in de chain (tenzij herhaalbaar) en niet al live met een andere speler.
     * Grootste OVR-winst eerst.
     *
     * @param array[] $evos alle evo's (EaEvolutionRepository::all())
     * @param int[] $usedSlots slot-ID's die al in de chain zitten
     * @return array<int, array{evo: array, after: array, gain: int, sure: bool, unknown: string[]}>
     */
    public static function nextOptions(array $card, array $evos, array $usedSlots): array
    {
        $options = [];
        foreach ($evos as $evo) {
            if (!empty($evo['is_active']) || (in_array((int) $evo['slot_id'], $usedSlots, true) && empty($evo['repeatable']))) {
                continue;
            }
            $check = EvoRequirements::check($evo['requirements'], $card);
            if ($check['ok'] === false) {
                continue;
            }
            $after = self::estimate($card, $evo);
            $statGain = 0;
            foreach (['pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat) {
                $statGain += $after[$stat] - $card[$stat];
            }
            $extras = [];   // beloningen die geen stats zijn maar wel iets doen
            foreach ($evo['levels'] as $level) {
                foreach ($level['rewards'] as $reward) {
                    if (preg_match('/^(PlayStyle\+?|Rol\+\+?) /u', (string) $reward, $m) || preg_match('/(Weak Foot|Skill Moves)/u', (string) $reward, $m)) {
                        $extras[$m[1]] = true;
                    }
                }
            }
            $newPositions = array_values(array_diff($after['positions'], $card['positions']));
            $options[] = [
                'evo' => $evo,
                'extras' => array_keys($extras),
                'useful' => $after['overall_rating'] > $card['overall_rating'] || $statGain > 0 || $newPositions || $extras,
                'after' => $after,
                'gain' => $after['overall_rating'] - $card['overall_rating'],
                'stat_gain' => $statGain,
                'new_positions' => $newPositions,
                'sure' => $check['ok'] === true,
                'unknown' => array_column(array_filter($check['checks'], static fn($c) => $c['ok'] === null), 'text'),
            ];
        }
        usort($options, static fn($a, $b) => [$b['gain'], $b['stat_gain'], $b['sure']] <=> [$a['gain'], $a['stat_gain'], $a['sure']]);
        return $options;
    }

    private static function boost(int $current, int $amount, ?int $cap): int
    {
        if ($cap === null) {
            return $current + $amount;
        }
        return $current >= $cap ? $current : min($current + $amount, $cap);
    }

    private static function starCap(string $reward): ?int
    {
        return preg_match('/max (\d+)★/u', $reward, $m) ? (int) $m[1] : null;
    }
}
