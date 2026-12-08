<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\IndexText;
use YooperGEDView\Tree\RecordRows;

/**
 * The names of a record. What is expected is what PhpGedView 4.3.0 writes, but for what does not fit the table
 * (decision 179).
 */
#[CoversClass(RecordRows::class)]
#[CoversClass(IndexText::class)]
final class RecordRowsNamesTest extends TestCase
{
    private const string COLUMNS = 'n_file, n_id, n_num, n_type, n_sort, n_full, n_list, n_surname, n_surn, n_givn, n_soundex_givn_std, n_soundex_surn_std, n_soundex_givn_dm, n_soundex_surn_dm';

    private PDO $database;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec(
            'CREATE TABLE pgv_name (n_file INTEGER NOT NULL, n_id TEXT NOT NULL, n_num INTEGER NOT NULL, n_type TEXT NOT NULL, n_sort TEXT, n_full TEXT, n_list TEXT,'
            . ' n_surname TEXT, n_surn TEXT, n_givn TEXT, n_soundex_givn_std TEXT, n_soundex_surn_std TEXT, n_soundex_givn_dm TEXT, n_soundex_surn_dm TEXT)',
        );
    }

    /**
     * Writes names with two made-up ways to tell how one sounds: its first letter, and its letters backwards.
     *
     * @param array<int|string, array<string, string|null>> $names
     */
    private function write(string $type, array $names, int $tree = 1, string $id = 'X1'): void
    {
        (new RecordRows($this->database, 'pgv_'))->writeNames(
            $tree,
            $id,
            $type,
            $names,
            static fn(string $name): string => substr($name, 0, 1),
            static fn(string $name): string => strrev($name),
        );
    }

    /**
     * @return array<string, string>
     */
    private static function person(string $given, string $surname, string $type = 'NAME'): array
    {
        return [
            'type' => $type, 'sort' => "$surname,$given", 'full' => "<b>$given $surname</b>", 'list' => "<b>$surname, $given</b>",
            'fullNN' => "$given $surname", 'listNN' => "$surname, $given", 'surname' => $surname, 'surn' => strtoupper($surname), 'givn' => $given,
        ];
    }

    /**
     * @return list<list<mixed>>
     */
    private function names(string $columns = self::COLUMNS): array
    {
        $statement = $this->database->query("SELECT $columns FROM pgv_name ORDER BY n_id, n_num");
        $found = [];
        foreach ($statement === false ? [] : $statement->fetchAll(PDO::FETCH_NUM) as $row) {
            $found[] = is_array($row) ? array_values($row) : [];
        }

        return $found;
    }

    public function testAPersonsNameIsKeptInEveryFormWithHowItSounds(): void
    {
        $this->write('INDI', [self::person('Aino', 'Kivela')], 3, 'I1');

        self::assertSame(
            [[3, 'I1', 0, 'NAME', 'Kivela,Aino', 'Aino Kivela', 'Kivela, Aino', 'Kivela', 'KIVELA', 'Aino', "'A'", "'K'", "'oniA'", "'aleviK'"]],
            $this->names(),
        );
    }

    public function testEachNameOfAPersonIsARowNumberedInItsOrder(): void
    {
        $this->write('INDI', [self::person('Aino', 'Kivela'), self::person('Aino', 'Maki', '_MARNM')]);

        self::assertSame([[0, 'NAME', 'Kivela'], [1, '_MARNM', 'Maki']], $this->names('n_num, n_type, n_surname'));
    }

    public function testUnknownGivenNamesAndAnUnknownSurnameHaveNoSound(): void
    {
        $unknownGiven = self::person('@P.N.', 'Kivela');
        $unknownSurname = self::person('Aino', '@N.N.');
        $unknownSurname['surn'] = '@N.N.';

        $this->write('INDI', [$unknownGiven, $unknownSurname]);

        self::assertSame(
            [[null, "'K'", null, "'aleviK'"], ["'A'", null, "'oniA'", null]],
            $this->names('n_soundex_givn_std, n_soundex_surn_std, n_soundex_givn_dm, n_soundex_surn_dm'),
        );
    }

    public function testTheSurnamesSoundIsOfTheSurnameAsWrittenAndTheTestForUnknownIsOfItsPlainForm(): void
    {
        // As PhpGedView: "surn" is asked whether the surname is unknown, "surname" is what is sounded.
        $name = self::person('Aino', 'von Kivela');
        $name['surn'] = 'KIVELA';

        $this->write('INDI', [$name]);

        self::assertSame([["'v'", "'aleviK nov'"]], $this->names('n_soundex_surn_std, n_soundex_surn_dm'));
    }

    public function testAnyOtherRecordHasItsNameWithoutPartsOrSound(): void
    {
        $this->write('SOUR', [['type' => 'TITL', 'sort' => 'Parish register', 'full' => 'Parish register', 'list' => 'Parish register']], 2, 'S1');

        self::assertSame(
            [[2, 'S1', 0, 'TITL', 'Parish register', 'Parish register', 'Parish register', null, null, null, null, null, null, null]],
            $this->names(),
        );
    }

    public function testAFamilyHasNoNames(): void
    {
        $this->write('FAM', [['type' => 'NAME', 'sort' => 'x', 'full' => 'x', 'list' => 'x']]);

        self::assertSame([], $this->names());
    }

    public function testARecordWithoutNamesHasNoRow(): void
    {
        $this->write('INDI', []);

        self::assertSame([], $this->names());
    }

    public function testEachFormIsCutToWhatItsColumnHolds(): void
    {
        $long = str_repeat('é', 300);

        $this->write('INDI', [self::person($long, $long)]);

        $kept = $this->names('n_sort, n_full, n_list, n_surname, n_surn, n_givn')[0];
        foreach ($kept as $form) {
            self::assertIsString($form);
            self::assertSame(255, mb_strlen($form, 'UTF-8'));
        }
    }

    public function testTheSoundOfALongNameIsOfWhatIsKeptOfItAndIsCutItself(): void
    {
        $long = str_repeat('a', 254) . 'bc';

        $this->write('INDI', [self::person($long, 'Kivela')]);

        // Sounded backwards, the kept 255 letters start with "b"; with the quote before them that is 256, cut to 255.
        self::assertSame([["'b" . str_repeat('a', 253)]], $this->names('n_soundex_givn_dm'));
    }

    public function testANameWhoseKindIsTooLongIsLeftOutAndTheOthersKeepTheirNumbers(): void
    {
        $this->write('INDI', [self::person('Aino', 'Kivela'), self::person('Aino', 'Maki', '_ABCDEFGHIJKLMNOP'), self::person('Aino', 'Lahti', '_AKA')]);

        self::assertSame([[0, 'NAME'], [2, '_AKA']], $this->names('n_num, n_type'));
    }

    public function testAFormThatIsMissingIsKeptAsNone(): void
    {
        $this->write('NOTE', [['type' => 'NOTE', 'sort' => 'A note']]);

        self::assertSame([['A note', null, null]], $this->names('n_sort, n_full, n_list'));
    }
}
