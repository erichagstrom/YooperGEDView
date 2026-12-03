<?php

declare(strict_types=1);

// Usage: php picture.php make <file> <width> <height>   writes a plain PNG picture of that size
//        php picture.php width <file>                   prints the picture's width, or 0 if it is not a picture
// For the smoke test's checks of uploads and their thumbnails.

if (($argv[1] ?? '') === 'make' && $argc === 5 && (int) $argv[3] > 0 && (int) $argv[4] > 0) {
    exit(imagepng(imagecreatetruecolor((int) $argv[3], (int) $argv[4]), $argv[2]) ? 0 : 1);
}
if (($argv[1] ?? '') === 'width' && $argc === 3) {
    $size = is_file($argv[2]) && filesize($argv[2]) > 0 ? getimagesize($argv[2]) : false;
    echo $size === false ? 0 : $size[0], "\n";
    exit(0);
}
fwrite(STDERR, "usage: php picture.php make <file> <width> <height> | width <file>\n");
exit(1);
