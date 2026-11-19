<?php

declare(strict_types=1);

namespace Hpbxxtr\UpgradeInteractive\Resolver;

use Composer\Composer;
use Composer\Package\BasePackage;
use Composer\Package\CompletePackageInterface;
use Composer\Package\PackageInterface;
use Composer\Package\Version\VersionSelector;
use Composer\Pcre\Preg;
use Composer\Repository\CompositeRepository;
use Composer\Repository\PlatformRepository;
use Composer\Repository\RepositorySet;
use Hpbxxtr\UpgradeInteractive\Core\Str;
use Hpbxxtr\UpgradeInteractive\Resolver\Age\CooldownPolicy;
use Override;
use RuntimeException;

use function array_flip;
use function array_keys;
use function array_merge;
use function usort;

/**
 * @internal Hpbxxtr\UpgradeInteractive
 */
final readonly class PackageResolver implements PackageResolverInterface
{
    /**
     * @param RepositorySet|null      $repositorySet      - injected for testing; built from Composer in production
     * @param PlatformRepository|null $platformRepository - injected for testing; built from config in production
     * @param CooldownPolicy|null     $cooldownPolicy     - the blocking cooldown Composer enforces; stamps per-version exemptions on targets
     */
    public function __construct(
        private Composer $composer,
        private ?RepositorySet $repositorySet = null,
        private ?PlatformRepository $platformRepository = null,
        private ?CooldownPolicy $cooldownPolicy = null,
    ) {}

    /**
     * @return list<OutdatedPackage>
     */
    #[Override]
    public function resolve(): array
    {
        $rootPackage  = $this->composer->getPackage();
        $devSet   = array_flip(array_keys($rootPackage->getDevRequires()));
        $directSet = array_flip(array_merge(
            array_keys($rootPackage->getRequires()),
            array_keys($rootPackage->getDevRequires()),
        ));

        $repoSet      = $this->repositorySet ?? $this->buildRepositorySet();
        $platformRepo = $this->platformRepository ?? ($this->repositorySet instanceof RepositorySet ? null : $this->buildPlatformRepo());
        $versionSelector     = new VersionSelector($repoSet, $platformRepo);

        $stability        = $rootPackage->getMinimumStability();
        $stabilityFlags   = $rootPackage->getStabilityFlags();
        $isPreferStable   = $rootPackage->getPreferStable();
        $basePackages       = $this->composer->getRepositoryManager()->getLocalRepository()->getPackages();

        $directPackages = [];

        foreach ($basePackages as $basePackage) {
            if (isset($directSet[$basePackage->getName()])) {
                $directPackages[] = $basePackage;
            }
        }

        $entries = [];

        foreach ($directPackages as $directPackage) {
            $name = $directPackage->getName();

            $pkgStability = $stability;
            if (isset($stabilityFlags[$name])) {
                $found = array_search($stabilityFlags[$name], BasePackage::STABILITIES, true);
                $pkgStability = is_string($found) ? $found : $stability;
            }

            $bestStability = $isPreferStable ? $directPackage->getStability() : $pkgStability;

            [$patchTarget, $minorTarget, $majorTarget] = $this->findTargets(
                $versionSelector,
                $directPackage,
                $bestStability,
            );

            if (!$patchTarget instanceof VersionTarget && !$minorTarget instanceof VersionTarget && !$majorTarget instanceof VersionTarget) {
                continue;
            }

            $entries[] = new OutdatedPackage(
                name: $name,
                current: Str::trimStart($directPackage->getPrettyVersion(), 'v'),
                currentRaw: $directPackage->getPrettyVersion(),
                patch: $patchTarget,
                minor: $minorTarget,
                major: $majorTarget,
                isDev: isset($devSet[$name]),
                repoUrl: $this->sourceUrl($directPackage),
                abandonedBy: $this->abandonedBy($directPackage),
            );
        }

        usort(
            $entries,
            static fn (OutdatedPackage $a, OutdatedPackage $b): int => $a->isDev !== $b->isDev ? ($a->isDev ? 1 : -1) : ($a->name <=> $b->name),
        );

        return $entries;
    }

    /**
     * Returns [patchTarget, minorTarget, majorTarget], each null when no upgrade available.
     *
     * @return array{VersionTarget|null, VersionTarget|null, VersionTarget|null}
     */
    private function findTargets(VersionSelector $versionSelector, PackageInterface $package, string $bestStability): array
    {
        $version = $package->getVersion();

        // Dev-branch packages: look for newer commits on the same branch only (no major bump).
        if (Str::startsWith($version, 'dev-')) {
            $candidate = $versionSelector->findBestCandidate($package->getName(), $version, $bestStability);
            $target    = ($candidate !== false && $candidate->getVersion() !== $version)
                ? VersionTarget::fromPackage($candidate, $this->cooldownPolicy) // @codeCoverageIgnore
                : null;

            return [null, $target, null];
        }

        // Skip versions where a stability suffix precedes the first dot — the Composer
        // path-repository sentinel '9999999-dev' is the primary case. BumpConstraint::patch()
        // would pad it to '9999999-dev.0.0', which Composer cannot parse as a constraint.
        if (Preg::isMatch('{^\d+-}', $version)) {
            return [null, null, null];
        }

        $patchTarget = $this->candidateTarget($versionSelector, $package->getName(), BumpConstraint::patch($version), $version, $bestStability);
        $minorTarget = $this->candidateTarget($versionSelector, $package->getName(), BumpConstraint::minor($version), $version, $bestStability);
        $majorConstraint = BumpConstraint::major($version);
        $majorTarget = $majorConstraint !== null
            ? $this->candidateTarget($versionSelector, $package->getName(), $majorConstraint, $version, $bestStability)
            : null;

        // Deduplicate: same version reported across adjacent bump levels.
        if ($patchTarget instanceof VersionTarget && $minorTarget instanceof VersionTarget && $patchTarget->version === $minorTarget->version) {
            $minorTarget = null;
        }

        return [$patchTarget, $minorTarget, $majorTarget];
    }

    private function candidateTarget(VersionSelector $versionSelector, string $name, string $constraint, string $installedVersion, string $bestStability): ?VersionTarget
    {
        $candidate = $versionSelector->findBestCandidate($name, $constraint, $bestStability);

        if ($candidate === false || $candidate->getVersion() === $installedVersion) {
            return null;
        }

        return VersionTarget::fromPackage($candidate, $this->cooldownPolicy);
    }

    private function sourceUrl(PackageInterface $package): string
    {
        $url = $package->getSourceUrl();

        if ($url !== null && $url !== '') {
            return $url;
        }

        if ($package instanceof CompletePackageInterface) {
            return $package->getHomepage() ?? '';
        }

        return '';
    }

    private function abandonedBy(PackageInterface $package): ?string
    {
        if (!($package instanceof CompletePackageInterface) || !$package->isAbandoned()) {
            return null;
        }

        return $package->getReplacementPackage() ?? '';
    }

    private function buildRepositorySet(): RepositorySet
    {
        $rootPackage = $this->composer->getPackage();
        $repositorySet     = new RepositorySet($rootPackage->getMinimumStability(), $rootPackage->getStabilityFlags());
        $repositorySet->addRepository(new CompositeRepository($this->composer->getRepositoryManager()->getRepositories()));

        return $repositorySet;
    }

    /**
     * @throws RuntimeException
     */
    private function buildPlatformRepo(): PlatformRepository
    {
        /** @var array<string, string> $overrides */
        $overrides = $this->composer->getConfig()->get('platform') ?: [];

        return new PlatformRepository([], $overrides);
    }
}
