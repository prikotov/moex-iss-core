<?php
/**
 * Общий клиент moex-iss-core: HTTP к ISS, разбор ответов, CLI-помощники.
 * PHP 8.4+, ext-curl. Без composer.
 *
 * ISS отдаёт `[{meta}, {блок: [строки]}]` при iss.json=extended: строки — объекты,
 * а не columns/data.iss() возвращает второй элемент — карту блоков.
 */
declare(strict_types=1);

final class MoexIssClient
{
    public const UA = 'Mozilla/5.0 (research; moex-iss-core)';
    public const HOST = 'https://iss.moex.com';
    public const BASE_PATH = '/iss';
    /** Суффикс .json обязателен: без него ISS отдаёт XML. */
    public const JSON = 'extended';
    public const DEFAULT_ENGINE = 'stock';
    public const DEFAULT_MARKET = 'shares';
    public const DEFAULT_BOARD = 'TQBR';
    /** ISS отдаёт не более 500 свечей за запрос — страница истории. */
    public const CANDLE_PAGE = 500;
    public const CANDLE_INTERVALS = [1, 10, 60, 24, 7, 31, 4];
    /** Приоритет типов при ранжировании поиска: акция раньше индекса и облигации. */
    public const TYPE_PRIORITY = [
        'common_share' => 0, 'preferred_share' => 1, 'stock_shares' => 1, 'etf' => 2, 'fond' => 2,
        'exchange_bond' => 3, 'corporate_bond' => 3, 'ofz_bond' => 3, 'bond' => 3,
        'stock_index_pf' => 4, 'stock_index_if' => 4, 'stock_index' => 4, 'index' => 4,
        'currency' => 5, 'futures' => 5, 'option' => 5,
    ];

    /** Базовый URL; переопределение — только для фикстур тестов. */
    public static function baseUrl(): string
    {
        $v = getenv('MOEX_ISS_CORE_BASE_URL');
        return rtrim(is_string($v) && $v !== '' ? $v : self::HOST, '/');
    }

    public static function timeout(): int
    {
        $v = getenv('MOEX_ISS_CORE_TIMEOUT');
        return is_string($v) && preg_match('~^\d+$~', $v) === 1 ? (int)$v : 30;
    }

    public static function nowUtc(): string
    {
        // 'U' внутри формата date() — epoch-секунды; поэтому суффикс конкатенируем.
        return gmdate('Y-m-d H:i:s') . ' UTC';
    }

    // ------------------------------------------------------------------
    // HTTP
    // ------------------------------------------------------------------

    /** URL запроса к ISS: база + /iss + путь + .json + query. */
    public static function url(string $path, array $query = []): string
    {
        $q = $query + ['iss.meta' => 'off', 'iss.json' => self::JSON];
        return self::baseUrl() . self::BASE_PATH . $path . '.json?' . http_build_query($q);
    }

    /** GET через curl; gzip распаковывается curl. */
    public static function http(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::timeout(),
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => self::UA,
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        unset($ch);
        return ['body' => is_string($body) ? $body : $err, 'status' => $status];
    }

    /**
     * Тело ответа → карта блоков. Бросает RuntimeException при неверном JSON
     * или пустом ответе. Чистая функция — тестируется на фикстурах.
     */
    public static function decode(string $body): array
    {
        $json = json_decode($body, true);
        if (!is_array($json)) {
            throw new RuntimeException('ISS: ответ не JSON (возможно, XML без суффикса .json или страница ошибки)');
        }
        $blocks = $json[1] ?? null;
        if (!is_array($blocks)) {
            throw new RuntimeException('ISS: в ответе нет блока данных');
        }
        return $blocks;
    }

    /** Запрос к ISS: путь без /iss и .json, query — параметры. Возвращает блоки. */
    public static function iss(string $path, array $query = []): array
    {
        $url = self::url($path, $query);
        $r = self::http($url);
        if ($r['status'] !== 200) {
            throw new RuntimeException("ISS: HTTP {$r['status']} — {$url}");
        }
        try {
            return self::decode($r['body']);
        } catch (RuntimeException $e) {
            throw new RuntimeException($e->getMessage() . " — {$url}");
        }
    }

    /** Путь режима торгов: engines/{engine}/markets/{market}/boards/{board}/securities/{sec}. */
    public static function marketPath(string $sec, string $engine, string $market, string $board): string
    {
        return '/engines/' . rawurlencode($engine) . '/markets/' . rawurlencode($market)
            . '/boards/' . rawurlencode($board) . '/securities/' . rawurlencode($sec);
    }

    // ------------------------------------------------------------------
    // Разбор блоков (чистые функции)
    // ------------------------------------------------------------------

    /** Блок description: [{name, value}] → карта name → value. */
    public static function descriptionMap(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $k = (string)($row['name'] ?? '');
            if ($k !== '') {
                $map[$k] = $row['value'] ?? null;
            }
        }
        return $map;
    }

    /** Блок boards → список площадок с полями в нижнем регистре; торгуемые первыми. */
    public static function boards(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'boardid' => $row['boardid'] ?? null,
                'title' => $row['title'] ?? null,
                'engine' => $row['engine'] ?? null,
                'market' => $row['market'] ?? null,
                'is_traded' => (int)($row['is_traded'] ?? 0),
                'is_primary' => (int)($row['is_primary'] ?? 0),
                'currencyid' => $row['currencyid'] ?? null,
                'listed_from' => $row['listed_from'] ?? null,
                'listed_till' => $row['listed_till'] ?? null,
                'history_from' => $row['history_from'] ?? null,
                'history_till' => $row['history_till'] ?? null,
            ];
        }
        usort($out, static fn(array $a, array $b): int => [$b['is_primary'], $b['is_traded']] <=> [$a['is_primary'], $a['is_traded']]);
        return $out;
    }

    /** Основная площадка: is_primary=1, иначе первая торгуемая, иначе первая. */
    public static function primaryBoard(array $boards): ?array
    {
        foreach ($boards as $b) {
            if ($b['is_primary'] === 1) {
                return $b;
            }
        }
        foreach ($boards as $b) {
            if ($b['is_traded'] === 1) {
                return $b;
            }
        }
        return $boards[0] ?? null;
    }

    /**
     * Ранжирование поиска. ISS ищет подстроку по secid, имени, ISIN и отдаёт до 100
     * строк без сортировки по релевантности (q=GAZP: FIXGAZP, GPBRA, GAZP).
     * Ранг: 1 — точное совпадение secid, 2 — префикс secid, 3 — вхождение в имя.
     * Внутри ранга: торгующиеся, приоритет типа, короткое имя. null — мимо.
     */
    public static function rankSearch(array $rows, string $query): array
    {
        $q = mb_strtolower(trim($query), 'UTF-8');
        $out = [];
        foreach ($rows as $row) {
            $secid = mb_strtolower((string)($row['secid'] ?? ''), 'UTF-8');
            $name = mb_strtolower((string)($row['name'] ?? ''), 'UTF-8');
            $short = mb_strtolower((string)($row['shortname'] ?? ''), 'UTF-8');
            if ($secid === $q) {
                $rank = 1;
                $match = 'secid';
            } elseif ($secid !== '' && str_starts_with($secid, $q)) {
                $rank = 2;
                $match = 'secid-prefix';
            } elseif (str_contains($name, $q) || str_contains($short, $q)) {
                $rank = 3;
                $match = 'name';
            } else {
                continue;
            }
            $type = (string)($row['type'] ?? '');
            $out[] = [
                'rank' => $rank,
                'match' => $match,
                'secid' => $row['secid'] ?? null,
                'name' => $row['name'] ?? null,
                'shortname' => $row['shortname'] ?? null,
                'isin' => $row['isin'] ?? null,
                'type' => $type,
                'group' => $row['group'] ?? null,
                'is_traded' => (int)($row['is_traded'] ?? 0),
                'primary_boardid' => $row['primary_boardid'] ?? null,
                'emitent_title' => $row['emitent_title'] ?? null,
                '_prio' => self::TYPE_PRIORITY[$type] ?? 9,
                '_len' => mb_strlen((string)($row['name'] ?? ''), 'UTF-8'),
            ];
        }
        usort($out, static fn(array $a, array $b): int =>
            [$a['rank'], -$a['is_traded'], $a['_prio'], $a['_len']] <=> [$b['rank'], -$b['is_traded'], $b['_prio'], $b['_len']]);
        foreach ($out as &$r) {
            unset($r['_prio'], $r['_len']);
        }
        unset($r);
        return $out;
    }

    /**
     * Индексы инструмента. Активное участие: TILL равен самой поздней дате в ответе
     * (последний день perl-расчёта индекса — обычно вчера), и эта дата не старше 10 дней.
     * Исключённый индекс: TILL в прошлом (LSRG: IMOEX till 2021-12-16).
     */
    public static function markActiveIndices(array $rows, string $today): array
    {
        $max = '';
        foreach ($rows as $row) {
            $till = (string)($row['TILL'] ?? '');
            if ($till > $max) {
                $max = $till;
            }
        }
        $asOf = $max !== '' ? $max : null;
        $fresh = $asOf !== null && $asOf >= date('Y-m-d', strtotime($today . ' -10 days'));
        $out = [];
        foreach ($rows as $row) {
            $till = (string)($row['TILL'] ?? '');
            $out[] = [
                'secid' => $row['SECID'] ?? null,
                'shortname' => $row['SHORTNAME'] ?? null,
                'from' => $row['FROM'] ?? null,
                'till' => $till !== '' ? $till : null,
                'currentvalue' => isset($row['CURRENTVALUE']) ? (float)$row['CURRENTVALUE'] : null,
                'lastchange' => isset($row['LASTCHANGE']) ? (float)$row['LASTCHANGE'] : null,
                'lastchangeprc' => isset($row['LASTCHANGEPRC']) ? (float)$row['LASTCHANGEPRC'] : null,
                'active' => $fresh && $till === $asOf,
            ];
        }
        usort($out, static fn(array $a, array $b): int => [$b['active'], $a['secid']] <=> [$a['active'], $b['secid']]);
        return ['as_of' => $asOf, 'indices' => $out];
    }

    /**
     * Торговый календарь на диапазон дат. Правило: дата в dailytable (исключения:
     * праздники и особые дни) берётся оттуда; иначе — по week_day из timetable.
     */
    public static function resolveSchedule(array $daily, array $timetable, string $from, string $till): array
    {
        $byDate = [];
        foreach ($daily as $row) {
            $byDate[(string)($row['date'] ?? '')] = $row;
        }
        $byWeekDay = [];
        foreach ($timetable as $row) {
            $byWeekDay[(int)($row['week_day'] ?? 0)] = $row;
        }
        $out = [];
        $ts = strtotime($from);
        $end = strtotime($till);
        while ($ts !== false && $end !== false && $ts <= $end) {
            $date = date('Y-m-d', $ts);
            $weekday = (int)date('N', $ts);
            $row = $byDate[$date] ?? $byWeekDay[$weekday] ?? null;
            $out[] = [
                'date' => $date,
                'is_work_day' => (int)($row['is_work_day'] ?? 0),
                'start_time' => $row['start_time'] ?? null,
                'stop_time' => $row['stop_time'] ?? null,
                'source' => isset($byDate[$date]) ? 'dailytable' : (isset($byWeekDay[$weekday]) ? 'timetable' : null),
            ];
            $ts = strtotime($date . ' +1 day');
        }
        return $out;
    }

    /** Строка marketdata/securities → числа; пустые значения ISS отдаёт null. */
    public static function num(mixed $v): ?float
    {
        return is_numeric($v) ? (float)$v : null;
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

    /** Конверт успешного ответа: источник, URL запроса, время выборки. */
    public static function envelope(string $url, string $operation): array
    {
        return [
            'ok' => true,
            'source' => 'moex-iss',
            'operation' => $operation,
            'url' => $url,
            'fetched_at' => self::nowUtc(),
        ];
    }

    /** Пустой главный блок → отказ: ISS на неизвестный SECID отвечает 200 и пустоту. */
    public static function requireBlock(array $blocks, string $name, string $ticker): array
    {
        $rows = $blocks[$name] ?? [];
        if (!is_array($rows) || $rows === []) {
            self::fail("ISS: блок «{$name}» пуст — инструмент «{$ticker}» не найден или не торгуется на этой площадке", ['ticker' => $ticker, 'hint' => 'резолв тикера: php <skill-dir>/scripts/search.php --query …']);
        }
        return $rows;
    }
}
