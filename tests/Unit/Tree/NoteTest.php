<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Unit\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\NameLines;
use YooperGEDView\Tree\Note;

/**
 * What is expected is what PhpGedView 4.3.0 read from the same texts (decision 262).
 */
#[CoversClass(Note::class)]
#[UsesClass(NameLines::class)]
final class NoteTest extends TestCase
{
    public function testANoteGoesByTheTextOnItsOwnLine(): void
    {
        $note = new Note("0 @N1@ NOTE The first line of a note\n1 CONT the second\n1 ROMN In roman");

        self::assertSame([
            ['type' => 'NOTE', 'value' => 'The first line of a note', 'lines' => "0 @N1@ NOTE The first line of a note\n1 CONT the second\n1 ROMN In roman"],
            ['type' => 'ROMN', 'value' => 'In roman', 'lines' => '1 ROMN In roman'],
        ], $note->names());
    }

    public function testANoteThatBeginsOnTheNextLineHasNoName(): void
    {
        self::assertSame([], (new Note("0 @N1@ NOTE\n1 CONT the second"))->names());
        self::assertSame([], (new Note("0 @I1@ INDI\n1 NOTE inside a person"))->names());
    }
}
