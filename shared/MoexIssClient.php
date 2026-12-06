<?php
/**
 * CLI-помощники moex-iss-core: разбор аргументов, проверки, конверт вывода.
 * HTTP и разбор ответов ISS — в библиотеке prikotov/moex-core (shared/bootstrap.php).
 * PHP 8.4+.
 */
declare(strict_types=1);

use Moex\Core\Component\Moex\IssUrl;

final class MoexIssClient
{
    /** Базовый URL ISS; переопределение — только для тестов. */
    public const HOST = IssUrl::DEFAULT_BASE_URL;
    public const DEFAULT_ENGINE = 'stock';
    public const DEFAULT_MARKET = 'shares';
    public const DEFAULT_BOARD = 'TQBR';
    public const CANDLE_INTERVALS = [1, 10, 60, 24, 7, 31, 4];

    public static function baseUrl(): string
    {
        $v = getenv('MOEX_ISS_CORE_BASE_URL');
        return rtrim(is_string($v) && $v !== '' ? $v : self::HOST, '/');
    }

    public static function nowUtc(): string
    {
        // 'U' внутри формата date() — epoch-секунды; поэтому суффикс конкатенируем.
        return gmdate('Y-m-d H:i:s') . ' UTC';
    }

    // ------------------------------------------------------------------
    // CLI
    // ------------------------------------------------------------------

    /** Разбор аргументов: позиционные + --key value + --key=value + флаги. */
    public static function argv(array $argv, array $flags = []): array
    {
        $opt = [];
        $pos = [];
        $n = count($argv);
        for ($i = 1; $i < $n; $i++) {
            $a = $argv[$i];
            if (str_starts_with($a, '--')) {
                $k = substr($a, 2);
                if (in_array($k, $flags, true)) {
                    $opt[$k] = true;
                    continue;
                }
                if (str_contains($k, '=')) {
                    [$k, $v] = explode('=', $k, 2);
                    $opt[$k] = $v;
                    continue;
                }
                $next = $argv[$i + 1] ?? '';
                $opt[$k] = str_starts_with((string)$next, '--') ? '' : $next;
                if ($opt[$k] !== '') {
                    $i++;
                }
            } else {
                $pos[] = $a;
            }
        }
        return [$pos, $opt];
    }

    public static function optString(array $opt, string $key): ?string
    {
        $v = $opt[$key] ?? null;
        return is_string($v) && $v !== '' ? $v : null;
    }

    public static function optFlag(array $opt, string $key): bool
    {
        return ($opt[$key] ?? false) === true;
    }

    public static function optInt(array $opt, string $key, int $min, ?int $default = null, ?int $max = null): ?int
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            return $default;
        }
        $range = $max === null ? "целое ≥ {$min}" : "целое {$min}…{$max}";
        if (preg_match('~^-?\d+$~', $v) !== 1 || (int)$v < $min || ($max !== null && (int)$v > $max)) {
            self::fail("--{$key}: ожидалось {$range}, получено «{$v}»");
        }
        return (int)$v;
    }

    /** Опция-дата YYYY-MM-DD; при отсутствии — $default. */
    public static function optDate(array $opt, string $key, ?string $default = null): ?string
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            return $default;
        }
        $d = DateTime::createFromFormat('!Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v) {
            self::fail("--{$key}: ожидалась дата YYYY-MM-DD, получено «{$v}»");
        }
        return $v;
    }

    public static function requireOpt(array $opt, string $key, string $usage): string
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            self::fail("нужна опция --{$key}", ['usage' => $usage]);
        }
        return $v;
    }

    /** Тикер/SECID: буквы, цифры, «.», «-», «_»; до 24 символов. Регистр сохраняется. */
    public static function ticker(string $v, string $key = 'ticker'): string
    {
        if (preg_match('~^[A-Za-z0-9][A-Za-z0-9._-]{0,23}$~', $v) !== 1) {
            self::fail("--{$key}: ожидался SECID вида SBER или RU000A10BK17, получено «{$v}»");
        }
        return $v;
    }

    /** Часть пути режима (engine, market, board): та же маска, отказ до запроса. */
    public static function pathPart(?string $v, string $key, string $default): string
    {
        if ($v === null) {
            return $default;
        }
        if (preg_match('~^[A-Za-z0-9][A-Za-z0-9._-]{0,23}$~', $v) !== 1) {
            self::fail("--{$key}: ожидался код вида shares или TQBR, получено «{$v}»");
        }
        return $v;
    }

    // ------------------------------------------------------------------
    // Вывод
    // ------------------------------------------------------------------

    /** Печать результата: JSON в stdout, код выхода 0/1. */
    public static function emit(array $json, int $exit = 0): never
    {
        echo json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
        exit($exit);
    }

    /** Отказ: причина в stderr и в JSON (ok=false, error), код выхода 1. */
    public static function fail(string $error, array $extra = [], int $exit = 1): never
    {
        fwrite(STDERR, 'error: ' . $error . "\n");
        self::emit(['ok' => false, 'error' => $error] + $extra, $exit);
    }

    /**
     * Конверт успешного ответа: источник, URL запроса, время выборки.
     * $request — поле request результата библиотеки (путь и параметры).
     */
    public static function envelope(?array $request, string $operation, array $extra = []): array
    {
        return [
            'ok' => true,
            'source' => 'moex-iss',
            'operation' => $operation,
            'url' => self::url($request),
            'fetched_at' => self::nowUtc(),
        ] + $extra;
    }

    /** URL запроса к ISS из поля request результата (путь уже с подставленным тикером). */
    public static function url(?array $request): ?string
    {
        if ($request === null) {
            return null;
        }

        return IssUrl::build(self::baseUrl(), (string)($request['path'] ?? ''), [], (array)($request['query'] ?? []));
    }

    /** Ссылки на все страницы истории. @param array<int, array{path: string, query: array<string, scalar|null>}> $requests */
    public static function urls(array $requests): array
    {
        return array_values(array_filter(array_map([self::class, 'url'], $requests)));
    }

    /** Отказ по результату библиотеки: ошибка сети или пустой ответ ISS. */
    public static function failResult(object $result, string $fallback, string $ticker): never
    {
        $error = $result->error !== null && $result->error !== '' ? $result->error : $fallback;
        $extra = ['ticker' => $ticker, 'hint' => 'резолв тикера: php <skill-dir>/scripts/search.php --query …'];
        if ($result->request !== null) {
            $extra['url'] = self::url((array)$result->request);
        }
        self::fail($error, $extra);
    }

    /** Строка marketdata → число; пустые значения ISS отдаёт null. */
    public static function num(mixed $v): ?float
    {
        return is_numeric($v) ? (float)$v : null;
    }
}
