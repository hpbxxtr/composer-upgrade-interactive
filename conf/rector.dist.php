<?php

declare(strict_types=1);

use Brnshkr\Config\Rector;
use Rector\CodeQuality\Rector\ClassMethod\LocallyCalledStaticMethodToNonStaticRector;
use Rector\CodingStyle\Rector\ClassLike\NewlineBetweenClassLikeStmtsRector;
use Rector\CodingStyle\Rector\ClassMethod\NewlineBeforeNewAssignSetRector;
use Rector\Symfony\Symfony51\Rector\ClassMethod\CommandConstantReturnCodeRector;
use Rector\Symfony\Symfony61\Rector\Class_\CommandConfigureToAttributeRector;

return Rector::getBuilder()
    // brnshkr/config skips these, but Rector deprecated them and no set registers them any more:
    // skipping them only makes Rector print warnings.
    ->removeSkips([
        LocallyCalledStaticMethodToNonStaticRector::class,
        NewlineBeforeNewAssignSetRector::class,
        NewlineBetweenClassLikeStmtsRector::class,
    ])
    ->addSkips([
        // Added while the plugin claimed composer-plugin-api ^2.0: Composer 2.0-2.2 bundle a
        // symfony/console without Command::SUCCESS (5.1) or #[AsCommand] (5.3). Since ^2.3
        // (symfony/console 5.4.1+) both would work; the command keeps int exit codes and
        // configure() until it is changed on purpose.
        CommandConstantReturnCodeRector::class,
        CommandConfigureToAttributeRector::class,
    ])
    ->build()
;
