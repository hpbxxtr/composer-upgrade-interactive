<?php

declare(strict_types=1);

namespace Hpbxxtr\UpgradeInteractive\UI;

use Hpbxxtr\UpgradeInteractive\Resolver\OutdatedPackage;

/**
 * @internal Hpbxxtr\UpgradeInteractive
 */
interface InteractiveUIInterface
{
    /**
     * @param list<OutdatedPackage> $entries
     *
     * @return array<array-key, string> package name => raw version tag
     */
    public function ask(array $entries): array;

    /**
     * Ask a yes/no question; Enter answers yes.
     */
    public function isConfirmed(string $label): bool;
}
