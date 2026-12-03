<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Unit\Storage;

use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use YooperGEDView\Storage\StoredValue;

#[CoversClass(StoredValue::class)]
final class StoredValueTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function values(): iterable
    {
        yield 'a text' => ['Welcome to the tree'];
        yield 'an empty text' => [''];
        yield 'a text with quotes and letters outside ASCII' => ["O'Brien said \"Åkerström\""];
        yield 'a number' => [42];
        yield 'zero' => [0];
        yield 'true' => [true];
        yield 'false' => [false];
        yield 'an empty array' => [[]];
        yield 'a list' => [['a', 'b', 'c']];
        yield 'the settings of a block' => [['days' => 30, 'filter' => 'living', 'onlyBDM' => 'no', 'allowDownload' => true]];
        yield 'an array with numbers as keys that do not start at zero' => [[3 => 'three', 7 => 'seven']];
        yield 'arrays inside arrays' => [['title' => ['english' => 'Births'], 'access' => [1, 2]]];
        yield 'a negative number' => [-7];
        yield 'a number with a fraction' => [2.5];
        yield 'a text that looks like the old format' => ['s:3:"abc";'];
        yield 'a text with the closing marks of the old format inside it' => ['one";s:1:"two'];
    }

    #[DataProvider('values')]
    public function testAValueComesBackAsItWasStored(mixed $value): void
    {
        self::assertSame($value, StoredValue::decode(StoredValue::encode($value)));
    }

    #[DataProvider('values')]
    public function testAValueInTheOldFormatIsRead(mixed $value): void
    {
        self::assertSame($value, StoredValue::decode(serialize($value)));
    }

    public function testWhatIsStoredIsJson(): void
    {
        self::assertSame('{"days":30,"filter":"living"}', StoredValue::encode(['days' => 30, 'filter' => 'living']));
    }

    public function testNothingStoredIsNothing(): void
    {
        self::assertNull(StoredValue::decode(null));
        self::assertNull(StoredValue::decode(''));
    }

    public function testTextThatIsNeitherFormatIsNothing(): void
    {
        self::assertNull(StoredValue::decode('not a stored value'));
        self::assertNull(StoredValue::decode('a:2:{i:0;s:1:"x";'));
        self::assertNull(StoredValue::decode('s:99:"too short";'));
        self::assertNull(StoredValue::decode('s:3:"abc";and more'));
        self::assertNull(StoredValue::decode('a:1:{a:0:{}s:1:"x";}'));
        self::assertNull(StoredValue::decode('i:12abc;'));
        self::assertNull(StoredValue::decode('a:999999999:{}'));
        self::assertNull(StoredValue::decode(str_repeat('a:1:{i:0;', 100) . 'N;' . str_repeat('}', 100)));
    }

    public function testAnObjectInTheOldFormatIsNotMade(): void
    {
        $made = false;
        $watch = static function (string $class) use (&$made): void {
            $made = true;
        };
        spl_autoload_register($watch);
        try {
            self::assertNull(StoredValue::decode('O:19:"NoSuchClassAnywhere":1:{s:1:"a";i:1;}'));
            self::assertNull(StoredValue::decode(serialize(new stdClass())));
            self::assertNull(StoredValue::decode(serialize(['harmless', ['deeper' => new stdClass()]])));
            self::assertNull(StoredValue::decode('C:11:"ArrayObject":21:{x:i:0;a:0:{};m:a:0:{}}'));
            self::assertNull(StoredValue::decode('E:7:"Foo:Bar";'));
            self::assertNull(StoredValue::decode('a:2:{i:0;s:1:"x";i:1;R:2;}'));
        } finally {
            spl_autoload_unregister($watch);
        }
        self::assertFalse($made, 'no class was looked for');
    }

    public function testAnObjectIsNotStored(): void
    {
        $this->expectException(JsonException::class);
        StoredValue::encode(['inside' => new stdClass()]);
    }

    public function testTextThatIsNotUtf8IsStoredWithTheWrongBytesReplaced(): void
    {
        self::assertSame("caf\u{FFFD}", StoredValue::decode(StoredValue::encode("caf\xE9")));
    }
}
