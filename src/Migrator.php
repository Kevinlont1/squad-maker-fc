<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

/**
 * Houdt het databaseschema automatisch bij. Bij elke request wordt gekeken of
 * er migraties in database/migrations/ staan die nog niet zijn uitgevoerd; die
 * worden dan op volgorde toegepast. database/schema.sql (het basisschema) gaat
 * altijd eerst en is veilig om opnieuw te draaien (IF NOT EXISTS).
 */
final class Migrator
{
    private const SCHEMA = __DIR__ . '/../database/schema.sql';
    private const MIGRATIONS_DIR = __DIR__ . '/../database/migrations';

    public static function run(): void
    {
        $pdo = Database::connection();
        $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            name VARCHAR(100) PRIMARY KEY,
            applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

        $applied = array_flip($pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN));

        foreach (self::pending($applied) as $name => $file) {
            foreach (self::statements((string) file_get_contents($file)) as $sql) {
                $pdo->exec($sql);
            }
            $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
        }
    }

    /** @return array<string, string> naam => pad, in uitvoervolgorde */
    private static function pending(array $applied): array
    {
        $files = ['000_schema' => self::SCHEMA];
        $migrations = glob(self::MIGRATIONS_DIR . '/*.sql') ?: [];
        sort($migrations);
        foreach ($migrations as $file) {
            $files[basename($file, '.sql')] = $file;
        }

        return array_diff_key($files, $applied);
    }

    /** Splitst een SQL-bestand in losse statements (commentaarregels eruit). */
    private static function statements(string $sql): array
    {
        $lines = array_filter(
            preg_split('/\R/', $sql),
            static fn($line) => !str_starts_with(ltrim($line), '--')
        );

        return array_values(array_filter(
            array_map('trim', explode(';', implode("\n", $lines))),
            static fn($statement) => $statement !== ''
        ));
    }
}
