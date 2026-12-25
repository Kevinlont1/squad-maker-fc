<?php
require_once __DIR__ . '/_bootstrap.php';

// Zelf een evo bij een speler zetten die hij al eerder had, of er een weghalen.

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}
require_csrf();

$back = url('/evolutions.php') . '#geevolueerd';

if (($_POST['action'] ?? '') === 'delete') {
    EvolutionHistory::delete((int) ($_POST['id'] ?? 0));
    flash('ok', 'Evolution weggehaald bij de speler.');
} else {
    $itemId = (string) ($_POST['item'] ?? '');
    $name = trim((string) ($_POST['name'] ?? ''));
    if (!ctype_digit($itemId) || $name === '') {
        flash('error', 'Kies een evolution om toe te voegen.');
    } else {
        // Bekende evo? Dan het slot erbij, zodat hij herkend wordt.
        $stmt = Database::connection()->prepare(
            'SELECT slot_id FROM ea_evolutions WHERE name = ? UNION SELECT slot_id FROM ea_evolution_done WHERE name = ? LIMIT 1'
        );
        $stmt->execute([$name, $name]);
        $slotId = $stmt->fetchColumn();
        EvolutionHistory::addManual($itemId, $name, $slotId === false ? null : (int) $slotId);
        flash('ok', '"' . $name . '" staat nu bij de speler.');
    }
}
header('Location: ' . $back);
exit;
