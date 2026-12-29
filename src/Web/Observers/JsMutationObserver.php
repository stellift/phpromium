<?php

declare(strict_types=1);

namespace Phpromium\Web\Observers;

use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsObject;

final class JsMutationObserver extends JsObject
{
    /** @var list<JsObject> */
    public array $records = [];

    public function __construct(?JsObject $prototype, public readonly JsFunction $callback)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'MutationObserver';
    }

    /** @return list<JsObject> */
    public function takeRecords(): array
    {
        [$records, $this->records] = [$this->records, []];

        return $records;
    }
}
