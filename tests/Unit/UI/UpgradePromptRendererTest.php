<?php

declare(strict_types=1);
use Hpbxxtr\UpgradeInteractive\Core\Duration;
use Hpbxxtr\UpgradeInteractive\Resolver\Age\CooldownPolicy;
use Hpbxxtr\UpgradeInteractive\Resolver\Age\ReleaseAgePolicy;
use Hpbxxtr\UpgradeInteractive\Resolver\Compatibility\ConflictMap;
use Hpbxxtr\UpgradeInteractive\Resolver\Compatibility\ConflictReason;
use Hpbxxtr\UpgradeInteractive\Resolver\OutdatedPackage;
use Hpbxxtr\UpgradeInteractive\Resolver\VersionTarget;
use Hpbxxtr\UpgradeInteractive\UI\UpgradePrompt;
use Hpbxxtr\UpgradeInteractive\UI\UpgradePromptRenderer;
use Laravel\Prompts\Prompt;

afterEach(function (): void {
    \Mockery::close();
});

function stripAnsi(string $s): string
{
    $s = (string) preg_replace('/\e\[[0-9;]*m/', '', $s);            // SGR color codes
    return (string) preg_replace('/\x1b\]8;;[^\x1b]*\x1b\\\\/', '', $s); // OSC 8 hyperlinks
}

function renderPrompt(UpgradePrompt $upgradePrompt): string
{
    $renderer = new UpgradePromptRenderer($upgradePrompt);

    return $renderer($upgradePrompt);
}

// ---------------------------------------------------------------------------
// Submit state
// ---------------------------------------------------------------------------

\it('renders "Done" checkmark in submit state', function (): void {
    Prompt::fake(["\n"]);

    $prompt = new UpgradePrompt([\outdatedPackageWithMinor()]);
    $prompt->prompt();

    $output = \renderPrompt($prompt);

    \expect(\stripAnsi($output))->toContain('Done');
});

// ---------------------------------------------------------------------------
// Normal rendering
// ---------------------------------------------------------------------------

\it('renders the package name', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage    = \outdatedPackageWithMinor('vendor/mypkg', '1.2.3', '1.3.0');
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    // After submit the renderer only shows "Done". Test pre-submit state.
    $prompt->state  = 'initial';
    $prompt->activeRow = 0;
    $output = \renderPrompt($prompt);

    \expect(\stripAnsi($output))->toContain('vendor/mypkg');
});

\it('renders the current version', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage    = \outdatedPackageWithMinor('vendor/pkg', '1.2.3', '1.3.0');
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state = 'initial';
    $output = \renderPrompt($prompt);

    \expect(\stripAnsi($output))->toContain('1.2.3');
});

\it('renders the target version', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage    = \outdatedPackageWithMinor('vendor/pkg', '1.2.3', '1.3.0');
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state = 'initial';
    $output = \renderPrompt($prompt);

    \expect(\stripAnsi($output))->toContain('1.3.0');
});

\it('renders bump type column headers', function (): void {
    Prompt::fake(["\n"]);

    $prompt = new UpgradePrompt([\outdatedPackageWithMinor()]);
    $prompt->prompt();

    $prompt->state = 'initial';
    $output = \renderPrompt($prompt);
    $stripped = \stripAnsi($output);

    \expect($stripped)->toContain('patch')
        ->and($stripped)->toContain('minor')
        ->and($stripped)->toContain('major')
    ;
});

\it('renders the default label', function (): void {
    Prompt::fake(["\n"]);

    $prompt = new UpgradePrompt([\outdatedPackageWithMinor()]);
    $prompt->prompt();

    $prompt->state = 'initial';
    $output = \renderPrompt($prompt);

    \expect(\stripAnsi($output))->toContain('Select versions to update');
});

\it('renders a custom label', function (): void {
    Prompt::fake(["\n"]);

    $prompt = new UpgradePrompt([\outdatedPackageWithMinor()], label: 'Choose updates');
    $prompt->prompt();

    $prompt->state = 'initial';
    $output = \renderPrompt($prompt);

    \expect(\stripAnsi($output))->toContain('Choose updates');
});

// ---------------------------------------------------------------------------
// Abandonment notice
// ---------------------------------------------------------------------------

\it('includes the abandonment warning for abandoned packages', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackage(
        name: 'vendor/dead',
        current: '1.0.0',
        minor: VersionTarget::fromRaw('1.1.0'),
        abandonedBy: 'vendor/replacement',
    );
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state = 'initial';
    $output = \renderPrompt($prompt);

    \expect(\stripAnsi($output))->toContain('abandoned');
});

\it('includes the replacement package name in the notice', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackage(
        name: 'vendor/dead',
        current: '1.0.0',
        minor: VersionTarget::fromRaw('1.1.0'),
        abandonedBy: 'vendor/replacement',
    );
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state = 'initial';
    $output = \renderPrompt($prompt);

    \expect(\stripAnsi($output))->toContain('vendor/replacement');
});

\it('renders abandonment notice without a replacement when abandonedBy is empty string', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackage(name: 'vendor/dead', current: '1.0.0', minor: VersionTarget::fromRaw('1.1.0'), abandonedBy: '');
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state = 'initial';
    $output = \renderPrompt($prompt);

    \expect(\stripAnsi($output))->toContain('abandoned');
});

// ---------------------------------------------------------------------------
// Section labels (require / require-dev)
// ---------------------------------------------------------------------------

\it('shows require section label for prod packages', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage   = \outdatedPackageWithMinor('vendor/prod', isDev: false);
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state = 'initial';
    $output = \renderPrompt($prompt);

    \expect(\stripAnsi($output))->toContain('require');
});

\it('shows require-dev section label when dev packages are present', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/prod', isDev: false);
    $dev  = \outdatedPackageWithMinor('vendor/dev', isDev: true);

    $prompt = new UpgradePrompt([$outdatedPackage, $dev]);
    $prompt->prompt();

    $prompt->state = 'initial';
    $output = \renderPrompt($prompt);

    \expect(\stripAnsi($output))->toContain('require-dev');
});

// ---------------------------------------------------------------------------
// Footer URLs (compare / release links)
// ---------------------------------------------------------------------------

\it('shows compare URL in footer for the focused bump', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackage(
        name: 'vendor/pkg',
        current: '1.0.0',
        minor: VersionTarget::fromRaw('1.1.0'),
        repoUrl: 'https://github.com/vendor/pkg',
    );
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state = 'initial';
    $output = \renderPrompt($prompt);

    \expect(\stripAnsi($output))->toContain('compare');
});

// ---------------------------------------------------------------------------
// Early return when activeRow is out of bounds (activeEntry === null)
// ---------------------------------------------------------------------------

\it('returns empty output when activeRow points beyond the entries list', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage    = \outdatedPackageWithMinor();
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    // Force activeRow past the end, then render in non-submit state
    $prompt->state     = 'initial';
    $prompt->activeRow = 999;

    $output = \renderPrompt($prompt);

    // Renderer returns early — output contains no package info
    \expect(\stripAnsi($output))->not->toContain('vendor/pkg');
});

// ---------------------------------------------------------------------------
// Output is a string
// ---------------------------------------------------------------------------

\it('__invoke returns a string', function (): void {
    Prompt::fake(["\n"]);

    $prompt = new UpgradePrompt([\outdatedPackageWithMinor()]);
    $prompt->prompt();

    \expect(\renderPrompt($prompt))->toBeString();
});

// ---------------------------------------------------------------------------
// Inline picker rendering
// ---------------------------------------------------------------------------

\it('renders picker header row (bump label + triangle) when picker is active', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.2.3', '1.3.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state          = 'initial';
    $prompt->isPickerActive = true;
    $prompt->pickerBumpType = \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor;
    $prompt->pickerColumns  = [new \Hpbxxtr\UpgradeInteractive\UI\PickerColumn('1.3.x', [VersionTarget::fromRaw('1.3.1'), VersionTarget::fromRaw('1.3.0')])];
    $prompt->pickerCol      = 0;
    $prompt->pickerRow      = 0;

    $output   = \renderPrompt($prompt);
    $stripped = \stripAnsi($output);

    \expect($stripped)->toContain('minor ▾');
});

\it('renders version list rows when picker is active', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.2.3', '1.3.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state          = 'initial';
    $prompt->isPickerActive = true;
    $prompt->pickerBumpType = \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor;
    $prompt->pickerColumns  = [new \Hpbxxtr\UpgradeInteractive\UI\PickerColumn('1.3.x', [VersionTarget::fromRaw('1.3.1'), VersionTarget::fromRaw('1.3.0')])];
    $prompt->pickerCol      = 0;
    $prompt->pickerRow      = 0;

    $output   = \renderPrompt($prompt);
    $stripped = \stripAnsi($output);

    \expect($stripped)->toContain('1.3.1')
        ->and($stripped)->toContain('1.3.0')
        ->and($stripped)->toContain('(latest)')
    ;
});

\it('renders column headers when picker is active', function (): void {
    Prompt::fake(["\n"]);

    $pkg = new OutdatedPackage(
        name: 'vendor/pkg',
        current: '1.2.0',
        currentRaw: '1.2.0',
        patch: null,
        minor: VersionTarget::fromRaw('1.4.0'),
        major: null,
        isDev: false,
        repoUrl: '',
    );
    $prompt = new UpgradePrompt([$pkg]);
    $prompt->prompt();

    $prompt->state          = 'initial';
    $prompt->isPickerActive = true;
    $prompt->pickerBumpType = \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor;
    $prompt->pickerColumns  = [
        new \Hpbxxtr\UpgradeInteractive\UI\PickerColumn('1.3.x', [VersionTarget::fromRaw('1.3.5')]),
        new \Hpbxxtr\UpgradeInteractive\UI\PickerColumn('1.4.x', [VersionTarget::fromRaw('1.4.0')]),
    ];
    $prompt->pickerCol      = 1;
    $prompt->pickerRow      = 0;

    $output   = \renderPrompt($prompt);
    $stripped = \stripAnsi($output);

    \expect($stripped)->toContain('1.4.x')
        ->and($stripped)->toContain('1.3.x')
    ;
});

\it('renders picker help line instead of normal help when picker is active', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor();
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state          = 'initial';
    $prompt->isPickerActive = true;
    $prompt->pickerBumpType = \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor;
    $prompt->pickerColumns  = [new \Hpbxxtr\UpgradeInteractive\UI\PickerColumn('1.3.x', [VersionTarget::fromRaw('1.3.0')])];
    $prompt->pickerCol      = 0;
    $prompt->pickerRow      = 0;

    $output   = \renderPrompt($prompt);
    $stripped = \stripAnsi($output);

    \expect($stripped)->toContain('navigate')
        ->and($stripped)->toContain('←→ column')
        ->and($stripped)->toContain('esc close')
        ->and($stripped)->not->toContain('v versions')
    ;
});

\it('renders normal help line with v versions hint when picker is not active', function (): void {
    Prompt::fake(["\n"]);

    $prompt = new UpgradePrompt([\outdatedPackageWithMinor()]);
    $prompt->prompt();

    $prompt->state = 'initial';
    $output        = \renderPrompt($prompt);
    $stripped      = \stripAnsi($output);

    \expect($stripped)->toContain('v versions');
});

// ---------------------------------------------------------------------------
// Picker-selected version shows in the main row cell
// ---------------------------------------------------------------------------

\it('cell shows the picker-selected version instead of the default target', function (): void {
    Prompt::fake(["\n"]);

    // Package has minor target 1.3.2, but user picked 1.3.1 via the picker
    $versionTarget = VersionTarget::fromRaw('1.3.1');
    $outdatedPackage      = \outdatedPackageWithMinor('vendor/pkg', '1.2.3', '1.3.2');
    $prompt   = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state                    = 'initial';
    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        $versionTarget,
    );

    $output   = \renderPrompt($prompt);
    $stripped = \stripAnsi($output);

    \expect($stripped)->toContain('1.3.1') // selected version in cell
        ->and($stripped)->toContain('1.2.3...1.3.1') // footer compare URL uses selected version
        ->and($stripped)->not->toContain('1.2.3...1.3.2') // not the default target
    ;
});

// ---------------------------------------------------------------------------
// Footer updates while navigating the picker
// ---------------------------------------------------------------------------

\it('footer compare URL reflects the picker cursor version while picker is active', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage    = \outdatedPackage(name: 'vendor/pkg', current: '1.2.3', minor: VersionTarget::fromRaw('1.3.5'));
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state          = 'initial';
    $prompt->isPickerActive = true;
    $prompt->pickerBumpType = \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor;
    $prompt->pickerColumns  = [new \Hpbxxtr\UpgradeInteractive\UI\PickerColumn('1.3.x', [VersionTarget::fromRaw('1.3.5'), VersionTarget::fromRaw('1.3.2')])];
    $prompt->pickerCol      = 0;
    $prompt->pickerRow      = 1; // cursor on 1.3.2

    $output   = \renderPrompt($prompt);
    $stripped = \stripAnsi($output);

    \expect($stripped)->toContain('1.2.3...1.3.2') // compare URL uses cursor version
        ->and($stripped)->not->toContain('1.2.3...1.3.5') // not the default target
    ;
});

\it('pads shorter columns with empty cells when column heights differ', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage    = \outdatedPackageWithMinor();
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state          = 'initial';
    $prompt->isPickerActive = true;
    $prompt->pickerBumpType = \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor;
    // col 0 has 1 version, col 1 has 2 — row 1 of col 0 is empty (padding branch)
    $prompt->pickerColumns  = [
        new \Hpbxxtr\UpgradeInteractive\UI\PickerColumn('1.3.x', [VersionTarget::fromRaw('1.3.5')]),
        new \Hpbxxtr\UpgradeInteractive\UI\PickerColumn('1.4.x', [VersionTarget::fromRaw('1.4.1'), VersionTarget::fromRaw('1.4.0')]),
    ];
    $prompt->pickerCol = 1;
    $prompt->pickerRow = 0;

    $output   = \renderPrompt($prompt);
    $stripped = \stripAnsi($output);

    \expect($stripped)->toContain('1.3.x')
        ->and($stripped)->toContain('1.4.x')
        ->and($stripped)->toContain('1.4.1')
        ->and($stripped)->toContain('1.4.0')
    ;
});

// ---------------------------------------------------------------------------
// Compatibility: ! markers in main grid
// ---------------------------------------------------------------------------

\it('renders ! marker on an incompatible (unselected, unfocused) bump column', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '1.3.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state = 'initial';
    // Mark 1.3.0 as conflicting
    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => ['1.3.0' => [new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep', '^1.0', '2.0.0')]],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('◯!')
        ->and($output)->not->toContain('◯ 1.3.0')
    ;
});

\it('renders normal circle on a compatible (unselected, unfocused) bump column', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '1.3.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state       = 'initial';
    $prompt->conflictMap = ConflictMap::empty();

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('◯ 1.3.0')
        ->and($output)->not->toContain('! 1.3.0')
    ;
});

\it('renders ! marker on a selected but conflicting bump column', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '1.3.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state      = 'initial';
    $prompt->activeRow  = 0;
    $prompt->activeCol  = 99; // not focused on minor

    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('1.3.0'),
    );

    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => ['1.3.0' => [new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep', '^1.0', '2.0.0')]],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    // Selected + conflicting → "◉!1.3.0" (not "◉ 1.3.0")
    \expect($output)->toContain('◉!')
        ->and($output)->not->toContain('◉ 1.3.0')
    ;
});

// ---------------------------------------------------------------------------
// Compatibility: ! markers in picker
// ---------------------------------------------------------------------------

\it('renders ! on an incompatible version in the picker (not cursor)', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor();
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state          = 'initial';
    $prompt->isPickerActive = true;
    $prompt->pickerBumpType = \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor;
    $prompt->pickerColumns  = [
        new \Hpbxxtr\UpgradeInteractive\UI\PickerColumn('1.3.x', [
            VersionTarget::fromRaw('1.3.1'),
            VersionTarget::fromRaw('1.3.0'),
        ]),
    ];
    $prompt->pickerCol = 0;
    $prompt->pickerRow = 0; // cursor on 1.3.1

    // 1.3.0 is incompatible
    $prompt->pickerVersionCompatibility = ['1.3.1' => true, '1.3.0' => false];

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('!1.3.0');
});

\it('renders ! on an incompatible version in the picker when it is the cursor', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor();
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state          = 'initial';
    $prompt->isPickerActive = true;
    $prompt->pickerBumpType = \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor;
    $prompt->pickerColumns  = [
        new \Hpbxxtr\UpgradeInteractive\UI\PickerColumn('1.3.x', [VersionTarget::fromRaw('1.3.0')]),
    ];
    $prompt->pickerCol = 0;
    $prompt->pickerRow = 0; // cursor on 1.3.0

    // cursor version is incompatible
    $prompt->pickerVersionCompatibility = ['1.3.0' => false];

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('▸ !1.3.0')
    ;
});

\it('renders picker without ! when all versions are compatible', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor();
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state          = 'initial';
    $prompt->isPickerActive = true;
    $prompt->pickerBumpType = \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor;
    $prompt->pickerColumns  = [
        new \Hpbxxtr\UpgradeInteractive\UI\PickerColumn('1.3.x', [VersionTarget::fromRaw('1.3.0')]),
    ];
    $prompt->pickerCol = 0;
    $prompt->pickerRow = 0;

    $prompt->pickerVersionCompatibility = ['1.3.0' => true];

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->not->toContain('!');
});

// ---------------------------------------------------------------------------
// Compatibility: conflict footer lines
// ---------------------------------------------------------------------------

\it('renders conflict footer line when active selection has conflicts', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '1.3.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;

    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('1.3.0'),
    );

    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => ['1.3.0' => [new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep', '^1.0', '2.0.0')]],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('! vendor/pkg 1.3.0 requires vendor/dep ^1.0 — selected: 2.0.0');
});

\it('renders conflict footer line when hovering an incompatible version without a selection', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '1.3.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;
    // No selection — just hovering the minor column (only available bump, so activeCol 0 → minor)

    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => ['1.3.0' => [new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep', '^1.0', '2.0.0')]],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('! vendor/pkg 1.3.0 requires vendor/dep ^1.0 — selected: 2.0.0');
});

// ---------------------------------------------------------------------------
// Compatibility: selected-but-not-focused column rendering (lines 299, 301)
// ---------------------------------------------------------------------------

\it('renders ◉! on a selected-but-not-focused incompatible bump column', function (): void {
    Prompt::fake(["\n"]);

    // Package has both minor and major bumps so the two columns are different
    $outdatedPackage = \outdatedPackage(
        name: 'vendor/pkg',
        current: '1.0.0',
        minor: VersionTarget::fromRaw('1.3.0'),
        major: VersionTarget::fromRaw('2.0.0'),
    );
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;
    $prompt->activeCol = 1; // focused on major (index 1 of [minor, major])

    // Selection is on minor
    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('1.3.0'),
    );

    // Minor version 1.3.0 is conflicting
    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => ['1.3.0' => [new ConflictReason('vendor/other', '1.5.0', 'vendor/dep', '^1.0', '2.0.0')]],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    // Minor column: selected + not focused + incompatible → ◉! (line 299)
    \expect($output)->toContain('◉!')
        ->and($output)->not->toContain('◉ 1.3.0')
    ;
});

\it('renders ◉ (space) on a selected-but-not-focused compatible bump column', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackage(
        name: 'vendor/pkg',
        current: '1.0.0',
        minor: VersionTarget::fromRaw('1.3.0'),
        major: VersionTarget::fromRaw('2.0.0'),
    );
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;
    $prompt->activeCol = 1; // focused on major

    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('1.3.0'),
    );

    $prompt->conflictMap = ConflictMap::empty(); // no conflicts

    $output = \stripAnsi(\renderPrompt($prompt));

    // Minor column: selected + not focused + compatible → ◉ 1.3.0 (line 301)
    \expect($output)->toContain('◉ 1.3.0')
        ->and($output)->not->toContain('◉!')
    ;
});

\it('does not render conflict footer when conflictMap is empty', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '1.3.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;

    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('1.3.0'),
    );

    $prompt->conflictMap = ConflictMap::empty();

    $output = \stripAnsi(\renderPrompt($prompt));

    // No conflict lines starting with "! vendor/"
    \expect($output)->not->toContain('! vendor/pkg 1.3.0 requires');
});

// ---------------------------------------------------------------------------
// Compatibility: static footer (phase 1) — selection conflicts always visible
// ---------------------------------------------------------------------------

\it('does not show selection conflict when cursor has moved to a different column of the same package', function (): void {
    Prompt::fake(["\n"]);

    // Package has both minor and major — selection on minor (conflicting), cursor on major
    $outdatedPackage = \outdatedPackage(
        name: 'vendor/pkg',
        current: '1.0.0',
        minor: VersionTarget::fromRaw('1.3.0'),
        major: VersionTarget::fromRaw('2.0.0'),
    );
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;
    $prompt->activeCol = 1; // cursor on major column

    // Selection is on minor with a conflict
    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('1.3.0'),
    );

    // Only minor (1.3.0) conflicts; major (2.0.0) has no conflicts
    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => ['1.3.0' => [new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep', '^1.0', '2.0.0')]],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    // Hover is on major (2.0.0) — no conflicts for that version, and selection conflicts
    // are not shown for the active entry (hover replaces selection).
    \expect($output)->not->toContain('! vendor/pkg 1.3.0 requires vendor/dep ^1.0 — selected: 2.0.0');
});

\it('renders conflict footer lines for all selected packages regardless of focused row', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/a', '1.0.0', '1.3.0');
    $pkgB = \outdatedPackageWithMinor('vendor/b', '2.0.0', '2.1.0');
    $prompt = new UpgradePrompt([$outdatedPackage, $pkgB]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0; // focused on vendor/a

    $prompt->selections['vendor/a'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('1.3.0'),
    );
    $prompt->selections['vendor/b'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('2.1.0'),
    );

    $prompt->conflictMap = new ConflictMap([
        'vendor/a' => ['1.3.0' => [new ConflictReason('vendor/a', '1.3.0', 'vendor/dep', '^1.0', '2.0.0')]],
        'vendor/b' => ['2.1.0' => [new ConflictReason('vendor/b', '2.1.0', 'vendor/dep', '^2.0', '3.0.0')]],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    // Both conflict lines must appear even though vendor/b is not the focused row
    \expect($output)->toContain('! vendor/a 1.3.0 requires vendor/dep ^1.0 — selected: 2.0.0')
        ->and($output)->toContain('! vendor/b 2.1.0 requires vendor/dep ^2.0 — selected: 3.0.0');
});

\it('renders each conflict exactly once when hovering the selected conflicting version', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '1.3.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;
    $prompt->activeCol = 0; // cursor on the minor column (same as selection)

    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('1.3.0'),
    );

    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => ['1.3.0' => [new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep', '^1.0', '2.0.0')]],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    // Phase 1 is skipped (active entry); phase 2 covers it — conflict line appears exactly once
    $conflictLine  = '! vendor/pkg 1.3.0 requires vendor/dep ^1.0 — selected: 2.0.0';
    $occurrences   = substr_count($output, $conflictLine);
    \expect($occurrences)->toBe(1);
});

\it('renders a cross-selection conflict exactly once when it appears in both packages conflict lists', function (): void {
    Prompt::fake(["\n"]);

    // vendor/a and vendor/b are both selected; cursor is on vendor/c (a third package).
    // The conflict between a and b is stored in both conflict-map entries — deduplication must
    // prevent the same line from appearing twice.
    $outdatedPackage = \outdatedPackageWithMinor('vendor/a', '1.0.0', '2.0.0');
    $pkgB = \outdatedPackageWithMinor('vendor/b', '1.0.0', '2.0.0');
    $pkgC = \outdatedPackageWithMinor('vendor/c', '1.0.0', '2.0.0');

    $prompt = new UpgradePrompt([$outdatedPackage, $pkgB, $pkgC]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 2; // cursor on vendor/c

    $prompt->selections['vendor/a'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('2.0.0'),
    );
    $prompt->selections['vendor/b'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('2.0.0'),
    );

    // Same logical conflict object appears in both a's and b's conflict-map entries
    $sharedConflict = new ConflictReason('vendor/a', '2.0.0', 'vendor/dep', '^1.0', '3.0.0');
    $prompt->conflictMap = new ConflictMap([
        'vendor/a' => ['2.0.0' => [$sharedConflict]],
        'vendor/b' => ['2.0.0' => [$sharedConflict]],
    ]);

    $output       = \stripAnsi(\renderPrompt($prompt));
    $conflictLine = '! vendor/a 2.0.0 requires vendor/dep ^1.0 — selected: 3.0.0';

    \expect(substr_count($output, $conflictLine))->toBe(1);
});

\it('shows only the hover conflict when hovering a different version than the active selection', function (): void {
    Prompt::fake(["\n"]);

    // Package has patch (1.0.1, selected + conflicting) and minor (1.3.0, hover + conflicting)
    $outdatedPackage = \outdatedPackage(
        name: 'vendor/pkg',
        current: '1.0.0',
        patch: VersionTarget::fromRaw('1.0.1'),
        minor: VersionTarget::fromRaw('1.3.0'),
    );
    $prompt = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;
    $prompt->activeCol = 1; // cursor on minor column (index 1 of [patch, minor])

    // Selection is on patch (conflicting)
    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Patch,
        VersionTarget::fromRaw('1.0.1'),
    );

    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => [
            '1.0.1' => [new ConflictReason('vendor/pkg', '1.0.1', 'vendor/dep', '^1.0', '2.0.0')],
            '1.3.0' => [new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep', '^1.0', '2.0.0')],
        ],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    // Hover (minor 1.3.0) replaces the selection (patch 1.0.1) for the active entry:
    // only the hovered version's conflict is shown in the footer.
    \expect($output)->toContain('! vendor/pkg 1.3.0 requires vendor/dep ^1.0 — selected: 2.0.0')
        ->and($output)->not->toContain('! vendor/pkg 1.0.1 requires vendor/dep ^1.0 — selected: 2.0.0');
});

// ---------------------------------------------------------------------------
// Compatibility: installed-package conflict footer formatting
// ---------------------------------------------------------------------------

\it('renders installed dep conflict with "installed: X" suffix when dep is not updatable', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '2.0.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;

    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('2.0.0'),
    );

    // Forward conflict: vendor/pkg 2.0.0 requires vendor/dep ^2.0 — installed at 1.5.0, NOT updatable
    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => [
            '2.0.0' => [new ConflictReason('vendor/pkg', '2.0.0', 'vendor/dep', '^2.0', '1.5.0', isInstalled: true)],
        ],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('! vendor/pkg 2.0.0 requires vendor/dep ^2.0 — installed: 1.5.0')
        ->and($output)->not->toContain('update available')
        ->and($output)->not->toContain('selected:');
});

\it('renders installed dep conflict with "(update available)" when dep is in the updatable list', function (): void {
    Prompt::fake(["\n"]);

    // Both vendor/pkg and vendor/dep are in the updatable list
    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '2.0.0');
    $depEntry = \outdatedPackageWithMinor('vendor/dep', '1.5.0', '2.0.0');
    $prompt   = new UpgradePrompt([$outdatedPackage, $depEntry]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;

    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('2.0.0'),
    );

    // Forward conflict: vendor/dep IS in entries (update available)
    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => [
            '2.0.0' => [new ConflictReason('vendor/pkg', '2.0.0', 'vendor/dep', '^2.0', '1.5.0', isInstalled: true)],
        ],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('! vendor/pkg 2.0.0 requires vendor/dep ^2.0 — installed: 1.5.0 (update available)');
});

\it('renders backward installed conflict with "no update available" when dependent is not updatable', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '2.0.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;

    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('2.0.0'),
    );

    // Backward conflict: vendor/locked (installed, NOT in entries) requires vendor/pkg ^1.0
    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => [
            '2.0.0' => [new ConflictReason('vendor/locked', '1.5.0', 'vendor/pkg', '^1.0', '2.0.0', isInstalled: true)],
        ],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('! vendor/locked 1.5.0 requires vendor/pkg ^1.0 — installed, no update available')
        ->and($output)->not->toContain('selected:');
});

\it('renders backward installed conflict with "update available" when dependent is in the updatable list', function (): void {
    Prompt::fake(["\n"]);

    // vendor/other is also in the updatable list (has an update available)
    $outdatedPackage   = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '2.0.0');
    $otherEntry = \outdatedPackageWithMinor('vendor/other', '1.5.0', '1.6.0');
    $prompt     = new UpgradePrompt([$outdatedPackage, $otherEntry]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;

    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('2.0.0'),
    );

    // Backward conflict: vendor/other (installed, IS in entries) requires vendor/pkg ^1.0
    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => [
            '2.0.0' => [new ConflictReason('vendor/other', '1.5.0', 'vendor/pkg', '^1.0', '2.0.0', isInstalled: true)],
        ],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('! vendor/other 1.5.0 requires vendor/pkg ^1.0 — installed, update available');
});

\it('caps conflict lines at 5 and appends overflow indicator when there are 6 conflicts', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '1.3.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;

    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('1.3.0'),
    );

    // 6 conflict reasons → 5 shown + overflow line
    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => [
            '1.3.0' => [
                new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep1', '^1.0', '2.0.0'),
                new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep2', '^1.0', '2.0.0'),
                new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep3', '^1.0', '2.0.0'),
                new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep4', '^1.0', '2.0.0'),
                new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep5', '^1.0', '2.0.0'),
                new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep6', '^1.0', '2.0.0'),
            ],
        ],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('vendor/dep5')
        ->and($output)->not->toContain('vendor/dep6')
        ->and($output)->toContain('… and 1 more conflict');
});

\it('shows all 5 conflict lines without overflow indicator when there are exactly 5 conflicts', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '1.3.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;

    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('1.3.0'),
    );

    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => [
            '1.3.0' => [
                new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep1', '^1.0', '2.0.0'),
                new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep2', '^1.0', '2.0.0'),
                new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep3', '^1.0', '2.0.0'),
                new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep4', '^1.0', '2.0.0'),
                new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep5', '^1.0', '2.0.0'),
            ],
        ],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('vendor/dep5')
        ->and($output)->not->toContain('more conflict');
});

// ---------------------------------------------------------------------------
// Compatibility: Phase 1 filter — conflicts that mention the active entry are suppressed
// ---------------------------------------------------------------------------

\it('Phase 1 suppresses a conflict whose dependentPackage is the active entry', function (): void {
    Prompt::fake(["\n"]);

    // vendor/a is active (row 0); vendor/b is selected.
    // vendor/b's conflict is a backward conflict: "vendor/a 1.3.0 requires vendor/b ^1.0 — selected: 2.1.0".
    // dependentPackage = 'vendor/a' === activeEntry.name → line 221 fires, conflict is filtered.
    $outdatedPackage = \outdatedPackageWithMinor('vendor/a', '1.0.0', '1.3.0');
    $pkgB            = \outdatedPackageWithMinor('vendor/b', '2.0.0', '2.1.0');
    $prompt          = new UpgradePrompt([$outdatedPackage, $pkgB]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;

    $prompt->selections['vendor/b'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('2.1.0'),
    );

    $prompt->conflictMap = new ConflictMap([
        'vendor/b' => ['2.1.0' => [new ConflictReason('vendor/a', '1.3.0', 'vendor/b', '^1.0', '2.1.0')]],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->not->toContain('! vendor/a 1.3.0 requires vendor/b');
});

\it('Phase 1 suppresses a conflict whose requiredPackage is the active entry', function (): void {
    Prompt::fake(["\n"]);

    // vendor/a is active (row 0); vendor/b is selected.
    // vendor/b's conflict is a forward conflict: "vendor/b 2.1.0 requires vendor/a ^1.0 — installed: 1.5.0".
    // requiredPackage = 'vendor/a' === activeEntry.name → line 224 fires, conflict is filtered.
    $outdatedPackage = \outdatedPackageWithMinor('vendor/a', '1.0.0', '1.3.0');
    $pkgB            = \outdatedPackageWithMinor('vendor/b', '2.0.0', '2.1.0');
    $prompt          = new UpgradePrompt([$outdatedPackage, $pkgB]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;

    $prompt->selections['vendor/b'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('2.1.0'),
    );

    $prompt->conflictMap = new ConflictMap([
        'vendor/b' => ['2.1.0' => [new ConflictReason('vendor/b', '2.1.0', 'vendor/a', '^1.0', '1.5.0', isInstalled: true)]],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->not->toContain('! vendor/b 2.1.0 requires vendor/a');
});

\it('cross-selection conflict still renders "selected: X" format when isInstalled is false', function (): void {
    Prompt::fake(["\n"]);

    $outdatedPackage = \outdatedPackageWithMinor('vendor/pkg', '1.0.0', '1.3.0');
    $prompt          = new UpgradePrompt([$outdatedPackage]);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = 0;

    $prompt->selections['vendor/pkg'] = new \Hpbxxtr\UpgradeInteractive\Resolver\VersionSelection(
        \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor,
        VersionTarget::fromRaw('1.3.0'),
    );

    // isInstalled defaults to false
    $prompt->conflictMap = new ConflictMap([
        'vendor/pkg' => ['1.3.0' => [new ConflictReason('vendor/pkg', '1.3.0', 'vendor/dep', '^1.0', '2.0.0')]],
    ]);

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect($output)->toContain('— selected: 2.0.0')
        ->and($output)->not->toContain('installed');
});

// ---------------------------------------------------------------------------
// Minimum release age
// ---------------------------------------------------------------------------

function agedPrompt(string $releaseDate, ?string $threshold, string $now = '2026-08-20 12:00:00', ?int $cooldownSeconds = null): UpgradePrompt
{
    $outdatedPackage = \outdatedPackage(
        name: 'vendor/pkg',
        current: '1.2.3',
        minor: VersionTarget::fromRaw('1.3.0', new DateTimeImmutable($releaseDate)),
    );

    $prompt = new UpgradePrompt(
        [$outdatedPackage],
        releaseAgePolicy: new ReleaseAgePolicy(
            $threshold === null ? null : Duration::parse($threshold),
            new DateTimeImmutable($now),
            CooldownPolicy::fromComposerConfig(\cooldownConfig($cooldownSeconds)),
        ),
    );
    $prompt->state = 'initial';

    return $prompt;
}

\it('marks the hovered target as blocked by the composer cooldown', function (): void {
    $output = \stripAnsi(\renderPrompt(\agedPrompt('2026-08-19 12:00:00', null, cooldownSeconds: 604800)));

    \expect($output)->toContain('blocked by composer cooldown 7d')
        ->and($output)->not->toContain('blocked by min age')
    ;
});

\it('names min age when it is the longer gate', function (): void {
    $output = \stripAnsi(\renderPrompt(\agedPrompt('2026-08-19 12:00:00', '2w', cooldownSeconds: 604800)));

    \expect($output)->toContain('blocked by min age 2w')
        ->and($output)->not->toContain('blocked by composer cooldown')
    ;
});

\it('shows the cooldown in the help line', function (): void {
    $output = \stripAnsi(\renderPrompt(\agedPrompt('2026-08-01 12:00:00', '7d', cooldownSeconds: 129600)));

    \expect($output)->toContain('a min age (7d · cooldown 1d 12h)');
});

\it('shows the current threshold in the help line', function (): void {
    $output = \stripAnsi(\renderPrompt(\agedPrompt('2026-08-01 12:00:00', '7d')));

    \expect($output)->toContain('a min age (7d)');
});

\it('shows "off" in the help line when no threshold is set', function (): void {
    $output = \stripAnsi(\renderPrompt(\agedPrompt('2026-08-01 12:00:00', null)));

    \expect($output)->toContain('a min age (off)');
});

\it('shows the release age of the hovered target', function (): void {
    $output = \stripAnsi(\renderPrompt(\agedPrompt('2026-08-15 12:00:00', '7d')));

    \expect($output)->toContain('released 5 days ago');
});

\it('marks the hovered target as blocked when it is too new', function (): void {
    $output = \stripAnsi(\renderPrompt(\agedPrompt('2026-08-19 12:00:00', '7d')));

    \expect($output)->toContain('blocked by min age 7d');
});

\it('does not mark an old enough target as blocked', function (): void {
    $output = \stripAnsi(\renderPrompt(\agedPrompt('2026-06-19 12:00:00', '7d')));

    \expect($output)->not->toContain('blocked by min age');
});

\it('marks a blocked version cell with the blocked glyph', function (): void {
    $output = \stripAnsi(\renderPrompt(\agedPrompt('2026-08-19 12:00:00', '7d')));

    \expect($output)->toContain('⊘ 1.3.0');
});

\it('reports an unknown release date while the gate is enabled', function (): void {
    $prompt = new UpgradePrompt(
        [\outdatedPackageWithMinor('vendor/pkg', '1.2.3', '1.3.0')],
        releaseAgePolicy: new ReleaseAgePolicy(Duration::parse('7d'), new DateTimeImmutable('2026-08-20 12:00:00')),
    );
    $prompt->state = 'initial';

    \expect(\stripAnsi(\renderPrompt($prompt)))->toContain('release date unknown');
});

\it('omits the age line when nothing is known and the gate is off', function (): void {
    $prompt = new UpgradePrompt([\outdatedPackageWithMinor('vendor/pkg', '1.2.3', '1.3.0')]);
    $prompt->state = 'initial';

    \expect(\stripAnsi(\renderPrompt($prompt)))->not->toContain('release date unknown');
});

\it('renders the refusal notice', function (): void {
    $upgradePrompt = \agedPrompt('2026-08-19 12:00:00', '7d');
    $upgradePrompt->blockedReason = 'vendor/pkg 1.3.0 is too new';

    \expect(\stripAnsi(\renderPrompt($upgradePrompt)))->toContain('! vendor/pkg 1.3.0 is too new');
});

// ---------------------------------------------------------------------------
// Footer alignment and ordering
// ---------------------------------------------------------------------------

/**
 * Column at which the value of a footer line starts, i.e. the offset of $needle
 * in the first stripped line containing $label.
 */
function footerValueColumn(string $output, string $label, string $needle): int
{
    foreach (explode(PHP_EOL, \stripAnsi($output)) as $line) {
        if (str_contains($line, $label) && str_contains($line, $needle)) {
            return (int) strpos($line, $needle);
        }
    }

    return -1;
}

\it('starts the age value in the same column as the compare value', function (): void {
    $outdatedPackage = \outdatedPackage(
        name: 'vendor/pkg',
        current: '1.2.3',
        minor: VersionTarget::fromRaw('1.3.0', new DateTimeImmutable('2026-08-05 12:00:00')),
        repoUrl: 'https://github.com/vendor/pkg',
    );

    $prompt = new UpgradePrompt(
        [$outdatedPackage],
        releaseAgePolicy: new ReleaseAgePolicy(Duration::parse('7d'), new DateTimeImmutable('2026-08-20 12:00:00')),
    );
    $prompt->state = 'initial';

    $output = \renderPrompt($prompt);

    $compareColumn = \footerValueColumn($output, 'compare', 'https');
    $ageColumn     = \footerValueColumn($output, 'age', 'released');

    \expect($compareColumn)->toBeGreaterThan(0)
        ->and($ageColumn)->toBe($compareColumn)
    ;
});

\it('renders the abandonment notice below the age line', function (): void {
    $outdatedPackage = \outdatedPackage(
        name: 'vendor/dead',
        current: '1.2.3',
        minor: VersionTarget::fromRaw('1.3.0', new DateTimeImmutable('2021-05-03 12:00:00')),
        abandonedBy: 'vendor/replacement',
    );

    $prompt = new UpgradePrompt(
        [$outdatedPackage],
        releaseAgePolicy: new ReleaseAgePolicy(Duration::parse('7d'), new DateTimeImmutable('2026-08-20 12:00:00')),
    );
    $prompt->state = 'initial';

    $output = \stripAnsi(\renderPrompt($prompt));

    \expect(strpos($output, 'released 5 years ago'))->toBeLessThan((int) strpos($output, '⚠ abandoned'));
});

// ---------------------------------------------------------------------------
// Age input field
// ---------------------------------------------------------------------------

function ageInputPrompt(string $value, ?string $error = null): UpgradePrompt
{
    $prompt = new UpgradePrompt(
        [\outdatedPackage(
            name: 'vendor/pkg',
            current: '1.2.3',
            minor: VersionTarget::fromRaw('1.3.0', new DateTimeImmutable('2026-08-05 12:00:00')),
        )],
        releaseAgePolicy: new ReleaseAgePolicy(Duration::parse('7d'), new DateTimeImmutable('2026-08-20 12:00:00')),
    );

    $prompt->state             = 'initial';
    $prompt->isAgeInputActive  = true;
    $prompt->ageInput          = $value;
    $prompt->ageInputError     = $error;

    return $prompt;
}

\it('renders the typed value in the age input field', function (): void {
    $output = \stripAnsi(\renderPrompt(\ageInputPrompt('2w')));

    \expect($output)->toContain('min age')
        ->and($output)->toContain('2w')
    ;
});

\it('aligns the age input field with the other footer values', function (): void {
    $output = \renderPrompt(\ageInputPrompt('2w'));

    \expect(\footerValueColumn($output, 'min age', '2w'))
        ->toBe(\footerValueColumn($output, 'compare', 'https'));
});

\it('shows the input hint while the field is valid', function (): void {
    $output = \stripAnsi(\renderPrompt(\ageInputPrompt('2w')));

    \expect($output)->toContain('enter apply')
        ->and($output)->toContain('esc cancel')
        ->and($output)->toContain('empty = off')
    ;
});

\it('shows the parser error instead of the hint', function (): void {
    $output = \stripAnsi(\renderPrompt(\ageInputPrompt('soon', 'Invalid duration "soon".')));

    \expect($output)->toContain('! Invalid duration "soon".');
});

\it('replaces the navigation help with the input hint while the field is open', function (): void {
    $output = \stripAnsi(\renderPrompt(\ageInputPrompt('2w')));

    \expect($output)->not->toContain('v versions')
        ->and($output)->not->toContain('a min age (7d)')
    ;
});

\it('omits the age input field while the field is closed', function (): void {
    $upgradePrompt = \ageInputPrompt('2w');
    $upgradePrompt->isAgeInputActive = false;

    // The help line still mentions "a min age (7d)", so assert on the field's cursor instead.
    \expect(\stripAnsi(\renderPrompt($upgradePrompt)))->not->toContain('▏');
});

// ---------------------------------------------------------------------------
// Viewport: the frame never outgrows the terminal
// ---------------------------------------------------------------------------

/**
 * A prompt over $count packages (vendor/pkg-00, vendor/pkg-01, …) on a terminal $lines rows high.
 */
function tallPrompt(int $count, int $lines, int $activeRow = 0): UpgradePrompt
{
    Prompt::fake(["\n"]);
    Prompt::terminal()->shouldReceive('lines')->andReturn($lines);

    $entries = array_map(
        static fn (int $i): OutdatedPackage => \outdatedPackageWithMinor(sprintf('vendor/pkg-%02d', $i)),
        range(0, $count - 1),
    );

    $prompt = new UpgradePrompt($entries);
    $prompt->prompt();

    $prompt->state     = 'initial';
    $prompt->activeRow = $activeRow;

    return $prompt;
}

/**
 * Rows the frame takes, counted the way laravel/prompts counts them before redrawing.
 */
function frameHeight(string $frame): int
{
    return count(explode(PHP_EOL, $frame));
}

/**
 * @return list<string> package names whose list row is on screen
 */
function visiblePackages(string $frame): array
{
    preg_match_all('/^(?!.*https?:).*?(vendor\/pkg-\d\d)/m', \stripAnsi($frame), $matches);

    return array_values(array_unique($matches[1]));
}

\it('keeps the frame within the terminal height when the list is taller', function (): void {
    $frame = \renderPrompt(\tallPrompt(40, 20));

    \expect(\frameHeight($frame))->toBeLessThanOrEqual(20)
        ->and(\visiblePackages($frame))->toContain('vendor/pkg-00')
        ->and(\visiblePackages($frame))->not->toContain('vendor/pkg-39')
    ;
});

\it('scrolls the list to the active row when it lies below the visible part', function (): void {
    $frame = \renderPrompt(\tallPrompt(40, 20, activeRow: 39));

    \expect(\frameHeight($frame))->toBeLessThanOrEqual(20)
        ->and(\visiblePackages($frame))->toContain('vendor/pkg-39')
        ->and(\visiblePackages($frame))->not->toContain('vendor/pkg-00')
    ;
});

\it('keeps the visible part steady while the cursor moves inside it', function (): void {
    $upgradePrompt = \tallPrompt(40, 20, activeRow: 39);
    \renderPrompt($upgradePrompt);

    $upgradePrompt->activeRow = 36;
    $frame             = \renderPrompt($upgradePrompt);

    \expect(\visiblePackages($frame))->toContain('vendor/pkg-39')
        ->and(\visiblePackages($frame))->toContain('vendor/pkg-36')
    ;
});

\it('counts the hidden packages above and below the visible part', function (): void {
    $frame   = \stripAnsi(\renderPrompt(\tallPrompt(40, 20, activeRow: 20)));
    $visible = \count(\visiblePackages($frame));

    \expect($frame)->toMatch('/↑ (\d+) more/')
        ->and($frame)->toMatch('/↓ (\d+) more/')
    ;

    preg_match('/↑ (\d+) more/', $frame, $above);
    preg_match('/↓ (\d+) more/', $frame, $below);

    \expect((int) $above[1] + $visible + (int) $below[1])->toBe(40);
});

\it('renders the whole list without scroll markers when it fits', function (): void {
    $frame = \stripAnsi(\renderPrompt(\tallPrompt(5, 24)));

    \expect(\visiblePackages($frame))->toHaveCount(5)
        ->and($frame)->not->toMatch('/[↑↓] \d+ more/')
    ;
});

\it('still renders the active row on a terminal too small for any context', function (): void {
    $frame = \renderPrompt(\tallPrompt(40, 6, activeRow: 20));

    \expect(\visiblePackages($frame))->toContain('vendor/pkg-20');
});

\it('keeps the picker cursor visible when the version list is taller than the terminal', function (): void {
    $upgradePrompt = \tallPrompt(3, 20, activeRow: 1);

    $versions = array_map(
        static fn (int $i): VersionTarget => VersionTarget::fromRaw('9.0.' . $i),
        range(29, 0, -1),
    );

    $upgradePrompt->isPickerActive = true;
    $upgradePrompt->pickerBumpType = \Hpbxxtr\UpgradeInteractive\Resolver\BumpType::Minor;
    $upgradePrompt->pickerColumns  = [new \Hpbxxtr\UpgradeInteractive\UI\PickerColumn('9.0.x', $versions)];
    $upgradePrompt->pickerCol      = 0;
    $upgradePrompt->pickerRow      = 29; // 9.0.0, the last version

    $frame = \renderPrompt($upgradePrompt);

    \expect(\frameHeight($frame))->toBeLessThanOrEqual(20)
        ->and(\stripAnsi($frame))->toMatch('/\b9\.0\.0\b/')
        ->and(\stripAnsi($frame))->not->toMatch('/\b9\.0\.29\b/')
    ;
});
