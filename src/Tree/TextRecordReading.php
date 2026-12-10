<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use YooperGEDView\Privacy\AliveOrDead;
use YooperGEDView\Text\IndexUpperCase;
use YooperGEDView\Text\SoundsLike;

/**
 * What saving a record needs to know of it, read from the record's text and three things it is told: whether
 * the tree goes by the numbers another program gave its people, the age nobody is taken to live beyond, and
 * the year it is. Nothing is asked of the database, of a setting read from elsewhere or of who is looking.
 *
 * The names by a record's kind: a person's are PersonNames; a source's its titles ("1 TITL"), a repository's
 * its names ("1 NAME"), a media object's its titles ("1 TITL", or "2 TITL" under the file where there is
 * none), each with the other spellings under it; a record of any other kind, and one with no such line, goes
 * by its ID, a media object by the name of its file. A family has none here: the index of names keeps none for it.
 */
final readonly class TextRecordReading implements RecordReading
{
    /**
     * @param string $type        the record's kind: INDI, FAM, SOUR, REPO, OBJE or any other
     * @param bool   $numberIsRin whether a person's other number is the one in "1 RIN"; else it is the ID
     * @param int    $oldestAge   the age nobody is taken to live beyond
     * @param int    $year        the year it is
     */
    public function __construct(
        private string $id,
        private string $type,
        private string $text,
        private bool $numberIsRin,
        private int $oldestAge,
        private int $year,
    ) {}

    public function names(): array
    {
        // The head and the end of a file are records with no ID, and have no name.
        if ($this->id === '' || preg_match('/^0 @[A-Za-z0-9:_-]+@ /', $this->text) !== 1) {
            return [];
        }

        return match ($this->type) {
            'INDI' => (new Person($this->text))->names(),
            'FAM' => [],
            'SOUR' => $this->named((new Source($this->text))->titles()),
            'REPO' => $this->named((new Repository($this->text))->names()),
            'OBJE' => $this->named((new MediaObject($this->text))->titles()),
            default => [$this->name($this->type, $this->nameless())],
        };
    }

    public function dates(string $text): array
    {
        return IndexedDates::inText($text);
    }

    public function isKnownFact(string $tag): bool
    {
        return KnownFacts::has($tag);
    }

    public function soundsLike(string $name): string
    {
        return SoundsLike::plain($name);
    }

    public function soundsLikeDm(string $name): string
    {
        return SoundsLike::daitchMokotoff($name);
    }

    public function sex(): string
    {
        return (new Person($this->text))->sex();
    }

    /**
     * Whether the person is dead as far as the person's own record says: 1, 0, or -1 where it does not say
     * and the relatives would have to be asked, which is left to the first page that needs to know.
     */
    public function dead(): int
    {
        if (preg_match('/^0 @([A-Za-z0-9:_-]+)@ INDI/', $this->text, $match) !== 1) {
            return 0;
        }
        $nobody = static fn(string $id): string => '';
        $rule = new AliveOrDead($nobody, $nobody, static fn(string $id): ?array => null, IndexedDates::gregorianYear(...));
        $dead = $rule->isDead($this->text, $match[1], $this->year, $this->oldestAge, true, true, false);

        return $dead === null ? -1 : (int) $dead;
    }

    public function otherNumber(): string
    {
        if ($this->numberIsRin && preg_match('/\n1 RIN (.+)/', $this->text, $match) === 1) {
            return $match[1];
        }

        return $this->id;
    }

    /**
     * The names found on the record's naming lines; a record with none goes by what nameless() says.
     *
     * @param list<array{type: string, value: string, lines: string}> $found
     *
     * @return list<array{type: string, full: string, list: string, sort: string}>
     */
    private function named(array $found): array
    {
        if ($found === []) {
            return [$this->name($this->type, $this->nameless())];
        }

        return array_map(fn(array $name): array => $this->name($name['type'], $name['value']), $found);
    }

    /** What a record with no name goes by: a media object by its file's name in upper case, any other by its ID. */
    private function nameless(): string
    {
        if ($this->type !== 'OBJE') {
            return $this->id;
        }

        return IndexUpperCase::of(basename(preg_match('/\n1 FILE (.*)/', $this->text, $match) === 1 ? trim($match[1]) : ''));
    }

    /**
     * A name that is one text: shown as it is, and sorted with its numbers filled to ten digits, so that
     * "Census 1900, page 9" comes before "page 10".
     *
     * @return array{type: string, full: string, list: string, sort: string}
     */
    private function name(string $type, string $name): array
    {
        // A name of "0" says nothing.
        if ($name === '0') {
            $name = $this->nameless();
        }
        $sort = preg_replace_callback('/([0-9]+)/', static fn(array $number): string => substr('000000000' . $number[1], -10), $name);

        return ['type' => $type, 'full' => $name, 'list' => $name, 'sort' => (string) $sort];
    }
}
