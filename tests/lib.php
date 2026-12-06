<?php
/**
 * Общие помощники тестов moex-iss-core. Подключается из tests/*.php.
 * Скрипты запускаются на фикстурах — сырых ответах ISS, без сети.
 */
declare(strict_types=1);

$GLOBALS['TEST_FAIL'] = 0;
$GLOBALS['TEST_N'] = 0;

function check(bool $cond, string $label): void
{
    $GLOBALS['TEST_N']++;
    if (!$cond) {
        $GLOBALS['TEST_FAIL']++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

function testFinish(string $label): never
{
    $fail = $GLOBALS['TEST_FAIL'];
    $n = $GLOBALS['TEST_N'];
    if ($fail > 0) {
        fwrite(STDERR, "{$label}: {$fail} из {$n} тестов упали\n");
        exit(1);
    }
    echo "{$label}: OK, {$n} тестов\n";
    exit(0);
}

/** Каталог навыка. */
function skillDir(): string
{
    return dirname(__DIR__);
}

/**
 * Запуск скрипта навыка на фикстурах (MOEX_ISS_CORE_FIXTURES), без сети.
 * stderr отбрасывается: причина отказа приходит и в JSON.
 *
 * @return array{rc: int, out: string, json: ?array}
 */
function runScript(string $script, string $args = ''): array
{
    $cmd = 'MOEX_ISS_CORE_FIXTURES=' . escapeshellarg(__DIR__ . '/fixtures')
        . ' php ' . escapeshellarg(skillDir() . '/scripts/' . $script) . ($args !== '' ? ' ' . $args : '') . ' 2>/dev/null';
    $o = [];
    exec($cmd, $o, $rc);
    $out = implode("\n", $o);

    return ['rc' => $rc, 'out' => $out, 'json' => json_decode($out, true)];
}

/** Запуск скрипта без фикстур: только отказы до сетевого запроса. @return array{rc: int, out: string} */
function runScriptDry(string $script, string $args = ''): array
{
    $cmd = 'php ' . escapeshellarg(skillDir() . '/scripts/' . $script) . ($args !== '' ? ' ' . $args : '') . ' 2>/dev/null';
    $o = [];
    exec($cmd, $o, $rc);

    return ['rc' => $rc, 'out' => implode("\n", $o)];
}
