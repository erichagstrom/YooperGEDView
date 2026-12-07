<?php

declare(strict_types=1);

namespace YooperGEDView\Http;

/**
 * Whoever asks for a page, as far as it decides what they may ask for: signed in or not, and what they may
 * do in the tree the request is for.
 */
final readonly class Asker
{
    public function __construct(
        private bool $signedIn,
        private bool $editor,
        private bool $accepter,
        private bool $treeAdministrator,
        private bool $siteAdministrator,
    ) {}

    /** Whether they have what the need asks for. Someone who is not signed in has nothing but what anyone has. */
    public function meets(Need $need): bool
    {
        if ($need === Need::Anyone) {
            return true;
        }
        if (!$this->signedIn) {
            return false;
        }

        return match ($need) {
            Need::SignedIn => true,
            Need::Editor => $this->editor || $this->accepter || $this->treeAdministrator || $this->siteAdministrator,
            Need::Accepter => $this->accepter || $this->treeAdministrator || $this->siteAdministrator,
            Need::TreeAdministrator => $this->treeAdministrator || $this->siteAdministrator,
            Need::SiteAdministrator => $this->siteAdministrator,
        };
    }
}
