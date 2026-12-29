<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;
use Phpromium\Js\Frame;

final class StackTrace
{
    private const MAX_FRAMES = 10;
    private const MAX_NATIVE_FRAMES = 120;

    public static function capture(): string
    {
        $names = [];
        foreach (self::functions() as $function) {
            $names[] = "\n    at " . ($function->displayName() === '' ? '<anonymous>' : "{$function->displayName()} (<anonymous>)");
            if (count($names) === self::MAX_FRAMES) {
                break;
            }
        }

        return implode('', $names);
    }

    /** @return iterable<ScriptFunction> innermost first */
    private static function functions(): iterable
    {
        foreach (debug_backtrace(0, self::MAX_NATIVE_FRAMES) as $native) {
            $callee = $native['args'][0] ?? null;
            if ($callee instanceof Frame && $native['function'] === 'run') {
                foreach (array_reverse($callee->callers) as [, , $instructions, $registers, , $pc]) {
                    yield $registers[$instructions[$pc][2]];
                }
            } elseif ($callee instanceof ScriptFunction && $native['function'] === 'execute' && ($native['class'] ?? '') === Engine::class) {
                yield $callee;
            }
        }
    }
}
