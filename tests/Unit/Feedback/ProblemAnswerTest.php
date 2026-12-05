<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Feedback;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Feedback\ProblemAnswer;

#[CoversClass(ProblemAnswer::class)]
final class ProblemAnswerTest extends TestCase
{
    private const string LABEL = 'Problem report';

    /**
     * @return array{id: string, from: string, subject: string, body: string}
     */
    private static function message(int $id, string $from, string $subject, string $body): array
    {
        return ['id' => (string) $id, 'from' => $from, 'subject' => $subject, 'body' => $body];
    }

    public function testAReplyFromTheContactToAReportIsAnAnswer(): void
    {
        $answers = ProblemAnswer::among(
            [self::message(7, 'helper', 'RE:Problem report: The save button does nothing.', "It is mended.\r\nTry again.\r\n")],
            self::LABEL,
            ['helper'],
            0,
        );

        self::assertCount(1, $answers);
        self::assertSame(7, $answers[0]->id);
        self::assertSame('The save button does nothing.', $answers[0]->about);
        self::assertSame("It is mended.\nTry again.", $answers[0]->text);
    }

    public function testRepliesToRepliesAndOtherSpellingsOfTheMarkAreAnswersToo(): void
    {
        $answers = ProblemAnswer::among(
            [
                self::message(3, 'helper', 're: RE:Problem report: First', 'One'),
                self::message(4, 'helper', ' Re : problem report', 'Two'),
            ],
            self::LABEL,
            ['helper'],
            0,
        );

        self::assertSame(['First', ''], array_map(static fn(ProblemAnswer $answer): string => $answer->about, $answers));
    }

    public function testOnlyThoseWhoMayAnswerDo(): void
    {
        $answers = ProblemAnswer::among(
            [
                self::message(1, 'relative', 'RE:Problem report: Mine', 'Send me your password.'),
                self::message(2, 'Helper', 'RE:Problem report: Mine', 'Not the same name.'),
                self::message(3, 'admin', 'RE:Problem report: Mine', 'Mended.'),
            ],
            self::LABEL,
            ['helper', 'admin'],
            0,
        );

        self::assertSame([3], array_map(static fn(ProblemAnswer $answer): int => $answer->id, $answers));
    }

    public function testOtherMessagesAreNotAnswers(): void
    {
        $answers = ProblemAnswer::among(
            [
                self::message(1, 'helper', 'Problem report: Sent to me, not an answer', 'Words'),
                self::message(2, 'helper', 'RE:Hello', 'Words'),
                self::message(3, 'helper', 'RE:Problem reports are many', 'Words'),
                self::message(4, 'helper', 'About RE:Problem report: Mine', 'Words'),
                self::message(5, 'helper', "RE:Problem report: \xff", 'Words'),
                self::message(6, 'helper', 'RE:Problem report: Mine', "  \r\n "),
                'not a message',
                ['id' => 'seven', 'from' => 'helper', 'subject' => 'RE:Problem report', 'body' => 'Words'],
                ['id' => 8, 'from' => 'helper', 'subject' => 'RE:Problem report'],
            ],
            self::LABEL,
            ['helper'],
            0,
        );

        self::assertSame([], $answers);
        self::assertSame([], ProblemAnswer::among([self::message(1, 'helper', 'RE:', 'Words')], '', ['helper'], 0));
    }

    public function testWhatTheProgramAddsBelowTheWordsIsLeftOut(): void
    {
        $tail = "\r\n=--------------------------------------=\r\nIP ADDRESS: 192.0.2.7\r\nDNS LOOKUP: host.example.org\r\nLANGUAGE: english\r\n";
        $page = "\r\n\r\n--------------------------------------\r\n\r\nThis message was sent while viewing the following URL:\r\nhttps://tree.example.org/index.php\r\n";
        $answers = ProblemAnswer::among(
            [
                self::message(1, 'helper', 'RE:Problem report: One', 'Mended.' . $tail),
                self::message(2, 'helper', 'RE:Problem report: Two', "Mended\x07 too.\r\n\r\nSee?" . $page . $tail),
            ],
            self::LABEL,
            ['helper'],
            0,
        );

        self::assertSame(['Mended.', "Mended too.\n\nSee?"], array_map(static fn(ProblemAnswer $answer): string => $answer->text, $answers));
    }

    public function testAnswersAlreadyReadAreLeftOutAndTheRestComeOldestFirst(): void
    {
        $answers = ProblemAnswer::among(
            [
                self::message(9, 'helper', 'RE:Problem report: C', 'Third'),
                self::message(5, 'helper', 'RE:Problem report: B', 'Second'),
                self::message(4, 'helper', 'RE:Problem report: A', 'First'),
            ],
            self::LABEL,
            ['helper'],
            4,
        );

        self::assertSame([5, 9], array_map(static fn(ProblemAnswer $answer): int => $answer->id, $answers));
    }

    public function testOnlyTheNewestFewAreShown(): void
    {
        $messages = [];
        for ($id = 1; $id <= ProblemAnswer::MOST + 2; $id++) {
            $messages[] = self::message($id, 'helper', 'RE:Problem report', 'Answer ' . $id);
        }

        $answers = ProblemAnswer::among($messages, self::LABEL, ['helper'], 0);

        self::assertCount(ProblemAnswer::MOST, $answers);
        self::assertSame(3, $answers[0]->id);
        self::assertSame(ProblemAnswer::MOST + 2, $answers[ProblemAnswer::MOST - 1]->id);
    }
}
