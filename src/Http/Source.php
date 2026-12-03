<?php

declare(strict_types=1);

namespace YooperGEDView\Http;

/**
 * Where in a request a value is looked for.
 */
enum Source
{
    /** The address, after the question mark. */
    case Query;

    /** The fields of a form sent by POST. */
    case Form;

    case Cookie;

    /**
     * The form's field if it was sent, else the address. For the inherited pages that never decided which:
     * new code names one of the two. A cookie is never looked at.
     */
    case FormOrQuery;
}
