<?php
/**
 * moex-iss-core / trade-data — рыночные данные текущей сессии: OHLC, последняя цена,
 * оборот, число сделок, время сервера. Площадка по умолчанию TQBR (акции).
 *
 * php scripts/trade-data.php --ticker SBER [--board TQBR] [--engine stock] [--market shares]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/MoexIssClient.php';

$usage = 'php scripts/trade-data.php --ticker SBER [--board TQBR] [--engine stock] [--market shares]';
[$pos, $opt] = MoexIssClient::argv($argv);
if ($pos !== []) {
    MoexIssClient::fail('trade-data.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$ticker = MoexIssClient::ticker(MoexIssClient::requireOpt($opt, 'ticker', $usage));
$engine = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'engine'), 'engine', MoexIssClient::DEFAULT_ENGINE);
$market = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'market'), 'market', MoexIssClient::DEFAULT_MARKET);
$board = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'board'), 'board', MoexIssClient::DEFAULT_BOARD);

$query = [
    'iss.only' => 'securities,marketdata',
    'securities.columns' => 'BOARDID,SECID,SHORTNAME,PREVPRICE,DECIMALS',
    'marketdata.columns' => 'SECID,BOARDID,OPEN,LOW,HIGH,LAST,VALTODAY,VOLTODAY,NUMTRADES,TIME,SYSTIME',
];
$path = MoexIssClient::marketPath($ticker, $engine, $market, $board);
$url = MoexIssClient::url($path, $query);
try {
    $blocks = MoexIssClient::iss($path, $query);
} catch (RuntimeException $e) {
    MoexIssClient::fail($e->getMessage(), ['url' => $url]);
}

$secRows = MoexIssClient::requireBlock($blocks, 'marketdata', $ticker);
$sec = is_array($blocks['securities'][0] ?? null) ? $blocks['securities'][0] : [];
$md = $secRows[0];
$prev = MoexIssClient::num($sec['PREVPRICE'] ?? null);
$last = MoexIssClient::num($md['LAST'] ?? null);

MoexIssClient::emit(MoexIssClient::envelope($url, 'trade-data') + [
    'ticker' => $ticker,
    'engine' => $engine,
    'market' => $market,
    'board' => $board,
    'secid' => $md['SECID'] ?? $ticker,
    'shortname' => $sec['SHORTNAME'] ?? null,
    'prevprice' => $prev,
    'open' => MoexIssClient::num($md['OPEN'] ?? null),
    'high' => MoexIssClient::num($md['HIGH'] ?? null),
    'low' => MoexIssClient::num($md['LOW'] ?? null),
    'last' => $last,
    'value_today' => MoexIssClient::num($md['VALTODAY'] ?? null),
    'volume_today' => MoexIssClient::num($md['VOLTODAY'] ?? null),
    'num_trades' => MoexIssClient::num($md['NUMTRADES'] ?? null),
    'time' => $md['TIME'] ?? null,
    'systime' => $md['SYSTIME'] ?? null,
    'change' => $last !== null && $prev !== null ? round($last - $prev, 4) : null,
    'change_pct' => $last !== null && $prev !== null && $prev != 0.0 ? round(($last / $prev - 1) * 100, 4) : null,
]);
