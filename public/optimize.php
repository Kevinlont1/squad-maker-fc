<?php
require_once __DIR__ . '/_bootstrap.php';

$players = PlayerRepository::all();
$formations = Formations::all();

$formationParam = $_GET['formation'] ?? 'auto';
$defendersParam = $_GET['defenders'] ?? '';
// Minimale chemistry waar de opstelling aan moet voldoen (0 = niet meewegen).
$chemOptions = [0 => 'Niet meewegen', 20 => 'Minimaal 20', 25 => 'Minimaal 25', 28 => 'Minimaal 28', 30 => 'Minimaal 30', 33 => 'Maximaal (33)'];
$chemTarget = (int) ($_GET['chem'] ?? 30);
if (!isset($chemOptions[$chemTarget])) {
    $chemTarget = 30;
}
$wantAi = isset($_GET['ai']);

// Spelers vastzetten (moeten in de basis) of uitsluiten (doen niet mee).
// Zolang je zelf niets kiest, staan je "altijd in de basis"-spelers (★) vast.
$playersById = [];
foreach ($players as $player) {
    $playersById[(int) $player['id']] = $player;
}
$picked = isset($_GET['picked']);
$idList = static fn($value): array => array_values(array_unique(array_filter(
    array_map('intval', (array) $value),
    static fn(int $id) => isset($playersById[$id])
)));
$mustIds = $picked
    ? $idList($_GET['in'] ?? [])
    : array_map('intval', array_column(array_filter($players, static fn($p) => !empty($p['always_starter'])), 'id'));
$outIds = array_values(array_diff($idList($_GET['out'] ?? []), $mustIds));

// Posities die in minstens één formatie voorkomen (in de volgorde van de labels).
$formationPositions = array_values(array_intersect(
    array_keys(PositionCompatibility::LABELS),
    array_unique(array_merge(...array_map(static fn($slots) => array_column($slots, 'position'), array_values($formations))))
));
// Vaste spelers kunnen ook op een specifieke positie vastgezet worden: pos[id]=CODE.
$pinned = [];
foreach ((array) ($_GET['pos'] ?? []) as $id => $code) {
    if (in_array((int) $id, $mustIds, true) && in_array($code, $formationPositions, true)) {
        $pinned[(int) $id] = $code;
    }
}

// Restricties: alleen spelers die hieraan voldoen doen mee (bv. een volledig Nederlands team).
$restrictionFields = ['nation' => 'Land', 'league' => 'Competitie', 'club' => 'Club'];
$restrictionOptions = [];
foreach (array_keys($restrictionFields) as $field) {
    $values = array_filter(array_map(static fn($p) => trim((string) ($p[$field] ?? '')), $players), 'strlen');
    $counted = array_count_values($values);
    uksort($counted, static fn($a, $b) => [$counted[$b], $a] <=> [$counted[$a], $b]);
    $restrictionOptions[$field] = $counted;
}
$restrictions = [];
foreach (array_keys($restrictionFields) as $field) {
    $value = trim((string) ($_GET[$field] ?? ''));
    $restrictions[$field] = isset($restrictionOptions[$field][$value]) ? $value : '';
}
$restrictions['min_ovr'] = max(0, min(99, (int) ($_GET['min_ovr'] ?? 0)));
$restrictions['no_loans'] = !empty($_GET['no_loans']);
$hasRestrictions = (bool) array_filter($restrictions);

// Objective-eisen: minimaal zoveel spelers van een land/competitie/club in de basis,
// bv. "min. 3 spelers uit France" (req[]=nation|France|3). Komen o.a. van de objectives-pagina.
$requirements = [];
$requirementInput = (array) ($_GET['req'] ?? []);
if (trim((string) ($_GET['req_new'] ?? '')) !== '') {
    $requirementInput[] = $_GET['req_new'] . '|' . (int) ($_GET['req_new_min'] ?? 1);
}
foreach ($requirementInput as $raw) {
    [$field, $value, $min] = array_pad(explode('|', (string) $raw, 3), 3, '');
    if (isset($restrictionFields[$field], $restrictionOptions[$field][$value])) {
        $requirements[$field . '|' . $value] = ['field' => $field, 'value' => (string) $value, 'min' => max(1, min(11, (int) $min))];
    }
}
$requirements = array_values($requirements);
$requirementParam = static fn(array $list): array => array_map(static fn($r) => $r['field'] . '|' . $r['value'] . '|' . $r['min'], $list);
$objectiveLabel = mb_substr(trim((string) ($_GET['obj'] ?? '')), 0, 300);
$requirementLabel = static function (array $r): string {
    $what = ['club' => 'van club ', 'league' => 'uit de ', 'nation' => 'uit '][$r['field']] . $r['value'];
    return 'min. ' . $r['min'] . ' ' . ($r['min'] === 1 ? 'speler' : 'spelers') . ' ' . $what;
};

// Welke objective-eisen een speler helpt halen (voor de markering op het veld).
$matchedRequirements = static function (array $player) use ($requirements): array {
    $labels = [];
    foreach ($requirements as $requirement) {
        if (ChemistryOptimizer::matches($player, $requirement)) {
            $labels[] = $requirement['value'];
        }
    }
    return array_values(array_unique($labels));
};

$matchesRestrictions = static function (array $player) use ($restrictions): bool {
    foreach (['nation', 'league', 'club'] as $field) {
        if ($restrictions[$field] !== '' && trim((string) ($player[$field] ?? '')) !== $restrictions[$field]) {
            return false;
        }
    }
    if ($restrictions['min_ovr'] > 0 && (int) $player['overall_rating'] < $restrictions['min_ovr']) {
        return false;
    }
    return !($restrictions['no_loans'] && !empty($player['is_loan']));
};

$pool = [];
$lockedOutsideFilter = [];
foreach ($players as $player) {
    $id = (int) $player['id'];
    if (in_array($id, $outIds, true)) {
        continue;
    }
    if (!$matchesRestrictions($player)) {
        if (in_array($id, $mustIds, true)) {
            $lockedOutsideFilter[] = $player['name'];
        }
        continue;
    }
    $player['always_starter'] = in_array($id, $mustIds, true) ? 1 : 0;
    $player['locked_position'] = $pinned[$id] ?? null;
    $pool[] = $player;
}

/** Link naar deze pagina met dezelfde instellingen, maar andere vaste/uitgesloten spelers (en vaste posities). */
$linkWith = static function (array $in, array $out, ?array $pos = null, ?array $reqs = null)
    use ($formationParam, $defendersParam, $chemTarget, $wantAi, $pinned, $restrictions, $requirements, $requirementParam, $objectiveLabel): string {
    $in = array_values(array_unique($in));
    $query = ['formation' => $formationParam, 'defenders' => $defendersParam, 'chem' => $chemTarget, 'picked' => 1,
        'in' => $in, 'out' => array_values(array_unique($out)),
        'pos' => array_intersect_key($pos ?? $pinned, array_flip($in)),
        'req' => $requirementParam($reqs ?? $requirements)]
        + array_filter($restrictions) + array_filter(['obj' => $objectiveLabel]);
    if ($wantAi) {
        $query['ai'] = 1;
    }
    return url('/optimize.php') . '?' . http_build_query($query) . '#resultaat';
};
$without = static fn(array $ids, int $id): array => array_values(array_diff($ids, [$id]));

// De manager van je actieve EA-squad telt mee voor chemistry (uit de laatste scan).
$manager = EaDataRepository::activeManager();

$result = null;
$error = null;
$aiText = null;
$aiError = null;

if ($players) {
    try {
        if ($formationParam === 'auto' || !isset($formations[$formationParam])) {
            $candidateFormations = $formations;
            if ($defendersParam !== '') {
                $candidateFormations = Formations::filterByDefenderCount($formations, (int) $defendersParam);
            }
            $result = $chemTarget > 0 || $requirements
                ? ChemistryOptimizer::bestFormation($pool, $candidateFormations, $chemTarget, $manager, $requirements)
                : Optimizer::bestFormation($pool, $candidateFormations);
        } else {
            $result = $chemTarget > 0 || $requirements
                ? ChemistryOptimizer::bestLineup($pool, $formations[$formationParam], $chemTarget, $manager, $requirements)
                : Optimizer::bestLineup($pool, $formations[$formationParam]);
            $result['formation'] = $formationParam;
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }

    // Chemistry en EA-rating van de berekende opstelling. Voor de rating telt EA ook de
    // 7 wissels mee; daarvoor nemen we de 7 sterkste spelers van de bank.
    $teamStats = null;
    if ($result) {
        $chemistry = Chemistry::forLineup($result['assignments'], 'positions', $manager);
        $starters = array_values(array_filter(array_column($result['assignments'], 'player')));
        $subs = $result['bench'];
        usort($subs, static fn($a, $b) => (int) $b['overall_rating'] <=> (int) $a['overall_rating']);
        $subs = array_slice($subs, 0, 7);
        $teamStats = [
            'chemistry' => $chemistry['total'],
            'chem_per_slot' => $chemistry['per_slot'],
            'off_position' => count(array_filter($chemistry['per_slot'], static fn($c) => $c === 0)),
            'rating' => Chemistry::teamRating(array_map(static fn($p) => (int) $p['overall_rating'], [...$starters, ...$subs])),
            'rating_xi' => Chemistry::teamRating(array_map(static fn($p) => (int) $p['overall_rating'], $starters)),
            'subs' => $subs,
            'with_evos' => (bool) array_filter([...$starters, ...$subs], static fn($p) => !empty($p['evolutions'])),
        ];
    }

    if ($wantAi && $result) {
        if (!AiAdvisor::isConfigured()) {
            $aiError = 'Geen ANTHROPIC_API_KEY ingesteld in .env — de opstelling zelf werkt wel, maar er is geen AI-toelichting beschikbaar.';
        } else {
            try {
                $aiText = AiAdvisor::explain($result);
            } catch (RuntimeException $e) {
                $aiError = $e->getMessage();
            }
        }
    }
}

// In de keuzelijst alleen spelers die aan de restricties voldoen (plus wie al vast of uit staat).
$pickerPlayers = array_values(array_filter($players, static fn($p) => $matchesRestrictions($p)
    || in_array((int) $p['id'], $mustIds, true) || in_array((int) $p['id'], $outIds, true)));
usort($pickerPlayers, static fn($a, $b) => [(int) $b['overall_rating'], $a['name']] <=> [(int) $a['overall_rating'], $b['name']]);

$pageTitle = 'Opstelling berekenen';
require __DIR__ . '/partials/header.php';
?>

<form method="get" action="<?= url('/optimize.php') ?>#resultaat" class="optimize-form">
    <input type="hidden" name="picked" value="1">
    <label class="field">
        Formatie
        <select name="formation">
            <option value="auto" <?= $formationParam === 'auto' ? 'selected' : '' ?>>Automatisch — beste van alle formaties</option>
            <?php foreach (array_keys($formations) as $name): ?>
                <option value="<?= h($name) ?>" <?= $formationParam === $name ? 'selected' : '' ?>><?= h($name) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">
        Aantal verdedigers <small>(alleen bij "Automatisch")</small>
        <select name="defenders">
            <option value="" <?= $defendersParam === '' ? 'selected' : '' ?>>Geen voorkeur</option>
            <?php foreach (Formations::availableDefenderCounts() as $count): ?>
                <option value="<?= $count ?>" <?= $defendersParam === (string) $count ? 'selected' : '' ?>><?= $count ?> verdedigers</option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">
        Chemistry
        <select name="chem">
            <?php foreach ($chemOptions as $value => $label): ?>
                <option value="<?= $value ?>" <?= $chemTarget === $value ? 'selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field-checkbox">
        <input type="checkbox" name="ai" value="1" <?= $wantAi ? 'checked' : '' ?>>
        Vraag ook AI-toelichting
    </label>
    <button type="submit" class="btn btn-primary">Bereken</button>

    <?php if ($players): ?>
        <div class="restrictions">
            <div class="restrictions-head">
                <h3>Restricties</h3>
                <p class="hint">Alleen spelers die hieraan voldoen komen in de opstelling, bijvoorbeeld een volledig Nederlands team.</p>
            </div>
            <div class="restrictions-fields">
                <?php foreach ($restrictionFields as $field => $label): ?>
                    <label class="field">
                        <?= h($label) ?>
                        <select name="<?= $field ?>">
                            <option value="">Alle</option>
                            <?php foreach ($restrictionOptions[$field] as $value => $count): ?>
                                <option value="<?= h((string) $value) ?>" <?= $restrictions[$field] === (string) $value ? 'selected' : '' ?>><?= h((string) $value) ?> (<?= $count ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endforeach; ?>
                <label class="field field-narrow">
                    Minimale OVR
                    <input type="number" name="min_ovr" min="0" max="99" placeholder="—" value="<?= $restrictions['min_ovr'] ?: '' ?>">
                </label>
                <label class="field-checkbox">
                    <input type="checkbox" name="no_loans" value="1" <?= $restrictions['no_loans'] ? 'checked' : '' ?>>
                    Geen leenspelers
                </label>
            </div>

            <div class="requirements-block" id="eisen">
                <h4>Eisen voor een objective</h4>
                <p class="hint">Minimaal zoveel spelers van een land, competitie of club in je basis, bv. "Win 3 matches with min. 3 Liga BBVA MX players".
                    Vanaf de <a href="<?= url('/objectives.php') ?>">objectives</a> worden ze automatisch ingevuld.</p>
                <?php if ($objectiveLabel !== ''): ?><input type="hidden" name="obj" value="<?= h($objectiveLabel) ?>"><?php endif; ?>
                <?php if ($requirements): ?>
                    <div class="requirement-chips">
                        <?php foreach ($requirements as $index => $requirement): ?>
                            <input type="hidden" name="req[]" value="<?= h($requirementParam([$requirement])[0]) ?>">
                            <span class="requirement-chip"><?= h($requirementLabel($requirement)) ?>
                                <a href="<?= h($linkWith($mustIds, $outIds, null, array_values(array_diff_key($requirements, [$index => true])))) ?>" title="Eis weghalen" aria-label="Eis weghalen">&times;</a></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="restrictions-fields">
                    <label class="field field-narrow">
                        Minimaal
                        <input type="number" name="req_new_min" min="1" max="11" value="1">
                    </label>
                    <label class="field">
                        spelers van
                        <select name="req_new">
                            <option value="">Kies land, competitie of club</option>
                            <?php foreach ($restrictionFields as $field => $label): ?>
                                <optgroup label="<?= h($label) ?>">
                                    <?php foreach ($restrictionOptions[$field] as $value => $count): ?>
                                        <option value="<?= h($field . '|' . $value) ?>"><?= h((string) $value) ?> (<?= $count ?>)</option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit" class="btn btn-small">Eis toevoegen</button>
                </div>
            </div>
        </div>

        <div class="picker" id="picker">
            <div class="picker-head">
                <div>
                    <h3>Spelers kiezen</h3>
                    <p class="hint">Zet spelers <strong>vast</strong> die in de basis moeten, of zet ze <strong>uit</strong> als ze niet mee mogen doen.
                        De rest vult de app zo sterk mogelijk aan. <?= $picked ? '' : 'Je ★-spelers staan standaard vast.' ?></p>
                </div>
                <div class="picker-counts">
                    <span class="picker-count is-in"><b id="picker-in-count"><?= count($mustIds) ?></b>/11 vast</span>
                    <span class="picker-count is-out"><b id="picker-out-count"><?= count($outIds) ?></b> uit</span>
                </div>
            </div>
            <div class="picker-chips" id="picker-chips" aria-live="polite"></div>
            <div class="picker-tools">
                <input type="search" id="picker-search" placeholder="Zoek speler op naam, club of positie" aria-label="Speler zoeken">
                <button type="button" class="btn btn-small" id="picker-reset">Alles vrijgeven</button>
            </div>
            <ul class="picker-list" id="picker-list">
                <?php foreach ($pickerPlayers as $player): ?>
                    <?php $id = (int) $player['id']; $state = in_array($id, $mustIds, true) ? 'in' : (in_array($id, $outIds, true) ? 'out' : ''); ?>
                    <li class="picker-row<?= $state ? ' is-' . $state : '' ?>"
                        data-id="<?= $id ?>" data-name="<?= h($player['name']) ?>"
                        data-search="<?= h(mb_strtolower(implode(' ', [$player['name'], $player['club'], implode(' ', $player['positions'])]))) ?>">
                        <span class="picker-rating"><?= (int) $player['overall_rating'] ?></span>
                        <span class="picker-name"><?= h($player['name']) ?>
                            <small><?= h(implode(', ', $player['positions'])) ?><?= !empty($player['club']) ? ' · ' . h($player['club']) : '' ?></small>
                        </span>
                        <?php
                        $ownPositions = array_values(array_intersect($formationPositions, $player['positions']));
                        $otherPositions = array_values(array_diff($formationPositions, $ownPositions));
                        $pin = $pinned[$id] ?? '';
                        ?>
                        <select class="picker-pos" name="pos[<?= $id ?>]" aria-label="Positie voor <?= h($player['name']) ?>" title="Op welke positie moet deze speler staan?">
                            <option value="">Elke pos.</option>
                            <optgroup label="Eigen posities">
                                <?php foreach ($ownPositions as $code): ?>
                                    <option value="<?= h($code) ?>" <?= $pin === $code ? 'selected' : '' ?>><?= h($code) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                            <optgroup label="Andere posities">
                                <?php foreach ($otherPositions as $code): ?>
                                    <option value="<?= h($code) ?>" <?= $pin === $code ? 'selected' : '' ?>><?= h($code) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        </select>
                        <label class="picker-toggle is-in" title="Moet in de basis">
                            <input type="checkbox" name="in[]" value="<?= $id ?>" <?= $state === 'in' ? 'checked' : '' ?>> Vast
                        </label>
                        <label class="picker-toggle is-out" title="Doet niet mee">
                            <input type="checkbox" name="out[]" value="<?= $id ?>" <?= $state === 'out' ? 'checked' : '' ?>> Uit
                        </label>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</form>

<?php if (!$players): ?>
    <p class="empty-state">Je hebt nog geen spelers. <a href="<?= url('/player_form.php') ?>">Voeg eerst spelers toe</a> voordat je een opstelling kunt berekenen.</p>
<?php elseif ($error): ?>
    <p class="error" id="resultaat"><?= h($error) ?>
        <?php if ($hasRestrictions): ?><br>Er voldoen <?= count($pool) ?> spelers aan je restricties; maak ze wat ruimer.<?php endif; ?></p>
<?php elseif ($result): ?>

    <div class="result-summary" id="resultaat">
        <?php if ($objectiveLabel !== ''): ?>
            <p class="objective-for"><span class="badge badge-evo">Objective</span> <?= h($objectiveLabel) ?></p>
        <?php endif; ?>
        <h2>Formatie: <?= h($result['formation']) ?></h2>
        <?php if ($requirements): ?>
            <?php $requirementStatus = $result['requirements'] ?? []; ?>
            <div class="requirement-chips is-result">
                <?php foreach ($requirementStatus as $requirement): ?>
                    <?php $met = $requirement['count'] >= $requirement['min']; ?>
                    <span class="requirement-chip <?= $met ? 'is-met' : 'is-missing' ?>"><?= $met ? '&#10003;' : '&#10007;' ?> <?= h($requirementLabel($requirement)) ?> (<?= (int) $requirement['count'] ?>/<?= (int) $requirement['min'] ?>)</span>
                <?php endforeach; ?>
            </div>
            <?php if (($result['requirements_shortfall'] ?? 0) > 0): ?>
                <p class="warning-text">Niet aan alle eisen te voldoen met je club<?= $hasRestrictions || $outIds ? ' (met deze restricties en uitgesloten spelers)' : '' ?>. Dit komt er het dichtst bij.</p>
            <?php endif; ?>
        <?php endif; ?>
        <div class="team-stats">
            <div class="team-stat is-rating" title="EA-rating van je 11 basisspelers plus de 7 sterkste spelers op de bank als wissels (zo rekent EA). Alleen de basis: <?= (int) $teamStats['rating_xi'] ?>.">
                <span>Rating</span><b><?= (int) $teamStats['rating'] ?></b>
                <small><?= $teamStats['with_evos'] ? 'incl. geplande evo\'s' : 'met 7 beste wissels' ?></small>
            </div>
            <?php $chemClass = $teamStats['chemistry'] >= 30 ? 'is-good' : ($teamStats['chemistry'] >= 20 ? 'is-ok' : 'is-low'); ?>
            <div class="team-stat is-chem <?= $chemClass ?>" title="Chemistry volgens de EA-regels (club, competitie, land, Icons/Heroes)<?= $manager ? ', met je manager ' . h(trim(($manager['name'] ?? '') . ' (' . implode(' · ', array_filter([$manager['nation'] ?? null, $manager['league'] ?? null])) . ')')) : '. Nog geen manager bekend: scan en importeer je club opnieuw' ?>.">
                <span>Chemistry</span><b><?= (int) $teamStats['chemistry'] ?><em>/33</em></b>
                <small><?php if ($chemTarget > 0): ?>doel <?= $chemTarget ?><?= $teamStats['chemistry'] >= $chemTarget ? ' &#10003;' : ' niet gehaald' ?><?php else: ?><?= $teamStats['off_position'] ? $teamStats['off_position'] . ' buiten positie' : 'niet meegewogen' ?><?php endif; ?></small>
            </div>
            <div class="team-stat" title="Positiescore van de app: hoe goed de stats van elke speler bij de positie passen.">
                <span>Positiescore</span><b><?= number_format($result['average_score'], 1) ?></b>
                <small>totaal <?= number_format($result['total_score'], 1) ?></small>
            </div>
        </div>
        <p class="hint manager-line">
            <?php if ($manager): ?>
                Manager: <strong><?= h($manager['name'] ?? 'onbekend') ?></strong>
                <?php $managerLinks = array_filter([$manager['nation'] ?? null, $manager['league'] ?? null]); ?>
                <?php if ($managerLinks): ?>(<?= h(implode(' · ', $managerLinks)) ?>)<?php endif; ?>,
                uit je actieve EA-squad. Telt mee voor de chemistry.
            <?php else: ?>
                Nog geen manager bekend. Scan en importeer je club opnieuw, dan telt de manager van je actieve squad mee voor de chemistry.
            <?php endif; ?>
        </p>
        <?php if ($chemTarget > 0 && $teamStats['chemistry'] < $chemTarget): ?>
            <p class="warning-text">Chemistry <?= $chemTarget ?> is met deze spelers<?= $mustIds || $outIds ? ', vastgezette en uitgesloten spelers' : '' ?> niet gevonden;
                dit is de opstelling met de hoogste chemistry (<?= (int) $teamStats['chemistry'] ?>). Kies een lager doel of maak spelers los.</p>
        <?php endif; ?>
        <?php if ($hasRestrictions): ?>
            <p class="restriction-chips"><span class="hint">Restricties:</span>
                <?php foreach (array_filter([
                    $restrictions['nation'], $restrictions['league'], $restrictions['club'],
                    $restrictions['min_ovr'] ? 'OVR ' . $restrictions['min_ovr'] . '+' : '',
                    $restrictions['no_loans'] ? 'geen leenspelers' : '',
                ]) as $label): ?>
                    <span class="badge badge-primary"><?= h($label) ?></span>
                <?php endforeach; ?>
                <span class="hint">(<?= count($pool) ?> spelers voldoen)</span>
            </p>
        <?php endif; ?>
        <?php if ($lockedOutsideFilter): ?>
            <p class="warning-text">Niet meegenomen omdat ze niet aan je restricties voldoen: <?= h(implode(', ', $lockedOutsideFilter)) ?>.</p>
        <?php endif; ?>
        <?php if ($mustIds || $outIds): ?>
            <p><?= implode(' &middot; ', array_filter([
                $mustIds ? count($mustIds) . ' vastgezet' : '',
                $outIds ? count($outIds) . ' uitgesloten' : '',
            ])) ?></p>
        <?php endif; ?>
        <p class="hint">Tip: op het veld zet <b>&#128274;</b> een speler vast in de basis of maakt die weer los, <b>&#128204;</b> zet een speler vast op precies die positie
            en <b>&times;</b> haalt een speler eruit. Met <b>+ basis</b> bij de bank zet je iemand erin.</p>
    </div>

    <?php if (!empty($result['warnings'])): ?>
        <ul class="warnings">
            <?php foreach ($result['warnings'] as $warning): ?>
                <li><?= h($warning) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <div class="pitch pitch-cards">
        <?php foreach ($result['assignments'] as $slot): ?>
            <?php $slotId = $slot['player'] ? (int) $slot['player']['id'] : 0; $isLocked = $slotId && in_array($slotId, $mustIds, true); $isPinned = $isLocked && isset($pinned[$slotId]); ?>
            <?php $slotReqs = $slot['player'] ? $matchedRequirements($slot['player']) : []; ?>
            <div class="pitch-slot<?= $isLocked ? ' is-locked' : '' ?><?= $isPinned ? ' is-pinned' : '' ?><?= $slotReqs ? ' is-req' : '' ?>" style="left: <?= (float) $slot['x'] ?>%; top: <?= (float) $slot['y'] ?>%;">
                <div class="pitch-slot-position"><?= h($slot['position']) ?></div>
                <?php if ($slot['player']): ?>
                    <div class="pitch-card" title="<?= h($slot['player']['name'] . ($slot['role'] ? ' – ' . $slot['role'] : '') . ($slotReqs ? ' – telt mee voor: ' . implode(', ', $slotReqs) : '')) ?>">
                        <?php $player = $slot['player']; $cardMini = true; require __DIR__ . '/partials/player_card.php'; $cardMini = false; ?>
                        <?php if (!empty($slot['player']['evolutions'])): ?>
                            <div class="pitch-slot-evo" title="<?= h(implode(', ', array_column($slot['player']['evolutions'], 'name'))) ?>">evo &times;<?= count($slot['player']['evolutions']) ?></div>
                        <?php endif; ?>
                        <?php if ($slotReqs): ?>
                            <div class="pitch-slot-req"><?= h(implode(' · ', $slotReqs)) ?></div>
                        <?php endif; ?>
                    </div>
                    <?php $chem = $teamStats['chem_per_slot'][$slot['slot_index']] ?? null; ?>
                    <div class="pitch-slot-meta">
                        <?php if ($chem !== null): ?>
                            <span class="chem-dots<?= $chem === 0 ? ' is-zero' : '' ?>" title="Chemistry <?= $chem ?>/3<?= $chem === 0 && !in_array($slot['position'], $slot['player']['positions'], true) ? ' (buiten positie)' : '' ?>"><?= str_repeat('&#9679;', $chem) . str_repeat('&#9675;', 3 - $chem) ?></span>
                        <?php endif; ?>
                        <span class="pitch-slot-score" title="Positiescore"><?= number_format($slot['score'], 1) ?></span>
                    </div>
                    <?php if ($slot['role']): ?>
                        <div class="pitch-slot-role"><?= h($slot['role']) ?></div>
                    <?php endif; ?>
                    <div class="pitch-slot-actions">
                        <?php $slotName = h($slot['player']['name']); $slotPos = h($slot['position']); ?>
                        <?php if ($isLocked): ?>
                            <a class="is-active" href="<?= h($linkWith($without($mustIds, $slotId), $outIds)) ?>" title="Losmaken: de app mag deze speler weer wisselen" aria-label="<?= $slotName ?> losmaken">&#128274;</a>
                        <?php else: ?>
                            <a href="<?= h($linkWith([...$mustIds, $slotId], $outIds)) ?>" title="Vastzetten in de basis (positie mag de app kiezen)" aria-label="<?= $slotName ?> vastzetten">&#128274;</a>
                        <?php endif; ?>
                        <?php if ($isPinned): ?>
                            <a class="is-active" href="<?= h($linkWith($mustIds, $outIds, array_diff_key($pinned, [$slotId => true]))) ?>" title="Niet meer vast op <?= $slotPos ?> (blijft wel in de basis)" aria-label="<?= $slotName ?> niet meer vast op <?= $slotPos ?>">&#128204;</a>
                        <?php else: ?>
                            <a href="<?= h($linkWith([...$mustIds, $slotId], $outIds, [$slotId => $slot['position']] + $pinned)) ?>" title="Vastzetten op <?= $slotPos ?>" aria-label="<?= $slotName ?> vastzetten op <?= $slotPos ?>">&#128204;</a>
                        <?php endif; ?>
                        <a href="<?= h($linkWith($without($mustIds, $slotId), [...$outIds, $slotId])) ?>" title="Uit de opstelling halen" aria-label="<?= h($slot['player']['name']) ?> uitsluiten">&times;</a>
                    </div>
                <?php else: ?>
                    <div class="pitch-slot-name pitch-slot-empty">leeg</div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($outIds): ?>
        <div class="excluded-list">
            <span class="hint">Uitgesloten:</span>
            <?php foreach ($outIds as $id): ?>
                <a class="picker-chip is-out" href="<?= h($linkWith($mustIds, $without($outIds, $id))) ?>" title="Weer meedoen">
                    <?= h($playersById[$id]['name']) ?> <span aria-hidden="true">&#8634;</span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <h2>Rollen instellen</h2>
    <p class="hint">Dit is een suggestie op basis van de stats van elke speler — zodra het team bekend is,
        kun je 'm hieronder aanpassen naar wat jij in het tactieken-scherm (FC IQ) wil instellen.
        De Focus (Balanced/Attack/Defend/...) kies je zelf, afhankelijk van hoe aanvallend je wil spelen.</p>
    <div class="table-wrap">
        <table class="players-table">
            <thead>
                <tr><th>Positie</th><th>Speler</th><th>Rol</th></tr>
            </thead>
            <tbody>
            <?php foreach ($result['assignments'] as $slot): ?>
                <?php if ($slot['player']): ?>
                    <?php $roleOptions = PositionCompatibility::roleNamesFor($slot['position']); ?>
                    <tr>
                        <td><span class="badge badge-primary"><?= h($slot['position']) ?></span></td>
                        <td class="player-name"><?= h($slot['player']['name']) ?>
                            <?php if (in_array((int) $slot['player']['id'], $mustIds, true)): ?><span class="badge badge-starter"><?= isset($pinned[(int) $slot['player']['id']]) ? '&#128204; vast op ' . h($pinned[(int) $slot['player']['id']]) : '&#128274; vast' ?></span><?php endif; ?>
                            <?php $player = $slot['player']; require __DIR__ . '/partials/evo_badges.php'; ?>
                            <?php foreach ($matchedRequirements($slot['player']) as $reqLabel): ?><span class="badge badge-req" title="Telt mee voor de objective-eis"><?= h($reqLabel) ?></span><?php endforeach; ?>
                        </td>
                        <td>
                            <?php if ($roleOptions): ?>
                                <select class="role-select" name="role_slot_<?= (int) $slot['slot_index'] ?>">
                                    <?php foreach ($roleOptions as $roleName): ?>
                                        <option value="<?= h($roleName) ?>" <?= $roleName === $slot['role'] ? 'selected' : '' ?>><?= h($roleName) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($wantAi): ?>
        <section class="ai-advice">
            <h2>AI-toelichting</h2>
            <?php if ($aiError): ?>
                <p class="error"><?= h($aiError) ?></p>
            <?php elseif ($aiText): ?>
                <div class="ai-text"><?= nl2br(h($aiText)) ?></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if (!empty($result['bench'])): ?>
        <h2>Bank (<?= count($result['bench']) ?>)</h2>
        <div class="table-wrap">
            <table class="players-table">
                <thead>
                    <tr>
                        <th>Naam</th><th>OVR</th><th>Posities</th>
                        <th>PAC</th><th>SHO</th><th>PAS</th><th>DRI</th><th>DEF</th><th>PHY</th><th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($result['bench'] as $player): ?>
                    <tr>
                        <td class="player-name"><?= h($player['name']) ?>
                            <?php require __DIR__ . '/partials/evo_badges.php'; ?>
                        </td>
                        <td class="rating"><?= (int) $player['overall_rating'] ?></td>
                        <td><?= h(implode(', ', $player['positions'])) ?></td>
                        <?php foreach (['pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat): ?>
                            <?php require __DIR__ . '/partials/stat_cell.php'; ?>
                        <?php endforeach; ?>
                        <td class="actions">
                            <a class="btn btn-small" href="<?= h($linkWith([...$mustIds, (int) $player['id']], $outIds)) ?>" title="Vastzetten in de basis">+ basis</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if (!empty($result['skipped_formations'])): ?>
        <details class="skipped">
            <summary>Overgeslagen formaties (<?= count($result['skipped_formations']) ?>)</summary>
            <ul>
                <?php foreach ($result['skipped_formations'] as $name => $reason): ?>
                    <li><?= h($name) ?>: <?= h($reason) ?></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

<?php endif; ?>

<?php if ($players): ?>
<script>
(function () {
    const list = document.getElementById('picker-list');
    const rows = [...list.querySelectorAll('.picker-row')];
    const chips = document.getElementById('picker-chips');
    const search = document.getElementById('picker-search');
    const inCount = document.getElementById('picker-in-count');
    const outCount = document.getElementById('picker-out-count');

    function render() {
        let nIn = 0, nOut = 0;
        chips.replaceChildren();
        rows.forEach((row) => {
            const isIn = row.querySelector('input[name="in[]"]').checked;
            const isOut = row.querySelector('input[name="out[]"]').checked;
            row.classList.toggle('is-in', isIn);
            row.classList.toggle('is-out', isOut);
            if (!isIn && !isOut) return;
            isIn ? nIn++ : nOut++;
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'picker-chip ' + (isIn ? 'is-in' : 'is-out');
            const pos = isIn ? row.querySelector('.picker-pos').value : '';
            chip.textContent = (isIn ? (pos ? '\u{1F4CC} ' : '\u{1F512} ') : '× ') + row.dataset.name + (pos ? ' · ' + pos : '');
            chip.title = 'Weghalen';
            chip.addEventListener('click', () => {
                row.querySelectorAll('input').forEach((input) => { input.checked = false; });
                row.querySelector('.picker-pos').value = '';
                render();
            });
            chips.append(chip);
        });
        inCount.textContent = nIn;
        inCount.parentElement.classList.toggle('is-over', nIn > 11);
        outCount.textContent = nOut;
    }

    list.addEventListener('change', (event) => {
        const input = event.target;
        if (input.matches('.picker-pos')) {
            // Een positie kiezen zet de speler meteen vast.
            if (input.value) {
                const row = input.closest('.picker-row');
                row.querySelector('input[name="in[]"]').checked = true;
                row.querySelector('input[name="out[]"]').checked = false;
            }
        } else if (input.checked) {
            // Vast en uit sluiten elkaar uit.
            input.closest('.picker-row').querySelectorAll('input').forEach((other) => {
                if (other !== input) other.checked = false;
            });
        }
        render();
    });

    search.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();
        rows.forEach((row) => { row.hidden = q !== '' && !row.dataset.search.includes(q); });
    });
    search.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });

    document.getElementById('picker-reset').addEventListener('click', () => {
        list.querySelectorAll('input').forEach((input) => { input.checked = false; });
        list.querySelectorAll('.picker-pos').forEach((select) => { select.value = ''; });
        render();
    });

    // Alleen posities van vaste spelers meesturen, anders wordt de URL onnodig lang.
    list.closest('form').addEventListener('submit', () => {
        rows.forEach((row) => {
            const select = row.querySelector('.picker-pos');
            select.disabled = !row.classList.contains('is-in') || select.value === '';
        });
    });
    // Na "terug" in de browser de selects weer bruikbaar maken.
    window.addEventListener('pageshow', () => {
        list.querySelectorAll('.picker-pos').forEach((select) => { select.disabled = false; });
    });

    render();
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
