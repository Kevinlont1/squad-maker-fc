<?php
require_once __DIR__ . '/_bootstrap.php';

// Een evo afvinken als "al gedaan" (of het vinkje weghalen).

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}
require_csrf();

$evo = EaEvolutionRepository::find((int) ($_POST['slot'] ?? 0));
$done = ($_POST['done'] ?? '') === '1';
$back = (string) ($_POST['back'] ?? '');
// Alleen terug naar een pagina van deze app (geen andere sites).
$base = rtrim(url('/'), '/') . '/';
if (!str_starts_with($back, $base) || str_contains($back, '//') || preg_match('/[\r\n\\]/', $back)) {
    $back = url('/evolutions.php') . '#beschikbaar';
}

if (!$evo) {
    flash('error', 'Evolution niet gevonden. Misschien is hij verlopen; scan je club opnieuw.');
} else {
    EaEvolutionRepository::markDone((int) $evo['slot_id'], (string) $evo['name'], $done);
    flash('ok', $done
        ? '"' . $evo['name'] . '" staat als gedaan en verdwijnt uit de beschikbare evolutions en de evo-chain.'
        : '"' . $evo['name'] . '" staat weer tussen de beschikbare evolutions.');
}
header('Location: ' . $back);
exit;
