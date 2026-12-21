<?php

declare(strict_types=1);

namespace Hpbxxtr\UpgradeInteractive\Executor;

use Closure;
use Composer\Composer;
use Composer\Console\Application;
use Composer\Factory;
use Composer\IO\IOInterface;
use Hpbxxtr\UpgradeInteractive\Core\Str;
use Symfony\Component\Console\Exception\CommandNotFoundException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Filesystem\Exception\IOException;
use Throwable;

use function array_filter;
use function array_flip;
use function array_keys;
use function array_map;
use function array_merge;
use function array_values;
use function count;
use function sprintf;

use const PHP_EOL;

/**
 * @internal Hpbxxtr\UpgradeInteractive
 */
final readonly class UpgradeExecutor implements UpgradeExecutorInterface
{
    /**
     * Update tries, from the narrowest to the widest. The first one only unlocks the selected
     * packages, so every other locked version stays (and stays exempt from Composer's cooldown and
     * advisory blocking). Each later try is offered only after the previous one could not resolve
     * the dependencies, and only once the user confirms it.
     *
     * @var list<array{flags: list<string>, explanation: string}>
     */
    private const array UPDATE_TRIES = [
        [
            'flags'       => [],
            'explanation' => '',
        ],
        [
            'flags'       => ['--with-dependencies', '--minimal-changes'],
            'explanation' => 'The next try also lets the dependencies of the selected packages change, as few as possible:',
        ],
        [
            'flags'       => ['--with-all-dependencies', '--minimal-changes'],
            'explanation' => 'The last try also lets dependencies change that composer.json requires directly, as few as possible:',
        ],
    ];

    private const string MINIMAL_CHANGES = '--minimal-changes';

    /**
     * Exit code of `composer update` when the dependencies cannot be resolved. Composer names it
     * Installer::ERROR_DEPENDENCY_RESOLUTION_FAILED only from 2.2 on; the plugin supports 2.0+.
     */
    private const int DEPENDENCY_RESOLUTION_FAILED = 2;

    /**
     * @param (Closure(string): bool)|null $isConfirmed - asks the user a yes/no question; without it a
     *                                                  failed update is never retried
     * @param string|null $composerFile - path of the root composer.json; defaults to Composer's own lookup
     */
    public function __construct(
        private Composer $composer,
        private IOInterface $io,
        private ?Application $application = null,
        private ?Closure $isConfirmed = null,
        private ?string $composerFile = null,
    ) {}

    /**
     * @param array<array-key, string> $selections - package name => raw version tag
     *
     * @throws \Exception
     */
    #[\Override]
    public function execute(array $selections, ConstraintType $constraintType = ConstraintType::Exact): void
    {
        $count = count($selections);
        $this->io->write(PHP_EOL . sprintf('<info>Updating %d package(s)…</info>', $count) . PHP_EOL);

        $application = $this->application ?? new Application();
        $application->setAutoExit(false);

        $composerFileBackup = ComposerFileBackup::capture($this->composerFile ?? Factory::getComposerFile());

        try {
            $isUpgraded = $this->didRequire($application, $selections, $constraintType)
                && $this->didUpdate($application, array_map(static fn (int|string $name): string => (string) $name, array_keys($selections)));
        } catch (Throwable $throwable) {
            // Also the way out when the user presses Ctrl+C at the question about the next try.
            $this->restore($composerFileBackup);

            throw $throwable;
        }

        if ($isUpgraded) {
            return;
        }

        $this->restore($composerFileBackup);
    }

    /**
     * @throws IOException when a file cannot be written back
     */
    private function restore(ComposerFileBackup $composerFileBackup): void
    {
        $restored = $composerFileBackup->restore();

        if ($restored !== []) {
            $this->io->writeError(sprintf('<comment>Restored %s to the state before the upgrade.</comment>', Str::join(' and ', $restored)));
        }
    }

    /**
     * Writes the new constraints with `composer require --no-update`, prod and dev separately.
     *
     * @param array<array-key, string> $selections - package name => raw version tag
     *
     * @throws \Exception
     */
    private function didRequire(Application $application, array $selections, ConstraintType $constraintType): bool
    {
        // Split into prod / dev by checking root package requires
        $devSet = array_flip(array_keys($this->composer->getPackage()->getDevRequires()));

        $prod = [];
        $dev  = [];

        foreach ($selections as $name => $version) {
            if (isset($devSet[$name])) {
                $dev[$name] = $version;
            } else {
                $prod[$name] = $version;
            }
        }

        foreach ([0 => $prod, 1 => $dev] as $isDev => $group) {
            /** @var array<array-key, string> $group */
            if ($group === []) {
                continue;
            }

            foreach (array_keys($group) as $name) {
                $this->io->write(sprintf('  <comment>→</comment> <info>%s</info>', $name));
            }

            $prefix   = $constraintType === ConstraintType::Caret ? '^' : '';
            $packages = array_map(
                static fn (int|string $name, string $ver): string => $name . ':' . $prefix . Str::trimStart($ver, 'v'),
                array_keys($group),
                array_values($group),
            );

            $args = [
                'command'     => 'require',
                'packages'    => $packages,
                '--no-update' => true,
            ];

            if ($isDev !== 0) {
                $args['--dev'] = true;
            }

            if ($this->run($application, $args) !== 0) {
                $this->io->writeError('<error>composer require failed.</error>');

                return false;
            }
        }

        return true;
    }

    /**
     * Runs `composer update` for the selected packages, widening the update step by step while the
     * dependencies cannot be resolved and the user agrees to the next try.
     *
     * @param list<string> $packages
     *
     * @throws \Exception
     */
    private function didUpdate(Application $application, array $packages): bool
    {
        foreach (self::UPDATE_TRIES as $try => $updateTry) {
            $flags = $this->supportedFlags($application, $updateTry['flags']);

            if ($try > 0) {
                if (!$this->isConfirmed instanceof Closure) {
                    break;
                }

                if (!$this->isNextTryConfirmed($updateTry['explanation'], $packages, $flags)) {
                    $this->io->writeError('<comment>Update cancelled.</comment>');

                    return false;
                }
            }

            // Force a fresh composer.json read so the update sees the constraints that
            // require --no-update just wrote to disk.
            $application->resetComposer();

            $args = ['command' => 'update', 'packages' => $packages];

            foreach ($flags as $flag) {
                $args[$flag] = true;
            }

            $exitCode = $this->run($application, $args);

            if ($exitCode === 0) {
                return true;
            }

            if ($exitCode !== self::DEPENDENCY_RESOLUTION_FAILED) {
                break;
            }
        }

        $this->io->writeError('<error>composer update failed.</error>');

        return false;
    }

    /**
     * @param list<string> $packages
     * @param list<string> $flags
     */
    private function isNextTryConfirmed(string $explanation, array $packages, array $flags): bool
    {
        $this->io->write(Str::join(PHP_EOL, [
            '',
            '<comment>Composer could not resolve the dependencies with these options.</comment>',
            $explanation,
            '  <info>composer update ' . Str::join(' ', array_merge($packages, $flags)) . '</info>',
            '',
        ]));

        return $this->isConfirmed instanceof Closure && ($this->isConfirmed)('Run this update?');
    }

    /**
     * `--minimal-changes` arrived in Composer 2.7; leave it out on older versions instead of failing.
     *
     * @param list<string> $flags
     *
     * @return list<string>
     *
     * @throws CommandNotFoundException
     */
    private function supportedFlags(Application $application, array $flags): array
    {
        if ($flags === [] || $application->find('update')->getDefinition()->hasOption('minimal-changes')) {
            return $flags;
        }

        return array_values(array_filter($flags, static fn (string $flag): bool => $flag !== self::MINIMAL_CHANGES));
    }

    /**
     * @param array<array-key, mixed> $args
     *
     * @throws \Exception
     */
    private function run(Application $application, array $args): int
    {
        $arrayInput = new ArrayInput($args);
        $arrayInput->setInteractive(false);

        return $application->run($arrayInput, new ConsoleOutput());
    }
}
