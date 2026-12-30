<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Background;

use Phpromium\Js\Bytecode\Cache\BytecodeStorage;
use Phpromium\Js\Bytecode\Cache\CodeCache;
use Phpromium\Js\Bytecode\Cache\CodeStore;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Syntax\Parser;
use Phpromium\Js\Syntax\ScriptSource;
use Phpromium\Js\Syntax\StaticScope;
use Throwable;

final class CompilationTask
{
    public const SOURCE = '.source';
    public const OUTLINE = '.outline';
    public const FUNCTIONS = '.functions';
    private const MAX_PROCESSES = 8;
    private const LENGTH_PER_PROCESS = 150_000;
    private const WRAPPER_LENGTH = 30_000;
    private const BATCH_LENGTH = 400_000;
    private const BATCH_TIME = 0.01;

    /** @var list<CodeObject> */
    private array $functions = [];
    /** @var list<CodeObject> */
    private array $segments = [];

    public function __construct(private readonly string $path, private readonly bool $isModule) {}

    /** @return int number of files that receive compiled functions, or 0 if the script has to be compiled elsewhere */
    public function run(): int
    {
        $source = (string) @file_get_contents($this->path . self::SOURCE);
        @unlink($this->path . self::SOURCE);
        $processCount = min(self::MAX_PROCESSES, max(1, intdiv(strlen($source), self::LENGTH_PER_PROCESS)));
        try {
            $functions = CodeCache::shared()->isKnown($source) ? null : ParallelPreparser::scan($source, $processCount);
            $code = $functions === null ? null : $this->compileOutline(new ScriptSource($source, functions: $functions));
        } catch (Throwable) {
            $code = null;
        }
        if ($code === null) {
            return 0;
        }
        if (!CodeStore::writeFile($this->path . self::OUTLINE, $code)) {
            return 0;
        }
        $shares = self::share($this->segments, $processCount);
        for ($index = 0; $index < $processCount; $index++) {
            $file = @fopen($this->path . self::FUNCTIONS . $index, 'xb');
            if ($file === false) {
                return 0;
            }
            if (pcntl_fork() === 0) {
                $this->compileFunctions($file, $shares[$index], $index, $processCount);
                exit(0);
            }
        }

        return $processCount;
    }

    /**
     * @param list<CodeObject> $segments
     * @return list<list<CodeObject>> segments of every process, each of which has about the same length to compile
     */
    private static function share(array $segments, int $processCount): array
    {
        $shares = array_fill(0, $processCount, []);
        $lengths = array_fill(0, $processCount, 0);
        foreach ($segments as $segment) {
            $process = array_search(min($lengths), $lengths, true);
            $shares[$process][] = $segment;
            $lengths[$process] += $segment->literal->length();
        }

        return $shares;
    }

    private function compileOutline(ScriptSource $source): CodeObject
    {
        $code = new CodeObject($this->isModule ? Parser::parseModule($source) : Parser::parseScript($source));
        $code->storage = new BytecodeStorage();
        $wrappers = [$code];
        while ($wrappers !== []) {
            $wrapper = array_pop($wrappers);
            $wrapper->ensureBytecode();
            $wrapper->discardBytecode();
            foreach ($wrapper->children as $function) {
                if ($function->literal->isSegment) {
                    $this->segments[] = $function;
                } elseif ($function->literal->length() >= self::WRAPPER_LENGTH) {
                    $wrappers[] = $function;
                } elseif (!$function->literal->isParsed) {
                    $this->functions[] = $function;
                }
            }
        }

        return $code;
    }

    /**
     * @param resource $file
     * @param list<CodeObject> $segments
     */
    private function compileFunctions($file, array $segments, int $first, int $step): void
    {
        $batch = [];
        $length = 0;
        $functions = [];
        foreach ($segments as $segment) {
            $start = $segment->literal->parametersStart;
            $compiled = self::compileSegment($segment);
            fwrite($file, PrecompiledFunctions::batch([$start => $compiled ?? PrecompiledFunctions::FAILED]));
            if ($compiled !== null) {
                array_push($functions, ...self::unparsedFunctions($segment));
            }
        }
        for ($index = $first; $index < count($this->functions); $index += $step) {
            $functions[] = $this->functions[$index];
        }
        [$this->segments, $this->functions] = [[], []];
        $start = microtime(true);
        for ($index = 0; $index < count($functions); $index++) {
            $function = $functions[$index];
            $isWrapper = $function->literal->length() >= self::WRAPPER_LENGTH;
            $compiled = $isWrapper ? self::compileParsed($function) : self::compileWhole($function);
            if ($isWrapper && $compiled !== null) {
                array_push($functions, ...self::unparsedFunctions($function));
            }
            if ($compiled !== null) {
                $batch[$function->literal->parametersStart] = $compiled;
                $length += strlen($compiled);
            }
            $functions[$index] = null;
            if ($batch !== [] && ($length >= self::BATCH_LENGTH || microtime(true) - $start >= self::BATCH_TIME)) {
                fwrite($file, PrecompiledFunctions::batch($batch));
                [$batch, $length, $start] = [[], 0, microtime(true)];
            }
        }
        fwrite($file, ($batch === [] ? '' : PrecompiledFunctions::batch($batch)) . str_repeat("\0", 8));
    }

    private static function compileSegment(CodeObject $segment): ?string
    {
        return StaticScope::moveWithin($segment->literal->outerScope, static fn() => self::compileParsed($segment));
    }

    /** @return ?string the function without the inner functions that are not parsed yet */
    private static function compileParsed(CodeObject $function): ?string
    {
        $storage = $function->storage = new BytecodeStorage();
        $pending = [$function];
        try {
            while ($pending !== []) {
                $code = array_pop($pending);
                $code->ensureBytecode();
                $code->discardBytecode();
                array_push($pending, ...array_filter($code->children, static fn(CodeObject $child) => $child->literal->isParsed));
            }
        } catch (Throwable) {
            return null;
        }

        return serialize([$function, $storage->bytes()]);
    }

    /** @return list<CodeObject> */
    private static function unparsedFunctions(CodeObject $segment): array
    {
        $functions = [];
        $pending = [$segment];
        while ($pending !== []) {
            foreach (array_pop($pending)->children as $child) {
                if ($child->literal->isParsed) {
                    $pending[] = $child;
                } else {
                    $functions[] = $child;
                }
            }
        }

        return $functions;
    }

    /** @return ?string null if the function has a syntax error, which only a call reports */
    private static function compileWhole(CodeObject $function): ?string
    {
        $storage = $function->storage = new BytecodeStorage();
        $pending = [$function];
        try {
            while ($pending !== []) {
                $code = array_pop($pending);
                $code->ensureBytecode();
                $code->discardBytecode();
                array_push($pending, ...$code->children);
            }
        } catch (Throwable) {
            return null;
        }

        return serialize([$function, $storage->bytes()]);
    }
}
