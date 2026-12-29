<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use WeakReference;

final class JsWeakRef extends JsObject
{
    /** @var WeakReference<object> */
    private readonly WeakReference $reference;

    public function __construct(?JsObject $prototype, object $target)
    {
        parent::__construct($prototype);
        $this->reference = WeakReference::create($target);
    }

    public function className(): string
    {
        return 'WeakRef';
    }

    public function target(): ?object
    {
        return $this->reference->get();
    }
}
