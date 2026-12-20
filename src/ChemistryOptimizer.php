<?php
declare(strict_types=1);

require_once __DIR__ . '/Optimizer.php';
require_once __DIR__ . '/Chemistry.php';
require_once __DIR__ . '/PositionCompatibility.php';

/**
 * Zoekt de sterkste opstelling die een minimale chemistry haalt.
 *
 * Chemistry hangt van de hele elf af (wie deelt club/competitie/land met wie), dus dat
 * past niet in het Hongaarse algoritme. Aanpak:
 *  1. Start vanaf de sterkste opstelling zonder chemistry, en vanaf "zaadjes": stel dat de
 *     elf vooral uit één land, competitie of club bestaat.
 *  2. Geef elke speler een bonus voor de chemistry die hij in die elf zou krijgen en laat het
 *     Hongaarse algoritme opnieuw kiezen; herhaal met de nieuwe elf (en een zwaardere bonus).
 *  3. Poets de beste uitkomst op met losse wissels en positieruil.
 * De beste opstelling is die met chemistry >= het doel en de hoogste positiescore; haalt
 * niets het doel, dan die met de hoogste chemistry.
 *
 * Vastgezette spelers (always_starter) en vaste posities (locked_position) blijven gelden.
 * De manager (land + competitie) telt mee in de chemistry.
 */
final class ChemistryOptimizer
{
    /** Zoveel sterkste spelers (op OVR) doen mee in de zoektocht, plus alle vastgezette. */
    private const POOL_SIZE = 120;
    /** Kandidaten per positie bij het oppoetsen. */
    private const CANDIDATES_PER_POSITION = 40;
    private const LAMBDAS = [3.0, 10.0];
    private const ROUNDS = 3;
    private const SEEDS_PER_TYPE = ['nation' => 4, 'league' => 4, 'club' => 2];
    /** Score-straf voor een speler buiten zijn positielijst bij het oppoetsen. */
    private const OFF_POSITION_PENALTY = 40.0;

    /** @var array[] */
    private array $players;
    /** @var array<int, array> */
    private array $meta = [];
    /** @var array<string, ?float> */
    private array $scoreCache = [];
    private array $slots;
    private int $target;
    private ?array $manager;
    /** @var array<int, array{field: string, value: string, min: int}> minimaal zoveel spelers van een club/competitie/land */
    private array $requirements;
    /** @var array<int, int[]> speler-index => indexen van de eisen waar hij aan voldoet */
    private array $reqMatch = [];

    private function __construct(array $players, array $slots, int $target, ?array $manager, array $requirements = [])
    {
        $this->players = array_values($players);
        $this->requirements = array_values($requirements);
        foreach ($this->players as $i => $player) {
            $this->players[$i]['_idx'] = $i;
            $this->meta[$i] = Chemistry::meta($player);
            foreach ($this->requirements as $r => $requirement) {
                if (self::matches($player, $requirement)) {
                    $this->reqMatch[$i][] = $r;
                }
            }
        }
        $this->slots = array_values($slots);
        $this->target = $target;
        $this->manager = $manager;
    }

    /** Voldoet een speler aan een eis (bv. club = "Arsenal")? */
    public static function matches(array $player, array $requirement): bool
    {
        $norm = static fn($v) => mb_strtolower(str_replace(['’', '‘'], "'", trim((string) $v)));
        return $norm($player[$requirement['field']] ?? '') === $norm($requirement['value']);
    }

    /**
     * Zelfde uitkomst als Optimizer::bestLineup(), plus 'chemistry' en 'chem_per_slot'.
     *
     * @throws InvalidArgumentException net als Optimizer::bestLineup()
     */
    public static function bestLineup(array $players, array $slots, int $minChemistry, ?array $manager = null, array $requirements = []): array
    {
        $optimizer = new self($players, $slots, $minChemistry, $manager, $requirements);
        return $optimizer->search(Optimizer::bestLineup($optimizer->players, $slots));
    }

    /**
     * Beste formatie met minimaal deze chemistry. Voor snelheid wordt de chemistry-zoektocht
     * alleen gedaan voor de formaties die zonder chemistry het sterkst zijn.
     */
    public static function bestFormation(array $players, array $formations, int $minChemistry, ?array $manager = null, array $requirements = [], int $formationsToSearch = 4): array
    {
        $bases = [];
        $skipped = [];
        foreach ($formations as $name => $slots) {
            try {
                $optimizer = new self($players, $slots, $minChemistry, $manager, $requirements);
                $bases[$name] = [$optimizer, Optimizer::bestLineup($optimizer->players, $slots)];
            } catch (InvalidArgumentException $e) {
                $skipped[$name] = $e->getMessage();
            }
        }
        if (!$bases) {
            throw new InvalidArgumentException('Geen enkele formatie kon gevuld worden met de huidige spelers.');
        }
        uasort($bases, static fn($a, $b) => $b[1]['total_score'] <=> $a[1]['total_score']);

        $best = null;
        foreach (array_slice($bases, 0, $formationsToSearch, true) as $name => [$optimizer, $base]) {
            $result = $optimizer->search($base);
            $result['formation'] = $name;
            $asState = static fn(array $r) => ['chemistry' => $r['chemistry'], 'score' => $r['total_score'], 'shortfall' => $r['requirements_shortfall']];
            if ($best === null || self::better($asState($result), $asState($best), $minChemistry)) {
                $best = $result;
            }
        }
        $best['skipped_formations'] = $skipped;
        return $best;
    }

    private function search(array $base): array
    {
        $baseLineup = $this->lineupFrom($base);
        $best = $this->evaluate($baseLineup);
        if ($best['chemistry'] >= $this->target && $best['shortfall'] === 0) {
            return $this->result($best);
        }

        $pool = $this->pool();
        $starts = [Chemistry::counts($this->entries($baseLineup), $this->manager)];

        // Objective-eisen (bv. min. 3 spelers uit Frankrijk): eerst opstellingen die eraan voldoen,
        // met een zo klein mogelijke bonus voor spelers die meetellen.
        if ($this->requirements) {
            foreach ([6.0, 15.0, 40.0, 100.0] as $lambda) {
                $bonus = fn(array $player, string $position): float => $lambda * count($this->reqMatch[$player['_idx']] ?? []);
                try {
                    $lineup = $this->lineupFrom(Optimizer::bestLineup($pool, $this->slots, $bonus));
                } catch (InvalidArgumentException) {
                    continue;
                }
                $candidate = $this->evaluate($lineup);
                if (self::better($candidate, $best, $this->target)) {
                    $best = $candidate;
                }
                $starts[] = Chemistry::counts($this->entries($lineup), $this->manager);
                if ($candidate['shortfall'] === 0) {
                    break;
                }
            }
        }
        if ($this->target > 0) {
            foreach ($this->seeds($pool) as $seed) {
                $starts[] = $seed;
            }
        } else {
            $starts = [];   // chemistry telt niet: alleen de eisen, dat deed de stap hierboven al
        }

        $seen = [];
        foreach ($starts as $startCounts) {
            foreach (self::LAMBDAS as $lambda) {
                $counts = $startCounts;
                $members = [];
                for ($round = 0; $round < self::ROUNDS; $round++) {
                    $bonus = function (array $player, string $position) use ($counts, $members, $lambda): float {
                        $i = $player['_idx'];
                        $requirementBonus = 15.0 * count($this->reqMatch[$i] ?? []);
                        if (!in_array($position, $player['positions'], true)) {
                            return $requirementBonus;
                        }
                        return $requirementBonus + $lambda * Chemistry::playerChem($this->meta[$i], $counts, isset($members[$i]) ? 0 : 1);
                    };
                    try {
                        $lineup = $this->lineupFrom(Optimizer::bestLineup($pool, $this->slots, $bonus));
                    } catch (InvalidArgumentException) {
                        break;
                    }
                    $key = implode(',', $lineup);
                    if (isset($seen[$key])) {
                        break;
                    }
                    $seen[$key] = true;
                    $candidate = $this->evaluate($lineup);
                    if (self::better($candidate, $best, $this->target)) {
                        $best = $candidate;
                    }
                    $counts = Chemistry::counts($this->entries($lineup), $this->manager);
                    $members = array_flip($lineup);
                }
            }
        }

        return $this->result($this->polish($best, $pool));
    }

    /** Wissels en positieruil zolang dat beter wordt (eerst richting het chemistry-doel, dan score). */
    private function polish(array $state, array $pool): array
    {
        $candidates = [];
        foreach (array_unique(array_column($this->slots, 'position')) as $position) {
            $list = [];
            foreach ($pool as $player) {
                if (in_array($position, $player['positions'], true) && empty($player['always_starter'])) {
                    $list[$player['_idx']] = $this->score($player['_idx'], $position) ?? 0.0;
                }
            }
            arsort($list);
            $candidates[$position] = array_slice(array_keys($list), 0, self::CANDIDATES_PER_POSITION);
            // Spelers die voor een eis meetellen altijd als kandidaat, ook als ze zwakker zijn.
            foreach (array_keys($list) as $i) {
                if (isset($this->reqMatch[$i]) && !in_array($i, $candidates[$position], true)) {
                    $candidates[$position][] = $i;
                }
            }
        }

        for ($iteration = 0; $iteration < 25; $iteration++) {
            $lineup = $state['lineup'];
            $inLineup = array_flip($lineup);
            $bestMove = null;

            foreach ($lineup as $s => $current) {
                $position = $this->slots[$s]['position'];
                if (!empty($this->players[$current]['always_starter'])) {
                    continue;
                }
                foreach ($candidates[$position] as $c) {
                    if (isset($inLineup[$c])) {
                        continue;
                    }
                    $try = $lineup;
                    $try[$s] = $c;
                    $evaluated = $this->evaluate($try);
                    if (self::better($evaluated, $bestMove ?? $state, $this->target)) {
                        $bestMove = $evaluated;
                    }
                }
            }
            $n = count($lineup);
            for ($s = 0; $s < $n; $s++) {
                for ($t = $s + 1; $t < $n; $t++) {
                    if (!$this->mayPlay($lineup[$s], $this->slots[$t]['position']) || !$this->mayPlay($lineup[$t], $this->slots[$s]['position'])) {
                        continue;
                    }
                    $try = $lineup;
                    [$try[$s], $try[$t]] = [$try[$t], $try[$s]];
                    $evaluated = $this->evaluate($try);
                    if (self::better($evaluated, $bestMove ?? $state, $this->target)) {
                        $bestMove = $evaluated;
                    }
                }
            }

            if ($bestMove === null) {
                break;
            }
            $state = $bestMove;
        }
        return $state;
    }

    private function mayPlay(int $i, string $position): bool
    {
        $locked = $this->players[$i]['locked_position'] ?? null;
        return ($locked === null || $locked === '' || $locked === $position) && $this->score($i, $position) !== null;
    }

    /** @param array{chemistry: int, score: float, shortfall?: int} $a */
    private static function better(array $a, array $b, int $target): bool
    {
        // Eerst de objective-eisen (zo min mogelijk tekort), dan chemistry tot het doel, dan score.
        $shortA = $a['shortfall'] ?? 0;
        $shortB = $b['shortfall'] ?? 0;
        if ($shortA !== $shortB) {
            return $shortA < $shortB;
        }
        $chemA = min($a['chemistry'], $target);
        $chemB = min($b['chemistry'], $target);
        if ($chemA !== $chemB) {
            return $chemA > $chemB;
        }
        return $a['score'] > $b['score'] + 1e-9;
    }

    /** @param int[] $lineup slot-index => speler-index */
    private function evaluate(array $lineup): array
    {
        $chem = Chemistry::compute($this->entries($lineup), $this->manager);
        $score = 0.0;
        foreach ($lineup as $s => $i) {
            $position = $this->slots[$s]['position'];
            $slotScore = $this->score($i, $position);
            $score += $slotScore === null ? -self::OFF_POSITION_PENALTY * 2 : $slotScore;
            if (!in_array($position, $this->players[$i]['positions'], true)) {
                $score -= self::OFF_POSITION_PENALTY;
            }
        }
        return ['lineup' => $lineup, 'chemistry' => $chem['total'], 'per_slot' => $chem['per_slot'], 'score' => $score,
            'shortfall' => $this->shortfall($this->requirementCounts($lineup))];
    }

    /** @return int[] per eis: hoeveel spelers in de opstelling eraan voldoen */
    private function requirementCounts(array $lineup): array
    {
        $counts = array_fill(0, count($this->requirements), 0);
        foreach ($lineup as $i) {
            foreach ($this->reqMatch[$i] ?? [] as $r) {
                $counts[$r]++;
            }
        }
        return $counts;
    }

    private function shortfall(array $counts): int
    {
        $short = 0;
        foreach ($this->requirements as $r => $requirement) {
            $short += max(0, (int) $requirement['min'] - $counts[$r]);
        }
        return $short;
    }

    private function entries(array $lineup): array
    {
        $entries = [];
        foreach ($lineup as $s => $i) {
            $entries[$s] = $this->meta[$i] + ['on' => in_array($this->slots[$s]['position'], $this->players[$i]['positions'], true)];
        }
        return $entries;
    }

    private function score(int $i, string $position): ?float
    {
        $key = $i . '|' . $position;
        if (!array_key_exists($key, $this->scoreCache)) {
            $player = $this->players[$i];
            $this->scoreCache[$key] = PositionCompatibility::scoreForSlot($player, $player['positions'], $position);
        }
        return $this->scoreCache[$key];
    }

    /** Opstelling (slot-index => speler-index) uit een Optimizer-uitkomst. */
    private function lineupFrom(array $result): array
    {
        $lineup = [];
        foreach ($result['assignments'] as $s => $assignment) {
            $lineup[$s] = $assignment['player']['_idx'];
        }
        return $lineup;
    }

    /** De sterkste spelers + alle vastgezette (met '_idx'). */
    private function pool(): array
    {
        $players = $this->players;
        usort($players, static fn($a, $b) => (int) $b['overall_rating'] <=> (int) $a['overall_rating']);
        $pool = [];
        $perRequirement = [];
        foreach ($players as $rank => $player) {
            // Ook de sterkste spelers die voor een objective-eis meetellen, als die niet bij de top horen.
            $forRequirement = false;
            foreach ($this->reqMatch[$player['_idx']] ?? [] as $r) {
                if (($perRequirement[$r] = ($perRequirement[$r] ?? 0) + 1) <= 40) {
                    $forRequirement = true;
                }
            }
            if ($rank < self::POOL_SIZE || !empty($player['always_starter']) || $forRequirement) {
                $pool[] = $player;
            }
        }
        return $pool;
    }

    /** Start-aantallen alsof de elf vooral uit één sterk land, één competitie of één club bestaat. */
    private function seeds(array $pool): array
    {
        $seeds = [];
        foreach (self::SEEDS_PER_TYPE as $type => $limit) {
            $groups = [];
            foreach ($pool as $player) {
                $meta = $this->meta[$player['_idx']];
                if ($meta[$type] !== '' && $meta['kind'] === null) {
                    $groups[$meta[$type]][] = (int) $player['overall_rating'];
                }
            }
            $strength = [];
            foreach ($groups as $key => $ratings) {
                if (count($ratings) < 3) {
                    continue;
                }
                rsort($ratings);
                $strength[$key] = array_sum(array_slice($ratings, 0, 11)) + 20 * min(11, count($ratings));
            }
            arsort($strength);
            foreach (array_slice(array_keys($strength), 0, $limit) as $key) {
                $seeds[] = ['club' => [], 'league' => [], 'nation' => [], $type => [$key => 11]];
            }
        }
        return $seeds;
    }

    /** Volledige uitkomst in hetzelfde formaat als Optimizer::bestLineup(). */
    private function result(array $state): array
    {
        $assignments = [];
        $total = 0.0;
        $warnings = [];
        $used = [];
        foreach ($this->slots as $s => $slot) {
            $i = $state['lineup'][$s];
            $used[$i] = true;
            $player = $this->players[$i];
            unset($player['_idx']);
            $score = $this->score($i, $slot['position']);
            if ($score === null) {
                $warnings[] = sprintf('%s staat op %s, maar heeft daar eigenlijk geen realistische positie voor.', $player['name'], $slot['position']);
            }
            $total += $score ?? 0.0;
            $assignments[] = [
                'slot_index' => $s,
                'position' => $slot['position'],
                'x' => $slot['x'],
                'y' => $slot['y'],
                'player' => $player,
                'score' => $score ?? 0.0,
                'role' => PositionCompatibility::suggestRole($player, $slot['position']),
            ];
        }
        $bench = [];
        foreach ($this->players as $i => $player) {
            if (!isset($used[$i])) {
                unset($player['_idx']);
                $bench[] = $player;
            }
        }
        $n = count($this->slots);
        return [
            'total_score' => $total,
            'average_score' => $n > 0 ? $total / $n : 0.0,
            'assignments' => $assignments,
            'bench' => $bench,
            'warnings' => $warnings,
            'chemistry' => $state['chemistry'],
            'chem_target' => $this->target,
            'requirements_shortfall' => $state['shortfall'],
            'requirements' => array_map(
                static fn(array $requirement, int $count) => $requirement + ['count' => $count],
                $this->requirements,
                $this->requirementCounts($state['lineup'])
            ),
        ];
    }
}
