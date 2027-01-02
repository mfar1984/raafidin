<?php

namespace App\Assistant;

use App\Models\ActivityLog;
use App\Models\LegalCase;
use App\Models\User;
use App\Support\Workflow;
use App\Support\WorkflowRefused;
use Illuminate\Support\Str;

/**
 * Lets the assistant change the workflow of the cases in a chat: add a step, change one, delete one.
 *
 * Each change is saved at once, written to the log under the name of the person who asked, and kept in
 * a list with the workflow as it was before, so the person can see what was done and undo it.
 */
class WorkflowTools implements Tools
{
    /** The most a workflow may weigh as JSON, as on the Case screen. */
    private const JSON_LIMIT = 1024 * 1024;

    /** @var array<int, array{name: string, lines: list<string>, before: ?array<string, mixed>, after: string}> */
    private array $changed = [];

    /** @var array<int, true> The cases changed since the last call to settled(). */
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

    public function any(): bool
    {
        return $this->cases !== [];
    }

    /**
     * Hears of each change as it is made (case, line), and of the changed cases once a set of changes is complete (cases).
     *
     * @param  callable(array<string, mixed>): void  $listener
     */
    public function listen(callable $listener): void
    {
        $this->listener = $listener;
    }

    public function definitions(): array
    {
        // Offered only while the chat holds a case.
        if (! $this->cases) {
            return [];
        }

        $case = ['type' => 'integer', 'description' => 'The case id, from the case details.'];
        $step = [
            'name' => ['type' => 'string', 'description' => 'The name of the step, as a short instruction, in the language the workflow already uses.'],
            'stage' => ['type' => 'string', 'description' => 'The stage the step belongs to. An existing stage name, or a new name to start a new stage at that place.'],
            'after_step' => ['type' => 'integer', 'description' => 'Put the step directly after the step with this id.'],
            'before_step' => ['type' => 'integer', 'description' => 'Put the step directly before the step with this id.'],
            'guide' => ['type' => 'string', 'description' => 'One or two sentences on what to do at this step. Name the rule, statute, order or document a time limit comes from.'],
            'optional' => ['type' => 'boolean', 'description' => 'True when the step may be marked not needed.'],
            'document_needed' => ['type' => 'string', 'description' => 'The document that must be attached before the step can be marked done, for example "Sealed copy of the writ". An empty string means no document is required.'],
            'document_type' => ['type' => 'string', 'enum' => Workflow::DOC_TYPES, 'description' => 'What kind of document that is.'],
            'files' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The files in the case folder that belong to this step, by their exact file names. This replaces the files linked before; an empty list unlinks them.'],
            'deadline_days' => ['type' => 'integer', 'description' => 'Days allowed for the step. 0 with deadline_months 0 means no time limit.'],
            'deadline_months' => ['type' => 'integer', 'description' => 'Months allowed for the step, on top of the days.'],
            'deadline_working_days' => ['type' => 'boolean', 'description' => 'True when the days are working days only.'],
            'deadline_from_step' => ['type' => 'integer', 'description' => 'The time runs from the day the step with this id is marked done.'],
            'deadline_from_date' => ['type' => 'string', 'description' => 'The time runs from this date, written YYYY-MM-DD, for example the date a document was served. Without this and deadline_from_step it runs from today for a new step.'],
            'status' => ['type' => 'string', 'enum' => ['open', 'done', 'not_needed'], 'description' => 'done: it has happened. not_needed: an optional step that does not apply. open: not done yet, which also undoes the other two.'],
            'done_on' => ['type' => 'string', 'description' => 'With status done: the date it happened, written YYYY-MM-DD. Without it, today.'],
            'outcome' => ['type' => 'string', 'description' => 'With status done, for a step that lists outcomes: the outcome it ended in, exactly as listed.'],
        ];

        return [
            [
                'name' => 'add_workflow_step',
                'description' => 'Adds a step to the workflow of a case in this chat. Use it when the lawyer asks you to put the workflow in order or to add a step, for something this matter needs that the workflow does not have. Say where it goes with after_step or before_step; with neither it goes to the end of its stage. The step is saved at once and the lawyer sees it listed under your answer. The result gives the new step\'s id, which you can use in later calls.',
                'inputSchema' => ['type' => 'object', 'properties' => ['case_id' => $case] + $step, 'required' => ['case_id', 'name']],
            ],
            [
                'name' => 'update_workflow_step',
                'description' => 'Changes one step of the workflow of a case in this chat: its name, stage, place in the list, guidance, time limit, the document it needs, the files linked to it, or whether it is done. Send only what should change; everything you leave out stays as it is. Use it to link a document from the case folder to its step, and to mark a step done when a document in the folder or the lawyer\'s words show that it happened.',
                'inputSchema' => ['type' => 'object', 'properties' => ['case_id' => $case, 'step_id' => ['type' => 'integer', 'description' => 'The id of the step to change, from the case details.']] + $step, 'required' => ['case_id', 'step_id']],
            ],
            [
                'name' => 'delete_workflow_step',
                'description' => 'Deletes one step from the workflow of a case in this chat. Use it only for a step that cannot apply to this matter. To correct a step, change it with update_workflow_step instead.',
                'inputSchema' => ['type' => 'object', 'properties' => ['case_id' => $case, 'step_id' => ['type' => 'integer', 'description' => 'The id of the step to delete, from the case details.']], 'required' => ['case_id', 'step_id']],
            ],
        ];
    }

    public function run(string $name, mixed $input): array
    {
        try {
            return ['text' => $this->carryOut($name, $input), 'error' => false];
        } catch (WorkflowRefused $e) {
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
     * What was changed, case by case, as it is kept with the answer.
     *
     * @return list<array{case: int, name: string, lines: list<string>, before: ?array<string, mixed>, after: string, undone: bool}>
     */
    public function changes(): array
    {
        $list = [];

        foreach ($this->changed as $id => $change) {
            $list[] = ['case' => $id, 'kind' => 'workflow'] + $change + ['undone' => false];
        }

        return $list;
    }

    private function carryOut(string $name, mixed $input): string
    {
        if (! is_array($input)) {
            throw new WorkflowRefused('The tool was called without its fields.');
        }

        $id = $input['case_id'] ?? null;
        $id = is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : 0;
        unset($input['case_id']);

        // Read again each time, so a change made on the Case screen a moment ago is not lost.
        $case = isset($this->cases[$id]) ? LegalCase::find($id) : null;

        if (! $case || ! $case->openTo($this->user)) {
            throw new WorkflowRefused('No case with that id is in this chat. '.($this->cases ? 'The case ids in this chat: '.implode(', ', array_keys($this->cases)).'.' : ''));
        }

        $files = $case->files()->pluck('name')->all();
        $result = match ($name) {
            'add_workflow_step' => Workflow::add($case->flow, $input, $files),
            'update_workflow_step' => Workflow::change($case->flow, $input, $files),
            'delete_workflow_step' => Workflow::remove($case->flow, $input),
            default => throw new WorkflowRefused('There is no tool named '.$name.'.'),
        };

        if (strlen((string) json_encode($result['flow'])) > self::JSON_LIMIT) {
            throw new WorkflowRefused('The workflow would become too large to save.');
        }

        $this->changed[$id] ??= ['name' => $case->name, 'lines' => [], 'before' => $case->flow, 'after' => ''];

        $case->flow = $result['flow'];
        $case->updated_at = now();
        $case->save();

        $this->changed[$id]['lines'][] = $result['line'];
        $this->changed[$id]['after'] = Workflow::mark($case->flow);
        $this->fresh[$id] = true;

        ActivityLog::record('Case', 'The assistant changed a workflow', Str::limit($case->name.': '.$result['line'], 250, '…'), $this->user);

        if ($this->listener) {
            ($this->listener)(['case' => $id, 'line' => $result['line']]);
        }

        return $result['line'].'.'
            .($name === 'add_workflow_step' ? ' Its step id is '.$result['id'].'.' : '')
            .($result['note'] ?? '');
    }
}
