<?php

declare(strict_types=1);

namespace YooperGEDView\Security;

use InvalidArgumentException;

/**
 * Limits the messages that visitors who have not signed in can send. Such a visitor may write to a tree's
 * contact, and each message is mail in somebody's inbox, sent by the site under its own name. One address gets
 * a few an hour; all visitors together get a number a day, so that many addresses cannot do what one may not.
 */
final readonly class VisitorMessageLimit
{
    private const int HOUR = 3600;
    private const int DAY = 24 * 3600;

    public function __construct(
        private VisitorMessageRepository $messages,
        private int $maxPerAddressPerHour = 3,
        private int $maxFromAnyonePerDay = 20,
    ) {
        if ($maxPerAddressPerHour < 1 || $maxFromAnyonePerDay < 1) {
            throw new InvalidArgumentException('The limits must be at least one.');
        }
    }

    public function isReached(string $address, int $now): bool
    {
        return $this->messages->countFromAddress($address, $now - self::HOUR + 1) >= $this->maxPerAddressPerHour
            || $this->messages->countFromAnyone($now - self::DAY + 1) >= $this->maxFromAnyonePerDay;
    }

    /**
     * Counts a message that is about to be sent, and forgets those too old to count.
     */
    public function record(string $address, int $now): void
    {
        $this->messages->add($address, $now);
        $this->messages->deleteBefore($now - self::DAY + 1);
    }
}
