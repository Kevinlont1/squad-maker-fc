<?php
/**
 * @var string $pageTitle
 * @var bool|null $hideTitle  true = geen <h1> (bv. op home, die heeft een eigen hero)
 * @var string|null $pageSubtitle  optionele regel onder de titel
 */
$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
$navItems = [
    'index.php' => 'Home',
    'players.php' => 'Spelers',
    'squads.php' => 'Squads',
    'objectives.php' => 'Objectives',
    'evolutions.php' => 'Evolutions',
    'optimize.php' => 'Opstelling',
];
$navAliases = ['player_form.php' => 'players.php', 'evolution_form.php' => 'evolutions.php', 'evolution_ea.php' => 'evolutions.php', 'evo_chain.php' => 'evolutions.php'];
$activeScript = $navAliases[$currentScript] ?? $currentScript;
$pageSlug = preg_replace('/[^a-z0-9_-]/', '', pathinfo($currentScript, PATHINFO_FILENAME));
?>
<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <title><?= h($pageTitle) ?> · Squad Maker FC</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="<?= url('/assets/css/style.css') ?>?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Cpath d='M16 2 4 6v9c0 7.5 5.1 13 12 15 6.9-2 12-7.5 12-15V6z' fill='%2322c55e'/%3E%3Cpath d='M16 9l2 4.5 4.8.4-3.7 3.1 1.2 4.7L16 19.2l-4.3 2.5 1.2-4.7-3.7-3.1 4.8-.4z' fill='%2306140b'/%3E%3C/svg%3E">
</head>
<body class="page-<?= h($pageSlug) ?>">
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="<?= url('/index.php') ?>" aria-label="Squad Maker FC, naar home">
            <svg class="brand-mark" viewBox="0 0 32 32" aria-hidden="true">
                <path d="M16 2 4 6v9c0 7.5 5.1 13 12 15 6.9-2 12-7.5 12-15V6z" fill="currentColor"/>
                <path d="M16 9l2 4.5 4.8.4-3.7 3.1 1.2 4.7L16 19.2l-4.3 2.5 1.2-4.7-3.7-3.1 4.8-.4z" fill="#06140b"/>
            </svg>
            <span class="brand-text">Squad Maker <span>FC</span></span>
        </a>
        <nav class="nav" aria-label="Hoofdmenu">
            <?php foreach ($navItems as $script => $label): ?>
                <a href="<?= url('/' . $script) ?>" class="<?= $script === $activeScript ? 'is-active' : '' ?>"<?= $script === $activeScript ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <a class="btn btn-primary btn-small topbar-cta <?= $activeScript === 'club.php' ? 'is-active' : '' ?>" href="<?= url('/club.php') ?>">
            <svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M10 3a7 7 0 1 0 6.7 9h-2.2A5 5 0 1 1 13.5 6.5L11 9h6V3l-2.1 2.1A7 7 0 0 0 10 3z"/></svg>
            Club scannen
        </a>
    </div>
</header>
<main class="page">
    <?php if (empty($hideTitle)): ?>
        <div class="page-head">
            <h1><?= h($pageTitle) ?></h1>
            <?php if (!empty($pageSubtitle)): ?><p class="page-subtitle"><?= h($pageSubtitle) ?></p><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php foreach (take_flashes() as $flashMessage): ?>
        <p class="<?= $flashMessage['type'] === 'error' ? 'error' : 'flash' ?>"><?= nl2br(h($flashMessage['message'])) ?></p>
    <?php endforeach; ?>
