<?php

namespace App\Assistant;

use App\Models\ActivityLog;
use App\Models\FirmSetting;
use App\Models\User;
use App\Support\Templates;
use App\Support\Workflow;
use App\Support\WorkflowRefused;
use Illuminate\Support\Str;

/**
 * Lets the assistant read and change the firm's workflow templates (Settings, Templates): add a template,
 * change one, delete one, and add, change and delete its steps.
 *
 * Offered only to the people who may change the firm's settings. Each change is saved at once, written to the
 * log under the name of the person who asked, and kept with the templates as they were before the answer,
 * so the person can see what was done and undo it.
 */
class TemplateTools implements Tools
{
    /** The most the templates may weigh together as JSON. */
    private const JSON_LIMIT = 2 * 1024 * 1024;

    /** @var list<string> */
    private array $lines = [];

    /** @var list<array<string, mixed>>|null The templates as they were before the first change of this answer. */
    private ?array $before = null;

    private string $after = '';

    private bool $fresh = false;

    /** @var (callable(array<string, mixed>): void)|null */
    private $listener = null;

    public function __construct(private User $user) {}

    /**
     * Hears of each change as it is made (line), and of the templates as they now stand once a set of changes is complete (templates).
     *
     * @param  callable(array<string, mixed>): void  $listener
     */
    public function listen(callable $listener): void
    {
        $this->listener = $listener;
    }

    public function definitions(): array
    {
        $template = ['type' => 'integer', 'description' => 'The template id, from list_workflow_templates.'];
        $step = [
            'name' => ['type' => 'string', 'description' => 'The name of the step, as a short instruction, in the language the firm\'s templates use.'],
            'stage' => ['type' => 'string', 'description' => 'The stage the step belongs to, for example "Pra-Tindakan". Steps of one stage stand together.'],
            'guide' => ['type' => 'string', 'description' => 'One or two sentences on what to do at this step. Name the rule, statute or order a time limit comes from. Up to 600 characters.'],
            'optional' => ['type' => 'boolean', 'description' => 'True when the step may be marked not needed in a case.'],
            'document_needed' => ['type' => 'string', 'description' => 'The document that must be attached before the step can be marked done, for example "Sealed copy of the writ". An empty string means none.'],
            'document_type' => ['type' => 'string', 'enum' => Workflow::DOC_TYPES, 'description' => 'What kind of document that is.'],
            'deadline_days' => ['type' => 'integer', 'description' => 'Days allowed for the step. 0 with deadline_months 0 means no time limit.'],
            'deadline_months' => ['type' => 'integer', 'description' => 'Calendar months allowed for the step, on top of the days.'],
            'deadline_working_days' => ['type' => 'boolean', 'description' => 'True when the days are working days only.'],
            'document_text' => ['type' => 'string', 'description' => 'The full text of a document this step generates, for example a letter of appointment. A case then offers "Generate document" at the step and downloads the text as a Word file with its own names filled in. Put a field in curly brackets where a name belongs: '.implode(', ', array_map(fn ($f) => '{'.$f.'}', Templates::FORM_FIELDS)).'. Anything else the case must supply is a blank in square brackets, to fill by hand. Start a line with # for a centred heading. An empty string removes the document.'],
            'records_judgment' => ['type' => 'boolean', 'description' => 'True for the one step at which the judgment is recorded. The case then asks for its date and the level of court.'],
            'appeal_deadline' => ['type' => 'boolean', 'description' => 'True for the step of filing an appeal: its time then runs from the recorded judgment, 14 days from a subordinate court or one month from the High Court.'],
        ];
        $outcomes = fn (string $how, array $item) => ['type' => 'array', 'description' => 'For a step that can end in more than one way: the outcomes staff choose from when they mark it done. An outcome can open steps, which then wait until it is chosen, and skip steps that no longer apply. '.$how,
            'items' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string', 'description' => 'The outcome, for example "Defendan gagal hadir".'],
                'opens' => ['type' => 'array', 'items' => $item], 'skips' => ['type' => 'array', 'items' => $item]], 'required' => ['name']]];
        $byId = $step + [
            'outcomes' => $outcomes('Steps are named by their step ids.', ['type' => 'integer']),
            'deadline_after_step' => ['type' => 'integer', 'description' => 'The time runs from the day the step with this id is marked done. 0: from the day the case starts.'],
            'after_step' => ['type' => 'integer', 'description' => 'Put the step directly after the step with this id.'],
            'before_step' => ['type' => 'integer', 'description' => 'Put the step directly before the step with this id.'],
        ];
        $byKey = ['key' => ['type' => 'string', 'description' => 'A short label of your own for this step, for example "serve", needed only when another step points at it with deadline_after or in an outcome.']] + $step + [
            'outcomes' => $outcomes('Steps are named by their keys.', ['type' => 'string']),
            'deadline_after' => ['type' => 'string', 'description' => 'The key of the step whose completion starts the time. Without it the time runs from the day the case starts.'],
        ];

        return [
            [
                'name' => 'list_workflow_templates',
                'description' => 'Lists the firm\'s workflow templates (Settings, Templates): each with its id, type of matter, side, whether it is active, and its stages. Call it before you add or change a template.',
                'inputSchema' => ['type' => 'object', 'properties' => ['only_active' => ['type' => 'boolean', 'description' => 'True to leave out the templates that are not active.']]],
            ],
            [
                'name' => 'read_workflow_template',
                'description' => 'Reads one workflow template with every step: its step id, stage, time allowed, guidance, document and outcomes. Call it before you change the steps of a template.',
                'inputSchema' => ['type' => 'object', 'properties' => ['template_id' => $template], 'required' => ['template_id']],
            ],
            [
                'name' => 'save_workflow_template',
                'description' => 'Adds a workflow template to the firm\'s Settings, or with template_id changes one. Use it when the lawyer asks you to add a template, or to correct or rewrite one. Without template_id a new template is added: send its name, type of matter, side and steps. With template_id only what you send changes; when you send steps, they replace all the steps of the template, so send the complete list. To change a few steps of a template use add_template_step, update_template_step and delete_template_step instead. The change is saved at once and the lawyer sees it listed under your answer and can undo it there. The result gives the template id.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'template_id' => ['type' => 'integer', 'description' => 'The id of the template to change. Leave it out to add a new template.'],
                    'name' => ['type' => 'string', 'description' => 'The name of the template, for example "Fitnah - Plaintif". No two templates may share a name.'],
                    'description' => ['type' => 'string', 'description' => 'One sentence on when to use the template.'],
                    'section' => ['type' => 'string', 'enum' => Templates::SECTIONS, 'description' => 'The type of matter. A template of the type "Any" is not offered when a case is registered; it is added to a case later as an extra stage, for example enforcement or an appeal.'],
                    'side' => ['type' => 'string', 'enum' => Templates::SIDES, 'description' => 'The side the firm acts for: applicant (plaintiff, petitioner, purchaser), respondent (defendant, vendor), or any.'],
                    'role' => ['type' => 'string', 'description' => 'The client\'s role as the firm writes it, for example "Plaintif" or "Defendan".'],
                    'active' => ['type' => 'boolean', 'description' => 'Whether the template is offered for cases. A new template is active unless you send false.'],
                    'steps' => ['type' => 'array', 'description' => 'The steps in order. A step with no stage belongs to the stage of the step before it.', 'items' => ['type' => 'object', 'properties' => $byKey, 'required' => ['name']]],
                ]],
            ],
            [
                'name' => 'delete_workflow_template',
                'description' => 'Deletes one workflow template from the firm\'s Settings. Use it only when the lawyer asks in plain words for that template to be deleted. Cases that already follow it keep their steps.',
                'inputSchema' => ['type' => 'object', 'properties' => ['template_id' => $template], 'required' => ['template_id']],
            ],
            [
                'name' => 'add_template_step',
                'description' => 'Adds one step to a workflow template. Say where it goes with after_step or before_step; with neither it goes to the end of its stage. The result gives the new step\'s id.',
                'inputSchema' => ['type' => 'object', 'properties' => ['template_id' => $template] + $byId, 'required' => ['template_id', 'name']],
            ],
            [
                'name' => 'update_template_step',
                'description' => 'Changes one step of a workflow template: its name, stage, place in the list, guidance, time limit, document or outcomes. Send only what should change; everything you leave out stays as it is.',
                'inputSchema' => ['type' => 'object', 'properties' => ['template_id' => $template, 'step_id' => ['type' => 'integer', 'description' => 'The id of the step to change, from read_workflow_template.']] + $byId, 'required' => ['template_id', 'step_id']],
            ],
            [
                'name' => 'delete_template_step',
                'description' => 'Deletes one step from a workflow template. Steps that counted their time from it, or that one of its outcomes opened, are set right.',
                'inputSchema' => ['type' => 'object', 'properties' => ['template_id' => $template, 'step_id' => ['type' => 'integer', 'description' => 'The id of the step to delete, from read_workflow_template.']], 'required' => ['template_id', 'step_id']],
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
            ($this->listener)(['templates' => Templates::all() ?? []]);
        }

        $this->fresh = false;
    }

    /**
     * What was changed, as it is kept with the answer. The templates are the firm's, not a case's, so the case is 0.
     *
     * @return list<array<string, mixed>>
     */
    public function changes(): array
    {
        return $this->lines
            ? [['case' => 0, 'kind' => 'templates', 'name' => 'Workflow templates', 'lines' => $this->lines, 'before' => $this->before, 'after' => $this->after, 'undone' => false]]
            : [];
    }

    private function carryOut(string $name, mixed $input): string
    {
        // An empty input arrives as an empty list or an empty object.
        $input = is_object($input) ? (array) $input : $input;
        if (! is_array($input)) {
            throw new WorkflowRefused('The tool was called without its fields.');
        }

        // The person may have lost the right since the chat began.
        if (! $this->user->fresh()?->canManage()) {
            throw new WorkflowRefused('The person asking may not change the firm\'s settings.');
        }

        // Read again each time, so a change made on the Settings screen a moment ago is not lost.
        $list = Templates::all();
        if ($list === null) {
            throw new WorkflowRefused('The firm\'s templates have not reached the server yet. Ask the lawyer to reload this page once, then to ask again.');
        }

        if ($name === 'list_workflow_templates') {
            return Templates::listing($list, $input);
        }
        if ($name === 'read_workflow_template') {
            return Templates::detail($list, $input);
        }

        $result = match ($name) {
            'save_workflow_template' => Templates::save($list, $input),
            'delete_workflow_template' => Templates::remove($list, $input),
            'add_template_step' => Templates::addStep($list, $input),
            'update_template_step' => Templates::changeStep($list, $input),
            'delete_template_step' => Templates::removeStep($list, $input),
            default => throw new WorkflowRefused('There is no tool named '.$name.'.'),
        };

        if (strlen((string) json_encode($result['list'])) > self::JSON_LIMIT) {
            throw new WorkflowRefused('The templates would become too large to save.');
        }

        $this->before ??= $list;
        FirmSetting::updateOrCreate(['key' => 'templates'], ['value' => $result['list']]);
        $this->after = Templates::mark($result['list']);
        $this->lines[] = $result['line'];
        $this->fresh = true;

        ActivityLog::record('Settings', 'The assistant changed the workflow templates', Str::limit($result['line'], 250, '…'), $this->user);

        if ($this->listener) {
            ($this->listener)(['line' => $result['line']]);
        }

        return $result['line'].'.'
            .($name === 'save_workflow_template' ? ' Its template id is '.$result['id'].'.'.($result['steps'] ? ' Step ids by key: '.implode(', ', array_map(fn ($key, $id) => $key.' = '.$id, array_keys($result['steps']), $result['steps'])).'.' : '') : '')
            .($name === 'add_template_step' ? ' Its step id is '.$result['id'].'.' : '')
            .' Cases that have already started are not changed by this.';
    }
}
