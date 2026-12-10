<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\PersonNames;

/**
 * Every case here was read by PhpGedView's own Person::_addName() first, on a test site, and the rows it wrote
 * are what is expected: the reading in src/ is held to the rows a tree already has, odd ones included
 * (decision 249). All the names are made up.
 */
#[CoversClass(PersonNames::class)]
final class PersonNamesTest extends TestCase
{
    /**
     * @param list<array{string, string, string, string, string, string, string}> $expected each name as its tag,
     *                                                                                       what it sorts by, given
     *                                                                                       names first, surname
     *                                                                                       first, the surname, the
     *                                                                                       surname to sort by and
     *                                                                                       the given names
     */
    #[DataProvider('names')]
    public function testReadsANameAsTheIndexHasIt(string $record, array $expected): void
    {
        $read = array_map(
            static fn(array $name): array => [$name['type'], $name['sort'], $name['fullNN'], $name['listNN'], $name['surname'], $name['surn'], $name['givn']],
            PersonNames::inRecord($record),
        );

        self::assertSame($expected, $read);
    }

    /**
     * @return iterable<string, array{string, list<array{string, string, string, string, string, string, string}>}>
     */
    public static function names(): iterable
    {
        yield 'a given name and a surname' => [
            "0 @I1@ INDI\n1 NAME Aino /Kivela/",
            [
                ['NAME', 'KIVELA,AINO', 'Aino Kivela', 'Kivela, Aino', 'Kivela', 'KIVELA', 'Aino'],
            ],
        ];
        yield 'no slashes: no surname at all' => [
            "0 @I1@ INDI\n1 NAME Madonna",
            [
                ['NAME', ',MADONNA', 'Madonna', 'Madonna', '', '', 'Madonna'],
            ],
        ];
        yield 'a surname only' => [
            "0 @I1@ INDI\n1 NAME /Niemi/",
            [
                ['NAME', 'NIEMI,@P.N.', '@P.N. Niemi', 'Niemi, @P.N.', 'Niemi', 'NIEMI', '@P.N.'],
            ],
        ];
        yield 'an empty surname' => [
            "0 @I1@ INDI\n1 NAME Aino //",
            [
                ['NAME', '@N.N.,AINO', 'Aino @N.N.', '@N.N., Aino', '@N.N.', '@N.N.', 'Aino'],
            ],
        ];
        yield 'nothing but two slashes' => [
            "0 @I1@ INDI\n1 NAME //",
            [
                ['NAME', '@N.N.,@P.N.', '@P.N. @N.N.', '@N.N., @P.N.', '@N.N.', '@N.N.', '@P.N.'],
            ],
        ];
        yield 'one slash is taken as two' => [
            "0 @I1@ INDI\n1 NAME John/Smith",
            [
                ['NAME', 'SMITH,JOHN', 'JohnSmith', 'Smith, John', 'Smith', 'SMITH', 'John'],
            ],
        ];
        yield 'a word before the surname' => [
            "0 @I1@ INDI\n1 NAME Vincent /van Gogh/",
            [
                ['NAME', 'GOGH,VINCENT', 'Vincent van Gogh', 'van Gogh, Vincent', 'van Gogh', 'GOGH', 'Vincent'],
            ],
        ];
        yield 'two words before the surname' => [
            "0 @I1@ INDI\n1 NAME Jean /de la Fontaine/",
            [
                ['NAME', 'FONTAINE,JEAN', 'Jean de la Fontaine', 'de la Fontaine, Jean', 'de la Fontaine', 'FONTAINE', 'Jean'],
            ],
        ];
        yield '"de l\'" before the surname' => [
            "0 @I1@ INDI\n1 NAME Guy /de l'Isle/",
            [
                ['NAME', 'ISLE,GUY', 'Guy de l\'Isle', 'de l\'Isle, Guy', 'de l\' Isle', 'ISLE', 'Guy'],
            ],
        ];
        yield 'only words before a surname' => [
            "0 @I1@ INDI\n1 NAME Piet /van den /",
            [
                ['NAME', 'DEN,PIET', 'Piet van den', 'van den, Piet', 'van den', 'DEN', 'Piet'],
            ],
        ];
        yield 'the name\'s own lines say the parts, with a nickname' => [
            "0 @I1@ INDI\n1 NAME Robert /de Gliderow/\n2 GIVN Robert\n2 SPFX de\n2 SURN CLITHEROW\n2 NICK The Bald",
            [
                ['NAME', 'CLITHEROW,ROBERT', 'Robert "The Bald" de Gliderow', 'de Gliderow, Robert "The Bald"', 'de CLITHEROW', 'CLITHEROW', 'Robert'],
            ],
        ];
        yield 'two surnames in SURN' => [
            "0 @I1@ INDI\n1 NAME Carlos /Vasquez y Sante/\n2 GIVN Carlos\n2 SURN Vasquez,Sante",
            [
                ['NAME', 'VASQUEZ,CARLOS', 'Carlos Vasquez y Sante', 'Vasquez y Sante, Carlos', 'Vasquez,Sante', 'VASQUEZ', 'Carlos'],
                ['NAME', 'SANTE,CARLOS', 'Carlos Vasquez y Sante', 'Vasquez y Sante, Carlos', 'Vasquez,Sante', 'SANTE', 'Carlos'],
            ],
        ];
        yield 'two surnames between slashes of their own' => [
            "0 @I1@ INDI\n1 NAME Carlos /Vasquez/ y /Sante/",
            [
                ['NAME', 'VASQUEZ,CARLOS', 'Carlos Vasquez y Sante', 'Vasquez y Sante, Carlos', 'Vasquez Sante', 'VASQUEZ', 'Carlos'],
                ['NAME', 'SANTE,CARLOS', 'Carlos Vasquez y Sante', 'Vasquez y Sante, Carlos', 'Vasquez Sante', 'SANTE', 'Carlos'],
            ],
        ];
        yield 'a title' => [
            "0 @I1@ INDI\n1 NAME Dr. John /Smith/",
            [
                ['NAME', 'SMITH,JOHN', 'Dr. John Smith', 'Smith, Dr. John', 'Smith', 'SMITH', 'John'],
            ],
        ];
        yield 'two titles and an ending' => [
            "0 @I1@ INDI\n1 NAME Rev Dr John /Smith/ Jr.",
            [
                ['NAME', 'SMITH,JOHN', 'Rev Dr John Smith Jr.', 'Smith, Rev Dr John Jr.', 'Smith', 'SMITH', 'John'],
            ],
        ];
        yield 'an ending in Roman numerals' => [
            "0 @I1@ INDI\n1 NAME John /Smith/ III",
            [
                ['NAME', 'SMITH,JOHN', 'John Smith III', 'Smith, John III', 'Smith', 'SMITH', 'John'],
            ],
        ];
        yield 'a title only in NPFX' => [
            "0 @I1@ INDI\n1 NAME John /Smith/\n2 NPFX Prof.",
            [
                ['NAME', 'SMITH,JOHN', 'Prof. John Smith', 'Smith, Prof. John', 'Smith', 'SMITH', 'John'],
            ],
        ];
        yield 'a nickname goes before the surname' => [
            "0 @I1@ INDI\n1 NAME John /Smith/\n2 NICK Jack",
            [
                ['NAME', 'SMITH,JOHN', 'John "Jack" Smith', 'Smith, John "Jack"', 'Smith', 'SMITH', 'John'],
            ],
        ];
        yield 'a nickname with no surname goes last' => [
            "0 @I1@ INDI\n1 NAME Johnny\n2 NICK Jack",
            [
                ['NAME', ',JOHNNY', 'Johnny "Jack"', 'Johnny "Jack"', '', '', 'Johnny'],
            ],
        ];
        yield 'Mc sorts as Mac' => [
            "0 @I1@ INDI\n1 NAME Ian /McDonald/",
            [
                ['NAME', 'MACDONALD,IAN', 'Ian McDonald', 'McDonald, Ian', 'McDonald', 'MACDONALD', 'Ian'],
            ],
        ];
        yield '"Mac " sorts as Mac' => [
            "0 @I1@ INDI\n1 NAME Ian /Mac Donald/",
            [
                ['NAME', 'MACDONALD,IAN', 'Ian Mac Donald', 'Mac Donald, Ian', 'Mac Donald', 'MACDONALD', 'Ian'],
            ],
        ];
        yield 'lower-case mac is left alone' => [
            "0 @I1@ INDI\n1 NAME Ian /macleod/",
            [
                ['NAME', 'MACLEOD,IAN', 'Ian macleod', 'macleod, Ian', 'macleod', 'MACLEOD', 'Ian'],
            ],
        ];
        yield 'Mack is not Mc' => [
            "0 @I1@ INDI\n1 NAME Ian /Mackie/",
            [
                ['NAME', 'MACKIE,IAN', 'Ian Mackie', 'Mackie, Ian', 'Mackie', 'MACKIE', 'Ian'],
            ],
        ];
        yield 'underscores and question marks for parts not known' => [
            "0 @I1@ INDI\n1 NAME __ /??/",
            [
                ['NAME', '@N.N.,@P.N.', '@P.N. @N.N.', '@N.N., @P.N.', '@N.N.', '@N.N.', '@P.N.'],
            ],
        ];
        yield 'a question mark for the given name' => [
            "0 @I1@ INDI\n1 NAME ? /Smith/",
            [
                ['NAME', 'SMITH,@P.N.', '@P.N. Smith', 'Smith, @P.N.', 'Smith', 'SMITH', '@P.N.'],
            ],
        ];
        yield 'dashes for the surname' => [
            "0 @I1@ INDI\n1 NAME John /--/",
            [
                ['NAME', '@N.N.,JOHN', 'John @N.N.', '@N.N., John', '@N.N.', '@N.N.', 'John'],
            ],
        ];
        yield 'question marks among the given names' => [
            "0 @I1@ INDI\n1 NAME John ?? /Smith/",
            [
                ['NAME', 'SMITH,JOHN @P.N.', 'John @P.N. Smith', 'Smith, John @P.N.', 'Smith', 'SMITH', 'John @P.N.'],
            ],
        ];
        yield 'other spellings under a name, with lines of their own' => [
            "0 @I1@ INDI\n1 NAME Aino /Kivela/\n2 _MARNM Aino /Niemi/\n2 ROMN Aino /Kivelae/\n3 GIVN Aino\n3 SURN Kivelae\n2 _HEB אינו /קיבלה/\n2 FONE Eye-no /Kee-vel-a/",
            [
                ['NAME', 'KIVELA,AINO', 'Aino Kivela', 'Kivela, Aino', 'Kivela', 'KIVELA', 'Aino'],
                ['_MARNM', 'NIEMI,AINO', 'Aino Niemi', 'Niemi, Aino', 'Niemi', 'NIEMI', 'Aino'],
                ['ROMN', 'KIVELAE,AINO', 'Aino Kivelae', 'Kivelae, Aino', 'Kivelae', 'KIVELAE', 'Aino'],
                ['_HEB', 'קיבלה,אינו', 'אינו קיבלה', 'קיבלה, אינו', 'קיבלה', 'קיבלה', 'אינו'],
                ['FONE', 'KEE-VEL-A,EYE-NO', 'Eye-no Kee-vel-a', 'Kee-vel-a, Eye-no', 'Kee-vel-a', 'KEE-VEL-A', 'Eye-no'],
            ],
        ];
        yield 'Cyrillic' => [
            "0 @I1@ INDI\n1 NAME Иван /Петров/",
            [
                ['NAME', 'ПЕТРОВ,ИВАН', 'Иван Петров', 'Петров, Иван', 'Петров', 'ПЕТРОВ', 'Иван'],
            ],
        ];
        yield 'Greek' => [
            "0 @I1@ INDI\n1 NAME Γιώργος /Παπαδόπουλος/",
            [
                ['NAME', 'ΠΑΠΑΔΌΠΟΥΛΟΣ,ΓΙΏΡΓΟΣ', 'Γιώργος Παπαδόπουλος', 'Παπαδόπουλος, Γιώργος', 'Παπαδόπουλος', 'ΠΑΠΑΔΌΠΟΥΛΟΣ', 'Γιώργος'],
            ],
        ];
        yield 'Hebrew' => [
            "0 @I1@ INDI\n1 NAME דוד /לוי/",
            [
                ['NAME', 'לוי,דוד', 'דוד לוי', 'לוי, דוד', 'לוי', 'לוי', 'דוד'],
            ],
        ];
        yield 'letters the old table does not know stay lower case' => [
            "0 @I1@ INDI\n1 NAME Jiří /Šťastný/",
            [
                ['NAME', 'ŠťASTNÝ,JIŘÍ', 'Jiří Šťastný', 'Šťastný, Jiří', 'Šťastný', 'ŠťASTNÝ', 'Jiří'],
            ],
        ];
        yield 'a sharp s stays' => [
            "0 @I1@ INDI\n1 NAME Hans /Groß/",
            [
                ['NAME', 'GROß,HANS', 'Hans Groß', 'Groß, Hans', 'Groß', 'GROß', 'Hans'],
            ],
        ];
        yield 'a dotless i becomes a dotted capital' => [
            "0 @I1@ INDI\n1 NAME Işıl /Yıldız/",
            [
                ['NAME', 'YİLDİZ,IşİL', 'Işıl Yıldız', 'Yıldız, Işıl', 'Yıldız', 'YİLDİZ', 'Işıl'],
            ],
        ];
        yield 'no name at all' => [
            "0 @I1@ INDI\n1 SEX M",
            [
                ['INDI', '@N.N.,@P.N.', '@P.N. @N.N.', '@N.N., @P.N.', '@N.N.', '@N.N.', '@P.N.'],
            ],
        ];
        yield 'two names' => [
            "0 @I1@ INDI\n1 NAME First /One/\n1 SEX F\n1 NAME Second /Two/",
            [
                ['NAME', 'ONE,FIRST', 'First One', 'One, First', 'One', 'ONE', 'First'],
                ['NAME', 'TWO,SECOND', 'Second Two', 'Two, Second', 'Two', 'TWO', 'Second'],
            ],
        ];
        yield 'a nickname in quotes among the given names' => [
            "0 @I1@ INDI\n1 NAME John \"Jack\" /Smith/",
            [
                ['NAME', 'SMITH,JOHN JACK', 'John "Jack" Smith', 'Smith, John "Jack"', 'Smith', 'SMITH', 'John "Jack"'],
            ],
        ];
        yield 'a star after the name used' => [
            "0 @I1@ INDI\n1 NAME Anna* Maria /Berg/",
            [
                ['NAME', 'BERG,ANNA* MARIA', 'Anna* Maria Berg', 'Berg, Anna* Maria', 'Berg', 'BERG', 'Anna* Maria'],
            ],
        ];
        yield 'a nickname in brackets and an apostrophe' => [
            "0 @I1@ INDI\n1 NAME Mary (Polly) /O'Brien/",
            [
                ['NAME', 'O\'BRIEN,MARY POLLY', 'Mary (Polly) O\'Brien', 'O\'Brien, Mary (Polly)', 'O\'Brien', 'O\'BRIEN', 'Mary (Polly)'],
            ],
        ];
        yield 'a name of "0" is no name' => [
            "0 @I1@ INDI\n1 NAME 0",
            [
                ['NAME', '@N.N.,@P.N.', '@P.N. @N.N.', '@N.N., @P.N.', '@N.N.', '@N.N.', '@P.N.'],
            ],
        ];
        yield 'given names with a comma in GIVN' => [
            "0 @I1@ INDI\n1 NAME Mary Ann /Hill/\n2 GIVN Mary, Ann\n2 SURN Hill",
            [
                ['NAME', 'HILL,MARY ANN', 'Mary Ann Hill', 'Hill, Mary Ann', 'Hill', 'HILL', 'Mary Ann'],
            ],
        ];
        yield 'two given names and a surname of two words' => [
            "0 @I1@ INDI\n1 NAME John Paul /Two Words/",
            [
                ['NAME', 'TWO WORDS,JOHN PAUL', 'John Paul Two Words', 'Two Words, John Paul', 'Two Words', 'TWO WORDS', 'John Paul'],
            ],
        ];
        yield 'GIVN alone with an empty surname' => [
            "0 @I1@ INDI\n1 NAME Aino //\n2 GIVN Aino",
            [
                ['NAME', '@N.N.,AINO', 'Aino @N.N.', '@N.N., Aino', '@N.N.', '@N.N.', 'Aino'],
            ],
        ];
        yield 'SURN alone leaves the given names unknown' => [
            "0 @I1@ INDI\n1 NAME Lars /Åkerström/\n2 SURN Åkerström",
            [
                ['NAME', 'ÅKERSTRÖM,@P.N.', 'Lars @P.N. Åkerström', 'Åkerström, Lars @P.N.', 'Åkerström', 'ÅKERSTRÖM', '@P.N.'],
            ],
        ];
        yield 'SPFX and SURN that differ from the name' => [
            "0 @I1@ INDI\n1 NAME Jean /Dupont/\n2 SPFX du\n2 SURN Pont",
            [
                ['NAME', 'PONT,@P.N.', 'Jean @P.N. Dupont', 'Dupont, Jean @P.N.', 'du Pont', 'PONT', '@P.N.'],
            ],
        ];
        yield 'the surname first' => [
            "0 @I1@ INDI\n1 NAME /Smith/ John",
            [
                ['NAME', 'SMITH,JOHN', 'Smith John', 'Smith, John', 'Smith', 'SMITH', 'John'],
            ],
        ];
        yield 'a title and "St" before the surname' => [
            "0 @I1@ INDI\n1 NAME Lady Mary /St John/",
            [
                ['NAME', 'JOHN,MARY', 'Lady Mary St John', 'St John, Lady Mary', 'St John', 'JOHN', 'Mary'],
            ],
        ];
        yield 'a surname with a hyphen' => [
            "0 @I1@ INDI\n1 NAME John /Smith-Jones/",
            [
                ['NAME', 'SMITH-JONES,JOHN', 'John Smith-Jones', 'Smith-Jones, John', 'Smith-Jones', 'SMITH-JONES', 'John'],
            ],
        ];
        yield 'a title and a surname only' => [
            "0 @I1@ INDI\n1 NAME Sir /Lancelot/",
            [
                ['NAME', 'LANCELOT,@P.N.', 'Sir @P.N. Lancelot', 'Lancelot, Sir @P.N.', 'Lancelot', 'LANCELOT', '@P.N.'],
            ],
        ];
        yield 'a surname that is not letters of an alphabet' => [
            "0 @I1@ INDI\n1 NAME Wang /李/",
            [
                ['NAME', '李,WANG', 'Wang 李', '李, Wang', '李', '李', 'Wang'],
            ],
        ];
        yield 'two surnames with a comma and a space in SURN' => [
            "0 @I1@ INDI\n1 NAME María José /García López/\n2 GIVN María José\n2 SURN García, López",
            [
                ['NAME', 'GARCÍA,MARÍA JOSÉ', 'María José García López', 'García López, María José', 'García, López', 'GARCÍA', 'María José'],
                ['NAME', 'LÓPEZ,MARÍA JOSÉ', 'María José García López', 'García López, María José', 'García, López', 'LÓPEZ', 'María José'],
            ],
        ];
        yield 'underscores in SURN' => [
            "0 @I1@ INDI\n1 NAME X /_/\n2 SURN ___",
            [
                ['NAME', '@N.N.,@P.N.', 'X @P.N. @N.N.', '@N.N., X @P.N.', '@N.N.', '@N.N.', '@P.N.'],
            ],
        ];
        yield 'a title and an ending in lines of their own' => [
            "0 @I1@ INDI\n1 NAME Anna /Berg/\n2 NSFX Jr.\n2 NPFX Dr.",
            [
                ['NAME', 'BERG,ANNA', 'Dr. Anna Berg', 'Berg, Dr. Anna', 'Berg', 'BERG', 'Anna'],
            ],
        ];
        yield 'a tag of the file\'s own under a name' => [
            "0 @I1@ INDI\n1 NAME Jan /ter Haar/\n2 _AKA Johnny /Haar/",
            [
                ['NAME', 'HAAR,JAN', 'Jan ter Haar', 'ter Haar, Jan', 'ter Haar', 'HAAR', 'Jan'],
                ['_AKA', 'HAAR,JOHNNY', 'Johnny Haar', 'Haar, Johnny', 'Haar', 'HAAR', 'Johnny'],
            ],
        ];
    }

    public function testALineThatOnlyLooksLikeANameLineIsNotOne(): void
    {
        $read = PersonNames::inRecord("0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 NOTE She signed\n2 CONT 1 NAME Other /Name/ only once");

        self::assertCount(1, $read);
    }

    public function testOneNameIsReadAsThePagesAskForIt(): void
    {
        // What the inherited Person class hands over: the tag, the name on the line, the line and what is under it.
        self::assertSame(
            [['type' => 'NAME', 'sort' => 'GOGH,VINCENT', 'fullNN' => 'Vincent van Gogh', 'listNN' => 'van Gogh, Vincent', 'surname' => 'van Gogh', 'surn' => 'GOGH', 'givn' => 'Vincent']],
            PersonNames::ofName('NAME', 'Vincent /van Gogh/', "1 NAME Vincent /van Gogh/\n2 GIVN Vincent\n2 SPFX van\n2 SURN Gogh"),
        );
        // Another spelling stands one level down, and so do its own lines.
        self::assertSame(
            [['type' => '_MARNM', 'sort' => 'SALO,AINO', 'fullNN' => 'Aino Salo', 'listNN' => 'Salo, Aino', 'surname' => 'Salo', 'surn' => 'SALO', 'givn' => 'Aino']],
            PersonNames::ofName('_MARNM', 'Aino /Salo/', "2 _MARNM Aino /Salo/\n3 SURN Salo\n3 GIVN Aino"),
        );
        // A name that may not be shown, and a person with no name, come as a word with no lines.
        self::assertSame(
            [['type' => 'INDI', 'sort' => ',PRIVATE', 'fullNN' => 'Private', 'listNN' => 'Private', 'surname' => '', 'surn' => '', 'givn' => 'Private']],
            PersonNames::ofName('INDI', 'Private', ''),
        );
        self::assertCount(2, PersonNames::ofName('NAME', 'Luz /Garcia Lopez/', "1 NAME Luz /Garcia Lopez/\n2 GIVN Luz\n2 SURN Garcia, Lopez"));
    }
}
