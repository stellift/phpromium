<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Background;

use Phpromium\Js\Bytecode\Cache\BytecodeStorage;
use Phpromium\Js\Bytecode\Cache\StoredBytecode;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Syntax\FunctionLiteral;
use Phpromium\Js\Syntax\ModuleSyntax;
use Phpromium\Js\Syntax\ScriptSource;
use Phpromium\Js\Syntax\StaticScope;
use Phpromium\Js\Syntax\Variable;

final class PrecompiledFunctions
{
    private const CLASSES = [BytecodeStorage::class, CodeObject::class, FunctionLiteral::class, ModuleSyntax::class, ScriptSource::class, StaticScope::class, StoredBytecode::class, Variable::class];
    public const FAILED = '';
    private const HEADER_LENGTH = 8;
    private const LENGTH_BITS = 32;
    private const POLL_INTERVAL = 0.002;
    private const SEGMENT_TIMEOUT = 10.0;

    /** @var array<int,int> number of the file by the offset of the parameters */
    private array $files = [];
    /** @var array<int,int> place in the file and length by the offset of the parameters */
    private array $places = [];
    /** @var array<int,int> how much of each unfinished file has been read */
    private array $unfinished;
    private float $nextPoll = 0;

    /** @param list<resource> $streams */
    public function __construct(private readonly array $streams)
    {
        $this->unfinished = array_fill(0, count($streams), 0);
    }

    /** @param array<int,string> $functions */
    public static function batch(array $functions): string
    {
        $lengths = serialize(array_map(strlen(...), $functions));
        $body = implode('', $functions);

        return pack('VV', strlen($lengths), strlen($body)) . $lengths . $body;
    }

    /** @return ?array{CodeObject,string} the function whose parameters start there and the bytecode of it and its inner functions */
    public function take(int $start): ?array
    {
        if (!isset($this->places[$start]) && $this->unfinished !== [] && microtime(true) >= $this->nextPoll) {
            $this->poll();
        }
        if (!isset($this->places[$start])) {
            return null;
        }
        $place = $this->places[$start];
        $content = stream_get_contents($this->streams[$this->files[$start]], $place & ((1 << self::LENGTH_BITS) - 1), $place >> self::LENGTH_BITS);
        unset($this->places[$start], $this->files[$start]);

        return $content === self::FAILED ? null : unserialize($content, ['allowed_classes' => self::CLASSES, 'max_depth' => 0]);
    }

    /** @return ?array{CodeObject,string} waits for the segment, since nothing after it can run before */
    public function takeSegment(int $start, StaticScope $scope): ?array
    {
        $deadline = microtime(true) + self::SEGMENT_TIMEOUT;
        while (!isset($this->places[$start]) && $this->unfinished !== [] && microtime(true) < $deadline) {
            $this->poll();
            isset($this->places[$start]) || BackgroundCompiler::pause(self::POLL_INTERVAL);
        }

        return StaticScope::moveWithin($scope, fn() => $this->take($start));
    }

    private function poll(): void
    {
        foreach ($this->unfinished as $file => $offset) {
            $size = fstat($this->streams[$file])['size'];
            while ($offset + self::HEADER_LENGTH <= $size) {
                ['index' => $indexLength, 'body' => $bodyLength] = unpack('Vindex/Vbody', stream_get_contents($this->streams[$file], self::HEADER_LENGTH, $offset));
                $body = $offset + self::HEADER_LENGTH + $indexLength;
                if ($indexLength === 0) {
                    unset($this->unfinished[$file]);
                    continue 2;
                }
                if ($body + $bodyLength > $size) {
                    break;
                }
                $offset = $body;
                foreach (unserialize(stream_get_contents($this->streams[$file], $indexLength, $body - $indexLength), ['allowed_classes' => false]) as $start => $length) {
                    $this->files[$start] = $file;
                    $this->places[$start] = $offset << self::LENGTH_BITS | $length;
                    $offset += $length;
                }
            }
            $this->unfinished[$file] = $offset;
        }
        $this->nextPoll = microtime(true) + self::POLL_INTERVAL;
    }
}
