<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/search.php — ранжирование и CLI-контракт.
 * Сеть не трогают. Запуск: php tests/scripts/search.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';
require dirname(__DIR__, 2) . '/shared/MoexIssClient.php';

$skill = dirname(__DIR__, 2);
$blocks = fixture('search_gazp');
$rows = $blocks['securities'];
check(count($rows) === 100, 'search: фикстура — 100 строк (кап ISS)');
check(($rows[0]['secid'] ?? '') === 'FIXGAZP', 'search: ISS ставит FIXGAZP первым');

// Ранжирование: точный SECID первым, его префиксы вторыми, имя — третьими
$ranked = MoexIssClient::rankSearch($rows, 'GAZP');
check(($ranked[0]['secid'] ?? '') === 'GAZP' && $ranked[0]['rank'] === 1 && $ranked[0]['match'] === 'secid', 'rank: GAZP первый с рангом secid');
check(($ranked[0]['type'] ?? '') === 'common_share' && $ranked[0]['is_traded'] === 1, 'rank: поля типа и is_traded сохранены');
$second = $ranked[1] ?? [];
check($second !== [] && $second['rank'] >= 2, 'rank: второй — не точное совпадение');
foreach ($ranked as $i => $r) {
    if ($i > 0) {
        check($r['rank'] >= $ranked[$i - 1]['rank'], 'rank: сортировка по рангу');
    }
}
// Внутри ранга торгующиеся раньше неторгуемых
$r3 = array_values(array_filter($ranked, static fn(array $r): bool => $r['rank'] === 3));
for ($i = 1; $i < count($r3); $i++) {
    if ($r3[$i - 1]['is_traded'] === 1 && $r3[$i]['is_traded'] === 0) {
        check(false, 'rank: внутри ранга неторгуемый раньше торгуемого');
    }
}
check(!isset($ranked[0]['_prio']) && !isset($ranked[0]['_len']), 'rank: служебные поля убраны');

// Регистронезависимость и пустой результат
$lower = MoexIssClient::rankSearch($rows, 'gazp');
check(($lower[0]['secid'] ?? '') === 'GAZP', 'rank: запрос в нижнем регистре');
check(MoexIssClient::rankSearch($rows, 'несуществующая-компания') === [], 'rank: без совпадений — пусто');

// CLI-контракт: отказы без сети
$script = $skill . '/scripts/search.php';
exec('php ' . escapeshellarg($script) . ' 2>/dev/null', $o, $rc);
check($rc === 1, 'search.php без опций: код выхода 1');
check(str_contains(implode("\n", $o), '"ok": false'), 'search.php без опций: JSON ok=false');
check(str_contains(implode("\n", $o), '--query'), 'search.php без опций: причина про --query');

exec('php ' . escapeshellarg($script) . ' --query "" 2>/dev/null', $o, $rc);
check($rc === 1, 'search.php с пустым --query: код выхода 1');

exec('php ' . escapeshellarg($script) . ' --query X --limit 0 2>/dev/null', $o, $rc);
check($rc === 1, 'search.php с --limit 0: код выхода 1');

exec('php ' . escapeshellarg($script) . ' positional --query X 2>/dev/null', $o, $rc);
check($rc === 1, 'search.php с позиционным аргументом: код выхода 1');

testFinish('scripts/search');
