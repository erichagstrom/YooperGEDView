<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Upload;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Upload\PlacedFiles;

#[CoversClass(PlacedFiles::class)]
final class PlacedFilesTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/placed-files-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->folder . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->folder);
    }

    public function testFilesTheUploadMadeAreTakenAwayWhenTheRecordIsNotSaved(): void
    {
        $placed = new PlacedFiles();
        $placed->expect($this->folder . '/photo.png', $this->folder . '/thumb.png');
        file_put_contents($this->folder . '/photo.png', 'picture');

        self::assertSame([$this->folder . '/photo.png'], $placed->removeUnlessKept());
        self::assertFileDoesNotExist($this->folder . '/photo.png');
        self::assertSame([], $placed->removeUnlessKept());
    }

    public function testFilesStayWhenTheRecordIsSaved(): void
    {
        $placed = new PlacedFiles();
        $placed->expect($this->folder . '/photo.png');
        file_put_contents($this->folder . '/photo.png', 'picture');
        $placed->keep();

        self::assertSame([], $placed->removeUnlessKept());
        self::assertFileExists($this->folder . '/photo.png');
    }

    public function testARelativePathIsTakenAwayFromTheFolderItWasExpectedIn(): void
    {
        $before = (string) getcwd();
        chdir($this->folder);
        $placed = new PlacedFiles();
        $placed->expect('photo.png');
        file_put_contents('photo.png', 'picture');
        chdir($before);

        self::assertSame([$this->folder . '/photo.png'], $placed->removeUnlessKept());
    }

    public function testAFileThatWasThereBeforeIsNeverTakenAway(): void
    {
        file_put_contents($this->folder . '/old.png', 'older picture');
        $placed = new PlacedFiles();
        $placed->expect($this->folder . '/old.png', '');

        self::assertSame([], $placed->removeUnlessKept());
        self::assertFileExists($this->folder . '/old.png');
    }
}
