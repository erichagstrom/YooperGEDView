<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use RuntimeException;

/**
 * A text that was to be saved as a record does not start as one: with a 0, an ID between @ signs and a tag.
 */
final class NotARecord extends RuntimeException {}
