<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/candles.php — контракт вывода и CLI-отказы.
 * Сеть не трогают. Запуск: php tests/scripts/candles.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';

$rows = fixture('candles_sber')['candles'];
check(count($rows) === 17, 'candles: фикстура — 17 дневных свечей с 2026-11-15 по 2026-12-03');

$r = runScript('candles.php', '--ticker SBER --from 2026-11-01 --till 2026-12-05');
$j = $r['json'] ?? [];
check($r['rc'] === 0 && ($j['ok'] ?? false) === true, 'candles.php: ok на фикстуре');
check(str_contains((string)($j['url'] ?? ''), '/boards/TQBR/securities/SBER/candles.json') && count($j['urls'] ?? []) === 1, 'candles.php: URL и список страниц');
check(($j['count'] ?? 0) === 17 && ($j['first'] ?? '') === '2026-11-15 00:00:00' && ($j['last'] ?? '') === '2026-12-03 00:00:00', 'candles.php: 17 свечей, первая и последняя');
check(($j['pages'] ?? 0) === 1 && ($j['truncated'] ?? true) === false && ($j['interval'] ?? 0) === 24, 'candles.php: страница 1, не оборвано, интервал 24');
$c0 = $j['candles'][0] ?? [];
check(array_key_exists('open', $c0) && array_key_exists('close', $c0) && array_key_exists('value', $c0) && array_key_exists('volume', $c0) && array_key_exists('end', $c0), 'candles.php: поля OHLCV');
check(($c0['open'] ?? 0) > 0 && ($c0['high'] ?? 0) >= ($c0['low'] ?? 0), 'candles.php: цены положительные, high ≥ low');

// --main-only: строк меньше 20 — убираются только выходные (в фикстуре 3 строки выходных вечерних сессий)
$m = runScript('candles.php', '--ticker SBER --from 2026-11-01 --till 2026-12-05 --main-only')['json'] ?? [];
check(($m['main_only'] ?? false) === true && ($m['count'] ?? 0) === 14, 'candles.php: --main-only — 17 − 3 выходных = 14');
check(array_filter($m['candles'] ?? [], static fn (array $c): bool => in_array(date('N', strtotime($c['begin'])), [6, 7], true)) === [], 'candles.php: --main-only без суббот и воскресений');

// Другая площадка — в пути и в URL
$b = runScript('candles.php', '--ticker SBER --from 2026-11-01 --market bonds --board TQCB');
check(str_contains((string)($b['json']['url'] ?? ''), '/markets/bonds/boards/TQCB/securities/SBER/candles.json') || ($b['rc'] === 1 && str_contains($b['out'], 'TQCB')), 'candles.php: --market/--board попадают в запрос');

// CLI-контракт: отказы без сети
$d = runScriptDry('candles.php');
check($d['rc'] === 1, 'candles.php без опций: код выхода 1');
check(str_contains($d['out'], '"ok": false'), 'candles.php без опций: JSON ok=false');
$d2 = runScriptDry('candles.php', '--ticker SBER');
check($d2['rc'] === 1 && str_contains($d2['out'], '--from'), 'candles.php без --from: отказ с объяснением');
check(runScriptDry('candles.php', '--ticker SBER --from 2026-12-10 --till 2026-12-01')['rc'] === 1, 'candles.php from > till: код выхода 1');
check(runScriptDry('candles.php', '--ticker SBER --from 2026-12-01 --interval 5')['rc'] === 1, 'candles.php с интервалом 5: код выхода 1');
check(runScriptDry('candles.php', '--ticker SBER --from 01.12.2026')['rc'] === 1, 'candles.php с датой не YYYY-MM-DD: код выхода 1');
check(runScriptDry('candles.php', '--ticker SBER --from 2026-12-01 --max-pages 0')['rc'] === 1, 'candles.php с --max-pages 0: код выхода 1');
// Нет фикстуры — «блок пуст» → отказ
$none = runScript('candles.php', '--ticker NOPE --from 2026-11-01');
check($none['rc'] === 1 && ($none['json']['ok'] ?? true) === false, 'candles.php: инструмент без истории — отказ');

testFinish('scripts/candles');
