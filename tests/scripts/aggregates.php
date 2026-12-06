<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/aggregates.php — контракт вывода и CLI-отказы.
 * Сеть не трогают. Запуск: php tests/scripts/aggregates.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';

$rows = fixture('aggregates_sber')['aggregates'];
check(count($rows) === 6, 'aggregates: фикстура — 6 рынков для SBER');

$r = runScript('aggregates.php', '--ticker SBER --date 2026-12-03');
$j = $r['json'] ?? [];
check($r['rc'] === 0 && ($j['ok'] ?? false) === true, 'aggregates.php: ok на фикстуре');
check(str_contains((string)($j['url'] ?? ''), '/iss/securities/SBER/aggregates.json'), 'aggregates.php: URL');
check(($j['date'] ?? '') === '2026-12-03' && count($j['aggregates'] ?? []) === 6, 'aggregates.php: дата и 6 рынков');
$markets = array_column($j['aggregates'] ?? [], 'market');
check(in_array('shares', $markets, true) && in_array('repo', $markets, true), 'aggregates.php: есть shares и repo');
$shares = array_values(array_filter($j['aggregates'] ?? [], static fn (array $x): bool => $x['market'] === 'shares'))[0] ?? [];
check(($shares['value'] ?? 0) > 1e6 && ($shares['numtrades'] ?? 0) > 0 && ($shares['tradedate'] ?? '') === '2026-12-03', 'aggregates.php: по акциям оборот, сделки, дата');
check(($shares['engine'] ?? '') === 'stock', 'aggregates.php: engine');
$sorted = true;
for ($i = 1; $i < count($j['aggregates'] ?? []); $i++) {
    $sorted = $sorted && ($j['aggregates'][$i - 1]['value'] ?? 0) >= ($j['aggregates'][$i]['value'] ?? 0);
}
check($sorted, 'aggregates.php: по обороту, по убыванию');
check(($j['markets_with_trades'] ?? 0) === 3, 'aggregates.php: 3 рынка со сделками из 6');

// CLI-контракт: отказы без сети
$d = runScriptDry('aggregates.php');
check($d['rc'] === 1, 'aggregates.php без опций: код выхода 1');
check(str_contains($d['out'], '"ok": false') && str_contains($d['out'], '--ticker'), 'aggregates.php без опций: ok=false и причина про --ticker');
check(runScriptDry('aggregates.php', '--ticker SBER --date 2026-13-01')['rc'] === 1, 'aggregates.php с несуществующей датой: код выхода 1');

testFinish('scripts/aggregates');
