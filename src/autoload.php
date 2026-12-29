<?php

declare(strict_types=1);

$isPhpJitActive = function_exists('opcache_get_status') && (opcache_get_status(false)['jit']['on'] ?? false);

spl_autoload_register(static function (string $class) use ($isPhpJitActive): void {
    $prefix = 'Phpromium\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/' . strtr(substr($class, strlen($prefix)), '\\', '/') . '.php';
    if (!is_file($file)) {
        return;
    }
    $benefitsFromPhpJit = preg_match('~^Phpromium\\\\Js\\\\(?:Runtime\\\\|Engine$)~', $class) === 1;
    $jit = $benefitsFromPhpJit || !$isPhpJitActive ? false : ini_set('opcache.jit', 'off');
    require $file;
    if ($jit !== false) {
        ini_set('opcache.jit', $jit);
    }
});
