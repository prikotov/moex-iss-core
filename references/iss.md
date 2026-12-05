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
| Дневная свеча (`interval=24`) — календарный день: `begin 00:00:00`, `end 23:59:59`; в строке обычного дня `close` — последняя сделка вечерней сессии (SGZH 04.12.2026: ISS 0,667 при закрытии основной сессии 0,666 по стакану T-Invest) | 2026-12-05 | «Закрытие основной сессии» из дневных свечей ISS не получить — брать из другого источника или учитывать сдвиг |
| Вечерние сессии выходных и праздников — отдельные строки дневных свечей с датой выходного/праздничного дня (SGZH 28.04.2021–04.12.2026: 144 строки из 1546; оборот 6–73 млн ₽ против ~100–300 млн ₽ в будни; суббота 28.12.2024 — 1284 млн ₽, outlier) | 2026-12-05 | Перед метриками и скользящими средними исключать неторговые дни: выходные — по дню недели, будни-праздники — по обороту < 15% медианы (23.02, 01.05, 12.06, 04.11.2026: 6–29 млн ₽); «200 строк» ≠ SMA200 |
| `schedule` навыка ставит `is_work_day=1` на субботу и воскресенье с сессиями (SGZH, 2025-12-01…2026-12-05: 356 рабочих дней из 370) | 2026-12-05 | Календарь ISS не отличает основную сессию от выходной; для «торгового дня» фильтровать день недели |
| История с листинга: `--from 2021-04-28` → 1547 строк, `truncated=false` при `--max-pages 12` | 2026-12-05 | Дневные свечи за 5+ лет забираются одним вызовом с достаточным `--max-pages` |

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
