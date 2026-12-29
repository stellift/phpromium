<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;

final class StackTrace
{
    private const MAX_FRAMES = 10;
    private const MAX_NATIVE_FRAMES = 120;

    public static function capture(): string
    {
        $names = [];
        foreach (debug_backtrace(0, self::MAX_NATIVE_FRAMES) as $frame) {
            $callee = $frame['function'] === 'execute' && ($frame['class'] ?? '') === Engine::class ? $frame['args'][0] : null;
            if ($callee instanceof ScriptFunction && count($names) < self::MAX_FRAMES) {
                $names[] = "\n    at " . ($callee->displayName() === '' ? '<anonymous>' : "{$callee->displayName()} (<anonymous>)");
            }
        }

        return implode('', $names);
    }
}
