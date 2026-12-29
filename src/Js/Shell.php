<?php

declare(strict_types=1);

namespace Phpromium\Js;

use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Jit\TierManager;
use Phpromium\Js\Runtime\Inspector;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Js\Runtime\ScriptAborted;
use Phpromium\Js\Syntax\Parser;

final class Shell
{
    private const TIME_LIMIT = 120.0;

    /** @param list<string> $options */
    public static function run(string $file, array $options): int
    {
        $source = file_get_contents($file);
        if (in_array('--print-bytecode', $options, true)) {
            self::printBytecode(new CodeObject(Parser::parseScript($source)));
            return 0;
        }
        $engine = new Engine(static function (string $level, string $message): void {
            fwrite($level === 'error' || $level === 'warn' ? STDERR : STDOUT, "$message\n");
        }, self::TIME_LIMIT);
        $engine->tiers->isEnabled = !in_array('--no-opt', $options, true);
        TierManager::$isNativeEnabled = !in_array('--no-native', $options, true);
        $engine->tiers->traceOptimizations = in_array('--trace-opt', $options, true);
        $engine->tiers->traceDeoptimizations = in_array('--trace-deopt', $options, true);
        $engine->parsesLazily = in_array('--lazy', $options, true) ? true : null;
        try {
            $engine->evaluate($source);
        } catch (JsThrow $thrown) {
            fwrite(STDERR, 'Uncaught ' . Inspector::format($thrown->value) . "\n");
            return 1;
        } catch (ScriptAborted $aborted) {
            fwrite(STDERR, "{$aborted->getMessage()}\n");
            return 1;
        }

        return 0;
    }

    private static function printBytecode(CodeObject $code): void
    {
        echo $code->disassemble(), "\n";
        array_map(self::printBytecode(...), $code->children);
    }
}
