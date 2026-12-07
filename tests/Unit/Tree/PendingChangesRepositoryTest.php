<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use InvalidArgumentException;
use JsonException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\PendingChangesRepository;

#[CoversClass(PendingChangesRepository::class)]
final class PendingChangesRepositoryTest extends TestCase
{
    private PDO $database;

    protected function setUp(): void
    {
        // The same columns as app/includes/db_schema/db_schema_19_20.php creates.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec(
            'CREATE TABLE pgv_pending_change (change_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, record_key VARCHAR(255) NOT NULL,'
            . ' change_data TEXT NOT NULL)',
        );
    }

    /**
     * @return array<string, string>
     */
    private static function edit(string $record, string $text, string $user = 'anna'): array
    {
        return ['gid' => $record, 'gedcom' => 'tree.ged', 'type' => 'replace', 'status' => 'submitted', 'user' => $user, 'time' => '1700000000', 'undo' => $text];
    }

    private function editor(): PendingChangesRepository
    {
        return new PendingChangesRepository($this->database, 'pgv_');
    }

    private function rows(): int
    {
        return (int) $this->database->query('SELECT COUNT(*) FROM pgv_pending_change')->fetchColumn();
    }

    public function testNothingPendingIsAnEmptyList(): void
    {
        self::assertSame([], $this->editor()->load());
    }

    public function testEditsComeBackByRecordInTheOrderTheyWereMade(): void
    {
        $changes = [
            'I1_tree.ged' => [self::edit('I1', "0 @I1@ INDI\n1 NAME Aino /Mäki/"), self::edit('I1', "0 @I1@ INDI\n1 NAME Aino \"Ada\" /Mäki/")],
            'F1_tree.ged' => [self::edit('F1', '0 @F1@ FAM')],
        ];

        $this->editor()->store($changes);

        self::assertSame($changes, $this->editor()->load());
    }

    public function testAnEditAnotherEditorSavedInTheMeantimeIsNotLost(): void
    {
        $anna = $this->editor();
        $bertil = $this->editor();
        $annas = $anna->load();
        $bertils = $bertil->load();

        $annas['I1_tree.ged'][] = self::edit('I1', '0 @I1@ INDI');
        $anna->store($annas);
        $bertils['I2_tree.ged'][] = self::edit('I2', '0 @I2@ INDI', 'bertil');
        $bertil->store($bertils);

        self::assertSame(['I1_tree.ged', 'I2_tree.ged'], array_keys($this->editor()->load()));
    }

    public function testAnEditAnotherEditorAcceptedInTheMeantimeDoesNotComeBack(): void
    {
        $this->editor()->store(['I1_tree.ged' => [self::edit('I1', '0 @I1@ INDI')]]);
        $anna = $this->editor();
        $bertil = $this->editor();
        $annas = $anna->load();
        $bertils = $bertil->load();

        unset($bertils['I1_tree.ged']);
        $bertil->store($bertils);
        $annas['I2_tree.ged'][] = self::edit('I2', '0 @I2@ INDI');
        $anna->store($annas);

        self::assertSame(['I2_tree.ged'], array_keys($this->editor()->load()));
    }

    public function testAcceptingARecordRemovesItsRowsAndUndoingRemovesTheLast(): void
    {
        $editor = $this->editor();
        $editor->store([
            'I1_tree.ged' => [self::edit('I1', 'first'), self::edit('I1', 'second')],
            'I2_tree.ged' => [self::edit('I2', 'other')],
        ]);
        $changes = $editor->load();

        array_pop($changes['I1_tree.ged']);
        unset($changes['I2_tree.ged']);
        $editor->store($changes);

        self::assertSame(['I1_tree.ged' => [self::edit('I1', 'first')]], $this->editor()->load());
        self::assertSame(1, $this->rows());
    }

    public function testAnEditChangedInPlaceKeepsItsPlaceAmongTheRecordsEdits(): void
    {
        $editor = $this->editor();
        $editor->store(['I1_tree.ged' => [self::edit('I1', 'first'), self::edit('I1', 'second'), self::edit('I1', 'third')]]);
        $changes = $editor->load();

        $changes['I1_tree.ged'][1]['undo'] = 'second, corrected';
        $editor->store($changes);
        $editor->store($changes);

        self::assertSame(['first', 'second, corrected', 'third'], array_column($this->editor()->load()['I1_tree.ged'], 'undo'));
        self::assertSame(3, $this->rows());
    }

    public function testStoringTwiceWithoutReadingAddsNothingTwice(): void
    {
        $editor = $this->editor();
        $changes = ['I1_tree.ged' => [self::edit('I1', 'first')], 'I9_tree.ged' => []];

        $editor->store($changes);
        $changes['I1_tree.ged'][] = self::edit('I1', 'second');
        $editor->store($changes);

        self::assertSame(2, $this->rows());
        self::assertSame(['I1_tree.ged'], array_keys($this->editor()->load()));
    }

    public function testARowThatHoldsNoEditIsNeitherGivenOutNorRemoved(): void
    {
        $this->database->exec("INSERT INTO pgv_pending_change (record_key, change_data) VALUES ('I1_tree.ged', 'not json'), ('I1_tree.ged', '\"a text\"')");
        $editor = $this->editor();

        self::assertSame([], $editor->load());
        $editor->store([]);

        self::assertSame(2, $this->rows());
    }

    public function testWhatIsNotAListOfEditsIsNotStored(): void
    {
        $this->editor()->store(['I1_tree.ged' => 'a text', 'I2_tree.ged' => ['a text', self::edit('I2', 'kept')]]);

        self::assertSame(['I2_tree.ged' => [self::edit('I2', 'kept')]], $this->editor()->load());
    }

    public function testNothingChangesWhenAnEditCannotBeWritten(): void
    {
        $editor = $this->editor();
        $editor->store(['I1_tree.ged' => [self::edit('I1', 'first')]]);
        $changes = $editor->load();
        unset($changes['I1_tree.ged']);
        $changes['I2_tree.ged'] = [['undo' => NAN]];

        try {
            $editor->store($changes);
            self::fail('The edit was written.');
        } catch (JsonException) {
            self::assertSame(['I1_tree.ged'], array_keys($this->editor()->load()));
        }
    }

    public function testNothingChangesWhenARowCannotBeAdded(): void
    {
        $editor = $this->editor();
        $editor->store(['I1_tree.ged' => [self::edit('I1', 'first')]]);
        $changes = $editor->load();
        unset($changes['I1_tree.ged']);
        $changes['I2_tree.ged'] = [self::edit('I2', 'refused')];
        $this->database->exec("CREATE TRIGGER refuse BEFORE INSERT ON pgv_pending_change BEGIN SELECT RAISE(ABORT, 'refused for the test'); END");

        try {
            $editor->store($changes);
            self::fail('The save went through.');
        } catch (\PDOException) {
            self::assertSame(['I1_tree.ged'], array_keys($this->editor()->load()));
        }
    }

    public function testAStoreInsideALargerSaveIsUndoneWithItAndLoadingAgainMakesTheNextStoreRight(): void
    {
        $editor = $this->editor();
        $editor->store(['I1_tree.ged' => [self::edit('I1', 'first')], 'I2_tree.ged' => [self::edit('I2', 'second')]]);
        $changes = $editor->load();
        unset($changes['I1_tree.ged']);

        $this->database->beginTransaction();
        $editor->store($changes);
        self::assertTrue($this->database->inTransaction());
        $this->database->rollBack();

        self::assertSame(2, $this->rows());
        $changes = $editor->load();
        unset($changes['I2_tree.ged']);
        $editor->store($changes);
        self::assertSame(['I1_tree.ged'], array_keys($this->editor()->load()));
        self::assertSame(1, $this->rows());
    }

    public function testTextThatIsNotUtf8IsStoredWithTheWrongBytesReplaced(): void
    {
        $this->editor()->store(['I1_tree.ged' => [self::edit('I1', "1 NAME M\xE4ki")]]);

        self::assertSame("1 NAME M\u{FFFD}ki", $this->editor()->load()['I1_tree.ged'][0]['undo']);
    }

    public function testATablePrefixThatIsNotANameIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PendingChangesRepository($this->database, 'pgv_; DROP TABLE x');
    }
}
