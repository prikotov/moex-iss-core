<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/specification.php — контракт вывода и CLI-отказы.
 * Сеть не трогают. Запуск: php tests/scripts/specification.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';

$fx = fixture('specification_sber');
check(count($fx['boards'] ?? []) === 51, 'spec: фикстура — 51 площадка');
check(($fx['description'][0]['value'] ?? '') === 'SBER', 'spec: фикстура — SBER');

$r = runScript('specification.php', '--ticker SBER');
$j = $r['json'] ?? [];
check($r['rc'] === 0 && ($j['ok'] ?? false) === true, 'specification.php: ok на фикстуре');
check(str_contains((string)($j['url'] ?? ''), '/iss/securities/SBER.json?iss.only=description%2Cboards'), 'specification.php: URL с блоками description и boards');
check(($j['secid'] ?? '') === 'SBER' && ($j['isin'] ?? '') === 'RU0009029540' && ($j['type'] ?? '') === 'common_share', 'specification.php: SECID, ISIN, TYPE');
check(($j['listlevel'] ?? 0) === 1 && ($j['issuesize'] ?? 0) > 0 && ($j['faceunit'] ?? '') === 'SUR', 'specification.php: LISTLEVEL, ISSUESIZE, FACEUNIT');
check(($j['primary_board']['boardid'] ?? '') === 'TQBR' && ($j['primary_board']['engine'] ?? '') === 'stock' && ($j['primary_board']['market'] ?? '') === 'shares', 'specification.php: primary_board = TQBR/stock/shares');
check(count($j['boards'] ?? []) === 51 && ($j['boards'][0]['boardid'] ?? '') === 'TQBR', 'specification.php: 51 площадка, основная первой');
check(($j['boards'][0]['is_primary'] ?? 0) === 1 && ($j['boards'][0]['is_traded'] ?? 0) === 1, 'specification.php: поля площадок в нижнем регистре');
$traded = $j['traded_boards'] ?? [];
check(count($traded) > 0 && count($traded) < 51, 'specification.php: торгуемые — подмножество');
check(($j['description']['ISIN'] ?? '') === 'RU0009029540' && is_array($j['description'] ?? null), 'specification.php: описание целиком');
check(($j['emitent_id'] ?? null) !== null, 'specification.php: эмитент');

// Неизвестный SECID: HTTP 200 и пустой блок description → отказ «не найден»
check(fixture('specification_empty')['description'] === [], 'spec: у несуществующего SECID пустой description');
$e = runScript('specification.php', '--ticker empty');
check($e['rc'] === 1 && str_contains((string)($e['json']['error'] ?? ''), 'не найден'), 'specification.php: пустой description — отказ «не найден»');

// CLI-контракт: отказы без сети
$d = runScriptDry('specification.php');
check($d['rc'] === 1, 'specification.php без опций: код выхода 1');
check(str_contains($d['out'], '"ok": false') && str_contains($d['out'], '--ticker'), 'specification.php без опций: ok=false и причина про --ticker');
check(runScriptDry('specification.php', '--ticker "bad ticker"')['rc'] === 1, 'specification.php с пробелом в тикере: код выхода 1');
check(runScriptDry('specification.php', '--ticker ' . str_repeat('A', 30))['rc'] === 1, 'specification.php с тикером длиннее 24: код выхода 1');

testFinish('scripts/specification');
