<?php
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}
require_csrf();

$back = url('/club.php');

switch ($_POST['action'] ?? '') {
    case 'open_chrome':
        $result = ScannerRunner::openChrome();
        $result['ok']
            ? flash('ok', 'Chrome is geopend met de EA webapp. Log in (alleen de eerste keer), ga naar het Home-scherm en klik op "Scan mijn club".')
            : flash('error', $result['output']);
        break;

    case 'scan':
        set_time_limit(240);
        $result = ScannerRunner::scan();
        if ($result['ok']) {
            try {
                $scan = ClubImport::loadScan();
                flash('ok', $scan ? ClubImport::summary($scan) : $result['output']);
            } catch (RuntimeException $e) {
                flash('error', $e->getMessage());
            }
        } elseif ($result['exit'] === ScannerRunner::EXIT_NO_CHROME) {
            flash('error', "Het Chrome-venster van de scanner is niet open. Klik eerst op \"Open EA webapp\" en log in.");
        } else {
            flash('error', $result['output'] ?: 'Scannen mislukt.');
        }
        break;

    case 'import':
        try {
            $scan = ClubImport::loadScan();
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
            break;
        }
        // Is er tussen bekijken en importeren opnieuw gescand? Dan eerst opnieuw laten bekijken.
        if (!$scan || !hash_equals($scan['fingerprint'], (string) ($_POST['fingerprint'] ?? ''))) {
            flash('error', 'Er is intussen een nieuwere scan. Controleer de wijzigingen hieronder en importeer opnieuw.');
            $back .= isset($_POST['include_loans']) ? '?loans=1' : '';
            break;
        }

        $includeLoans = isset($_POST['include_loans']);
        $plan = ClubImport::plan($scan['players'], PlayerRepository::all(), $includeLoans);
        $counts = ClubImport::apply($plan, (array) ($_POST['delete_ids'] ?? []), $scan['scanned_at'], $scan);

        $extra = array_filter([
            $scan['evolutions'] !== null ? count($scan['evolutions']['items']) . ' evolutions' : null,
            $scan['squads'] !== null ? count($scan['squads']) . ' squads' : null,
            $scan['extras'] !== null ? count($scan['extras']) . ' spelers in SBC-opslag/niet toegewezen' : null,
            $scan['objectives'] !== null ? count($scan['objectives']['groups']) . ' objective-groepen' : null,
        ]);
        flash('ok', sprintf(
            'Club geïmporteerd: %d nieuw, %d bijgewerkt, %d verwijderd.%s',
            $counts['created'],
            $counts['updated'],
            $counts['deleted'],
            $extra ? ' Ook bijgewerkt: ' . implode(', ', $extra) . '.' : ''
        ));
        $back = url('/players.php');
        break;

    default:
        http_response_code(400);
        exit('Onbekende actie.');
}

header('Location: ' . $back);
exit;
