<?php

declare(strict_types=1);

namespace YooperGEDView\Checks;

/**
 * One thing in a tree that looks like a mistake: which check found it, on which record, and what goes with it.
 */
final readonly class Finding
{
    /**
     * @param string $check  one of ConsistencyChecks::CHECKS
     * @param string $record the id of the person or family it is about
     * @param string $other  the id of the other record involved (a parent, a family, a second person), or the
     *                       kind of event for an event in the future; '' when there is none
     * @param int    $number what the check measured: days, years or a count, as the check defines; 0 when nothing
     */
    public function __construct(
        public string $check,
        public string $record,
        public string $other = '',
        public int $number = 0,
    ) {}
}
