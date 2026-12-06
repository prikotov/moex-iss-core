<?php
/**
 * Индексы Мосбиржи, в которые входит инструмент: действующие (TILL равен последнему дню расчёта)
 * и исключённые (TILL в прошлом; поле при этом не пустое).
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/bootstrap.php';

$usage = 'php scripts/indices.php --ticker SBER [--today YYYY-MM-DD]';
[$pos, $opt] = MoexIssClient::argv($argv);
if ($pos !== []) {
    MoexIssClient::fail('indices.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$ticker = MoexIssClient::ticker(MoexIssClient::requireOpt($opt, 'ticker', $usage));
$today = MoexIssClient::optDate($opt, 'today', Moex\Core\Service\IssDate::today());

$result = moex_services()['security']->getIndices($ticker, onlyActual: false);
if (!$result->success) {
    MoexIssClient::failResult($result, 'ISS: индексы инструмента не получены', $ticker);
}
$rows = array_map(static fn ($i): array => [
    'secid' => $i->secid,
    'shortname' => $i->shortName,
    'from' => $i->from,
    'till' => $i->till,
    'currentvalue' => $i->currentValue,
    'lastchange' => $i->lastChange,
    'lastchangeprc' => $i->lastChangePrc,
    'active' => $i->isActive === true,
], $result->indices);
$active = array_values(array_filter($rows, static fn (array $i): bool => $i['active']));
$history = array_values(array_filter($rows, static fn (array $i): bool => !$i['active']));

MoexIssClient::emit(MoexIssClient::envelope($result->request, 'indices', [
    'ticker' => $ticker,
    'today' => $today,
    'as_of' => $result->asOf,
    'active_count' => count($active),
    'active' => $active,
    'history' => $history,
    'hint' => 'active: TILL равен as_of (последний день расчёта индекса). history: исключён — TILL в прошлом.',
]));
