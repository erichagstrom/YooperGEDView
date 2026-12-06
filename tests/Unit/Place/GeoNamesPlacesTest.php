<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Place;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Place\GeoNamesPlaces;

#[CoversClass(GeoNamesPlaces::class)]
final class GeoNamesPlacesTest extends TestCase
{
    public function testEachPlaceIsItsNameCountyStateAndCountry(): void
    {
        $answer = json_encode(['geonames' => [
            ['name' => 'Pinewood', 'adminName2' => 'Cedar County', 'adminName1' => 'Northland', 'countryName' => 'Exampleland'],
            ['name' => 'Pinehurst', 'adminName1' => 'Southland', 'countryName' => 'Exampleland'],
        ]]);

        self::assertSame(
            ['Pinewood, Cedar County, Northland, Exampleland', 'Pinehurst, , Southland, Exampleland'],
            GeoNamesPlaces::from($answer),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function notAListOfPlaces(): iterable
    {
        yield 'the service was not reached' => [false];
        yield 'nothing came back' => [null];
        yield 'an empty answer' => [''];
        yield 'not JSON' => ['<html>Service unavailable</html>'];
        yield 'JSON that is not an object' => ['"no"'];
        yield 'a refusal' => ['{"status":{"message":"user account not enabled to use the free webservice","value":10}}'];
        yield 'places that are not a list' => ['{"geonames":"none"}'];
        yield 'no places' => ['{"geonames":[]}'];
    }

    #[DataProvider('notAListOfPlaces')]
    public function testAnAnswerThatIsNotAListOfPlacesGivesNoSuggestions(mixed $answer): void
    {
        self::assertSame([], GeoNamesPlaces::from($answer));
    }

    public function testAPlaceWithoutANameIsLeftOut(): void
    {
        $answer = '{"geonames":[{"adminName1":"Northland"},"Pinewood",{"name":7},{"name":"Pinewood","adminName1":3}]}';

        self::assertSame(['Pinewood, , , '], GeoNamesPlaces::from($answer));
    }
}
