<?php

declare(strict_types=1);

namespace YooperGEDView\Upload;

/**
 * The files an upload puts in place, taken away again when the record that names them is not saved. A file on
 * disk is outside any transaction, so the upload saves the file first and the record after; what a failure
 * leaves behind must be harmless. Without this it was a file that no record named, kept for good, and the same
 * upload sent again was refused because the file already existed.
 *
 * Only a path that did not exist when it was expected is ever taken away, so a file that was there before the
 * upload is never touched. A relative path is remembered from the folder the page runs in, since a web server
 * may run the end of a request in another.
 */
final class PlacedFiles
{
    /** @var array<string, true> */
    private array $expected = [];

    private bool $kept = false;

    /**
     * Remembers each of these paths that does not exist yet: the upload is about to make it.
     */
    public function expect(string ...$paths): void
    {
        $folder = getcwd();
        foreach ($paths as $path) {
            if ($path === '' || file_exists($path)) {
                continue;
            }
            if ($folder !== false && preg_match('~^(/|[A-Za-z]:[\\\\/])~', $path) !== 1) {
                $path = $folder . '/' . $path;
            }
            $this->expected[$path] = true;
        }
    }

    /**
     * The record that names the files was saved: they stay.
     */
    public function keep(): void
    {
        $this->kept = true;
    }

    /**
     * Takes away each expected file that exists now, unless keep() was called.
     *
     * @return list<string> the paths taken away
     */
    public function removeUnlessKept(): array
    {
        if ($this->kept) {
            return [];
        }
        $removed = [];
        foreach (array_keys($this->expected) as $path) {
            if (is_file($path) && unlink($path)) {
                $removed[] = $path;
            }
        }
        $this->expected = [];

        return $removed;
    }
}
