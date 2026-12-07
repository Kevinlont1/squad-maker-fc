<?php
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$id = isset($_POST['id']) && $_POST['id'] !== '' ? (int) $_POST['id'] : null;

$name = trim($_POST['name'] ?? '');
$primaryPosition = $_POST['primary_position'] ?? '';
$positions = array_values(array_filter(array_map('strval', $_POST['positions'] ?? [])));

if ($name === '' || $primaryPosition === '' || !array_key_exists($primaryPosition, PositionCompatibility::LABELS)) {
    http_response_code(422);
    exit('Naam en een geldige hoofdpositie zijn verplicht.');
}

// De hoofdpositie moet altijd meetellen, ook als de checkbox niet expliciet aangevinkt is.
if (!in_array($primaryPosition, $positions, true)) {
    $positions[] = $primaryPosition;
}

$clamp = static fn($v): int => max(1, min(99, (int) $v));

$data = [
    'name' => $name,
    'overall_rating' => $clamp($_POST['overall_rating'] ?? 0),
    'pace' => $clamp($_POST['pace'] ?? 0),
    'shooting' => $clamp($_POST['shooting'] ?? 0),
    'passing' => $clamp($_POST['passing'] ?? 0),
    'dribbling' => $clamp($_POST['dribbling'] ?? 0),
    'defending' => $clamp($_POST['defending'] ?? 0),
    'physical' => $clamp($_POST['physical'] ?? 0),
    'gk_rating' => $_POST['gk_rating'] !== '' && $_POST['gk_rating'] !== null ? $clamp($_POST['gk_rating']) : '',
    'always_starter' => isset($_POST['always_starter']) ? 1 : 0,
    'club' => trim($_POST['club'] ?? ''),
    'league' => trim($_POST['league'] ?? ''),
    'nation' => trim($_POST['nation'] ?? ''),
    'notes' => trim($_POST['notes'] ?? ''),
];

$evolutionIds = array_values(array_filter(array_map('intval', (array) ($_POST['evolutions'] ?? []))));

if ($id) {
    PlayerRepository::update($id, $data, $positions, $primaryPosition, $evolutionIds);
} else {
    PlayerRepository::create($data, $positions, $primaryPosition, $evolutionIds);
}

header('Location: ' . url('/players.php'));
exit;
