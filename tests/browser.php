<?php

declare(strict_types=1);

// Requests pages and fills in forms the way a browser would. For the test scripts in this folder: the script
// that loads this file defines fail(string $message): never, which says what went wrong and stops.

const USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Gecko/20100101 Firefox/100.0';

/**
 * @param array<string, string>|null $post fields to send by POST; or $body, already encoded
 */
function request(string $url, string $cookieJar, ?array $post = null, ?string $body = null, ?string $contentType = null): string
{
    $curl = curl_init($url);
    if ($curl === false) {
        fail('cannot start a request to ' . $url);
    }
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_USERAGENT => USER_AGENT,
        CURLOPT_TIMEOUT => 120,
    ]);
    if ($post !== null || $body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body ?? http_build_query($post ?? []));
    }
    if ($contentType !== null) {
        curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: ' . $contentType]);
    }
    $body = curl_exec($curl);
    if (!is_string($body)) {
        fail('no answer from ' . $url . ': ' . curl_error($curl));
    }
    if (preg_match('/(Fatal error|Uncaught \w+): .{0,200}/', $body, $match) === 1) {
        fail($url . ' answered with ' . $match[0]);
    }

    return $body;
}

/**
 * The fields a browser would send for the named form, with their default values. A name that the form holds
 * more than once keeps its last value: use formFields() for a form with repeated fields.
 *
 * @return array{action: string, fields: array<string, string>}
 */
function formDefaults(string $html, string $formName): array
{
    $form = formFields($html, $formName);
    $fields = [];
    foreach ($form['fields'] as [$name, $value]) {
        $fields[$name] = $value;
    }

    return ['action' => $form['action'], 'fields' => $fields];
}

/**
 * The fields a browser would send for a form, in the order the form holds them and each as often as it holds
 * it: the editing forms send parallel lists ("tag[]", "text[]"), whose values must stay in step. With no name,
 * the first form of the page sent by POST that is not one of every page's own (favourites, the footer's).
 *
 * The form's file fields are listed apart, in "files", with whether it is sent as "multipart/form-data".
 *
 * @return array{action: string, fields: list<array{0: string, 1: string}>, files: list<string>, multipart: bool}
 */
function formFields(string $html, ?string $formName = null): array
{
    libxml_use_internal_errors(true);
    $document = new DOMDocument();
    $document->loadHTML($html);
    libxml_clear_errors();
    $xpath = new DOMXPath($document);
    $forms = $xpath->query($formName === null
        ? "//form[translate(@method, 'POST', 'post') = 'post' and not(@name='favoriteform') and not(@id='post_action_form')]"
        : sprintf("//form[@name='%s']", $formName));
    $form = $forms === false ? null : $forms->item(0);
    if (!$form instanceof DOMElement) {
        fail('form "' . ($formName ?? 'of the page') . '" not found');
    }

    $fields = [];
    $files = [];
    $controls = $xpath->query('.//input|.//select|.//textarea', $form);
    foreach ($controls === false ? [] : $controls as $control) {
        if (!$control instanceof DOMElement || $control->getAttribute('name') === '') {
            continue;
        }
        $name = $control->getAttribute('name');
        $type = strtolower($control->getAttribute('type'));
        if ($control->nodeName === 'select') {
            // The options chosen. With none chosen, a list that shows one line at a time sends its first;
            // one that may hold several, or shows several lines, sends nothing.
            $chosen = $xpath->query('.//option[@selected]', $control);
            $options = $chosen === false ? [] : iterator_to_array($chosen);
            $severalLines = $control->hasAttribute('multiple') || (int) $control->getAttribute('size') > 1;
            if ($options === [] && !$severalLines) {
                $first = $xpath->query('.//option', $control);
                $options = $first === false || $first->length === 0 ? [] : [$first->item(0)];
            }
            if (!$control->hasAttribute('multiple')) {
                $options = array_slice($options, 0, 1);
            }
            foreach ($options as $option) {
                if ($option instanceof DOMElement) {
                    $fields[] = [$name, $option->hasAttribute('value') ? $option->getAttribute('value') : $option->textContent];
                }
            }
        } elseif ($control->nodeName === 'textarea') {
            $fields[] = [$name, $control->textContent];
        } elseif ($type === 'file') {
            $files[] = $name;
        } elseif (in_array($type, ['submit', 'button', 'image', 'reset'], true)) {
            continue;
        } elseif (!in_array($type, ['checkbox', 'radio'], true)) {
            $fields[] = [$name, $control->getAttribute('value')];
        } elseif ($control->hasAttribute('checked')) {
            // A ticked box with no value of its own is sent as "on".
            $fields[] = [$name, $control->hasAttribute('value') ? $control->getAttribute('value') : 'on'];
        }
    }

    return [
        'action' => $form->getAttribute('action'),
        'fields' => $fields,
        'files' => $files,
        'multipart' => strtolower($form->getAttribute('enctype')) === 'multipart/form-data',
    ];
}

/**
 * Sends a form's fields by POST, each in its place and as often as it comes, as a browser sends them.
 *
 * With $files (a form sent as "multipart/form-data"), each file field is sent after the others, with the file
 * named for it, or empty, as a browser sends a file field where no file was chosen.
 *
 * @param list<array{0: string, 1: string}> $fields
 * @param array<string, string|null>|null $files file field => path of the file to send, or null
 */
function post(string $url, string $cookieJar, array $fields, ?array $files = null): string
{
    if ($files === null) {
        $body = implode('&', array_map(static fn(array $field): string => rawurlencode($field[0]) . '=' . rawurlencode($field[1]), $fields));

        return request($url, $cookieJar, null, $body);
    }
    $boundary = '----edit-form-' . bin2hex(random_bytes(12));
    $quote = static fn(string $text): string => str_replace(['"', "\r", "\n"], ['%22', '%0D', '%0A'], $text);
    $body = '';
    foreach ($fields as [$name, $value]) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$quote($name)}\"\r\n\r\n{$value}\r\n";
    }
    foreach ($files as $name => $path) {
        $content = $path === null ? '' : file_get_contents($path);
        if ($content === false) {
            fail('cannot read ' . $path);
        }
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$quote($name)}\"; filename=\""
            . $quote($path === null ? '' : basename($path)) . "\"\r\nContent-Type: application/octet-stream\r\n\r\n{$content}\r\n";
    }
    $body .= "--{$boundary}--\r\n";

    return request($url, $cookieJar, null, $body, 'multipart/form-data; boundary=' . $boundary);
}
