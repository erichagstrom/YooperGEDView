<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Place;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Place\GeoNamesLookup;
use YooperGEDView\Place\GeoNamesPlaces;

#[CoversClass(GeoNamesLookup::class)]
#[UsesClass(GeoNamesPlaces::class)]
final class GeoNamesLookupTest extends TestCase
{
    private const string ANSWER = '{"geonames":[{"name":"Pinewood","adminName2":"Cedar County","adminName1":"Northland","countryName":"Exampleland"}]}';

    /** @var list<string> */
    private array $asked = [];

    private function lookup(string $username, mixed $answer = self::ANSWER): GeoNamesLookup
    {
        return new GeoNamesLookup($username, function (string $address) use ($answer): mixed {
            $this->asked[] = $address;

            return $answer;
        });
    }

    public function testThePlacesAreAskedOfTheEncryptedAddressUnderTheOwnersAccountName(): void
    {
        $places = $this->lookup('example-owner')->places(' Pine wood & co ', 'en');

        self::assertSame(['Pinewood, Cedar County, Northland, Exampleland'], $places);
        self::assertSame(
            ['https://secure.geonames.org/searchJSON?name_startsWith=Pine%20wood%20%26%20co&featureClass=P&style=full&maxRows=10&username=example-owner&lang=en'],
            $this->asked,
        );
    }

    public function testWithoutAnAccountNameNothingLeavesTheSite(): void
    {
        self::assertSame([], $this->lookup('')->places('Pinewood', 'en'));
        self::assertSame([], $this->asked);
    }

    public function testAnAccountNameThatCouldNotBeOneIsNotSent(): void
    {
        self::assertSame([], $this->lookup('owner&username=other')->places('Pinewood', 'en'));
        self::assertSame([], $this->asked);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function tooShort(): iterable
    {
        yield 'nothing' => [''];
        yield 'two letters' => ['Pi'];
        yield 'two letters among spaces' => ['  Pi  '];
        yield 'two letters of more than one byte each' => ['Åä'];
    }

    #[DataProvider('tooShort')]
    public function testFewerThanThreeLettersAreNotSent(string $typed): void
    {
        self::assertSame([], $this->lookup('example-owner')->places($typed, 'en'));
        self::assertSame([], $this->asked);
    }

    public function testThreeLettersOfMoreThanOneByteAreEnough(): void
    {
        $this->lookup('example-owner')->places('Åäö', 'sv');

        self::assertCount(1, $this->asked);
        self::assertStringContainsString('name_startsWith=%C3%85%C3%A4%C3%B6&', $this->asked[0]);
    }

    public function testALanguageThatIsNotTwoLettersIsLeftOutAndALongTextIsCutShort(): void
    {
        $this->lookup('example-owner')->places(str_repeat('a', 300), 'en&username=other');

        self::assertSame(
            ['https://secure.geonames.org/searchJSON?name_startsWith=' . str_repeat('a', 100) . '&featureClass=P&style=full&maxRows=10&username=example-owner'],
            $this->asked,
        );
    }

    public function testNoAnswerOrARefusalGivesNoPlaces(): void
    {
        self::assertSame([], $this->lookup('example-owner', false)->places('Pinewood', 'en'));
        self::assertSame([], $this->lookup('example-owner', '{"status":{"message":"invalid user","value":10}}')->places('Pinewood', 'en'));
    }

    public function testAnAccountNameKeepsOnlyWhatOneMayHold(): void
    {
        self::assertSame('example-owner_1.b', GeoNamesLookup::usernameFrom(' example-owner_1.b '));
        self::assertSame('ownerphpecho1', GeoNamesLookup::usernameFrom('owner"; <?php echo 1; //'));
        self::assertSame(str_repeat('a', 40), GeoNamesLookup::usernameFrom(str_repeat('a', 60)));
    }
}
