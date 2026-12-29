<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Cache;

use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Bytecode\LiteralTemplate;
use Phpromium\Js\Syntax\Lexer;
use Phpromium\Js\Syntax\Parser;

final class ScriptPatch
{
    /** @var list<array{CodeObject,StoredBytecode,array<int|string,StoredBytecode>}> */
    private array $originals = [];

    private function __construct() {}

    /** @return ?self null if the code of the old source cannot run the new one */
    public static function apply(CodeObject $root, ScriptDifference $difference): ?self
    {
        $patch = new self();
        $source = $root->literal->source->text;
        foreach ($difference->constants as [$offset, $old, $new]) {
            $code = self::functionAt($root, $offset);
            if ($code?->stored === null) {
                return null;
            }
            $patch->originals[] = [$code, $code->stored, $code->storedNatives];
            if (!$code->replaceConstant(self::evaluate($old), self::evaluate($new), substr_count($source, $old, 0, $offset), substr_count($source, $old))) {
                return null;
            }
        }
        $root->literal->source->edit($difference->constants);

        return $patch;
    }

    /** @param callable(): void $task runs while the code belongs to the old source */
    public function withoutChanges(callable $task): void
    {
        $changed = array_map(static fn(array $original) => [$original[0], $original[0]->stored, $original[0]->storedNatives], $this->originals);
        foreach (array_reverse($this->originals) as [$code, $stored, $natives]) {
            $code->stored = $stored;
            $code->storedNatives = $natives;
        }
        $task();
        foreach ($changed as [$code, $stored, $natives]) {
            $code->stored = $stored;
            $code->storedNatives = $natives;
        }
    }

    private static function functionAt(CodeObject $root, int $offset): ?CodeObject
    {
        if ($root->literal->source->hasUnparsedFunctionAt($offset)) {
            return null;
        }
        $code = $root;
        do {
            $innermost = $code;
            $code = array_find($innermost->children, static fn(CodeObject $child) => $child->literal->spans($offset));
        } while ($code !== null);

        return $innermost;
    }

    private static function evaluate(string $source): LiteralTemplate|string|null
    {
        if ($source[0] !== '[') {
            return Lexer::unescape(substr($source, 1, -1));
        }
        $code = new CodeObject(Parser::parseScript("($source)", false));
        $code->ensureBytecode();

        return count($code->literals) === 1 ? $code->literals[0] : null;
    }
}
