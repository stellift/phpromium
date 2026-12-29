<?php

declare(strict_types=1);

namespace Phpromium\Web\Observers;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsObject;

final class JsRenderingObserver extends JsObject
{
    public const RESIZE = 'ResizeObserver';
    public const INTERSECTION = 'IntersectionObserver';

    /** @var array<int,Node> */
    public array $targets = [];
    /** @var array<int,mixed> */
    public array $previous = [];
    /** @var list<JsObject> */
    public array $entries = [];

    /** @param list<float> $thresholds */
    public function __construct(
        ?JsObject $prototype,
        public readonly string $kind,
        public readonly JsFunction $callback,
        public readonly ?Node $root = null,
        public readonly string $margin = '0px',
        public readonly array $thresholds = [0.0],
    ) {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return $this->kind;
    }

    public function unobserve(Node $target): void
    {
        $id = spl_object_id($target);
        unset($this->targets[$id], $this->previous[$id]);
    }

    /** @return list<JsObject> */
    public function takeEntries(): array
    {
        [$entries, $this->entries] = [$this->entries, []];

        return $entries;
    }
}
