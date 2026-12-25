<?php
require_once __DIR__ . '/_bootstrap.php';

$planned = EvolutionRepository::all();
$eaEvolutions = EaEvolutionRepository::all();
$eligibleBySlot = EaEvolutionRepository::eligibleBySlot();
$eaScannedAt = EaEvolutionRepository::lastScannedAt();
$previewIndex = EaEvolutionRepository::previewIndex();

// Spelers uit je club, op EA-kaart-ID (stats zonder je eigen geplande evo's).
$playersByEaId = [];
foreach (PlayerRepository::all() as $player) {
    if (!empty($player['ea_item_id'])) {
        $playersByEaId[(string) $player['ea_item_id']] = $player;
    }
}

$live = array_values(array_filter($eaEvolutions, static fn($e) => (int) $e['is_active'] === 1));
$available = array_values(array_filter($eaEvolutions, static fn($e) => (int) $e['is_active'] === 0 && !$e['done']));
// Zelf afgevinkt als "al gedaan" (of volgens EA geen herhalingen meer over).
$doneEvos = array_values(array_filter($eaEvolutions, static fn($e) => (int) $e['is_active'] === 0 && $e['done']));
$categories = array_values(array_unique(array_filter(array_column($available, 'category'))));
// Welke evo's een kaart had: bijgehouden bij elke import en zelf toegevoegd.
$history = EvolutionHistory::byItem();
$historyNames = EvolutionHistory::knownNames();
$evolved = array_values(array_filter(
    $playersByEaId,
    static fn($p) => !empty($p['ea_evolved']) || isset($history[(string) $p['ea_item_id']])
));
usort($evolved, static fn($a, $b) => $b['base']['overall_rating'] <=> $a['base']['overall_rating']);
$evolvedUnknown = count(array_filter($evolved, static fn($p) => !isset($history[(string) $p['ea_item_id']])));

const TOP_CANDIDATES = 10;

// Speler opzoeken: welke beschikbare evolutions kan deze speler doen?
function evo_search_norm(string $value): string
{
    $value = mb_strtolower(trim($value));
    if (class_exists('Normalizer')) {
        $value = preg_replace('/\p{Mn}/u', '', (string) Normalizer::normalize($value, Normalizer::FORM_D));
    }
    return (string) $value;
}

$slotsByItem = [];
foreach ($eligibleBySlot as $slotId => $itemIds) {
    foreach ($itemIds as $itemId) {
        $slotsByItem[$itemId][$slotId] = true;
    }
}
$liveByItem = [];
foreach ($live as $evo) {
    if (!empty($evo['player_ea_item_id'])) {
        $liveByItem[(string) $evo['player_ea_item_id']][] = $evo;
    }
}

$playerSearch = trim((string) ($_GET['speler'] ?? ''));
$searchResults = [];
$searchTotal = 0;
if ($playerSearch !== '') {
    $needle = evo_search_norm($playerSearch);
    $matches = array_values(array_filter(
        $playersByEaId,
        static fn($p) => str_contains(evo_search_norm((string) $p['name']), $needle)
    ));
    // Exacte naam eerst, daarna hoogste OVR.
    usort($matches, static fn($a, $b) => [evo_search_norm((string) $b['name']) === $needle, (int) $b['base']['overall_rating']]
        <=> [evo_search_norm((string) $a['name']) === $needle, (int) $a['base']['overall_rating']]);
    $searchTotal = count($matches);

    foreach (array_slice($matches, 0, 10) as $player) {
        $eaId = (string) $player['ea_item_id'];
        $current = (int) $player['base']['overall_rating'];
        $options = [];
        foreach ($available as $evo) {
            if (isset($slotsByItem[$eaId][(int) $evo['slot_id']])) {
                $expected = EaEvolutionRepository::expectedOvr($current, $evo);
                $options[] = ['evo' => $evo, 'expected' => $expected, 'gain' => $expected - $current];
            }
        }
        usort($options, static fn($a, $b) => [$b['gain'], $b['expected']] <=> [$a['gain'], $a['expected']]);
        $searchResults[] = ['player' => $player, 'options' => $options, 'live' => $liveByItem[$eaId] ?? []];
    }
}
$searchNames = array_values(array_unique(array_map(static fn($p) => (string) $p['name'], $playersByEaId)));
sort($searchNames, SORT_NATURAL | SORT_FLAG_CASE);

$pageTitle = 'Evolutions';
require __DIR__ . '/partials/header.php';
?>

<?php if (isset($_GET['deleted'])): ?>
    <p class="flash">Evolution verwijderd.</p>
<?php elseif (isset($_GET['saved'])): ?>
    <p class="flash">Evolution opgeslagen.</p>
<?php endif; ?>

<?php if (!$eaScannedAt): ?>
    <p class="empty-state">Nog geen evolutions uit EA. <a href="<?= url('/club.php') ?>">Scan je club</a> om te zien welke evolutions beschikbaar zijn, welke live lopen en wie er al geëvolueerd is.</p>
<?php else: ?>
    <div class="plan-summary">
        <a class="plan-stat plan-changed" href="#live"><strong><?= count($live) ?></strong><span>live in EA</span></a>
        <a class="plan-stat plan-new" href="#beschikbaar"><strong><?= count($available) ?></strong><span>beschikbaar</span></a>
        <a class="plan-stat" href="#geevolueerd"><strong><?= count($evolved) ?></strong><span>spelers al geëvolueerd</span></a>
        <a class="plan-stat" href="#plannen"><strong><?= count($planned) ?></strong><span>zelf gepland</span></a>
    </div>
    <p class="hint">Uit je laatste club-import (<?= h(time_ago($eaScannedAt)) ?>). <a href="<?= url('/club.php') ?>">Opnieuw scannen</a> voor de actuele stand.</p>

    <h2 id="speler-zoeken">Speler opzoeken</h2>
    <form method="get" action="<?= url('/evolutions.php') ?>#speler-zoeken" class="filter-bar">
        <input type="search" name="speler" list="evo-player-names" value="<?= h($playerSearch) ?>" placeholder="Zoek een speler uit je club, bv. Mbappé" aria-label="Speler opzoeken" autocomplete="off">
        <datalist id="evo-player-names">
            <?php foreach ($searchNames as $name): ?><option value="<?= h($name) ?>"><?php endforeach; ?>
        </datalist>
        <button type="submit" class="btn btn-small">Zoek</button>
        <?php if ($playerSearch !== ''): ?><a class="btn btn-small" href="<?= url('/evolutions.php') ?>#speler-zoeken">Wissen</a><?php endif; ?>
    </form>

    <?php if ($playerSearch !== ''): ?>
        <?php if (!$searchResults): ?>
            <p class="empty-state">Geen speler in je club gevonden met &ldquo;<?= h($playerSearch) ?>&rdquo;.</p>
        <?php else: ?>
            <?php if ($searchTotal > count($searchResults)): ?>
                <p class="hint"><?= $searchTotal ?> spelers gevonden, de eerste <?= count($searchResults) ?> staan hieronder. Typ een langere naam om te verfijnen.</p>
            <?php endif; ?>
            <?php foreach ($searchResults as $result): ?>
                <?php $player = $result['player']; $eaId = (string) $player['ea_item_id']; ?>
                <section class="evo-search-result">
                    <div class="evo-live-player">
                        <a href="<?= url('/player_form.php') ?>?id=<?= (int) $player['id'] ?>"><?= h($player['name']) ?></a>
                        <span class="rating"><?= (int) $player['base']['overall_rating'] ?></span>
                        <span class="dim"><?= h(implode('/', $player['base_positions'])) ?> &middot; <?= h($player['club']) ?></span>
                        <?php if (!empty($player['ea_evolved'])): ?><span class="badge badge-ea-evo">EA-evo</span><?php endif; ?>
                        <?php if (!empty($player['is_loan'])): ?><span class="badge">leen</span><?php endif; ?>
                        <a class="btn btn-small" href="<?= url('/evo_chain.php') ?>?item=<?= rawurlencode($eaId) ?>">Evo-chain maken</a>
                    </div>
                    <?php $hadEvos = array_filter($history[$eaId] ?? [], static fn($row) => $row['finished_at'] !== null); ?>
                    <?php if ($hadEvos): ?>
                        <p class="hint">Had al: <?php foreach ($hadEvos as $row): ?><span class="change-chip"><?= h($row['name']) ?></span> <?php endforeach; ?></p>
                    <?php endif; ?>
                    <?php foreach ($result['live'] as $liveEvo): ?>
                        <p class="hint">Zit nu in de live evolution <strong><?= h($liveEvo['name']) ?></strong> (level <?= (int) ($liveEvo['current_level'] ?? 0) ?> van <?= (int) $liveEvo['total_levels'] ?>).</p>
                    <?php endforeach; ?>
                    <?php if (!$result['options']): ?>
                        <p class="dim">Kan nu in geen enkele beschikbare evolution.</p>
                    <?php else: ?>
                        <p class="hint">Kan in <?= count($result['options']) ?> evolution<?= count($result['options']) === 1 ? '' : 's' ?>, volgens EA's eigen eisencontrole. Grootste OVR-winst eerst.</p>
                        <div class="table-wrap">
                            <table class="players-table">
                                <thead><tr><th>Evolution</th><th>Categorie</th><th>Verwacht OVR</th><th>Levels</th><th>Starten kan tot</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($result['options'] as $option): ?>
                                    <?php $evo = $option['evo']; $enrollEnd = $evo['enroll_ends_at'] ?: $evo['ends_at']; ?>
                                    <tr>
                                        <td class="player-name">
                                            <?= h($evo['name']) ?>
                                            <?php if ($evo['repeatable']): ?><span class="badge" title="Herhaalbaar">herhaalbaar</span><?php endif; ?>
                                        </td>
                                        <td class="dim"><?= h($evo['category'] ?? '') ?></td>
                                        <td class="<?= $option['gain'] > 0 ? 'stat-boosted' : 'dim' ?>"><?= (int) $option['expected'] ?><?php if ($option['gain'] > 0): ?><small>+<?= (int) $option['gain'] ?></small><?php endif; ?></td>
                                        <td><?= (int) $evo['total_levels'] ?></td>
                                        <td class="dim"><?= $enrollEnd ? h(date('d-m-Y H:i', strtotime($enrollEnd))) : '–' ?></td>
                                        <td class="actions"><a href="<?= url('/evolution_ea.php') ?>?slot=<?= (int) $evo['slot_id'] ?>&amp;item=<?= rawurlencode($eaId) ?>#resultaat">Bekijk</a>
                                            &middot; <a href="<?= url('/evo_chain.php') ?>?item=<?= rawurlencode($eaId) ?>&amp;chain=<?= (int) $evo['slot_id'] ?>" title="Wat kan hierna nog?">Chain</a></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>

    <h2 id="live">Live in EA</h2>
    <?php if (!$live): ?>
        <p class="empty-state">Er loopt nu geen evolution. Hieronder zie je welke je kunt starten en met welke spelers.</p>
    <?php else: ?>
        <div class="evo-live-grid">
            <?php foreach ($live as $evo): ?>
                <?php
                $player = $playersByEaId[(string) $evo['player_ea_item_id']] ?? null;
                $level = (int) ($evo['current_level'] ?? 0);
                $total = max(1, (int) $evo['total_levels']);
                $currentLevel = $evo['levels'][max(0, $level - 1)] ?? null;
                ?>
                <section class="evo-live">
                    <div class="evo-live-head">
                        <strong><?= h($evo['name']) ?></strong>
                        <?php if ($evo['ends_at']): ?><span class="dim"><?= h(until_text($evo['ends_at'])) ?></span><?php endif; ?>
                    </div>
                    <div class="evo-live-player">
                        <?php if ($player): ?>
                            <a href="<?= url('/player_form.php') ?>?id=<?= (int) $player['id'] ?>"><?= h($player['name']) ?></a>
                            <span class="rating"><?= (int) $player['base']['overall_rating'] ?></span>
                            <span class="dim"><?= h(implode('/', $player['base_positions'])) ?></span>
                        <?php else: ?>
                            <span class="dim">Speler niet in je geïmporteerde club</span>
                        <?php endif; ?>
                    </div>
                    <div class="evo-progress" title="Level <?= $level ?> van <?= $total ?>">
                        <div class="evo-progress-bar" style="width: <?= round(min($level, $total) / $total * 100) ?>%"></div>
                    </div>
                    <div class="dim">Level <?= $level ?> van <?= $total ?></div>
                    <?php if ($currentLevel): ?>
                        <?php foreach ($currentLevel['objectives'] as $objective): ?>
                            <div class="evo-objective">&#9675; <?= h($objective['title']) ?></div>
                        <?php endforeach; ?>
                        <?php if ($currentLevel['rewards']): ?>
                            <div class="evo-rewards"><?php foreach ($currentLevel['rewards'] as $reward): ?><span class="change-chip"><?= h($reward) ?></span><?php endforeach; ?></div>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <h2 id="beschikbaar">Beschikbaar in EA (<?= count($available) ?>)</h2>
    <div class="filter-bar">
        <select id="evo-category" aria-label="Categorie">
            <option value="">Alle categorieën</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= h($category) ?>" <?= $category === ($categories[0] ?? null) ? 'selected' : '' ?>><?= h($category) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="field-checkbox"><input type="checkbox" id="evo-has-players" checked> Alleen als ik er spelers voor heb</label>
        <span class="hint" id="evo-count"></span>
    </div>

    <div class="evo-list">
        <?php foreach ($available as $evo): ?>
            <?php
            $list = EaEvolutionRepository::candidates($evo, $eligibleBySlot[(int) $evo['slot_id']] ?? [], $playersByEaId);
            $notImported = count($eligibleBySlot[(int) $evo['slot_id']] ?? []) - count($list);
            $detailUrl = url('/evolution_ea.php') . '?slot=' . (int) $evo['slot_id'];
            ?>
            <details class="evo-card" data-category="<?= h($evo['category']) ?>" data-players="<?= count($list) ?>">
                <summary>
                    <span class="evo-card-title"><?= h($evo['name']) ?></span>
                    <?php if ($evo['ovr_boost'] > 0): ?>
                        <span class="badge badge-evo">+<?= (int) $evo['ovr_boost'] ?> OVR<?= $evo['ovr_cap'] !== null ? ' tot ' . (int) $evo['ovr_cap'] : '' ?></span>
                    <?php endif; ?>
                    <span class="badge"><?= (int) $evo['total_levels'] ?> level<?= (int) $evo['total_levels'] === 1 ? '' : 's' ?></span>
                    <?php if ($evo['repeatable']): ?><span class="badge" title="Herhaalbaar">herhaalbaar</span><?php endif; ?>
                    <span class="evo-card-meta">
                        <?php if ($evo['ends_at']): ?><?= h(until_text($evo['enroll_ends_at'] ?: $evo['ends_at'], 'starten kan nog ')) ?> &middot; <?php endif; ?>
                        <strong><?= count($list) ?></strong> speler<?= count($list) === 1 ? '' : 's' ?> kunnen
                    </span>
                </summary>

                <div class="evo-card-body">
                    <div class="evo-card-actions">
                        <?php if ($evo['description']): ?><p class="hint"><?= h($evo['description']) ?></p><?php endif; ?>
                        <?php $doneBack = url('/evolutions.php') . '#beschikbaar'; require __DIR__ . '/partials/evo_done_button.php'; ?>
                    </div>

                    <div class="evo-columns">
                        <div>
                            <h3>Eisen</h3>
                            <ul class="evo-reqs">
                                <?php foreach ($evo['requirements'] as $requirement): ?><li><?= h($requirement) ?></li><?php endforeach; ?>
                            </ul>
                            <?php if ($evo['ends_at']): ?>
                                <p class="dim">Starten tot <?= h(date('d-m-Y H:i', strtotime($evo['enroll_ends_at'] ?: $evo['ends_at']))) ?>,
                                    afronden tot <?= h(date('d-m-Y H:i', strtotime($evo['ends_at']))) ?></p>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h3>Beloningen</h3>
                            <?php foreach ($evo['levels'] as $level): ?>
                                <?php if (!$level['rewards'] && !$level['objectives']) continue; ?>
                                <div class="evo-level">
                                    <strong>Level <?= (int) $level['level'] ?></strong>
                                    <?php foreach ($level['rewards'] as $reward): ?><span class="change-chip"><?= h($reward) ?></span><?php endforeach; ?>
                                    <?php foreach ($level['objectives'] as $objective): ?><div class="evo-objective">&#9675; <?= h($objective['title']) ?></div><?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <h3>Spelers uit je club die kunnen (<?= count($list) ?>)</h3>
                    <?php if (!$list): ?>
                        <p class="dim">Geen van je spelers voldoet aan de eisen.</p>
                    <?php else: ?>
                        <p class="hint">Volgens EA's eigen eisencontrole. "Verwacht OVR" telt alleen de OVR-boosts van de evo op (tot de max); grootste winst eerst.</p>
                        <?php
                        $candidates = array_slice($list, 0, TOP_CANDIDATES);
                        $evoSlotId = (int) $evo['slot_id'];
                        $previews = $previewIndex[$evoSlotId] ?? [];
                        require __DIR__ . '/partials/evo_candidates.php';
                        ?>
                        <?php if (count($list) > TOP_CANDIDATES): ?>
                            <a class="btn btn-small" href="<?= h($detailUrl) ?>">Bekijk alle <?= count($list) ?> spelers</a>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($notImported > 0): ?>
                        <p class="dim"><?= $notImported ?> kaart(en) uit je club kunnen ook, maar staan niet in de app (bv. leenspelers die je niet hebt geïmporteerd).</p>
                    <?php endif; ?>
                </div>
            </details>
        <?php endforeach; ?>
    </div>
    <p class="empty-state" id="evo-none" hidden>Geen evolutions in deze selectie.</p>

    <?php if ($doneEvos): ?>
        <details class="skipped" id="al-gedaan">
            <summary>Al gedaan (<?= count($doneEvos) ?>)</summary>
            <p class="hint">Deze evolutions tellen niet mee bij de beschikbare evolutions, het opzoeken van spelers en de evo-chain.</p>
            <ul class="evo-done-list">
                <?php foreach ($doneEvos as $evo): ?>
                    <li>
                        <a href="<?= url('/evolution_ea.php') ?>?slot=<?= (int) $evo['slot_id'] ?>"><?= h($evo['name']) ?></a>
                        <span class="dim"><?= h($evo['category'] ?? '') ?><?= empty($evo['marked_done']) ? ' · volgens EA geen herhalingen meer' : '' ?></span>
                        <?php $doneBack = url('/evolutions.php') . '#al-gedaan'; require __DIR__ . '/partials/evo_done_button.php'; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

    <h2 id="geevolueerd">Al geëvolueerd (<?= count($evolved) ?>)</h2>
    <?php if (!$evolved): ?>
        <p class="empty-state">Geen van je spelers is in EA geëvolueerd.</p>
    <?php else: ?>
        <p class="hint">Kaarten die in EA een evolution hebben doorlopen, met welke evo's en wat er veranderde ten opzichte van de originele kaart.
            EA geeft zelf niet door wélke evo's een kaart had. De app onthoudt dat daarom vanaf nu bij elke club-import (wie in welke live evo zit).
            Eerdere evo's kun je zelf toevoegen met <strong>+ evo</strong>.
            <?php if ($evolvedUnknown > 0): ?><br><?= $evolvedUnknown ?> speler<?= $evolvedUnknown === 1 ? '' : 's' ?> zonder bekende evo's.<?php endif; ?></p>
        <datalist id="evo-history-names">
            <?php foreach ($historyNames as $name): ?><option value="<?= h($name) ?>"><?php endforeach; ?>
        </datalist>
        <div class="table-wrap">
            <table class="players-table">
                <thead><tr><th>Speler</th><th>OVR</th><th>Evolutions</th><th>Wat veranderde</th><th>Posities</th><th>Club</th></tr></thead>
                <tbody>
                <?php foreach ($evolved as $player): ?>
                    <?php
                    $baseStats = json_decode((string) ($player['ea_base_stats'] ?? ''), true) ?: [];
                    $eaId = (string) $player['ea_item_id'];
                    ?>
                    <tr>
                        <td class="player-name"><a href="<?= url('/player_form.php') ?>?id=<?= (int) $player['id'] ?>"><?= h($player['name']) ?></a></td>
                        <td class="rating"><?php if (!empty($player['ea_base_rating']) && (int) $player['ea_base_rating'] !== (int) $player['base']['overall_rating']): ?><span class="dim"><?= (int) $player['ea_base_rating'] ?> &rarr;</span> <?php endif; ?><?= (int) $player['base']['overall_rating'] ?></td>
                        <td class="evo-history">
                            <?php foreach ($history[$eaId] ?? [] as $row): ?>
                                <?php
                                $running = $row['finished_at'] === null;
                                $title = $row['source'] === 'manual'
                                    ? 'Zelf toegevoegd'
                                    : ($running
                                        ? 'Loopt nu, level ' . (int) $row['last_level'] . ' van ' . (int) $row['total_levels']
                                        : 'Gezien bij de import van ' . date('d-m-Y', strtotime($row['first_seen_at'])) . ', afgerond vóór de import van ' . date('d-m-Y', strtotime($row['finished_at'])));
                                ?>
                                <span class="evo-history-chip<?= $running ? ' is-running' : '' ?>" title="<?= h($title) ?>">
                                    <?= h($row['name']) ?><?php if ($running): ?> <small>loopt &middot; <?= (int) $row['last_level'] ?>/<?= (int) $row['total_levels'] ?></small><?php endif; ?>
                                    <form method="post" action="<?= url('/evolution_history.php') ?>" class="inline-form" onsubmit="return confirm('<?= h(addslashes($row['name'])) ?> weghalen bij <?= h(addslashes($player['name'])) ?>?');">
                                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <button type="submit" class="evo-history-remove" title="Weghalen" aria-label="<?= h($row['name']) ?> weghalen">&times;</button>
                                    </form>
                                </span>
                            <?php endforeach; ?>
                            <?php if (!isset($history[$eaId])): ?><span class="dim">onbekend</span><?php endif; ?>
                            <details class="evo-history-add">
                                <summary>+ evo</summary>
                                <form method="post" action="<?= url('/evolution_history.php') ?>" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                                    <input type="hidden" name="item" value="<?= h($eaId) ?>">
                                    <input type="text" name="name" list="evo-history-names" placeholder="Naam van de evo" required maxlength="150" aria-label="Evolution voor <?= h($player['name']) ?>">
                                    <button type="submit" class="btn btn-small">Toevoegen</button>
                                </form>
                            </details>
                        </td>
                        <td class="changes">
                            <?php foreach (['pace' => 'PAC', 'shooting' => 'SHO', 'passing' => 'PAS', 'dribbling' => 'DRI', 'defending' => 'DEF', 'physical' => 'PHY'] as $stat => $label): ?>
                                <?php if (isset($baseStats[$stat]) && $baseStats[$stat] !== (int) $player['base'][$stat]): ?>
                                    <span class="change-chip up"><?= $label ?> <?= (int) $baseStats[$stat] ?> &rarr; <strong><?= (int) $player['base'][$stat] ?></strong></span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <?php if (!$baseStats): ?><span class="dim">scan opnieuw voor details</span><?php endif; ?>
                        </td>
                        <td><?= h(implode('/', $player['base_positions'])) ?></td>
                        <td><?= h($player['club']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>

<h2 id="plannen">Zelf plannen (<?= count($planned) ?>)</h2>
<p class="hint">Eigen evolutions met boosts die je bij een speler aanvinkt, om te zien wat ze doen in je opstelling.</p>

<?php if (!$planned): ?>
    <p class="empty-state">
        Nog geen eigen evolutions. <a href="<?= url('/evolution_form.php') ?>">Maak er een aan</a>.
    </p>
<?php else: ?>
    <div class="table-wrap">
        <table class="players-table">
            <thead>
                <tr>
                    <th>Naam</th>
                    <?php foreach (EvolutionRepository::SHORT_LABELS as $label): ?>
                        <th><?= h($label) ?></th>
                    <?php endforeach; ?>
                    <th>Extra posities</th>
                    <th>Spelers</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($planned as $evo): ?>
                <tr>
                    <td class="player-name">
                        <?= h($evo['name']) ?>
                        <?php if ($evo['notes']): ?><br><small class="dim"><?= h($evo['notes']) ?></small><?php endif; ?>
                    </td>
                    <?php foreach (EvolutionRepository::STAT_BOOSTS as $column): ?>
                        <?php $boost = (int) $evo[$column]; ?>
                        <td class="<?= $boost > 0 ? 'stat-boosted' : 'dim' ?>"><?= $boost ? sprintf('%+d', $boost) : '–' ?></td>
                    <?php endforeach; ?>
                    <td>
                        <?php foreach ($evo['positions'] as $code): ?>
                            <span class="badge badge-evo"><?= h($code) ?></span>
                        <?php endforeach; ?>
                    </td>
                    <td><?= (int) $evo['player_count'] ?></td>
                    <td class="actions">
                        <a href="<?= url('/evolution_form.php') ?>?id=<?= (int) $evo['id'] ?>">Bewerk</a>
                        <form method="post" action="<?= url('/delete_evolution.php') ?>" onsubmit="return confirm('Evolution <?= h(addslashes($evo['name'])) ?> verwijderen? Hij verdwijnt ook van alle spelers.');" style="display:inline">
                            <input type="hidden" name="id" value="<?= (int) $evo['id'] ?>">
                            <button type="submit" class="link-danger">Verwijder</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<p><a class="btn btn-primary" href="<?= url('/evolution_form.php') ?>">+ Nieuwe evolution</a></p>

<script>
(function () {
    const category = document.getElementById('evo-category');
    const hasPlayers = document.getElementById('evo-has-players');
    const count = document.getElementById('evo-count');
    const none = document.getElementById('evo-none');
    const cards = [...document.querySelectorAll('.evo-card')];
    if (!category) return;

    function apply() {
        let visible = 0;
        cards.forEach((card) => {
            const show = (!category.value || card.dataset.category === category.value)
                && (!hasPlayers.checked || Number(card.dataset.players) > 0);
            card.hidden = !show;
            if (show) visible++;
        });
        count.textContent = `${visible} van ${cards.length}`;
        none.hidden = visible > 0;
    }

    [category, hasPlayers].forEach((el) => el.addEventListener('input', apply));
    apply();
})();
</script>

<?php require __DIR__ . '/partials/footer.php'; ?>
