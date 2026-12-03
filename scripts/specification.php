<?php
/**
 * moex-iss-core / specification — спецификация инструмента: ISIN, тип, уровень списка,
 * эмиссия, площадки торгов. Флаг «инструмент не найден» — тоже результат.
 *
 * php scripts/specification.php --ticker SBER
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/MoexIssClient.php';

$usage = 'php scripts/specification.php --ticker SBER';
[$pos, $opt] = MoexIssClient::argv($argv);
if ($pos !== []) {
    MoexIssClient::fail('specification.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$ticker = MoexIssClient::ticker(MoexIssClient::requireOpt($opt, 'ticker', $usage));

$query = ['iss.only' => 'description,boards'];
$url = MoexIssClient::url('/securities/' . $ticker, $query);
try {
    $blocks = MoexIssClient::iss('/securities/' . $ticker, $query);
} catch (RuntimeException $e) {
    MoexIssClient::fail($e->getMessage(), ['url' => $url]);
}

$descriptionRows = MoexIssClient::requireBlock($blocks, 'description', $ticker);
$desc = MoexIssClient::descriptionMap($descriptionRows);
$boards = MoexIssClient::boards(is_array($blocks['boards'] ?? null) ? $blocks['boards'] : []);
$primary = MoexIssClient::primaryBoard($boards);
$traded = array_values(array_filter($boards, static fn(array $b): bool => $b['is_traded'] === 1));

MoexIssClient::emit(MoexIssClient::envelope($url, 'specification') + [
    'ticker' => $ticker,
    'secid' => $desc['SECID'] ?? $ticker,
    'name' => $desc['NAME'] ?? null,
    'shortname' => $desc['SHORTNAME'] ?? null,
    'isin' => $desc['ISIN'] ?? null,
    'regnumber' => $desc['REGNUMBER'] ?? null,
    'type' => $desc['TYPE'] ?? null,
    'group' => $desc['GROUP'] ?? null,
    'typename' => $desc['TYPENAME'] ?? null,
    'listlevel' => isset($desc['LISTLEVEL']) ? (int)$desc['LISTLEVEL'] : null,
    'issuesize' => isset($desc['ISSUESIZE']) ? (float)$desc['ISSUESIZE'] : null,
    'facevalue' => MoexIssClient::num($desc['FACEVALUE'] ?? null),
    'faceunit' => $desc['FACEUNIT'] ?? null,
    'issuedate' => $desc['ISSUEDATE'] ?? null,
    'issuer' => $desc['ISSUENAME'] ?? null,
    'emitent_id' => $desc['EMITTER_ID'] ?? null,
    'primary_board' => $primary,
    'traded_boards' => $traded,
    'boards' => $boards,
    'description' => $desc,
]);
