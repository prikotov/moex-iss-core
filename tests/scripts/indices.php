<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/indices.php — активность индексов и CLI-контракт.
 * Сеть не трогают. Запуск: php tests/scripts/indices.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';
require dirname(__DIR__, 2) . '/shared/MoexIssClient.php';

$skill = dirname(__DIR__, 2);

// SBER: активные индексы имеют TILL = as_of (последний день расчёта)
$sber = fixture('indices_sber');
$res = MoexIssClient::markActiveIndices($sber['indices'], '2026-12-03');
check(($res['as_of'] ?? '') === '2026-12-02', 'indices SBER: as_of = 2026-12-02 (вчера относительно фикстуры)');
$active = array_column($res['indices'], 'secid');
$activeOnly = array_values(array_filter($res['indices'], static fn(array $i): bool => $i['active']));
check(in_array('IMOEX', array_column($activeOnly, 'secid'), true), 'indices SBER: IMOEX активен');
check(in_array('MOEXBC', array_column($activeOnly, 'secid'), true), 'indices SBER: MOEXBC активен');
check($activeOnly[0]['active'] === true, 'indices: сортировка — активные первыми');

// LSRG: IMOEX исключён 2021-12-16 → не активен; активные имеют TILL = as_of
$lsrg = fixture('indices_lsrg');
$res2 = MoexIssClient::markActiveIndices($lsrg['indices'], '2026-12-03');
check(($res2['as_of'] ?? '') === '2026-12-02', 'indices LSRG: as_of = 2026-12-02');
$imoex = array_values(array_filter($res2['indices'], static fn(array $i): bool => $i['secid'] === 'IMOEX'))[0];
check($imoex['active'] === false && $imoex['till'] === '2021-12-16', 'indices LSRG: IMOEX в history, till 2021-12-16');
$act2 = array_values(array_filter($res2['indices'], static fn(array $i): bool => $i['active']));
check(count($act2) > 0 && count($act2) < 17, 'indices LSRG: активные — подмножество');

// Устаревший as_of (сегодня далеко позади TILL) — все неактивны
$res3 = MoexIssClient::markActiveIndices($lsrg['indices'], '2027-06-01');
check(count(array_filter($res3['indices'], static fn(array $i): bool => $i['active'])) === 0, 'indices: устаревший as_of — ни одного активного');

// Пустой список
$res4 = MoexIssClient::markActiveIndices([], '2026-12-03');
check(array_key_exists('as_of', $res4) && $res4['as_of'] === null && $res4['indices'] === [], 'indices: пустой список');

// CLI-контракт: отказы без сети
$script = $skill . '/scripts/indices.php';
exec('php ' . escapeshellarg($script) . ' 2>/dev/null', $o, $rc);
check($rc === 1, 'indices.php без опций: код выхода 1');
check(str_contains(implode("\n", $o), '"ok": false'), 'indices.php без опций: JSON ok=false');
check(str_contains(implode("\n", $o), '--ticker'), 'indices.php без опций: причина про --ticker');

exec('php ' . escapeshellarg($script) . ' --ticker SBER --today завтра 2>/dev/null', $o, $rc);
check($rc === 1, 'indices.php с --today не датой: код выхода 1');

testFinish('scripts/indices');
