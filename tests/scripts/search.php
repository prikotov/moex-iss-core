<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/search.php — контракт вывода на фикстуре и CLI-отказы.
 * Сеть не трогают. Запуск: php tests/scripts/search.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';

// Фикстура — живой ответ ISS на q=GAZP: 100 строк без сортировки по релевантности.
$rows = fixture('search_gazp')['securities'];
check(count($rows) === 100, 'search: фикстура — 100 строк (кап ISS)');

$r = runScript('search.php', '--query GAZP');
$j = $r['json'] ?? [];
check($r['rc'] === 0 && ($j['ok'] ?? false) === true, 'search.php: ok на фикстуре');
check(($j['operation'] ?? '') === 'search' && str_contains((string)($j['url'] ?? ''), '/iss/securities.json?q=GAZP'), 'search.php: операция и URL запроса');
check(($j['fetched'] ?? 0) === 100, 'search.php: fetched = 100');
check(($j['matched'] ?? 0) < 100 && ($j['matched'] ?? 0) > 0, 'search.php: matched — строки после ранжирования');
check(($j['best']['secid'] ?? '') === 'GAZP' && ($j['best']['rank'] ?? 0) === 1 && ($j['best']['match'] ?? '') === 'secid', 'search.php: best — GAZP, ранг 1, secid');
check(($j['best']['type'] ?? '') === 'common_share' && ($j['best']['is_traded'] ?? 0) === 1 && ($j['best']['primary_boardid'] ?? '') === 'TQBR', 'search.php: поля типа, is_traded, площадка');
check(count($j['results'] ?? []) <= 20 && ($j['results'][0]['secid'] ?? '') === 'GAZP', 'search.php: results — до 20, первый GAZP');
$prev = 0;
$sorted = true;
foreach ($j['results'] ?? [] as $res) {
    $sorted = $sorted && ($res['rank'] ?? 0) >= $prev;
    $prev = $res['rank'] ?? 0;
}
check($sorted, 'search.php: результаты по рангу');

$typed = runScript('search.php', '--query GAZP --type common_share')['json'] ?? [];
check(($typed['filters']['type'] ?? '') === 'common_share' && count($typed['results'] ?? []) > 0, 'search.php: --type common_share');
check(array_filter($typed['results'] ?? [], static fn (array $x): bool => $x['type'] !== 'common_share') === [], 'search.php: --type оставляет только тип');

$traded = runScript('search.php', '--query GAZP --traded-only')['json'] ?? [];
check(array_filter($traded['results'] ?? [], static fn (array $x): bool => $x['is_traded'] !== 1) === [], 'search.php: --traded-only оставляет торгуемые');

$limited = runScript('search.php', '--query GAZP --limit 2')['json'] ?? [];
check(count($limited['results'] ?? []) === 2 && ($limited['filtered'] ?? 0) >= 2, 'search.php: --limit 2 режет вывод, filtered — весь список');

// CLI-контракт: отказы без сети и без фикстур
$d = runScriptDry('search.php');
check($d['rc'] === 1, 'search.php без опций: код выхода 1');
check(str_contains($d['out'], '"ok": false') && str_contains($d['out'], '--query'), 'search.php без опций: ok=false и причина про --query');
check(runScriptDry('search.php', '--query ""')['rc'] === 1, 'search.php с пустым --query: код выхода 1');
check(runScriptDry('search.php', '--query X --limit 0')['rc'] === 1, 'search.php с --limit 0: код выхода 1');
check(runScriptDry('search.php', 'positional --query X')['rc'] === 1, 'search.php с позиционным аргументом: код выхода 1');

testFinish('scripts/search');
