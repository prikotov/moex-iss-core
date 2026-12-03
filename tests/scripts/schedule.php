<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/schedule.php — резолв календаря и CLI-контракт.
 * Сеть не трогают. Запуск: php tests/scripts/schedule.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';
require dirname(__DIR__, 2) . '/shared/MoexIssClient.php';

$skill = dirname(__DIR__, 2);
$blocks = fixture('schedule_stock');
$daily = $blocks['dailytable'];
$timetable = $blocks['timetable'];
check(count($timetable) === 7, 'schedule: timetable — 7 дней недели');
check(count($daily) > 50, 'schedule: dailytable — dozens of exceptions');
foreach ($timetable as $t) {
    check(in_array((int)$t['week_day'], [1, 2, 3, 4, 5, 6, 7], true), 'schedule: week_day 1…7');
    check(in_array((int)$t['is_work_day'], [0, 1], true), 'schedule: is_work_day 0/1');
}

// Исключение из dailytable (2026-11-28 — суббота без сессии) побеждает timetable
$days = MoexIssClient::resolveSchedule($daily, $timetable, '2026-11-27', '2026-11-30');
check(count($days) === 4, 'schedule: 4 дня в диапазоне');
check(($days[1]['date'] ?? '') === '2026-11-28' && $days[1]['is_work_day'] === 0 && $days[1]['source'] === 'dailytable', 'schedule: 2026-11-28 — выходной из dailytable');
check(($days[2]['date'] ?? '') === '2026-11-29' && $days[2]['is_work_day'] === 0, 'schedule: 2026-11-29 — выходной из dailytable');
check(($days[0]['source'] ?? '') === 'timetable' && $days[0]['is_work_day'] === 1, 'schedule: 2026-11-27 — рабочий по timetable');

// Обычный диапазон без исключений — всё из timetable
$d2 = MoexIssClient::resolveSchedule($daily, $timetable, '2026-12-01', '2026-12-07');
check(count($d2) === 7 && count(array_filter($d2, static fn(array $d): bool => $d['source'] === 'timetable')) === 7, 'schedule: декабрьская неделя — timetable');
check($d2[0]['date'] === '2026-12-01' && $d2[6]['date'] === '2026-12-07', 'schedule: границы диапазона');

// CLI-контракт: отказы без сети
$script = $skill . '/scripts/schedule.php';
exec('php ' . escapeshellarg($script) . ' --from 2026-12-10 --till 2026-12-01 2>/dev/null', $o, $rc);
check($rc === 1, 'schedule.php from > till: код выхода 1');

exec('php ' . escapeshellarg($script) . ' --from 2024-01-01 --till 2026-12-01 2>/dev/null', $o, $rc);
check($rc === 1, 'schedule.php диапазон > года: код выхода 1');

exec('php ' . escapeshellarg($script) . ' --date 2026-12 2>/dev/null', $o, $rc);
check($rc === 1, 'schedule.php --date не датой: код выхода 1');

exec('php ' . escapeshellarg($script) . ' --engine "../x" 2>/dev/null', $o, $rc);
check($rc === 1, 'schedule.php с плохим --engine: код выхода 1');

testFinish('scripts/schedule');
