<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class BoundFunction extends JsFunction
{
    /** @param list<mixed> $boundArguments */
    public function __construct(
        private readonly JsFunction $target,
        private readonly mixed $boundSelf,
        private readonly array $boundArguments,
    ) {
        parent::__construct($target->prototype);
        $this->define('name', $this->displayName(), self::HIDDEN);
        $this->define('length', max(0, $target->get('length') - count($boundArguments)), self::HIDDEN);
    }

    public function call(mixed $self, array $arguments): mixed
    {
        return $this->target->call($this->boundSelf, [...$this->boundArguments, ...$arguments]);
    }

    public function construct(array $arguments, JsObject $newTarget): JsObject
    {
        return $this->target->construct([...$this->boundArguments, ...$arguments], $newTarget === $this ? $this->target : $newTarget);
    }

    public function isConstructor(): bool
    {
        return $this->target->isConstructor();
    }

    public function displayName(): string
    {
        return 'bound ' . $this->target->displayName();
    }
}
