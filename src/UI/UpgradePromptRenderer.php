<?php

declare(strict_types=1);

namespace Hpbxxtr\UpgradeInteractive\UI;

use DateTimeImmutable;
use Hpbxxtr\UpgradeInteractive\Core\RelativeTime;
use Hpbxxtr\UpgradeInteractive\Core\Str;
use Hpbxxtr\UpgradeInteractive\Resolver\Age\AgeGate;
use Hpbxxtr\UpgradeInteractive\Resolver\Age\ReleaseAgePolicy;
use Hpbxxtr\UpgradeInteractive\Resolver\BumpType;
use Hpbxxtr\UpgradeInteractive\Resolver\Compatibility\ConflictReason;
use Hpbxxtr\UpgradeInteractive\Resolver\OutdatedPackage;
use Hpbxxtr\UpgradeInteractive\Resolver\Url\ComposeUrlResolver;
use Hpbxxtr\UpgradeInteractive\Resolver\VersionTarget;
use Laravel\Prompts\Prompt;
use Laravel\Prompts\Themes\Default\Renderer;

use function array_filter;
use function array_map;
use function array_slice;
use function array_sum;
use function count;
use function in_array;
use function intdiv;
use function max;
use function min;
use function range;
use function sprintf;

/**
 * @internal
 */
final class UpgradePromptRenderer extends Renderer
{
    private const int CONFLICT_FOOTER_MAX = 5;

    /** Footer label column width — the longest label ("compare"/"release"/"min age"). */
    private const int FOOTER_LABEL_WIDTH = 7;

    private const string AGE_INPUT_HINT = 'type a duration (7d · 2w · 3m · 1y) · enter apply · esc cancel · ctrl+u clear · empty = off';

    private readonly AnsiFormatter $ansiFormatter;

    public function __construct(Prompt $prompt)
    {
        parent::__construct($prompt);
        $this->ansiFormatter = new AnsiFormatter();
    }

    public function __invoke(UpgradePrompt $upgradePrompt): string
    {
        if ($upgradePrompt->state === 'submit') {
            $this->line("  " . $this->ansiFormatter->submitCheck() . " Done");

            return (string) $this;
        }

        $entries = $upgradePrompt->entries;

        ['maxName' => $maxName, 'maxFrom' => $maxFrom, 'colW' => $colW] = $this->computeWidths($entries);

        $firstDevIdx = $this->findFirstDevIndex($entries);
        $hasProd     = $firstDevIdx !== 0;
        $hasDev      = $firstDevIdx !== -1;

        $sep    = $this->ansiFormatter->separator();
        $indent = '  ';

        $namePad = Str::repeat(' ', 4 + $maxName);
        $fromPad = Str::repeat(' ', $maxFrom);
        $hdrCols = Str::join($sep, array_map(
            fn (BumpType $bumpType): string => $this->ansiFormatter->visPad($this->ansiFormatter->columnHeader($bumpType->value), $colW + 2),
            BumpType::cases(),
        ));

        $activeEntry = $entries[$upgradePrompt->activeRow] ?? null;

        if ($activeEntry === null) {
            return (string) $this;
        }

        $activeBumps = $activeEntry->availableBumps();
        $focusedBump = $activeBumps !== []
            ? ($activeBumps[min($upgradePrompt->activeCol, count($activeBumps) - 1)] ?? null)
            : null;

        // Label + column headers
        $headLines = [
            $indent . $this->ansiFormatter->promptLabel($upgradePrompt->label),
            $namePad . $indent . $fromPad . $sep . $hdrCols,
        ];

        $totalWidth = $this->ansiFormatter->visLen($namePad . $indent . $fromPad . $sep . $hdrCols);
        $prodLabel  = $hasProd ? $this->sectionLabel('require', $totalWidth) : null;
        $devLabel   = $hasDev ? $this->sectionLabel('require-dev', $totalWidth) : null;

        // Package list: package rows and picker versions are items; section labels and spacing are not.
        /** @var list<string> $listLines */
        $listLines = [];
        /** @var list<bool> $itemLineFlags */
        $itemLineFlags  = [];
        $focusLine   = 0;
        $contextLine = 0;

        foreach ($entries as $i => $entry) {
            if ($i === 0 && $prodLabel !== null) {
                $listLines[]  = $prodLabel;
                $itemLineFlags[] = false;
            }

            if ($i === $firstDevIdx) {
                if ($i > 0) {
                    $listLines[]  = '';
                    $itemLineFlags[] = false;
                }

                $listLines[]  = $devLabel;
                $itemLineFlags[] = false;
            }

            if ($i === $upgradePrompt->activeRow) {
                $focusLine   = count($listLines);
                $contextLine = $focusLine;
            }

            $listLines[]  = $this->renderRow($upgradePrompt, $entry, $i, $maxName, $maxFrom, $colW);
            $itemLineFlags[] = true;

            if ($upgradePrompt->isPickerActive && $i === $upgradePrompt->activeRow) {
                $pickerLines = $this->renderPickerTable($upgradePrompt);

                if ($pickerLines !== []) {
                    // The picker table starts with its column headers; the cursor sits on a version row below.
                    $focusLine = count($listLines) + 1 + $upgradePrompt->pickerRow;
                }

                foreach ($pickerLines as $pickerIdx => $pickerLine) {
                    $listLines[]  = $pickerLine;
                    $itemLineFlags[] = $pickerIdx > 0;
                }
            }
        }

        // Footer: compare/release URLs, release age, abandonment notice, conflict lines
        $footerBump   = $upgradePrompt->isPickerActive ? $upgradePrompt->pickerBumpType : $focusedBump;
        $footerTarget = $this->resolveFooterTarget($upgradePrompt, $activeEntry, $focusedBump);
        $footerLines  = $this->buildAgeInputLines($upgradePrompt, $indent);

        foreach ($this->buildUrlLines($activeEntry, $footerBump, $footerTarget, $indent) as $urlLine) {
            $footerLines[] = $urlLine;
        }

        $hoveredTarget = $footerTarget;

        if (!$hoveredTarget instanceof VersionTarget && !$upgradePrompt->isPickerActive && $focusedBump !== null) {
            $hoveredTarget = $activeEntry->target($focusedBump);
        }

        $hoveredVersionRaw = $hoveredTarget instanceof VersionTarget ? $hoveredTarget->versionRaw : '';

        $ageLine = $this->buildAgeLine($upgradePrompt, $hoveredTarget, $indent);

        if ($ageLine !== null) {
            $footerLines[] = $ageLine;
        }

        $abandonedLine = $this->buildAbandonedLine($activeEntry, $indent);

        if ($abandonedLine !== null) {
            $footerLines[] = $abandonedLine;
        }

        if ($upgradePrompt->blockedReason !== null) {
            $footerLines[] = $indent . $this->ansiFormatter->warning('! ' . $upgradePrompt->blockedReason);
        }

        foreach ($this->collectConflictLines($upgradePrompt, $activeEntry, $hoveredVersionRaw, $indent) as $conflictLine) {
            $footerLines[] = $conflictLine;
        }

        $footLines = $footerLines !== [] ? ['', ...$footerLines] : [];

        // Help
        $footLines[] = '';
        $footLines[] = $indent . $this->ansiFormatter->dim($this->helpText($upgradePrompt));

        $visibleListLines = $this->fitList(
            $upgradePrompt,
            $listLines,
            $itemLineFlags,
            $focusLine,
            $contextLine,
            [...$headLines, ...$footLines],
            $indent,
        );

        foreach ([...$headLines, ...$visibleListLines, ...$footLines] as $line) {
            $this->line($line);
        }

        return (string) $this;
    }

    /**
     * The list lines that fit between the fixed head and foot. When the list is taller
     * than that space, a steady slice around the cursor between two "↑ N more" /
     * "↓ N more" lines, so the frame never outgrows the terminal: laravel/prompts
     * would otherwise cut the top off and keep only the bottom of the frame on screen.
     *
     * @param list<string> $listLines
     * @param list<bool>   $itemLineFlags  - whether each list line is a package row or picker version
     * @param list<string> $pinnedLines - head and foot lines, always shown
     *
     * @return list<string>
     */
    private function fitList(
        UpgradePrompt $upgradePrompt,
        array $listLines,
        array $itemLineFlags,
        int $focusLine,
        int $contextLine,
        array $pinnedLines,
        string $indent,
    ): array {
        $terminal = UpgradePrompt::terminal();
        $cols     = max(1, $terminal->cols());
        $heights  = array_map(fn (string $line): int => $this->rowsOf($line, $cols), $listLines);

        // laravel/prompts writes up to two blank lines above the frame and leaves the cursor on the row below it.
        $rows = $terminal->lines()
            - max(2 - $upgradePrompt->newLinesWritten(), 0)
            - 1
            - array_sum(array_map(fn (string $line): int => $this->rowsOf($line, $cols), $pinnedLines));

        if (array_sum($heights) <= $rows) {
            $upgradePrompt->listOffset = 0;

            return $listLines;
        }

        $viewport                  = Viewport::fit($heights, $focusLine, $contextLine, $rows - 2, $upgradePrompt->listOffset);
        $upgradePrompt->listOffset = $viewport->start;

        $hiddenAbove = count(array_filter(array_slice($itemLineFlags, 0, $viewport->start)));
        $hiddenBelow = count(array_filter(array_slice($itemLineFlags, $viewport->end)));

        return [
            $this->scrollMarker('↑', $hiddenAbove, $indent),
            ...array_slice($listLines, $viewport->start, $viewport->end - $viewport->start),
            $this->scrollMarker('↓', $hiddenBelow, $indent),
        ];
    }

    /**
     * "↑ 4 more" above or "↓ 12 more" below the visible slice; blank when nothing is hidden on that side.
     */
    private function scrollMarker(string $arrow, int $hiddenItems, string $indent): string
    {
        return $hiddenItems > 0 ? $indent . $this->ansiFormatter->dim($arrow . ' ' . $hiddenItems . ' more') : '';
    }

    /**
     * Terminal rows a line takes, counting the rows it wraps onto.
     */
    private function rowsOf(string $line, int $cols): int
    {
        return max(1, intdiv($this->ansiFormatter->visLen($line) + $cols - 1, $cols));
    }

    private function renderRow(
        UpgradePrompt $upgradePrompt,
        OutdatedPackage $outdatedPackage,
        int $rowIdx,
        int $maxName,
        int $maxFrom,
        int $colW,
    ): string {
        $isActive    = $rowIdx === $upgradePrompt->activeRow;
        $selectedK   = $upgradePrompt->selections[$outdatedPackage->name] ?? null;
        $activeBumps = $isActive ? $outdatedPackage->availableBumps() : [];
        $focusedBump = ($isActive && $activeBumps !== [])
            ? ($activeBumps[min($upgradePrompt->activeCol, count($activeBumps) - 1)] ?? null)
            : null;

        $cursor = $this->ansiFormatter->cursor($isActive);
        $check  = $selectedK !== null
            ? $this->ansiFormatter->selectedMark($selectedK->column)
            : $this->ansiFormatter->unselectedMark();

        $label   = $this->nameLabel($outdatedPackage);
        $nameStr = $this->ansiFormatter->bold($outdatedPackage->name)
            . ($outdatedPackage->abandonedBy !== null ? '  ' . $this->ansiFormatter->abandonedIcon() : '')
            . Str::repeat(' ', max(0, $maxName - Str::length($label)));
        $fromStr = $this->ansiFormatter->dim(Str::padRight($outdatedPackage->current, $maxFrom));

        $sep = $this->ansiFormatter->separator();

        if ($isActive && $upgradePrompt->isLoading) {
            return sprintf('%s %s %s  %s%s%s', $cursor, $check, $nameStr, $fromStr, $sep, $this->ansiFormatter->loading());
        }

        if ($isActive && $upgradePrompt->isPickerActive && $upgradePrompt->pickerBumpType instanceof BumpType) {
            $pickerLabel = $this->ansiFormatter->pickerExpandLabel($upgradePrompt->pickerBumpType);

            return sprintf('%s %s %s  %s%s%s', $cursor, $check, $nameStr, $fromStr, $sep, $pickerLabel);
        }

        $cols = Str::join($sep, array_map(
            function (BumpType $bumpType) use ($upgradePrompt, $outdatedPackage, $focusedBump, $selectedK, $colW): string {
                $target = $outdatedPackage->target($bumpType);

                if (!$target instanceof VersionTarget) {
                    return $this->ansiFormatter->visPad('  ' . $this->ansiFormatter->dim('–'), $colW + 2);
                }

                $isFocused  = $bumpType === $focusedBump;
                $isSelected = $bumpType === $selectedK?->column;
                $displayed  = $selectedK !== null && $selectedK->column === $bumpType
                    ? $selectedK->target
                    : $target;
                $isCompatible  = $upgradePrompt->conflictMap->isCompatible($outdatedPackage->name, $displayed->versionRaw);
                $isAgeBlocked  = !$upgradePrompt->releaseAgePolicy->isEligible($displayed);

                return $this->ansiFormatter->visPad(
                    $this->ansiFormatter->versionCell($isFocused, $isSelected, $isCompatible, $displayed->version, $bumpType, $isAgeBlocked),
                    $colW + 2,
                );
            },
            BumpType::cases(),
        ));

        return sprintf('%s %s %s  %s%s%s', $cursor, $check, $nameStr, $fromStr, $sep, $cols);
    }

    /** @return list<string> */
    private function renderPickerTable(UpgradePrompt $upgradePrompt): array
    {
        $columns = $upgradePrompt->pickerColumns;

        if ($columns === []) {
            return [];
        }

        $indent = '        ';
        $sep    = ' ' . $this->ansiFormatter->dim('|') . ' ';

        $lastColIdx   = count($columns) - 1;
        $latestSuffix = $this->ansiFormatter->dim('  (latest)');
        $latestLen    = Str::length('  (latest)');

        /** @var list<int> $colWidths */
        $colWidths = [];

        foreach ($columns as $cIdx => $col) {
            $headerLen = Str::length('── ' . $col->label . ' ──');
            $maxVerLen = 0;

            foreach ($col->versions as $v) {
                $len = Str::length($v->version);

                if ($len > $maxVerLen) {
                    $maxVerLen = $len;
                }
            }

            $cellWidth = 2 + $maxVerLen;

            if ($cIdx === $lastColIdx && isset($col->versions[0])) {
                $cellWidth = max($cellWidth, 2 + Str::length($col->versions[0]->version) + $latestLen);
            }

            $colWidths[] = max($headerLen, $cellWidth);
        }

        $headers = [];

        foreach ($columns as $cIdx => $col) {
            $headers[] = $this->ansiFormatter->visPad($this->ansiFormatter->dim('── ' . $col->label . ' ──'), $colWidths[$cIdx] ?? 0);
        }

        $lines   = [$indent . Str::join($sep, $headers)];
        $maxRows = max(array_map(static fn (PickerColumn $pickerColumn): int => count($pickerColumn->versions), $columns));

        foreach (range(0, $maxRows - 1) as $rowIdx) {
            $cells = [];

            foreach ($columns as $cIdx => $col) {
                $colWidth = $colWidths[$cIdx] ?? 0;
                $version  = $col->versions[$rowIdx] ?? null;

                if (!$version instanceof VersionTarget) {
                    $cells[] = Str::repeat(' ', $colWidth);

                    continue;
                }

                $isCursor     = $cIdx === $upgradePrompt->pickerCol && $rowIdx === $upgradePrompt->pickerRow;
                $suffix       = ($cIdx === $lastColIdx && $rowIdx === 0) ? $latestSuffix : '';
                $isCompatible = $upgradePrompt->pickerVersionCompatibility[$version->versionRaw] ?? true;
                $isAgeBlocked = !$upgradePrompt->releaseAgePolicy->isEligible($version);

                $cells[] = $this->ansiFormatter->visPad(
                    $this->ansiFormatter->pickerRow($isCursor, $isCompatible, $version->version, $suffix, $isAgeBlocked),
                    $colWidth,
                );
            }

            $lines[] = $indent . Str::join($sep, $cells);
        }

        return $lines;
    }

    /**
     * Footer note about the hovered target's release date, e.g.
     * "age      released 3 days ago · blocked by min age 7d".
     */
    private function buildAgeLine(UpgradePrompt $upgradePrompt, ?VersionTarget $versionTarget, string $indent): ?string
    {
        if (!$versionTarget instanceof VersionTarget) {
            return null;
        }

        $policy      = $upgradePrompt->releaseAgePolicy;
        $releaseDate = $versionTarget->releaseDate;

        if (!$releaseDate instanceof DateTimeImmutable && !$policy->isEnabled()) {
            return null;
        }

        $gate      = $policy->blockingGate($versionTarget);
        $isBlocked = $gate instanceof AgeGate;
        $text      = $releaseDate instanceof DateTimeImmutable
            ? 'released ' . RelativeTime::describe($releaseDate, $policy->now())
            : 'release date unknown';

        $text .= match ($gate) {
            AgeGate::MinAge   => ' · blocked by min age ' . $policy->label(),
            AgeGate::Cooldown => ' · blocked by composer cooldown ' . $policy->cooldownLabel(),
            null              => '',
        };

        return $indent . $this->ansiFormatter->visPad('', 5)
            . $indent . $this->footerLabel('age')
            . $indent . $this->ansiFormatter->ageNote($text, $isBlocked);
    }

    private function sectionLabel(string $label, int $totalWidth): string
    {
        $dashes = Str::repeat('─', max(0, $totalWidth - Str::length($label) - 7));

        return $this->ansiFormatter->dim(sprintf('  ─── %s %s', $label, $dashes));
    }

    private function nameLabel(OutdatedPackage $outdatedPackage): string
    {
        return $outdatedPackage->abandonedBy !== null
            ? $outdatedPackage->name . '  ⚠'
            : $outdatedPackage->name;
    }

    /**
     * @param list<OutdatedPackage> $entries
     * @return array{maxName: int, maxFrom: int, colW: int}
     */
    private function computeWidths(array $entries): array
    {
        $nameLengths = array_map(fn (OutdatedPackage $outdatedPackage): int => Str::length($this->nameLabel($outdatedPackage)), $entries);
        $fromLengths = array_map(static fn (OutdatedPackage $outdatedPackage): int => Str::length($outdatedPackage->current), $entries);
        $colWidths   = array_map(
            static fn (OutdatedPackage $outdatedPackage): int => max(
                0,
                $outdatedPackage->patch instanceof VersionTarget ? Str::length($outdatedPackage->patch->version) : 0,
                $outdatedPackage->minor instanceof VersionTarget ? Str::length($outdatedPackage->minor->version) : 0,
                $outdatedPackage->major instanceof VersionTarget ? Str::length($outdatedPackage->major->version) : 0,
            ),
            $entries,
        );

        return [
            'maxName' => max(0, ...$nameLengths),
            'maxFrom' => max(0, ...$fromLengths),
            'colW'    => max(5, ...$colWidths),
        ];
    }

    /**
     * @param list<OutdatedPackage> $entries
     */
    private function findFirstDevIndex(array $entries): int
    {
        foreach ($entries as $i => $entry) {
            if ($entry->isDev) {
                return $i;
            }
        }

        return -1;
    }

    private function resolveFooterTarget(
        UpgradePrompt $upgradePrompt,
        OutdatedPackage $outdatedPackage,
        ?BumpType $bumpType,
    ): ?VersionTarget {
        if ($upgradePrompt->isPickerActive) {
            $cursorCol = $upgradePrompt->pickerColumns[$upgradePrompt->pickerCol] ?? null;

            return $cursorCol instanceof PickerColumn
                ? ($cursorCol->versions[$upgradePrompt->pickerRow] ?? null)
                : null;
        }

        $selection = $upgradePrompt->selections[$outdatedPackage->name] ?? null;

        return ($selection !== null && $selection->column === $bumpType)
            ? $selection->target
            : null;
    }

    /**
     * Builds the compare/release URL lines for the footer.
     *
     * @return list<string>
     */
    private function buildUrlLines(
        OutdatedPackage $outdatedPackage,
        ?BumpType $bumpType,
        ?VersionTarget $versionTarget,
        string $indent,
    ): array {
        $lines = [];

        if ($bumpType instanceof BumpType) {
            $urls = (new ComposeUrlResolver($outdatedPackage))->resolve($bumpType, $versionTarget);

            if ($urls->compareUrl !== null) {
                $lines[] = $indent . $this->ansiFormatter->bumpColor($bumpType, $this->ansiFormatter->visPad($bumpType->value, 5))
                    . $indent . $this->footerLabel('compare')
                    . $indent . $this->ansiFormatter->footerLink($urls->compareUrl);
            }

            if ($urls->releaseUrl !== null) {
                $lines[] = $indent . $this->ansiFormatter->bumpColor($bumpType, $this->ansiFormatter->visPad('', 5))
                    . $indent . $this->footerLabel('release')
                    . $indent . $this->ansiFormatter->footerLink($urls->releaseUrl);
            }
        }

        return $lines;
    }

    private function helpText(UpgradePrompt $upgradePrompt): string
    {
        if ($upgradePrompt->isAgeInputActive) {
            return self::AGE_INPUT_HINT;
        }

        return ($upgradePrompt->isPickerActive
            ? '↑↓ navigate · ←→ column · space select · esc close'
            : '↑↓ navigate · ←→ column · space select · v versions · enter confirm')
            . ' · a min age (' . $this->ageGateSummary($upgradePrompt->releaseAgePolicy) . ')';
    }

    /**
     * "7d", or "7d · cooldown 1d 12h" when Composer's cooldown applies as well.
     */
    private function ageGateSummary(ReleaseAgePolicy $releaseAgePolicy): string
    {
        $cooldownLabel = $releaseAgePolicy->cooldownLabel();

        return $releaseAgePolicy->label() . ($cooldownLabel !== null ? ' · cooldown ' . $cooldownLabel : '');
    }

    /**
     * The age input field, plus its parser error when the typed value is invalid;
     * empty while the field is closed.
     *
     * @return list<string>
     */
    private function buildAgeInputLines(UpgradePrompt $upgradePrompt, string $indent): array
    {
        if (!$upgradePrompt->isAgeInputActive) {
            return [];
        }

        $lines = [
            $indent . $this->ansiFormatter->visPad('', 5)
                . $indent . $this->footerLabel('min age')
                . $indent . $this->ansiFormatter->inputField($upgradePrompt->ageInput),
        ];

        // The hint lives on the help line; only the parser error needs to sit next to the field.
        if ($upgradePrompt->ageInputError !== null) {
            $lines[] = $indent . $this->ansiFormatter->visPad('', 5) . $indent
                . $this->ansiFormatter->visPad('', self::FOOTER_LABEL_WIDTH) . $indent
                . $this->ansiFormatter->warning('! ' . $upgradePrompt->ageInputError);
        }

        return $lines;
    }

    /**
     * Abandonment notice, rendered below the age line; null when the package is not abandoned.
     */
    private function buildAbandonedLine(OutdatedPackage $outdatedPackage, string $indent): ?string
    {
        if ($outdatedPackage->abandonedBy === null) {
            return null;
        }

        $notice = $outdatedPackage->abandonedBy !== ''
            ? '⚠ abandoned · use ' . $outdatedPackage->abandonedBy . ' instead'
            : '⚠ abandoned';

        return $indent . $this->ansiFormatter->warning($notice);
    }

    /**
     * Footer label padded to a fixed width so every footer value starts in the same column.
     */
    private function footerLabel(string $label): string
    {
        return $this->ansiFormatter->visPad($this->ansiFormatter->footerLabel($label), self::FOOTER_LABEL_WIDTH);
    }

    /**
     * Collects all conflict footer lines via two phases:
     *   Phase 1 — static conflicts for other selected packages (active entry excluded).
     *   Phase 2 — hover conflicts for the hovered version of the active entry.
     * Deduplicates across phases and caps output at CONFLICT_FOOTER_MAX lines.
     *
     * @return list<string>
     */
    private function collectConflictLines(
        UpgradePrompt $upgradePrompt,
        OutdatedPackage $outdatedPackage,
        string $hoveredVersionRaw,
        string $indent,
    ): array {
        /** @var list<string> $lines */
        $lines = [];
        /** @var array<string, true> $seen */
        $seen = [];

        $updatableNames = array_map(
            static fn (OutdatedPackage $outdatedPackage): string => $outdatedPackage->name,
            $upgradePrompt->entries,
        );

        // Phase 1: conflicts for selected packages other than the active entry,
        // filtered to exclude any conflict that mentions the active entry.
        foreach ($upgradePrompt->selections as $selectionKey => $selection) {
            $selPkgName = (string) $selectionKey;

            if ($selection === null) {
                continue;
            }

            if ($selPkgName === $outdatedPackage->name) {
                continue;
            }

            foreach ($upgradePrompt->conflictMap->conflictsFor($selPkgName, $selection->target->versionRaw) as $reason) {
                if ($reason->dependentPackage === $outdatedPackage->name) {
                    continue;
                }

                if ($reason->requiredPackage === $outdatedPackage->name) {
                    continue;
                }

                $line = $this->formatConflictLine($reason, $selPkgName, $updatableNames, $indent);

                if (!isset($seen[$line])) {
                    $seen[$line] = true;
                    $lines[]     = $line;
                }
            }
        }

        // Phase 2: conflicts for the hovered version of the active entry.
        if ($hoveredVersionRaw !== '') {
            foreach ($upgradePrompt->conflictMap->conflictsFor($outdatedPackage->name, $hoveredVersionRaw) as $reason) {
                $line = $this->formatConflictLine($reason, $outdatedPackage->name, $updatableNames, $indent);

                if (!isset($seen[$line])) {
                    $seen[$line] = true;
                    $lines[]     = $line;
                }
            }
        }

        $overflowCount = count($lines) - self::CONFLICT_FOOTER_MAX;

        if ($overflowCount > 0) {
            $lines   = array_slice($lines, 0, self::CONFLICT_FOOTER_MAX);
            $lines[] = $indent . $this->ansiFormatter->dim(
                '… and ' . $overflowCount . ' more conflict' . ($overflowCount > 1 ? 's' : ''),
            );
        }

        return $lines;
    }

    /**
     * Format a single conflict footer line, adapting the suffix to whether the conflict involves
     * an installed-only package (as opposed to a cross-selection conflict).
     *
     * @param list<string> $updatableNames - package names that appear in the outdated-packages list
     */
    private function formatConflictLine(
        ConflictReason $conflictReason,
        string $forPackage,
        array $updatableNames,
        string $indent,
    ): string {
        $base = '! ' . $conflictReason->format();

        if (!$conflictReason->isInstalled) {
            // Case 1: cross-selection conflict (both packages are user selections)
            return $indent . $this->ansiFormatter->warning($base . ' — selected: ' . $conflictReason->selectedVersion);
        }

        if ($conflictReason->dependentPackage === $forPackage) {
            // Case 2: forward — candidate requires a dep that is installed-only
            $isDepUpdatable = in_array($conflictReason->requiredPackage, $updatableNames, true);
            $suffix         = $isDepUpdatable
                ? ' — installed: ' . $conflictReason->selectedVersion . ' (update available)'
                : ' — installed: ' . $conflictReason->selectedVersion;

            return $indent . $this->ansiFormatter->warning($base . $suffix);
        }

        // Case 3: backward — an installed package requires the candidate at a conflicting constraint
        $isDependentUpdatable = in_array($conflictReason->dependentPackage, $updatableNames, true);
        $suffix               = $isDependentUpdatable
            ? ' — installed, update available'
            : ' — installed, no update available';

        return $indent . $this->ansiFormatter->warning($base . $suffix);
    }
}
