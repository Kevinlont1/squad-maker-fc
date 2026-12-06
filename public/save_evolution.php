<?php
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$id = isset($_POST['id']) && $_POST['id'] !== '' ? (int) $_POST['id'] : null;
$name = trim($_POST['name'] ?? '');

if ($name === '') {
    http_response_code(422);
    exit('Naam is verplicht.');
}

$data = ['name' => mb_substr($name, 0, 100), 'notes' => mb_substr(trim($_POST['notes'] ?? ''), 0, 255)];
foreach (EvolutionRepository::STAT_BOOSTS as $column) {
    $data[$column] = max(-20, min(50, (int) ($_POST[$column] ?? 0)));
}

$positions = array_values(array_filter(
    array_map('strval', (array) ($_POST['positions'] ?? [])),
    static fn($code) => array_key_exists($code, PositionCompatibility::LABELS)
));

EvolutionRepository::save($id, $data, $positions);

header('Location: ' . url('/evolutions.php') . '?saved=1');
exit;
