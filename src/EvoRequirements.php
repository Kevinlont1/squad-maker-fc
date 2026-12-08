<?php
declare(strict_types=1);

/**
 * Controleert de eisen van een EA-evolution tegen een (eventueel nog niet bestaande) kaart,
 * bv. de kaart zoals die na een eerdere evolution wordt. Zo kun je een evo-chain plannen.
 *
 * De eisen staan in de database als leesbare tekst (zie scanner/lib/map-evolutions.js,
 * describeRequirement), bv. "OVR max 82", "Positie: ST of CAM", "Geen PlayStyles+".
 * Die tekst wordt hier terugvertaald naar een regel.
 *
 * Een kaart is een array zoals een preview-kaart: overall_rating, pace ... physical,
 * positions, en (als bekend) weak_foot, skill_moves, playstyles, playstyles_plus, card_type.
 * Onbekende waarden (null) leveren "onbekend" op in plaats van een fout oordeel.
 */
final class EvoRequirements
{
    /** Label in de eis => veld op de kaart. */
    private const FIELDS = [
        'OVR' => 'overall_rating', 'PAC' => 'pace', 'SHO' => 'shooting', 'PAS' => 'passing',
        'DRI' => 'dribbling', 'DEF' => 'defending', 'PHY' => 'physical',
        'PlayStyles' => 'playstyles', 'PlayStyles+' => 'playstyles_plus',
        'Weak Foot' => 'weak_foot', 'Skill Moves' => 'skill_moves',
    ];

    /**
     * @param string[] $requirements eisen als tekst
     * @return array{ok: ?bool, checks: array<int, array{text: string, ok: ?bool}>}
     *         ok = true (voldoet), false (voldoet niet) of null (niet alles is te controleren)
     */
    public static function check(array $requirements, array $card): array
    {
        $checks = [];
        $ok = true;
        foreach ($requirements as $text) {
            $result = self::checkOne((string) $text, $card);
            $checks[] = ['text' => (string) $text, 'ok' => $result];
            if ($result === false) {
                $ok = false;
            } elseif ($result === null && $ok === true) {
                $ok = null;
            }
        }
        return ['ok' => $ok, 'checks' => $checks];
    }

    /** true / false, of null als de kaart (of de eis) niet genoeg info geeft. */
    public static function checkOne(string $text, array $card): ?bool
    {
        $text = trim($text);

        if ($text === 'Geen PlayStyles+') {
            return self::compare($card['playstyles_plus'] ?? null, 'max', 0);
        }
        if ($text === 'Untradeable' || $text === 'Tradeable') {
            return null;
        }
        if (preg_match('/^(.+?) (max|min) (\d+)$/u', $text, $m)) {
            return self::compare(self::value($m[1], $card), $m[2], (int) $m[3]);
        }
        if (preg_match('/^(.+?) (\d+)–(\d+)$/u', $text, $m)) {
            $value = self::value($m[1], $card);
            return $value === null ? null : ($value >= (int) $m[2] && $value <= (int) $m[3]);
        }
        if (preg_match('/^(Positie|Niet op positie): (.+)$/u', $text, $m)) {
            $positions = $card['positions'] ?? null;
            if (!is_array($positions) || !$positions) {
                return null;
            }
            $hit = (bool) array_intersect(explode(' of ', $m[2]), $positions);
            return $m[1] === 'Positie' ? $hit : !$hit;
        }
        if (preg_match('/^(Kaarttype|Geen kaarttype): (.+)$/u', $text, $m)) {
            $type = self::cardTypeMatch(explode(' of ', $m[2]), $card);
            if ($type === null) {
                return null;
            }
            return $m[1] === 'Kaarttype' ? $type : !$type;
        }
        if ($text === 'PlayStyles totaal' || str_starts_with($text, 'Aantal posities')) {
            return null;
        }

        return null; // onbekende eis: niet beoordelen
    }

    private static function value(string $label, array $card): ?int
    {
        if ($label === 'Aantal posities') {
            return isset($card['positions']) && is_array($card['positions']) ? count($card['positions']) : null;
        }
        if ($label === 'PlayStyles totaal') {
            return isset($card['playstyles'], $card['playstyles_plus']) ? (int) $card['playstyles'] + (int) $card['playstyles_plus'] : null;
        }
        $field = self::FIELDS[$label] ?? null;
        if ($field === null || !isset($card[$field])) {
            return null;
        }
        return (int) $card[$field];
    }

    private static function compare(?int $value, string $scope, int $limit): ?bool
    {
        if ($value === null) {
            return null;
        }
        return $scope === 'max' ? $value <= $limit : $value >= $limit;
    }

    /**
     * Heeft de kaart een van deze kaarttypes? null als het kaarttype onbekend is.
     * "Base Icon" / "Base Hero" herkennen we ook aan de kaartstijl.
     */
    private static function cardTypeMatch(array $types, array $card): ?bool
    {
        $name = mb_strtolower(trim((string) ($card['card_type'] ?? '')));
        $style = $card['card_style'] ?? null;   // 'icon', 'hero', 'evo', ... (CardStyle)
        foreach ($types as $type) {
            $type = mb_strtolower(trim($type));
            if ($name !== '' && $name === $type) {
                return true;
            }
            if (($type === 'base icon' && $style === 'icon' && !str_contains($name, ' ')) || ($type === 'base hero' && $style === 'hero' && !str_contains($name, ' '))) {
                return true;
            }
        }
        if ($name === '' && $style === null) {
            return null;
        }
        return false;
    }
}
