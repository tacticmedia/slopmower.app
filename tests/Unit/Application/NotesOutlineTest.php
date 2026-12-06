<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\Query\NotesOutline;
use App\Domain\Error\InvalidInput;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class NotesOutlineTest extends KernelTestCase
{
    private const string NOTES = <<<'MARKDOWN'
        Intro line.

        ## Research

        Fact one.

        ### Sources

        ```sh
        # not a heading
        ```

        ## Steps

        1. First.

        ### Sources

        None.
        MARKDOWN;

    #[TestDox('The outline lists the text before the first heading and each heading with its level and the size of its part, and skips a # line in a fenced block')]
    public function testOutline(): void
    {
        self::assertSame([
            ['heading' => '', 'level' => 0, 'chars' => 13],
            ['heading' => 'Research', 'level' => 2, 'chars' => 64],
            ['heading' => 'Sources', 'level' => 3, 'chars' => 40],
            ['heading' => 'Steps', 'level' => 2, 'chars' => 39],
            ['heading' => 'Sources', 'level' => 3, 'chars' => 18],
        ], NotesOutline::outline(self::NOTES));
    }

    #[TestDox('A part runs to the next heading of the same or a higher level, so it holds its nested headings')]
    public function testPartHoldsItsNestedHeadings(): void
    {
        self::assertSame("## Research\n\nFact one.\n\n### Sources\n\n```sh\n# not a heading\n```\n\n", NotesOutline::parts(self::NOTES, ['Research']));
    }

    #[TestDox('A heading text that occurs twice selects both parts, in text order')]
    public function testHeadingTwice(): void
    {
        self::assertSame("### Sources\n\n```sh\n# not a heading\n```\n\n### Sources\n\nNone.", NotesOutline::parts(self::NOTES, ['Sources']));
    }

    #[TestDox('A part that is nested in another selected part comes once, and the empty heading selects the text before the first heading')]
    public function testNestedSelectionAndPreamble(): void
    {
        self::assertSame("Intro line.\n\n### Sources\n\n```sh\n# not a heading\n```\n\n## Steps\n\n1. First.\n\n### Sources\n\nNone.", NotesOutline::parts(self::NOTES, ['Sources', 'Steps', '']));
    }

    #[TestDox('A setext heading starts a part, and a part keeps its CRLF line ends')]
    public function testSetextHeadingAndCrlf(): void
    {
        $notes = "Plan\r\n====\r\n\r\nText with `code`.\r\n\r\n# Next\r\n";

        self::assertSame([['heading' => 'Plan', 'level' => 1, 'chars' => 35], ['heading' => 'Next', 'level' => 1, 'chars' => 8]], NotesOutline::outline($notes));
        self::assertSame("Plan\r\n====\r\n\r\nText with `code`.\r\n\r\n", NotesOutline::parts($notes, ['Plan']));
    }

    #[TestDox('replace() replaces a part with its nested parts and keeps the other parts')]
    public function testReplacePart(): void
    {
        self::assertSame("Intro line.\n\n## Research\n\nFact two.\n\n## Steps\n\n1. First.\n\n### Sources\n\nNone.", NotesOutline::replace(self::NOTES, 'Research', "## Research\n\nFact two.\n"));
    }

    #[TestDox('replace() adds a new heading at the end, the empty heading at the start, and a part to empty notes as the notes')]
    public function testReplaceAddsPart(): void
    {
        self::assertSame(self::NOTES."\n\n### Next\n\nWrite the test.", NotesOutline::replace(self::NOTES, 'Next', "### Next\n\nWrite the test.\n"));
        self::assertSame("New intro.\n\n".substr(self::NOTES, \strlen("Intro line.\n\n")), NotesOutline::replace(self::NOTES, '', 'New intro.'));
        self::assertSame("Intro.\n\n## Steps\n\n1. First.", NotesOutline::replace("\n## Steps\n\n1. First.", '', 'Intro.'));
        self::assertSame('## Steps', NotesOutline::replace(" \n", 'Steps', '## Steps'));
    }

    #[TestDox('replace() keeps a part at another level that takes in no later part')]
    public function testReplaceAtAnotherLevel(): void
    {
        self::assertSame("Intro line.\n\n### Research\n\nFact two.\n\n## Steps\n\n1. First.\n\n### Sources\n\nNone.", NotesOutline::replace(self::NOTES, 'Research', "### Research\n\nFact two."));
    }

    #[TestDox('replace() refuses a heading that the notes have twice on notesSection, and on notes a part that is not exactly the part under its heading after the join')]
    public function testReplaceRefusals(): void
    {
        $field = static function (string $notes, string $heading, string $part): string {
            try {
                NotesOutline::replace($notes, $heading, $part);
            } catch (InvalidInput $error) {
                return $error->details()['violations'][0]['field'];
            }

            return 'no error';
        };
        $twoParts = "## A\n\na\n\n## B\n\nb";

        self::assertSame('notesSection', $field(self::NOTES, 'Sources', "### Sources\n\nA."));
        self::assertSame(
            ['notes', 'notes', 'notes', 'notes', 'notes', 'notes', 'notes', 'notes', 'notes'],
            [
                $field(self::NOTES, 'Research', 'Fact two.'),
                $field(self::NOTES, 'Research', "## Steps\n\nA."),
                $field(self::NOTES, 'Research', "\n## Research"),
                $field(self::NOTES, '', "## Intro\n\nA."),
                $field("## The `code` part\n\nA.", 'The code part', "## The `code` part\n\nB.\n\n## The `code` part\n\nC."),
                $field($twoParts, 'A', "## A\n\nnew\n\n## B\n\nmine"),
                $field($twoParts, 'A', "# A\n\nnew"),
                $field($twoParts, 'A', "## A\n\n```\nopen"),
                $field('Intro.', '', "\n"),
            ],
            'Not the first heading, a heading first, a blank line first, a heading twice, a later part, a level that takes in B, an open fence, an empty part.',
        );
    }

    #[TestDox('A heading that the notes do not have is invalid input on notesSections')]
    public function testUnknownHeading(): void
    {
        try {
            NotesOutline::parts(self::NOTES, ['Research', 'Missing']);
            self::fail('No error for an unknown heading.');
        } catch (InvalidInput $error) {
            self::assertSame('notesSections', $error->details()['violations'][0]['field']);
            self::assertStringContainsString('"Missing"', $error->getMessage());
        }
    }
}
