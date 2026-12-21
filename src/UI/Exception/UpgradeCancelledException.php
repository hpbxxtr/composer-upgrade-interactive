<?php

declare(strict_types=1);

namespace Hpbxxtr\UpgradeInteractive\UI\Exception;

use RuntimeException;

/**
 * The user pressed Ctrl+C at a question asked while the upgrade runs.
 *
 * laravel/prompts ends the process on Ctrl+C, which skips every `catch` and `finally`. Thrown
 * instead, this lets the upgrade restore composer.json and composer.lock before the command exits.
 *
 * @internal Hpbxxtr\UpgradeInteractive
 */
final class UpgradeCancelledException extends RuntimeException {}
