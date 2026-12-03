<?php
/**
 * moex-iss-core / candles — исторические свечи OHLCV с постраничным добором:
 * ISS отдаёт не более 500 свечей за запрос, а без from — самые старые данные.
 *
 * php scripts/candles.php --ticker SBER --from 2026-11-01 [--till 2026-12-03] [--interval 24]
 *     [--board TQBR] [--engine stock] [--market shares] [--max-pages 4]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/MoexIssClient.php';

$usage = 'php scripts/candles.php --ticker SBER --from 2026-11-01 [--till YYYY-MM-DD] [--interval 24] [--board TQBR] [--max-pages 4]';
[$pos, $opt] = MoexIssClient::argv($argv);
if ($pos !== []) {
    MoexIssClient::fail('candles.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$ticker = MoexIssClient::ticker(MoexIssClient::requireOpt($opt, 'ticker', $usage));
$from = MoexIssClient::optDate($opt, 'from');
if ($from === null) {
    MoexIssClient::fail('нужна опция --from: без неё ISS отдаёт самые старые свечи, а не свежие', ['usage' => $usage]);
}
$till = MoexIssClient::optDate($opt, 'till', date('Y-m-d'));
$interval = MoexIssClient::optInt($opt, 'interval', 1, 24);
if (!in_array($interval, MoexIssClient::CANDLE_INTERVALS, true)) {
    MoexIssClient::fail('--interval: допустимы ' . implode(', ', MoexIssClient::CANDLE_INTERVALS) . ", получено «{$interval}»");
}
$maxPages = MoexIssClient::optInt($opt, 'max-pages', 1, 4, 20);
$engine = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'engine'), 'engine', MoexIssClient::DEFAULT_ENGINE);
$market = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'market'), 'market', MoexIssClient::DEFAULT_MARKET);
$board = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'board'), 'board', MoexIssClient::DEFAULT_BOARD);

if ($from > $till) {
    MoexIssClient::fail("--from ({$from}) позже --till ({$till})");
}

$step = [1 => '+1 minute', 10 => '+10 minutes', 60 => '+1 hour', 24 => '+1 day', 7 => '+7 days', 31 => '+31 days', 4 => '+92 days'][$interval];
$path = MoexIssClient::marketPath($ticker, $engine, $market, $board) . '/candles';
$cursor = $from;
$candles = [];
$seen = [];
$urls = [];
$pages = 0;
$truncated = false;

while ($pages < $maxPages) {
    $query = ['iss.only' => 'candles', 'interval' => $interval, 'from' => $cursor, 'till' => $till];
    $url = MoexIssClient::url($path, $query);
    $urls[] = $url;
    try {
        $blocks = MoexIssClient::iss($path, $query);
    } catch (RuntimeException $e) {
        MoexIssClient::fail($e->getMessage(), ['url' => $url]);
    }
    $rows = $blocks['candles'] ?? [];
    if (!is_array($rows)) {
        $rows = [];
    }
    if ($pages === 0) {
        MoexIssClient::requireBlock($blocks, 'candles', $ticker);
    }
    $pages++;
    $new = 0;
    $lastBegin = null;
    foreach ($rows as $r) {
        $begin = (string)($r['begin'] ?? '');
        if ($begin === '' || isset($seen[$begin])) {
            continue;
        }
        $seen[$begin] = true;
        $lastBegin = $begin;
        $new++;
        $candles[] = [
            'begin' => $begin,
            'end' => $r['end'] ?? null,
            'open' => MoexIssClient::num($r['open'] ?? null),
            'high' => MoexIssClient::num($r['high'] ?? null),
            'low' => MoexIssClient::num($r['low'] ?? null),
            'close' => MoexIssClient::num($r['close'] ?? null),
            'value' => MoexIssClient::num($r['value'] ?? null),
            'volume' => MoexIssClient::num($r['volume'] ?? null),
        ];
    }
    // Неполная страница — история дошла до till. Полная — возможно, есть ещё.
    if (count($rows) < MoexIssClient::CANDLE_PAGE || $lastBegin === null) {
        break;
    }
    $next = date('Y-m-d H:i:s', strtotime($lastBegin . ' ' . $step));
    if ($next > $till . ' 23:59:59') {
        break;
    }
    $cursor = $next;
    if ($pages >= $maxPages) {
        $truncated = true;
    }
}

usort($candles, static fn(array $a, array $b): int => strcmp($a['begin'], $b['begin']));

MoexIssClient::emit(MoexIssClient::envelope($urls[0], 'candles') + [
    'urls' => $urls,
    'ticker' => $ticker,
    'engine' => $engine,
    'market' => $market,
    'board' => $board,
    'interval' => $interval,
    'from' => $from,
    'till' => $till,
    'pages' => $pages,
    'truncated' => $truncated,
    'count' => count($candles),
    'first' => $candles[0]['begin'] ?? null,
    'last' => $candles !== [] ? $candles[count($candles) - 1]['begin'] : null,
    'candles' => $candles,
]);
