<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * A family as the family's record says: read from the text and from nothing else. No database, no settings,
 * and no question of who may see what; whoever holds the text has answered that already.
 *
 * It holds what the inherited Family class asks of a record's text (decision 261). Who the partners and the
 * children are, whether they are there and which of the partners is the husband is still worked out there.
 */
final readonly class Family
{
    /** The kinds of event that end a marriage: PhpGedView's PGV_EVENTS_DIV. */
    private const string ENDINGS = 'DIV|ANUL|_SEPR';

    /**
     * @param string $text the family's record
     */
    public function __construct(private string $text) {}

    /**
     * The ID on the first "1 HUSB" line, or null. As PhpGedView: whatever stands between the first and the
     * last "@" of the line.
     */
    public function husbandId(): ?string
    {
        return preg_match('/^1 HUSB @(.+)@/m', $this->text, $found) === 1 ? $found[1] : null;
    }

    /**
     * The ID on the first "1 WIFE" line, or null.
     */
    public function wifeId(): ?string
    {
        return preg_match('/^1 WIFE @(.+)@/m', $this->text, $found) === 1 ? $found[1] : null;
    }

    /**
     * The IDs of the children, in the record's order. As PhpGedView lists them: any "1 CHIL @...@" in the
     * text, however spaced and wherever on a line it stands, and an empty ID counts.
     *
     * @return list<string>
     */
    public function childIds(): array
    {
        preg_match_all('/1\s*CHIL\s*@(.*)@/', $this->text, $found);

        return array_map(trim(...), $found[1]);
    }

    /**
     * How many children the record says the family had: the number on "1 NCHI" as written, else the number
     * of lines that start "1 CHIL @...@".
     *
     * @return numeric-string
     */
    public function numberOfChildren(): string
    {
        if (preg_match('/^1 NCHI (\d+)/m', $this->text, $found) === 1) {
            return $found[1];
        }

        preg_match_all('/^1 CHIL @(.+)@/m', $this->text, $found);

        return (string) count($found[0]);
    }

    /**
     * Whether the record has a divorce, an annulment or a separation: the line alone, or with "Y".
     */
    public function divorced(): bool
    {
        return preg_match('/\n1 (' . self::ENDINGS . ')( Y|\n)/', $this->text) === 1;
    }

    /**
     * Whether the record says the two never married ("1 _NMR").
     */
    public function notMarried(): bool
    {
        return preg_match('/\n1 _NMR( Y|\n)/', $this->text) === 1;
    }

    /**
     * The first marriage ("1 MARR") with the lines under it; an empty text when there is none.
     */
    public function marriageText(): string
    {
        return trim(GedcomLines::part(1, '1 MARR', $this->text));
    }

    /**
     * The dates, as written, of the events of one kind (MARR, MARB, DIV, ...): see Facts.
     *
     * @return list<string>
     */
    public function dateTexts(string $kind): array
    {
        return Facts::dateTexts($this->text, $kind);
    }

    /**
     * The places, as written, of the events of one kind: see Facts.
     *
     * @return list<string>
     */
    public function placeTexts(string $kind): array
    {
        return Facts::placeTexts($this->text, $kind);
    }
}
