<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\HighestIdNumber;

#[CoversClass(HighestIdNumber::class)]
final class HighestIdNumberTest extends TestCase
{
    private string $path = '';

    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'highest-id');
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    private function fileWith(string $text): string
    {
        file_put_contents($this->path, $text);

        return $this->path;
    }

    public function testTheHighestNumberOfTheKindAskedForIsFound(): void
    {
        $path = $this->fileWith("0 HEAD\n0 @I40@ INDI\n1 NAME Made /Up/\n0 @M3@ OBJE\n1 FILE made-up/a.jpg\n0 @M12@ OBJE\n0 @M7@ OBJE\n0 TRLR\n");

        self::assertSame(12, HighestIdNumber::inFile($path, 'OBJE'));
        self::assertSame(40, HighestIdNumber::inFile($path, 'INDI'));
    }

    public function testAFileWithNoRecordOfTheKindGivesNothing(): void
    {
        self::assertSame(0, HighestIdNumber::inFile($this->fileWith("0 HEAD\n0 @I1@ INDI\n0 TRLR"), 'OBJE'));
        self::assertSame(0, HighestIdNumber::inFile($this->fileWith(''), 'OBJE'));
    }

    public function testOnlyTheFirstLineOfARecordCounts(): void
    {
        $path = $this->fileWith("0 @I1@ INDI\n1 OBJE @M99@\n1 NOTE its record starts 0 @M98@ OBJE\n2 CONT 0 @M97@ OBJE\n0 @M2@ OBJE");

        self::assertSame(2, HighestIdNumber::inFile($path, 'OBJE'));
    }

    public function testAnotherKindThatStartsTheSameIsNotCounted(): void
    {
        self::assertSame(1, HighestIdNumber::inFile($this->fileWith("0 @M1@ OBJE\n0 @M5@ OBJECT\n0 @M6@ OBJE_X"), 'OBJE'));
    }

    public function testTheNumberIsTheFirstRunOfDigitsInAnIdAsTheImportReadsIt(): void
    {
        self::assertSame(20, HighestIdNumber::inFile($this->fileWith("0 @PIC20-3@ OBJE\n0 @X@ OBJE\n0 @7B@ OBJE"), 'OBJE'));
    }

    public function testLinesMayEndInAnyOfTheThreeWaysAndStartWithSpace(): void
    {
        self::assertSame(9, HighestIdNumber::inFile($this->fileWith("0 HEAD\r\n0 @M9@ OBJE\r\n0 TRLR\r\n"), 'OBJE'));
        self::assertSame(8, HighestIdNumber::inFile($this->fileWith("0 HEAD\r0 @M8@ OBJE\r0 TRLR\r"), 'OBJE'));
        self::assertSame(7, HighestIdNumber::inFile($this->fileWith("0 HEAD\n  0 @M7@ OBJE\n"), 'OBJE'));
    }

    public function testARecordWhoseLineIsSplitBetweenTwoPiecesIsFound(): void
    {
        // Pieces are of 1,048,576 bytes: the line with the ID starts in the first and ends in the second.
        $before = str_repeat("1 NOTE made-up\n", 69905) . '1 NOTE x';
        self::assertSame(1048583, strlen($before));
        $path = $this->fileWith(substr($before, 0, 1048570) . "\n0 @M4321@ OBJE\n1 FILE made-up/a.jpg\n");

        self::assertSame(4321, HighestIdNumber::inFile($path, 'OBJE'));
    }

    public function testAFileThatIsNotThereOrAKindThatIsNoTagGivesNothing(): void
    {
        self::assertSame(0, HighestIdNumber::inFile($this->path . '-not-there', 'OBJE'));
        self::assertSame(0, HighestIdNumber::inFile($this->fileWith('0 @M1@ OBJE'), 'OBJE|INDI'));
        self::assertSame(0, HighestIdNumber::inFile(sys_get_temp_dir(), 'OBJE'));
    }
}
