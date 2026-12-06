<?php
/**
 * Торговый календарь режима на диапазон дат: рабочий ли день, время сессий, следующий рабочий день.
 * Календарь ISS ставит выходные как рабочие дни (дополнительная сессия) — для «торгового дня»
 * основной сессии сверяй с днём недели.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/bootstrap.php';

$usage = 'php scripts/schedule.php [--date YYYY-MM-DD | --from YYYY-MM-DD --till YYYY-MM-DD] [--engine stock]';
[$pos, $opt] = MoexIssClient::argv($argv);
if ($pos !== []) {
    MoexIssClient::fail('schedule.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$date = MoexIssClient::optDate($opt, 'date');
$engine = MoexIssClient::pathPart(MoexIssClient::optString($opt, 'engine'), 'engine', MoexIssClient::DEFAULT_ENGINE);
$from = MoexIssClient::optDate($opt, 'from', $date ?? Moex\Core\Service\IssDate::today());
$till = MoexIssClient::optDate($opt, 'till', $date ?? Moex\Core\Service\IssDate::shift($from, '+7 days'));
if ($from > $till) {
    MoexIssClient::fail("--from ({$from}) позже --till ({$till})");
}

$result = moex_services()['schedule']->getWorkingDays($engine, $from, $till);
if (!$result->success) {
    MoexIssClient::failResult($result, 'ISS: календарь режима не получен', $engine);
}
$day = static fn ($d): array => [
    'date' => $d->date,
    'is_work_day' => $d->isWorkDay,
    'start_time' => $d->startTime,
    'stop_time' => $d->stopTime,
    'source' => $d->source,
];
$days = array_map($day, $result->days);

MoexIssClient::emit(MoexIssClient::envelope($result->request, 'schedule', [
    'engine' => $engine,
    'from' => $from,
    'till' => $till,
    'work_days' => count(array_filter($days, static fn (array $d): bool => $d['is_work_day'] === 1)),
    'next_work_day' => $result->nextWorkDay !== null ? $day($result->nextWorkDay) : null,
    'days' => $days,
    'timetable' => array_map(static fn ($t): array => [
        'week_day' => $t->weekDay,
        'is_work_day' => $t->isWorkDay,
        'start_time' => $t->startTime,
        'stop_time' => $t->stopTime,
    ], $result->timetable),
    'hint' => 'is_work_day=1 на выходных — дополнительная (вечерняя) сессия, не основная.',
]));
