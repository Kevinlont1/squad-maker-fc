<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

/**
 * Optionele AI-toelichting bovenop de door Optimizer berekende opstelling.
 * De opstelling zelf komt altijd uit het wiskundige algoritme (Optimizer) - dit
 * stuurt alleen het resultaat naar Claude om er in gewone taal uitleg/advies bij
 * te laten schrijven (sterke punten, zwakke schakels, wissel-tips).
 */
final class AiAdvisor
{
    private const MODEL = 'claude-sonnet-5';
    private const API_URL = 'https://api.anthropic.com/v1/messages';

    public static function isConfigured(): bool
    {
        return load_config()['anthropic_api_key'] !== '';
    }

    /**
     * @param array $lineupResult resultaat van Optimizer::bestLineup()/bestFormation(), met 'formation' key
     * @throws RuntimeException als de API-call mislukt
     */
    public static function explain(array $lineupResult): string
    {
        $apiKey = load_config()['anthropic_api_key'];
        if ($apiKey === '') {
            throw new RuntimeException('Geen ANTHROPIC_API_KEY ingesteld in .env');
        }

        $prompt = self::buildPrompt($lineupResult);

        $payload = json_encode([
            'model' => self::MODEL,
            'max_tokens' => 600,
            'messages' => [
                ['role' => 'user', 'content' => $prompt],
            ],
        ], JSON_THROW_ON_ERROR);

        $ch = curl_init(self::API_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'content-type: application/json',
                'x-api-key: ' . $apiKey,
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_TIMEOUT => 30,
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException("Kon Claude API niet bereiken: $error");
        }

        $decoded = json_decode($response, true);
        if ($httpCode >= 400) {
            $message = $decoded['error']['message'] ?? $response;
            throw new RuntimeException("Claude API-fout ($httpCode): $message");
        }

        return $decoded['content'][0]['text'] ?? '';
    }

    private static function buildPrompt(array $lineupResult): string
    {
        $lines = [];
        $lines[] = "Je bent een tactisch analist voor EA Sports FC 26 Ultimate Team.";
        $lines[] = "Hieronder staat een opstelling in formatie {$lineupResult['formation']}, berekend door een optimalisatie-algoritme";
        $lines[] = "op basis van rating per positie (pace/shooting/passing/dribbling/defending/physical, gewogen per rol).";
        $lines[] = "Geef in het Nederlands een korte, praktische toelichting (max ~200 woorden):";
        $lines[] = "- Wat is sterk aan deze opstelling?";
        $lines[] = "- Zijn er zwakke schakels of posities waar een speler net niet ideaal past?";
        $lines[] = "- Zijn er spelers op de bank die de opstelling zouden kunnen verbeteren als je iets zou wisselen?";
        $lines[] = "Wees concreet en gebruik spelersnamen. Geen inleidende zinnen, start direct met de analyse.";
        $lines[] = "";
        $lines[] = "Opstelling:";
        foreach ($lineupResult['assignments'] as $slot) {
            $playerDesc = $slot['player']
                ? sprintf('%s (score %.1f, voorgestelde rol: %s)%s', $slot['player']['name'], $slot['score'], $slot['role'] ?? '-', self::evoSuffix($slot['player']))
                : 'LEEG';
            $lines[] = "- {$slot['position']}: {$playerDesc}";
        }

        if (!empty($lineupResult['bench'])) {
            $lines[] = "";
            $lines[] = "Bank (niet opgesteld):";
            foreach ($lineupResult['bench'] as $player) {
                $lines[] = sprintf(
                    '- %s (OVR %d, posities: %s, PAC %d SHO %d PAS %d DRI %d DEF %d PHY %d)%s',
                    $player['name'],
                    $player['overall_rating'],
                    implode('/', $player['positions']),
                    $player['pace'],
                    $player['shooting'],
                    $player['passing'],
                    $player['dribbling'],
                    $player['defending'],
                    $player['physical'],
                    self::evoSuffix($player)
                );
            }
        }

        if (!empty($lineupResult['warnings'])) {
            $lines[] = "";
            $lines[] = "Let op, deze noodgrepen waren nodig:";
            foreach ($lineupResult['warnings'] as $warning) {
                $lines[] = "- $warning";
            }
        }

        return implode("\n", $lines);
    }

    /** ", evo's: Pace Merchant, Hard Worker" (stats in de prompt zijn al inclusief evo's). */
    private static function evoSuffix(array $player): string
    {
        $names = array_column($player['evolutions'] ?? [], 'name');
        return $names ? ', evo\'s: ' . implode(', ', $names) : '';
    }
}
