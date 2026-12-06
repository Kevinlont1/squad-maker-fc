<?php
declare(strict_types=1);

// Minimale testrunner zonder dependencies: php tests/run.php
// Elk tests/*Test.php-bestand geeft een array van naam => closure terug.

$failures = 0;
$passed = 0;

function assert_same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($message ? "$message: " : '') . 'verwacht ' . var_export($expected, true) . ', kreeg ' . var_export($actual, true));
    }
}

foreach (glob(__DIR__ . '/*Test.php') as $file) {
    foreach (require $file as $name => $test) {
        try {
            $test();
            $passed++;
            echo "  ok   $name\n";
        } catch (Throwable $e) {
            $failures++;
            echo "  FAIL $name\n       {$e->getMessage()}\n";
        }
    }
}

echo "\n$passed geslaagd, $failures mislukt\n";
exit($failures ? 1 : 0);
