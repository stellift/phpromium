<?php

declare(strict_types=1);

namespace Phpromium\Js;

use Phpromium\Js\Builtins\ArrayBuiltins;
use Phpromium\Js\Builtins\BigIntBuiltins;
use Phpromium\Js\Builtins\BufferBuiltins;
use Phpromium\Js\Builtins\CollectionBuiltins;
use Phpromium\Js\Builtins\DateBuiltins;
use Phpromium\Js\Builtins\ErrorBuiltins;
use Phpromium\Js\Builtins\FunctionBuiltins;
use Phpromium\Js\Builtins\GlobalBuiltins;
use Phpromium\Js\Builtins\IntlBuiltins;
use Phpromium\Js\Builtins\IteratorBuiltins;
use Phpromium\Js\Builtins\JsonBuiltins;
use Phpromium\Js\Builtins\MathBuiltins;
use Phpromium\Js\Builtins\NumberBuiltins;
use Phpromium\Js\Builtins\ObjectBuiltins;
use Phpromium\Js\Builtins\PromiseBuiltins;
use Phpromium\Js\Builtins\ReflectBuiltins;
use Phpromium\Js\Builtins\RegExpBuiltins;
use Phpromium\Js\Builtins\StringBuiltins;
use Phpromium\Js\Builtins\StructuredCloneBuiltins;
use Phpromium\Js\Builtins\SymbolBuiltins;
use Phpromium\Js\Builtins\TextBuiltins;
use Phpromium\Js\Builtins\TypedArrayBuiltins;
use Phpromium\Js\Builtins\WeakBuiltins;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\ScriptFunction;
use Phpromium\Js\Syntax\FunctionLiteral;

final class Realm
{
    private const BUILTINS = [
        ObjectBuiltins::class, FunctionBuiltins::class, ErrorBuiltins::class, IteratorBuiltins::class, ArrayBuiltins::class,
        StringBuiltins::class, NumberBuiltins::class, SymbolBuiltins::class, MathBuiltins::class, JsonBuiltins::class,
        RegExpBuiltins::class, DateBuiltins::class, CollectionBuiltins::class, PromiseBuiltins::class, GlobalBuiltins::class,
        ReflectBuiltins::class, WeakBuiltins::class, StructuredCloneBuiltins::class, BigIntBuiltins::class, BufferBuiltins::class, TypedArrayBuiltins::class, TextBuiltins::class,
        IntlBuiltins::class,
    ];
    private const ERROR_TYPES = ['TypeError', 'RangeError', 'ReferenceError', 'SyntaxError', 'EvalError', 'URIError', 'AggregateError'];

    public readonly JsObject $objectPrototype;
    public readonly JsObject $functionPrototype;
    public readonly JsObject $asyncFunctionPrototype;
    public readonly JsObject $generatorFunctionPrototype;
    public readonly JsObject $asyncGeneratorFunctionPrototype;
    public readonly JsObject $arrayPrototype;
    public readonly JsObject $argumentsPrototype;
    public readonly JsObject $stringPrototype;
    public readonly JsObject $numberPrototype;
    public readonly JsObject $booleanPrototype;
    public readonly JsObject $symbolPrototype;
    public readonly JsObject $bigIntPrototype;
    public readonly JsObject $arrayBufferPrototype;
    /** @var array<string,JsObject> */
    public array $typedArrayPrototypes = [];
    public readonly JsObject $regExpPrototype;
    public readonly JsObject $datePrototype;
    public readonly JsObject $promisePrototype;
    public readonly JsObject $iteratorPrototype;
    public readonly JsObject $generatorPrototype;
    public readonly JsObject $asyncIteratorPrototype;
    public readonly JsObject $asyncGeneratorPrototype;
    /** @var array<string,JsObject> */
    public readonly array $errorPrototypes;
    public readonly JsObject $global;
    public ?ScriptFunction $mapItems = null;

    public function __construct()
    {
        $this->objectPrototype = new JsObject(null);
        $this->functionPrototype = new JsObject($this->objectPrototype);
        $this->asyncFunctionPrototype = new JsObject($this->functionPrototype);
        $this->generatorFunctionPrototype = new JsObject($this->functionPrototype);
        $this->asyncGeneratorFunctionPrototype = new JsObject($this->functionPrototype);
        $this->arrayPrototype = new JsObject($this->objectPrototype);
        $this->argumentsPrototype = new JsObject($this->objectPrototype);
        $this->stringPrototype = new JsObject($this->objectPrototype);
        $this->numberPrototype = new JsObject($this->objectPrototype);
        $this->booleanPrototype = new JsObject($this->objectPrototype);
        $this->symbolPrototype = new JsObject($this->objectPrototype);
        $this->bigIntPrototype = new JsObject($this->objectPrototype);
        $this->arrayBufferPrototype = new JsObject($this->objectPrototype);
        $this->regExpPrototype = new JsObject($this->objectPrototype);
        $this->datePrototype = new JsObject($this->objectPrototype);
        $this->promisePrototype = new JsObject($this->objectPrototype);
        $this->iteratorPrototype = new JsObject($this->objectPrototype);
        $this->generatorPrototype = new JsObject($this->iteratorPrototype);
        $this->asyncIteratorPrototype = new JsObject($this->objectPrototype);
        $this->asyncGeneratorPrototype = new JsObject($this->asyncIteratorPrototype);
        $this->errorPrototypes = self::createErrorPrototypes($this->objectPrototype);
        $this->global = new JsObject($this->objectPrototype);
    }

    public function functionPrototypeOf(FunctionLiteral $literal): JsObject
    {
        return match (true) {
            $literal->isAsync && $literal->isGenerator => $this->asyncGeneratorFunctionPrototype,
            $literal->isAsync => $this->asyncFunctionPrototype,
            $literal->isGenerator => $this->generatorFunctionPrototype,
            default => $this->functionPrototype,
        };
    }

    /** @return array<string,JsObject> */
    private static function createErrorPrototypes(JsObject $objectPrototype): array
    {
        $prototypes = ['Error' => new JsObject($objectPrototype)];
        foreach (self::ERROR_TYPES as $type) {
            $prototypes[$type] = new JsObject($prototypes['Error']);
        }

        return $prototypes;
    }

    public function installBuiltins(Engine $engine): void
    {
        foreach (self::BUILTINS as $class) {
            (new $class($engine))->install($this->global);
        }
    }
}
