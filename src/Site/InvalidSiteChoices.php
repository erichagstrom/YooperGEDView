<?php

declare(strict_types=1);

namespace YooperGEDView\Site;

use RuntimeException;

/**
 * A choice for the site that cannot be used. The message names the choice and says what it must be.
 */
final class InvalidSiteChoices extends RuntimeException {}
