<?php
/**
 * Knop om een evo af te vinken als "al gedaan" (of terug te zetten).
 * @var array $evo
 * @var string $doneBack URL om na het klikken naar terug te gaan
 */
?>
<form method="post" action="<?= url('/evolution_done.php') ?>" class="inline-form evo-done-form">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="slot" value="<?= (int) $evo['slot_id'] ?>">
    <input type="hidden" name="back" value="<?= h($doneBack) ?>">
    <?php if (!empty($evo['marked_done'])): ?>
        <input type="hidden" name="done" value="0">
        <button type="submit" class="btn btn-small" title="Weer tonen bij de beschikbare evolutions">Toch niet gedaan</button>
    <?php elseif (empty($evo['done'])): ?>
        <input type="hidden" name="done" value="1">
        <button type="submit" class="btn btn-small" title="Heb je deze evo al gedaan? Dan verdwijnt hij uit de lijsten en de evo-chain.">&#10003; Al gedaan</button>
    <?php endif; ?>
</form>
