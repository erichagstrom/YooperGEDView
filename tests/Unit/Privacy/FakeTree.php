<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Privacy;

use YooperGEDView\Privacy\Tree;

/**
 * A made-up tree for the privacy rules to ask. A person is dead if the record has a death; a family's
 * parents are read from its record.
 */
final class FakeTree implements Tree
{
    /** @var list<array{string, bool}> every question about who is dead: the record, and whether the answer may be kept */
    public array $askedIfDead = [];

    /** @var list<array{string, string, bool, int}> every question about who is related */
    public array $askedIfRelated = [];

    /**
     * @param array<string, string>                $records ID => record
     * @param array<string, array<string, string>> $media   media ID => ID => kind of record
     * @param array<string, list<string>>          $notes   note ID => IDs of the records that point to it
     * @param list<string>                         $related the IDs of the user's relatives
     * @param array<string, string>                $choices what the user chose, by name
     */
    public function __construct(
        private readonly array $records = [],
        private readonly array $media = [],
        private readonly array $notes = [],
        private readonly array $related = [],
        private readonly array $choices = [],
    ) {}

    public function record(string $id): string
    {
        return $this->records[$id] ?? '';
    }

    public function person(string $id): string
    {
        return str_contains($this->record($id), ' INDI') ? $this->record($id) : '';
    }

    public function family(string $id): string
    {
        return str_contains($this->record($id), ' FAM') ? $this->record($id) : '';
    }

    public function kindOf(string $id): string
    {
        return preg_match('/^0 @\w+@ (\w+)/', $this->record($id), $match) === 1 ? $match[1] : '';
    }

    public function source(string $id): string
    {
        return str_contains($this->record($id), ' SOUR') ? $this->record($id) : '';
    }

    public function parents(string $family): ?array
    {
        if (!isset($this->records[$family])) {
            return null;
        }

        return [
            'HUSB' => preg_match('/1 HUSB @(\w+)@/', $this->records[$family], $match) === 1 ? $match[1] : '',
            'WIFE' => preg_match('/1 WIFE @(\w+)@/', $this->records[$family], $match) === 1 ? $match[1] : '',
        ];
    }

    public function recordsWithMedia(string $media): array
    {
        return $this->media[$media] ?? [];
    }

    public function recordsWithNote(string $note): array
    {
        return $this->notes[$note] ?? [];
    }

    public function isDead(string $record, bool $keep): bool
    {
        $this->askedIfDead[] = [$record, $keep];

        return str_contains($record, "\n1 DEAT");
    }

    public function related(string $from, string $to, bool $byMarriage, int $steps): bool
    {
        $this->askedIfRelated[] = [$from, $to, $byMarriage, $steps];

        return in_array($to, $this->related, true);
    }

    public function relationChoice(string $name): string
    {
        return $this->choices[$name] ?? '';
    }
}
