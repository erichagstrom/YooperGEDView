<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use RuntimeException;

/**
 * A tree's settings, stored or in a file left by PhpGedView, are not a set of tree settings.
 */
final class UnreadableTreeSettings extends RuntimeException {}
