<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The notes of a case: what is worth remembering about it from one chat to the next.
 * The assistant writes them as it learns about the case, and the lawyers read, correct and add to them on the Case screen.
 *
 * A case keeps them as a list of {id, topic, text, by, who, at}.
 */
class CaseNotes
{
    /** The headings a note is filed under, in the order they are shown. */
    public const TOPICS = [
        'facts' => 'Facts',
        'parties' => 'Parties',
        'dates' => 'Key dates',
        'position' => 'Position and strategy',
        'decisions' => 'Decisions and instructions',
        'open' => 'Open points',
    ];

    public const MAX = 150;

    public const TEXT_MAX = 1500;

    /**
     * Adds a note, or with $id changes one. Gives back the new list, the note's id, and one line saying what was done.
     *
     * @param  list<array<string, mixed>>|null  $notes
     * @param  string  $by  "assistant" or "person".
     * @return array{notes: list<array<string, mixed>>, id: int, line: string}
     */
    public static function put(?array $notes, ?int $id, ?string $topic, ?string $text, string $by, string $who): array
    {
        $notes = array_values($notes ?? []);
        $text = $text === null ? null : trim(preg_replace('/[ \t]+/', ' ', $text));
        $topic = $topic === null ? null : strtolower(trim($topic));

        if ($topic !== null && ! isset(self::TOPICS[$topic])) {
            throw new CaseNoteRefused('A note is filed under one of these topics: '.implode(', ', array_keys(self::TOPICS)).'.');
        }
        if ($text !== null && $text === '') {
            throw new CaseNoteRefused('A note needs some text.');
        }
        if ($text !== null && mb_strlen($text) > self::TEXT_MAX) {
            throw new CaseNoteRefused('A note takes up to '.self::TEXT_MAX.' characters. Keep it to the point, or split it into two notes.');
        }

        if ($id !== null) {
            foreach ($notes as $i => $note) {
                if ((int) $note['id'] === $id) {
                    $notes[$i]['topic'] = $topic ?? $note['topic'];
                    $notes[$i]['text'] = $text ?? $note['text'];
                    $notes[$i]['by'] = $by;
                    $notes[$i]['who'] = $who;
                    $notes[$i]['at'] = now()->toIso8601String();

                    return ['notes' => $notes, 'id' => $id, 'line' => 'Changed the note under '.self::TOPICS[$notes[$i]['topic']].': “'.Str::limit($notes[$i]['text'], 110, '…').'”'];
                }
            }

            throw new CaseNoteRefused('This case has no note with id '.$id.'.');
        }

        if ($topic === null || $text === null) {
            throw new CaseNoteRefused('A new note needs a topic and its text.');
        }
        if (count($notes) >= self::MAX) {
            throw new CaseNoteRefused('This case already has '.self::MAX.' notes, which is the most it keeps. Change or delete one instead.');
        }
        foreach ($notes as $note) {
            if (mb_strtolower($note['text']) === mb_strtolower($text)) {
                throw new CaseNoteRefused('The case already has this note, with id '.$note['id'].'.');
            }
        }

        $id = ($notes ? max(array_column($notes, 'id')) : 0) + 1;
        $notes[] = ['id' => $id, 'topic' => $topic, 'text' => $text, 'by' => $by, 'who' => $who, 'at' => now()->toIso8601String()];

        return ['notes' => $notes, 'id' => $id, 'line' => 'Noted under '.self::TOPICS[$topic].': “'.Str::limit($text, 110, '…').'”'];
    }

    /**
     * @param  list<array<string, mixed>>|null  $notes
     * @return array{notes: list<array<string, mixed>>, line: string}
     */
    public static function drop(?array $notes, int $id): array
    {
        foreach (array_values($notes ?? []) as $i => $note) {
            if ((int) $note['id'] === $id) {
                $left = array_values($notes);
                array_splice($left, $i, 1);

                return ['notes' => $left, 'line' => 'Deleted the note under '.(self::TOPICS[$note['topic']] ?? $note['topic']).': “'.Str::limit($note['text'], 110, '…').'”'];
            }
        }

        throw new CaseNoteRefused('This case has no note with id '.$id.'.');
    }

    /**
     * A short mark of the notes as they stand, to tell later whether they have changed.
     *
     * @param  list<array<string, mixed>>|null  $notes
     */
    public static function mark(?array $notes): string
    {
        return sha1((string) json_encode(array_values($notes ?? [])));
    }

    /**
     * The notes as the assistant is told of them, by topic.
     *
     * @param  list<array<string, mixed>>|null  $notes
     * @return list<string>
     */
    public static function listing(?array $notes): array
    {
        $lines = [];

        foreach (array_keys(self::TOPICS) as $topic) {
            foreach ($notes ?? [] as $note) {
                if ($note['topic'] === $topic) {
                    $lines[] = '[note '.$note['id'].'] '.self::TOPICS[$topic].' ('.($note['by'] === 'assistant' ? 'noted by the assistant' : 'written by '.$note['who']).', '.substr((string) $note['at'], 0, 10).'): '.$note['text'];
                }
            }
        }

        return $lines;
    }
}
