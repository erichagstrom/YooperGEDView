<?php

declare(strict_types=1);

namespace YooperGEDView\Feedback;

/**
 * What a signed-in user tells the site's contact when something does not work: their own words, the page
 * they were on and the browser they use. The words are kept as written; the page and the browser are what
 * the browser said, so they are taken only in a form that can do no harm in a message.
 */
final readonly class ProblemReport
{
    public const int LONGEST_TEXT = 4000;

    private const int LONGEST_PAGE = 500;

    private const int LONGEST_BROWSER = 200;

    private const int LONGEST_SUMMARY = 60;

    /** A page of the program, and perhaps what was asked of it: no spaces, quotes or angle brackets. */
    private const string PAGE_PATTERN = '/^[A-Za-z0-9_.\/-]*(?:\?[A-Za-z0-9_.~!$&()*+,;=:@\/?%\[\]-]*)?$/';

    private function __construct(
        public string $text,
        public string $page,
        public string $browser,
    ) {}

    /**
     * @param string $text        what was typed
     * @param string $pageAddress the full address of the page it was typed on, as the browser gave it
     * @param string $siteAddress the address of the site, ending in "/"; a page anywhere else is left out
     * @param string $browser     the name the browser gives itself
     *
     * @throws InvalidProblemReport
     */
    public static function fromSent(string $text, string $pageAddress, string $siteAddress, string $browser): self
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidProblemReport::notText();
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // Line breaks and tabs stay; anything else that is not for reading goes.
        $text = trim((string) preg_replace('/[^\P{C}\n\t]/u', '', $text));
        if ($text === '') {
            throw InvalidProblemReport::empty();
        }
        if (mb_strlen($text, 'UTF-8') > self::LONGEST_TEXT) {
            throw InvalidProblemReport::tooLong(self::LONGEST_TEXT);
        }

        return new self($text, self::pageWithin($pageAddress, $siteAddress), self::printable($browser));
    }

    /**
     * One line for the subject of the message: the label, and how the report begins.
     *
     * The inherited pages put a message's subject into their HTML, and into a line of script, as it is. So
     * the subject is made of words only: an apostrophe becomes the typographic one, and the characters that
     * mean something to a page or a script are left out. The message itself keeps every character.
     */
    public function subject(string $label): string
    {
        $firstLine = str_replace("'", '’', explode("\n", $this->text, 2)[0]);
        $firstLine = trim((string) preg_replace('/[<>"&`\\\\\s]+/u', ' ', $firstLine));
        if (mb_strlen($firstLine, 'UTF-8') > self::LONGEST_SUMMARY) {
            $firstLine = rtrim(mb_substr($firstLine, 0, self::LONGEST_SUMMARY - 1, 'UTF-8')) . '…';
        }

        return $label . ': ' . $firstLine;
    }

    /**
     * The message itself: what was typed, then the page it was typed on and the browser, each under its
     * label. The page is in the message itself because the program's own place for it is left out of a
     * message that an administrator sends.
     *
     * @param string $siteAddress the address of the site, ending in "/", which the page is given under
     */
    public function body(string $pageLabel, string $siteAddress, string $browserLabel): string
    {
        $body = str_replace("\n", "\r\n", $this->text) . "\r\n";
        if ($this->page !== '') {
            $body .= "\r\n" . $pageLabel . ' ' . $siteAddress . $this->page;
        }
        if ($this->browser !== '') {
            $body .= "\r\n" . $browserLabel . ' ' . $this->browser;
        }

        return rtrim($body, "\r\n");
    }

    private static function pageWithin(string $pageAddress, string $siteAddress): string
    {
        if ($siteAddress === '' || !str_ends_with($siteAddress, '/') || !str_starts_with($pageAddress, $siteAddress)) {
            return '';
        }
        $page = substr($pageAddress, strlen($siteAddress));
        $fragment = strpos($page, '#');
        if ($fragment !== false) {
            $page = substr($page, 0, $fragment);
        }
        if (strlen($page) > self::LONGEST_PAGE || preg_match(self::PAGE_PATTERN, $page) !== 1 || str_contains($page, '..') || str_starts_with($page, '/')) {
            return '';
        }

        return $page;
    }

    private static function printable(string $browser): string
    {
        $browser = trim((string) preg_replace('/[^\x20-\x7E]|[<>"]/', '', $browser));

        return substr($browser, 0, self::LONGEST_BROWSER);
    }
}
