<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class Preparser
{
    private const NAME = '(?:[\w$\x80-\xff]|\\\\u(?:[\da-fA-F]{4}|\{[\da-fA-F]+\}))++';
    private const COMMENT = '/\*[^*]*+(?:\*(?!/)[^*]*+)*+\*/|//[^\r\n]*+|<!--[^\r\n]*+';
    private const SPACE = '(?:\s++|' . self::COMMENT . ')*+';
    private const STRING = '"(?:[^"\\\\\n]++|\\\\.)*+"|\'(?:[^\'\\\\\n]++|\\\\.)*+\'';
    private const UNICODE_SPACE = '\xC2\xA0|\xEF\xBB\xBF|\xE2\x80[\xA8\xA9]';
    private const SKIPPED = '(?:\.\.\.|\.\s*+\#?+' . self::NAME . '|\d[\w.]*+|' . self::UNICODE_SPACE . '|=(?!>)|(\n)|' . self::STRING . '|' . self::COMMENT . '|\.';
    private const EVENTS = '(?:(' . self::NAME . ')(\s*+:|\s*+=>\s*+\{?+)?+'
        . '|\((\s*+(?:' . self::NAME . '\s*+(?:,\s*+)?+)*+)\)\s*+(=>\s*+\{?+|\{)'
        . '|(=>|[(){}\[\]`/,;:]))';
    private const BRACKETS = '~' . self::SKIPPED . '|[^\w$\x80-\xff\\\\/(){}\[\]`\'"=.\n]++)*+' . self::EVENTS . '~As';
    private const LISTS = '~' . self::SKIPPED . '|[^\w$\x80-\xff\\\\/(){}\[\]`\'"=.\n,;:]++)*+' . self::EVENTS . '~As';
    private const GAP = '~' . self::SKIPPED . '|[^\w$\x80-\xff\\\\/(){}\[\]`\'"=.\n]++)*+$~AsD';
    private const FUNCTION_HEAD = '~' . self::SPACE . '\*?+' . self::SPACE . '(' . self::NAME . ')?+' . self::SPACE . '(?=\()~As';
    private const PARAMETERS_END = '~' . self::SPACE . '(=>)?+' . self::SPACE . '(\{)?+~As';
    private const REGEXP = '~/(?:[^/\\\\\[\n]++|\\\\.|\[(?:[^\]\\\\\n]++|\\\\.)*+\])++/[a-z]*+~A';
    private const TEMPLATE_CHUNK = '~(?:[^`\\\\$]++|\\\\.|\$(?!\{))*+(`|\$\{)~As';
    private const CONTINUES = '~[^\w$)\]}"\'`\s](?<!\+\+|--)\s*+$~D';
    private const REGEXP_PREFIX = '~(?:^|[^\w$.])(?:return|typeof|case|do|else|in|instanceof|new|delete|void|throw|yield|await)$~D';
    private const CONTROL_PREFIX = '~(?:^|[^\w$.])(?:if|while|for|with)$~D';
    private const BLOCK_PREFIX = '~(?:[);{}]|=>|(?:^|[^\w$.])(?:else|do|try|finally))$~D';
    private const LONGEST_KEYWORD = 12;
    private const BLANKS = " \t\n\r\v\f";

    private const KEYWORDS = [
        'function' => 1, 'var' => 2, 'let' => 3, 'const' => 3, 'if' => 4, 'for' => 4, 'while' => 4, 'switch' => 4, 'with' => 4, 'catch' => 5,
        'super' => 6, 'in' => 7, 'new' => 8, 'case' => 9, 'break' => 0, 'class' => 12, 'continue' => 0, 'debugger' => 0, 'default' => 0,
        'delete' => 0, 'do' => 0, 'else' => 0, 'export' => 0, 'extends' => 11, 'false' => 0, 'finally' => 0, 'import' => 10, 'instanceof' => 0,
        'null' => 0, 'return' => 13, 'throw' => 0, 'true' => 0, 'try' => 0, 'typeof' => 0, 'void' => 0, 'await' => 14, 'yield' => 14,
    ];
    private const PATTERN = '~[{\[]((?:[\w$:\s]*+,?+)*+)[}\]]~A';
    private const SHORTEST_SEGMENT = 5_000;
    private const IMPLICIT = [StaticScope::THIS => true, StaticScope::ARGUMENTS => true, StaticScope::NEW_TARGET => true, StaticScope::HOME_OBJECT => true];

    private const PAREN = 0;
    private const CONTROL_PAREN = 1;
    private const BRACKET = 2;
    private const BRACE = 3;
    private const SWITCH_BRACE = 4;
    private const TEMPLATE = 5;
    private const BODY = 6;
    private const EXPRESSION_BODY = 7;
    private const PARAMETERS = 8;

    /** @var array<int,PreparsedFunction> */
    private array $functions = [];
    /** @var list<int> */
    private array $kinds = [];
    /** @var list<int> */
    private array $openings = [];
    private int $depth = 0;
    private int $offset = 0;
    private int $lastEnd = 0;
    private int $lastOpening = 0;
    private int $functionStart = -1;
    private bool $expectsControlParen = false;
    private bool $isBalanced = true;
    /** @var array<int,true> depths where a superclass is followed by the class body */
    private array $superclassDepths = [];
    private PreparserFrame $frame;

    private function __construct(private readonly string $source)
    {
        $this->frame = new PreparserFrame(null, 0, false, false);
    }

    /** @return ?array<int,PreparsedFunction> functions by the offset of their parameters, or null if the source is malformed */
    public static function scan(string $source): ?array
    {
        $preparser = new self($source);

        return $preparser->run() ? $preparser->functions : null;
    }

    /** @return ?self a preparser that has read everything before the end of a statement, or null if no statement ends there */
    public static function scanUntil(string $source, int $end): ?self
    {
        $preparser = new self($source);

        return $preparser->advance($end) ? $preparser : null;
    }

    /**
     * @param list<int> $ends
     * @return ?array{int,array{array<int,PreparsedFunction>,array<string,true>,array<string,true>,bool}} functions, names and declarations of whole statements, and whether they may become a segment, after the first of the ends that ends a statement
     */
    public static function scanStatements(string $source, int $start, array $ends): ?array
    {
        $preparser = new self($source);
        $preparser->offset = $start;

        foreach ($ends as $end) {
            if ($preparser->advance($end) && $preparser->depth === 0) {
                return [$end, [$preparser->functions, $preparser->frame->names, $preparser->frame->declared, $preparser->frame->isSplittable]];
            }
            if (!$preparser->isBalanced) {
                break;
            }
        }

        return null;
    }

    /** @param array{array<int,PreparsedFunction>,array<string,true>,array<string,true>,bool} $statements */
    public function skipStatements(array $statements, int $end): void
    {
        [$functions, $names, $declared, $isSplittable] = $statements;
        preg_match('~' . self::SPACE . '~A', $this->source, $space, 0, $this->offset);
        $start = $this->offset + strlen($space[0]);
        if ($isSplittable && $end - $start >= self::SHORTEST_SEGMENT && !isset($functions[$start]) && $this->canSplit($start, $end)) {
            $this->functions[$start] = new PreparsedFunction($end, true, 0, implode(' ', array_keys($names)), implode(' ', array_keys($declared)));
        }
        $this->frame->isSplittable = $this->frame->isSplittable && $isSplittable;
        $this->functions += $functions;
        $this->frame->names += $names;
        if ($isSplittable || $this->frame->bodyDepth === $this->depth) {
            $this->frame->declared += $declared;
        }
        $this->offset = $end;
    }

    private function canSplit(int $start, int $end): bool
    {
        if ($this->frame->outer === null || $this->source[$start] === '/' || ltrim(substr($this->source, $end, self::LONGEST_KEYWORD))[0] === '/') {
            return false;
        }
        for ($depth = $this->frame->bodyDepth; $depth < $this->depth; $depth++) {
            if ($this->kinds[$depth] !== self::BRACE || preg_match('~(?:^|[^\w$.])try$~D', $this->textBefore($this->openings[$depth], self::LONGEST_KEYWORD)) !== 1) {
                return false;
            }
        }

        return true;
    }

    public function advance(int $end): bool
    {
        $this->readUntil($end);

        return $this->offset === $end
            && $this->isBalanced
            && $this->frame->declarationDepth === PreparserFrame::NO_DECLARATION
            && ($this->depth === 0 || in_array($this->kinds[$this->depth - 1], [self::BODY, self::BRACE, self::SWITCH_BRACE], true));
    }

    /** @return ?array<int,PreparsedFunction> */
    public function finish(): ?array
    {
        return $this->run() ? $this->functions : null;
    }

    private function run(): bool
    {
        $this->readUntil(PHP_INT_MAX);
        $rest = preg_replace('~' . self::COMMENT . '~A', '', ltrim(substr($this->source, $this->offset, 1000)));
        $this->closeExpressionBodies($this->offset);

        return $this->isBalanced && $this->depth === 0 && !preg_match('~[(\[{`"\'\\\\]~', $rest);
    }

    private function readUntil(int $end): void
    {
        while ($this->isBalanced && $this->offset < $end) {
            $needsLists = $this->frame->declarationDepth === $this->depth || ($this->depth > 0 && $this->kinds[$this->depth - 1] === self::EXPRESSION_BODY);
            if (preg_match($needsLists ? self::LISTS : self::BRACKETS, $this->source, $match, 0, $this->offset) !== 1) {
                break;
            }
            if ($this->offset + strlen($match[0]) > $end) {
                $this->offset = preg_match(self::GAP, substr($this->source, $this->offset, $end - $this->offset)) === 1 ? $end : $this->offset;
                break;
            }
            $this->lastEnd = $this->offset;
            $this->offset += strlen($match[0]);
            if ($match[2] !== '') {
                if ($needsLists && $match[1] !== '') {
                    $this->insertSemicolon($match);
                }
                $this->visitName($match[2], $match[3] ?? '');
            } elseif (isset($match[6])) {
                $this->visitPunctuator($match[6]);
            } else {
                $this->visitSimpleParameters($match[4], $match[5]);
            }
        }
    }

    private function insertSemicolon(array $match): void
    {
        $gap = substr($this->source, $this->lastEnd, strlen($match[0]) - strlen($match[2]) - strlen($match[3] ?? ''));
        if (!preg_match(self::CONTINUES, $gap)) {
            $this->endStatement();
        }
    }

    private function endStatement(): void
    {
        $this->closeExpressionBodies($this->lastEnd);
        $this->endDeclaration();
    }

    private function endDeclaration(): void
    {
        $frame = $this->frame;
        if ($frame->declarationDepth >= $this->depth && !$frame->expectsDeclarator) {
            $frame->declarationDepth = PreparserFrame::NO_DECLARATION;
        }
    }

    private function visitName(string $name, string $suffix): void
    {
        if (str_contains($name, '\\')) {
            $name = Lexer::unescape($name);
        }
        $frame = $this->frame;
        if ($suffix !== '' && $suffix[strlen($suffix) - 1] !== ':') {
            $this->visitNamedArrow($name, $suffix);
            return;
        }
        if ($suffix !== '') {
            $this->offset -= strlen($suffix) - strlen(rtrim(substr($suffix, 0, -1)));
            if ($this->isPropertyKey($this->offset - strlen($name))) {
                return;
            }
        }
        $keyword = self::KEYWORDS[$name] ?? null;
        if ($name === 'of' && $this->isLoopHead()) {
            $this->endDeclaration();
        } elseif ($keyword !== null) {
            $keyword === 0 || $this->visitKeyword($keyword, $this->offset - strlen($name));
        } elseif ($frame->declarationDepth === $this->depth && $frame->expectsDeclarator) {
            $frame->expectsDeclarator = false;
            $frame->declared[$name] = true;
        } elseif ($this->depth > 0 && $this->kinds[$this->depth - 1] === self::PARAMETERS && $this->startsParameter($this->offset - strlen($name))) {
            $frame->declared[$name] = true;
        } else {
            $frame->names[$name] = true;
        }
    }

    private function isLoopHead(): bool
    {
        return $this->depth > 0
            && $this->kinds[$this->depth - 1] === self::CONTROL_PAREN
            && ($this->frame->declarationDepth !== $this->depth || !$this->frame->expectsDeclarator);
    }

    private function visitNamedArrow(string $name, string $suffix): void
    {
        $isBlock = str_ends_with($suffix, '{');
        $start = $this->offset - strlen($suffix) - strlen($name);
        $this->offset -= $isBlock ? 1 : 0;
        $this->enterFunction($start, true, $isBlock);
        $this->frame->declared[$name] = true;
        $this->frame->arity = 1;
        $this->enterBody($isBlock);
    }

    private function isPropertyKey(int $start): bool
    {
        if ($this->depth === 0) {
            return false;
        }
        $kind = $this->kinds[$this->depth - 1];
        $previous = $this->textBefore($start, 1);

        return ($kind === self::BRACE && ($previous === '{' || $previous === ',')) || ($kind === self::BODY && $previous === '{');
    }

    private function startsParameter(int $start): bool
    {
        $previous = $this->textBefore($start, 1);

        return $previous === '(' || $previous === ',' || $previous === '.';
    }

    private function textBefore(int $offset, int $length): string
    {
        while ($offset > 0 && ($character = $this->source[$offset - 1]) <= ' ' && strpos(self::BLANKS, $character) !== false) {
            $offset--;
        }

        return substr($this->source, max(0, $offset - $length), min($offset, $length));
    }

    private function visitKeyword(int $keyword, int $start): void
    {
        $frame = $this->frame;
        switch ($keyword) {
            case 1:
                $this->visitFunctionKeyword($start);
                break;
            case 2:
                $frame->declarationDepth = $this->depth;
                $frame->expectsDeclarator = true;
                break;
            case 3:
                if ($this->depth === $frame->bodyDepth) {
                    $frame->declarationDepth = $this->depth;
                    $frame->expectsDeclarator = true;
                    $frame->isSplittable = false;
                }
                break;
            case 4:
                $this->expectsControlParen = true;
                break;
            case 5:
                $this->expectsControlParen = preg_match('~' . self::SPACE . '\(~A', $this->source, $match, 0, $this->offset) === 1 && $this->textBefore($start, 1) === '}' && preg_match('~(?:^|[^\w$.])try$~D', $this->textBefore($this->lastOpening, self::LONGEST_KEYWORD)) === 1;
                break;
            case 6:
                $frame->names += self::IMPLICIT;
                break;
            case 7:
                $this->endDeclaration();
                break;
            case 8:
                if (preg_match('~\s*+\.\s*+target\b~A', $this->source, $match, 0, $this->offset) === 1) {
                    $this->offset += strlen($match[0]);
                    $frame->names[StaticScope::NEW_TARGET] = true;
                }
                break;
            case 9:
                if ($this->depth > 0 && $this->kinds[$this->depth - 1] === self::BRACE) {
                    $this->kinds[$this->depth - 1] = self::SWITCH_BRACE;
                }
                break;
            case 10:
                $frame->names += [ModuleSyntax::IMPORT => true, ModuleSyntax::META => true];
                break;
            case 11:
                $this->superclassDepths[$this->depth] = true;
                break;
            case 12:
                $frame->isSplittable = $frame->isSplittable && ($this->depth !== $frame->bodyDepth || $this->isOperand($start));
                break;
            case 13:
                $frame->isSplittable = false;
                break;
            case 14:
                $frame->isSplittable = false;
                $frame->names[substr($this->source, $start, 5)] = true;
        }
    }

    private function visitFunctionKeyword(int $start): void
    {
        if (preg_match(self::FUNCTION_HEAD, $this->source, $match, 0, $this->offset) !== 1) {
            return;
        }
        $this->frame->isSplittable = $this->frame->isSplittable && $this->isOperand($start);
        if (isset($match[1]) && $this->depth === $this->frame->bodyDepth && in_array($this->textBefore($start, 1), ['', ';', '{', '}'], true)) {
            $this->frame->declare($match[1]);
        }
        $this->offset += strlen($match[0]);
        $this->functionStart = $this->offset;
    }

    private function isOperand(int $start): bool
    {
        $before = $this->textBefore($start, self::LONGEST_KEYWORD);

        return preg_match('~[=(,:?&|\[!+]$|(?:^|[^\w$.])(?:return|new|typeof|void|await|yield)$~D', $before) === 1
            || (preg_match('~(?:^|[^\w$.])async$~D', $before) === 1 && $this->isOperand(strrpos($this->source, 'async', $start - strlen($this->source))));
    }

    private function declarePattern(int $start): void
    {
        if (preg_match(self::PATTERN, $this->source, $match, 0, $start) !== 1) {
            $this->frame->isSplittable = false;
            return;
        }
        foreach (preg_split('~\s*+,\s*+~', trim($match[1]), -1, PREG_SPLIT_NO_EMPTY) as $property) {
            $this->frame->declared[ltrim(substr(strrchr(':' . $property, ':'), 1))] = true;
        }
    }

    private function enterParameters(int $start, bool $isArrow): void
    {
        $this->enterFunction($start, $isArrow, true);
        $this->frame->arity = PreparsedFunction::UNKNOWN_ARITY;
        $this->push(self::PARAMETERS, $start);
        $this->offset = $start + 1;
        $this->expectsControlParen = false;
    }

    private function enterFunction(int $start, bool $isArrow, bool $isSkippable): void
    {
        $this->frame = new PreparserFrame($this->frame, $start, $isArrow, $isSkippable);
    }

    private function enterBody(bool $isBlock): void
    {
        $this->push($isBlock ? self::BODY : self::EXPRESSION_BODY, $this->offset);
        $this->offset += $isBlock ? 1 : 0;
        $this->frame->bodyDepth = $this->depth;
    }

    private function push(int $kind, int $opening): void
    {
        $this->kinds[$this->depth] = $kind;
        $this->openings[$this->depth] = $opening;
        $this->depth++;
    }

    private function visitSimpleParameters(string $parameters, string $tail): void
    {
        $start = $this->offset - strlen($parameters) - strlen($tail) - 2;
        $start = strrpos($this->source, '(', $start - strlen($this->source));
        $isArrow = $tail[0] === '=';
        $this->expectsControlParen = $this->expectsControlParen && trim($parameters) !== '';
        $isAttached = $isArrow || !isset($this->superclassDepths[$this->depth]) && ($start === $this->functionStart || !$this->hasNewlineBetween(')', $this->offset));
        if ($this->expectsControlParen || !$isAttached) {
            $this->offset = $start + 1;
            $this->push($this->expectsControlParen ? self::CONTROL_PAREN : self::PAREN, $start);
            $this->expectsControlParen = false;
            return;
        }
        $isBlock = str_ends_with($tail, '{');
        $this->offset -= $isBlock ? 1 : 0;
        $this->enterFunction($start, $isArrow, $isBlock);
        foreach (preg_split('~[\s,]++~', $parameters, -1, PREG_SPLIT_NO_EMPTY) as $name) {
            $this->frame->declare(str_contains($name, '\\') ? Lexer::unescape($name) : $name);
            $this->frame->arity++;
        }
        $this->enterBody($isBlock);
    }

    private function hasNewlineBetween(string $opening, int $end): bool
    {
        $start = strrpos($this->source, $opening, $end - strlen($this->source) - 1);

        return strpbrk(substr($this->source, $start, $end - $start), "\r\n") !== false;
    }

    private function visitPunctuator(string $text): void
    {
        switch ($text) {
            case '(':
                if ($this->offset - 1 === $this->functionStart) {
                    $this->enterParameters($this->functionStart, false);
                    break;
                }
                $this->push($this->expectsControlParen ? self::CONTROL_PAREN : self::PAREN, $this->offset - 1);
                $this->expectsControlParen = false;
                break;
            case '[':
                $this->visitPattern();
                $this->push(self::BRACKET, $this->offset - 1);
                break;
            case '{':
                $this->visitPattern();
                unset($this->superclassDepths[$this->depth]);
                $this->push(self::BRACE, $this->offset - 1);
                break;
            case ')':
                $this->closeParenthesis();
                break;
            case ']':
            case '}':
                $this->closeBracket();
                break;
            case '`':
                $this->visitTemplate();
                break;
            case '/':
                $this->visitSlash();
                break;
            case ',':
                $this->visitComma();
                break;
            case ';':
                $this->closeExpressionBodies($this->offset - 1);
                $this->frame->expectsDeclarator = false;
                $this->endDeclaration();
                break;
            case ':':
                $this->closeExpressionBodies($this->offset - 1);
        }
    }

    private function visitPattern(): void
    {
        if ($this->frame->declarationDepth === $this->depth && $this->frame->expectsDeclarator) {
            $this->declarePattern($this->offset - 1);
        }
    }

    private function visitComma(): void
    {
        $this->closeExpressionBodies($this->offset - 1);
        if ($this->frame->declarationDepth === $this->depth) {
            $this->frame->expectsDeclarator = true;
        }
    }

    private function closeExpressionBodies(int $end): void
    {
        while ($this->depth > 0 && $this->kinds[$this->depth - 1] === self::EXPRESSION_BODY) {
            $this->depth--;
            $this->leaveFunction($end);
        }
    }

    private function pop(): int
    {
        $this->closeExpressionBodies($this->offset - 1);
        if ($this->depth === 0) {
            $this->isBalanced = false;
            return self::PAREN;
        }
        $this->depth--;
        $this->lastOpening = $this->openings[$this->depth];
        $frame = $this->frame;
        if ($frame->declarationDepth >= $this->depth) {
            if ($frame->declarationDepth > $this->depth) {
                $frame->declarationDepth = PreparserFrame::NO_DECLARATION;
            } else {
                $frame->expectsDeclarator = false;
            }
        }

        return $this->kinds[$this->depth];
    }

    private function closeBracket(): void
    {
        $kind = $this->pop();
        if ($kind === self::BODY) {
            $this->leaveFunction($this->offset);
        } elseif ($kind === self::TEMPLATE) {
            $this->visitTemplate();
        }
    }

    private function closeParenthesis(): void
    {
        $kind = $this->pop();
        if ($kind === self::CONTROL_PAREN || !$this->isBalanced) {
            return;
        }
        preg_match(self::PARAMETERS_END, $this->source, $match, 0, $this->offset);
        $isArrow = ($match[1] ?? '') !== '';
        $isBlock = isset($match[2]);
        if ($kind === self::PARAMETERS) {
            $this->offset += strlen($match[0]) - ($isBlock ? 1 : 0);
            $this->isBalanced = $isArrow || $isBlock;
            $this->enterBody($isBlock);
        } elseif ($isArrow || ($isBlock && !isset($this->superclassDepths[$this->depth]) && !$this->hasNewlineBetween(')', $this->offset + strlen($match[0])))) {
            $this->enterParameters($this->lastOpening, $isArrow);
        }
    }

    private function leaveFunction(int $end): void
    {
        $frame = $this->frame;
        $free = array_diff_key($frame->names, $frame->declared);
        if (!$frame->isArrow) {
            $free = array_diff_key($free, self::IMPLICIT);
        }
        if ($frame->isSkippable && $this->kinds[$this->depth] === self::BODY) {
            $this->functions[$frame->start] = new PreparsedFunction($end, $frame->isArrow, $frame->arity, implode(' ', array_keys($free)));
        }
        $this->frame = $frame->outer;
        foreach ($free as $name => $_) {
            $this->frame->names[$name] = true;
        }
    }

    private function visitTemplate(): void
    {
        if (preg_match(self::TEMPLATE_CHUNK, $this->source, $match, 0, $this->offset) !== 1) {
            $this->isBalanced = false;
            return;
        }
        $this->offset += strlen($match[0]);
        if ($match[1] !== '`') {
            $this->push(self::TEMPLATE, $this->offset - 1);
        }
    }

    private function visitSlash(): void
    {
        $start = $this->offset - 1;
        if ($this->regexpAllowed($start) && preg_match(self::REGEXP, $this->source, $match, 0, $start) === 1) {
            $this->offset = $start + strlen($match[0]);
        }
    }

    private function regexpAllowed(int $start): bool
    {
        $before = $this->textBefore($start, self::LONGEST_KEYWORD);
        if ($before === '') {
            return true;
        }
        $last = $before[strlen($before) - 1];

        return match (true) {
            $last === ')' => preg_match(self::CONTROL_PREFIX, $this->textBefore($this->lastOpening, self::LONGEST_KEYWORD)) === 1,
            $last === '}' => preg_match(self::BLOCK_PREFIX, $this->textBefore($this->lastOpening, self::LONGEST_KEYWORD)) === 1,
            $last === ']', $last === '"', $last === "'", $last === '`' => false,
            $last === '+', $last === '-' => !str_ends_with($before, $last . $last),
            preg_match('~[\w$.\x80-\xff]~', $last) === 1 => preg_match(self::REGEXP_PREFIX, $before) === 1 || ($this->isLoopHead() && preg_match('~[^\w$.]of$~D', $before) === 1),
            default => true,
        };
    }
}
