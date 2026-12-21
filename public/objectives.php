<?php
require_once __DIR__ . '/_bootstrap.php';

$groups = EaDataRepository::objectiveGroups();
$season = EaDataRepository::season();
$scannedAt = EaDataRepository::lastScannedAt('objectives');

const OBJECTIVE_STATUS = [
    'claimable' => ['Klaar om te claimen', 'up'],
    'in_progress' => ['Bezig', 'progress'],
    'not_started' => ['Nog niet begonnen', ''],
    'upcoming' => ['Binnenkort', ''],
    'claimed' => ['Afgerond', 'done'],
    'expired' => ['Verlopen', 'down'],
];
const TASK_ICON = ['claimed' => '&#10003;', 'claimable' => '&#9733;', 'in_progress' => '&#9680;', 'not_started' => '&#9675;', 'locked' => '&#128274;'];

$counts = array_fill_keys(array_keys(OBJECTIVE_STATUS), 0);
foreach ($groups as $group) {
    $counts[$group['status']]++;
}
$categories = array_values(array_unique(array_filter(array_column($groups, 'category'))));

// Tabbladen in dezelfde volgorde en met dezelfde namen als in EA. EA noemt de FC-objectives in de
// data "FC Hub"; op het scherm heten ze "FC Objectives". Onbekende categorieën komen achteraan.
const OBJECTIVE_TAB_LABELS = ['FC Hub' => 'FC Objectives'];
$tabOrder = ['FC Hub', 'Foundations', 'Seasonal', 'Campaigns', 'Milestones', 'Mastery', 'FC Pro'];
$tabs = array_values(array_unique([...array_intersect($tabOrder, $categories), ...array_diff($categories, $tabOrder)]));
$claimableByCategory = [];
$openByCategory = [];
foreach ($groups as $group) {
    $category = (string) $group['category'];
    $claimableByCategory[$category] = ($claimableByCategory[$category] ?? 0)
        + count(array_filter($group['tasks'], static fn($t) => $t['status'] === 'claimable'));
    if (in_array($group['status'], ['claimable', 'in_progress', 'not_started', 'upcoming'], true)) {
        $openByCategory[$category] = ($openByCategory[$category] ?? 0) + 1;
    }
}
$categoryLabel = static fn(?string $category): string => OBJECTIVE_TAB_LABELS[(string) $category] ?? (string) $category;

// Seizoensbeloningen per level: gratis en premium naast elkaar, zoals in EA.
$seasonRows = [];
$seasonClaimable = 0;
$seasonNext = null;
foreach (($season['levels'] ?? []) as $level) {
    $number = (int) $level['level'];
    $seasonRows[$number] ??= ['level' => $number, 'xp' => $level['xp'] ?? null, 'free' => null, 'premium' => null];
    $seasonRows[$number][!empty($level['premium']) ? 'premium' : 'free'] = $level;
    if ($level['status'] === 'claimable' && (empty($level['premium']) || !empty($season['has_premium']))) {
        $seasonClaimable++;
    }
    if ($level['status'] === 'locked' && $level['xp'] !== null && ($seasonNext === null || $number < $seasonNext['level'])) {
        $seasonNext = ['level' => $number, 'xp' => (int) $level['xp']];
    }
}
ksort($seasonRows);
$seasonXp = (int) ($season['xp'] ?? 0);
$seasonPrevXp = 0;
if ($seasonNext) {
    foreach ($seasonRows as $number => $row) {
        if ($number < $seasonNext['level'] && $row['xp'] !== null) {
            $seasonPrevXp = max($seasonPrevXp, (int) $row['xp']);
        }
    }
}
$evoNames = $seasonRows ? array_column(EaEvolutionRepository::all(), 'name', 'slot_id') : [];
$rewardIcon = ['pick' => '&#127183;', 'coins' => '&#129689;', 'pack' => '&#128230;', 'player' => '&#128100;', 'evo' => '&#11014;', 'xp' => '&#9889;', 'token' => '&#127915;', 'points' => '&#127942;', 'item' => '&#127873;', 'other' => '&#127873;'];

// Taken met eisen aan je basis (bv. "min. 3 players from France") krijgen een knop naar een opstelling die eraan voldoet.
$allPlayers = PlayerRepository::all();
$requirementParser = new ObjectiveRequirements($allPlayers);
$isSbcTask = static fn(array $task): bool => (bool) preg_match('/squad building|\bSBC\b|crafting|upgrade/i', $task['title'] . ' ' . $task['description']);

// Kaarten voor de SBC-teller (geen leenspelers: die kun je niet inleveren). Stats zonder eigen geplande evo's.
$activeSquadIds = [];
foreach (EaDataRepository::squads() as $squad) {
    if (!empty($squad['is_active'])) {
        foreach ($squad['starters'] as $starter) {
            if (!empty($starter['ea_item_id'])) {
                $activeSquadIds[(string) $starter['ea_item_id']] = true;
            }
        }
        foreach ($squad['subs'] as $sub) {
            $activeSquadIds[(string) $sub] = true;
        }
    }
}
$sbcCards = [];
foreach ($allPlayers as $player) {
    if (!empty($player['is_loan'])) {
        continue;
    }
    $style = CardStyle::for($player);
    $ovr = (int) ($player['base']['overall_rating'] ?? $player['overall_rating']);
    $sbcCards[] = [
        'r' => $ovr,
        'q' => $ovr >= 75 ? 'gold' : ($ovr >= 65 ? 'silver' : 'bronze'),
        'rare' => (int) ($player['card_rarity'] ?? -1) === 1,
        'special' => in_array($style['key'], ['special', 'icon', 'hero', 'evo'], true),
        'squad' => isset($activeSquadIds[(string) ($player['ea_item_id'] ?? '')]),
        'starter' => !empty($player['always_starter']),
        'extra' => false,
    ];
}
// Dubbele spelers in je SBC-opslag en niet toegewezen items (sinds de scan die ze meeleest).
foreach (EaDataRepository::extraPlayers() as $extra) {
    $style = CardStyle::for($extra);
    $ovr = (int) $extra['overall_rating'];
    $sbcCards[] = [
        'r' => $ovr,
        'q' => $ovr >= 75 ? 'gold' : ($ovr >= 65 ? 'silver' : 'bronze'),
        'rare' => (int) ($extra['card_rarity'] ?? -1) === 1,
        'special' => in_array($style['key'], ['special', 'icon', 'hero', 'evo'], true),
        'squad' => false,
        'starter' => false,
        'extra' => true,
    ];
}
$extrasCount = count(array_filter($sbcCards, static fn($c) => $c['extra']));

$pageTitle = 'Objectives';
require __DIR__ . '/partials/header.php';
?>

<?php if (!$scannedAt): ?>
    <p class="empty-state">Nog geen objectives uit EA. <a href="<?= url('/club.php') ?>">Scan je club</a> om je objectives en voortgang hier te zien.</p>
<?php else: ?>
    <nav class="obj-tabs" role="tablist" aria-label="Categorie">
        <button type="button" role="tab" class="obj-tab" data-tab="" aria-selected="true">Alles</button>
        <button type="button" role="tab" class="obj-tab" data-tab="season" aria-selected="false">FC Season<?php if ($seasonClaimable): ?><span class="obj-tab-count"><?= $seasonClaimable ?></span><?php endif; ?></button>
        <?php foreach ($tabs as $tab): ?>
            <button type="button" role="tab" class="obj-tab" data-tab="<?= h($tab) ?>" aria-selected="false"
                    title="<?= (int) ($openByCategory[$tab] ?? 0) ?> open<?= !empty($claimableByCategory[$tab]) ? ', ' . (int) $claimableByCategory[$tab] . ' klaar om te claimen' : '' ?>">
                <?= h($categoryLabel($tab)) ?>
                <?php if (!empty($claimableByCategory[$tab])): ?><span class="obj-tab-count"><?= (int) $claimableByCategory[$tab] ?></span><?php endif; ?>
            </button>
        <?php endforeach; ?>
    </nav>

    <?php if ($season): ?>
        <section class="season-card" id="season-card">
            <div>
                <strong><?= h($season['title']) ?></strong>
                <div class="dim">
                    <?= $season['xp'] !== null ? (int) $season['xp'] . ' XP' : '' ?>
                    <?= $season['level'] !== null ? ' &middot; level ' . (int) $season['level'] . ($season['total_levels'] ? ' van ' . (int) $season['total_levels'] : '') : '' ?>
                    <?= !empty($season['has_premium']) ? ' &middot; Premium Pass' : '' ?>
                </div>
            </div>
            <?php if (!empty($season['ends_at'])): ?><span class="dim"><?= h(until_text($season['ends_at'])) ?></span><?php endif; ?>
        </section>
    <?php endif; ?>
    <section class="season-rewards" id="season-rewards" hidden>
        <?php if (!$seasonRows): ?>
            <p class="hint">Nog geen beloningen per level bekend. Doe een nieuwe scan en importeer die op de pagina Club.</p>
        <?php else: ?>
            <div class="season-progress">
                <?php if ($seasonNext): ?>
                    <?php $span = max(1, $seasonNext['xp'] - $seasonPrevXp); $done = min($span, max(0, $seasonXp - $seasonPrevXp)); ?>
                    <div class="season-progress-text">
                        <span>Nog <strong><?= number_format($seasonNext['xp'] - $seasonXp, 0, ',', '.') ?> XP</strong> tot level <?= (int) $seasonNext['level'] ?></span>
                        <span class="dim"><?= number_format($seasonXp, 0, ',', '.') ?> / <?= number_format($seasonNext['xp'], 0, ',', '.') ?></span>
                    </div>
                    <div class="season-bar"><span style="width: <?= round($done / $span * 100, 1) ?>%"></span></div>
                <?php else: ?>
                    <div class="season-progress-text"><span>Alle levels gehaald.</span></div>
                <?php endif; ?>
                <?php if ($seasonClaimable): ?>
                    <p class="season-claim">&#9733; <?= $seasonClaimable ?> level<?= $seasonClaimable === 1 ? '' : 's' ?> klaar om te claimen in EA.</p>
                <?php endif; ?>
            </div>

            <div class="season-table" role="table">
                <div class="season-row season-head" role="row">
                    <span role="columnheader">Level</span>
                    <span role="columnheader">Gratis</span>
                    <span role="columnheader">Premium<?= empty($season['has_premium']) ? ' <small class="dim">(geen pass)</small>' : '' ?></span>
                </div>
                <?php foreach ($seasonRows as $row): ?>
                    <?php
                    $isCurrent = $seasonNext && $row['level'] === $seasonNext['level'];
                    $rowDone = ($row['free']['status'] ?? 'claimed') === 'claimed' && ($row['premium']['status'] ?? 'claimed') === 'claimed';
                    ?>
                    <div class="season-row<?= $isCurrent ? ' is-next' : '' ?><?= $rowDone ? ' is-done' : '' ?>" role="row">
                        <span class="season-level" role="cell">
                            <strong><?= (int) $row['level'] ?></strong>
                            <?php if ($row['xp'] !== null): ?><small class="dim"><?= number_format((int) $row['xp'], 0, ',', '.') ?> XP</small><?php endif; ?>
                        </span>
                        <?php foreach (['free', 'premium'] as $track): ?>
                            <?php
                            $level = $row[$track];
                            if ($level && $track === 'premium' && empty($season['has_premium']) && $level['status'] === 'claimable') {
                                $level['status'] = 'locked'; // zonder pass niet te claimen
                            }
                            ?>
                            <div class="season-cell<?= $level ? ' status-' . h($level['status']) : '' ?><?= $track === 'premium' && empty($season['has_premium']) ? ' no-pass' : '' ?>" role="cell">
                                <?php if (!$level): ?>
                                    <span class="dim">&ndash;</span>
                                <?php else: ?>
                                    <?php if ($level['status'] === 'claimed'): ?><span class="season-state" title="Geclaimd">&#10003;</span>
                                    <?php elseif ($level['status'] === 'claimable'): ?><span class="season-state up" title="Klaar om te claimen">&#9733;</span><?php endif; ?>
                                    <?php if (!empty($level['choice'])): ?><span class="season-choice">Kies 1:</span><?php endif; ?>
                                    <?php foreach ($level['options'] as $i => $option): ?>
                                        <?php if ($i > 0): ?><span class="season-or"><?= !empty($level['choice']) ? 'of' : '+' ?></span><?php endif; ?>
                                        <?php
                                        $utRewards = array_filter($option['rewards'], static fn($r) => ($r['kind'] ?? '') !== 'mode');
                                        $modeRewards = array_filter($option['rewards'], static fn($r) => ($r['kind'] ?? '') === 'mode');
                                        ?>
                                        <?php foreach ($utRewards as $reward): ?>
                                            <?php
                                            $label = $reward['label'];
                                            if (!empty($reward['evo_slot']) && isset($evoNames[(int) $reward['evo_slot']])) {
                                                $label = 'Evolutie: ' . $evoNames[(int) $reward['evo_slot']];
                                            }
                                            $tip = array_filter([
                                                $reward['detail'] ?? null,
                                                $reward['untradeable'] ? 'Niet verhandelbaar' : 'Verhandelbaar',
                                                $reward['loan'] ? 'Huur: ' . (int) $reward['loan'] . ' wedstrijden' : null,
                                            ]);
                                            ?>
                                            <span class="season-reward kind-<?= h($reward['kind']) ?>" title="<?= h(implode(' · ', $tip)) ?>">
                                                <?= $rewardIcon[$reward['kind']] ?? $rewardIcon['other'] ?>
                                                <?= h($label) ?>
                                                <?php if ($reward['loan']): ?><small class="dim">huur</small><?php endif; ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if ($modeRewards): ?>
                                            <?php $modes = array_values(array_unique(array_map(static fn($r) => (string) $r['game_mode'], $modeRewards))); ?>
                                            <span class="season-reward kind-mode" title="<?= h(implode(', ', array_map(static fn($r) => $r['label'] . ' (' . $r['game_mode'] . ')', $modeRewards))) ?>">
                                                +<?= count($modeRewards) ?> voor <?= h(implode('/', $modes)) ?>
                                            </span>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <div class="plan-summary" id="obj-summary">
        <div class="plan-stat plan-new"><strong><?= $counts['claimable'] ?></strong><span>klaar om te claimen</span></div>
        <div class="plan-stat plan-changed"><strong><?= $counts['in_progress'] ?></strong><span>bezig</span></div>
        <div class="plan-stat"><strong><?= $counts['not_started'] + $counts['upcoming'] ?></strong><span>nog niet begonnen</span></div>
        <div class="plan-stat"><strong><?= $counts['claimed'] ?></strong><span>afgerond</span></div>
    </div>
    <p class="hint">Uit je laatste club-import (<?= h(time_ago($scannedAt)) ?>). <a href="<?= url('/club.php') ?>">Opnieuw scannen</a> voor de actuele stand.</p>

    <div class="filter-bar">
        <button type="button" class="btn btn-small" data-sbc-open data-sbc-title="SBC-teller" data-sbc-needed="">SBC-teller</button>
        <select id="obj-status" aria-label="Status">
            <option value="open">Open (te claimen, bezig, niet begonnen)</option>
            <option value="claimable">Klaar om te claimen</option>
            <option value="in_progress">Bezig</option>
            <option value="claimed">Afgerond</option>
            <option value="">Alles</option>
        </select>
        <input type="hidden" id="obj-category" value="">
        <input type="search" id="obj-text" placeholder="Zoek in titels en taken" aria-label="Zoeken">
        <span class="hint" id="obj-count"></span>
    </div>

    <div class="objective-list">
        <?php foreach ($groups as $group): ?>
            <?php
            [$label, $tone] = OBJECTIVE_STATUS[$group['status']];
            $percent = $group['tasks_total'] ? round($group['tasks_done'] / $group['tasks_total'] * 100) : 0;
            $search = mb_strtolower($group['title'] . ' ' . implode(' ', array_map(static fn($t) => $t['title'] . ' ' . $t['description'], $group['tasks'])));
            ?>
            <details class="objective-card" data-status="<?= h($group['status']) ?>" data-category="<?= h($group['category']) ?>" data-search="<?= h($search) ?>"
                <?= $group['status'] === 'claimable' ? 'open' : '' ?>>
                <summary>
                    <span class="evo-card-title"><?= h($group['title']) ?></span>
                    <span class="badge"><?= h($categoryLabel($group['category'])) ?></span>
                    <span class="change-chip <?= $tone ?>"><?= h($label) ?></span>
                    <span class="evo-card-meta">
                        <?php if ($group['ends_at'] && !in_array($group['status'], ['claimed', 'expired'], true)): ?><?= h(until_text($group['ends_at'])) ?> &middot; <?php endif; ?>
                        <strong><?= (int) $group['tasks_done'] ?>/<?= (int) $group['tasks_total'] ?></strong>
                    </span>
                    <span class="objective-progress"><span style="width: <?= $percent ?>%"></span></span>
                </summary>
                <div class="evo-card-body">
                    <?php if ($group['subtitle']): ?><p class="hint"><?= h($group['subtitle']) ?></p><?php endif; ?>
                    <ul class="task-list">
                        <?php foreach ($group['tasks'] as $task): ?>
                            <li class="task task-<?= h($task['status']) ?>">
                                <span class="task-icon"><?= TASK_ICON[$task['status']] ?? '&#9675;' ?></span>
                                <?php
                                $parsed = $requirementParser->parse((string) $task['description']);
                                $open = !in_array($task['status'], ['claimed', 'claimable'], true);
                                $needed = max(0, (int) $task['target'] - (int) $task['progress']);
                                ?>
                                <span class="task-text">
                                    <strong><?= h($task['title']) ?></strong>
                                    <?php if ($task['description'] && $task['description'] !== $task['title']): ?><small><?= h($task['description']) ?></small><?php endif; ?>
                                    <?php if ($open && ($parsed['requirements'] || $isSbcTask($task))): ?>
                                        <span class="task-actions">
                                            <?php if ($parsed['requirements']): ?>
                                                <?php foreach ($parsed['requirements'] as $requirement): ?><span class="requirement-chip"><?= h($requirement['text']) ?></span><?php endforeach; ?>
                                                <?php
                                                $query = http_build_query([
                                                    'picked' => 1,
                                                    'req' => array_map(static fn($r) => $r['field'] . '|' . $r['value'] . '|' . $r['min'], $parsed['requirements']),
                                                    'obj' => $group['title'] . ': ' . $task['description'],
                                                ]);
                                                ?>
                                                <a class="btn btn-small" href="<?= url('/optimize.php') ?>?<?= h($query) ?>#resultaat">Opstelling hiervoor &rarr;</a>
                                            <?php endif; ?>
                                            <?php if ($isSbcTask($task)): ?>
                                                <button type="button" class="btn btn-small" data-sbc-open data-sbc-title="<?= h($task['description'] ?: $task['title']) ?>" data-sbc-needed="<?= $needed ?>">Hoe vaak kan ik dit?</button>
                                            <?php endif; ?>
                                            <?php foreach ($parsed['unsupported'] as $note): ?><span class="dim">Niet te controleren: <?= h($note) ?></span><?php endforeach; ?>
                                        </span>
                                    <?php endif; ?>
                                </span>
                                <span class="task-progress"><?= (int) $task['progress'] ?>/<?= (int) $task['target'] ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </details>
        <?php endforeach; ?>
    </div>
    <p class="empty-state" id="obj-none" hidden>Geen objectives in deze selectie.</p>

    <dialog class="player-modal sbc-modal" id="sbc-modal" aria-labelledby="sbc-title">
        <button type="button" class="modal-close" data-close aria-label="Sluiten">&times;</button>
        <form class="sbc-body" method="dialog" id="sbc-form">
            <h2 id="sbc-title">SBC-teller</h2>
            <p class="hint" id="sbc-subtitle">Hoe vaak kun je een SBC doen met de spelers uit je club? Vul de eisen van de SBC in.</p>
            <div class="sbc-fields">
                <label class="field field-narrow">Spelers per SBC<input type="number" name="per" min="1" max="11" value="11"></label>
                <label class="field field-narrow">Min. OVR<input type="number" name="min" min="40" max="99" placeholder="—"></label>
                <label class="field field-narrow">Max. OVR<input type="number" name="max" min="40" max="99" placeholder="—"></label>
                <label class="field">Kwaliteit
                    <select name="quality">
                        <option value="">Alle</option>
                        <option value="bronze">Brons (t/m 64)</option>
                        <option value="silver">Zilver (65–74)</option>
                        <option value="gold">Goud (75+)</option>
                    </select>
                </label>
                <label class="field">Zeldzaamheid
                    <select name="rarity">
                        <option value="">Alle</option>
                        <option value="common">Alleen common</option>
                        <option value="rare">Alleen rare</option>
                    </select>
                </label>
                <label class="field field-narrow">Min. teamrating<input type="number" name="team" min="40" max="99" placeholder="—"></label>
                <label class="field field-narrow">Nog nodig<input type="number" name="needed" min="0" placeholder="—"></label>
            </div>
            <div class="sbc-checks">
                <label class="field-checkbox"><input type="checkbox" name="special"> Speciale kaarten meenemen (TOTW, promo's, Icons, Heroes, evo's)</label>
                <label class="field-checkbox"><input type="checkbox" name="squad" checked> Spelers uit je actieve squad bewaren</label>
                <label class="field-checkbox"><input type="checkbox" name="starter" checked> &starf;-spelers (altijd in de basis) bewaren</label>
                <label class="field-checkbox"><input type="checkbox" name="extras" checked> Spelers uit je SBC-opslag en niet toegewezen meenemen (<?= $extrasCount ?>)</label>
            </div>
            <div class="sbc-result" aria-live="polite">
                <div class="sbc-count"><b id="sbc-count">0</b><span>keer</span></div>
                <div class="sbc-explain">
                    <p id="sbc-line"></p>
                    <p id="sbc-needed-line"></p>
                </div>
            </div>
            <p class="hint">Telt de spelers in je club, SBC-opslag en niet toegewezen uit de laatste scan (zonder leenspelers).
                EA kan nog extra eisen hebben (bv. untradeable of een bepaald land).</p>
        </form>
    </dialog>
    <script>
    (function () {
        const cards = <?= json_encode($sbcCards) ?>;
        const dialog = document.getElementById('sbc-modal');
        const form = document.getElementById('sbc-form');
        if (!dialog || typeof dialog.showModal !== 'function') return;
        const num = (name) => { const v = parseInt(form.elements[name].value, 10); return Number.isNaN(v) ? null : v; };

        // Teamrating zoals EA die berekent: gemiddelde plus correctie voor spelers boven het gemiddelde.
        function teamRating(ratings) {
            const sum = ratings.reduce((a, b) => a + b, 0);
            const avg = sum / ratings.length;
            const correction = ratings.reduce((a, r) => a + Math.max(0, r - avg), 0);
            return Math.floor(Math.round(sum + correction) / ratings.length);
        }

        // Kun je k squads van 'per' spelers maken die elk de minimale teamrating halen?
        // Neem de sterkste per*k spelers en verdeel ze om en om (slang), zodat de squads gelijk opgaan.
        function feasible(ratings, per, k, minTeam) {
            const used = ratings.slice(0, per * k);
            const squads = Array.from({ length: k }, () => []);
            used.forEach((r, i) => {
                const round = Math.floor(i / k);
                const pos = round % 2 === 0 ? i % k : k - 1 - (i % k);
                squads[pos].push(r);
            });
            return squads.every((squad) => teamRating(squad) >= minTeam);
        }

        function update() {
            const per = Math.max(1, num('per') || 11);
            const min = num('min'), max = num('max'), team = num('team'), needed = num('needed');
            const quality = form.elements.quality.value, rarity = form.elements.rarity.value;
            const eligible = cards.filter((c) =>
                (min === null || c.r >= min) && (max === null || c.r <= max)
                && (!quality || c.q === quality)
                && (!rarity || (rarity === 'rare' ? c.rare : !c.rare))
                && (form.elements.special.checked || !c.special)
                && !(form.elements.squad.checked && c.squad)
                && !(form.elements.starter.checked && c.starter)
                && (form.elements.extras.checked || !c.extra));
            const ratings = eligible.map((c) => c.r).sort((a, b) => b - a);

            let times = Math.floor(ratings.length / per);
            if (team !== null && times > 0) {
                let lo = 0, hi = times;
                while (lo < hi) {
                    const mid = Math.ceil((lo + hi) / 2);
                    if (feasible(ratings, per, mid, team)) lo = mid; else hi = mid - 1;
                }
                times = lo;
            }
            document.getElementById('sbc-count').textContent = times;
            document.getElementById('sbc-line').textContent = `${ratings.length} spelers voldoen aan de filters` +
                (team !== null ? `; met een teamrating van minimaal ${team} kun je ${times} squad${times === 1 ? '' : 's'} van ${per} maken.` : ` (${per} per SBC).`);
            const neededLine = document.getElementById('sbc-needed-line');
            neededLine.className = '';
            if (needed === null || needed === 0) {
                neededLine.textContent = needed === 0 ? 'Deze objective is al gehaald.' : '';
            } else if (times >= needed) {
                neededLine.textContent = `Genoeg: je hebt er ${needed} nodig.`;
                neededLine.className = 'is-ok';
            } else {
                const short = (needed - times) * per;
                neededLine.textContent = `Je hebt er ${needed} nodig: nog ${needed - times} te weinig (ongeveer ${short} spelers extra).`;
                neededLine.className = 'is-short';
            }
        }

        document.querySelectorAll('[data-sbc-open]').forEach((button) => {
            button.addEventListener('click', (event) => {
                event.preventDefault();
                document.getElementById('sbc-title').textContent = button.dataset.sbcTitle || 'SBC-teller';
                form.elements.needed.value = button.dataset.sbcNeeded || '';
                update();
                dialog.showModal();
            });
        });
        form.addEventListener('input', update);
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog || event.target.closest('[data-close]')) dialog.close();
        });
    })();
    </script>

    <script>
    (function () {
        const status = document.getElementById('obj-status');
        const category = document.getElementById('obj-category');
        const text = document.getElementById('obj-text');
        const count = document.getElementById('obj-count');
        const none = document.getElementById('obj-none');
        const cards = [...document.querySelectorAll('.objective-card')];
        const open = ['claimable', 'in_progress', 'not_started', 'upcoming'];

        const tabs = [...document.querySelectorAll('.obj-tab')];
        const seasonCard = document.getElementById('season-card');
        const seasonNote = document.getElementById('season-rewards');
        const filterBar = status.closest('.filter-bar');

        function apply() {
            const q = text.value.trim().toLowerCase();
            const isSeason = category.value === 'season';
            let visible = 0;
            cards.forEach((card) => {
                const s = card.dataset.status;
                const show = !isSeason
                    && (status.value === '' || (status.value === 'open' ? open.includes(s) : s === status.value))
                    && (!category.value || card.dataset.category === category.value)
                    && (!q || card.dataset.search.includes(q));
                card.hidden = !show;
                if (show) visible++;
            });
            if (seasonCard) seasonCard.hidden = !(category.value === '' || isSeason);
            seasonNote.hidden = !isSeason;
            filterBar.hidden = isSeason;
            document.getElementById('obj-summary').hidden = isSeason;
            count.textContent = `${visible} van ${cards.length}`;
            none.hidden = visible > 0 || isSeason;
        }

        function selectTab(value) {
            const tab = tabs.find((t) => t.dataset.tab === value) || tabs[0];
            tabs.forEach((t) => t.setAttribute('aria-selected', String(t === tab)));
            category.value = tab.dataset.tab;
            apply();
        }
        tabs.forEach((tab) => tab.addEventListener('click', () => {
            selectTab(tab.dataset.tab);
            history.replaceState(null, '', tab.dataset.tab ? '#' + encodeURIComponent(tab.dataset.tab) : location.pathname + location.search);
        }));

        [status, text].forEach((el) => el.addEventListener('input', apply));
        selectTab(decodeURIComponent(location.hash.slice(1)));
    })();
    </script>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
