<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Closure;
use Fiber;
use Phpromium\Js\Engine;

final class JsGenerator extends JsObject
{
    public const NEXT = 'next';
    public const THROW = 'throw';
    public const RETURN = 'return';

    private ?Fiber $fiber;

    /** @param Closure(): mixed $body */
    public function __construct(private readonly Engine $engine, ?JsObject $prototype, Closure $body)
    {
        parent::__construct($prototype);
        $this->fiber = new Fiber($body);
    }

    public function className(): string
    {
        return 'Generator';
    }

    /** @return array{mixed,bool} */
    public function resume(string $mode, mixed $value): array
    {
        if ($this->fiber === null) {
            return $mode === self::THROW ? throw new JsThrow($value) : [$mode === self::RETURN ? $value : null, true];
        }
        if ($this->fiber->isRunning()) {
            $this->engine->throwError('TypeError', 'Generator is already running');
        }
        if (!$this->fiber->isStarted() && $mode !== self::NEXT) {
            $this->fiber = null;
            return $this->resume($mode, $value);
        }

        return $this->step($this->fiber, $mode, $value);
    }

    private function step(Fiber $fiber, string $mode, mixed $value): array
    {
        $depth = $this->engine->depth;
        try {
            $yielded = $fiber->isStarted() ? $fiber->resume([$mode, $value]) : $fiber->start();
            if (!$fiber->isTerminated()) {
                return [$yielded, false];
            }
            $this->fiber = null;
            return [$fiber->getReturn(), true];
        } catch (GeneratorReturn $return) {
            $this->fiber = null;
            return [$return->value, true];
        } catch (JsThrow $thrown) {
            $this->fiber = null;
            throw $thrown;
        } finally {
            $this->engine->depth = $depth;
        }
    }
}
