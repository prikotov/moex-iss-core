<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/trade-data.php — контракт вывода и CLI-отказы.
 * Сеть не трогают. Запуск: php tests/scripts/trade-data.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';

$fx = fixture('trade_data_sber');
$md = $fx['marketdata'][0];
check(str_starts_with((string)$md['SYSTIME'], '2026-12-03'), 'trade: фикстура — SYSTIME 2026-12-03');

$r = runScript('trade-data.php', '--ticker SBER');
$j = $r['json'] ?? [];
check($r['rc'] === 0 && ($j['ok'] ?? false) === true, 'trade-data.php: ok на фикстуре');
check(str_contains((string)($j['url'] ?? ''), '/iss/engines/stock/markets/shares/boards/TQBR/securities/SBER.json'), 'trade-data.php: URL площадки TQBR');
check(($j['secid'] ?? '') === 'SBER' && ($j['board'] ?? '') === 'TQBR' && ($j['shortname'] ?? '') === 'Сбербанк', 'trade-data.php: SECID, площадка, название');
check(($j['last'] ?? 0) === 285.07 && ($j['prevprice'] ?? 0) === 283.64, 'trade-data.php: LAST и PREVPRICE');
check(($j['open'] ?? 0) === 283.75 && ($j['high'] ?? 0) === 285.07 && ($j['low'] ?? 0) === 282.21, 'trade-data.php: OPEN/HIGH/LOW');
check(($j['value_today'] ?? 0) == 3166197875 && ($j['volume_today'] ?? 0) == 11167500 && ($j['num_trades'] ?? 0) == 66583, 'trade-data.php: оборот, объём, число сделок');
check(($j['time'] ?? '') === '17:12:24' && ($j['systime'] ?? '') === '2026-12-03 17:27:24', 'trade-data.php: TIME и SYSTIME');
check(($j['change'] ?? 0) === 1.43 && ($j['change_pct'] ?? 0) === 0.5042, 'trade-data.php: изменение к предыдущему закрытию');

// Другая площадка: путь и URL
$b = runScript('trade-data.php', '--ticker SBER --market bonds --board TQCB');
check(str_contains((string)($b['json']['url'] ?? ''), '/markets/bonds/boards/TQCB/securities/SBER.json') && ($b['rc'] === 1 || ($b['json']['board'] ?? '') === 'TQCB'), 'trade-data.php: --market/--board попадают в путь запроса');

// CLI-контракт: отказы без сети
$d = runScriptDry('trade-data.php');
check($d['rc'] === 1, 'trade-data.php без опций: код выхода 1');
check(str_contains($d['out'], '"ok": false') && str_contains($d['out'], '--ticker'), 'trade-data.php без опций: ok=false и причина про --ticker');
check(runScriptDry('trade-data.php', '--ticker "SBER T"')['rc'] === 1, 'trade-data.php с пробелом в тикере: код выхода 1');
check(runScriptDry('trade-data.php', '--ticker SBER --board "../x"')['rc'] === 1, 'trade-data.php с плохим --board: код выхода 1');

testFinish('scripts/trade-data');
