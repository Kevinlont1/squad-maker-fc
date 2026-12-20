<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

/**
 * Squads, objectives en seizoen uit EA (uit de club-scan). Deze gegevens zijn
 * van EA, dus ze worden bij elke import in z'n geheel vervangen.
 */
final class EaDataRepository
{
    // ---- squads ---------------------------------------------------------

    /** @return array[] squads, actieve eerst, met gedecodeerde opstelling */
    public static function squads(): array
    {
        $rows = Database::connection()->query('SELECT * FROM ea_squads ORDER BY sort_order')->fetchAll();
        foreach ($rows as &$row) {
            foreach (['starters', 'subs', 'reserves'] as $field) {
                $row[$field] = json_decode((string) $row[$field], true) ?: [];
            }
            $row['manager'] = json_decode((string) ($row['manager'] ?? ''), true) ?: null;
        }
        return $rows;
    }

    public static function replaceSquads(array $squads): void
    {
        $pdo = Database::connection();
        $pdo->exec('DELETE FROM ea_squads');
        $stmt = $pdo->prepare(
            'INSERT INTO ea_squads (squad_id, name, is_active, formation, formation_code, rating, chemistry, captain_ea_item_id, manager, starters, subs, reserves, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach (array_values($squads) as $index => $squad) {
            if (!isset($squad['ea_squad_id']) || !is_int($squad['ea_squad_id'])) {
                continue;
            }
            $starters = array_values(array_filter($squad['starters'] ?? [], 'is_array'));
            $stmt->execute([
                $squad['ea_squad_id'],
                mb_substr((string) ($squad['name'] ?? ''), 0, 100),
                !empty($squad['is_active']) ? 1 : 0,
                $squad['formation'] ?? null,
                $squad['formation_code'] ?? null,
                self::intOrNull($squad['rating'] ?? null),
                self::intOrNull($squad['chemistry'] ?? null),
                self::digitsOrNull($squad['captain_ea_item_id'] ?? null),
                self::managerJson($squad['manager'] ?? null),
                json_encode($starters),
                json_encode(array_values(array_filter($squad['subs'] ?? [], [self::class, 'digitsOrNull']))),
                json_encode(array_values(array_filter($squad['reserves'] ?? [], [self::class, 'digitsOrNull']))),
                $index,
            ]);
        }
    }

    /** Manager uit de scan, alleen met tekstvelden die we kennen. */
    private static function managerJson(mixed $manager): ?string
    {
        if (!is_array($manager)) {
            return null;
        }
        $clean = [];
        foreach (['name', 'nation', 'league'] as $field) {
            $value = $manager[$field] ?? null;
            $clean[$field] = is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 100) : null;
        }
        $clean['ea_item_id'] = self::digitsOrNull($manager['ea_item_id'] ?? null);
        return $clean['nation'] || $clean['league'] ? json_encode($clean) : null;
    }

    /** Manager van de actieve EA-squad (of de eerste), of null. */
    public static function activeManager(): ?array
    {
        $squads = self::squads();
        foreach ($squads as $squad) {
            if (!empty($squad['is_active'])) {
                return $squad['manager'];
            }
        }
        return $squads[0]['manager'] ?? null;
    }

    // ---- objectives -----------------------------------------------------

    /** @return array[] objective-groepen in volgorde van de scan (te claimen eerst) */
    public static function objectiveGroups(): array
    {
        $rows = Database::connection()->query('SELECT * FROM ea_objective_groups ORDER BY sort_order')->fetchAll();
        foreach ($rows as &$row) {
            $row['tasks'] = json_decode((string) $row['tasks'], true) ?: [];
        }
        return $rows;
    }

    public static function season(): ?array
    {
        return self::state('season') ? json_decode((string) self::state('season'), true) : null;
    }

    public static function replaceObjectives(array $objectives): void
    {
        $pdo = Database::connection();
        $pdo->exec('DELETE FROM ea_objective_groups');
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO ea_objective_groups (group_id, source, category, title, subtitle, status, ends_at, repeatable, tasks_done, tasks_total, tasks, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statuses = ['claimable', 'in_progress', 'not_started', 'upcoming', 'claimed', 'expired'];
        foreach (array_values($objectives['groups'] ?? []) as $index => $group) {
            if (empty($group['ea_group_id']) || !in_array($group['status'] ?? '', $statuses, true)) {
                continue;
            }
            $stmt->execute([
                mb_substr((string) $group['ea_group_id'], 0, 80),
                $group['source'] === 'fc' ? 'fc' : 'ut',
                $group['category'] ?? null,
                mb_substr((string) ($group['title'] ?? ''), 0, 200),
                $group['subtitle'] ?? null,
                $group['status'],
                self::toDateTime($group['ends_at'] ?? null),
                !empty($group['repeatable']) ? 1 : 0,
                (int) ($group['tasks_done'] ?? 0),
                (int) ($group['tasks_total'] ?? 0),
                json_encode(array_values($group['tasks'] ?? []), JSON_UNESCAPED_UNICODE),
                $index,
            ]);
        }
        self::setState('season', isset($objectives['season']) ? json_encode($objectives['season'], JSON_UNESCAPED_UNICODE) : null);
    }

    // ---- algemeen -------------------------------------------------------

    // ---- spelers buiten de club (SBC-opslag, niet toegewezen) -----------

    /** @return array[] gesorteerd op rating, met 'positions' als lijst */
    public static function extraPlayers(): array
    {
        $rows = Database::connection()->query('SELECT * FROM ea_extra_players ORDER BY overall_rating DESC, name')->fetchAll();
        foreach ($rows as &$row) {
            $row['positions'] = array_values(array_filter(explode(',', (string) $row['positions'])));
        }
        return $rows;
    }

    public static function replaceExtraPlayers(array $players): void
    {
        $pdo = Database::connection();
        $pdo->exec('DELETE FROM ea_extra_players');
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO ea_extra_players (ea_item_id, ea_definition_id, name, overall_rating, primary_position, positions,
                club, league, nation, card_rarity, card_type, location, in_club)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($players as $player) {
            $positions = array_values(array_intersect((array) ($player['positions'] ?? []), array_keys(PositionCompatibility::LABELS)));
            $rating = (int) ($player['overall_rating'] ?? 0);
            if (!ctype_digit((string) ($player['ea_item_id'] ?? '')) || trim((string) ($player['name'] ?? '')) === '' || $rating < 1 || $rating > 99 || !$positions) {
                continue;
            }
            $text = static fn($value, int $max) => is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
            $stmt->execute([
                (string) $player['ea_item_id'],
                self::digitsOrNull($player['ea_definition_id'] ?? null),
                mb_substr(trim((string) $player['name']), 0, 100),
                $rating,
                in_array($player['primary_position'] ?? null, $positions, true) ? $player['primary_position'] : $positions[0],
                implode(',', $positions),
                $text($player['club'] ?? null, 100),
                $text($player['league'] ?? null, 100),
                $text($player['nation'] ?? null, 100),
                is_int($player['card_rarity'] ?? null) ? $player['card_rarity'] : null,
                $text($player['card_type'] ?? null, 60),
                ($player['location'] ?? '') === 'unassigned' ? 'unassigned' : 'storage',
                !empty($player['in_club']) ? 1 : 0,
            ]);
        }
    }

    public static function lastScannedAt(string $section): ?string
    {
        return self::state("{$section}_scanned_at");
    }

    public static function markScanned(string $section, string $scannedAt): void
    {
        self::setState("{$section}_scanned_at", $scannedAt);
    }

    private static function state(string $name): ?string
    {
        $stmt = Database::connection()->prepare('SELECT value FROM app_state WHERE name = ?');
        $stmt->execute([$name]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : $value;
    }

    private static function setState(string $name, ?string $value): void
    {
        Database::connection()->prepare('REPLACE INTO app_state (name, value) VALUES (?, ?)')->execute([$name, $value]);
    }

    private static function toDateTime(?string $iso): ?string
    {
        $time = $iso ? strtotime($iso) : false;
        return $time ? date('Y-m-d H:i:s', $time) : null;
    }

    private static function intOrNull(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    public static function digitsOrNull(mixed $value): ?string
    {
        return $value !== null && ctype_digit((string) $value) ? (string) $value : null;
    }
}
