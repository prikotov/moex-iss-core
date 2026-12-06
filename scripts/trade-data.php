<?php
/**
 * Рыночные данные инструмента: последняя цена, открытие/минимум/максимум, оборот, число сделок,
 * время последней сделки и серверное время (SYSTIME, МСК).
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/bootstrap.php';

$usage = 'php scripts/trade-data.php --ticker SBER [--board TQBR] [--engine stock] [--market shares]';
[$pos, $opt] = MoexIssClient::argv($argv);
if ($pos !== []) {
    MoexIssClient::fail('trade-data.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$ticker = MoexIssClient::ticker(MoexIssClient::requireOpt($opt, 'ticker', $usage));
$engine = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'engine'), 'engine', MoexIssClient::DEFAULT_ENGINE);
$market = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'market'), 'market', MoexIssClient::DEFAULT_MARKET);
$board = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'board'), 'board', MoexIssClient::DEFAULT_BOARD);

$result = moex_services()['security']->getTradeData($ticker, $engine, $market, $board);
if (!$result->success) {
    MoexIssClient::failResult($result, 'ISS: рыночные данные не получены', $ticker);
}
$sec = $result->securities[0] ?? null;
$md = $result->marketData[0] ?? null;
if ($md === null) {
    MoexIssClient::fail("ISS: блок «marketdata» пуст — инструмент «{$ticker}» не торгуется на площадке {$board}", [
        'ticker' => $ticker,
        'url' => MoexIssClient::url($result->request),
        'hint' => 'другая площадка: --board TQCB для облигаций; площадь — в specification.php',
    ]);
}
// Библиотека отдаёт 0.0 при отсутствии PREVPRICE — для расчёта изменения это «нет данных».
$prev = $sec !== null && $sec->prevPrice != 0.0 ? $sec->prevPrice : null;
$last = $md->last;

MoexIssClient::emit(MoexIssClient::envelope($result->request, 'trade-data', [
    'ticker' => $ticker,
    'engine' => $engine,
    'market' => $market,
    'board' => $board,
    'secid' => $md->secid !== '' ? $md->secid : $ticker,
    'shortname' => $sec->shortName ?? null,
    'prevprice' => $prev,
    'open' => $md->open,
    'high' => $md->high,
    'low' => $md->low,
    'last' => $last,
    'value_today' => $md->valueToday,
    'volume_today' => $md->volumeToday,
    'num_trades' => $md->numTrades,
    'time' => $md->time,
    'systime' => $md->systime,
    'change' => $last !== null && $prev !== null ? round($last - $prev, 4) : null,
    'change_pct' => $last !== null && $prev !== null && $prev != 0.0 ? round(($last / $prev - 1) * 100, 4) : null,
]));
