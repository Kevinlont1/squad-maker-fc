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
            <a href="<?= url('/index.php') ?>">Spelers</a>
            <a href="<?= url('/player_form.php') ?>">+ Nieuwe speler</a>
            <a href="<?= url('/evolutions.php') ?>">Evolutions</a>
            <a href="<?= url('/optimize.php') ?>">Opstelling berekenen</a>
        </nav>
    </div>
</header>
<main class="page">
    <h1><?= h($pageTitle) ?></h1>
