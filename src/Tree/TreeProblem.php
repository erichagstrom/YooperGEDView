<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * One thing in a tree's tables that does not fit, as TreeCheck finds it: IDs only.
 */
final readonly class TreeProblem
{
    /**
     * @param string $kind   one of the keys of TreeCheck::KINDS
     * @param int    $tree   the tree's number; 0 for pending edits whose tree is gone
     * @param string $record the ID of the record it is about (for a link, the record it is from)
     * @param string $other  the ID it points at, when it is a link; '' otherwise
     */
    public function __construct(
        public string $kind,
        public int $tree,
        public string $record,
        public string $other = '',
    ) {}
}
