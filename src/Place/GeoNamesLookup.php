<?php

declare(strict_types=1);

namespace YooperGEDView\Place;

use Closure;

/**
 * Asks the GeoNames search service for places that begin with what someone has typed in a place field.
 *
 * What is typed leaves the site, so nothing is asked unless the site's owner has given the account name
 * the service knows them by, and nothing shorter than a few letters is sent. The request goes to the
 * service's encrypted address.
 */
final readonly class GeoNamesLookup
{
    /** Fewer letters than this are not sent: they would match half the world and say nothing. */
    public const int SHORTEST = 3;

    /** No more of what was typed than this is sent. */
    private const int LONGEST = 100;

    private const string ADDRESS = 'https://secure.geonames.org/searchJSON';

    /**
     * @param string                 $username the account name at the service; '' when the owner has given none
     * @param Closure(string): mixed $fetch    fetches an address and returns what came back
     */
    public function __construct(
        private string $username,
        private Closure $fetch,
    ) {}

    /**
     * An account name as it may be kept and sent: letters, digits, and the marks the service allows in one.
     * Anything else in what was typed is left out.
     */
    public static function usernameFrom(string $typed): string
    {
        return substr((string) preg_replace('/[^A-Za-z0-9._-]/', '', $typed), 0, 40);
    }

    /**
     * The places the service knows that begin with what was typed, each as "name, county, state, country".
     *
     * @param string $language two letters, for the names of countries and states; anything else is left out
     *
     * @return list<string>
     */
    public function places(string $typed, string $language): array
    {
        $typed = trim($typed);
        if ($this->username === '' || $this->username !== self::usernameFrom($this->username)) {
            return [];
        }
        if (mb_strlen($typed, 'UTF-8') < self::SHORTEST) {
            return [];
        }
        $asked = [
            'name_startsWith' => mb_substr($typed, 0, self::LONGEST, 'UTF-8'),
            'featureClass' => 'P',
            'style' => 'full',
            'maxRows' => '10',
            'username' => $this->username,
        ];
        if (preg_match('/^[a-z]{2}$/', $language) === 1) {
            $asked['lang'] = $language;
        }

        return GeoNamesPlaces::from(($this->fetch)(self::ADDRESS . '?' . http_build_query($asked, '', '&', PHP_QUERY_RFC3986)));
    }
}
