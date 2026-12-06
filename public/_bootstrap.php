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

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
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
