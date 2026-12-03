<?php
/**
 * moex-iss-core / aggregates — итоги торгов инструмента за одну дату по рынкам
 * (акции, РЕПО и т.д.): оборот в деньгах и штуках, число сделок.
 * Текущий день: параметр date не шлётся — с date=сегодня ISS отдаёт пусто (проверено
 * 2026-12-03). За прошлые дни — только рынки с сделками.
 * Ряд оборота по дням — candles.php (--interval 24, поля value и volume).
 *
 * php scripts/aggregates.php --ticker SBER [--date 2026-12-03]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/MoexIssClient.php';

$usage = 'php scripts/aggregates.php --ticker SBER [--date YYYY-MM-DD]';
[$pos, $opt] = MoexIssClient::argv($argv);
if ($pos !== []) {
    MoexIssClient::fail('aggregates.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$ticker = MoexIssClient::ticker(MoexIssClient::requireOpt($opt, 'ticker', $usage));
$today = date('Y-m-d');
$date = MoexIssClient::optDate($opt, 'date', $today);

$query = ['iss.only' => 'aggregates'];
if ($date !== $today) {
    $query['date'] = $date;
}
$url = MoexIssClient::url('/securities/' . $ticker . '/aggregates', $query);
try {
    $blocks = MoexIssClient::iss('/securities/' . $ticker . '/aggregates', $query);
} catch (RuntimeException $e) {
    MoexIssClient::fail($e->getMessage(), ['url' => $url]);
}
$rows = MoexIssClient::requireBlock($blocks, 'aggregates', $ticker);

$out = [];
foreach ($rows as $r) {
    $out[] = [
        'market' => $r['market_name'] ?? null,
        'market_title' => $r['market_title'] ?? null,
        'engine' => $r['engine'] ?? null,
        'tradedate' => $r['tradedate'] ?? $date,
        'value' => MoexIssClient::num($r['value'] ?? null),
        'volume' => MoexIssClient::num($r['volume'] ?? null),
        'numtrades' => MoexIssClient::num($r['numtrades'] ?? null),
        'updated_at' => $r['updated_at'] ?? null,
    ];
}
usort($out, static fn(array $a, array $b): int => ($b['value'] ?? 0) <=> ($a['value'] ?? 0));
$active = array_values(array_filter($out, static fn(array $r): bool => ($r['numtrades'] ?? 0) > 0));

MoexIssClient::emit(MoexIssClient::envelope($url, 'aggregates') + [
    'ticker' => $ticker,
    'date' => $date,
    'markets_with_trades' => count($active),
    'aggregates' => $out,
]);
