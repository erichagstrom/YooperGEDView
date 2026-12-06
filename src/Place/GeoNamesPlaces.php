<?php

declare(strict_types=1);

namespace YooperGEDView\Place;

/**
 * The place names in an answer of the GeoNames search service, for the suggestions under a place field.
 *
 * The answer is another site's: it may be missing because the service could not be reached, be a refusal,
 * or be anything at all. Whatever is not a list of places gives no suggestions, and never an error on the
 * page of the person typing.
 */
final readonly class GeoNamesPlaces
{
    private const array PARTS = ['name', 'adminName2', 'adminName1', 'countryName'];

    private function __construct() {}

    /**
     * Each place as "name, county, state, country".
     *
     * @param mixed $answer what the request for the service's JSON returned
     *
     * @return list<string>
     */
    public static function from(mixed $answer): array
    {
        if (!is_string($answer)) {
            return [];
        }
        $decoded = json_decode($answer, true);
        if (!is_array($decoded) || !isset($decoded['geonames']) || !is_array($decoded['geonames'])) {
            return [];
        }
        $places = [];
        foreach ($decoded['geonames'] as $place) {
            if (!is_array($place) || !isset($place['name']) || !is_string($place['name']) || $place['name'] === '') {
                continue;
            }
            $parts = [];
            foreach (self::PARTS as $part) {
                $value = $place[$part] ?? '';
                $parts[] = is_string($value) ? $value : '';
            }
            $places[] = implode(', ', $parts);
        }

        return $places;
    }
}
