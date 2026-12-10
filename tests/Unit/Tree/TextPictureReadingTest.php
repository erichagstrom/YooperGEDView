<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Unit\Tree;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\MediaObject;
use YooperGEDView\Tree\NewMediaIds;
use YooperGEDView\Tree\TextPictureReading;

/**
 * What is expected here is what PhpGedView 4.3.0's Media class and subrecord_createobjectref() gave for the
 * same texts, asked before they were let go (decision 254), but for the one case that says otherwise.
 */
#[CoversClass(TextPictureReading::class)]
#[UsesClass(MediaObject::class)]
#[UsesClass(NewMediaIds::class)]
final class TextPictureReadingTest extends TestCase
{
    private static function reading(bool $wordWrapped): TextPictureReading
    {
        $database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach (NewMediaIdsTest::TABLES as $table) {
            $database->exec('CREATE TABLE pgv_' . $table);
        }

        return new TextPictureReading(new NewMediaIds($database, 'pgv_', 1, 'M', 4, static fn(string $id): bool => false), $wordWrapped);
    }

    #[DataProvider('texts')]
    public function testSaysWhatAMediaObjectIs(string $text, string $title, ?string $file, string $wrappedTitle, ?string $wrappedFile): void
    {
        self::assertSame(['title' => $title, 'file' => $file, 'ending' => ''], self::reading(false)->describe($text));
        self::assertSame(['title' => $wrappedTitle, 'file' => $wrappedFile, 'ending' => ''], self::reading(true)->describe($text));
    }

    /**
     * @return array<string, array{string, string, string|null, string, string|null}>
     */
    public static function texts(): array
    {
        return [
            'a media object' => ["0 @M1@ OBJE\n1 FILE media/barn.jpg\n2 FORM jpg\n1 TITL The barn in winter", "The barn in winter", "media/barn.jpg", "The barn in winter", "media/barn.jpg"],
            'a title below the file' => ["0 @M1@ OBJE\n1 FILE media/barn.jpg\n2 TITL The barn, from the road", "The barn, from the road", "media/barn.jpg", "The barn, from the road", "media/barn.jpg"],
            'the title at level 1 before the one at level 2' => ["0 @M1@ OBJE\n1 FILE media/barn.jpg\n2 TITL Below\n1 TITL Above", "Above", "media/barn.jpg", "Above", "media/barn.jpg"],
            'no title' => ["0 @M1@ OBJE\n1 FILE media/barn.jpg", "media/barn.jpg", "media/barn.jpg", "media/barn.jpg", "media/barn.jpg"],
            'a title that is 0' => ["0 @M1@ OBJE\n1 FILE media/barn.jpg\n1 TITL 0", "media/barn.jpg", "media/barn.jpg", "media/barn.jpg", "media/barn.jpg"],
            'no file' => ["0 @M1@ OBJE\n1 TITL Lost", "Lost", null, "Lost", null],
            'a file line with nothing on it' => ["0 @M1@ OBJE\n1 FILE\n1 TITL Nothing", "Nothing", "", "Nothing", ""],
            'nothing at all' => ["0 @M1@ OBJE", "", null, "", null],
            'an empty text' => ["", "", "", "", ""],
            'a short title for a title' => ["0 @M1@ OBJE\n1 FILE a.png\n1 ABBR Barn", "Barn", "a.png", "Barn", "a.png"],
            'a title that goes on' => ["0 @M1@ OBJE\n1 FILE a.png\n1 TITL The barn in\n2 CONC  winter, seen\n2 CONT from the road", "The barn in winter, seen\nfrom the road", "a.png", "The barn in  winter, seen\nfrom the road", "a.png"],
            'a file name that goes on' => ["0 @M1@ OBJE\n1 FILE media/a-very-long-\n2 CONC name.jpg", "media/a-very-long-name.jpg", "media/a-very-long-name.jpg", "media/a-very-long- name.jpg", "media/a-very-long- name.jpg"],
            'a title with two @' => ["0 @M1@ OBJE\n1 FILE a.png\n1 TITL Anna @ the lake @ noon\n2 CONT and after", "the lake", "a.png", "the lake", "a.png"],
            'a title with one @' => ["0 @M1@ OBJE\n1 FILE a.png\n1 TITL write to anna@example.org", "write to anna@example.org", "a.png", "write to anna@example.org", "a.png"],
            'a title with a line break written out' => ["0 @M1@ OBJE\n1 FILE a.png\n1 TITL one<br />two", "one\ntwo", "a.png", "one\ntwo", "a.png"],
            'spaces and a tab around' => ["0 @M1@ OBJE\n1 FILE   media/a.png \t\n1 TITL   wide  ", "wide", "media/a.png", "wide", "media/a.png"],
            'lines ended as Windows does' => ["0 @M1@ OBJE\r\n1 FILE a.png\r\n1 TITL Barn\r\n", "Barn", "a.png", "Barn", "a.png"],
            'a title on the record line' => ["0 @M1@ TITL On the line", "", null, "", null],
            'a tag that only starts the same' => ["0 @M1@ OBJE\n1 FILE a.png\n1 TITLE Not this", "a.png", "a.png", "a.png", "a.png"],
            'a title of something else below' => ["0 @M1@ OBJE\n1 FILE a.png\n1 SOUR @S1@\n2 TITL Not the picture's", "Not the picture's", "a.png", "Not the picture's", "a.png"],
            'a file at level 2 only' => ["0 @M1@ OBJE\n1 NOTE a\n2 FILE b.png", "", null, "", null],
            'a web address' => ["0 @M1@ OBJE\n1 FILE http://example.org/a.png?size=2\n1 TITL Far away", "Far away", "http://example.org/a.png?size=2", "Far away", "http://example.org/a.png?size=2"],
            'a picture moved up from inside a record' => ["0 @M5@ OBJE\n1 FILE media/barn.jpg\n1 TITL Barn\n1 NOTE It's \"ours\"", "Barn", "media/barn.jpg", "Barn", "media/barn.jpg"],
        ];
    }

    #[DataProvider('pictures')]
    public function testKeepsThePointerAndTheNotesOfAPicture(string $lines, int $level, string $kept): void
    {
        self::assertSame($kept, self::reading(false)->linkLines($lines, $level, 'M7'));
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function pictures(): array
    {
        return [
            'only the pointer' => ["1 OBJE\n2 FILE a.png\n2 TITL Barn\n", 1, "1 OBJE @M7@\n"],
            'notes, first-picture and thumbnail lines, in that order' => ["1 OBJE\n2 _THUM Y\n2 FILE a.png\n2 _PRIM N\n2 NOTE One\n3 CONT more\n2 TITL Barn\n2 NOTE Two\n2 _PRIM Y\n", 1, "1 OBJE @M7@\n2 NOTE One\n3 CONT more\n2 NOTE Two\n2 _PRIM N\n2 _PRIM Y\n2 _THUM Y\n"],
            'a picture below a fact' => ["2 OBJE\n3 FILE a.png\n3 NOTE Deeper\n4 CONC  still\n3 _PRIM Y\n", 2, "2 OBJE @M7@\n3 NOTE Deeper\n4 CONC  still\n3 _PRIM Y\n"],
            // PhpGedView gave "It\'s \"ours\" \\ theirs" here (decision 256).
            'quotes and a backslash' => ["1 OBJE\n2 FILE a.png\n2 NOTE It's \"ours\" \\ theirs\n", 1, "1 OBJE @M7@\n2 NOTE It's \"ours\" \\ theirs\n"],
            'a note of the wrong level' => ["1 OBJE\n2 FILE a.png\n3 NOTE Of the file\n", 1, "1 OBJE @M7@\n"],
            'a note that points at a record' => ["1 OBJE\n2 FILE a.png\n2 NOTE @N1@\n", 1, "1 OBJE @M7@\n2 NOTE @N1@\n"],
            'a tag that only starts the same' => ["1 OBJE\n2 FILE a.png\n2 NOTES no\n2 _PRIMARY no\n", 1, "1 OBJE @M7@\n"],
            'a picture at level 9' => ["9 OBJE\n10 NOTE Deep\n11 CONT deeper\n10 FILE a.png\n", 9, "9 OBJE @M7@\n10 NOTE Deep\n11 CONT deeper\n"],
        ];
    }

    public function testGivesOutTheIdsItWasHanded(): void
    {
        $reading = self::reading(false);

        self::assertSame('M4', $reading->newId());
        self::assertSame('M5', $reading->newId());
    }
}
