<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Phpromium\Html\Text;
use Phpromium\Js\Bytecode\Background\BackgroundCompiler;
use Phpromium\Js\Engine;
use Phpromium\Net\Transfer;
use WeakMap;

final class ScriptCompilation
{
    /** @var ?WeakMap<Transfer,?string> */
    private static ?WeakMap $tasks = null;

    public static function start(Transfer $transfer, bool $isModule): void
    {
        $compiler = BackgroundCompiler::shared();
        self::$tasks ??= new WeakMap();
        if ($compiler === null || isset(self::$tasks[$transfer]) || !$transfer->hasSucceeded() || strlen($transfer->response->body) < BackgroundCompiler::MIN_LENGTH) {
            return;
        }
        $source = Text::toUtf8($transfer->response->body);
        self::$tasks[$transfer] = $compiler->compile($isModule ? Engine::moduleSource($source) : $source, $isModule);
    }

    public static function isRunning(Transfer $transfer): bool
    {
        $task = self::$tasks[$transfer] ?? null;

        return $task !== null && BackgroundCompiler::shared()->isRunning($task);
    }
}
