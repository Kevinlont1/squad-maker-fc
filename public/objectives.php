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

$pageTitle = 'Objectives';
require __DIR__ . '/partials/header.php';
?>

<?php if (!$scannedAt): ?>
    <p class="empty-state">Nog geen objectives uit EA. <a href="<?= url('/club.php') ?>">Scan je club</a> om je objectives en voortgang hier te zien.</p>
<?php else: ?>
    <?php if ($season): ?>
        <section class="season-card">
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

    <div class="plan-summary">
        <div class="plan-stat plan-new"><strong><?= $counts['claimable'] ?></strong><span>klaar om te claimen</span></div>
        <div class="plan-stat plan-changed"><strong><?= $counts['in_progress'] ?></strong><span>bezig</span></div>
        <div class="plan-stat"><strong><?= $counts['not_started'] + $counts['upcoming'] ?></strong><span>nog niet begonnen</span></div>
        <div class="plan-stat"><strong><?= $counts['claimed'] ?></strong><span>afgerond</span></div>
    </div>
    <p class="hint">Uit je laatste club-import (<?= h(time_ago($scannedAt)) ?>). <a href="<?= url('/club.php') ?>">Opnieuw scannen</a> voor de actuele stand.</p>

    <div class="filter-bar">
        <select id="obj-status" aria-label="Status">
            <option value="open">Open (te claimen, bezig, niet begonnen)</option>
            <option value="claimable">Klaar om te claimen</option>
            <option value="in_progress">Bezig</option>
            <option value="claimed">Afgerond</option>
            <option value="">Alles</option>
        </select>
        <select id="obj-category" aria-label="Categorie">
            <option value="">Alle categorieën</option>
            <?php foreach ($categories as $category): ?><option value="<?= h($category) ?>"><?= h($category) ?></option><?php endforeach; ?>
        </select>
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
                    <span class="badge"><?= h($group['category']) ?></span>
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
                                <span class="task-text">
                                    <strong><?= h($task['title']) ?></strong>
                                    <?php if ($task['description'] && $task['description'] !== $task['title']): ?><small><?= h($task['description']) ?></small><?php endif; ?>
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

    <script>
    (function () {
        const status = document.getElementById('obj-status');
        const category = document.getElementById('obj-category');
        const text = document.getElementById('obj-text');
        const count = document.getElementById('obj-count');
        const none = document.getElementById('obj-none');
        const cards = [...document.querySelectorAll('.objective-card')];
        const open = ['claimable', 'in_progress', 'not_started', 'upcoming'];

        function apply() {
            const q = text.value.trim().toLowerCase();
            let visible = 0;
            cards.forEach((card) => {
                const s = card.dataset.status;
                const show = (status.value === '' || (status.value === 'open' ? open.includes(s) : s === status.value))
                    && (!category.value || card.dataset.category === category.value)
                    && (!q || card.dataset.search.includes(q));
                card.hidden = !show;
                if (show) visible++;
            });
            count.textContent = `${visible} van ${cards.length}`;
            none.hidden = visible > 0;
        }

        [status, category, text].forEach((el) => el.addEventListener('input', apply));
        apply();
    })();
    </script>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
