<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/candles.php — разбор свечей и CLI-контракт.
 * Сеть не трогают. Запуск: php tests/scripts/candles.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';
require dirname(__DIR__, 2) . '/shared/MoexIssClient.php';

$skill = dirname(__DIR__, 2);
$blocks = fixture('candles_sber');
$rows = $blocks['candles'];
check(count($rows) === 17, 'candles: 17 дневных свечей с 2026-11-15 по 2026-12-03');
$c0 = $rows[0];
foreach (['open', 'high', 'low', 'close', 'value', 'volume', 'begin', 'end'] as $k) {
    check(array_key_exists($k, $c0), "candles: поле {$k}");
}
check(str_starts_with((string)$c0['begin'], '2026-11-15'), 'candles: первая — 2026-11-15');
check(str_starts_with((string)$rows[16]['begin'], '2026-12-03'), 'candles: последняя — 2026-12-03');
check((float)$c0['high'] >= (float)$c0['low'] && (float)$c0['high'] >= (float)$c0['close'], 'candles: high ≥ low и high ≥ close');
check((float)$c0['value'] >= 0 && (float)$c0['volume'] >= 0, 'candles: оборорот и объём неотрицательные');
check(in_array(24, MoexIssClient::CANDLE_INTERVALS, true) && in_array(1, MoexIssClient::CANDLE_INTERVALS, true), 'candles: интервалы 1 и 24 допустимы');
check(MoexIssClient::CANDLE_PAGE === 500, 'candles: страница истории = 500');

// CLI-контракт: отказы без сети
$script = $skill . '/scripts/candles.php';
exec('php ' . escapeshellarg($script) . ' 2>/dev/null', $o, $rc);
check($rc === 1, 'candles.php без опций: код выхода 1');
check(str_contains(implode("\n", $o), '"ok": false'), 'candles.php без опций: JSON ok=false');

// Без --from — отказ с объяснением (ISS отдал бы старейшую историю)
exec('php ' . escapeshellarg($script) . ' --ticker SBER 2>/dev/null', $o, $rc);
$out = implode("\n", $o);
check($rc === 1, 'candles.php без --from: код выхода 1');
check(str_contains($out, '--from'), 'candles.php без --from: причина про --from');

exec('php ' . escapeshellarg($script) . ' --ticker SBER --from 2026-12-10 --till 2026-12-01 2>/dev/null', $o, $rc);
check($rc === 1, 'candles.php from > till: код выхода 1');

exec('php ' . escapeshellarg($script) . ' --ticker SBER --from 2026-12-01 --interval 5 2>/dev/null', $o, $rc);
check($rc === 1, 'candles.php с интервалом 5: код выхода 1');

exec('php ' . escapeshellarg($script) . ' --ticker SBER --from 01.12.2026 2>/dev/null', $o, $rc);
check($rc === 1, 'candles.php с датой не YYYY-MM-DD: код выхода 1');

exec('php ' . escapeshellarg($script) . ' --ticker SBER --from 2026-12-01 --max-pages 0 2>/dev/null', $o, $rc);
check($rc === 1, 'candles.php с --max-pages 0: код выхода 1');

testFinish('scripts/candles');
