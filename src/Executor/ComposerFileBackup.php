<?php

declare(strict_types=1);

namespace Hpbxxtr\UpgradeInteractive\Executor;

use Composer\Factory;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

use function file_get_contents;
use function is_file;
use function is_string;

/**
 * Snapshot of composer.json and composer.lock taken before an upgrade, so a failed or cancelled
 * upgrade leaves the project files as they were. Mirrors what `composer require` does on failure.
 *
 * @internal Hpbxxtr\UpgradeInteractive
 */
final readonly class ComposerFileBackup
{
    private function __construct(
        private string $composerFile,
        private ?string $composerContent,
        private string $lockFile,
        private ?string $lockContent,
    ) {}

    public static function capture(string $composerFile): self
    {
        $lockFile = Factory::getLockFile($composerFile);

        return new self(
            composerFile: $composerFile,
            composerContent: self::read($composerFile),
            lockFile: $lockFile,
            lockContent: self::read($lockFile),
        );
    }

    /**
     * Write the captured contents back. A file that did not exist at capture time is left alone.
     *
     * @return list<string> paths of the restored files
     *
     * @throws IOException when a file cannot be written
     */
    public function restore(): array
    {
        $filesystem = new Filesystem();
        $restored   = [];

        foreach ([[$this->composerFile, $this->composerContent], [$this->lockFile, $this->lockContent]] as [$path, $content]) {
            if ($content !== null) {
                $filesystem->dumpFile($path, $content);
                $restored[] = $path;
            }
        }

        return $restored;
    }

    private static function read(string $path): ?string
    {
        // @phpstan-ignore symplify.forbiddenFuncCall (Filesystem::readFile() needs symfony/filesystem 7.1; the Composer PHAR bundles 5.4)
        $content = is_file($path) ? file_get_contents($path) : null;

        return is_string($content) ? $content : null;
    }
}
