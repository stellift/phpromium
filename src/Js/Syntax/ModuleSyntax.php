<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class ModuleSyntax
{
    public const IMPORT = '%import';
    public const META = '%meta';
    public const EXPORTS = '%exports';
    public const DEFAULT_BINDING = '*default*';
    private const NAMESPACE = '%namespace';

    /** @var list<string> */
    public array $requests = [];
    /** @var list<array{int,string}> request and name of each imported binding */
    public array $imports = [];
    /** @var array<string,string> */
    public array $localExports = [];
    /** @var array<string,array{int,?string}> request and name, or null for its whole namespace */
    public array $indirectExports = [];
    /** @var list<int> */
    public array $starExports = [];

    public function request(string $specifier): int
    {
        $index = array_search($specifier, $this->requests, true);
        if ($index === false) {
            $index = count($this->requests);
            $this->requests[] = $specifier;
        }

        return $index;
    }

    public static function namespaceName(int $request): string
    {
        return self::NAMESPACE . $request;
    }

    public static function requestOf(string $namespaceName): int
    {
        return (int) substr($namespaceName, strlen(self::NAMESPACE));
    }

    /** @return list<string> */
    public function parameterNames(): array
    {
        return [self::IMPORT, self::META, self::EXPORTS, ...array_map(self::namespaceName(...), array_keys($this->requests))];
    }
}
