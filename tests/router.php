<?php

declare(strict_types=1);

// The router of the test server (tests/serve.sh, PHP's built-in server). It does for the test site what the
// image's web server does for a real one (docker/apache.conf): every request for a page, and everything under
// media/, goes to the program's front controller, which knows what pages there are. Files that are not PHP
// (pictures, scripts, styles) are handed out as they are.
//
// The page that is served afterwards runs in the same scope as this file, and the inherited pages take any
// variable they find there for their own. So nothing here is a variable: the question is asked by a function.

if (!(static function (): bool {
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

    return str_ends_with($path, '/') || str_ends_with($path, '.php') || str_contains($path, '.php/') || str_starts_with($path, '/media/');
})()) {
    // Anything else: as the built-in server does without a router.
    return false;
}
// As the image's web server names it once it has sent the request there.
$_SERVER['SCRIPT_NAME'] = '/front.php';
require $_SERVER['DOCUMENT_ROOT'] . '/front.php';
