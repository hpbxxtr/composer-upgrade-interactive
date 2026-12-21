<?php

declare(strict_types=1);

use Brnshkr\Config\PhpStan;

return PhpStan::getBuilder()
    ->setLevel(10)
    ->setPaths([
        'src',
    ])
    ->build()
;
