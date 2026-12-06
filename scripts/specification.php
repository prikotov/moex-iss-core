<?php
/**
 * Спецификация инструмента: описание (ISIN, тип, эмитент), площадки торговли и основная площадка.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/bootstrap.php';

$usage = 'php scripts/specification.php --ticker SBER';
[$pos, $opt] = MoexIssClient::argv($argv);
if ($pos !== []) {
    MoexIssClient::fail('specification.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$ticker = MoexIssClient::ticker(MoexIssClient::requireOpt($opt, 'ticker', $usage));

$result = moex_services()['security']->getSpecification($ticker);
if (!$result->success) {
    MoexIssClient::failResult($result, 'ISS: спецификация не получена', $ticker);
}
$spec = $result->specifications[0] ?? null;
// Неизвестный SECID → HTTP 200 и пустой блок description.
if ($spec === null || $spec->secid === '') {
    MoexIssClient::fail("ISS: блок «description» пуст — инструмент «{$ticker}» не найден", [
        'ticker' => $ticker,
        'url' => MoexIssClient::url($result->request),
        'hint' => 'резолв тикера: php <skill-dir>/scripts/search.php --query …',
    ]);
}
$boards = array_map(static fn ($b): array => [
    'boardid' => $b->boardId,
    'title' => $b->title,
    'engine' => $b->engine,
    'market' => $b->market,
    'is_traded' => $b->isTraded,
    'is_primary' => $b->isPrimary,
    'currencyid' => $b->currencyId,
    'listed_from' => $b->listedFrom,
    'listed_till' => $b->listedTill,
    'history_from' => $b->historyFrom,
    'history_till' => $b->historyTill,
    'decimals' => $b->decimals,
], $spec->boards);
$traded = array_values(array_filter($boards, static fn (array $b): bool => $b['is_traded'] === 1));

MoexIssClient::emit(MoexIssClient::envelope($result->request, 'specification', [
    'ticker' => $ticker,
    'secid' => $spec->secid,
    'name' => $spec->name,
    'shortname' => $spec->shortName,
    'isin' => $spec->isin,
    'regnumber' => $spec->regNumber,
    'type' => $spec->type,
    'group' => $spec->group,
    'typename' => $spec->typeName,
    'listlevel' => $spec->listLevel,
    'issuesize' => $spec->issueSize,
    'facevalue' => MoexIssClient::num($spec->faceValue),
    'faceunit' => $spec->faceUnit,
    'issuedate' => $spec->issueDate,
    'issuer' => $spec->issuer,
    'emitent_id' => $spec->emitentId,
    'primary_board' => $spec->primaryBoard !== null ? $boards[array_search($spec->primaryBoard, $spec->boards, true)] : null,
    'traded_boards' => $traded,
    'boards' => $boards,
    'description' => (array)$spec->description,
]));
