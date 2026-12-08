<?php
require_once __DIR__ . '/_bootstrap.php';

// ---- gegevens voor het dashboard --------------------------------------
$players = PlayerRepository::all();
$ownPlayers = array_values(array_filter($players, static fn($p) => empty($p['is_loan'])));

$byRating = $players;
usort($byRating, static fn($a, $b) => (int) $b['overall_rating'] <=> (int) $a['overall_rating']);
$topPlayers = array_slice($byRating, 0, 6);
$topEleven = array_slice($byRating, 0, 11);
$avgTopEleven = $topEleven ? array_sum(array_map(static fn($p) => (int) $p['overall_rating'], $topEleven)) / count($topEleven) : null;
$starters = count(array_filter($players, static fn($p) => !empty($p['always_starter'])));

$eaEvolutions = EaEvolutionRepository::all();
$liveEvos = array_values(array_filter($eaEvolutions, static fn($e) => (int) $e['is_active'] === 1));
$availableEvos = array_values(array_filter($eaEvolutions, static fn($e) => (int) $e['is_active'] === 0 && !$e['done']));

// Beschikbare evo's waar je minstens één (geïmporteerde) speler voor hebt.
$eaIds = [];
foreach ($players as $player) {
    if (!empty($player['ea_item_id'])) {
        $eaIds[(string) $player['ea_item_id']] = true;
    }
}
$eligibleBySlot = $eaEvolutions ? EaEvolutionRepository::eligibleBySlot() : [];
$evosWithPlayers = array_values(array_filter($availableEvos, static function ($evo) use ($eligibleBySlot, $eaIds) {
    foreach ($eligibleBySlot[(int) $evo['slot_id']] ?? [] as $itemId) {
        if (isset($eaIds[$itemId])) {
            return true;
        }
    }
    return false;
}));

// Live evo's die binnen 3 dagen aflopen.
$endingSoon = array_values(array_filter($liveEvos, static fn($e) => $e['ends_at'] && strtotime($e['ends_at']) - time() < 3 * 86400 && strtotime($e['ends_at']) > time()));

$objectiveGroups = EaDataRepository::objectiveGroups();
$claimable = array_values(array_filter($objectiveGroups, static fn($g) => $g['status'] === 'claimable'));
$inProgress = array_values(array_filter($objectiveGroups, static fn($g) => $g['status'] === 'in_progress'));

$squads = EaDataRepository::squads();
$activeSquad = null;
foreach ($squads as $squad) {
    if ((int) $squad['is_active'] === 1) {
        $activeSquad = $squad;
        break;
    }
}
$activeSquad ??= $squads[0] ?? null;

// Het mini-veld in de hero toont de actieve squad uit EA, met de rating van elke kaart
// zoals hij in je club staat (zonder eigen geplande evo's).
$heroSlots = [];
if ($activeSquad) {
    $playersByEaId = [];
    foreach ($players as $player) {
        if (!empty($player['ea_item_id'])) {
            $playersByEaId[(string) $player['ea_item_id']] = $player;
        }
    }
    foreach (SquadAnalysis::placements($activeSquad, $playersByEaId) as $starter) {
        $player = $starter['player'];
        $heroSlots[] = [
            'x' => $starter['x'],
            'y' => $starter['y'],
            'position' => (string) ($starter['position'] ?? '?'),
            'rating' => $player ? (int) $player['base']['overall_rating'] : null,
            'name' => $player ? $player['name'] : 'kaart niet in de app',
        ];
    }
}

// Laatste scan: de meest recente van alle onderdelen.
$scanTimes = array_filter([
    EaEvolutionRepository::lastScannedAt(),
    EaDataRepository::lastScannedAt('squads'),
    EaDataRepository::lastScannedAt('objectives'),
    ...array_map(static fn($p) => $p['last_scanned_at'] ?? null, $players),
]);
$lastScan = $scanTimes ? max(array_map(static fn($t) => strtotime((string) $t) ?: 0, $scanTimes)) : null;
$scanIsOld = $lastScan !== null && time() - $lastScan > 2 * 86400;

$statLabels = ['pace' => 'PAC', 'shooting' => 'SHO', 'passing' => 'PAS', 'dribbling' => 'DRI', 'defending' => 'DEF', 'physical' => 'PHY'];

$pageTitle = 'Home';
$hideTitle = true;
require __DIR__ . '/partials/header.php';
?>

<section class="hero">
    <div class="hero-text">
        <span class="eyebrow">EA FC Ultimate Team</span>
        <h1 class="hero-title">Haal het maximale<br>uit je <span>club</span></h1>
        <p class="hero-lead">Scan je club, zie welke evolutions en objectives klaarliggen, en laat de optimizer je sterkste elftal opstellen.</p>
        <div class="hero-actions">
            <?php if ($players): ?>
                <a class="btn btn-primary btn-large" href="<?= url('/optimize.php') ?>">Bereken beste opstelling &rarr;</a>
                <a class="btn btn-large" href="<?= url('/club.php') ?>">Club opnieuw scannen</a>
            <?php else: ?>
                <a class="btn btn-primary btn-large" href="<?= url('/club.php') ?>">Scan mijn club &rarr;</a>
                <a class="btn btn-large" href="<?= url('/player_form.php') ?>">Zelf een speler toevoegen</a>
            <?php endif; ?>
        </div>
        <p class="hero-meta">
            <?php if ($lastScan): ?>
                <span class="status-dot <?= $scanIsOld ? 'is-warn' : 'is-ok' ?>"></span>
                Laatste scan <strong><?= h(time_ago(date('Y-m-d H:i:s', $lastScan))) ?></strong>
                <?php if ($scanIsOld): ?>&middot; tijd voor een nieuwe scan<?php endif; ?>
            <?php else: ?>
                <span class="status-dot"></span> Nog niet gescand
            <?php endif; ?>
        </p>
    </div>

    <div class="hero-pitch">
        <?php if ($heroSlots): ?>
            <a class="mini-pitch" href="<?= url('/squads.php') ?>?squad=<?= (int) $activeSquad['squad_id'] ?>"
               aria-label="Actieve squad <?= h($activeSquad['name']) ?> bekijken">
                <?php foreach ($heroSlots as $i => $slot): ?>
                    <span class="mini-slot<?= $slot['rating'] === null ? ' is-empty' : '' ?>"
                          style="left: <?= (float) $slot['x'] ?>%; top: <?= (float) $slot['y'] ?>%; animation-delay: <?= $i * 60 ?>ms"
                          title="<?= h($slot['position'] . ' · ' . $slot['name']) ?>">
                        <b><?= $slot['rating'] ?? h($slot['position']) ?></b>
                        <small><?= h($slot['position']) ?></small>
                    </span>
                <?php endforeach; ?>
            </a>
            <p class="mini-pitch-caption">
                <strong><?= h($activeSquad['name']) ?></strong>
                <span><?= h((string) $activeSquad['formation']) ?> &middot; <?= (int) $activeSquad['rating'] ?> OVR &middot; <?= (int) $activeSquad['chemistry'] ?> chem</span>
            </p>
        <?php else: ?>
            <div class="mini-pitch" aria-hidden="true">
                <?php
                // Nog geen squad uit EA: decoratieve 4-3-3, gevuld met je beste spelers als die er zijn.
                $demoSlots = [
                    ['ST', 50, 14], ['LW', 20, 22], ['RW', 80, 22],
                    ['CM', 30, 44], ['CM', 50, 50], ['CM', 70, 44],
                    ['LB', 16, 70], ['CB', 38, 76], ['CB', 62, 76], ['RB', 84, 70],
                    ['GK', 50, 92],
                ];
                ?>
                <?php foreach ($demoSlots as $i => [$pos, $x, $y]): ?>
                    <span class="mini-slot" style="left: <?= $x ?>%; top: <?= $y ?>%; animation-delay: <?= $i * 60 ?>ms">
                        <b><?= isset($topEleven[$i]) ? (int) $topEleven[$i]['overall_rating'] : $pos ?></b>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="kpi-grid" aria-label="Overzicht">
    <a class="kpi" href="<?= url('/players.php') ?>">
        <span class="kpi-label">Spelers</span>
        <strong class="kpi-value"><?= count($players) ?></strong>
        <span class="kpi-sub"><?= count($ownPlayers) ?> eigen<?= count($players) > count($ownPlayers) ? ' &middot; ' . (count($players) - count($ownPlayers)) . ' leen' : '' ?></span>
    </a>
    <a class="kpi" href="<?= url('/optimize.php') ?>">
        <span class="kpi-label">Gem. OVR top 11</span>
        <strong class="kpi-value"><?= $avgTopEleven !== null ? number_format($avgTopEleven, 1, ',', '') : '–' ?></strong>
        <span class="kpi-sub"><?= $starters ? $starters . ' altijd in de basis' : 'op kaartrating' ?></span>
    </a>
    <a class="kpi kpi-evo" href="<?= url('/evolutions.php') ?>#live">
        <span class="kpi-label">Evolutions live</span>
        <strong class="kpi-value"><?= count($liveEvos) ?></strong>
        <span class="kpi-sub"><?= count($evosWithPlayers) ?> beschikbaar voor je spelers</span>
    </a>
    <a class="kpi kpi-accent" href="<?= url('/objectives.php') ?>">
        <span class="kpi-label">Objectives te claimen</span>
        <strong class="kpi-value"><?= count($claimable) ?></strong>
        <span class="kpi-sub"><?= count($inProgress) ?> nog bezig</span>
    </a>
</section>

<div class="home-grid">
    <section class="card">
        <header class="card-head">
            <h2>Actie nodig</h2>
        </header>
        <?php
        $actions = [];
        if (!$players) {
            $actions[] = ['tone' => 'accent', 'title' => 'Scan je club', 'text' => 'Haal je spelers, evolutions, squads en objectives op uit EA.', 'href' => url('/club.php'), 'cta' => 'Scannen'];
        }
        if ($scanIsOld) {
            $actions[] = ['tone' => 'warn', 'title' => 'Je gegevens zijn verouderd', 'text' => 'De laatste scan is ' . time_ago(date('Y-m-d H:i:s', $lastScan)) . '. Scan opnieuw voor de actuele stand.', 'href' => url('/club.php'), 'cta' => 'Scannen'];
        }
        foreach (array_slice($claimable, 0, 3) as $group) {
            $actions[] = ['tone' => 'accent', 'title' => $group['title'], 'text' => 'Objective klaar om te claimen in EA (' . (int) $group['tasks_done'] . '/' . (int) $group['tasks_total'] . ' taken).', 'href' => url('/objectives.php'), 'cta' => 'Bekijk'];
        }
        if (count($claimable) > 3) {
            $actions[] = ['tone' => 'accent', 'title' => 'Nog ' . (count($claimable) - 3) . ' objectives te claimen', 'text' => 'Bekijk ze allemaal op de objectives-pagina.', 'href' => url('/objectives.php'), 'cta' => 'Bekijk'];
        }
        foreach ($endingSoon as $evo) {
            $actions[] = ['tone' => 'warn', 'title' => $evo['name'], 'text' => 'Live evolution loopt af: ' . until_text($evo['ends_at']) . ' (level ' . (int) ($evo['current_level'] ?? 0) . ' van ' . (int) $evo['total_levels'] . ').', 'href' => url('/evolutions.php') . '#live', 'cta' => 'Bekijk'];
        }
        if ($evosWithPlayers && !$liveEvos) {
            $actions[] = ['tone' => 'evo', 'title' => count($evosWithPlayers) . ' evolutions voor je spelers', 'text' => 'Er loopt nu geen evolution, maar je hebt spelers die er een kunnen starten.', 'href' => url('/evolutions.php') . '#beschikbaar', 'cta' => 'Kies'];
        }
        ?>
        <?php if (!$actions): ?>
            <div class="all-clear">
                <span class="all-clear-icon">&#10003;</span>
                <div>
                    <strong>Alles bijgewerkt</strong>
                    <p class="hint">Geen objectives om te claimen en geen evolutions die bijna aflopen.</p>
                </div>
            </div>
        <?php else: ?>
            <ul class="action-list">
                <?php foreach ($actions as $action): ?>
                    <li class="action action-<?= h($action['tone']) ?>">
                        <span class="action-bar"></span>
                        <div class="action-text">
                            <strong><?= h($action['title']) ?></strong>
                            <span><?= h($action['text']) ?></span>
                        </div>
                        <a class="btn btn-small" href="<?= h($action['href']) ?>"><?= h($action['cta']) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card">
        <header class="card-head">
            <h2>Actieve squad</h2>
            <?php if ($squads): ?><a class="card-link" href="<?= url('/squads.php') ?>">Alle squads (<?= count($squads) ?>) &rarr;</a><?php endif; ?>
        </header>
        <?php if (!$activeSquad): ?>
            <p class="hint">Nog geen squads uit EA. <a href="<?= url('/club.php') ?>">Scan je club</a> om je squads te vergelijken met wat de optimizer zou kiezen.</p>
        <?php else: ?>
            <div class="squad-hero">
                <div>
                    <strong class="squad-hero-name"><?= h($activeSquad['name']) ?></strong>
                    <span class="dim"><?= h((string) $activeSquad['formation']) ?></span>
                </div>
                <div class="squad-hero-stats">
                    <div><strong><?= (int) $activeSquad['rating'] ?></strong><span>rating</span></div>
                    <div><strong><?= (int) $activeSquad['chemistry'] ?><small>/33</small></strong><span>chemistry</span></div>
                </div>
            </div>
            <div class="chem-bar" title="Chemistry <?= (int) $activeSquad['chemistry'] ?>/33"><span style="width: <?= round(min(33, (int) $activeSquad['chemistry']) / 33 * 100) ?>%"></span></div>
            <a class="btn btn-small" href="<?= url('/squads.php') ?>?squad=<?= (int) $activeSquad['squad_id'] ?>">Vergelijk met de beste opstelling &rarr;</a>
        <?php endif; ?>
    </section>
</div>

<?php if ($topPlayers): ?>
    <section class="home-section">
        <header class="card-head">
            <h2>Je sterkste spelers</h2>
            <a class="card-link" href="<?= url('/players.php') ?>">Alle spelers &rarr;</a>
        </header>
        <div class="player-cards">
            <?php foreach ($topPlayers as $player): ?>
                <button type="button" class="card-button" data-open="speler-<?= (int) $player['id'] ?>" aria-label="Meer over <?= h($player['name']) ?>">
                    <?php $cardLarge = false; require __DIR__ . '/partials/player_card.php'; ?>
                </button>
            <?php endforeach; ?>
        </div>
    </section>

    <?php foreach ($topPlayers as $player): ?>
        <?php
        $cardStyle = CardStyle::for($player);
        $details = array_filter([
            'Competitie' => $player['league'],
            'Club' => $player['club'],
            'Land' => $player['nation'],
            'Kaartsoort' => $cardStyle['label'],
        ], static fn($v) => $v !== null && $v !== '');
        ?>
        <dialog class="player-modal" id="speler-<?= (int) $player['id'] ?>" aria-label="<?= h($player['name']) ?>">
            <button type="button" class="modal-close" data-close aria-label="Sluiten">&times;</button>
            <div class="player-modal-body">
                <div class="player-modal-card">
                    <?php $cardLarge = true; require __DIR__ . '/partials/player_card.php'; ?>
                </div>
                <div class="player-modal-info">
                    <h2><?= h($player['name']) ?></h2>
                    <div class="player-modal-badges">
                        <?php foreach ($player['positions'] as $code): ?>
                            <?php $isEvo = in_array($code, $player['evo_positions'], true); ?>
                            <span class="badge <?= $code === $player['primary_position'] ? 'badge-primary' : ($isEvo ? 'badge-evo' : '') ?>"
                                  title="<?= h(PositionCompatibility::LABELS[$code] ?? $code) ?>"><?= h($code) ?></span>
                        <?php endforeach; ?>
                        <?php if (!empty($player['always_starter'])): ?><span class="badge badge-starter">&starf; altijd in de basis</span><?php endif; ?>
                        <?php if (!empty($player['is_loan'])): ?><span class="badge">leenspeler</span><?php endif; ?>
                    </div>

                    <dl class="detail-list">
                        <?php foreach ($details as $label => $value): ?>
                            <div><dt><?= h($label) ?></dt><dd><?= h((string) $value) ?></dd></div>
                        <?php endforeach; ?>
                        <?php if (!empty($player['ea_evolved'])): ?>
                            <div><dt>EA-evolution</dt><dd><?= (int) $player['ea_base_rating'] ?> &rarr; <?= (int) $player['base']['overall_rating'] ?> OVR</dd></div>
                        <?php endif; ?>
                        <?php if (!empty($player['gk_rating'])): ?>
                            <div><dt>Keeper-rating</dt><dd><?= (int) $player['gk_rating'] ?></dd></div>
                        <?php endif; ?>
                    </dl>

                    <div class="stat-bars">
                        <?php foreach ($statLabels as $stat => $label): ?>
                            <?php $value = (int) $player[$stat]; $boost = (int) ($player['boosts'][$stat] ?? 0); ?>
                            <div class="stat-bar-row">
                                <span class="stat-bar-label"><?= $label ?></span>
                                <span class="stat-bar"><span class="<?= $boost ? 'is-boosted' : ($value >= 85 ? 'stat-elite' : ($value >= 75 ? 'stat-good' : ($value >= 65 ? 'stat-ok' : 'stat-low'))) ?>" style="width: <?= $value ?>%"></span></span>
                                <strong class="<?= $boost ? 'stat-boosted' : '' ?>"><?= $value ?><?php if ($boost): ?><small><?= sprintf('%+d', $boost) ?></small><?php endif; ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($player['evolutions']): ?>
                        <p class="hint">Geplande evolutions: <?php require __DIR__ . '/partials/evo_badges.php'; ?></p>
                    <?php endif; ?>
                    <?php if (!empty($player['notes'])): ?>
                        <p class="hint">Notitie: <?= h($player['notes']) ?></p>
                    <?php endif; ?>

                    <div class="form-actions">
                        <a class="btn btn-primary btn-small" href="<?= url('/player_form.php') ?>?id=<?= (int) $player['id'] ?>">Speler bewerken</a>
                        <?php if (!empty($player['ea_item_id'])): ?>
                            <a class="btn btn-small" href="<?= url('/evolutions.php') ?>?speler=<?= rawurlencode($player['name']) ?>#speler-zoeken">Mogelijke evolutions</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </dialog>
    <?php endforeach; ?>

    <script>
    (function () {
        document.querySelectorAll('[data-open]').forEach((button) => {
            const dialog = document.getElementById(button.dataset.open);
            if (!dialog || typeof dialog.showModal !== 'function') return;
            button.addEventListener('click', () => dialog.showModal());
        });
        document.querySelectorAll('.player-modal').forEach((dialog) => {
            // Klik op de donkere achtergrond of het kruisje sluit de weergave.
            dialog.addEventListener('click', (event) => {
                if (event.target === dialog || event.target.closest('[data-close]')) dialog.close();
            });
        });
    })();
    </script>
<?php endif; ?>

<section class="home-section">
    <header class="card-head"><h2>Zo werkt het</h2></header>
    <ol class="steps">
        <li class="step">
            <span class="step-nr">1</span>
            <strong>Scannen</strong>
            <p>Open de EA webapp via de scanner en lees in één keer je spelers, evolutions, squads en objectives in.</p>
            <a href="<?= url('/club.php') ?>">Naar club scannen &rarr;</a>
        </li>
        <li class="step">
            <span class="step-nr">2</span>
            <strong>Controleren</strong>
            <p>Zie wat er nieuw of veranderd is, zet spelers op "altijd in de basis" en plan evolutions.</p>
            <a href="<?= url('/players.php') ?>">Naar spelers &rarr;</a>
        </li>
        <li class="step">
            <span class="step-nr">3</span>
            <strong>Opstellen</strong>
            <p>De optimizer zoekt per formatie de beste verdeling over de posities en stelt rollen voor.</p>
            <a href="<?= url('/optimize.php') ?>">Naar opstelling &rarr;</a>
        </li>
    </ol>
</section>

<?php require __DIR__ . '/partials/footer.php'; ?>
