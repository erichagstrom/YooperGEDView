<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Report;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Report\PdfSources;

#[CoversClass(PdfSources::class)]
final class PdfSourcesTest extends TestCase
{
    private string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/pdf-sources-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
        file_put_contents($this->folder . '/photo.jpg', 'not looked at');
    }

    protected function tearDown(): void
    {
        unlink($this->folder . '/photo.jpg');
        rmdir($this->folder);
    }

    public function testAFileOnThisMachineIsOne(): void
    {
        self::assertTrue(PdfSources::isLocalFile($this->folder . '/photo.jpg'));
    }

    public function testAFileThatIsNotThereIsNotOne(): void
    {
        self::assertFalse(PdfSources::isLocalFile($this->folder . '/other.jpg'));
    }

    public function testAFolderIsNotOne(): void
    {
        self::assertFalse(PdfSources::isLocalFile($this->folder));
    }

    /**
     * The file is there each time; it is the way it is named that is refused.
     */
    #[DataProvider('namesThatAreNotPlainFiles')]
    public function testAFileNamedThroughASchemeOrAMarkIsNotOne(string $before): void
    {
        self::assertFalse(PdfSources::isLocalFile($before . $this->folder . '/photo.jpg'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namesThatAreNotPlainFiles(): iterable
    {
        yield 'file scheme' => ['file://'];
        yield 'file scheme, one slash' => ['file:'];
        yield 'archive scheme' => ['phar://'];
        yield 'packed scheme' => ['compress.zlib://'];
        yield 'filter scheme' => ['php://filter/resource='];
        yield 'the library: the picture itself follows' => ['@'];
        yield 'the library: fetch without keeping' => ['*'];
        yield 'an address without its scheme' => ['/'];
        yield 'a nothing byte' => ["\0"];
    }

    #[DataProvider('addresses')]
    public function testAnAddressIsNotOne(string $address): void
    {
        self::assertFalse(PdfSources::isLocalFile($address));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addresses(): iterable
    {
        yield 'http' => ['http://192.0.2.1/photo.jpg'];
        yield 'https' => ['https://example.org/photo.jpg'];
        yield 'capitals' => ['HTTP://example.org/photo.jpg'];
        yield 'ftp' => ['ftp://example.org/photo.jpg'];
        yield 'no scheme' => ['//example.org/photo.jpg'];
        yield 'shared folder' => ['\\\\example.org\\share\\photo.jpg'];
        yield 'data' => ['data:image/png;base64,AAAA'];
        yield 'after a fetch mark' => ['*http://example.org/photo.jpg'];
        yield 'nothing' => [''];
    }

    #[DataProvider('fontNames')]
    public function testAFontIsTakenByItsPlainName(string $name): void
    {
        self::assertSame($name, PdfSources::fontFamily($name, 'dejavusans'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fontNames(): iterable
    {
        yield ['dejavusans'];
        yield ['arialunicid0'];
        yield ['helvetica'];
        yield ['DejaVuSans'];
        yield ['pdfa_times'];
    }

    #[DataProvider('notFontNames')]
    public function testAnythingElseGivesTheFontToUseInstead(string $name): void
    {
        self::assertSame('dejavusans', PdfSources::fontFamily($name, 'dejavusans'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notFontNames(): iterable
    {
        yield 'an address' => ['http://192.0.2.1/font'];
        yield 'an address without its scheme' => ['//example.org/font'];
        yield 'a path' => ['../../media/font'];
        yield 'a file name' => ['font.php'];
        yield 'two words' => ['deja vu'];
        yield 'nothing' => [''];
        yield 'a line break after a name' => ["helvetica\n"];
        yield 'very long' => [str_repeat('a', 41)];
    }
}
