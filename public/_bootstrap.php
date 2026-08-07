<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/PlayerRepository.php';
require_once __DIR__ . '/../src/PositionCompatibility.php';
require_once __DIR__ . '/../src/Formations.php';
require_once __DIR__ . '/../src/Optimizer.php';
require_once __DIR__ . '/../src/AiAdvisor.php';

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}
