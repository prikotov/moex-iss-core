<?php
/**
 * Офлайн-тесты moex-iss-core: shared/MoexIssClient.php (CLI-помощники, конверт, URL)
 * и shared/FixtureComponent.php (подстановка ISS). Сеть не трогают.
 * Запуск: php tests/shared/client.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../fixtures.php';
require skillDir() . '/shared/bootstrap.php';

use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Exception\InfrastructureException;

// Подстановка ISS: реализует интерфейс компонента библиотеки и отдаёт тело фикстуры
check(in_array(MoexIssComponentInterface::class, class_implements(FixtureComponent::class), true), 'fixture component: реализует MoexIssComponentInterface');
$component = new FixtureComponent(__DIR__ . '/../fixtures');
$body = $component->getContent('securities/%s', ['SBER'], ['iss.only' => 'description,boards']);
check(is_string($body) && str_contains($body, 'RU0009029540'), 'fixture component: отдаёт тело фикстуры');
try {
    $component->getContent('securities/%s', ['NOPE'], []);
    check(false, 'fixture component: нет фикстуры — исключение');
} catch (InfrastructureException) {
    check(true, 'fixture component: нет фикстуры — исключение');
}

// Имя фикстуры по аргументам getContent() библиотеки
$name = static fn (string $url, array $urlData, array $query): string => FixtureComponent::name($url, $urlData, $query);
check($name('securities', [], ['q' => 'GAZP']) === 'search_gazp', 'fixture name: поиск по запросу');
check($name('securities/%s', ['SBER'], ['iss.only' => 'description,boards']) === 'specification_sber', 'fixture name: спецификация');
check($name('securities/%s/indices', ['LSRG'], []) === 'indices_lsrg', 'fixture name: индексы');
check($name('securities/%s/aggregates', ['sber'], ['iss.only' => 'aggregates']) === 'aggregates_sber', 'fixture name: итоги');
check($name('engines/%s/markets/%s/boards/%s/securities/%s', ['stock', 'shares', 'TQBR', 'SBER'], []) === 'trade_data_sber', 'fixture name: рыночные данные');
check($name('engines/%s/markets/%s/boards/%s/securities/%s/candles', ['stock', 'shares', 'TQBR', 'SBER'], ['interval' => '24']) === 'candles_sber', 'fixture name: свечи');
check($name('engines/%s', ['stock'], ['iss.only' => 'dailytable,timetable']) === 'schedule_stock', 'fixture name: календарь');

// URL из поля request результата библиотеки
$url = MoexIssClient::url(['path' => 'securities/SBER', 'query' => ['iss.only' => 'description,boards']]);
check(str_ends_with((string)parse_url($url, PHP_URL_PATH), '/iss/securities/SBER.json'), 'url: путь заканчивается .json');
check(str_contains((string)$url, 'iss.only=description%2Cboards'), 'url: параметр запроса сохранён');
check(str_contains((string)$url, 'iss.json=extended') && str_contains((string)$url, 'iss.meta=off'), 'url: параметры ISS добавлены автоматически');
check(str_starts_with((string)$url, 'https://iss.moex.com/iss/'), 'url: база ISS');
check(MoexIssClient::url(null) === null, 'url: без request — null');
check(count(MoexIssClient::urls([['path' => 'a', 'query' => []], null])) === 1, 'urls: пустые отброшены');

// Конверт
$env = MoexIssClient::envelope(['path' => 'securities', 'query' => ['q' => 'GAZP']], 'search', ['query' => 'GAZP']);
check(($env['ok'] ?? false) === true && ($env['source'] ?? '') === 'moex-iss' && ($env['operation'] ?? '') === 'search', 'envelope: ok/source/operation');
check(str_ends_with((string)($env['fetched_at'] ?? ''), ' UTC'), 'envelope: fetched_at в UTC');
check(($env['query'] ?? null) === 'GAZP', 'envelope: дополнительные поля');

// Числа
check(MoexIssClient::num('12.5') === 12.5, 'num: строка → float');
check(MoexIssClient::num(7) === 7.0, 'num: int → float');
check(MoexIssClient::num(null) === null && MoexIssClient::num('') === null && MoexIssClient::num('abc') === null, 'num: нечисло → null');

// Разбор аргументов
[$pos, $opt] = MoexIssClient::argv(['x', 'extra', '--ticker', 'SBER', '--from=2026-01-01', '--traded-only', '--note', '--dry'], ['traded-only']);
check($pos === ['extra'], 'argv: позиционные');
check(($opt['ticker'] ?? '') === 'SBER', 'argv: --key value');
check(($opt['from'] ?? '') === '2026-01-01', 'argv: --key=value');
check(($opt['traded-only'] ?? false) === true, 'argv: флаг');
check(($opt['note'] ?? 'x') === '' && ($opt['dry'] ?? 'x') === '', 'argv: за опцией идёт флаг — значение пустое');

// Проверки без отказа
check(MoexIssClient::ticker('RU000A10BK17') === 'RU000A10BK17', 'ticker: ISIN-подобный SECID');
check(MoexIssClient::ticker('lsrg') === 'lsrg', 'ticker: регистр сохраняется');
check(MoexIssClient::pathPart(null, 'board', 'TQBR') === 'TQBR' && MoexIssClient::pathPart('TQCB', 'board', 'TQBR') === 'TQCB', 'pathPart: значение по умолчанию и своё');
check(MoexIssClient::optInt(['interval' => '24'], 'interval', 1, 24) === 24 && MoexIssClient::optInt([], 'interval', 1, 24) === 24, 'optInt: значение и умолчание');
check(MoexIssClient::optDate(['from' => '2026-11-01'], 'from') === '2026-11-01' && MoexIssClient::optDate([], 'from', '2026-11-02') === '2026-11-02', 'optDate: значение и умолчание');
check(MoexIssClient::CANDLE_INTERVALS === [1, 10, 60, 24, 7, 31, 4], 'интервалы свечей');

// Сервисы библиотеки через bootstrap: один компонент на все сервисы
putenv('MOEX_ISS_CORE_FIXTURES=' . __DIR__ . '/../fixtures');
$services = moex_services();
putenv('MOEX_ISS_CORE_FIXTURES');
check($services['component'] instanceof FixtureComponent, 'bootstrap: с MOEX_ISS_CORE_FIXTURES сервисы работают на фикстурах');
check($services['security']->getSpecification('SBER')->success, 'bootstrap: сервис спецификации');
check($services['candles']->getCandles('SBER', '2026-11-01', '2026-12-05', '24', maxPages: 2)->pages === 1, 'bootstrap: сервис свечей');

testFinish('shared/client');
