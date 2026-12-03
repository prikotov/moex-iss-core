<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/trade-data.php — разбор marketdata и CLI-контракт.
 * Сеть не трогают. Запуск: php tests/scripts/trade-data.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';
require dirname(__DIR__, 2) . '/shared/MoexIssClient.php';

$skill = dirname(__DIR__, 2);
$blocks = fixture('trade_data_sber');
$md = $blocks['marketdata'][0];
$sec = $blocks['securities'][0];
check(($md['SECID'] ?? '') === 'SBER' && ($md['BOARDID'] ?? '') === 'TQBR', 'trade: SECID/BOARDID');
check(is_numeric($md['LAST'] ?? null) && is_numeric($sec['PREVPRICE'] ?? null), 'trade: LAST и PREVPRICE числовые');
check(isset($md['SYSTIME'], $md['TIME']), 'trade: SYSTIME и TIME на месте');
check(str_starts_with((string)$md['SYSTIME'], '2026-'), 'trade: SYSTIME — дата 2026');
$last = MoexIssClient::num($md['LAST']);
$prev = MoexIssClient::num($sec['PREVPRICE']);
check($last > 0 && $prev > 0, 'trade: цены положительные');
check(abs($last / $prev - 1) < 0.2, 'trade: LAST и PREVPRICE в пределах ±20% (реальные данные)');

// CLI-контракт: отказы без сети
$script = $skill . '/scripts/trade-data.php';
exec('php ' . escapeshellarg($script) . ' 2>/dev/null', $o, $rc);
check($rc === 1, 'trade-data.php без опций: код выхода 1');
check(str_contains(implode("\n", $o), '"ok": false'), 'trade-data.php без опций: JSON ok=false');
check(str_contains(implode("\n", $o), '--ticker'), 'trade-data.php без опций: причина про --ticker');

exec('php ' . escapeshellarg($script) . ' --ticker "SBER T" 2>/dev/null', $o, $rc);
check($rc === 1, 'trade-data.php с пробелом в тикере: код выхода 1');

testFinish('scripts/trade-data');
