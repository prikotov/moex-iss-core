<?php
/**
 * Подстановка ISS для офлайн-тестов moex-iss-core: отдаёт сырые ответы из каталога
 * фикстур вместо сети. Включается переменной MOEX_ISS_CORE_FIXTURES=<каталог>.
 *
 * Фикстура выбирается по пути и параметрам запроса: search_<запрос>,
 * specification_<тикер>, trade_data_<тикер>, candles_<тикер>, indices_<тикер>,
 * aggregates_<тикер>, schedule_<режим>.
 */
declare(strict_types=1);

use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Exception\InfrastructureException;

final class FixtureComponent implements MoexIssComponentInterface
{
    public function __construct(private readonly string $dir)
    {
    }

    public function getContent(string $url, array $urlData, array $query): ?string
    {
        $name = self::name($url, $urlData, $query);
        $file = rtrim($this->dir, '/') . '/' . $name . '.json';
        if (!is_file($file)) {
            throw new InfrastructureException("fixture «{$name}» не найдена: {$file}");
        }
        $body = file_get_contents($file);

        return $body === false ? null : $body;
    }

    /** Имя фикстуры по аргументам getContent() библиотеки. */
    public static function name(string $url, array $urlData, array $query): string
    {
        $q = strtolower((string)($query['q'] ?? ''));
        $sec = strtolower((string)($urlData[3] ?? $urlData[0] ?? ''));

        return match (true) {
            $url === 'securities' => 'search_' . $q,
            str_ends_with($url, '/candles') => 'candles_' . $sec,
            str_starts_with($url, 'engines/%s/markets/%s/boards/%s/securities/%s') => 'trade_data_' . $sec,
            $url === 'securities/%s' => 'specification_' . $sec,
            $url === 'securities/%s/indices' => 'indices_' . $sec,
            $url === 'securities/%s/aggregates' => 'aggregates_' . $sec,
            $url === 'engines/%s' => 'schedule_' . $sec,
            default => 'unknown_' . md5($url),
        };
    }
}
