<?php
/**
 * Помощник офлайн-тестов moex-iss-core: фикстуры — сырые ответы ISS.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

/** Сырой ответ ISS из fixtures → карта блоков (второй элемент ответа); пустой массив при проблеме. */
function fixture(string $name): array
{
    $path = __DIR__ . "/fixtures/{$name}.json";
    $body = is_file($path) ? (string)file_get_contents($path) : '';
    check($body !== '', "fixture {$name} прочитана");
    $json = json_decode($body, true);
    if (!is_array($json) || !is_array($json[1] ?? null)) {
        check(false, "fixture {$name}: ответ не [{meta}, {блоки}]");
        return [];
    }

    return $json[1];
}
