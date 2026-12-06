<?php

declare(strict_types=1);

namespace YooperGEDView\Security;

use Closure;

/**
 * Who may change what belongs to a user or to a tree: a news item, a favourite, a message, the layout of a
 * home page. Each is kept under one name, which is a user's name or a tree's. The inherited pages took the
 * number of the thing from the request and never asked whose it was.
 */
final readonly class Ownership
{
    /**
     * @param string $userName the signed-in user's name, '' for a visitor
     * @param Closure(string): ?bool $administersTree whether that user administers the tree of this name;
     *                                                null when there is no such tree
     */
    public function __construct(private string $userName, private Closure $administersTree) {}

    /**
     * A tree's things are its administrators'; a user's things are that user's. A name that is a tree's is
     * taken as the tree's, whoever else is called the same.
     */
    public function mayChange(string $owner): bool
    {
        if ($owner === '' || $this->userName === '') {
            return false;
        }
        $administers = ($this->administersTree)($owner);
        if ($administers !== null) {
            return $administers;
        }

        return $owner === $this->userName;
    }
}
