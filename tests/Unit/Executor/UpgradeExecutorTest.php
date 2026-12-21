<?php

declare(strict_types=1);

use Composer\Command\UpdateCommand;
use Composer\Composer;
use Composer\Console\Application;
use Composer\IO\IOInterface;
use Composer\Package\RootPackageInterface;
use Hpbxxtr\UpgradeInteractive\Executor\ConstraintType;
use Hpbxxtr\UpgradeInteractive\Executor\UpgradeExecutor;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;

afterEach(function (): void {
    \Mockery::close();
});

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/**
 * Build a Composer mock with getPackage()->getDevRequires() returning $devRequires.
 *
 * @param array<string, mixed> $devRequires package-name-keyed array (values ignored)
 */
function makeComposer(array $devRequires = []): Composer
{
    $mock = \Mockery::mock(RootPackageInterface::class);
    $mock->shouldReceive('getDevRequires')->andReturn($devRequires);

    $composer = \Mockery::mock(Composer::class);
    $composer->shouldReceive('getPackage')->andReturn($mock);

    return $composer;
}

/**
 * Build an Application mock whose run() always returns $exitCode.
 */
function makeApp(int $exitCode = 0): Application
{
    $mock = \Mockery::mock(Application::class);
    $mock->shouldReceive('setAutoExit')->byDefault();
    $mock->shouldReceive('run')->byDefault()->andReturn($exitCode);
    $mock->shouldReceive('resetComposer')->byDefault();
    $mock->shouldReceive('find')->with('update')->byDefault()->andReturn(new UpdateCommand());

    return $mock;
}

/**
 * Build an IOInterface mock that accepts write() / writeError() calls.
 */
function makeIO(): IOInterface
{
    $mock = \Mockery::mock(IOInterface::class);
    $mock->shouldReceive('write')->byDefault();
    $mock->shouldReceive('writeError')->byDefault();

    return $mock;
}

/**
 * Create a temp project dir holding composer.json (and composer.lock unless $lock is null).
 *
 * @return string path of the composer.json
 */
function makeProjectFiles(string $json = '{"orig":true}', ?string $lock = '{"lock":"orig"}'): string
{
    $dir = sys_get_temp_dir() . '/cui-executor-' . bin2hex(random_bytes(6));
    mkdir($dir);
    file_put_contents($dir . '/composer.json', $json);

    if ($lock !== null) {
        file_put_contents($dir . '/composer.lock', $lock);
    }

    return $dir . '/composer.json';
}

/**
 * Whether a run() input is the update command carrying exactly the given flags.
 *
 * @param list<string> $flags
 */
function isUpdateWith(InputInterface $input, array $flags): bool
{
    $tokens = explode(' ', (string) $input);

    if ($tokens[0] !== 'update') {
        return false;
    }

    foreach (['--with-dependencies', '--with-all-dependencies', '--minimal-changes'] as $flag) {
        if (in_array($flag, $tokens, true) !== in_array($flag, $flags, true)) {
            return false;
        }
    }

    return true;
}

// ---------------------------------------------------------------------------
// Prod-only selection
// ---------------------------------------------------------------------------

\it('runs require then update for a prod-only selection', function (): void {
    $application = \makeApp();
    $application->shouldReceive('run')->twice()->andReturn(0);
    $application->shouldReceive('resetComposer')->once();

    $executor = new UpgradeExecutor(\makeComposer(), \makeIO(), $application);
    $executor->execute(['vendor/pkg' => '1.3.0']);
});

\it('writes the package count header', function (): void {
    $io = \makeIO();
    $io->shouldReceive('write')
        ->once()
        ->withArgs(static fn (string $msg): bool => str_contains($msg, 'Updating 1 package'))
    ;

    $executor = new UpgradeExecutor(\makeComposer(), $io, \makeApp());
    $executor->execute(['vendor/pkg' => '1.3.0']);
});

\it('writes each package name before running require', function (): void {
    $io = \makeIO();
    $io->shouldReceive('write')
        ->once()
        ->withArgs(static fn (string $msg): bool => str_contains($msg, 'vendor/pkg'))
    ;

    $executor = new UpgradeExecutor(\makeComposer(), $io, \makeApp());
    $executor->execute(['vendor/pkg' => '1.3.0']);
});

\it('strips a leading v from the version passed to require', function (): void {
    $application = \makeApp();

    $application->shouldReceive('run')
        ->once()
        ->withArgs(static fn (InputInterface $input): bool => str_contains((string) $input, 'vendor/pkg:1.3.0'))
        ->andReturn(0)
    ;
    $application->shouldReceive('run')->once()->andReturn(0); // update call
    $application->shouldReceive('resetComposer');

    $executor = new UpgradeExecutor(\makeComposer(), \makeIO(), $application);
    $executor->execute(['vendor/pkg' => 'v1.3.0']); // leading v
});

// ---------------------------------------------------------------------------
// Dev selection
// ---------------------------------------------------------------------------

\it('adds --dev flag for dev packages', function (): void {
    $application = \makeApp();

    $application->shouldReceive('run')
        ->once()
        ->withArgs(static fn (InputInterface $input): bool => str_contains((string) $input, '--dev'))
        ->andReturn(0)
    ;
    $application->shouldReceive('run')->once()->andReturn(0); // update call
    $application->shouldReceive('resetComposer');

    $devRequires = ['vendor/dev-pkg' => new stdClass()];
    $executor    = new UpgradeExecutor(\makeComposer($devRequires), \makeIO(), $application);
    $executor->execute(['vendor/dev-pkg' => '1.1.0']);
});

// ---------------------------------------------------------------------------
// Failure paths
// ---------------------------------------------------------------------------

\it('writes an error and skips update when require fails', function (): void {
    $application = \makeApp(1); // run() always returns non-zero
    $application->shouldReceive('resetComposer')->never();

    $io = \makeIO();
    $io->shouldReceive('writeError')
        ->once()
        ->withArgs(static fn (string $msg): bool => str_contains($msg, 'composer require failed'))
    ;

    $executor = new UpgradeExecutor(\makeComposer(), $io, $application, composerFile: \makeProjectFiles());
    $executor->execute(['vendor/pkg' => '1.3.0']);
});

// ---------------------------------------------------------------------------
// Constraint type
// ---------------------------------------------------------------------------

\it('uses an exact version constraint by default', function (): void {
    $application = \makeApp();

    $application->shouldReceive('run')
        ->once()
        ->withArgs(static fn (InputInterface $input): bool => str_contains((string) $input, 'vendor/pkg:1.3.0'))
        ->andReturn(0)
    ;
    $application->shouldReceive('run')->once()->andReturn(0); // update call
    $application->shouldReceive('resetComposer');

    $executor = new UpgradeExecutor(\makeComposer(), \makeIO(), $application);
    $executor->execute(['vendor/pkg' => '1.3.0'], ConstraintType::Exact);
});

\it('prefixes the version with ^ when caret constraint type is requested', function (): void {
    $application = \makeApp();

    $application->shouldReceive('run')
        ->once()
        ->withArgs(static fn (InputInterface $input): bool => str_contains((string) $input, 'vendor/pkg:^1.3.0'))
        ->andReturn(0)
    ;
    $application->shouldReceive('run')->once()->andReturn(0); // update call
    $application->shouldReceive('resetComposer');

    $executor = new UpgradeExecutor(\makeComposer(), \makeIO(), $application);
    $executor->execute(['vendor/pkg' => '1.3.0'], ConstraintType::Caret);
});

\it('strips leading v before adding the caret prefix', function (): void {
    $application = \makeApp();

    $application->shouldReceive('run')
        ->once()
        ->withArgs(static fn (InputInterface $input): bool => str_contains((string) $input, 'vendor/pkg:^1.3.0'))
        ->andReturn(0)
    ;
    $application->shouldReceive('run')->once()->andReturn(0); // update call
    $application->shouldReceive('resetComposer');

    $executor = new UpgradeExecutor(\makeComposer(), \makeIO(), $application);
    $executor->execute(['vendor/pkg' => 'v1.3.0'], ConstraintType::Caret);
});

\it('writes an error when the final update fails', function (): void {
    $mock = \Mockery::mock(Application::class);
    $mock->shouldReceive('setAutoExit')->byDefault();
    $mock->shouldReceive('resetComposer')->byDefault();
    $mock->shouldReceive('run')->once()->andReturn(0); // require succeeds
    $mock->shouldReceive('run')->once()->andReturn(1); // update fails

    $io = \makeIO();
    $io->shouldReceive('writeError')
        ->once()
        ->withArgs(static fn (string $msg): bool => str_contains($msg, 'composer update failed'))
    ;

    $executor = new UpgradeExecutor(\makeComposer(), $io, $mock, composerFile: \makeProjectFiles());
    $executor->execute(['vendor/pkg' => '1.3.0']);
});

// ---------------------------------------------------------------------------
// Restoring composer.json / composer.lock after a failure
// ---------------------------------------------------------------------------

\it('restores composer.json and composer.lock when the update fails', function (): void {
    $composerFile = \makeProjectFiles();
    $lockFile     = dirname($composerFile) . '/composer.lock';

    $mock = \Mockery::mock(Application::class);
    $mock->shouldReceive('setAutoExit');
    $mock->shouldReceive('resetComposer');
    $mock->shouldReceive('run')->once()->andReturnUsing(static function () use ($composerFile, $lockFile): int {
        file_put_contents($composerFile, '{"changed":true}');
        file_put_contents($lockFile, '{"lock":"changed"}');

        return 0;
    });
    $mock->shouldReceive('run')->once()->andReturn(1);

    $io = \makeIO();
    $io->shouldReceive('writeError')
        ->once()
        ->withArgs(static fn (string $msg): bool => str_contains($msg, 'Restored ' . $composerFile . ' and ' . $lockFile))
    ;

    (new UpgradeExecutor(\makeComposer(), $io, $mock, composerFile: $composerFile))
        ->execute(['vendor/pkg' => '1.3.0'])
    ;

    \expect(file_get_contents($composerFile))->toBe('{"orig":true}')
        ->and(file_get_contents($lockFile))->toBe('{"lock":"orig"}')
    ;
});

\it('restores composer.json when the require of the dev group fails after the prod group was written', function (): void {
    $composerFile = \makeProjectFiles();

    $mock = \Mockery::mock(Application::class);
    $mock->shouldReceive('setAutoExit');
    $mock->shouldReceive('resetComposer')->never();
    $mock->shouldReceive('run')->once()->andReturnUsing(static function () use ($composerFile): int {
        file_put_contents($composerFile, '{"changed":true}');

        return 0;
    });
    $mock->shouldReceive('run')->once()->andReturn(1);

    $devRequires = ['vendor/dev-pkg' => new stdClass()];

    (new UpgradeExecutor(\makeComposer($devRequires), \makeIO(), $mock, composerFile: $composerFile))
        ->execute(['vendor/pkg' => '1.3.0', 'vendor/dev-pkg' => '2.0.0'])
    ;

    \expect(file_get_contents($composerFile))->toBe('{"orig":true}');
});

\it('restores only composer.json when the project has no lock file', function (): void {
    $composerFile = \makeProjectFiles(lock: null);
    $lockFile     = dirname($composerFile) . '/composer.lock';

    $mock = \Mockery::mock(Application::class);
    $mock->shouldReceive('setAutoExit');
    $mock->shouldReceive('resetComposer');
    $mock->shouldReceive('run')->once()->andReturnUsing(static function () use ($composerFile): int {
        file_put_contents($composerFile, '{"changed":true}');

        return 0;
    });
    $mock->shouldReceive('run')->once()->andReturn(1);

    $io = \makeIO();
    $io->shouldReceive('writeError')
        ->once()
        ->withArgs(static fn (string $msg): bool => str_contains($msg, 'Restored ' . $composerFile . ' to'))
    ;

    (new UpgradeExecutor(\makeComposer(), $io, $mock, composerFile: $composerFile))
        ->execute(['vendor/pkg' => '1.3.0'])
    ;

    \expect(file_get_contents($composerFile))->toBe('{"orig":true}')
        ->and(file_exists($lockFile))->toBeFalse()
    ;
});

\it('keeps the new composer.json and composer.lock when the update succeeds', function (): void {
    $composerFile = \makeProjectFiles();

    $mock = \Mockery::mock(Application::class);
    $mock->shouldReceive('setAutoExit');
    $mock->shouldReceive('resetComposer');
    $mock->shouldReceive('run')->twice()->andReturnUsing(static function () use ($composerFile): int {
        file_put_contents($composerFile, '{"changed":true}');

        return 0;
    });

    (new UpgradeExecutor(\makeComposer(), \makeIO(), $mock, composerFile: $composerFile))
        ->execute(['vendor/pkg' => '1.3.0'])
    ;

    \expect(file_get_contents($composerFile))->toBe('{"changed":true}');
});

\it('restores composer.json and rethrows when running a command throws', function (): void {
    $composerFile = \makeProjectFiles();

    $mock = \Mockery::mock(Application::class);
    $mock->shouldReceive('setAutoExit');
    $mock->shouldReceive('run')->once()->andReturnUsing(static function () use ($composerFile): int {
        file_put_contents($composerFile, '{"changed":true}');

        throw new \TypeError('boom');
    });

    $executor = new UpgradeExecutor(\makeComposer(), \makeIO(), $mock, composerFile: $composerFile);

    \expect(static fn () => $executor->execute(['vendor/pkg' => '1.3.0']))->toThrow(\TypeError::class, 'boom')
        ->and(file_get_contents($composerFile))->toBe('{"orig":true}')
    ;
});

// ---------------------------------------------------------------------------
// Escalating update strategy
// ---------------------------------------------------------------------------

\it('first updates only the selected packages, keeping every other locked version', function (): void {
    $application = \makeApp();
    $application->shouldReceive('run')->once()->ordered()->andReturn(0); // require
    $application->shouldReceive('run')
        ->once()
        ->ordered()
        ->withArgs(static fn (InputInterface $input): bool => \isUpdateWith($input, []))
        ->andReturn(0)
    ;

    (new UpgradeExecutor(\makeComposer(), \makeIO(), $application, composerFile: \makeProjectFiles()))
        ->execute(['vendor/pkg' => '1.3.0'])
    ;
});

\it('shows the next update command and retries with --with-dependencies --minimal-changes once confirmed', function (): void {
    $application = \makeApp();
    $application->shouldReceive('run')->once()->ordered()->andReturn(0); // require
    $application->shouldReceive('run')->once()->ordered()->withArgs(static fn (InputInterface $input): bool => \isUpdateWith($input, []))->andReturn(2);
    $application->shouldReceive('run')
        ->once()
        ->ordered()
        ->withArgs(static fn (InputInterface $input): bool => \isUpdateWith($input, ['--with-dependencies', '--minimal-changes']))
        ->andReturn(0)
    ;

    $io = \makeIO();
    $io->shouldReceive('write')
        ->once()
        ->withArgs(static fn (string $msg): bool => str_contains($msg, 'composer update vendor/a vendor/b --with-dependencies --minimal-changes'))
    ;

    $questions = [];
    $confirm   = static function (string $question) use (&$questions): bool {
        $questions[] = $question;

        return true;
    };

    (new UpgradeExecutor(\makeComposer(), $io, $application, isConfirmed: $confirm, composerFile: \makeProjectFiles()))
        ->execute(['vendor/a' => '1.3.0', 'vendor/b' => '2.0.0'])
    ;

    \expect($questions)->toHaveCount(1);
});

\it('escalates to --with-all-dependencies --minimal-changes when the second try cannot resolve either', function (): void {
    $application = \makeApp();
    $application->shouldReceive('run')->once()->ordered()->andReturn(0); // require
    $application->shouldReceive('run')->once()->ordered()->withArgs(static fn (InputInterface $input): bool => \isUpdateWith($input, []))->andReturn(2);
    $application->shouldReceive('run')->once()->ordered()->withArgs(static fn (InputInterface $input): bool => \isUpdateWith($input, ['--with-dependencies', '--minimal-changes']))->andReturn(2);
    $application->shouldReceive('run')
        ->once()
        ->ordered()
        ->withArgs(static fn (InputInterface $input): bool => \isUpdateWith($input, ['--with-all-dependencies', '--minimal-changes']))
        ->andReturn(0)
    ;
    $application->shouldReceive('resetComposer')->times(3);

    $io = \makeIO();
    $io->shouldReceive('write')
        ->once()
        ->withArgs(static fn (string $msg): bool => str_contains($msg, 'composer update vendor/pkg --with-all-dependencies --minimal-changes'))
    ;

    (new UpgradeExecutor(\makeComposer(), $io, $application, isConfirmed: static fn (): bool => true, composerFile: \makeProjectFiles()))
        ->execute(['vendor/pkg' => '1.3.0'])
    ;
});

\it('stops and restores the files when the user declines the next try', function (): void {
    $composerFile = \makeProjectFiles();

    $application = \makeApp();
    $application->shouldReceive('run')->once()->ordered()->andReturnUsing(static function () use ($composerFile): int {
        file_put_contents($composerFile, '{"changed":true}');

        return 0;
    });
    $application->shouldReceive('run')->once()->ordered()->andReturn(2);

    $io = \makeIO();
    $io->shouldReceive('writeError')->once()->withArgs(static fn (string $msg): bool => str_contains($msg, 'Update cancelled'));
    $io->shouldReceive('writeError')->once()->withArgs(static fn (string $msg): bool => str_contains($msg, 'Restored'));

    (new UpgradeExecutor(\makeComposer(), $io, $application, isConfirmed: static fn (): bool => false, composerFile: $composerFile))
        ->execute(['vendor/pkg' => '1.3.0'])
    ;

    \expect(file_get_contents($composerFile))->toBe('{"orig":true}');
});

\it('restores the files, says so and rethrows when the question about the next try is cancelled', function (): void {
    $composerFile = \makeProjectFiles();

    $application = \makeApp();
    $application->shouldReceive('run')->once()->ordered()->andReturnUsing(static function () use ($composerFile): int {
        file_put_contents($composerFile, '{"changed":true}');

        return 0;
    });
    $application->shouldReceive('run')->once()->ordered()->andReturn(2);

    $io = \makeIO();
    $io->shouldReceive('writeError')->once()->withArgs(static fn (string $msg): bool => str_contains($msg, 'Restored'));

    $executor = new UpgradeExecutor(
        \makeComposer(),
        $io,
        $application,
        isConfirmed: static fn (): bool => throw new \RuntimeException('Update cancelled.'),
        composerFile: $composerFile,
    );

    \expect(static fn () => $executor->execute(['vendor/pkg' => '1.3.0']))->toThrow(\RuntimeException::class, 'Update cancelled.')
        ->and(file_get_contents($composerFile))->toBe('{"orig":true}')
    ;
});

\it('does not retry when the update fails for another reason than unresolvable dependencies', function (): void {
    $application = \makeApp();
    $application->shouldReceive('run')->once()->ordered()->andReturn(0); // require
    $application->shouldReceive('run')->once()->ordered()->andReturn(100); // transport error

    $confirm = static function (): bool {
        throw new \LogicException('must not ask');
    };

    $io = \makeIO();
    $io->shouldReceive('writeError')->once()->withArgs(static fn (string $msg): bool => str_contains($msg, 'composer update failed'));

    (new UpgradeExecutor(\makeComposer(), $io, $application, isConfirmed: $confirm, composerFile: \makeProjectFiles()))
        ->execute(['vendor/pkg' => '1.3.0'])
    ;
});

\it('does not retry without a way to ask the user', function (): void {
    $application = \makeApp();
    $application->shouldReceive('run')->once()->ordered()->andReturn(0); // require
    $application->shouldReceive('run')->once()->ordered()->andReturn(2);

    $io = \makeIO();
    $io->shouldReceive('writeError')->once()->withArgs(static fn (string $msg): bool => str_contains($msg, 'composer update failed'));

    (new UpgradeExecutor(\makeComposer(), $io, $application, composerFile: \makeProjectFiles()))
        ->execute(['vendor/pkg' => '1.3.0'])
    ;
});

\it('reports a failure when the last try cannot resolve the dependencies either', function (): void {
    $application = \makeApp();
    $application->shouldReceive('run')->once()->ordered()->andReturn(0); // require
    $application->shouldReceive('run')->times(3)->ordered()->andReturn(2);

    $io = \makeIO();
    $io->shouldReceive('writeError')->once()->withArgs(static fn (string $msg): bool => str_contains($msg, 'composer update failed'));

    $asked   = 0;
    $confirm = static function () use (&$asked): bool {
        ++$asked;

        return true;
    };

    (new UpgradeExecutor(\makeComposer(), $io, $application, isConfirmed: $confirm, composerFile: \makeProjectFiles()))
        ->execute(['vendor/pkg' => '1.3.0'])
    ;

    \expect($asked)->toBe(2);
});

\it('leaves out --minimal-changes when the running Composer does not know the option', function (): void {
    $application = \makeApp();
    $application->shouldReceive('find')->with('update')->andReturn(new Command('update'));
    $application->shouldReceive('run')->once()->ordered()->andReturn(0); // require
    $application->shouldReceive('run')->once()->ordered()->andReturn(2);
    $application->shouldReceive('run')
        ->once()
        ->ordered()
        ->withArgs(static fn (InputInterface $input): bool => \isUpdateWith($input, ['--with-dependencies']))
        ->andReturn(0)
    ;

    (new UpgradeExecutor(\makeComposer(), \makeIO(), $application, isConfirmed: static fn (): bool => true, composerFile: \makeProjectFiles()))
        ->execute(['vendor/pkg' => '1.3.0'])
    ;
});
