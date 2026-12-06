<?php
/**
 * Подготовка moex-iss-core: автозагрузка библиотеки prikotov/moex-core и её сервисы.
 * Один HTTP-клиент на все скрипты навыка — компонент библиотеки; разбор ответов,
 * ранжирование поиска, страницы свечей и календарь — тоже в библиотеке.
 *
 * Переменные окружения:
 * - MOEX_ISS_CORE_BASE_URL  — базовый URL ISS (только для тестов);
 * - MOEX_ISS_CORE_FIXTURES  — каталог сырых ответов ISS вместо сети (офлайн-тесты).
 */
declare(strict_types=1);

require_once __DIR__ . '/MoexIssClient.php';

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    MoexIssClient::fail('нет vendor/autoload.php — выполни composer install в каталоге навыка');
}
require_once $autoload;
require_once __DIR__ . '/FixtureComponent.php';

use Moex\Core\Component\Moex\MoexIssComponent;
use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Service\Candle\CandleService;
use Moex\Core\Service\Schedule\ScheduleService;
use Moex\Core\Service\Security\SecurityService;
use Psr\Log\NullLogger;

/**
 * @return array{security: SecurityService, candles: CandleService, schedule: ScheduleService, component: MoexIssComponentInterface}
 */
function moex_services(): array
{
    $fixtures = getenv('MOEX_ISS_CORE_FIXTURES');
    $component = is_string($fixtures) && $fixtures !== ''
        ? new FixtureComponent($fixtures)
        : new MoexIssComponent(new NullLogger(), MoexIssClient::baseUrl());

    return [
        'component' => $component,
        'security' => new SecurityService($component),
        'candles' => new CandleService($component),
        'schedule' => new ScheduleService($component),
    ];
}
