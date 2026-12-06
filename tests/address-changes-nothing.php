<?php

declare(strict_types=1);

// Usage: php address-changes-nothing.php <address of the site> <administrator password> <app folder> <sqlite-file> <index folder>
//
// Asks for every page of the program by address (GET), as the administrator, with each action the page's
// own code names and a handful of the names the pages take (a person, a family, a tree, a file ...), and then
// holds the database and the files against what they were before. Whatever changes something must be sent
// by a form, which carries the session's token; an address that changes something can be given to a
// signed-in reader's browser by any other site.
//
// Prints what was tried, then each difference found, and ends with status 1 if there is one.
//
// Left out of the comparison, because a page view writes them and the address does not steer them: the
// count of page views, the time a signed-in user was last seen, the day the reminder of waiting changes was
// last sent, the site's log and the caches of the home page's blocks and of thumbnails.

const USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Gecko/20100101 Firefox/100.0';

function fail(string $message): never
{
    fwrite(STDERR, 'address-changes-nothing: ' . $message . "\n");
    exit(2);
}

/**
 * A page as a browser gets it, signed in with the cookies kept in the file. An address made up here may well
 * end in an error message of the program's; that is not what this looks for, so the answer is taken as it is.
 *
 * @param array<string, string>|null $post
 */
function ask(string $url, string $cookieJar, ?array $post = null): string
{
    $curl = curl_init($url);
    if ($curl === false) {
        fail('cannot start a request to ' . $url);
    }
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_USERAGENT => USER_AGENT,
        // Some inherited pages act only when asked from one of the site's own pages; that is no protection
        // to rely on, so each address is asked the way that lets the most happen.
        CURLOPT_REFERER => $url,
        CURLOPT_TIMEOUT => 120,
    ]);
    if ($post !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = curl_exec($curl);

    return is_string($body) ? $body : '';
}

/**
 * Every row of every table that an address must leave alone, as text.
 *
 * @return array<string, list<string>>
 */
function databaseRows(string $file): array
{
    $database = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $tables = $database->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'pgv\\_%' ESCAPE '\\' ORDER BY name");
    $rows = [];
    foreach ($tables === false ? [] : $tables->fetchAll(PDO::FETCH_COLUMN) as $table) {
        if (!is_string($table) || $table === 'pgv_hit_counter') {
            continue;
        }
        $found = $database->query('SELECT * FROM ' . $table);
        $rows[$table] = [];
        foreach ($found === false ? [] : $found->fetchAll(PDO::FETCH_ASSOC) as $row) {
            // Whether a person is alive is worked out from the record the first time it is asked, and kept.
            if ($table === 'pgv_individuals') {
                unset($row['i_isdead']);
            }
            $line = json_encode($row, JSON_THROW_ON_ERROR);
            if ($table === 'pgv_user_setting' && str_contains($line, '"sessiontime"')) {
                continue;
            }
            if ($table === 'pgv_site_setting' && str_contains($line, '"LAST_CHANGE_EMAIL"')) {
                continue;
            }
            $rows[$table][] = $line;
        }
        sort($rows[$table]);
    }

    return $rows;
}

/**
 * The newest news item, message and favourite, by the name the pages take each under.
 *
 * @return array<string, int>
 */
function newestIds(string $file): array
{
    $database = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $ids = [];
    foreach (['news_id' => 'SELECT MAX(n_id) FROM pgv_news', 'message_id' => 'SELECT MAX(m_id) FROM pgv_messages', 'fv_id' => 'SELECT MAX(fv_id) FROM pgv_favorites'] as $name => $query) {
        $answer = $database->query($query);
        $found = $answer === false ? [] : $answer->fetchAll(PDO::FETCH_COLUMN);
        if (isset($found[0]) && is_numeric($found[0])) {
            $ids[$name] = (int) $found[0];
        }
    }

    return $ids;
}

/**
 * Every file under the folders a site keeps its own things in, with a mark of what it holds.
 *
 * @return array<string, string>
 */
function files(string $folder): array
{
    $files = [];
    if (!is_dir($folder)) {
        return $files;
    }
    $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));
    foreach ($walk as $file) {
        if (!$file instanceof SplFileInfo || !$file->isFile()) {
            continue;
        }
        $path = $file->getPathname();
        if (preg_match('~\.log$|\.sqlite(-journal|-wal|-shm)?$|/cache/|/thumbs/|problem-reports\.jsonl$~', $path) === 1) {
            continue;
        }
        $files[$path] = (string) md5_file($path);
    }
    ksort($files);

    return $files;
}

/**
 * The words a page's own code compares a request's field with.
 *
 * @return list<string>
 */
function wordsFor(string $source, string $field): array
{
    $words = [];
    $name = preg_quote($field, '~');
    if (preg_match_all('~\$(?:this->)?' . $name . '\s*[!=]==?\s*["\']([A-Za-z0-9_]+)["\']~', $source, $found) > 0) {
        $words = $found[1];
    }
    if (preg_match_all('~["\']([A-Za-z0-9_]+)["\']\s*[!=]==?\s*\$(?:this->)?' . $name . '\b~', $source, $found) > 0) {
        $words = array_merge($words, $found[1]);
    }
    if (preg_match_all('~in_array\(\$(?:this->)?' . $name . ',\s*array\(([^)]*)\)~', $source, $lists) > 0) {
        foreach ($lists[1] as $list) {
            if (preg_match_all('~["\']([A-Za-z0-9_]+)["\']~', $list, $found) > 0) {
                $words = array_merge($words, $found[1]);
            }
        }
    }
    if ($field === 'action' && preg_match_all('~case\s+["\']([A-Za-z0-9_]+)["\']\s*:~', $source, $found) > 0) {
        $words = array_merge($words, $found[1]);
    }

    return array_values(array_unique($words));
}

if ($argc !== 6) {
    fail('usage: php address-changes-nothing.php <address of the site> <administrator password> <app folder> <sqlite-file> <index folder>');
}
$base = rtrim($argv[1], '/') . '/';
$app = rtrim($argv[3], '/');
$jar = tempnam(sys_get_temp_dir(), 'addr');
if ($jar === false) {
    fail('cannot create a cookie file');
}
$signIn = ask($base . 'login.php?url=index.php', $jar);
if (preg_match('~name="csrf" value="([0-9a-f]+)"~', $signIn, $token) !== 1) {
    fail('the sign-in page has no token');
}
$home = ask($base . 'login.php', $jar, ['action' => 'login', 'url' => 'index.php', 'username' => 'admin', 'password' => $argv[2], 'csrf' => $token[1]]);
if (!str_contains($home, 'logout=1')) {
    fail('could not sign in as the administrator');
}

// The names the pages take, each with a value that means something on the test site.
$names = 'pid=I7&famid=F1&sid=S1&mid=M1&id=1&item=0&news_id=1&fv_id=1&message_id=1&ged=sample.ged&GEDFILENAME=sample.ged'
    . '&export=sample.ged&name=admin&ctype=user&username=admin&user_name=member&linktoid=I7&mediaid=M1&linkto=person'
    . '&to=admin&address=10.9.8.7&comment=Planted&TAGS[]=&GIVN=Planted&SURN=Planted&startimport=true&exists=1'
    . '&continue=Continue&cleanup_needed=cleanup_needed&override=yes&mytheme=themes/cloudy/&zip=yes&main[]=print_todays_events'
    . '&gedcom_title=Planted&subject=Planted&body=Planted&title=Planted&text=Planted&header=Planted&order=1&pidh=1&pidb=2'
    . '&tag[]=FILE&glevels[]=1&islink[]=0&others=none&default_ged=sample.ged&newpid=I7&clear=1&lang=en&NEW_USE_MEDIA_FIREWALL=no'
    . '&privatize_export=visitor&filetype=gedcom&source=add_new_form&side=main&index=0&setdefault=1&linenum=1&image_name=csrf';

$routes = file_get_contents(dirname(__DIR__) . '/src/Http/Routes.php');
if ($routes === false || preg_match_all("~'([a-z_0-9]+\\.php)',~", $routes, $listed) < 1) {
    fail('cannot read the list of pages');
}
$pages = array_values(array_unique($listed[1]));

// The list of users gives a user with no language the site's, once; that is done before anything is counted.
ask($base . 'useradmin.php?action=listusers', $jar);
// What the site holds, so that an address names a thing that is there to be changed.
foreach (newestIds($argv[4]) as $name => $id) {
    $names = (string) preg_replace('~\\b' . $name . '=1\\b~', $name . '=' . $id, $names);
    if ($name === 'message_id') {
        $names = str_replace('&id=1&', '&id=' . $id . '&', $names);
    }
}

$databaseBefore = databaseRows($argv[4]);
$filesBefore = files($argv[5]) + files($app . '/media');

$tried = 0;
foreach ($pages as $page) {
    $source = file_get_contents($app . '/' . $page);
    if ($source === false) {
        fail('cannot read ' . $page);
    }
    if (preg_match_all('~controllers/([a-z_]+_ctrl)\.php~', $source, $controllers) > 0) {
        foreach (array_unique($controllers[1]) as $controller) {
            $source .= (string) file_get_contents($app . '/includes/controllers/' . $controller . '.php');
        }
    }
    $actions = wordsFor($source, 'action');
    $kinds = array_slice(array_merge(wordsFor($source, 'type'), wordsFor($source, 'check')), 0, 8);
    $addresses = [$page . '?' . $names];
    foreach ($actions as $action) {
        $addresses[] = $page . '?action=' . $action . '&' . $names;
        foreach ($kinds as $kind) {
            $addresses[] = $page . '?action=' . $action . '&type=' . $kind . '&check=' . $kind . '&' . $names;
        }
    }
    foreach ($kinds as $kind) {
        $addresses[] = $page . '?type=' . $kind . '&check=' . $kind . '&' . $names;
    }
    // Twice over: some pages act on the second request only, after the first has shown their form.
    foreach (array_merge($addresses, $addresses) as $address) {
        ask($base . $address, $jar);
        ++$tried;
    }
}

$stillIn = str_contains(ask($base . 'index.php', $jar), 'logout=1');
$differences = [];
if (!$stillIn) {
    $differences[] = 'the administrator was signed out along the way';
}
$databaseAfter = databaseRows($argv[4]);
foreach ($databaseAfter as $table => $rows) {
    $before = $databaseBefore[$table] ?? [];
    foreach (array_diff($rows, $before) as $row) {
        $differences[] = $table . ' gained ' . substr($row, 0, 300);
    }
    foreach (array_diff($before, $rows) as $row) {
        $differences[] = $table . ' lost ' . substr($row, 0, 300);
    }
}
$filesAfter = files($argv[5]) + files($app . '/media');
foreach ($filesAfter as $path => $mark) {
    if (!isset($filesBefore[$path])) {
        $differences[] = 'a file was made: ' . $path;
    } elseif ($filesBefore[$path] !== $mark) {
        $differences[] = 'a file was changed: ' . $path;
    }
}
foreach (array_keys(array_diff_key($filesBefore, $filesAfter)) as $path) {
    $differences[] = 'a file is gone: ' . $path;
}

echo count($pages), ' pages, ', $tried, " addresses tried\n";
foreach ($differences as $difference) {
    echo $difference, "\n";
}
exit($differences === [] ? 0 : 1);
