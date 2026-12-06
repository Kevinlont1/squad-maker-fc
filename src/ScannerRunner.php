<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

/**
 * Start de Node-scanner (scanner/) vanuit de app. Draait het commando zonder
 * shell (proc_open met een array), zodat er niets geïnjecteerd kan worden.
 */
final class ScannerRunner
{
    private const SCANNER_DIR = __DIR__ . '/../scanner';

    /** Exitcodes van scanner/scan.js */
    public const EXIT_NO_CHROME = 2;

    public static function isInstalled(): bool
    {
        return is_dir(self::SCANNER_DIR . '/node_modules/playwright-core');
    }

    /** @return array{ok: bool, exit: int, output: string} */
    public static function scan(): array
    {
        return self::runNode('scan.js', 180);
    }

    /** Opent het Chrome-venster van de scanner (met de EA webapp). */
    public static function openChrome(): array
    {
        return self::runNode('open-chrome.js', 20);
    }

    /**
     * Vraagt EA's exacte resultaat op van een evolution voor één kaart.
     *
     * @return array{ok: bool, exit: int, output: string, preview: ?array} output = melding bij een fout
     */
    public static function preview(int $slotId, string $eaItemId): array
    {
        if ($slotId <= 0 || !ctype_digit($eaItemId)) {
            return ['ok' => false, 'exit' => -1, 'output' => 'Ongeldige evolution of speler.', 'preview' => null];
        }
        $result = self::runNode('preview.js', 60, [(string) $slotId, $eaItemId]);
        $preview = $result['ok'] ? json_decode($result['stdout'], true) : null;
        if ($result['ok'] && !is_array($preview)) {
            return ['ok' => false, 'exit' => -1, 'output' => 'De preview gaf geen leesbaar resultaat.', 'preview' => null];
        }

        return ['ok' => $result['ok'], 'exit' => $result['exit'], 'output' => $result['stderr'] ?: $result['output'], 'preview' => $preview];
    }

    /** @return array{ok: bool, exit: int, output: string, stdout: string, stderr: string} */
    private static function runNode(string $script, int $timeoutSeconds, array $args = []): array
    {
        $node = self::findNode();
        if ($node === null) {
            return self::failure('Node.js niet gevonden. Installeer Node.js of zet NODE_BINARY in .env.');
        }
        if (!self::isInstalled()) {
            return self::failure('De scanner is nog niet geïnstalleerd. Draai eenmalig: cd scanner && npm install');
        }

        $process = proc_open(
            [$node, $script, ...$args],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            realpath(self::SCANNER_DIR)
        );
        if (!is_resource($process)) {
            return self::failure('Kon de scanner niet starten.');
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $deadline = time() + $timeoutSeconds;

        while (true) {
            $stdout .= stream_get_contents($pipes[1]);
            $stderr .= stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (!$status['running']) {
                $stdout .= stream_get_contents($pipes[1]);
                $stderr .= stream_get_contents($pipes[2]);
                $exit = $status['exitcode'];
                break;
            }
            if (time() > $deadline) {
                proc_terminate($process);
                $stderr .= "\nDe scanner duurde te lang en is gestopt.";
                $exit = -1;
                break;
            }
            usleep(200_000);
        }

        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return [
            'ok' => $exit === 0,
            'exit' => $exit,
            'output' => trim($stdout . ($stderr !== '' ? "\n" . $stderr : '')),
            'stdout' => trim($stdout),
            'stderr' => trim($stderr),
        ];
    }

    private static function failure(string $message): array
    {
        return ['ok' => false, 'exit' => -1, 'output' => $message, 'stdout' => '', 'stderr' => $message];
    }

    private static function findNode(): ?string
    {
        $configured = load_config()['node_binary'];
        $candidates = array_filter([
            $configured,
            'C:/Program Files/nodejs/node.exe',
            '/usr/local/bin/node',
            '/usr/bin/node',
            '/opt/homebrew/bin/node',
        ]);

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        // Laatste poging: node op het PATH van de webserver.
        $which = PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node 2>/dev/null';
        $found = trim((string) @shell_exec($which));
        $first = strtok($found, "\r\n");

        return $first !== false && is_file($first) ? $first : null;
    }
}
