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
