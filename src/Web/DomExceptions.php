<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsError;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsThrow;

final class DomExceptions
{
    private const CODES = [
        'IndexSizeError' => 1, 'HierarchyRequestError' => 3, 'WrongDocumentError' => 4, 'InvalidCharacterError' => 5, 'NoModificationAllowedError' => 7,
        'NotFoundError' => 8, 'NotSupportedError' => 9, 'InUseAttributeError' => 10, 'InvalidStateError' => 11, 'SyntaxError' => 12,
        'InvalidModificationError' => 13, 'NamespaceError' => 14, 'InvalidAccessError' => 15, 'TypeMismatchError' => 17, 'SecurityError' => 18,
        'NetworkError' => 19, 'AbortError' => 20, 'URLMismatchError' => 21, 'QuotaExceededError' => 22, 'TimeoutError' => 23,
        'InvalidNodeTypeError' => 24, 'DataCloneError' => 25,
    ];

    private readonly JsObject $prototype;

    public function __construct(private readonly Engine $engine, InterfaceRegistry $interfaces)
    {
        $this->prototype = $interfaces->define('DOMException', null, fn(mixed $self, array $arguments, ?JsObject $newTarget) => $this->create(
            isset($arguments[1]) ? $engine->conversions->toString($arguments[1]) : 'Error',
            isset($arguments[0]) ? $engine->conversions->toString($arguments[0]) : '',
            $newTarget,
        ));
        $this->prototype->prototype = $engine->realm->errorPrototypes['Error'];
    }

    public function create(string $name, string $message, ?JsObject $newTarget = null): JsError
    {
        $error = new JsError($this->engine->prototypeFor($newTarget, $this->prototype));
        foreach (['name' => $name, 'message' => $message, 'code' => self::CODES[$name] ?? 0, 'stack' => "$name: $message"] as $property => $value) {
            $error->define($property, $value, JsObject::HIDDEN);
        }

        return $error;
    }

    public function throw(string $name, string $message): never
    {
        throw new JsThrow($this->create($name, $message));
    }
}
