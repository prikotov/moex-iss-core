<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/aggregates.php — разбор итогов и CLI-контракт.
 * Сеть не трогают. Запуск: php tests/scripts/aggregates.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';
require dirname(__DIR__, 2) . '/shared/MoexIssClient.php';

$skill = dirname(__DIR__, 2);
$blocks = fixture('aggregates_sber');
$rows = $blocks['aggregates'];
check(count($rows) === 6, 'aggregates: 6 рынков для SBER');
$markets = array_column($rows, 'market_name');
sort($markets);
check(in_array('shares', $markets, true) && in_array('repo', $markets, true), 'aggregates: есть shares и repo');
$shares = array_values(array_filter($rows, static fn(array $r): bool => ($r['market_name'] ?? '') === 'shares'))[0];
check((float)$shares['value'] > 0 && (int)$shares['numtrades'] > 0, 'aggregates: по акциям есть оборот и сделки');
check(str_starts_with((string)$shares['tradedate'], '2026-12-03'), 'aggregates: tradedate — дата фикстуры');
check(MoexIssClient::num($shares['value']) > 1e6, 'aggregates: оборот акций > 1 млн');

// CLI-контракт: отказы без сети
$script = $skill . '/scripts/aggregates.php';
exec('php ' . escapeshellarg($script) . ' 2>/dev/null', $o, $rc);
check($rc === 1, 'aggregates.php без опций: код выхода 1');
check(str_contains(implode("\n", $o), '"ok": false'), 'aggregates.php без опций: JSON ok=false');
check(str_contains(implode("\n", $o), '--ticker'), 'aggregates.php без опций: причина про --ticker');

exec('php ' . escapeshellarg($script) . ' --ticker SBER --date 2026-13-01 2>/dev/null', $o, $rc);
check($rc === 1, 'aggregates.php с несуществующей датой: код выхода 1');

testFinish('scripts/aggregates');
