<?php
declare(strict_types=1);

/**
 * Leest uit de tekst van een objective-taak welke spelers er in je basis moeten staan,
 * bv. "Win 3 matches with min. 3 Liga BBVA MX players in your starting 11" of
 * "... while having min 1 player from both Premier League Arsenal and Spurs ...".
 *
 * Namen worden gekoppeld aan de clubs, competities en landen uit je club ("Serie A" wordt
 * "Serie A Enilive", "USA" wordt "United States"). Een eis is
 * ['field' => 'club'|'league'|'nation', 'value' => naam zoals in de app, 'min' => aantal].
 */
final class ObjectiveRequirements
{
    /** Andere schrijfwijzen in objectives => naam zoals EA hem in de club gebruikt (genormaliseerd). */
    private const ALIASES = [
        'usa' => 'united states', 'us' => 'united states', 'holland' => 'netherlands', 'south korea' => 'korea republic',
        'ireland' => 'republic of ireland', 'manchester united' => 'manchester utd', 'man utd' => 'manchester utd',
        'tottenham' => 'spurs', 'tottenham hotspur' => 'spurs', 'marseille' => 'om', 'olympique de marseille' => 'om',
        'paris saint-germain' => 'psg', 'paris sg' => 'psg', 'juventus' => 'juventus fc', 'inter' => 'lombardia fc',
        'bayern' => 'fc bayern münchen', 'bayern munich' => 'fc bayern münchen', 'barcelona' => 'fc barcelona',
    ];

    /** @var array<string, array<string, string>> veld => [genormaliseerd => naam] */
    private array $known = ['club' => [], 'league' => [], 'nation' => []];

    /** @param array[] $players spelers uit PlayerRepository::all() */
    public function __construct(array $players)
    {
        foreach ($players as $player) {
            foreach (array_keys($this->known) as $field) {
                $value = trim((string) ($player[$field] ?? ''));
                if ($value !== '') {
                    $this->known[$field][self::norm($value)] = $value;
                }
            }
        }
        unset($this->known['club']['icon'], $this->known['club']['hero']);
    }

    /**
     * @return array{requirements: array<int, array{field: string, value: string, min: int, text: string}>, unsupported: string[]}
     *         unsupported = eisen die de app herkent maar niet kan controleren (bv. First Owned)
     */
    public function parse(string $description): array
    {
        $text = preg_replace('/\s+/u', ' ', trim($description));
        $requirements = [];
        $unsupported = [];

        if (preg_match('/first owned/i', $text)) {
            $unsupported[] = 'alleen First Owned-spelers';
        }

        // "min 1 player from both <A> and <B> in your starting 11"
        if (preg_match('/min\.? ?(\d+) players? from both (.+?) and (.+?) in your starting/i', $text, $m)) {
            foreach ([$m[2], $m[3]] as $part) {
                $this->add($requirements, $unsupported, $part, (int) $m[1], ['club', 'nation', 'league']);
            }
            return ['requirements' => $requirements, 'unsupported' => $unsupported];
        }

        // Losse eisen, gescheiden door " and ": "at least 1 player from any Premier League team and 1 player from any ... team".
        $clauses = preg_split('/ and (?=(?:at least |min\.? ?)?\d+ (?:\S+ )*?players? )/i', $text);
        foreach ($clauses as $index => $clause) {
            if ($index > 0) {
                $clause = 'at least ' . preg_replace('/^(?:at least |min\.? ?)/i', '', $clause);
            }
            $this->parseClause($clause, $requirements, $unsupported);
        }

        return ['requirements' => $requirements, 'unsupported' => $unsupported];
    }

    private function parseClause(string $text, array &$requirements, array &$unsupported): void
    {
        $players = '(?:players?)';
        // "at least 3 Manchester City players from the Premier League"
        if (preg_match('/(?:at least|min\.?) ?(\d+) (.+?) ' . $players . ' from the (.+?)(?: in your starting 11|[.,]|$)/i', $text, $m)) {
            $this->add($requirements, $unsupported, $m[2], (int) $m[1], ['club', 'nation', 'league']);
        }
        // "at least 3 players from France", "min. 3 players from RB Leipzig in the Bundesliga", "1 player from any Premier League team"
        elseif (preg_match('/(?:at least|min\.?) ?(\d+) ' . $players . ' from (.+?)(?: in your starting 11| in the .+?)?(?:[.,]|$| in any)/i', $text, $m)) {
            $this->add($requirements, $unsupported, $m[2], (int) $m[1], ['club', 'nation', 'league']);
        }
        // "with min. 3 Liga BBVA MX players in your starting 11", "min. 1 Men's Chelsea player in your starting 11"
        elseif (preg_match('/(?:at least|min\.?) ?(\d+) (.+?) ' . $players . ' in your starting/i', $text, $m)) {
            $this->add($requirements, $unsupported, $m[2], (int) $m[1], ['league', 'club', 'nation']);
        }
        // "using a player from Manchester United (Premier League)", "using players from the Premier League"
        elseif (preg_match('/(?:using|with|having) (?:an? )?' . $players . ' from (.+?)(?: \(.+?\))?(?: in your starting 11|[.,]|$| in any)/i', $text, $m)) {
            $this->add($requirements, $unsupported, $m[1], 1, ['club', 'nation', 'league']);
        }
    }

    /** Koppelt een stuk tekst aan een club/competitie/land en voegt de eis toe. */
    private function add(array &$requirements, array &$unsupported, string $phrase, int $min, array $order): void
    {
        $match = $this->resolve($phrase, $order);
        if ($match === null) {
            $unsupported[] = trim($phrase) . ' (niet in je club gevonden)';
            return;
        }
        [$field, $value] = $match;
        $labels = ['club' => 'van club', 'league' => 'uit de', 'nation' => 'uit'];
        $requirements[] = [
            'field' => $field,
            'value' => $value,
            'min' => max(1, $min),
            'text' => sprintf('min. %d %s %s', $min, $min === 1 ? 'speler' : 'spelers', $labels[$field] . ' ' . $value),
        ];
    }

    /** @return ?array{0: string, 1: string} [veld, naam] */
    private function resolve(string $phrase, array $order): ?array
    {
        $phrase = preg_replace(['/^(the|a|an|any) /i', '/ (team|club)$/i'], '', trim($phrase));
        // Eerst de hele naam ("Women's Super League"), anders zonder "Men's"/"Women's" ("Men's Chelsea" -> Chelsea).
        $result = $this->resolveName($phrase, $order);
        $short = preg_replace("/^(men|women)['’]s /i", '', $phrase);
        return $result ?? ($short !== $phrase ? $this->resolveName($short, $order) : null);
    }

    /** @return ?array{0: string, 1: string} */
    private function resolveName(string $phrase, array $order): ?array
    {
        $needle = self::norm($phrase);
        $needle = self::ALIASES[$needle] ?? $needle;

        // 1. Exact.
        foreach ($order as $field) {
            if (isset($this->known[$field][$needle])) {
                return [$field, $this->known[$field][$needle]];
            }
        }
        // 2. De tekst bevat een bekende naam (bv. "Premier League Arsenal" bevat club "Arsenal"): langste eerst.
        foreach ($order as $field) {
            $best = null;
            foreach ($this->known[$field] as $norm => $name) {
                if (mb_strlen($norm) >= 2 && preg_match('/(^| )' . preg_quote($norm, '/') . '( |$)/u', $needle) && ($best === null || mb_strlen($norm) > mb_strlen($best))) {
                    $best = $norm;
                }
            }
            if ($best !== null) {
                return [$field, $this->known[$field][$best]];
            }
            foreach (self::ALIASES as $alias => $target) {
                if (isset($this->known[$field][$target]) && preg_match('/(^| )' . preg_quote($alias, '/') . '( |$)/u', $needle)) {
                    return [$field, $this->known[$field][$target]];
                }
            }
        }
        // 3. Een bekende naam begint met de tekst ("Serie A" -> "Serie A Enilive", "LALIGA" -> "LALIGA EA SPORTS").
        foreach ($order as $field) {
            foreach ($this->known[$field] as $norm => $name) {
                if (str_starts_with($norm, $needle . ' ')) {
                    return [$field, $name];
                }
            }
        }
        // 4. Een bekende naam bevat de tekst als losse woorden ("Women's Super League" -> "Barclays Women's Super League"); kortste eerst.
        if (mb_strlen($needle) >= 6) {
            foreach ($order as $field) {
                $best = null;
                foreach ($this->known[$field] as $norm => $name) {
                    if (preg_match('/(^| )' . preg_quote($needle, '/') . '( |$)/u', $norm) && ($best === null || mb_strlen($norm) < mb_strlen($best))) {
                        $best = $norm;
                    }
                }
                if ($best !== null) {
                    return [$field, $this->known[$field][$best]];
                }
            }
        }
        return null;
    }

    public static function norm(?string $value): string
    {
        return mb_strtolower(str_replace(['’', '‘'], "'", trim((string) $value)));
    }
}
