<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/indices.php — контракт вывода и CLI-отказы.
 * Сеть не трогают. Запуск: php tests/scripts/indices.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';

// LSRG: исключён из IMOEX (till 2021-12-16), поле TILL при этом не пустое
$r = runScript('indices.php', '--ticker LSRG');
$j = $r['json'] ?? [];
check($r['rc'] === 0 && ($j['ok'] ?? false) === true, 'indices.php: ok на фикстуре LSRG');
check(str_contains((string)($j['url'] ?? ''), '/iss/securities/LSRG/indices.json'), 'indices.php: URL');
check(($j['as_of'] ?? '') === '2026-12-02', 'indices LSRG: as_of = 2026-12-02 (последний день расчёта в фикстуре)');
$imoex = array_values(array_filter($j['history'] ?? [], static fn (array $x): bool => $x['secid'] === 'IMOEX'))[0] ?? [];
check(($imoex['active'] ?? true) === false && ($imoex['till'] ?? '') === '2021-12-16', 'indices LSRG: IMOEX в history, till 2021-12-16');
check(array_filter($j['history'] ?? [], static fn (array $x): bool => $x['active']) === [] && array_filter($j['active'] ?? [], static fn (array $x): bool => !$x['active']) === [], 'indices LSRG: active и history не пересекаются');
check(count($j['active'] ?? []) === ($j['active_count'] ?? -1) && count($j['active'] ?? []) > 0 && count($j['active'] ?? []) < 17, 'indices LSRG: активные — подмножество из 17');
check(($j['active'][0]['till'] ?? '') === '2026-12-02' && ($j['active'][0]['currentvalue'] ?? 0) > 0, 'indices LSRG: у активных TILL = as_of, значение индекса');

$s = runScript('indices.php', '--ticker SBER');
$sj = $s['json'] ?? [];
check(in_array('IMOEX', array_column($sj['active'] ?? [], 'secid'), true), 'indices SBER: IMOEX активен');
check(($sj['as_of'] ?? '') === '2026-12-02', 'indices SBER: as_of = 2026-12-02');

// CLI-контракт: отказы без сети
$d = runScriptDry('indices.php');
check($d['rc'] === 1, 'indices.php без опций: код выхода 1');
check(str_contains($d['out'], '"ok": false') && str_contains($d['out'], '--ticker'), 'indices.php без опций: ok=false и причина про --ticker');
check(runScriptDry('indices.php', '--ticker SBER --today завтра')['rc'] === 1, 'indices.php с --today не датой: код выхода 1');

testFinish('scripts/indices');
