<?php
/**
 * Поиск инструментов ISS по подстроке: SECID, название, ISIN. Результат ранжирован
 * (точный SECID → префикс SECID → вхождение в имя), фильтры по типу и торгуемости.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/bootstrap.php';

$usage = 'php scripts/search.php --query "Сбербанк" [--type common_share] [--traded-only] [--limit 20]';
[$pos, $opt] = MoexIssClient::argv($argv, ['traded-only']);
if ($pos !== []) {
    MoexIssClient::fail('search.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$query = trim(MoexIssClient::requireOpt($opt, 'query', $usage));
if ($query === '') {
    MoexIssClient::fail('--query: пустая строка', ['usage' => $usage]);
}
$type = MoexIssClient::optString($opt, 'type');
$tradedOnly = MoexIssClient::optFlag($opt, 'traded-only');
$limit = MoexIssClient::optInt($opt, 'limit', 1, 20, 100);

$result = moex_services()['security']->searchRanked($query, $type, $tradedOnly);
if (!$result->success) {
    MoexIssClient::failResult($result, 'ISS: поиск не выполнен', $query);
}
$rows = array_map(static fn ($s): array => [
    'rank' => $s->rank,
    'match' => $s->match,
    'secid' => $s->secid,
    'name' => $s->name,
    'shortname' => $s->shortName,
    'isin' => $s->isin,
    'type' => $s->typeName,
    'group' => $s->group,
    'is_traded' => $s->isTraded,
    'primary_boardid' => $s->primaryBoardId,
    'emitent_title' => $s->emitentTitle,
], $result->securities);

MoexIssClient::emit(MoexIssClient::envelope($result->request, 'search', [
    'query' => $query,
    'filters' => ['type' => $type, 'traded_only' => $tradedOnly],
    'fetched' => $result->fetched,
    'matched' => $result->matched,
    'filtered' => count($rows),
    'best' => $rows[0] ?? null,
    'results' => array_slice($rows, 0, $limit),
]));
