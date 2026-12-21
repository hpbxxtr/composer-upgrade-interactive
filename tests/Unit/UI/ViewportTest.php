<?php

declare(strict_types=1);

use Hpbxxtr\UpgradeInteractive\UI\Viewport;

/**
 * @return list<int> one row per line
 */
function singleRows(int $count): array
{
    return array_fill(0, $count, 1);
}

\it('shows everything from the top when the focus fits on the first screen', function (): void {
    $viewport = Viewport::fit(\singleRows(20), focus: 3, context: 3, rows: 5, offset: 0);

    \expect([$viewport->start, $viewport->end])->toBe([0, 5]);
});

\it('scrolls down just far enough to bring the focus into view', function (): void {
    $viewport = Viewport::fit(\singleRows(20), focus: 9, context: 9, rows: 5, offset: 0);

    \expect([$viewport->start, $viewport->end])->toBe([5, 10]);
});

\it('scrolls up to the focus when it lies above the visible part', function (): void {
    $viewport = Viewport::fit(\singleRows(20), focus: 2, context: 2, rows: 5, offset: 10);

    \expect([$viewport->start, $viewport->end])->toBe([2, 7]);
});

\it('keeps the previous offset while the focus stays inside the visible part', function (): void {
    $viewport = Viewport::fit(\singleRows(20), focus: 12, context: 12, rows: 5, offset: 10);

    \expect([$viewport->start, $viewport->end])->toBe([10, 15]);
});

\it('pulls the start back up when the end of the list leaves rows unused', function (): void {
    $viewport = Viewport::fit(\singleRows(20), focus: 19, context: 19, rows: 5, offset: 18);

    \expect([$viewport->start, $viewport->end])->toBe([15, 20]);
});

\it('keeps the context line in view together with the focus when both fit', function (): void {
    $viewport = Viewport::fit(\singleRows(20), focus: 12, context: 9, rows: 5, offset: 15);

    \expect([$viewport->start, $viewport->end])->toBe([9, 14]);
});

\it('gives up the context line when it and the focus do not fit together', function (): void {
    $viewport = Viewport::fit(\singleRows(20), focus: 15, context: 2, rows: 5, offset: 0);

    \expect($viewport->start)->toBeGreaterThan(2)
        ->and($viewport->end)->toBe(16)
    ;
});

\it('counts lines that wrap over several terminal rows', function (): void {
    $viewport = Viewport::fit([1, 2, 2, 1, 1, 1], focus: 5, context: 5, rows: 4, offset: 0);

    \expect([$viewport->start, $viewport->end])->toBe([3, 6]);
});

\it('still shows the focus line when it alone is taller than the rows available', function (): void {
    $viewport = Viewport::fit([1, 1, 6, 1], focus: 2, context: 2, rows: 3, offset: 0);

    \expect([$viewport->start, $viewport->end])->toBe([2, 3]);
});

\it('treats fewer than one available row as one', function (): void {
    $viewport = Viewport::fit(\singleRows(10), focus: 4, context: 4, rows: 0, offset: 0);

    \expect([$viewport->start, $viewport->end])->toBe([4, 5]);
});

\it('clamps an offset past the end of a list that shrank', function (): void {
    $viewport = Viewport::fit(\singleRows(8), focus: 7, context: 7, rows: 5, offset: 30);

    \expect([$viewport->start, $viewport->end])->toBe([3, 8]);
});

\it('shows nothing for an empty list', function (): void {
    $viewport = Viewport::fit([], focus: 0, context: 0, rows: 5, offset: 3);

    \expect([$viewport->start, $viewport->end])->toBe([0, 0]);
});
