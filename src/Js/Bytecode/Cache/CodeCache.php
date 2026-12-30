<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Cache;

use Phpromium\Js\Bytecode\Background\BackgroundCompiler;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Syntax\ScriptSource;

final class CodeCache
{
    private const FATAL_ERRORS = E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR;

    private static ?self $shared = null;

    /** @var array<int,array{string,CodeObject,?ScriptPatch}> */
    private array $used = [];

    public function __construct(private readonly ?CodeStore $store) {}

    public static function shared(): self
    {
        if (self::$shared === null) {
            $directory = CodeStore::userDirectory();
            self::$shared = new self($directory === null ? null : new CodeStore($directory));
            register_shutdown_function(self::$shared->finish(...));
        }

        return self::$shared;
    }

    public function find(string $source): ?CodeObject
    {
        $code = $this->isCacheable($source) ? $this->store->read($source) : null;
        if ($code !== null) {
            $this->used[] = [$source, $code, null];
        }

        return $code ?? ($this->isCacheable($source) ? $this->findSimilar($source) ?? $this->findPrecompiled($source) : null);
    }

    public function isKnown(string $source): bool
    {
        $known = $this->store->has($source) ? null : $this->store->similarSource($source);

        return $this->store->has($source) || ($known !== null && ScriptDifference::between($known, $source) !== null);
    }

    private function findPrecompiled(string $source): ?CodeObject
    {
        $code = BackgroundCompiler::shared()?->take($source);
        if ($code !== null) {
            $code->storage->isTemporary = true;
            $this->used[] = [$source, $code, null];
        }

        return $code;
    }

    private function findSimilar(string $source): ?CodeObject
    {
        $known = $this->store->similarSource($source);
        $difference = $known === null ? null : ScriptDifference::between($known, $source);
        $code = $difference === null ? null : $this->store->read($known);
        $patch = $code === null ? null : ScriptPatch::apply($code, $difference);
        if ($patch === null) {
            return null;
        }
        $this->used[] = [$known, $code, $patch];

        return $code;
    }

    public function remember(string $source, CodeObject $code): void
    {
        if ($this->isCacheable($source)) {
            $code->storage = new BytecodeStorage();
            $this->used[] = [$source, $code, null];
        }
    }

    private function isCacheable(string $source): bool
    {
        return $this->store !== null && strlen($source) >= ScriptSource::LAZY_LENGTH;
    }

    public function releaseUnusedInstructions(): void
    {
        foreach ($this->used as [, $code]) {
            $code->storage->releaseUnusedInstructions();
        }
    }

    public function flush(): void
    {
        $hasWritten = false;
        foreach ($this->used as [$source, $code, $patch]) {
            if ($code->storage->isWorthSaving()) {
                $hasWritten = true;
                $write = fn() => $this->store->write($source, $code);
                $patch === null ? $write() : $patch->withoutChanges($write);
            }
        }
        $this->used = [];
        $hasWritten && $this->store->discardOldest();
    }

    private function finish(): void
    {
        if (((error_get_last()['type'] ?? 0) & self::FATAL_ERRORS) === 0) {
            $this->flush();
        }
    }
}
