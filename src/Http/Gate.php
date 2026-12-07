<?php

declare(strict_types=1);

namespace YooperGEDView\Http;

/**
 * The check in front of every page: whether whoever asks has what the page needs (Access), and where they
 * are sent when they have not. It runs before the page's first line, so a page cannot forget it.
 */
final readonly class Gate
{
    public function __construct(private Access $access) {}

    /**
     * @param string $page  the page that was asked for, as Routes names it
     * @param string $query what followed "?" in the address, for the pages that bring the user back to it
     *
     * @return string|null the address to send them to instead of the page; null when the page is to run:
     *                     they have what it needs, or the page gives its own answer to someone who has not
     *
     * @throws \DomainException when no rule says who may ask for the page
     */
    public function sendsAway(string $page, Asker $asker, string $query): ?string
    {
        if ($asker->meets($this->access->need($page))) {
            return null;
        }

        return $this->access->sentTo($page, $query);
    }
}
