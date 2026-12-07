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
