<?php

declare(strict_types=1);

namespace Hpbxxtr\UpgradeInteractive\Resolver;

use Composer\Composer;
use Composer\Repository\CompositeRepository;
use Composer\Repository\RepositorySet;
use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use Hpbxxtr\UpgradeInteractive\Resolver\Age\CooldownPolicy;
use Override;
use UnexpectedValueException;

use function array_map;

/**
 * @internal Hpbxxtr\UpgradeInteractive
 */
final readonly class AvailableVersionsResolver implements AvailableVersionsResolverInterface
{
    /**
     * @param RepositorySet|null  $repositorySet  - injected for testing; built from Composer in production
     * @param CooldownPolicy|null $cooldownPolicy - the blocking cooldown Composer enforces; stamps per-version exemptions on targets
     */
    public function __construct(
        private Composer $composer,
        private ?RepositorySet $repositorySet = null,
        private ?CooldownPolicy $cooldownPolicy = null,
    ) {}

    /**
     * @return list<VersionTarget>
     */
    #[Override]
    public function resolve(string $packageName, string $currentVersion, BumpType $bumpType): array
    {
        $repoSet       = $this->repositorySet ?? $this->buildRepositorySet();
        $versionParser = new VersionParser();

        try {
            $installed = $versionParser->normalize($currentVersion);
        } catch (UnexpectedValueException) {
            return [];
        }

        $seen         = [];
        $rawVersions  = [];
        $releaseDates = [];
        $exemptions   = [];

        foreach ($repoSet->findPackages($packageName) as $basePackage) {
            $rawVersion = $basePackage->getPrettyVersion();

            if (isset($seen[$rawVersion])) {
                continue;
            }

            $seen[$rawVersion] = true;

            if (VersionParser::parseStability($rawVersion) !== 'stable') {
                continue;
            }

            try {
                // Same rules as the columns, so 0.11 → 0.12 is listed as a major upgrade there and here.
                if (!BumpConstraint::isUpgrade($bumpType, $versionParser->normalize($rawVersion), $installed)) {
                    continue;
                }
            } catch (UnexpectedValueException) {
                continue;
            }

            $rawVersions[]              = $rawVersion;
            $releaseDates[$rawVersion]  = VersionTarget::releaseDateOf($basePackage);
            $exemptions[$rawVersion]    = $this->cooldownPolicy?->isExempt($basePackage) ?? false;
        }

        return array_map(
            static fn (string $rawVersion): VersionTarget => VersionTarget::fromRaw(
                $rawVersion,
                $releaseDates[$rawVersion] ?? null,
                $exemptions[$rawVersion] ?? false,
            ),
            Semver::rsort($rawVersions),
        );
    }

    private function buildRepositorySet(): RepositorySet
    {
        $rootPackage   = $this->composer->getPackage();
        $repositorySet = new RepositorySet(
            $rootPackage->getMinimumStability(),
            $rootPackage->getStabilityFlags(),
        );
        $repositorySet->addRepository(
            new CompositeRepository($this->composer->getRepositoryManager()->getRepositories()),
        );

        return $repositorySet;
    }
}
