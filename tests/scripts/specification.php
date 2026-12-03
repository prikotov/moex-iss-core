<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/specification.php — разбор description/boards
 * и CLI-контракт. Сеть не трогают. Запуск: php tests/scripts/specification.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';
require dirname(__DIR__, 2) . '/shared/MoexIssClient.php';

$skill = dirname(__DIR__, 2);
$blocks = fixture('specification_sber');
$desc = MoexIssClient::descriptionMap($blocks['description']);
check(($desc['SECID'] ?? '') === 'SBER', 'spec: SECID');
check(($desc['ISIN'] ?? '') === 'RU0009029540', 'spec: ISIN');
check(($desc['TYPE'] ?? '') === 'common_share', 'spec: TYPE');
check(($desc['LISTLEVEL'] ?? '') === '1', 'spec: LISTLEVEL');

$boards = MoexIssClient::boards($blocks['boards']);
check(count($boards) === 51, 'spec: 51 площадка');
check($boards[0]['is_primary'] === 1 || $boards[0]['is_traded'] === 1, 'spec: первая площадка — основная или торгуемая');
check(!isset($boards[0]['BOARDID']) && !isset($boards[0]['IS_PRIMARY']), 'spec: поля площадок в нижнем регистре');
$primary = MoexIssClient::primaryBoard($boards);
check(($primary['boardid'] ?? '') === 'TQBR' && ($primary['engine'] ?? '') === 'stock' && ($primary['market'] ?? '') === 'shares', 'spec: primary_board = TQBR/stock/shares');
$traded = array_filter($boards, static fn(array $b): bool => $b['is_traded'] === 1);
check(count($traded) > 0 && count($traded) < 51, 'spec: торгуемые — подмножество');

// Пустой description (несуществующий SECID) → requireBlock отказывает
$empty = fixture('specification_empty');
check(($empty['description'] ?? null) === [], 'spec: у несуществующего SECID пустой description');

// CLI-контракт: отказы без сети
$script = $skill . '/scripts/specification.php';
exec('php ' . escapeshellarg($script) . ' 2>/dev/null', $o, $rc);
check($rc === 1, 'specification.php без опций: код выхода 1');
check(str_contains(implode("\n", $o), '"ok": false'), 'specification.php без опций: JSON ok=false');
check(str_contains(implode("\n", $o), '--ticker'), 'specification.php без опций: причина про --ticker');

exec('php ' . escapeshellarg($script) . ' --ticker "bad ticker" 2>/dev/null', $o, $rc);
check($rc === 1, 'specification.php с плохим тикером: код выхода 1');

exec('php ' . escapeshellarg($script) . ' --ticker ' . str_repeat('A', 30) . ' 2>/dev/null', $o, $rc);
check($rc === 1, 'specification.php с тикером длиннее 24: код выхода 1');

testFinish('scripts/specification');
