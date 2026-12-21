<?php

declare(strict_types=1);

use Hpbxxtr\UpgradeInteractive\Resolver\BumpConstraint;
use Hpbxxtr\UpgradeInteractive\Resolver\BumpType;

\it('builds the constraint for each bump type like composer outdated', function (string $installed, string $patch, string $minor, ?string $major): void {
    \expect(BumpConstraint::patch($installed))->toBe($patch)
        ->and(BumpConstraint::minor($installed))->toBe($minor)
        ->and(BumpConstraint::major($installed))->toBe($major)
    ;
})->with([
    '1.x'      => ['1.2.3.0', '~1.2.3', '^1.2.3.0', '>=2,<9999999-dev'],
    '1.x .0'   => ['2.0.0.0', '~2.0.0', '^2.0.0.0', '>=3,<9999999-dev'],
    '0.x'      => ['0.11.0.0', '~0.11.0.0', '^0.11.0.0', '>=0.12,<9999999-dev'],
    '0.0.x'    => ['0.0.3.0', '~0.0.3.0', '^0.0.3.0', '>=0.0.4,<9999999-dev'],
    'dev'      => ['dev-main', '~dev-main.0.0', '^dev-main', null],
]);

\it('sorts candidate versions into exactly one bump type', function (string $installed, string $candidate, ?BumpType $expected): void {
    $matching = array_values(array_filter(
        BumpType::cases(),
        static fn (BumpType $bumpType): bool => BumpConstraint::isUpgrade($bumpType, $candidate, $installed),
    ));

    \expect($matching)->toBe($expected instanceof BumpType ? [$expected] : []);
})->with([
    '1.x patch'           => ['1.2.3.0', '1.2.4.0', BumpType::Patch],
    '1.x minor'           => ['1.2.3.0', '1.3.0.0', BumpType::Minor],
    '1.x major'           => ['1.2.3.0', '2.0.0.0', BumpType::Major],
    '1.x older'           => ['1.2.3.0', '1.2.2.0', null],
    '1.x same'            => ['1.2.3.0', '1.2.3.0', null],
    '0.x fourth segment'  => ['0.11.0.0', '0.11.0.1', BumpType::Patch],
    '0.x patch is minor'  => ['0.11.0.0', '0.11.1.0', BumpType::Minor],
    '0.x minor is major'  => ['0.11.0.0', '0.12.0.0', BumpType::Major],
    '0.x to 1.0'          => ['0.11.0.0', '1.0.0.0', BumpType::Major],
    '0.0.x next is major' => ['0.0.3.0', '0.0.4.0', BumpType::Major],
]);

\it('never matches a dev branch as a major upgrade', function (): void {
    \expect(BumpConstraint::isUpgrade(BumpType::Major, '2.0.0.0', 'dev-main'))->toBeFalse();
});
