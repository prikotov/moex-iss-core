# Карта ISS: эндпоинты, лимиты, ловушки

Проверено живьём 2026-12-03. База `https://iss.moex.com/iss`, все запросы с
`iss.meta=off&iss.json=extended` — ответ `[{charsetinfo}, {блок: [объекты]}]`.
Без суффикса `.json` ISS отдаёт XML.

## Эндпоинты

| Операция | Путь | Параметры | Блоки |
|----------|------|-----------|-------|
| search | `/securities` | `q`, `iss.only=securities` | `securities` |
| specification | `/securities/{sec}` | `iss.only=description,boards` | `description` (name/value), `boards` |
| trade-data | `/engines/{eng}/markets/{mkt}/boards/{brd}/securities/{sec}` | `iss.only=securities,marketdata`, `*.columns` | `securities`, `marketdata` |
| candles | `…/securities/{sec}/candles` | `interval`, `from`, `till`, `iss.only=candles` | `candles` |
| aggregates | `/securities/{sec}/aggregates` | `iss.only=aggregates`, `date` (не для сегодня) | `aggregates` |
| indices | `/securities/{sec}/indices` | `iss.only=indices` | `indices` |
| schedule | `/engines/{eng}` | `iss.only=dailytable,timetable` | `timetable`, `dailytable`, `engine` |

## Лимиты и поведение

| Факт | Проверено | Следствие |
|------|-----------|-----------|
| Поиск отдаёт до 100 строк, кап `limit` ведёт себя непредсказуемо | 2026-12-03 | Ранжировать на клиенте; `limit` ISS не слать |
| Поиск не сортирует по релевантности: `q=GAZP` → FIXGAZP, GPBRA, GAZP | 2026-12-03 | `rankSearch`: точный SECID первым |
| Параметр `group=stock_shares` игнорируется | 2026-12-03 | Фильтр по `type` на клиенте |
| Свечи без `from` — самые старые 500 (с 2011 года) | 2026-12-03 | `--from` обязателен |
| Свечи: не более 500 за запрос; `from=2026-01-01` → 310 строк | 2026-12-03 | Постраничный добор |
| `aggregates` с `date=сегодня` → пусто; без `date` → текущий день | 2026-12-03 | Не слать `date` для сегодня |
| `aggregates` за прошлый день — только рынки со сделками (3 из 6) | 2026-12-03 | Читать `shares`, не сумму |
| `indices`: активные записи имеют `TILL` = вчера; исключённые — дату в прошлом | 2026-12-03 | `active = (TILL == as_of)` |
| LSRG: `IMOEX till=2021-12-16` — не в индексе, поле не пустое | 2026-12-03 | Не считать «TILL не пуст → в индексе» |
| `engines/stock.json?iss.only=sessions` блока `sessions` не отдаёт | 2026-12-03 | Использовать `dailytable` + `timetable` |
| `schedule`: `from`/`till` ISS игнорирует — отдаёт весь `dailytable` (84 строки с 2018) | 2026-12-03 | Диапазон резать на клиенте |
| `timetable` режима `stock`: все 7 дней рабочие 06:20–23:59:59 | 2026-12-03 | Выходные = дополнительная сессия; `dailytable` — выходные без сессий |
| Неизвестный SECID → HTTP 200 и пустые блоки, не 404 | 2026-12-03 | `requireBlock` → отказ «не найден» |
| SECID регистронезависим в пути: `securities/lsrg` работает | 2026-12-03 | Регистр сохраняем, не приводим |
| `marketdata`: `SYSTIME` — время сервера (МСК), `TIME` — время последней сделки | 2026-12-03 | Разница — давность сделки, не задержка |

## Поля marketdata (trade-data)

`OPEN, LOW, HIGH, LAST, VALTODAY, VOLTODAY, NUMTRADES, TIME, SYSTIME` в блоке
`marketdata`; `PREVPRICE` (предыдущее закрытие), `SHORTNAME`, `DECIMALS` — в
блоке `securities`. Пустые значения — `null`.

## Поля индексов

`SECID, SHORTNAME, FROM, TILL, CURRENTVALUE, LASTCHANGE, LASTCHANGEPRC`.

## Календарь

- `timetable`: `week_day` 1…7 (Пн…Вс), `is_work_day`, `start_time`, `stop_time`.
- `dailytable`: `date`, `is_work_day`, `start_time`, `stop_time` — исключения
  (праздники, особые дни, выходные без сессий).
- Правило резолва: дата в `dailytable` → оттуда; иначе по `week_day` из `timetable`.
