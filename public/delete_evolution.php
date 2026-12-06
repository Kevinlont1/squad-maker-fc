<?php
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    EvolutionRepository::delete($id);
}

header('Location: ' . url('/evolutions.php') . '?deleted=1');
exit;
