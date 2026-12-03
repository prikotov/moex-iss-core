<?php
/**
 * moex-iss-core / indices — индексы МосБиржи, в которые входит инструмент:
 * дата включения, дата исключения, активность на сегодня.
 *
 * php scripts/indices.php --ticker SBER [--today YYYY-MM-DD]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/MoexIssClient.php';

$usage = 'php scripts/indices.php --ticker SBER [--today YYYY-MM-DD]';
[$pos, $opt] = MoexIssClient::argv($argv);
if ($pos !== []) {
    MoexIssClient::fail('indices.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$ticker = MoexIssClient::ticker(MoexIssClient::requireOpt($opt, 'ticker', $usage));
$today = MoexIssClient::optDate($opt, 'today', date('Y-m-d'));

$query = ['iss.only' => 'indices'];
$url = MoexIssClient::url('/securities/' . $ticker . '/indices', $query);
try {
    $blocks = MoexIssClient::iss('/securities/' . $ticker . '/indices', $query);
} catch (RuntimeException $e) {
    MoexIssClient::fail($e->getMessage(), ['url' => $url]);
}
$rows = MoexIssClient::requireBlock($blocks, 'indices', $ticker);

$res = MoexIssClient::markActiveIndices($rows, $today);
$active = array_values(array_filter($res['indices'], static fn(array $i): bool => $i['active']));
$history = array_values(array_filter($res['indices'], static fn(array $i): bool => !$i['active']));

MoexIssClient::emit(MoexIssClient::envelope($url, 'indices') + [
    'ticker' => $ticker,
    'today' => $today,
    'as_of' => $res['as_of'],
    'active_count' => count($active),
    'active' => $active,
    'history' => $history,
    'hint' => 'active: TILL равен as_of (последний день расчёта индекса). history: исключён — TILL в прошлом.',
]);
