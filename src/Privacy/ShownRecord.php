<?php

declare(strict_types=1);

namespace YooperGEDView\Privacy;

/**
 * A record as one viewer is given it, and what was held back.
 */
final readonly class ShownRecord
{
    /**
     * @param string      $text     the record, without what the viewer is not shown
     * @param string      $id       the record's ID; empty if what was handed over is no record
     * @param string|null $heldBack the facts that were left out of a record that is itself shown, so that
     *                              they can be put back when the viewer saves a change to it; null where
     *                              facts were not looked at one by one
     */
    public function __construct(
        public string $text,
        public string $id = '',
        public ?string $heldBack = null,
    ) {}
}
