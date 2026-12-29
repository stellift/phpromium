<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Php;

use Closure;

/** Goes through files because the opcache JIT ignores code from eval(). */
final class CodeCache
{
    /** opcache skips files modified in the last seconds. */
    private const FILE_AGE = 3600;

    private ?string $directory = null;
    private int $count = 0;

    public function load(string $source): Closure
    {
        $file = $this->directory() . '/' . ++$this->count . '.php';
        file_put_contents($file, $source);
        touch($file, time() - self::FILE_AGE);

        return include $file;
    }

    private function directory(): string
    {
        if ($this->directory === null) {
            $this->directory = sys_get_temp_dir() . '/phpromium-jit-' . bin2hex(random_bytes(8));
            mkdir($this->directory, 0700);
        }

        return $this->directory;
    }

    public function __destruct()
    {
        if ($this->directory === null) {
            return;
        }
        for ($index = 1; $index <= $this->count; $index++) {
            @unlink("{$this->directory}/$index.php");
        }
        @rmdir($this->directory);
    }
}
