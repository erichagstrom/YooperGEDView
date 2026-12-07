<?php

declare(strict_types=1);

namespace YooperGEDView\Console;

use RuntimeException;

/**
 * A check ran and found something. The message is its report, for the standard output; the command ends with
 * the status that says something was found.
 */
final class ProblemsFound extends RuntimeException {}
