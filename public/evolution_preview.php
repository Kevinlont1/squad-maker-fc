<?php
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}
require_csrf();

$slotId = (int) ($_POST['slot'] ?? 0);
$eaItemId = (string) ($_POST['item'] ?? '');
$evo = EaEvolutionRepository::find($slotId);
$player = null;
foreach (PlayerRepository::all() as $candidate) {
    if ((string) ($candidate['ea_item_id'] ?? '') === $eaItemId) {
        $player = $candidate;
        break;
    }
}

if (!$evo || !$player || !in_array($eaItemId, EaEvolutionRepository::eligibleBySlot()[$slotId] ?? [], true)) {
    flash('error', 'Deze speler past (volgens je laatste scan) niet in deze evolution.');
    header('Location: ' . url('/evolutions.php') . '#beschikbaar');
    exit;
}

$back = url('/evolution_ea.php') . '?slot=' . $slotId . '&item=' . rawurlencode($eaItemId) . '#resultaat';

switch ($_POST['action'] ?? '') {
    case 'fetch':
        set_time_limit(90);
        $result = ScannerRunner::preview($slotId, $eaItemId);
        if (!$result['ok']) {
            flash('error', $result['output'] ?: 'Het exacte resultaat kon niet opgehaald worden.');
            break;
        }
        try {
            EaEvolutionRepository::savePreview($slotId, $eaItemId, $result['preview']);
        } catch (InvalidArgumentException $e) {
            flash('error', 'EA gaf een onvolledig resultaat terug. Probeer het nog eens.');
            break;
        }
        $final = $result['preview']['final'];
        flash('ok', sprintf(
            '%s in %s: OVR %d → %d volgens EA.',
            $player['name'],
            $evo['name'],
            $result['preview']['base']['overall_rating'],
            $final['overall_rating']
        ));
        break;

    case 'plan':
        $preview = EaEvolutionRepository::previewsForSlot($slotId)[$eaItemId] ?? null;
        if (!$preview) {
            flash('error', 'Vraag eerst het exacte resultaat op.');
            break;
        }
        $plan = EaEvolutionRepository::planFromPreview($evo, $player, $preview);
        // Al eerder gepland? Dan die bijwerken in plaats van een dubbele aan te maken.
        $existingId = null;
        foreach (EvolutionRepository::all() as $existing) {
            if ($existing['name'] === $plan['data']['name']) {
                $existingId = (int) $existing['id'];
                break;
            }
        }
        $evolutionId = EvolutionRepository::save($existingId, $plan['data'], $plan['positions']);
        EvolutionRepository::attachToPlayer((int) $player['id'], $evolutionId);
        flash('ok', sprintf(
            '"%s" staat nu als geplande evo op %s. De opstelling en squads rekenen ermee; haal hem weg via het spelersformulier.',
            $plan['data']['name'],
            $player['name']
        ));
        break;

    default:
        http_response_code(400);
        exit('Onbekende actie.');
}

header('Location: ' . $back);
exit;
