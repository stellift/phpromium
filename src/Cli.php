<?php

declare(strict_types=1);

namespace Phpromium;

use Phpromium\Browser\Browser;
use Phpromium\Browser\PageLoader;
use Phpromium\Js\Shell;
use Phpromium\Net\Url;
use Phpromium\Platform\TimingDisplay;
use Phpromium\Platform\X11Window;
use RuntimeException;

final class Cli
{
    private const USAGE = <<<'TEXT'
        usage: phpromium [--size WxH] [--no-js] [--screenshot output.png | --timing] [url|file]
               phpromium --js file.js [--no-opt] [--no-native] [--trace-opt] [--trace-deopt] [--print-bytecode]

        TEXT;
    private const MIN_WIDTH = 200;
    private const MIN_HEIGHT = 120;

    private int $width = 1100;
    private int $height = 760;
    private ?string $screenshot = null;
    private ?string $script = null;
    private ?string $location = null;
    private bool $isScripting = true;
    private bool $isTiming = false;
    /** @var list<string> */
    private array $engineOptions = [];

    /** @param list<string> $arguments */
    public static function main(array $arguments): int
    {
        error_reporting(E_ALL);
        ini_set('display_errors', 'stderr');
        self::useSystemTimezone();
        if (array_intersect($arguments, ['-h', '--help'])) {
            echo self::USAGE;
            return 0;
        }
        try {
            return (new self())->parse($arguments)->run();
        } catch (RuntimeException $error) {
            fwrite(STDERR, "phpromium: {$error->getMessage()}\n");
            return 1;
        }
    }

    private static function useSystemTimezone(): void
    {
        $zone = preg_replace('~^.*zoneinfo/~', '', (string) @readlink('/etc/localtime'));
        if (in_array($zone, timezone_identifiers_list(), true)) {
            date_default_timezone_set($zone);
        }
    }

    /** @param list<string> $arguments */
    private function parse(array $arguments): self
    {
        while ($arguments !== []) {
            $argument = array_shift($arguments);
            match ($argument) {
                '--screenshot' => $this->screenshot = array_shift($arguments),
                '--size' => sscanf((string) array_shift($arguments), '%dx%d', $this->width, $this->height),
                '--timing' => $this->isTiming = true,
                '--no-js' => $this->isScripting = false,
                '--js' => $this->script = array_shift($arguments),
                '--no-opt', '--no-native', '--trace-opt', '--trace-deopt', '--print-bytecode' => $this->engineOptions[] = $argument,
                default => $this->location = $argument,
            };
        }

        return $this;
    }

    private function run(): int
    {
        if ($this->script !== null) {
            return is_file($this->script) ? Shell::run($this->script, $this->engineOptions) : throw new RuntimeException("File not found: {$this->script}");
        }
        $width = max(self::MIN_WIDTH, (int) $this->width);
        $height = max(self::MIN_HEIGHT, (int) $this->height);
        $browser = new Browser($width, $height, $this->isScripting);
        if ($this->screenshot !== null) {
            $browser->screenshot($this->url(), $this->screenshot);
        } else {
            $browser->run($this->url(), $this->isTiming ? new TimingDisplay($width, $height) : new X11Window($width, $height));
        }

        return 0;
    }

    private function url(): string
    {
        return match (true) {
            $this->location === null => PageLoader::HOME_URL,
            !str_contains($this->location, '://') && is_file($this->location) => 'file://' . realpath($this->location),
            default => Url::fromUserInput($this->location),
        };
    }
}
