<?php

declare(strict_types=1);

namespace YooperGEDView\Http;

/**
 * What a page needs of whoever asks for it, at the least. Each need includes the ones before it: a tree's
 * administrator may do what an editor may, and a site's administrator what a tree's may.
 */
enum Need: int
{
    /** Open to a visitor, as far as the tree's own settings leave it open. */
    case Anyone = 0;

    /** A user who has signed in, whatever they may do in the tree. */
    case SignedIn = 1;

    /** A user who may change the tree's records. */
    case Editor = 2;

    /** A user who may accept or refuse what editors changed. */
    case Accepter = 3;

    /** An administrator of the tree the request is for. */
    case TreeAdministrator = 4;

    /** An administrator of the whole site. */
    case SiteAdministrator = 5;

    /** Whether someone who meets this need meets the other one as well. */
    public function covers(self $other): bool
    {
        return $this->value >= $other->value;
    }
}
