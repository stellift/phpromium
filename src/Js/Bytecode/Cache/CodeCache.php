<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Cache;

use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Syntax\ScriptSource;

final class CodeCache
{
    private const WORTHWHILE_FUNCTIONS = 20;
    private const WORTHWHILE_GROWTH = 0.02;
    private const FATAL_ERRORS = E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR;

    private static ?self $shared = null;

    /** @var array<int,array{string,CodeObject}> */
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
            $this->used[] = [$source, $code];
        }

        return $code;
    }

    public function remember(string $source, CodeObject $code): void
    {
        if ($this->isCacheable($source)) {
            $code->storage = new BytecodeStorage();
            $this->used[] = [$source, $code];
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
        foreach ($this->used as [$source, $code]) {
            if ($code->storage->addedCount >= self::WORTHWHILE_FUNCTIONS && $code->storage->growth() >= self::WORTHWHILE_GROWTH) {
                $this->store->write($source, $code);
            }
        }
        $this->used = [];
    }

    private function finish(): void
    {
        if (((error_get_last()['type'] ?? 0) & self::FATAL_ERRORS) === 0) {
            $this->flush();
        }
    }
}
