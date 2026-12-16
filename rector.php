<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\If_\ArrayExplicitBoolCompareRector;
use Rector\CodingStyle\Rector\ClassLike\NewlineBetweenClassLikeStmtsRector;
use Rector\Config\RectorConfig;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\AddSeeTestAnnotationRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\RemoveExpectAnyFromMockRector;
use Rector\Privatization\Rector\ClassMethod\PrivatizeFinalClassMethodRector;
use Rector\Symfony\Symfony61\Rector\Class_\CommandConfigureToAttributeRector;
use Rector\Symfony\Symfony73\Rector\Class_\CommandHelpToAttributeRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
    ])
    ->withSkip([
        ArrayToFirstClassCallableRector::class => [
            // The callable here is intended to be serialized, so must not be converted to Closure/FirstClassCallable
            __DIR__ . '/src/Sculpin/Bundle/ContentTypesBundle/DependencyInjection/SculpinContentTypesExtension.php',
        ],
        NewlineBetweenClassLikeStmtsRector::class,
        CommandConfigureToAttributeRector::class,
        CommandHelpToAttributeRector::class,
        RemoveExpectAnyFromMockRector::class,
        AddSeeTestAnnotationRector::class,
        ArrayExplicitBoolCompareRector::class,
        PrivatizeFinalClassMethodRector::class,
        ReadOnlyPropertyRector::class,
    ])
    ->withSkipPath('src/Sculpin/Tests/Functional/__BlankSculpinProject__')
    ->withSkipPath('src/Sculpin/Tests/Functional/__ComplexProviderLifecycleFixture__')
    ->withSkipPath('src/Sculpin/Tests/Functional/__EventListenerFixture__')
    ->withSkipPath('src/Sculpin/Tests/Functional/__SculpinTestProject__')
    ->withPhpSets(php85: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        privatization: true,
        rectorPreset: true,
        symfonyCodeQuality: true,
        symfonyConfigs: true,
    )
    ->withImportNames(importShortClasses: false, removeUnusedImports: true)
    ->withComposerBased(twig: true, phpunit: true, symfony: true)
    ->withFluentCallNewLine()
    ;
