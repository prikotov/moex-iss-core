<?php
/**
 * moex-iss-core / schedule — торговый календарь режима: рабочие дни, время сессий.
 * Источник: engines/{engine}.json — timetable (недельный шаблон) и dailytable
 * (исключения: праздники и особые дни). Параметры from/till ISS игнорирует —
 * диапазон режется на клиенте.
 *
 * php scripts/schedule.php [--date 2026-12-05 | --from 2026-12-01 --till 2026-12-31] [--engine stock]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/MoexIssClient.php';

$usage = 'php scripts/schedule.php [--date YYYY-MM-DD | --from YYYY-MM-DD --till YYYY-MM-DD] [--engine stock]';
[$pos, $opt] = MoexIssClient::argv($argv);
if ($pos !== []) {
    MoexIssClient::fail('schedule.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$date = MoexIssClient::optDate($opt, 'date');
$engine = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'engine'), 'engine', MoexIssClient::DEFAULT_ENGINE);
$from = MoexIssClient::optDate($opt, 'from', $date ?? date('Y-m-d'));
$till = MoexIssClient::optDate($opt, 'till', $date ?? date('Y-m-d', strtotime('+7 days')));
if ($from > $till) {
    MoexIssClient::fail("--from ({$from}) позже --till ({$till})");
}
if ((strtotime($till) - strtotime($from)) > 370 * 86400) {
    MoexIssClient::fail('диапазон больше года — сократи --from/--till');
}

$query = ['iss.only' => 'dailytable,timetable'];
$url = MoexIssClient::url('/engines/' . $engine, $query);
try {
    $blocks = MoexIssClient::iss('/engines/' . $engine, $query);
} catch (RuntimeException $e) {
    MoexIssClient::fail($e->getMessage(), ['url' => $url]);
}
$daily = is_array($blocks['dailytable'] ?? null) ? $blocks['dailytable'] : [];
$timetable = is_array($blocks['timetable'] ?? null) ? $blocks['timetable'] : [];
if ($timetable === []) {
    MoexIssClient::fail("ISS: нет timetable для режима «{$engine}»", ['url' => $url]);
}

$days = MoexIssClient::resolveSchedule($daily, $timetable, $from, $till);
$next = null;
foreach ($days as $d) {
    if ($d['is_work_day'] === 1 && $d['date'] >= date('Y-m-d')) {
        $next = $d;
        break;
    }
}

MoexIssClient::emit(MoexIssClient::envelope($url, 'schedule') + [
    'engine' => $engine,
    'from' => $from,
    'till' => $till,
    'work_days' => count(array_filter($days, static fn(array $d): bool => $d['is_work_day'] === 1)),
    'next_work_day' => $next,
    'days' => $days,
    'timetable' => array_map(static fn(array $r): array => [
        'week_day' => (int)($r['week_day'] ?? 0),
        'is_work_day' => (int)($r['is_work_day'] ?? 0),
        'start_time' => $r['start_time'] ?? null,
        'stop_time' => $r['stop_time'] ?? null,
    ], $timetable),
]);
