<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * A person as the person's record says: read from the text and from nothing else. No database, no settings,
 * no language, and no question of who may see what; whoever holds the text has answered that already.
 *
 * It holds what the inherited Person class asks of a record's text: the names, the sex, the dates and places
 * of an event, and the families the person is a spouse or a child in (decisions 258 and 260). What a page
 * shows of them, and whether the families are there and may be seen, is still worked out there.
 */
final readonly class Person
{
    /**
     * @param string $text the person's record
     */
    public function __construct(private string $text) {}

    /**
     * The names as the index of names keeps them: see PersonNames.
     *
     * @return list<array{type: string, sort: string, fullNN: string, listNN: string, surname: string, surn: string, givn: string}>
     */
    public function names(): array
    {
        return PersonNames::inRecord($this->text);
    }

    /**
     * M, F, or U when the record says neither.
     */
    public function sex(): string
    {
        return preg_match('/\n1 SEX ([MF])/', $this->text, $match) === 1 ? $match[1] : 'U';
    }

    /**
     * The IDs of the families the person is a spouse in, in the record's order.
     *
     * @return list<string>
     */
    public function spouseFamilyIds(): array
    {
        preg_match_all('/\n1 FAMS @([A-Za-z0-9:_-]+)@/', $this->text, $found);

        return $found[1];
    }

    /**
     * The IDs of the families the person is a child in, in the record's order.
     *
     * @return list<string>
     */
    public function childFamilyIds(): array
    {
        preg_match_all('/\n1 FAMC @([A-Za-z0-9:_-]+)@/', $this->text, $found);

        return $found[1];
    }

    /**
     * Which of the families the person is a child in counts as the first: one marked "2 _PRIMARY Y", else
     * one by birth ("2 PEDI birth"), else one that says nothing of the kind, else the first.
     *
     * @param list<string> $ids the families to choose among, in the order to try them: those of
     *                          childFamilyIds() that are there and may be seen
     *
     * @return string|null null when there are none to choose among
     */
    public function primaryChildFamilyId(array $ids): ?string
    {
        if (count($ids) < 2) {
            return $ids[0] ?? null;
        }
        foreach (['(?:2 _PRIMARY Y)' => true, '(?:2 PEDI birth)' => true, '(?:2 PEDI)' => false] as $marked => $wanted) {
            foreach ($ids as $id) {
                $found = preg_match('/\n1 FAMC @' . preg_quote($id, '/') . '@\n(?:[2-9].*\n)*' . $marked . '/', $this->text) === 1;
                if ($found === $wanted) {
                    return $id;
                }
            }
        }

        return $ids[0];
    }

    /**
     * How the person is a child of a family, as "2 PEDI" under the line of that family says: "adopted",
     * "foster", "sealing" or whatever is written; an empty text for "birth". Null when nothing is said.
     */
    public function childFamilyPedigree(string $familyId): ?string
    {
        $pedigree = GedcomLines::value('PEDI', 2, GedcomLines::part(1, '1 FAMC @' . $familyId . '@', $this->text), false);

        return $pedigree === 'birth' ? '' : $pedigree;
    }

    /**
     * The date, as written, of every fact of one kind: see Facts.
     *
     * @param string $kind the fact's tag: BIRT, DEAT, ...
     *
     * @return list<string>
     */
    public function dateTexts(string $kind): array
    {
        return Facts::dateTexts($this->text, $kind);
    }

    /**
     * The places, as written, of the facts of one kind: see Facts.
     *
     * @return list<string>
     */
    public function placeTexts(string $kind): array
    {
        return Facts::placeTexts($this->text, $kind);
    }
}
