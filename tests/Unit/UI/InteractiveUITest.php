<?php

declare(strict_types=1);

use Hpbxxtr\UpgradeInteractive\UI\InteractiveUI;
use Hpbxxtr\UpgradeInteractive\UI\Exception\UpgradeCancelledException;
use Laravel\Prompts\Key;
use Laravel\Prompts\Prompt;

afterEach(function (): void {
    \Mockery::close();
});

\it('returns empty array when user submits with no selection', function (): void {
    Prompt::fake(["\n"]);

    $ui = new InteractiveUI();

    \expect($ui->ask([\outdatedPackageWithMinor()]))->toBe([]);
});

\it('returns selected package after space + enter + confirm', function (): void {
    Prompt::fake([Key::SPACE, "\n", "\n"]); // SPACE selects, Enter submits, Enter confirms

    $ui              = new InteractiveUI();
    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.2.3', '1.3.0');

    \expect($ui->ask([$outdatedPackage]))->toBe(['vendor/pkg' => '1.3.0']);
});

\it('returns empty array when user declines the confirmation', function (): void {
    Prompt::fake([Key::SPACE, "\n", 'n', "\n"]); // SPACE selects, Enter submits, n declines, Enter confirms

    $ui              = new InteractiveUI();
    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.2.3', '1.3.0');

    \expect($ui->ask([$outdatedPackage]))->toBe([]);
});

\it('returns empty array after Ctrl+C cancels the prompt', function (): void {
    Prompt::fake([Key::SPACE, Key::CTRL_C]);

    $ui              = new InteractiveUI();
    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.2.3', '1.3.0');

    \expect($ui->ask([$outdatedPackage]))->toBe([]);
});

\it('confirms a question with Enter, defaulting to yes', function (): void {
    Prompt::fake(["\n"]);

    \expect((new InteractiveUI())->isConfirmed('Run this update?'))->toBeTrue();
    Prompt::assertOutputContains('Run this update?');
});

\it('declines a question with n', function (): void {
    Prompt::fake(['n', "\n"]);

    \expect((new InteractiveUI())->isConfirmed('Run this update?'))->toBeFalse();
});

\it('throws when a question is cancelled with Ctrl+C, so the caller can restore its files', function (): void {
    Prompt::fake([Key::CTRL_C]);

    \expect(static fn (): bool => (new InteractiveUI())->isConfirmed('Run this update?'))
        ->toThrow(UpgradeCancelledException::class, 'Update cancelled.')
    ;
});

\it('leaves Ctrl+C in later prompts as it was after a cancelled question', function (): void {
    Prompt::fake([Key::CTRL_C]);

    try {
        (new InteractiveUI())->isConfirmed('Run this update?');
    } catch (UpgradeCancelledException) {
        // expected
    }

    Prompt::fake([Key::SPACE, Key::CTRL_C]);

    \expect((new InteractiveUI())->ask([\outdatedPackageWithMinor('vendor/pkg', '1.2.3', '1.3.0')]))->toBe([]);
});
