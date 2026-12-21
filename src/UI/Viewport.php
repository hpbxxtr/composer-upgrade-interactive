<?php

declare(strict_types=1);

namespace Hpbxxtr\UpgradeInteractive\UI;

use function array_reverse;
use function array_slice;
use function array_sum;
use function count;
use function max;
use function min;

/**
 * The slice of a list that fits into the terminal rows it gets.
 *
 * Steady by design: the slice only moves when the focused line would leave it,
 * and then just far enough to bring it back, the way a scrolling list in an editor
 * behaves. Lines are measured in terminal rows, so a line that wraps counts twice.
 *
 * @internal
 */
final readonly class Viewport
{
    /**
     * @param int $start - first visible line
     * @param int $end   - line after the last visible one
     */
    private function __construct(
        public int $start,
        public int $end,
    ) {}

    /**
     * @param list<int> $heights - terminal rows each line takes
     * @param int       $focus   - line that must stay visible (the cursor)
     * @param int       $context - earlier line to keep visible with the focus while both fit, e.g. the row a picker belongs to
     * @param int       $rows    - terminal rows available; fewer than one counts as one
     * @param int       $offset  - first visible line of the previous frame
     */
    public static function fit(array $heights, int $focus, int $context, int $rows, int $offset): self
    {
        $count = count($heights);

        if ($count === 0) {
            return new self(0, 0);
        }

        $rows  = max(1, $rows);
        $start = max(0, min($offset, $count - 1));

        if ($focus < $start) {
            $start = $focus;
        }

        if ($context < $start && self::rowsBetween($heights, $context, $focus) <= $rows) {
            $start = $context;
        }

        // Scroll down only as far as needed to bring the focus into view.
        $start = max($start, self::earliestStartShowing($heights, $focus, $rows));

        // Near the end of the list, show earlier lines instead of leaving rows unused.
        $start = min($start, self::earliestStartShowing($heights, $count - 1, $rows));

        return new self($start, self::endFrom($heights, $start, $rows));
    }

    /**
     * Rows taken by the lines $from to $to, both included.
     *
     * @param list<int> $heights
     */
    private static function rowsBetween(array $heights, int $from, int $to): int
    {
        return array_sum(array_slice($heights, $from, $to - $from + 1));
    }

    /**
     * The earliest first line that still leaves $line on screen; $line itself when it alone is too tall.
     *
     * @param list<int> $heights
     */
    private static function earliestStartShowing(array $heights, int $line, int $rows): int
    {
        $start = $line;
        $used  = 0;

        foreach (array_reverse(array_slice($heights, 0, $line + 1), true) as $index => $height) {
            if ($used + $height > $rows) {
                break;
            }

            $used += $height;
            $start = $index;
        }

        return $start;
    }

    /**
     * The line after the last one that still fits below $start; at least one line is shown.
     *
     * @param list<int> $heights
     */
    private static function endFrom(array $heights, int $start, int $rows): int
    {
        $end  = $start;
        $used = 0;

        foreach (array_slice($heights, $start, preserve_keys: true) as $index => $height) {
            if ($used + $height > $rows) {
                break;
            }

            $used += $height;
            $end = $index + 1;
        }

        return max($end, $start + 1);
    }
}
