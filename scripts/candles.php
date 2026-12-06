<?php
/**
 * Свечи OHLCV инструмента: история постранично (до 500 свечей за запрос ISS), по умолчанию 4 страницы.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/bootstrap.php';

$usage = 'php scripts/candles.php --ticker SBER --from 2026-11-01 [--till YYYY-MM-DD] [--interval 24] [--board TQBR] [--max-pages 4] [--main-only]';
[$pos, $opt] = MoexIssClient::argv($argv, ['main-only']);
if ($pos !== []) {
    MoexIssClient::fail('candles.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$ticker = MoexIssClient::ticker(MoexIssClient::requireOpt($opt, 'ticker', $usage));
$from = MoexIssClient::optDate($opt, 'from');
if ($from === null) {
    MoexIssClient::fail('нужна опция --from: без неё ISS отдаёт самые старые свечи, а не свежие', ['usage' => $usage]);
}
$till = MoexIssClient::optDate($opt, 'till', Moex\Core\Service\IssDate::today());
$interval = MoexIssClient::optInt($opt, 'interval', 1, 24);
if (!in_array($interval, MoexIssClient::CANDLE_INTERVALS, true)) {
    MoexIssClient::fail('--interval: допустимы ' . implode(', ', MoexIssClient::CANDLE_INTERVALS) . ", получено «{$interval}»");
}
$maxPages = MoexIssClient::optInt($opt, 'max-pages', 1, 4, 20);
$mainOnly = MoexIssClient::optFlag($opt, 'main-only');
$engine = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'engine'), 'engine', MoexIssClient::DEFAULT_ENGINE);
$market = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'market'), 'market', MoexIssClient::DEFAULT_MARKET);
$board = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'board'), 'board', MoexIssClient::DEFAULT_BOARD);
if ($from > $till) {
    MoexIssClient::fail("--from ({$from}) позже --till ({$till})");
}

$result = moex_services()['candles']->getCandles(
    $ticker,
    $from,
    $till,
    (string)$interval,
    $engine,
    $market,
    $board,
    $maxPages,
    $mainOnly
);
if (!$result->success) {
    MoexIssClient::failResult($result, 'ISS: свечи не получены', $ticker);
}
if ($result->candles === []) {
    MoexIssClient::fail("ISS: блок «candles» пуст — инструмент «{$ticker}» не найден или не торгуется на этой площадке", [
        'ticker' => $ticker,
        'urls' => MoexIssClient::urls($result->requests),
        'hint' => 'резолв тикера: php <skill-dir>/scripts/search.php --query …',
    ]);
}
$candles = array_map(static fn ($c): array => [
    'begin' => $c->begin->format('Y-m-d H:i:s'),
    'end' => $c->end->format('Y-m-d H:i:s'),
    'open' => $c->open,
    'high' => $c->high,
    'low' => $c->low,
    'close' => $c->close,
    'value' => $c->value,
    'volume' => $c->volume,
], $result->candles);

MoexIssClient::emit(MoexIssClient::envelope($result->requests[0] ?? null, 'candles', [
    'urls' => MoexIssClient::urls($result->requests),
    'ticker' => $ticker,
    'engine' => $engine,
    'market' => $market,
    'board' => $board,
    'interval' => $interval,
    'main_only' => $mainOnly,
    'from' => $from,
    'till' => $till,
    'pages' => $result->pages,
    'truncated' => $result->truncated,
    'count' => count($candles),
    'first' => $candles[0]['begin'] ?? null,
    'last' => $candles !== [] ? $candles[count($candles) - 1]['begin'] : null,
    'candles' => $candles,
]));
