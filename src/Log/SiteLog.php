<?php

declare(strict_types=1);

namespace YooperGEDView\Log;

/**
 * Adds lines to the site's own log, the files pgv-<year><month>.log in its index folder, from outside the site:
 * what an administrator does with bin/yooper belongs beside what is done on the pages. The lines have the shape
 * the program's own have: time, where from, who, what.
 *
 * The file is named as a site names it that makes a new log each month, which is how the program is shipped. A
 * site set to another rhythm gets these lines in a monthly file of their own, still in the same folder.
 */
final readonly class SiteLog
{
    public function __construct(private string $indexFolder) {}

    /**
     * Writes one line. False when it could not be written: there is no such folder, or it may not be written to.
     * Nothing else is touched in that case, and what was being logged has still been done.
     */
    public function add(string $what, int $now): bool
    {
        if (!is_dir($this->indexFolder) || !is_writable($this->indexFolder)) {
            return false;
        }
        $file = rtrim($this->indexFolder, '/') . '/pgv-' . date('Ym', $now) . '.log';
        $isNew = !file_exists($file);
        if (!$isNew && !is_writable($file)) {
            return false;
        }
        // One line whatever is in the text: a user name with a line break in it must not start a line of its own.
        $line = date('d.m.Y H:i:s', $now) . ' - cli - bin/yooper - ' . str_replace(["\r", "\n"], ' ', $what) . "\n";
        if (file_put_contents($file, $line, FILE_APPEND | LOCK_EX) === false) {
            return false;
        }
        // Run as root, as in the container image, a new file would be root's, and the site, which runs as another
        // user, could add nothing to its own log for the rest of the month. It is handed to the folder's owner.
        $owner = fileowner($this->indexFolder);
        $group = filegroup($this->indexFolder);
        if ($isNew && function_exists('posix_geteuid') && posix_geteuid() === 0 && $owner !== false && $group !== false) {
            chown($file, $owner);
            chgrp($file, $group);
        }

        return true;
    }
}
