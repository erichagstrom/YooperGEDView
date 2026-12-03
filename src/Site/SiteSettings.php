<?php

declare(strict_types=1);

namespace YooperGEDView\Site;

/**
 * The settings of the site itself (where its database is, what its address is, how it sends mail), taken from
 * the environment and checked.
 *
 * PhpGedView kept these in config.php, a file of PHP that the administrator edited and that the program ran on
 * every request; its settings page rewrote that file from a form. Here nothing writes PHP and nobody edits
 * any: config.php is the same file on every site and asks this class. The secrets among the settings (the
 * database's and the mail server's passwords) are then in the one place a container, a service manager or a
 * host's control panel already keeps secrets.
 *
 *   DB_TYPE        mysql (when not set), pgsql or sqlite
 *   DB_NAME        the database's name; for sqlite, the path of its file. Without it the site is not set up.
 *   DB_HOST        needed for mysql and pgsql
 *   DB_PORT        a number, or not set for the usual one
 *   DB_USER, DB_PASSWORD
 *   DB_PREFIX      what the names of the site's tables start with; pgv_ when not set. bin/yooper reads the same.
 *   SITE_URL       the address people open the site by, such as https://tree.example.org/. Links in mail are
 *                  built from it; without it no password link is mailed.
 *   SMTP_HOST      the mail server. Without it the site sends no mail.
 *   SMTP_PORT      a number; 587 when not set
 *   SMTP_SECURITY  tls (when not set), ssl or none
 *   SMTP_USER, SMTP_PASSWORD
 *   MAIL_FROM      the address the site's own mail comes from
 *   MAX_VIEWS      how many pages one session may ask for in a second before it is slowed down; 20 when not set
 */
final readonly class SiteSettings
{
    /**
     * @param array<string, bool|string> $variables
     */
    private function __construct(private array $variables) {}

    /**
     * @param array<string, string> $environment
     *
     * @throws InvalidSiteSettings when a setting has a value the site cannot be run with
     */
    public static function fromEnvironment(array $environment): self
    {
        $value = static fn(string $name): string => trim($environment[$name] ?? '');

        $type = $value('DB_TYPE') === '' ? 'mysql' : $value('DB_TYPE');
        if (!in_array($type, ['mysql', 'pgsql', 'sqlite'], true)) {
            throw new InvalidSiteSettings('DB_TYPE must be mysql, pgsql or sqlite.');
        }
        $port = $value('DB_PORT');
        if ($port !== '' && preg_match('/^\d{1,5}$/', $port) !== 1) {
            throw new InvalidSiteSettings('DB_PORT must be a number.');
        }
        $name = $value('DB_NAME');
        $host = $value('DB_HOST');
        // A semicolon would start another part of the text the database is opened with.
        if (str_contains($name, ';') || str_contains($host, ';')) {
            throw new InvalidSiteSettings('DB_HOST and DB_NAME may not hold a semicolon.');
        }
        if ($name !== '' && $type !== 'sqlite' && $host === '') {
            throw new InvalidSiteSettings('DB_HOST is not set.');
        }
        $prefix = array_key_exists('DB_PREFIX', $environment) ? trim($environment['DB_PREFIX']) : 'pgv_';
        // The prefix becomes part of every query's text.
        if (preg_match('/^[A-Za-z0-9_]{0,32}$/', $prefix) !== 1) {
            throw new InvalidSiteSettings('DB_PREFIX may hold only letters, digits and underscores.');
        }

        $address = $value('SITE_URL');
        if ($address !== '') {
            $parts = parse_url($address);
            if (!is_array($parts) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ($parts['host'] ?? '') === ''
                || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || preg_match('/[\s"\'<>\\\\]/', $address) === 1) {
                throw new InvalidSiteSettings('SITE_URL must be the address of the site, such as https://tree.example.org/.');
            }
        }

        $smtpPort = $value('SMTP_PORT') === '' ? '587' : $value('SMTP_PORT');
        if (preg_match('/^\d{1,5}$/', $smtpPort) !== 1) {
            throw new InvalidSiteSettings('SMTP_PORT must be a number.');
        }
        $security = $value('SMTP_SECURITY') === '' ? 'tls' : $value('SMTP_SECURITY');
        if (!in_array($security, ['tls', 'ssl', 'none'], true)) {
            throw new InvalidSiteSettings('SMTP_SECURITY must be tls, ssl or none.');
        }
        $from = $value('MAIL_FROM');
        if ($from !== '' && filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidSiteSettings('MAIL_FROM must be one mail address.');
        }
        $views = $value('MAX_VIEWS') === '' ? '20' : $value('MAX_VIEWS');
        if (preg_match('/^\d{1,9}$/', $views) !== 1) {
            throw new InvalidSiteSettings('MAX_VIEWS must be a number.');
        }

        return new self([
            'DBTYPE' => $type,
            'DBHOST' => $host,
            'DBPORT' => $port,
            'DBNAME' => $name,
            'DBUSER' => $value('DB_USER'),
            // A password is taken as it is: a space at either end may belong to it.
            'DBPASS' => $environment['DB_PASSWORD'] ?? '',
            'TBLPREFIX' => $prefix,
            'PGV_SITE_URL' => $address,
            'PGV_SMTP_HOST' => $value('SMTP_HOST'),
            'PGV_SMTP_ACTIVE' => $value('SMTP_HOST') !== '',
            'PGV_SMTP_PORT' => $smtpPort,
            'PGV_SMTP_SSL' => $security,
            'PGV_SMTP_AUTH_USER' => $value('SMTP_USER'),
            'PGV_SMTP_AUTH_PASS' => $environment['SMTP_PASSWORD'] ?? '',
            'PGV_SMTP_AUTH' => $value('SMTP_USER') !== '',
            'PGV_MAIL_FROM' => $from,
            'MAX_VIEWS' => $views,
            // Not choices of a site any more. Visitors do not make accounts for themselves: an administrator
            // makes them. And the program asks for the memory it needs for its largest reports.
            'USE_REGISTRATION_MODULE' => false,
            'PGV_MEMORY_LIMIT' => '256M',
            // Whether the site has been told where its database is.
            'CONFIGURED' => $name !== '',
        ]);
    }

    /**
     * The settings by the names the inherited code knows them by.
     *
     * @return array<string, bool|string>
     */
    public function variables(): array
    {
        return $this->variables;
    }
}
