<?php

declare(strict_types=1);

namespace Hpbxxtr\UpgradeInteractive\Resolver;

use Composer\Pcre\Preg;
use Composer\Semver\Comparator;
use Composer\Semver\Semver;
use Hpbxxtr\UpgradeInteractive\Core\Str;

use function substr_count;

/**
 * Which versions count as a patch, minor or major upgrade of an installed version.
 *
 * Mirrors `composer outdated --patch-only / --minor-only / --major-only`: for 0.x the
 * first non-zero segment counts as the major one, so 0.11 → 0.12 is a major upgrade and
 * 0.11.0 → 0.11.1 a minor one. The columns and the version picker both use these rules,
 * so a version listed under one bump type never shows up under another.
 *
 * All versions are Composer-normalized, e.g. "0.11.0.0".
 *
 * @internal Hpbxxtr\UpgradeInteractive
 */
final readonly class BumpConstraint
{
    /** Mirrors Composer ShowCommand's major-only upper bound sentinel. */
    private const string MAJOR_UPPER_BOUND = '9999999-dev';

    /**
     * Tilde constraint for patch-level upgrades — mirrors ShowCommand's --patch-only logic.
     */
    public static function patch(string $version): string
    {
        $trimmed     = Preg::replace('{(\.0)+$}D', '', $version);
        $partsNeeded = Str::startsWith($trimmed, '0') ? 4 : 3;

        while (substr_count($trimmed, '.') + 1 < $partsNeeded) {
            $trimmed .= '.0';
        }

        return '~' . $trimmed;
    }

    /**
     * Caret constraint for minor-level upgrades; it includes the patch range.
     */
    public static function minor(string $version): string
    {
        return '^' . $version;
    }

    /**
     * Constraint targeting the next major version — mirrors ShowCommand's --major-only logic.
     * Null when the version has no numeric first segment, e.g. a dev branch.
     */
    public static function major(string $version): ?string
    {
        if (!Preg::isMatch('{^(?P<zero_major>(?:0\.)+)?(?P<first_meaningful>\d+)\.}', $version, $match)) {
            return null;
        }

        return '>=' . $match['zero_major'] . (((int) $match['first_meaningful']) + 1) . ',<' . self::MAJOR_UPPER_BOUND;
    }

    /**
     * Whether $candidate is an upgrade of $installed of exactly this bump type. A minor
     * upgrade lies outside the patch range, so no version counts as both.
     *
     * @throws \UnexpectedValueException when $installed yields no valid constraint (e.g. a dev branch)
     */
    public static function isUpgrade(BumpType $bumpType, string $candidate, string $installed): bool
    {
        $constraint = match ($bumpType) {
            BumpType::Patch => self::patch($installed),
            BumpType::Minor => self::minor($installed),
            BumpType::Major => self::major($installed),
        };

        if ($constraint === null || !Comparator::greaterThan($candidate, $installed) || !Semver::satisfies($candidate, $constraint)) {
            return false;
        }

        return $bumpType !== BumpType::Minor || !Semver::satisfies($candidate, self::patch($installed));
    }
}
