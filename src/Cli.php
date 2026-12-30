<?php

declare(strict_types=1);

namespace Phpromium;

use Phpromium\Browser\Browser;
use Phpromium\Browser\PageLoader;
use Phpromium\Js\Bytecode\Background\BackgroundCompiler;
use Phpromium\Js\Jit\TierManager;
use Phpromium\Js\Shell as ScriptShell;
use Phpromium\Net\NetworkProcess;
use Phpromium\Net\Request;
use Phpromium\Net\Response;
use Phpromium\Net\Url;
use Phpromium\Platform\TimingDisplay;
use Phpromium\Platform\X11Window;
use Phpromium\Shell\Icons\IconStore;
use Phpromium\Shell\Icons\Mark;
use Phpromium\Shell\Motion\Motion;
use Phpromium\Shell\Session\CrashRecovery;
use Phpromium\Shell\Session\DesktopButtons;
use Phpromium\Shell\Session\DesktopTheme;
use Phpromium\Shell\Session\Preferences;
use Phpromium\Shell\Session\SessionStore;
use Phpromium\Shell\Session\StateDirectory;
use Phpromium\Shell\Session\ThemeChoice;
use Phpromium\Shell\Shell;
use Phpromium\Shell\Start\StartSites;
use Phpromium\Web\Scripts\ScriptCompilation;
use RuntimeException;

final class Cli
{
    private const USAGE = <<<'TEXT'
        usage: phpromium [--size WxH] [--no-js] [--no-native] [--php-tier] [--no-animations] [--system-frame] [--theme light|dark|auto] [url|file]
               phpromium [--size WxH] [--no-js] [--screenshot output.png | --window-screenshot output.png | --timing] [url|file]
               phpromium --js file.js [--no-opt] [--no-native] [--php-tier] [--trace-opt] [--trace-deopt] [--print-bytecode]

        TEXT;
    private const ICON_SIZE = 64;
    private const MIN_WIDTH = 200;
    private const MIN_HEIGHT = 120;

    private int $width = 1100;
    private int $height = 760;
    private ?string $screenshot = null;
    private ?string $script = null;
    private ?string $location = null;
    private bool $isScripting = true;
    private bool $isTiming = false;
    private bool $isWholeWindow = false;
    private bool $isAnimated = true;
    private bool $hasSystemFrame = false;
    private ?string $theme = null;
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
                '--window-screenshot' => [$this->screenshot, $this->isWholeWindow] = [array_shift($arguments), true],
                '--theme' => $this->theme = array_shift($arguments),
                '--system-frame' => $this->hasSystemFrame = true,
                '--no-animations' => $this->isAnimated = false,
                '--size' => sscanf((string) array_shift($arguments), '%dx%d', $this->width, $this->height),
                '--timing' => $this->isTiming = true,
                '--no-js' => $this->isScripting = false,
                '--php-tier' => TierManager::$isPhpEnabled = true,
                '--js' => $this->script = array_shift($arguments),
                '--no-native' => $this->disableNativeCode(),
                '--no-opt', '--trace-opt', '--trace-deopt', '--print-bytecode' => $this->engineOptions[] = $argument,
                default => $this->location = $argument,
            };
        }

        return $this;
    }

    private function disableNativeCode(): void
    {
        TierManager::$isNativeEnabled = false;
        $this->engineOptions[] = '--no-native';
    }

    private function run(): int
    {
        if ($this->script !== null) {
            return is_file($this->script) ? ScriptShell::run($this->script, $this->engineOptions) : throw new RuntimeException("File not found: {$this->script}");
        }
        $width = max(self::MIN_WIDTH, (int) $this->width);
        $height = max(self::MIN_HEIGHT, (int) $this->height);
        if ($this->isScripting) {
            BackgroundCompiler::start();
            self::startNetwork();
        }
        if ($this->screenshot !== null) {
            $shell = $this->isWholeWindow ? new Shell($width, $height, false, new Motion(false), $this->preferences(null), buttons: $this->hasSystemFrame ? null : DesktopButtons::locate()) : null;
            (new Browser($width, $height, $this->isScripting, $shell))->screenshot($this->url(), $this->screenshot);
        } elseif ($this->isTiming) {
            (new Browser($width, $height, $this->isScripting))->run($this->url(), new TimingDisplay($width, $height));
        } else {
            $this->openWindow($width, $height);
        }

        return 0;
    }

    private static function startNetwork(): void
    {
        $compiler = BackgroundCompiler::shared();
        if ($compiler !== null) {
            NetworkProcess::start($compiler->directory, static function (Request $request, Response $response) use ($compiler): ?string {
                $compiler->nameTasks('network-');

                return ScriptCompilation::prepare($request, $response);
            });
        }
    }

    private function preferences(?string $directory): Preferences
    {
        $preferences = Preferences::load($directory, DesktopTheme::locate());
        $preferences->choice = ThemeChoice::tryFrom((string) $this->theme) ?? $preferences->choice;

        return $preferences;
    }

    private function openWindow(int $width, int $height): void
    {
        $window = new X11Window($width, $height, !$this->hasSystemFrame);
        $directory = StateDirectory::locate();
        $session = $directory === null ? null : new SessionStore($directory);
        $icons = $directory === null ? null : new IconStore($directory, StartSites::hosts());
        $shell = new Shell($width, $height, false, new Motion($this->isAnimated), $this->preferences($directory), $session, $icons, $window->hasOwnFrame ? DesktopButtons::locate() : null);
        $window->setIcon(static fn() => Mark::tile(self::ICON_SIZE));
        CrashRecovery::install($window->close(...));
        $isRestored = $shell->restoreSession();
        $url = $isRestored && ($this->location === null || CrashRecovery::isRestarted()) ? $shell->tabs->active->url : $this->url();
        (new Browser($width, $height, $this->isScripting, $shell))->run($url, $window);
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
