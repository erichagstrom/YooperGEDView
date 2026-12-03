<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Http\Request;
use YooperGEDView\Http\Source;

#[CoversClass(Request::class)]
final class RequestTest extends TestCase
{
    private const string XREF = '[A-Za-z0-9:_-]+';

    public function testAValueIsGivenOutOnlyFromWhereItIsAskedFor(): void
    {
        $request = new Request(['pid' => 'I1'], ['pid' => 'I2'], ['pid' => 'I3']);

        self::assertSame('I1', $request->matching(Source::Query, 'pid', self::XREF));
        self::assertSame('I2', $request->matching(Source::Form, 'pid', self::XREF));
        self::assertSame('I3', $request->matching(Source::Cookie, 'pid', self::XREF));
    }

    public function testTheFormsFieldComesBeforeTheAddressAndACookieIsNeverLookedAt(): void
    {
        self::assertSame('I2', (new Request(['pid' => 'I1'], ['pid' => 'I2'], ['pid' => 'I3']))->matching(Source::FormOrQuery, 'pid', self::XREF));
        self::assertSame('I1', (new Request(['pid' => 'I1'], [], ['pid' => 'I3']))->matching(Source::FormOrQuery, 'pid', self::XREF));
        self::assertNull((new Request([], [], ['pid' => 'I3']))->matching(Source::FormOrQuery, 'pid', self::XREF));
        self::assertFalse((new Request([], [], ['pid' => 'I3']))->has(Source::FormOrQuery, 'pid'));
    }

    public function testAFormsFieldThatDoesNotMatchIsNotReplacedByTheAddress(): void
    {
        $request = new Request(['pid' => 'I1'], ['pid' => '<script>'], []);

        self::assertSame('none', $request->matching(Source::FormOrQuery, 'pid', self::XREF, 'none'));
    }

    public function testTheWholeValueMustMatch(): void
    {
        $request = new Request(['pid' => 'I1 OR 1=1', 'tag' => 'BIRT', 'empty' => ''], [], []);

        self::assertNull($request->matching(Source::Query, 'pid', self::XREF));
        self::assertSame('BIRT', $request->matching(Source::Query, 'tag', '[_A-Z][_A-Z0-9]*'));
        self::assertSame('fallback', $request->matching(Source::Query, 'empty', self::XREF, 'fallback'));
        self::assertSame('fallback', $request->matching(Source::Query, 'missing', self::XREF, 'fallback'));
    }

    public function testSpacesAroundAValueThatMatchesAreRemoved(): void
    {
        $request = new Request(['name' => '  Aino Mäki '], [], []);

        self::assertSame('Aino Mäki', $request->matching(Source::Query, 'name', '[^<>"&%{};]+'));
    }

    public function testAPatternMayHoldTheCharacterThatDelimitsIt(): void
    {
        $request = new Request(['path' => 'a~b', 'other' => 'a/b'], [], []);

        self::assertSame('a~b', $request->matching(Source::Query, 'path', '[a-z~]+'));
        self::assertNull($request->matching(Source::Query, 'other', '[a-z~]+'));
    }

    public function testAListIsGivenOutWhenEveryValueInItMatches(): void
    {
        $request = new Request(['pids' => ['I1', ' I2 ', ['I3']], 'mixed' => ['I1', '<b>']], [], []);

        self::assertSame(['I1', 'I2', ['I3']], $request->matching(Source::Query, 'pids', '\s*[A-Z0-9]+\s*'));
        self::assertNull($request->matching(Source::Query, 'mixed', self::XREF));
    }

    public function testANumberAPagePutInPlaceOfATextIsReadAsText(): void
    {
        $request = new Request(['count' => 5, 'list' => ['I1', 5]], [], []);

        self::assertSame('5', $request->matching(Source::Query, 'count', '\d+'));
        self::assertSame(['I1', '5'], $request->matching(Source::Query, 'list', '.*'));
        self::assertSame(5, $request->integer(Source::Query, 'count', 1, 10, 2));
    }

    public function testAValueThatIsNeitherTextNorAListIsNotGivenOut(): void
    {
        $request = new Request(['nothing' => null, 'list' => ['I1', null]], [], []);

        self::assertSame('none', $request->matching(Source::Query, 'nothing', '.*', 'none'));
        self::assertNull($request->matching(Source::Query, 'list', '.*'));
        self::assertTrue($request->has(Source::Query, 'nothing'));
    }

    public function testAnUncheckedValueIsExactlyWhatWasSent(): void
    {
        $request = new Request(['note' => " <b>It's</b> 50% \n", 'list' => [' a ']], ['note' => ''], ['note' => 'from a cookie']);

        self::assertSame(" <b>It's</b> 50% \n", $request->unchecked(Source::Query, 'note'));
        self::assertSame('', $request->unchecked(Source::FormOrQuery, 'note'));
        self::assertSame([' a '], $request->unchecked(Source::FormOrQuery, 'list'));
        self::assertNull($request->unchecked(Source::Form, 'list'));
        self::assertNull($request->unchecked(Source::Query, 'missing'));
    }

    public function testEverythingSentInOnePlaceIsGivenOutAsItWasSent(): void
    {
        $request = new Request(['a' => ' 1 ', 'b' => ['x']], ['b' => 'form', 'c' => '<i>'], ['d' => 'cookie']);

        self::assertSame(['a' => ' 1 ', 'b' => ['x']], $request->allUnchecked(Source::Query));
        self::assertSame(['b' => 'form', 'c' => '<i>'], $request->allUnchecked(Source::Form));
        self::assertSame(['d' => 'cookie'], $request->allUnchecked(Source::Cookie));
        self::assertSame(['a' => ' 1 ', 'b' => 'form', 'c' => '<i>'], $request->allUnchecked(Source::FormOrQuery));
    }

    public function testOneOfAFewValues(): void
    {
        $request = new Request(['show' => 'yes', 'other' => 'yesterday'], [], []);

        self::assertSame('yes', $request->oneOf(Source::Query, 'show', ['no', 'yes']));
        self::assertSame('no', $request->oneOf(Source::Query, 'other', ['no', 'yes'], 'no'));
        self::assertSame('no', $request->oneOf(Source::Query, 'missing', ['no', 'yes'], 'no'));
    }

    public function testAWholeNumberIsBroughtWithinItsLimits(): void
    {
        $request = new Request(['a' => '7', 'b' => '-3', 'c' => '500', 'd' => 'seven', 'e' => ['7'], 'f' => '99999999999999999999'], [], []);

        self::assertSame(7, $request->integer(Source::Query, 'a', 1, 10, 5));
        self::assertSame(1, $request->integer(Source::Query, 'b', 1, 10, 5));
        self::assertSame(10, $request->integer(Source::Query, 'c', 1, 10, 5));
        self::assertSame(5, $request->integer(Source::Query, 'd', 1, 10, 5));
        self::assertSame(5, $request->integer(Source::Query, 'e', 1, 10, 5));
        self::assertSame(5, $request->integer(Source::Query, 'f', 1, 10, 5));
        self::assertSame(5, $request->integer(Source::Query, 'missing', 1, 10, 5));
        self::assertSame(10, $request->integer(Source::Query, 'missing', 1, 10, 50));
    }
}
