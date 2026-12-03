<?php
/**
 * moex-iss-core / search — поиск инструментов и резолв тикера по названию.
 *
 * php scripts/search.php --query "Сбербанк" [--type common_share] [--traded-only] [--limit 20]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/MoexIssClient.php';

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

$url = MoexIssClient::url('/securities', ['q' => $query, 'iss.only' => 'securities']);
try {
    $blocks = MoexIssClient::iss('/securities', ['q' => $query, 'iss.only' => 'securities']);
} catch (RuntimeException $e) {
    MoexIssClient::fail($e->getMessage(), ['url' => $url]);
}
$rows = $blocks['securities'] ?? [];
$ranked = MoexIssClient::rankSearch(is_array($rows) ? $rows : [], $query);
$total = count($ranked);

if ($type !== null) {
    $ranked = array_values(array_filter($ranked, static fn(array $r): bool => $r['type'] === $type));
}
if ($tradedOnly) {
    $ranked = array_values(array_filter($ranked, static fn(array $r): bool => $r['is_traded'] === 1));
}
$filtered = count($ranked);

MoexIssClient::emit(MoexIssClient::envelope($url, 'search') + [
    'query' => $query,
    'filters' => ['type' => $type, 'traded_only' => $tradedOnly],
    'fetched' => is_array($rows) ? count($rows) : 0,
    'matched' => $total,
    'filtered' => $filtered,
    'best' => $ranked[0] ?? null,
    'results' => array_slice($ranked, 0, $limit),
]);
