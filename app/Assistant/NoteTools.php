<?php

namespace App\Assistant;

use App\Models\ActivityLog;
use App\Models\LegalCase;
use App\Models\User;
use App\Support\CaseNoteRefused;
use App\Support\CaseNotes;
use Illuminate\Support\Str;

/**
 * Lets the assistant keep the notes of the cases in a chat: what it should still know about the case in the next chat.
 *
 * Each change is saved at once and kept in a list with the notes as they were before, so the person can see what was noted and undo it.
 */
class NoteTools implements Tools
{
    /** @var array<int, array<string, mixed>> */
    private array $changed = [];

    /** @var array<int, true> */
    private array $fresh = [];

    /** @var (callable(array<string, mixed>): void)|null */
    private $listener = null;

    /**
     * @param  array<int, LegalCase>  $cases  The cases of the chat that the person may open, by id.
     */
    public function __construct(private array $cases, private User $user) {}

    /**
     * Takes in a case the assistant registered while writing this answer, so that it can be worked on at once.
     */
    public function admit(LegalCase $case): void
    {
        $this->cases[$case->id] = $case;
    }

    /**
     * @param  callable(array<string, mixed>): void  $listener
     */
    public function listen(callable $listener): void
    {
        $this->listener = $listener;
    }

    public function definitions(): array
    {
        if (! $this->cases) {
            return [];
        }

        $case = ['type' => 'integer', 'description' => 'The case id, from the case details.'];

        return [
            [
                'name' => 'save_case_note',
                'description' => 'Saves one note in the notes of a case in this chat, or with note_id changes a note that is there. The notes are what you are told about the case at the start of every later chat, so use them for what a lawyer picking the file up would need to know and the register does not say: the facts in short, who the parties are, key dates, the client\'s position and the strategy chosen, decisions and instructions the lawyer gave, and points still open. One fact or one closely tied group of facts to a note, in full sentences, with the document or the person it comes from. The lawyer sees each note listed under your answer and on the Case screen, and can undo it.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'case_id' => $case,
                    'topic' => ['type' => 'string', 'enum' => array_keys(CaseNotes::TOPICS), 'description' => 'facts: what happened. parties: who is who. dates: dates that matter, with what happened or falls due. position: the client\'s position and the strategy. decisions: what the lawyer decided or instructed. open: what is still to be found out or decided.'],
                    'text' => ['type' => 'string', 'description' => 'The note, up to '.CaseNotes::TEXT_MAX.' characters, in the language the lawyer writes in.'],
                    'note_id' => ['type' => 'integer', 'description' => 'To change an existing note: its id, from the case details. Then send only what should change.'],
                ], 'required' => ['case_id']],
            ],
            [
                'name' => 'delete_case_note',
                'description' => 'Deletes one note from the notes of a case in this chat. Use it for a note that has turned out wrong or no longer matters. To correct a note, change it with save_case_note instead.',
                'inputSchema' => ['type' => 'object', 'properties' => ['case_id' => $case, 'note_id' => ['type' => 'integer', 'description' => 'The id of the note, from the case details.']], 'required' => ['case_id', 'note_id']],
            ],
        ];
    }

    public function run(string $name, mixed $input): array
    {
        try {
            return ['text' => $this->carryOut($name, is_array($input) ? $input : []), 'error' => false];
        } catch (CaseNoteRefused $e) {
            return ['text' => 'Not done. '.$e->getMessage(), 'error' => true];
        }
    }

    public function settled(): void
    {
        if ($this->fresh && $this->listener) {
            $cases = LegalCase::with('files', 'people')->whereKey(array_keys($this->fresh))->get();
            ($this->listener)(['cases' => $cases->map->summary()->all()]);
        }

        $this->fresh = [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function changes(): array
    {
        $list = [];

        foreach ($this->changed as $id => $change) {
            $list[] = ['case' => $id, 'kind' => 'notes'] + $change + ['undone' => false];
        }

        return $list;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function carryOut(string $name, array $input): string
    {
        $int = fn (string $key) => isset($input[$key]) && (is_int($input[$key]) || (is_string($input[$key]) && ctype_digit($input[$key]))) ? (int) $input[$key] : null;
        $id = $int('case_id') ?? 0;

        // Read again each time, so a note written on the Case screen a moment ago is not lost.
        $case = isset($this->cases[$id]) ? LegalCase::find($id) : null;

        if (! $case || ! $case->openTo($this->user)) {
            throw new CaseNoteRefused('No case with that id is in this chat. The case ids in this chat: '.implode(', ', array_keys($this->cases)).'.');
        }

        $result = match ($name) {
            'save_case_note' => CaseNotes::put($case->notes, $int('note_id'), isset($input['topic']) ? (string) $input['topic'] : null, isset($input['text']) ? (string) $input['text'] : null, 'assistant', $this->user->name),
            'delete_case_note' => CaseNotes::drop($case->notes, $int('note_id') ?? 0),
            default => throw new CaseNoteRefused('There is no tool named '.$name.'.'),
        };

        $this->changed[$id] ??= ['name' => $case->name, 'lines' => [], 'before' => $case->notes ?? [], 'after' => ''];

        $case->notes = $result['notes'];
        $case->updated_at = now();
        $case->save();

        $this->changed[$id]['lines'][] = $result['line'];
        $this->changed[$id]['after'] = CaseNotes::mark($case->notes);
        $this->fresh[$id] = true;

        ActivityLog::record('Case', 'The assistant changed the case notes', Str::limit($case->name.': '.$result['line'], 250, '…'), $this->user);

        if ($this->listener) {
            ($this->listener)(['case' => $id, 'line' => $result['line']]);
        }

        return $result['line'].'.'.($name === 'save_case_note' ? ' Its note id is '.$result['id'].'.' : '');
    }
}
