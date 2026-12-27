<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/config',
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withMemoryLimit('2G') // under a max_memory_limit in php.ini, PHP 8.5 ignores the unlimited memory that Rector asks for
    ->withPhpSets() // reads the lowest supported PHP version from composer.json
    ->withPreparedSets(
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        privatization: true,
        phpunitCodeQuality: true,
    )
    // Not withComposerBased(): it follows the installed Laravel and PHPUnit, so it could add APIs that the lowest supported versions lack.
    ->withAttributesSets(phpunit: true)
    ->withSkip([
        // Adding a return type to this protected method of a non-final class would break subclasses that override it.
        \Rector\TypeDeclaration\Rector\ClassMethod\BoolReturnTypeFromBooleanConstAndStrictReturnsRector::class => [
            __DIR__.'/src/Services/MaxMindDatabase.php',
        ],
        // update() is duck-typed (method_exists): a direct call has an unknown return type, which lowers Psalm's type coverage.
        \Rector\CodingStyle\Rector\FuncCall\CallUserFuncToMethodCallRector::class => [
            __DIR__.'/src/Console/Update.php',
        ],
        // PHPStan infers `never` for $message after the previous assertion, so the rule adds a cast that Psalm reports as redundant.
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\StringCastAssertStringContainsStringRector::class => [
            __DIR__.'/tests/Services/NonSuccessStatusTest.php',
        ],
    ]);
