<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use RuntimeException;

/**
 * A record's rows cannot be written again as asked. The message says why, with IDs and tree numbers only.
 */
final class CannotReimport extends RuntimeException {}
