<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Http\Routes;

#[CoversClass(Routes::class)]
final class RoutesTest extends TestCase
{
    /** Files in the program's folder that other code includes and nobody asks for. */
    private const array NOT_PAGES = ['config.php', 'config_gedcom.php', 'privacy.php', Routes::FRONT];

    public function testEveryScriptInTheProgramsFolderIsAPageOrKnownNotToBeOne(): void
    {
        $files = array_map(basename(...), (array) glob(__DIR__ . '/../../../app/*.php'));
        sort($files);
        $listed = array_merge(Routes::PAGES, self::NOT_PAGES);
        sort($listed);

        self::assertSame($files, $listed);
    }

    public function testAPageIsFoundByItsAddress(): void
    {
        self::assertSame(['page' => 'individual.php', 'scriptName' => '/individual.php'], (new Routes())->resolve('/individual.php?pid=I1&ged=sample.ged', '/front.php'));
    }

    public function testTheSitesAddressAloneIsItsFirstPage(): void
    {
        self::assertSame(['page' => 'index.php', 'scriptName' => '/index.php'], (new Routes())->resolve('/', '/front.php'));
        self::assertSame(['page' => 'index.php', 'scriptName' => '/index.php'], (new Routes())->resolve('/?ctype=gedcom', '/front.php'));
    }

    public function testEverythingUnderMediaGoesToTheCheckOfWhoIsAsking(): void
    {
        self::assertSame(['page' => 'mediafirewall.php', 'scriptName' => '/media/thumbs/photo.jpg'], (new Routes())->resolve('/media/thumbs/photo.jpg', '/front.php'));
        self::assertSame(['page' => 'mediafirewall.php', 'scriptName' => '/media/shell.php'], (new Routes())->resolve('/media/shell.php', '/front.php'));
    }

    public function testASiteInAFolderIsFoundFromWhereTheFrontControllerIs(): void
    {
        $routes = new Routes();

        self::assertSame(['page' => 'family.php', 'scriptName' => '/tree/family.php'], $routes->resolve('/tree/family.php?famid=F1', '/tree/front.php'));
        self::assertSame(['page' => 'index.php', 'scriptName' => '/tree/index.php'], $routes->resolve('/tree/', '/tree/front.php'));
        self::assertSame(['page' => 'mediafirewall.php', 'scriptName' => '/tree/media/photo.jpg'], $routes->resolve('/tree/media/photo.jpg', '/tree/front.php'));
        self::assertNull($routes->resolve('/elsewhere/family.php', '/tree/front.php'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notPages(): iterable
    {
        yield 'the settings, which every page includes' => ['/config.php'];
        yield 'the front controller itself' => ['/front.php'];
        yield 'a file that is only included' => ['/includes/session.php'];
        yield 'a block' => ['/blocks/login_block.php'];
        yield 'a theme file' => ['/themes/standard/header.php'];
        yield 'a page in a folder it is not in' => ['/includes/index.php'];
        yield 'a page with more after its name' => ['/index.php/extra'];
        yield 'a page in other letters' => ['/INDEX.PHP'];
        yield 'a way out of the folder' => ['/../vendor/autoload.php'];
        yield 'a page that does not exist' => ['/nothing.php'];
        yield 'no path at all' => ['index.php'];
        yield 'an address that is not one' => ['//'];
    }

    #[DataProvider('notPages')]
    public function testAnythingElseIsNotFound(string $address): void
    {
        self::assertNull((new Routes())->resolve($address, '/front.php'));
    }
}
