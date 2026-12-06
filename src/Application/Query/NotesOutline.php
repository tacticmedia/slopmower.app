<?php

declare(strict_types=1);

namespace App\Application\Query;

use App\Domain\Error\InvalidInput;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Node\RawMarkupContainerInterface;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Parser\MarkdownParser;

/**
 * The parts of the section `notes` by heading. A part runs from its heading to the next heading of the same or a higher
 * level. Only a heading at the top level of the document starts a part. The text before the first heading is the part
 * with the heading '' and the level 0.
 */
final class NotesOutline
{
    /**
     * @return list<array{heading: string, level: int, chars: int}> In text order
     */
    public static function outline(string $notes): array
    {
        return array_map(
            static fn (array $part): array => ['heading' => $part['heading'], 'level' => $part['level'], 'chars' => mb_strlen(substr($notes, $part['start'], $part['end'] - $part['start']), 'UTF-8')],
            self::split($notes),
        );
    }

    /**
     * @param list<string> $headings Each selects every part with that heading text
     *
     * @return string The selected parts in text order, each once
     *
     * @throws InvalidInput A heading that $notes does not have
     */
    public static function parts(string $notes, array $headings): string
    {
        $parts = self::split($notes);
        $endByStart = [];

        foreach ($headings as $heading) {
            $selected = array_filter($parts, static fn (array $part): bool => $part['heading'] === $heading);

            if ([] === $selected) {
                throw InvalidInput::field('notesSections', "The notes have no heading \"{$heading}\". notesOutline lists the headings.");
            }

            foreach ($selected as $part) {
                $endByStart[$part['start']] = $part['end'];
            }
        }

        ksort($endByStart);
        $text = '';
        $covered = 0;

        // Two parts are nested or apart, so a part that starts inside the text so far is already in it.
        foreach ($endByStart as $start => $end) {
            if ($start >= $covered) {
                $text .= substr($notes, $start, $end - $start);
                $covered = $end;
            }
        }

        return $text;
    }

    /**
     * @param string $part The new text of the part under $heading: that heading, as the outline has it, and for '' no heading
     *
     * @return string $notes with the part replaced. A new heading goes at the end, and '' at the start
     *
     * @throws InvalidInput A heading that $notes has twice, or a $part that is not exactly the part under $heading in the result
     */
    public static function replace(string $notes, string $heading, string $part): string
    {
        $part = rtrim($part);
        $stored = self::partsUnder($notes, $heading);

        if (\count($stored) > 1) {
            throw InvalidInput::field('notesSection', "The notes have the heading \"{$heading}\" more than once. Send the whole notes without notesSection, with another heading for each part.");
        }

        if ('' === trim($notes)) {
            $joined = $part;
        } elseif ([] === $stored) {
            $joined = '' === $heading ? $part."\n\n".ltrim($notes) : rtrim($notes)."\n\n".$part;
        } else {
            $after = substr($notes, $stored[0]['end']);
            $joined = substr($notes, 0, $stored[0]['start']).$part.('' === $after ? '' : "\n\n".$after);
        }

        // The read-back keeps the other parts as they are: no part that $part takes in, splits off, or hides in a code block.
        $readBack = self::partsUnder($joined, $heading);

        if (1 !== \count($readBack) || rtrim(substr($joined, $readBack[0]['start'], $readBack[0]['end'] - $readBack[0]['start'])) !== $part) {
            throw InvalidInput::field('notes', "notes is not exactly the part \"{$heading}\". It starts with that heading as notesOutline lists it, or with no heading for the empty one, and has no later heading of the same or a higher level and no unclosed code or HTML block.");
        }

        return $joined;
    }

    /**
     * @return list<array{heading: string, level: int, start: int, end: int}>
     */
    private static function partsUnder(string $notes, string $heading): array
    {
        return array_values(array_filter(self::split($notes), static fn (array $part): bool => $part['heading'] === $heading));
    }

    /**
     * @return list<array{heading: string, level: int, start: int, end: int}> In text order, with byte offsets into $notes
     */
    private static function split(string $notes): array
    {
        $environment = new Environment();
        $environment->addExtension(new CommonMarkCoreExtension());
        $lines = preg_split('/\r\n|\n|\r/', $notes, -1, \PREG_SPLIT_OFFSET_CAPTURE);
        \assert(false !== $lines);
        $parts = [];

        foreach (new MarkdownParser($environment)->parse($notes)->children() as $block) {
            if ($block instanceof Heading) {
                $parts[] = ['heading' => StringContainerHelper::getChildText($block, [RawMarkupContainerInterface::class]), 'level' => $block->getLevel(), 'start' => $lines[(int) $block->getStartLine() - 1][1], 'end' => \strlen($notes)];
            }
        }

        foreach ($parts as $index => $part) {
            foreach (\array_slice($parts, $index + 1) as $later) {
                if ($later['level'] <= $part['level']) {
                    $parts[$index]['end'] = $later['start'];

                    break;
                }
            }
        }

        $firstHeadingStart = $parts[0]['start'] ?? \strlen($notes);

        if ('' !== trim(substr($notes, 0, $firstHeadingStart))) {
            array_unshift($parts, ['heading' => '', 'level' => 0, 'start' => 0, 'end' => $firstHeadingStart]);
        }

        return $parts;
    }
}
