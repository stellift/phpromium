<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Phpromium\Html\Text;
use Phpromium\Js\Bytecode\Background\BackgroundCompiler;
use Phpromium\Js\Engine;
use Phpromium\Net\Request;
use Phpromium\Net\Response;
use Phpromium\Net\Transfer;
use WeakMap;

final class ScriptCompilation
{
    public const SCRIPT = 'script';
    public const MODULE = 'module';

    /** @var ?WeakMap<Transfer,?string> */
    private static ?WeakMap $tasks = null;

    public static function start(Transfer $transfer, string $kind): void
    {
        $compiler = BackgroundCompiler::shared();
        self::$tasks ??= new WeakMap();
        if ($compiler === null || isset(self::$tasks[$transfer]) || !$transfer->hasSucceeded() || strlen($transfer->response->body) < BackgroundCompiler::MIN_LENGTH) {
            return;
        }
        $source = self::sourceOf($transfer->response, $kind);
        if ($transfer->preparation !== null && $transfer->request->scriptKind === $kind) {
            $compiler->expect($source, $transfer->preparation);
        }
        self::$tasks[$transfer] = $compiler->compile($source, $kind === self::MODULE);
    }

    /** @return ?string name of the task that compiles the script */
    public static function prepare(Request $request, Response $response): ?string
    {
        return $request->scriptKind === null ? null : BackgroundCompiler::shared()?->compile(self::sourceOf($response, $request->scriptKind), $request->scriptKind === self::MODULE);
    }

    private static function sourceOf(Response $response, string $kind): string
    {
        $source = Text::toUtf8($response->body);

        return $kind === self::MODULE ? Engine::moduleSource($source) : $source;
    }

    public static function isRunning(Transfer $transfer): bool
    {
        $task = self::$tasks[$transfer] ?? null;

        return $task !== null && BackgroundCompiler::shared()->isRunning($task);
    }
}
