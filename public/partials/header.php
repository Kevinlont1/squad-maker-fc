<?php
/** @var string $pageTitle */
?>
<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($pageTitle) ?> · Squad Maker FC</title>
    <link rel="stylesheet" href="<?= url('/assets/css/style.css') ?>">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="<?= url('/index.php') ?>">Squad Maker <span>FC</span></a>
        <nav>
            <?php
            $currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
            $navItems = [
                'index.php' => 'Spelers',
                'squads.php' => 'Squads',
                'objectives.php' => 'Objectives',
                'evolutions.php' => 'Evolutions',
                'optimize.php' => 'Opstelling berekenen',
                'club.php' => 'Club scannen',
            ];
            $navAliases = ['player_form.php' => 'index.php', 'evolution_form.php' => 'evolutions.php', 'evolution_ea.php' => 'evolutions.php'];
            $activeScript = $navAliases[$currentScript] ?? $currentScript;
            ?>
            <?php foreach ($navItems as $script => $label): ?>
                <a href="<?= url('/' . $script) ?>" class="<?= $script === $activeScript ? 'is-active' : '' ?>"><?= h($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
</header>
<main class="page">
    <h1><?= h($pageTitle) ?></h1>
    <?php foreach (take_flashes() as $flashMessage): ?>
        <p class="<?= $flashMessage['type'] === 'error' ? 'error' : 'flash' ?>"><?= nl2br(h($flashMessage['message'])) ?></p>
    <?php endforeach; ?>
