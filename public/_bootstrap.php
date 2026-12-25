<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/PlayerRepository.php';
require_once __DIR__ . '/../src/EvolutionRepository.php';
require_once __DIR__ . '/../src/PositionCompatibility.php';
require_once __DIR__ . '/../src/Formations.php';
require_once __DIR__ . '/../src/Optimizer.php';
require_once __DIR__ . '/../src/AiAdvisor.php';
require_once __DIR__ . '/../src/Migrator.php';
require_once __DIR__ . '/../src/ClubImport.php';
require_once __DIR__ . '/../src/EaEvolutionRepository.php';
require_once __DIR__ . '/../src/EvolutionHistory.php';
require_once __DIR__ . '/../src/EaDataRepository.php';
require_once __DIR__ . '/../src/SquadAnalysis.php';
require_once __DIR__ . '/../src/ScannerRunner.php';
require_once __DIR__ . '/../src/CardStyle.php';
require_once __DIR__ . '/../src/Chemistry.php';
require_once __DIR__ . '/../src/ChemistryOptimizer.php';
require_once __DIR__ . '/../src/EvoChain.php';
require_once __DIR__ . '/../src/ObjectiveRequirements.php';

// Database altijd up-to-date houden (voert alleen nog niet uitgevoerde migraties uit).
Migrator::run();

session_start();

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/** "zojuist", "5 minuten geleden", "3 dagen geleden". */
function time_ago(string $dateTime): string
{
    $seconds = time() - (strtotime($dateTime) ?: time());
    return match (true) {
        $seconds < 90 => 'zojuist',
        $seconds < 3600 => round($seconds / 60) . ' minuten geleden',
        $seconds < 7200 => '1 uur geleden',
        $seconds < 86400 => round($seconds / 3600) . ' uur geleden',
        $seconds < 172800 => '1 dag geleden',
        default => round($seconds / 86400) . ' dagen geleden',
    };
}

/** "nog 9 dagen", "nog 5 uur", "verlopen" (optioneel met eigen voorvoegsel i.p.v. "nog "). */
function until_text(string $dateTime, string $prefix = 'nog '): string
{
    $seconds = (strtotime($dateTime) ?: time()) - time();
    return match (true) {
        $seconds <= 0 => 'verlopen',
        $seconds < 3600 => $prefix . max(1, (int) round($seconds / 60)) . ' min',
        $seconds < 172800 => $prefix . (int) round($seconds / 3600) . ' uur',
        default => $prefix . (int) floor($seconds / 86400) . ' dagen',
    };
}

/** Melding voor de volgende pagina (type: ok | error). */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** @return array<int, array{type: string, message: string}> */
function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/** CSRF-token voor formulieren die iets wijzigen of de scanner starten. */
function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function require_csrf(): void
{
    if (!hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Je sessie is verlopen. Ga terug en probeer het opnieuw.');
    }
}

/**
 * Basis-URL van de app (bv. "" op de webroot, of "/github-prive/squad-maker-fc/public"
 * als de DocumentRoot hoger in de boom staat). Zo blijven links/redirects werken
 * ongeacht waar deze map onder de DocumentRoot hangt.
 */
if (!defined('BASE_PATH')) {
    define('BASE_PATH', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/'));
}

function url(string $path): string
{
    return BASE_PATH . $path;
}
