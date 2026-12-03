<?php
/**
 * Помощник офлайн-тестов moex-iss-core: фикстуры — сырые ответы ISS.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

/** Сырой ответ ISS из fixtures → карта блоков; пустой массив при проблеме. */
function fixture(string $name): array
{
    $path = dirname(__DIR__) . "/tests/fixtures/{$name}.json";
    $body = is_file($path) ? (string)file_get_contents($path) : '';
    check($body !== '', "fixture {$name} прочитана");
    if ($body === '') {
        return [];
    }
    try {
        return MoexIssClient::decode($body);
    } catch (RuntimeException $e) {
        check(false, "fixture {$name}: {$e->getMessage()}");
        return [];
    }
}
