<?php

declare(strict_types=1);

namespace YooperGEDView\Privacy;

/**
 * The rights a GEDCOM export may be made with. An export can be made as somebody else would see the tree:
 * a visitor, a member, a tree's administrator, the site's. The inherited forms greyed out the choices above
 * the reader's own and the pages took whichever was sent, so a member could ask for an administrator's view
 * of living people.
 */
final readonly class ExportRights
{
    /**
     * @param bool $anyMember whether the reader sees the tree as any member of it does: signed in, given
     *                        access to it, and not limited to their close relatives
     */
    public function __construct(private bool $anyMember, private bool $treeAdministrator, private bool $siteAdministrator) {}

    /**
     * What is used for what was asked: never more than the reader's own.
     *
     * "none" applies no privacy at all in some of the export code, so it is the site administrator's alone;
     * anyone else who asks for it is given the most they may have. "user" is a member who is not limited to
     * close relatives, so a member who is limited cannot borrow it.
     */
    public function allowed(string $asked): string
    {
        $administersTree = $this->treeAdministrator || $this->siteAdministrator;

        return match ($asked) {
            'none' => $this->siteAdministrator ? 'none' : ($administersTree ? 'gedadmin' : ($this->anyMember ? 'user' : 'visitor')),
            'admin' => $this->siteAdministrator ? 'admin' : 'visitor',
            'gedadmin' => $administersTree ? 'gedadmin' : 'visitor',
            'user' => $administersTree || $this->anyMember ? 'user' : 'visitor',
            default => 'visitor',
        };
    }
}
