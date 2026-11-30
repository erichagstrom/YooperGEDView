<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Log;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Log\SiteLog;

#[CoversClass(SiteLog::class)]
final class SiteLogTest extends TestCase
{
    private const int NOW = 1_700_000_000;

    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/site-log-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->folder . '/*') ?: []);
        rmdir($this->folder);
    }

    private function file(): string
    {
        return $this->folder . '/pgv-' . date('Ym', self::NOW) . '.log';
    }

    public function testALineHasTheShapeOfTheSitesOwn(): void
    {
        self::assertTrue((new SiteLog($this->folder))->add('User anna was approved', self::NOW));

        self::assertSame(date('d.m.Y H:i:s', self::NOW) . " - cli - bin/yooper - User anna was approved\n", file_get_contents($this->file()));
    }

    public function testLinesAreAddedToWhatIsThere(): void
    {
        file_put_contents($this->file(), "01.11.2023 10:00:00 - 127.0.0.1 - admin - Login Successful\n");

        (new SiteLog($this->folder . '/'))->add('first', self::NOW);
        (new SiteLog($this->folder))->add('second', self::NOW + 1);

        $lines = file($this->file(), FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertCount(3, $lines);
        self::assertStringEndsWith('Login Successful', $lines[0]);
        self::assertStringEndsWith(' - first', $lines[1]);
        self::assertStringEndsWith(' - second', $lines[2]);
    }

    public function testATextWithLineBreaksStaysOneLine(): void
    {
        (new SiteLog($this->folder))->add("User anna\n01.01.2000 00:00:00 - 127.0.0.1 - admin - forged\r\nline", self::NOW);

        self::assertSame(1, substr_count((string) file_get_contents($this->file()), "\n"));
    }

    public function testNothingIsWrittenWhereThereIsNoFolder(): void
    {
        self::assertFalse((new SiteLog($this->folder . '/not-there'))->add('anything', self::NOW));
        self::assertDirectoryDoesNotExist($this->folder . '/not-there');
    }
}
