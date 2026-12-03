<?php
/**
 * Раннер тестов moex-iss-core: запускает тестовые файлы, сводит код выхода.
 * Один тестовый файл — на один тестируемый: scripts/xxx.php → tests/scripts/xxx.php,
 * shared/MoexIssClient.php → tests/shared/client.php.
 * Новый скрипт — новый tests/scripts/xxx.php и строка в списке $tests.
 * Запуск: php tests/run.php. Код выхода 0/1.
 */
declare(strict_types=1);

$tests = [
    'docs/skill-md.php',
    'shared/client.php',
    'scripts/search.php',
    'scripts/specification.php',
    'scripts/trade-data.php',
    'scripts/candles.php',
    'scripts/aggregates.php',
    'scripts/indices.php',
    'scripts/schedule.php',
];
$fail = [];
foreach ($tests as $t) {
    $o = [];
    exec('php ' . escapeshellarg(__DIR__ . '/' . $t) . ' 2>&1', $o, $rc);
    echo ($rc === 0 ? 'OK  ' : 'FAIL ') . $t . "\n";
    if ($rc !== 0) {
        $fail[] = $t;
        echo implode("\n", $o), "\n";
    }
}
if ($fail !== []) {
    exit(1);
}
