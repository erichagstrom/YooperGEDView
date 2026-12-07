<?php

declare(strict_types=1);

namespace YooperGEDView\Privacy;

/**
 * Who is asking to be shown something of a tree, as far as the privacy rules care: the person signed in, or
 * the made-up user a download is made "as". The inherited rules worked this out for themselves, each in its
 * first lines, from constants or from the session.
 */
final readonly class Viewer
{
    /**
     * Tells one viewer from another, for what is remembered about a record: an answer given to one is not
     * an answer for the next.
     */
    public string $key;

    /**
     * @param int    $treeId            the tree that is asked about
     * @param string $name              the user's name; empty for a visitor
     * @param int    $accessLevel       the level the settings are compared with: lower sees more
     * @param bool   $treeAdministrator whether the user administers this tree, or the site
     * @param bool   $mayAccess         whether the user was given access to this tree as a member
     * @param string $ownRecord         the ID of the person in the tree who is this user; empty if none
     */
    public function __construct(
        public int $treeId,
        public string $name,
        public int $accessLevel,
        public bool $treeAdministrator,
        public bool $mayAccess,
        public string $ownRecord,
    ) {
        $this->key = implode("\0", [$treeId, $name, $accessLevel, (int) $treeAdministrator, (int) $mayAccess, $ownRecord]);
    }
}
