<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Cache;

use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Syntax\FunctionLiteral;
use Phpromium\Js\Syntax\ModuleSyntax;
use Phpromium\Js\Syntax\ScriptSource;
use Phpromium\Js\Syntax\StaticScope;
use Phpromium\Js\Syntax\Variable;

final class ScriptArchive
{
    private const CLASSES = [
        BytecodeStorage::class, CodeObject::class, FunctionLiteral::class, ModuleSyntax::class, ScriptSource::class,
        StaticScope::class, StoredBytecode::class, Variable::class,
    ];

    public static function pack(CodeObject $root): string
    {
        self::generateParsedFunctions($root);

        return serialize([$root, $root->literal->source]);
    }

    private static function generateParsedFunctions(CodeObject $root): void
    {
        $pending = [$root];
        while ($pending !== []) {
            $code = array_pop($pending);
            if ($code->stored === null && $code->literal->isParsed) {
                $code->ensureBytecode();
            }
            array_push($pending, ...$code->children);
        }
    }

    /** @param resource $file */
    public static function unpack(string $source, string $graph, string $functions, $file): CodeObject
    {
        [$root, $script] = unserialize($graph, ['allowed_classes' => self::CLASSES, 'max_depth' => 0]);
        $script->restore($source, $functions);
        $root->storage->attach($file);

        return $root;
    }
}
