<?php
declare(strict_types=1);

/**
 * Bepaalt welk kaartontwerp een speler krijgt (brons/zilver/goud, Icon, Hero,
 * Evolution of een speciale kaart) en het label dat erbij hoort.
 *
 * Gebruikt de kaartsoort uit de EA-scan (card_rarity = EA's rareflag, card_type =
 * EA's naam). Zolang die er nog niet is (oudere scan) wordt het afgeleid uit club
 * ("ICON"/"HERO"), EA-evo en rating.
 */
final class CardStyle
{
    private const ICON_FLAG = 12;

    /** Namen voor rareflags die EA al jaren gebruikt, als de scan zelf geen leesbare naam had. */
    private const KNOWN_TYPES = [3 => 'Team of the Week'];

    /** @return array{key: string, label: string, rare: bool, hue: int|null} */
    public static function for(array $player): array
    {
        $flag = isset($player['card_rarity']) && $player['card_rarity'] !== null ? (int) $player['card_rarity'] : null;
        $type = self::readableType($player['card_type'] ?? null) ?? (self::KNOWN_TYPES[$flag] ?? '');
        $club = mb_strtoupper(trim((string) ($player['club'] ?? '')));

        if ($flag === self::ICON_FLAG || $club === 'ICON') {
            return self::style('icon', $type ?: 'Icon');
        }
        if ($club === 'HERO' || stripos($type, 'hero') !== false) {
            return self::style('hero', $type ?: 'Hero');
        }
        if (!empty($player['ea_evolved'])) {
            return self::style('evo', 'Evolution');
        }
        if ($flag !== null && $flag > 1) {
            $label = $type ?: 'Special';
            return self::style('special', $label, false, (int) (crc32(mb_strtolower($label)) % 360));
        }

        $rating = (int) ($player['ea_base_rating'] ?? $player['base']['overall_rating'] ?? $player['overall_rating'] ?? 0);
        // Engelse namen, net als EA's eigen kaartnamen (Icon, Hero, Team of the Week).
        [$key, $label] = match (true) {
            $rating >= 75 => ['gold', 'Gold'],
            $rating >= 65 => ['silver', 'Silver'],
            default => ['bronze', 'Bronze'],
        };
        $rare = $flag === 1;

        return self::style($key, $label . ($rare ? ' Rare' : ''), $rare);
    }

    /** Kaartsoortnaam alleen als het leesbare tekst is (oudere scans konden versleutelde namen bevatten). */
    private static function readableType(?string $value): ?string
    {
        $value = trim((string) $value);
        return preg_match("/^[\\p{L}\\p{N}][\\p{L}\\p{N} &'’.,:!+\\-\\/()]{1,59}$/u", $value) ? $value : null;
    }

    /** @return array{key: string, label: string, rare: bool, hue: int|null} */
    private static function style(string $key, string $label, bool $rare = false, ?int $hue = null): array
    {
        return ['key' => $key, 'label' => $label, 'rare' => $rare, 'hue' => $hue];
    }
}
