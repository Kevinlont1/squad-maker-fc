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

    /**
     * FC IQ player roles per positie (EA FC 26), met een ruwe stat-nadruk om per speler
     * de best passende rol te suggereren. Dit is een benadering op basis van de 6
     * hoofdstats - de exacte Focus (Balanced/Attack/Defend/...) kies je zelf in de
     * tactieken-tab, afhankelijk van hoe aanvallend je je team wil laten spelen.
     */
    public const ROLES = [
        'GK' => [
            ['name' => 'Goalkeeper', 'weights' => ['pace' => 0, 'shooting' => 0, 'passing' => 0, 'dribbling' => 0, 'defending' => 0, 'physical' => 0]],
        ],
        'CB' => [
            ['name' => 'Defender', 'weights' => ['pace' => 0.1, 'shooting' => 0, 'passing' => 0.1, 'dribbling' => 0, 'defending' => 0.6, 'physical' => 0.2]],
            ['name' => 'Stopper', 'weights' => ['pace' => 0.15, 'shooting' => 0, 'passing' => 0, 'dribbling' => 0, 'defending' => 0.45, 'physical' => 0.4]],
            ['name' => 'Ball-Playing Defender', 'weights' => ['pace' => 0.05, 'shooting' => 0, 'passing' => 0.45, 'dribbling' => 0.1, 'defending' => 0.4, 'physical' => 0]],
            ['name' => 'Wide Back', 'weights' => ['pace' => 0.4, 'shooting' => 0, 'passing' => 0.05, 'dribbling' => 0.05, 'defending' => 0.4, 'physical' => 0.1]],
        ],
        'LB' => [
            ['name' => 'Fullback', 'weights' => ['pace' => 0.2, 'shooting' => 0, 'passing' => 0.15, 'dribbling' => 0.1, 'defending' => 0.45, 'physical' => 0.1]],
            ['name' => 'Falseback', 'weights' => ['pace' => 0.05, 'shooting' => 0, 'passing' => 0.4, 'dribbling' => 0.15, 'defending' => 0.4, 'physical' => 0]],
            ['name' => 'Wingback', 'weights' => ['pace' => 0.4, 'shooting' => 0, 'passing' => 0.1, 'dribbling' => 0.15, 'defending' => 0.15, 'physical' => 0.2]],
            ['name' => 'Attacking Wingback', 'weights' => ['pace' => 0.35, 'shooting' => 0.05, 'passing' => 0.25, 'dribbling' => 0.3, 'defending' => 0.05, 'physical' => 0]],
            ['name' => 'Inverted Wingback', 'weights' => ['pace' => 0.1, 'shooting' => 0, 'passing' => 0.45, 'dribbling' => 0.1, 'defending' => 0.35, 'physical' => 0]],
        ],
        'LWB' => [
            ['name' => 'Wingback', 'weights' => ['pace' => 0.4, 'shooting' => 0, 'passing' => 0.1, 'dribbling' => 0.15, 'defending' => 0.15, 'physical' => 0.2]],
            ['name' => 'Attacking Wingback', 'weights' => ['pace' => 0.35, 'shooting' => 0.05, 'passing' => 0.25, 'dribbling' => 0.3, 'defending' => 0.05, 'physical' => 0]],
            ['name' => 'Fullback', 'weights' => ['pace' => 0.2, 'shooting' => 0, 'passing' => 0.15, 'dribbling' => 0.1, 'defending' => 0.45, 'physical' => 0.1]],
            ['name' => 'Inverted Wingback', 'weights' => ['pace' => 0.1, 'shooting' => 0, 'passing' => 0.45, 'dribbling' => 0.1, 'defending' => 0.35, 'physical' => 0]],
        ],
        'RWB' => [
            ['name' => 'Wingback', 'weights' => ['pace' => 0.4, 'shooting' => 0, 'passing' => 0.1, 'dribbling' => 0.15, 'defending' => 0.15, 'physical' => 0.2]],
            ['name' => 'Attacking Wingback', 'weights' => ['pace' => 0.35, 'shooting' => 0.05, 'passing' => 0.25, 'dribbling' => 0.3, 'defending' => 0.05, 'physical' => 0]],
            ['name' => 'Fullback', 'weights' => ['pace' => 0.2, 'shooting' => 0, 'passing' => 0.15, 'dribbling' => 0.1, 'defending' => 0.45, 'physical' => 0.1]],
            ['name' => 'Inverted Wingback', 'weights' => ['pace' => 0.1, 'shooting' => 0, 'passing' => 0.45, 'dribbling' => 0.1, 'defending' => 0.35, 'physical' => 0]],
        ],
        'CDM' => [
            ['name' => 'Holding', 'weights' => ['pace' => 0.05, 'shooting' => 0, 'passing' => 0.1, 'dribbling' => 0, 'defending' => 0.45, 'physical' => 0.4]],
            ['name' => 'Centre-Half', 'weights' => ['pace' => 0.05, 'shooting' => 0, 'passing' => 0.05, 'dribbling' => 0, 'defending' => 0.7, 'physical' => 0.2]],
            ['name' => 'Deep-Lying Playmaker', 'weights' => ['pace' => 0.05, 'shooting' => 0, 'passing' => 0.5, 'dribbling' => 0.15, 'defending' => 0.3, 'physical' => 0]],
            ['name' => 'Wide Half', 'weights' => ['pace' => 0.35, 'shooting' => 0, 'passing' => 0.15, 'dribbling' => 0.1, 'defending' => 0.4, 'physical' => 0]],
            ['name' => 'Box Crasher', 'weights' => ['pace' => 0.2, 'shooting' => 0.15, 'passing' => 0, 'dribbling' => 0.25, 'defending' => 0.1, 'physical' => 0.3]],
        ],
        'CM' => [
            ['name' => 'Box-to-Box', 'weights' => ['pace' => 0.15, 'shooting' => 0, 'passing' => 0.2, 'dribbling' => 0.2, 'defending' => 0.2, 'physical' => 0.25]],
            ['name' => 'Holding', 'weights' => ['pace' => 0.05, 'shooting' => 0, 'passing' => 0.15, 'dribbling' => 0, 'defending' => 0.5, 'physical' => 0.3]],
            ['name' => 'Deep-Lying Playmaker', 'weights' => ['pace' => 0.05, 'shooting' => 0, 'passing' => 0.55, 'dribbling' => 0.15, 'defending' => 0.25, 'physical' => 0]],
            ['name' => 'Playmaker', 'weights' => ['pace' => 0.1, 'shooting' => 0.05, 'passing' => 0.4, 'dribbling' => 0.35, 'defending' => 0, 'physical' => 0.1]],
            ['name' => 'Half-Winger', 'weights' => ['pace' => 0.35, 'shooting' => 0.1, 'passing' => 0.15, 'dribbling' => 0.35, 'defending' => 0, 'physical' => 0.05]],
        ],
        'CAM' => [
            ['name' => 'Playmaker', 'weights' => ['pace' => 0.1, 'shooting' => 0.1, 'passing' => 0.4, 'dribbling' => 0.35, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Shadow Striker', 'weights' => ['pace' => 0.3, 'shooting' => 0.4, 'passing' => 0.05, 'dribbling' => 0.2, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Half-Winger', 'weights' => ['pace' => 0.35, 'shooting' => 0.1, 'passing' => 0.15, 'dribbling' => 0.35, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Classic 10', 'weights' => ['pace' => 0.05, 'shooting' => 0.2, 'passing' => 0.35, 'dribbling' => 0.35, 'defending' => 0, 'physical' => 0.05]],
        ],
        'LM' => [
            ['name' => 'Winger', 'weights' => ['pace' => 0.4, 'shooting' => 0.05, 'passing' => 0.1, 'dribbling' => 0.4, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Wide Midfielder', 'weights' => ['pace' => 0.2, 'shooting' => 0, 'passing' => 0.2, 'dribbling' => 0.15, 'defending' => 0.3, 'physical' => 0.15]],
            ['name' => 'Wide Playmaker', 'weights' => ['pace' => 0.15, 'shooting' => 0.05, 'passing' => 0.45, 'dribbling' => 0.3, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Inside Forward', 'weights' => ['pace' => 0.3, 'shooting' => 0.3, 'passing' => 0.05, 'dribbling' => 0.35, 'defending' => 0, 'physical' => 0]],
        ],
        'RM' => [
            ['name' => 'Winger', 'weights' => ['pace' => 0.4, 'shooting' => 0.05, 'passing' => 0.1, 'dribbling' => 0.4, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Wide Midfielder', 'weights' => ['pace' => 0.2, 'shooting' => 0, 'passing' => 0.2, 'dribbling' => 0.15, 'defending' => 0.3, 'physical' => 0.15]],
            ['name' => 'Wide Playmaker', 'weights' => ['pace' => 0.15, 'shooting' => 0.05, 'passing' => 0.45, 'dribbling' => 0.3, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Inside Forward', 'weights' => ['pace' => 0.3, 'shooting' => 0.3, 'passing' => 0.05, 'dribbling' => 0.35, 'defending' => 0, 'physical' => 0]],
        ],
        'LW' => [
            ['name' => 'Winger', 'weights' => ['pace' => 0.4, 'shooting' => 0.05, 'passing' => 0.1, 'dribbling' => 0.4, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Inside Forward', 'weights' => ['pace' => 0.3, 'shooting' => 0.3, 'passing' => 0.05, 'dribbling' => 0.35, 'defending' => 0, 'physical' => 0]],
            ['name' => 'Wide Playmaker', 'weights' => ['pace' => 0.15, 'shooting' => 0.05, 'passing' => 0.45, 'dribbling' => 0.3, 'defending' => 0, 'physical' => 0.05]],
        ],
        'RW' => [
            ['name' => 'Winger', 'weights' => ['pace' => 0.4, 'shooting' => 0.05, 'passing' => 0.1, 'dribbling' => 0.4, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Inside Forward', 'weights' => ['pace' => 0.3, 'shooting' => 0.3, 'passing' => 0.05, 'dribbling' => 0.35, 'defending' => 0, 'physical' => 0]],
            ['name' => 'Wide Playmaker', 'weights' => ['pace' => 0.15, 'shooting' => 0.05, 'passing' => 0.45, 'dribbling' => 0.3, 'defending' => 0, 'physical' => 0.05]],
        ],
        'CF' => [
            ['name' => 'Advanced Forward', 'weights' => ['pace' => 0.25, 'shooting' => 0.3, 'passing' => 0.1, 'dribbling' => 0.3, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Poacher', 'weights' => ['pace' => 0.35, 'shooting' => 0.45, 'passing' => 0, 'dribbling' => 0.1, 'defending' => 0, 'physical' => 0.1]],
            ['name' => 'False 9', 'weights' => ['pace' => 0.1, 'shooting' => 0.15, 'passing' => 0.35, 'dribbling' => 0.35, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Target Forward', 'weights' => ['pace' => 0.05, 'shooting' => 0.3, 'passing' => 0.1, 'dribbling' => 0.1, 'defending' => 0, 'physical' => 0.45]],
        ],
        'ST' => [
            ['name' => 'Advanced Forward', 'weights' => ['pace' => 0.25, 'shooting' => 0.3, 'passing' => 0.1, 'dribbling' => 0.3, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Poacher', 'weights' => ['pace' => 0.35, 'shooting' => 0.45, 'passing' => 0, 'dribbling' => 0.1, 'defending' => 0, 'physical' => 0.1]],
            ['name' => 'False 9', 'weights' => ['pace' => 0.1, 'shooting' => 0.15, 'passing' => 0.35, 'dribbling' => 0.35, 'defending' => 0, 'physical' => 0.05]],
            ['name' => 'Target Forward', 'weights' => ['pace' => 0.05, 'shooting' => 0.3, 'passing' => 0.1, 'dribbling' => 0.1, 'defending' => 0, 'physical' => 0.45]],
        ],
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

    /** Alle rolnamen die voor een positie bestaan (voor een keuzelijst in de UI). */
    public static function roleNamesFor(string $position): array
    {
        return array_map(static fn($role) => $role['name'], self::ROLES[$position] ?? []);
    }

    /**
     * Suggereert welke FC IQ-rol (zie ROLES) het best bij deze speler past op deze positie,
     * op basis van welke van zijn 6 hoofdstats het sterkst overeenkomt met het profiel van
     * elke rol. Geeft null terug als de positie geen rollen heeft (onbekende code).
     */
    public static function suggestRole(array $stats, string $position): ?string
    {
        $roles = self::ROLES[$position] ?? null;
        if ($roles === null) {
            return null;
        }

        $best = null;
        $bestScore = -INF;
        foreach ($roles as $role) {
            $score = 0.0;
            foreach ($role['weights'] as $stat => $weight) {
                $score += $weight * (float) ($stats[$stat] ?? 0);
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $role['name'];
            }
        }

        return $best;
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
