<?php

declare(strict_types=1);

// The router of the test server (tests/serve.sh, PHP's built-in server). It does for the test site what the
// image's web server does for a real one (docker/apache.conf): nothing under media/ is handed out as a file.
// Every such request goes to the program, which checks who is asking before it sends anything.
//
// The page that is served afterwards runs in the same scope as this file, and the inherited pages take any
// variable they find there for their own. So nothing here is a variable: the question is asked by a function.

// The program finds its files from the folder it is in. Without a router the built-in server starts each page
// there; with one it does not, so that is done here.
chdir($_SERVER['DOCUMENT_ROOT']);

if (!(static fn(): bool => str_starts_with((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/media/'))()) {
    // Anything else: as the built-in server does without a router.
    return false;
}
// As the image's web server leaves them: the running script is named as the picture that was asked for.
$_SERVER['SCRIPT_NAME'] = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/mediafirewall.php';
require $_SERVER['DOCUMENT_ROOT'] . '/mediafirewall.php';
