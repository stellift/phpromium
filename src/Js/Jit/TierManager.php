<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit;

use Closure;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Bytecode\Op;
use Phpromium\Js\Jit\Maglev\MaglevTier;
use Phpromium\Js\Jit\Php\PhpTier;

final class TierManager
{
    public const HOT = 3000;
    public const WARM = 1000;
    public const CALL_WEIGHT = 4;
    private const MAX_DEOPTIMIZATIONS = 8;
    private const MAX_INSTRUCTIONS = 5000;

    public bool $isEnabled = true;
    public bool $traceOptimizations = false;
    public bool $traceDeoptimizations = false;

    public static bool $isNativeEnabled = true;
    public static bool $isPhpEnabled = false;

    /** @var ?list<Tier> */
    private ?array $tiers = null;

    public function onCall(CodeObject $code): ?Closure
    {
        if ($code->optimizationDisabled) {
            return null;
        }
        $code->hotness += self::CALL_WEIGHT;

        return $code->hotness > self::HOT ? $this->optimize($code) : null;
    }

    public function onLoop(CodeObject $code): ?Closure
    {
        return !$code->optimizationDisabled && ++$code->hotness > self::HOT ? $this->optimize($code) : null;
    }

    public function onDeoptimization(CodeObject $code, int $pc): void
    {
        $code->ensureBytecode();
        $code->discardOptimizedCode();
        $code->optimizationDisabled = ++$code->deoptimizations >= self::MAX_DEOPTIMIZATIONS;
        if ($this->traceDeoptimizations) {
            fprintf(STDERR, "[deopt %s @%d %s]\n", $code->displayName(), $pc, Op::name($code->instructions[$pc][0]));
        }
    }

    private function optimize(CodeObject $code): ?Closure
    {
        if ($code->compiled !== null) {
            return $code->compiled;
        }
        if ($code->storedNatives === []) {
            $code->ensureBytecode();
        }
        if (!$this->isEnabled || $code->optimizationDisabled || count($code->instructions ?? []) > self::MAX_INSTRUCTIONS) {
            return null;
        }
        $this->tiers ??= $this->createTiers();
        foreach ($this->tiers as $tier) {
            $start = hrtime(true);
            $compiled = $tier->compile($code);
            if ($compiled !== null) {
                $code->install($compiled);
                $this->trace($tier, $code, (hrtime(true) - $start) / 1e6);
                break;
            }
        }

        $code->optimizationDisabled = $code->compiled === null;

        return $code->compiled;
    }

    /** @return list<Tier> */
    private function createTiers(): array
    {
        $phpTiers = self::$isPhpEnabled ? [new PhpTier()] : [];
        if (!self::$isNativeEnabled || !MaglevTier::isSupported()) {
            return $phpTiers;
        }
        $maglevTier = new MaglevTier($phpTiers[0] ?? new InterpreterTier());
        $maglevTier->traceOptimizations = $this->traceOptimizations;
        $maglevTier->traceDeoptimizations = $this->traceDeoptimizations;

        return [$maglevTier, ...$phpTiers];
    }

    private function trace(Tier $tier, CodeObject $code, float $milliseconds): void
    {
        if ($this->traceOptimizations) {
            fprintf(STDERR, "[opt %s: tier %s, %d instructions in %.2f ms]\n", $code->displayName(), $tier->name(), count($code->instructions ?? []), $milliseconds);
        }
    }
}
