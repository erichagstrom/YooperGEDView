<?php

declare(strict_types=1);

namespace YooperGEDView\Privacy;

use RuntimeException;

/**
 * A tree's privacy settings, stored or in a file left by PhpGedView, are not a set of privacy settings.
 */
final class UnreadableSettings extends RuntimeException {}
