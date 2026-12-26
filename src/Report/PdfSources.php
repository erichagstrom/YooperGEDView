<?php

declare(strict_types=1);

namespace YooperGEDView\Report;

/**
 * What a report may hand to the library that writes its PDF file: fonts by their plain names, and pictures
 * and other files that are on this machine.
 *
 * The library takes an address wherever it takes a file name, fetches it, and follows where the answer sends
 * it. A font's name comes from the request and a picture's file from the family tree, so either could be
 * written to make the server fetch an address of the writer's choosing. Nothing a report prints is kept at
 * an address, so none is ever handed on.
 */
final class PdfSources
{
    /**
     * Whether this names an ordinary file on this machine. An address, a name with a scheme of any kind, and
     * the library's own marks for "the picture itself follows" (@) and "fetch without keeping" (*) do not.
     */
    public static function isLocalFile(string $file): bool
    {
        if ($file === '' || str_contains($file, "\0") || str_contains($file, '://')) {
            return false;
        }

        if (preg_match('/^(?:[@*]|\/\/|\\\\\\\\|[A-Za-z][A-Za-z0-9+.\-]+:)/', $file) === 1) {
            return false;
        }

        return is_file($file);
    }

    /**
     * The name of a font as the library may be given it: letters, digits and underscores, as its own fonts
     * are named. Anything else gives the name to use instead.
     */
    public static function fontFamily(string $family, string $instead): string
    {
        return preg_match('/^\w{1,40}\z/', $family) === 1 ? $family : $instead;
    }
}
