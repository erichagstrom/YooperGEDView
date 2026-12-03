<?php

declare(strict_types=1);

namespace YooperGEDView\Site;

use RuntimeException;

/**
 * A setting in the environment that the site cannot be run with. The message names the setting and says what
 * it must be; it never repeats the value, which may be a password or may be shown to a visitor.
 */
final class InvalidSiteSettings extends RuntimeException {}
