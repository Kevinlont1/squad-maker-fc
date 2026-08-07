<?php
declare(strict_types=1);

/**
 * Alles wat te maken heeft met posities: welke posities bestaan er, welke stats
 * tellen het zwaarst mee per positie, en hoe zwaar weegt het als een speler een
 * positie speelt die niet expliciet op zijn kaart staat.
 */
final class PositionCompatibility
{
    /** Volledige namen voor de UI. */
    public const LABELS = [
        'GK' => 'Doelman',
        'CB' => 'Centrale verdediger',
        'LB' => 'Linksback',
        'RB' => 'Rechtsback',
        'LWB' => 'Linkse wingback',
        'RWB' => 'Rechtse wingback',
        'CDM' => 'Verdedigende middenvelder',
        'CM' => 'Centrale middenvelder',
        'CAM' => 'Aanvallende middenvelder',
        'LM' => 'Linksmidden',
        'RM' => 'Rechtsmidden',
        'LW' => 'Linksbuiten',
        'RW' => 'Rechtsbuiten',
        'CF' => 'Valse spits',
        'ST' => 'Spits',
    ];

    /**
     * Gewicht (0-1, som per positie = 1) van elke hoofdstat voor het bepalen van de
     * score van een speler op die positie. Ruwe benadering, gebaseerd op wat er in
     * FC voor elke rol het zwaarst telt - pas gerust aan naar eigen inzicht.
     * Volgorde: pace, shooting, passing, dribbling, defending, physical.
     */
    public const WEIGHTS = [
        'CB' => ['pace' => 0.15, 'shooting' => 0.00, 'passing' => 0.10, 'dribbling' => 0.05, 'defending' => 0.45, 'physical' => 0.25],
        'LB' => ['pace' => 0.25, 'shooting' => 0.00, 'passing' => 0.20, 'dribbling' => 0.20, 'defending' => 0.30, 'physical' => 0.05],
        'RB' => ['pace' => 0.25, 'shooting' => 0.00, 'passing' => 0.20, 'dribbling' => 0.20, 'defending' => 0.30, 'physical' => 0.05],
        'LWB' => ['pace' => 0.30, 'shooting' => 0.00, 'passing' => 0.20, 'dribbling' => 0.20, 'defending' => 0.25, 'physical' => 0.05],
        'RWB' => ['pace' => 0.30, 'shooting' => 0.00, 'passing' => 0.20, 'dribbling' => 0.20, 'defending' => 0.25, 'physical' => 0.05],
        'CDM' => ['pace' => 0.05, 'shooting' => 0.00, 'passing' => 0.25, 'dribbling' => 0.10, 'defending' => 0.35, 'physical' => 0.25],
        'CM' => ['pace' => 0.10, 'shooting' => 0.00, 'passing' => 0.35, 'dribbling' => 0.25, 'defending' => 0.10, 'physical' => 0.20],
        'CAM' => ['pace' => 0.15, 'shooting' => 0.20, 'passing' => 0.30, 'dribbling' => 0.30, 'defending' => 0.00, 'physical' => 0.05],
        'LM' => ['pace' => 0.30, 'shooting' => 0.05, 'passing' => 0.25, 'dribbling' => 0.30, 'defending' => 0.00, 'physical' => 0.10],
        'RM' => ['pace' => 0.30, 'shooting' => 0.05, 'passing' => 0.25, 'dribbling' => 0.30, 'defending' => 0.00, 'physical' => 0.10],
        'LW' => ['pace' => 0.30, 'shooting' => 0.25, 'passing' => 0.10, 'dribbling' => 0.30, 'defending' => 0.00, 'physical' => 0.05],
        'RW' => ['pace' => 0.30, 'shooting' => 0.25, 'passing' => 0.10, 'dribbling' => 0.30, 'defending' => 0.00, 'physical' => 0.05],
        'CF' => ['pace' => 0.15, 'shooting' => 0.35, 'passing' => 0.15, 'dribbling' => 0.25, 'defending' => 0.00, 'physical' => 0.10],
        'ST' => ['pace' => 0.25, 'shooting' => 0.40, 'passing' => 0.05, 'dribbling' => 0.15, 'defending' => 0.00, 'physical' => 0.15],
    ];

    /** Buurposities, gebruikt om een strafpunt te berekenen als een speler niet expliciet op een positie staat. */
    private const ADJACENCY = [
        'CB' => ['LB', 'RB', 'CDM'],
        'LB' => ['CB', 'LWB', 'LM'],
        'RB' => ['CB', 'RWB', 'RM'],
        'LWB' => ['LB', 'LM'],
        'RWB' => ['RB', 'RM'],
        'CDM' => ['CB', 'CM'],
        'CM' => ['CDM', 'CAM', 'LM', 'RM'],
        'CAM' => ['CM', 'CF', 'LW', 'RW'],
        'LM' => ['LB', 'LWB', 'CM', 'LW'],
        'RM' => ['RB', 'RWB', 'CM', 'RW'],
        'LW' => ['LM', 'CAM', 'ST'],
        'RW' => ['RM', 'CAM', 'ST'],
        'CF' => ['CAM', 'ST'],
        'ST' => ['CF', 'LW', 'RW'],
    ];

    /** Strafpunten per "hop" afstand tussen de dichtstbijzijnde eigen positie en de slot-positie. */
    private const PENALTY_PER_HOP = 7.0;

    /** Verder dan dit aantal hops wordt de positie als onmogelijk beschouwd. */
    private const MAX_HOPS = 2;

    /**
     * Bereken de score (0-99) van een speler op een specifieke positie-slot.
     * Geeft null terug als de combinatie niet realistisch is (bv. een keeper op ST).
     *
     * @param array $stats ['pace' => .., 'shooting' => .., 'passing' => .., 'dribbling' => .., 'defending' => .., 'physical' => .., 'gk_rating' => .., 'overall_rating' => ..]
     * @param string[] $playerPositions lijst van position codes die de speler mag spelen
     */
    public static function scoreForSlot(array $stats, array $playerPositions, string $slotPosition): ?float
    {
        $isGoalkeeper = in_array('GK', $playerPositions, true);

        if ($slotPosition === 'GK') {
            if (!$isGoalkeeper) {
                return null;
            }
            return (float) ($stats['gk_rating'] ?? $stats['overall_rating']);
        }

        if ($isGoalkeeper) {
            // Een keeper heeft geen zinnige outfield-stats, laat die niet elders spelen.
            return null;
        }

        $weights = self::WEIGHTS[$slotPosition] ?? null;
        if ($weights === null) {
            return null;
        }

        $weighted = 0.0;
        foreach ($weights as $stat => $weight) {
            $weighted += $weight * (float) ($stats[$stat] ?? 0);
        }

        if (in_array($slotPosition, $playerPositions, true)) {
            return $weighted;
        }

        $distance = self::minHops($playerPositions, $slotPosition);
        if ($distance === null || $distance > self::MAX_HOPS) {
            return null;
        }

        return max(0.0, $weighted - $distance * self::PENALTY_PER_HOP);
    }

    /** Kortste afstand (in hops) tussen om het even welke van de speler-posities en de doelpositie. */
    private static function minHops(array $playerPositions, string $target): ?int
    {
        $best = null;
        foreach ($playerPositions as $from) {
            $d = self::bfsDistance($from, $target);
            if ($d !== null && ($best === null || $d < $best)) {
                $best = $d;
            }
        }
        return $best;
    }

    private static function bfsDistance(string $from, string $to): ?int
    {
        if ($from === $to) {
            return 0;
        }
        if ($from === 'GK' || $to === 'GK') {
            return null;
        }

        $visited = [$from => 0];
        $queue = [$from];
        while ($queue) {
            $current = array_shift($queue);
            $dist = $visited[$current];
            foreach (self::ADJACENCY[$current] ?? [] as $neighbor) {
                if (!isset($visited[$neighbor])) {
                    $visited[$neighbor] = $dist + 1;
                    if ($neighbor === $to) {
                        return $dist + 1;
                    }
                    $queue[] = $neighbor;
                }
            }
        }

        return $visited[$to] ?? null;
    }
}
