<?php
/**
 * Офлайн-тесты moex-iss-core: shared/MoexIssClient.php — разбор ответов и чистые
 * функции. Сеть не трогают. Запуск: php tests/shared/client.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';
require dirname(__DIR__, 2) . '/shared/MoexIssClient.php';

$skill = dirname(__DIR__, 2);

// decode: валидный ответ → блоки; мусор и пустой массив → исключение
$blocks = fixture('trade_data_sber');
check(array_key_exists('marketdata', $blocks), 'decode: блок marketdata на месте');
check(array_key_exists('securities', $blocks), 'decode: блок securities на месте');
check(!array_key_exists('charsetinfo', $blocks), 'decode: meta отброшена');
foreach (['<xml/>', 'not json', '[]', '{}', '[1,2,3]'] as $bad) {
    try {
        MoexIssClient::decode($bad);
        check(false, "decode: «{$bad}» должен бросать");
    } catch (RuntimeException) {
        check(true, "decode: «{$bad}» бросает");
    }
}

// url: суффикс .json и параметры ISS
$u = MoexIssClient::url('/securities/SBER', ['iss.only' => 'description']);
check(str_ends_with(parse_url($u, PHP_URL_PATH), '/iss/securities/SBER.json'), 'url: путь заканчивается .json');
$qs = (string)parse_url($u, PHP_URL_QUERY);
check(str_contains($qs, 'iss.json=extended'), 'url: iss.json=extended');
check(str_contains($qs, 'iss.meta=off'), 'url: iss.meta=off');
check(str_contains($qs, 'iss.only=description'), 'url: пользовательский параметр сохранён');
check(str_contains($qs, 'iss.json=extended') && str_contains($qs, 'iss.meta=off'), 'url: параметры ISS добавлены автоматически');

// marketPath: секции экранированы по отдельности
check(MoexIssClient::marketPath('RU000A10BK17', 'stock', 'bonds', 'TQCB')
    === '/engines/stock/markets/bonds/boards/TQCB/securities/RU000A10BK17', 'marketPath: путь режима');

// num: числовые строки → float, прочее → null
check(MoexIssClient::num('12.5') === 12.5, 'num: строка → float');
check(MoexIssClient::num(7) === 7.0, 'num: int → float');
check(MoexIssClient::num(null) === null && MoexIssClient::num('') === null && MoexIssClient::num('abc') === null, 'num: нечисло → null');

// argv: --key value, --key=value, флаги, позиционные
[$pos, $opt] = MoexIssClient::argv(['x', '--ticker', 'SBER', '--from=2026-01-01', '--traded-only', 'extra'], ['traded-only']);
check($pos === ['extra'], 'argv: позиционные');
check(($opt['ticker'] ?? '') === 'SBER', 'argv: --key value');
check(($opt['from'] ?? '') === '2026-01-01', 'argv: --key=value');
check(($opt['traded-only'] ?? false) === true, 'argv: флаг');

// emit/fail-контракт проверяется в тестах скриптов через CLI

testFinish('shared/client');
