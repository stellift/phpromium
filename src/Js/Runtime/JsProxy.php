<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsProxy extends JsObject implements ProxyObject
{
    use InterceptsAccess;
}
