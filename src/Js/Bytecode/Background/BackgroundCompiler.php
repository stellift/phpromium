<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Background;

use Closure;
use Phpromium\Js\Bytecode\Cache\CodeStore;
use Phpromium\Js\Bytecode\Cache\TemporaryFiles;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Syntax\Parser;

final class BackgroundCompiler
{
    public const MIN_LENGTH = 65_536;
    private const TIMEOUT = 15.0;
    private const WAIT_INTERVAL = 0.01;

    private static ?self $shared = null;

    /** @var ?Closure(): void runs while a script waits for its code */
    public static ?Closure $onWait = null;

    private string $namePrefix = '';
    private int $taskCount = 0;
    /** @var array<string,string> name of the task by the key of the source */
    private array $tasks = [];
    /** @var array<string,float> time to stop waiting by the name of the task */
    private array $deadlines = [];
    /** @var array<string,int> number of function files by the name of the task */
    private array $finished = [];

    /** @param resource $connection */
    private function __construct(private $connection, public readonly string $directory) {}

    public static function start(): void
    {
        $directory = function_exists('pcntl_fork') && self::$shared === null && CodeStore::userDirectory() !== null ? TemporaryFiles::createDirectory() : null;
        $pair = $directory !== null ? stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0) : false;
        $process = $pair === false ? -1 : @pcntl_fork();
        if ($process === 0) {
            fclose($pair[0]);
            self::serve($pair[1], $directory);
            exit(0);
        }
        if ($process > 0) {
            fclose($pair[1]);
            self::$shared = new self($pair[0], $directory);
        }
    }

    public static function shared(): ?self
    {
        return self::$shared;
    }

    /** @param resource $connection */
    private static function serve($connection, string $directory): void
    {
        gc_disable();
        pcntl_signal(SIGCHLD, SIG_IGN);
        pcntl_signal(SIGINT, SIG_IGN);
        pcntl_signal(SIGTERM, SIG_IGN);
        (new CodeObject(Parser::parseScript('(function (a) { return class { b = `${a}`; }; })', true)))->ensureBytecode();
        while (($request = fgets($connection)) !== false) {
            [$name, $kind] = explode(' ', trim($request));
            if (pcntl_fork() === 0) {
                [$fileCount, $process] = [0, getmypid()];
                register_shutdown_function(static function () use ($connection, $name, $process, &$fileCount): void {
                    getmypid() === $process && @fwrite($connection, "$name $fileCount\n");
                });
                $fileCount = (new CompilationTask("$directory/$name", $kind === 'module'))->run();
                exit(0);
            }
        }
        array_map(unlink(...), glob("$directory/*"));
        @rmdir($directory);
    }

    public function nameTasks(string $prefix): void
    {
        $this->namePrefix = $prefix;
    }

    public function expect(string $source, string $name): void
    {
        $this->tasks[self::keyOf($source)] ??= $name;
        $this->deadlines[$name] = microtime(true) + self::TIMEOUT;
    }

    /** @return ?string name of the task */
    public function compile(string $source, bool $isModule): ?string
    {
        $key = self::keyOf($source);
        if (strlen($source) < self::MIN_LENGTH || isset($this->tasks[$key])) {
            return $this->tasks[$key] ?? null;
        }
        $name = $this->namePrefix . $this->taskCount++;
        if (@file_put_contents("$this->directory/$name" . CompilationTask::SOURCE, $source) === strlen($source)) {
            $this->tasks[$key] = $name;
            $this->deadlines[$name] = microtime(true) + self::TIMEOUT;
            @fwrite($this->connection, $name . ($isModule ? " module\n" : " script\n"));
        }

        return $this->tasks[$key] ?? null;
    }

    public function isRunning(string $name): bool
    {
        while (!isset($this->finished[$name]) && $this->receive(0)) {
        }

        return !isset($this->finished[$name]) && !$this->isLate($name);
    }

    public function take(string $source): ?CodeObject
    {
        $key = self::keyOf($source);
        $name = $this->tasks[$key] ?? null;
        unset($this->tasks[$key]);
        if ($name === null || !$this->waitFor($name)) {
            return null;
        }
        $path = "$this->directory/$name";
        $code = CodeStore::readFile($path . CompilationTask::OUTLINE, $source);
        @unlink($path . CompilationTask::OUTLINE);
        $streams = [];
        for ($index = 0; $index < $this->finished[$name]; $index++) {
            $streams[] = fopen($path . CompilationTask::FUNCTIONS . $index, 'rb');
            unlink($path . CompilationTask::FUNCTIONS . $index);
        }
        if ($code !== null) {
            $code->literal->source->precompiled = new PrecompiledFunctions($streams);
        }

        return $code;
    }

    private function waitFor(string $name): bool
    {
        while (!isset($this->finished[$name])) {
            if ($this->receive(self::WAIT_INTERVAL)) {
                continue;
            }
            if ($this->isLate($name)) {
                return false;
            }
            self::pause(0);
        }

        return $this->finished[$name] > 0;
    }

    public static function pause(float $time): void
    {
        usleep((int) ($time * 1e6));
        if (self::$onWait !== null) {
            (self::$onWait)();
        }
    }

    private function isLate(string $name): bool
    {
        return feof($this->connection) || microtime(true) > $this->deadlines[$name];
    }

    private function receive(float $wait): bool
    {
        [$read, $write, $except] = [[$this->connection], null, null];
        $answer = @stream_select($read, $write, $except, 0, (int) ($wait * 1e6)) > 0 ? fgets($this->connection) : false;
        if ($answer === false) {
            return false;
        }
        [$name, $fileCount] = explode(' ', trim($answer));
        $this->finished[$name] = (int) $fileCount;

        return true;
    }

    private static function keyOf(string $source): string
    {
        return hash('xxh128', $source);
    }
}
