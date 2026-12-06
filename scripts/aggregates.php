<?php
/**
 * Итоги торгов инструмента по рынкам: оборот, объём, число сделок. Без --date — текущий день.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/bootstrap.php';

$usage = 'php scripts/aggregates.php --ticker SBER [--date YYYY-MM-DD]';
[$pos, $opt] = MoexIssClient::argv($argv);
if ($pos !== []) {
    MoexIssClient::fail('aggregates.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$ticker = MoexIssClient::ticker(MoexIssClient::requireOpt($opt, 'ticker', $usage));
$today = Moex\Core\Service\IssDate::today();
$date = MoexIssClient::optDate($opt, 'date', $today);

// Дата сегодня и в будущем не отправляется: ISS отвечает пустым блоком.
$result = moex_services()['security']->getAggregates($ticker, $date >= $today ? null : $date);
if (!$result->success) {
    MoexIssClient::failResult($result, 'ISS: итоги торгов не получены', $ticker);
}
$out = array_map(static fn ($a): array => [
    'market' => $a->marketName,
    'market_title' => $a->marketTitle,
    'engine' => $a->engine,
    'tradedate' => $a->tradeDate !== '' ? $a->tradeDate : $date,
    'value' => $a->value,
    'volume' => $a->volume,
    'numtrades' => $a->numTrades,
    'updated_at' => $a->updatedAt,
], $result->aggregates);
if ($out === []) {
    MoexIssClient::fail("ISS: блок «aggregates» пуст — инструмент «{$ticker}» не найден или сделок не было", [
        'ticker' => $ticker,
        'date' => $date,
        'url' => MoexIssClient::url($result->request),
    ]);
}
usort($out, static fn (array $a, array $b): int => $b['value'] <=> $a['value']);
$active = array_values(array_filter($out, static fn (array $r): bool => $r['numtrades'] > 0));

MoexIssClient::emit(MoexIssClient::envelope($result->request, 'aggregates', [
    'ticker' => $ticker,
    'date' => $date,
    'markets_with_trades' => count($active),
    'aggregates' => $out,
]));
