<?php

declare(strict_types=1);

use Brnshkr\Config\Rector;
use Rector\Symfony\Symfony51\Rector\ClassMethod\CommandConstantReturnCodeRector;
use Rector\Symfony\Symfony61\Rector\Class_\CommandConfigureToAttributeRector;

return Rector::getConfig()
    ->withSkip([
        // The plugin supports composer-plugin-api ^2.0. Composer 2.0-2.2 bundle a symfony/console
        // without Command::SUCCESS (5.1) or #[AsCommand] (5.3), so the command keeps int exit
        // codes and configure().
        CommandConstantReturnCodeRector::class,
        CommandConfigureToAttributeRector::class,
    ])
;
