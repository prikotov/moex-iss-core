<?php
/**
 * Офлайн-тесты moex-iss-core: scripts/schedule.php — контракт вывода и CLI-отказы.
 * Сеть не трогают. Запуск: php tests/scripts/schedule.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';

$fx = fixture('schedule_stock');
check(count($fx['timetable'] ?? []) === 7 && count($fx['dailytable'] ?? []) > 50, 'schedule: фикстура — timetable 7 строк, dailytable — десятки исключений');

// 27–30 ноября 2026: выходные 28 и 29 — в dailytable как нерабочие
$r = runScript('schedule.php', '--from 2026-11-27 --till 2026-11-30');
$j = $r['json'] ?? [];
check($r['rc'] === 0 && ($j['ok'] ?? false) === true, 'schedule.php: ok на фикстуре');
check(str_contains((string)($j['url'] ?? ''), '/iss/engines/stock.json?iss.only=dailytable%2Ctimetable'), 'schedule.php: URL режима');
$days = $j['days'] ?? [];
check(count($days) === 4 && ($days[0]['date'] ?? '') === '2026-11-27' && ($days[3]['date'] ?? '') === '2026-11-30', 'schedule.php: 4 дня в диапазоне');
check(($days[1]['date'] ?? '') === '2026-11-28' && ($days[1]['is_work_day'] ?? 1) === 0 && ($days[1]['source'] ?? '') === 'dailytable', 'schedule.php: 2026-11-28 — выходной из dailytable');
check(($days[2]['is_work_day'] ?? 1) === 0, 'schedule.php: 2026-11-29 — выходной из dailytable');
check(($days[0]['source'] ?? '') === 'timetable' && ($days[0]['is_work_day'] ?? 0) === 1 && ($days[0]['start_time'] ?? '') === '06:20:00', 'schedule.php: 2026-11-27 — рабочий по timetable');
check(($j['work_days'] ?? 0) === 2 && ($j['engine'] ?? '') === 'stock', 'schedule.php: 2 рабочих дня, режим stock');
check(count($j['timetable'] ?? []) === 7 && ($j['timetable'][0]['week_day'] ?? 0) === 1, 'schedule.php: timetable — 7 дней недели');
check(($j['next_work_day'] ?? null) === null, 'schedule.php: диапазон в прошлом — next_work_day пуст');

// Декабрьская неделя без исключений — все дни по timetable; выходные помечены рабочими (доп. сессия)
$w = runScript('schedule.php', '--from 2026-12-01 --till 2026-12-07')['json'] ?? [];
check(count($w['days'] ?? []) === 7 && array_filter($w['days'] ?? [], static fn (array $x): bool => $x['source'] !== 'timetable') === [], 'schedule.php: неделя — timetable');
check(($w['days'][0]['date'] ?? '') === '2026-12-01' && ($w['days'][6]['date'] ?? '') === '2026-12-07', 'schedule.php: границы диапазона');
check(($w['days'][5]['date'] ?? '') === '2026-12-06' && ($w['days'][5]['is_work_day'] ?? 0) === 1, 'schedule.php: суббота — is_work_day=1 (вечерняя сессия), не основная');
check(str_contains((string)($w['hint'] ?? ''), 'дополнительная'), 'schedule.php: подсказка про выходные');

// --date — один день
$one = runScript('schedule.php', '--date 2026-01-01')['json'] ?? [];
check(($one['from'] ?? '') === '2026-01-01' && ($one['till'] ?? '') === '2026-01-01' && count($one['days'] ?? []) === 1 && ($one['days'][0]['is_work_day'] ?? 1) === 0, 'schedule.php: --date 2026-01-01 — праздник из dailytable');

// CLI-контракт: отказы без сети и на фикстуре
check(runScript('schedule.php', '--from 2026-12-10 --till 2026-12-01')['rc'] === 1, 'schedule.php from > till: код выхода 1');
check(runScript('schedule.php', '--from 2024-01-01 --till 2026-12-01')['rc'] === 1, 'schedule.php диапазон > года: код выхода 1');
check(runScriptDry('schedule.php', '--date 2026-12')['rc'] === 1, 'schedule.php --date не датой: код выхода 1');
check(runScriptDry('schedule.php', '--engine "../x"')['rc'] === 1, 'schedule.php с плохим --engine: код выхода 1');

testFinish('scripts/schedule');
