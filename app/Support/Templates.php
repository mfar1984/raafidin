<?php

namespace App\Support;

use App\Models\FirmSetting;

/**
 * The firm's workflow templates, changed on the server: a template added, changed or deleted, and its steps.
 *
 * The Settings screen builds and reads the same list (public/js/app.js, "Workflow templates"), so every field
 * here is spelled and filled as that screen does it. Each method takes the list as it is, and gives back the
 * changed list with one line saying what was done. Nothing is saved here.
 */
class Templates
{
    public const SECTIONS = ['Civil', 'Criminal', 'Conveyancing', 'Family', 'Probate', 'Corporate', 'Any'];

    public const SIDES = ['applicant', 'respondent', 'any'];

    /** The most templates the firm may keep. Far above what a firm needs. */
    public const MAX = 200;

    /** A step as the Settings screen makes it, before anything is filled in. */
    private const STEP = [
        'stage' => '', 'name' => '', 'guide' => '', 'months' => 0, 'days' => 0, 'workdays' => false, 'from' => 'start',
        'optional' => false, 'needFile' => false, 'attach' => '', 'docType' => '', 'outcomes' => [], 'judgment' => false, 'appeal' => false,
    ];

    /** What a tool may send for a template, and for one of its steps. */
    private const DETAILS = ['template_id', 'name', 'description', 'section', 'side', 'role', 'active', 'steps'];

    private const FIELDS = [
        'name', 'stage', 'guide', 'optional', 'document_needed', 'document_type',
        'deadline_days', 'deadline_months', 'deadline_working_days', 'outcomes', 'records_judgment', 'appeal_deadline', 'document_text',
    ];

    /** The fields a step's document may hold in curly brackets, which a case fills in when the document is generated. */
    public const FORM_FIELDS = ['client', 'firm', 'firm_address', 'firm_phone', 'firm_email', 'case', 'case_number', 'court', 'role', 'lawyer', 'date'];

    /**
     * The templates as the firm keeps them, or null when the Settings screen has never saved them:
     * until then the screen works from the templates it was built with, which the server does not know.
     *
     * @return list<array<string, mixed>>|null
     */
    public static function all(): ?array
    {
        $value = FirmSetting::find('templates')?->value;

        return is_array($value) ? array_values($value) : null;
    }

    /**
     * A fingerprint of the list, to tell whether it has been changed since.
     *
     * @param  list<array<string, mixed>>  $list
     */
    public static function mark(array $list): string
    {
        return sha1((string) json_encode($list));
    }

    /**
     * The templates in a few lines each, for the assistant.
     *
     * @param  list<array<string, mixed>>  $list
     * @param  array<string, mixed>  $in
     */
    public static function listing(array $list, array $in = []): string
    {
        self::known($in, ['only_active']);
        if (self::flag($in, 'only_active')) {
            $list = array_values(array_filter($list, fn ($t) => ! empty($t['active'])));
        }

        if (! $list) {
            return 'The firm has no workflow templates yet.';
        }

        $lines = [];
        foreach ($list as $t) {
            $steps = $t['steps'] ?? [];
            $stages = array_values(array_unique(array_filter(array_column($steps, 'stage'))));
            $lines[] = '[template '.$t['id'].'] '.$t['name'].'. Type of matter: '.($t['section'] ?? 'Any').'. Side: '.($t['side'] ?? 'any')
                .(($t['role'] ?? '') !== '' ? ' ('.$t['role'].')' : '').'. '.(empty($t['active']) ? 'Not active' : 'Active').'. '
                .count($steps).' '.(count($steps) === 1 ? 'step' : 'steps').($stages ? ' in the stages: '.implode('; ', $stages) : '').'.'
                .(($t['desc'] ?? '') !== '' ? ' '.$t['desc'] : '');
        }

        return "The firm's workflow templates:\n".implode("\n", $lines);
    }

    /**
     * One template with every step, for the assistant.
     *
     * @param  list<array<string, mixed>>  $list
     * @param  array<string, mixed>  $in
     */
    public static function detail(array $list, array $in): string
    {
        self::known($in, ['template_id']);
        $t = $list[self::find($list, $in)];
        $steps = $t['steps'] ?? [];
        $lines = [];

        foreach ($steps as $st) {
            $time = [];
            if (! empty($st['months'])) {
                $time[] = $st['months'].' '.($st['months'] === 1 ? 'month' : 'months');
            }
            if (! empty($st['days'])) {
                $time[] = $st['days'].' '.(empty($st['workdays']) ? '' : 'working ').($st['days'] === 1 ? 'day' : 'days');
            }
            $from = ($st['from'] ?? 'start') === 'start' ? 'the start of the case' : 'step '.$st['from'].' being done';
            $outs = [];
            foreach ($st['outcomes'] ?? [] as $o) {
                $outs[] = '"'.$o['name'].'"'.(! empty($o['opens']) ? ' opens '.implode(', ', $o['opens']) : '').(! empty($o['skips']) ? ' skips '.implode(', ', $o['skips']) : '');
            }

            $lines[] = '['.$st['id'].'] '.(($st['stage'] ?? '') !== '' ? $st['stage'].': ' : '').$st['name'].'.'
                .($time ? ' Time allowed: '.implode(' and ', $time).' from '.$from.'.' : ' No time limit.')
                .(! empty($st['optional']) ? ' Optional.' : '')
                .(! empty($st['needFile']) ? ' Needs the document: '.$st['attach'].(($st['docType'] ?? '') !== '' ? ' ('.$st['docType'].')' : '').'.' : '')
                .(($st['form'] ?? '') !== '' ? ' Generates a document ('.mb_strlen($st['form']).' characters of text).' : '')
                .(! empty($st['judgment']) ? ' Records the judgment.' : '')
                .(! empty($st['appeal']) ? ' Its time runs from the judgment, as for an appeal.' : '')
                .($outs ? ' Outcomes: '.implode('; ', $outs).'.' : '')
                .(($st['guide'] ?? '') !== '' ? ' Guidance: '.$st['guide'] : '');
        }

        return 'Template '.$t['id'].': '.$t['name'].'. Type of matter: '.($t['section'] ?? 'Any').'. Side: '.($t['side'] ?? 'any').'. Role of the client: '.(($t['role'] ?? '') !== '' ? $t['role'] : 'not set')
            .'. '.(empty($t['active']) ? 'Not active: it is not offered for new cases.' : 'Active.').(($t['desc'] ?? '') !== '' ? ' Description: '.$t['desc'] : '')
            ."\n".($lines ? "Its steps, in order, each with its step id:\n".implode("\n", $lines) : 'It has no steps yet.');
    }

    /**
     * Adds a template, or with template_id changes one: its details, and all of its steps when steps are sent.
     *
     * @param  list<array<string, mixed>>  $list
     * @param  array<string, mixed>  $in
     * @return array{list: list<array<string, mixed>>, line: string, id: int, steps: array<string, int>}
     */
    public static function save(array $list, array $in): array
    {
        self::known($in, self::DETAILS);
        $new = ! array_key_exists('template_id', $in) || $in['template_id'] === null;
        $name = self::text($in, 'name', 120);
        $section = self::text($in, 'section', 40);
        $side = self::text($in, 'side', 40);

        if ($name === '' || ($new && $name === null)) {
            throw new WorkflowRefused('Give the template a name.');
        }
        if ($section !== null && ! in_array($section, self::SECTIONS, true)) {
            throw new WorkflowRefused('section must be one of: '.implode(', ', self::SECTIONS).'.');
        }
        if ($side !== null && ! in_array($side, self::SIDES, true)) {
            throw new WorkflowRefused('side must be one of: '.implode(', ', self::SIDES).'.');
        }

        if ($new) {
            if (count($list) >= self::MAX) {
                throw new WorkflowRefused('The firm already has '.self::MAX.' templates, which is the most it can keep.');
            }
            $i = count($list);
            $t = ['id' => max(100, ...array_map(fn ($x) => (int) ($x['id'] ?? 0), $list), ...[0]) + 1, 'active' => true, 'desc' => '', 'steps' => [],
                'name' => '', 'section' => self::SECTIONS[0], 'side' => 'any', 'role' => ''];
        } else {
            $i = self::find($list, $in);
            $t = $list[$i];
        }

        // Two templates of the same name cannot be told apart when a case is registered.
        foreach ($list as $k => $other) {
            if ($name !== null && $k !== $i && mb_strtolower((string) ($other['name'] ?? '')) === mb_strtolower($name)) {
                throw new WorkflowRefused('There is already a template named "'.$other['name'].'" (template '.$other['id'].'). Change that one, or choose another name.');
            }
        }

        $said = [];
        foreach (['name' => $name, 'desc' => self::text($in, 'description', 300), 'section' => $section, 'side' => $side, 'role' => self::text($in, 'role', 60), 'active' => self::flag($in, 'active')] as $key => $value) {
            if ($value !== null && ($t[$key] ?? null) !== $value) {
                $t[$key] = $value;
                $said[] = $key === 'desc' ? 'description' : ($key === 'section' ? 'type of matter' : ($key === 'active' ? ($value ? 'made active' : 'made not active') : $key));
            }
        }

        $keys = [];
        if (array_key_exists('steps', $in) && $in['steps'] !== null) {
            [$t['steps'], $keys] = self::steps($in['steps'], self::nextId($list));
            $said[] = 'all steps replaced';
        }

        if (! $new && ! $said) {
            throw new WorkflowRefused('Nothing was changed: the template already is as you sent it.');
        }

        $list[$i] = $t;
        $count = count($t['steps']);

        return [
            'list' => array_values($list),
            'line' => $new
                ? 'Added the template “'.$t['name'].'” with '.$count.' '.($count === 1 ? 'step' : 'steps')
                : 'Changed the template “'.$t['name'].'”: '.implode(', ', $said).(array_key_exists('steps', $in) && $in['steps'] !== null ? ' ('.$count.' '.($count === 1 ? 'step' : 'steps').')' : ''),
            'id' => (int) $t['id'],
            'steps' => $keys,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $list
     * @param  array<string, mixed>  $in
     * @return array{list: list<array<string, mixed>>, line: string}
     */
    public static function remove(array $list, array $in): array
    {
        self::known($in, ['template_id']);
        $i = self::find($list, $in);
        $name = $list[$i]['name'];
        array_splice($list, $i, 1);

        return ['list' => $list, 'line' => 'Deleted the template “'.$name.'”'];
    }

    /**
     * @param  list<array<string, mixed>>  $list
     * @param  array<string, mixed>  $in
     * @return array{list: list<array<string, mixed>>, line: string, id: int}
     */
    public static function addStep(array $list, array $in): array
    {
        self::known($in, array_merge(['template_id', 'after_step', 'before_step', 'deadline_after_step'], self::FIELDS));
        $i = self::find($list, $in);
        $steps = $list[$i]['steps'] ?? [];

        if (count($steps) >= Workflow::MAX_STEPS) {
            throw new WorkflowRefused('The template already has '.Workflow::MAX_STEPS.' steps, which is the most one can hold.');
        }

        $step = ['id' => self::nextId($list)] + self::STEP;
        self::fill($step, $in, $steps, true);

        [$at, $stage] = self::place($steps, $in);
        if ($step['stage'] === '') {
            $step['stage'] = $stage;
        }
        if ($at === null) {
            // With no place named it goes to the end of its stage, or to the end of the list for a new stage.
            $at = count($steps);
            foreach ($steps as $k => $st) {
                if ($st['stage'] === $step['stage']) {
                    $at = $k + 1;
                }
            }
        }
        array_splice($steps, $at, 0, [$step]);
        $list[$i]['steps'] = $steps;

        return ['list' => $list, 'line' => 'Template “'.$list[$i]['name'].'”: added the step “'.$step['name'].'”'.($step['stage'] !== '' ? ' to the stage “'.$step['stage'].'”' : ''), 'id' => $step['id']];
    }

    /**
     * @param  list<array<string, mixed>>  $list
     * @param  array<string, mixed>  $in
     * @return array{list: list<array<string, mixed>>, line: string}
     */
    public static function changeStep(array $list, array $in): array
    {
        self::known($in, array_merge(['template_id', 'step_id', 'after_step', 'before_step', 'deadline_after_step'], self::FIELDS));
        $i = self::find($list, $in);
        $steps = $list[$i]['steps'] ?? [];
        $k = self::step($steps, $in['step_id'] ?? null);
        $step = $steps[$k];
        $was = $step;

        self::fill($step, $in, $steps, false);

        $moved = false;
        if (array_key_exists('after_step', $in) || array_key_exists('before_step', $in)) {
            array_splice($steps, $k, 1);
            [$at, $stage] = self::place($steps, $in);
            if (! array_key_exists('stage', $in)) {
                $step['stage'] = $stage;
            }
            array_splice($steps, $at ?? count($steps), 0, [$step]);
            $moved = true;
        } else {
            $steps[$k] = $step;
        }

        if (! $moved && $step === $was) {
            throw new WorkflowRefused('Nothing was changed: the step already is as you sent it.');
        }

        $list[$i]['steps'] = $steps;

        return ['list' => $list, 'line' => 'Template “'.$list[$i]['name'].'”: changed the step “'.$step['name'].'”'.($moved ? ' and moved it' : '')];
    }

    /**
     * @param  list<array<string, mixed>>  $list
     * @param  array<string, mixed>  $in
     * @return array{list: list<array<string, mixed>>, line: string}
     */
    public static function removeStep(array $list, array $in): array
    {
        self::known($in, ['template_id', 'step_id']);
        $i = self::find($list, $in);
        $steps = $list[$i]['steps'] ?? [];
        $k = self::step($steps, $in['step_id'] ?? null);
        $gone = $steps[$k];
        array_splice($steps, $k, 1);

        // The steps that pointed at it are set right, as the Settings screen does.
        foreach ($steps as &$st) {
            if (($st['from'] ?? 'start') === $gone['id']) {
                $st['from'] = 'start';
            }
            $st['outcomes'] ??= [];
            foreach ($st['outcomes'] as &$o) {
                $o['opens'] = array_values(array_filter($o['opens'], fn ($id) => $id !== $gone['id']));
                $o['skips'] = array_values(array_filter($o['skips'], fn ($id) => $id !== $gone['id']));
            }
            unset($o);
        }
        unset($st);
        $list[$i]['steps'] = $steps;

        return ['list' => $list, 'line' => 'Template “'.$list[$i]['name'].'”: deleted the step “'.$gone['name'].'”'];
    }

    /**
     * The steps of a whole template as the assistant sends them. They point at each other by a key the assistant
     * made up for the purpose, which becomes a step id here.
     *
     * @return array{0: list<array<string, mixed>>, 1: array<string, int>}
     */
    private static function steps(mixed $rows, int $next): array
    {
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new WorkflowRefused('steps must be a list of steps.');
        }
        if (count($rows) > Workflow::MAX_STEPS) {
            throw new WorkflowRefused('A template can hold up to '.Workflow::MAX_STEPS.' steps.');
        }

        $keys = [];
        $steps = [];
        foreach ($rows as $n => $row) {
            if (! is_array($row)) {
                throw new WorkflowRefused('Step '.($n + 1).' of steps is not a step.');
            }
            try {
                self::known($row, array_merge(['key', 'deadline_after'], self::FIELDS));
                $key = self::text($row, 'key', 60);
                if ($key !== null && $key !== '') {
                    if (isset($keys[$key])) {
                        throw new WorkflowRefused('The key "'.$key.'" is used by two steps.');
                    }
                    $keys[$key] = $next + $n;
                }
            } catch (WorkflowRefused $e) {
                throw new WorkflowRefused('Step '.($n + 1).' of steps: '.$e->getMessage());
            }
            $steps[] = ['id' => $next + $n] + self::STEP;
        }

        $stage = '';
        foreach ($rows as $n => $row) {
            try {
                // Keys become the ids they stand for, then the step is filled like any other.
                $in = array_diff_key($row, ['key' => 1, 'deadline_after' => 1]);
                $after = self::text($row, 'deadline_after', 60);
                if ($after !== null && $after !== '') {
                    $in['deadline_after_step'] = $keys[$after] ?? throw new WorkflowRefused('deadline_after names the key "'.$after.'", which no step has.');
                }
                foreach (is_array($row['outcomes'] ?? null) ? $row['outcomes'] : [] as $o => $outcome) {
                    foreach (['opens', 'skips'] as $list) {
                        foreach (is_array($outcome) && is_array($outcome[$list] ?? null) ? $outcome[$list] : [] as $p => $key) {
                            $in['outcomes'][$o][$list][$p] = is_string($key) && isset($keys[$key]) ? $keys[$key]
                                : throw new WorkflowRefused('An outcome names the key "'.(is_scalar($key) ? $key : '?').'", which no step has.');
                        }
                    }
                }
                self::fill($steps[$n], $in, $steps, true);
            } catch (WorkflowRefused $e) {
                throw new WorkflowRefused('Step '.($n + 1).' of steps: '.$e->getMessage());
            }
            // A step with no stage belongs to the stage of the step before it.
            $steps[$n]['stage'] = $stage = $steps[$n]['stage'] !== '' ? $steps[$n]['stage'] : $stage;
        }

        return [$steps, $keys];
    }

    /**
     * Fills a step from what a tool sent. What was not sent stays as it is.
     *
     * @param  array<string, mixed>  $step
     * @param  array<string, mixed>  $in
     * @param  list<array<string, mixed>>  $steps  The other steps of the template, which this one may point at.
     */
    private static function fill(array &$step, array $in, array $steps, bool $new): void
    {
        $name = self::text($in, 'name', 200);
        if ($name === '' || ($new && $name === null)) {
            throw new WorkflowRefused('Give the step a name.');
        }

        foreach (['name' => $name, 'stage' => self::text($in, 'stage', 80), 'guide' => self::text($in, 'guide', 600)] as $key => $value) {
            if ($value !== null) {
                $step[$key] = $value;
            }
        }
        foreach (['optional' => 'optional', 'records_judgment' => 'judgment', 'appeal_deadline' => 'appeal', 'deadline_working_days' => 'workdays'] as $sent => $key) {
            if (($flag = self::flag($in, $sent)) !== null) {
                $step[$key] = $flag;
            }
        }
        foreach (['deadline_days' => ['days', 3650], 'deadline_months' => ['months', 240]] as $sent => [$key, $max]) {
            if (($n = self::whole($in, $sent, 0, $max)) !== null) {
                $step[$key] = $n;
            }
        }

        // The text of a document the step generates. Its line breaks are kept: they are the layout of the document.
        if (array_key_exists('document_text', $in) && $in['document_text'] !== null) {
            if (! is_string($in['document_text']) || mb_strlen($in['document_text']) > 20000) {
                throw new WorkflowRefused('document_text must be text of up to 20,000 characters.');
            }
            $form = trim(str_replace(["\r\n", "\r"], "\n", $in['document_text']));
            if (preg_match_all('/\{([a-z_]+)\}/', $form, $used) && ($unknown = array_diff(array_unique($used[1]), self::FORM_FIELDS))) {
                throw new WorkflowRefused('document_text uses '.implode(', ', array_map(fn ($f) => '{'.$f.'}', $unknown)).', which a case cannot fill. The fields are: '.implode(', ', array_map(fn ($f) => '{'.$f.'}', self::FORM_FIELDS)).'. Write anything else as a blank in square brackets.');
            }
            $step['form'] = $form;
        }

        if (($doc = self::text($in, 'document_needed', 200)) !== null) {
            $step['attach'] = $doc;
            $step['needFile'] = $doc !== '';
            if ($doc === '') {
                $step['docType'] = '';
            }
        }
        if (($type = self::text($in, 'document_type', 40)) !== null && $type !== '') {
            if (! in_array($type, Workflow::DOC_TYPES, true)) {
                throw new WorkflowRefused('document_type must be one of: '.implode(', ', Workflow::DOC_TYPES).'.');
            }
            $step['docType'] = $type;
        }

        $ids = array_map(fn ($st) => $st['id'], $steps);
        if (array_key_exists('deadline_after_step', $in) && $in['deadline_after_step'] !== null) {
            $from = self::whole($in, 'deadline_after_step', 0, PHP_INT_MAX);
            if ($from !== 0 && ($from === $step['id'] || ! in_array($from, $ids, true))) {
                throw new WorkflowRefused('deadline_after_step must be the id of another step of this template, or 0 for the start of the case.');
            }
            $step['from'] = $from === 0 ? 'start' : $from;
        }

        if (array_key_exists('outcomes', $in) && $in['outcomes'] !== null) {
            if (! is_array($in['outcomes']) || ! array_is_list($in['outcomes']) || count($in['outcomes']) > 12) {
                throw new WorkflowRefused('outcomes must be a list of up to 12 outcomes.');
            }
            $outcomes = [];
            foreach ($in['outcomes'] as $o) {
                if (! is_array($o)) {
                    throw new WorkflowRefused('Each outcome needs a name.');
                }
                self::known($o, ['name', 'opens', 'skips']);
                $label = self::text($o, 'name', 120);
                if ($label === null || $label === '') {
                    throw new WorkflowRefused('Each outcome needs a name.');
                }
                $links = [];
                foreach (['opens', 'skips'] as $key) {
                    $links[$key] = [];
                    foreach (is_array($o[$key] ?? null) ? $o[$key] : [] as $id) {
                        if (! is_int($id) || $id === $step['id'] || ! in_array($id, $ids, true)) {
                            throw new WorkflowRefused('The outcome "'.$label.'" '.$key.' a step that is not another step of this template.');
                        }
                        $links[$key][] = $id;
                    }
                }
                $outcomes[] = ['name' => $label, 'opens' => array_values(array_unique($links['opens'])), 'skips' => array_values(array_unique($links['skips']))];
            }
            $step['outcomes'] = $outcomes;
        }
    }

    /**
     * Where a step goes: the position in the list, and the stage of the step it was placed by.
     *
     * @param  list<array<string, mixed>>  $steps
     * @param  array<string, mixed>  $in
     * @return array{0: ?int, 1: string}
     */
    private static function place(array $steps, array $in): array
    {
        $after = self::whole($in, 'after_step', 1, PHP_INT_MAX);
        $before = self::whole($in, 'before_step', 1, PHP_INT_MAX);

        if ($after !== null && $before !== null) {
            throw new WorkflowRefused('Send after_step or before_step, not both.');
        }
        if ($after === null && $before === null) {
            return [null, ''];
        }

        $k = self::step($steps, $after ?? $before);

        return [$after !== null ? $k + 1 : $k, (string) $steps[$k]['stage']];
    }

    /**
     * @param  list<array<string, mixed>>  $list
     * @param  array<string, mixed>  $in
     */
    private static function find(array $list, array $in): int
    {
        $id = self::whole($in, 'template_id', 1, PHP_INT_MAX);

        foreach ($list as $i => $t) {
            if (($t['id'] ?? null) === $id) {
                return $i;
            }
        }

        throw new WorkflowRefused('There is no template with the id '.($id ?? '(none sent)').'. Use list_workflow_templates to see the templates and their ids.');
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     */
    private static function step(array $steps, mixed $id): int
    {
        foreach ($steps as $k => $st) {
            if ($st['id'] === $id || (is_string($id) && ctype_digit($id) && $st['id'] === (int) $id)) {
                return $k;
            }
        }

        throw new WorkflowRefused('This template has no step with the id '.(is_scalar($id) ? $id : '(none sent)').'. Use read_workflow_template to see its steps and their ids.');
    }

    /**
     * An id no step of any template has yet.
     *
     * @param  list<array<string, mixed>>  $list
     */
    private static function nextId(array $list): int
    {
        $max = 0;
        foreach ($list as $t) {
            foreach ($t['steps'] ?? [] as $st) {
                $max = max($max, (int) ($st['id'] ?? 0));
            }
        }

        return $max + 1;
    }

    /**
     * @param  array<string, mixed>  $in
     * @param  list<string>  $fields
     */
    private static function known(array $in, array $fields): void
    {
        $unknown = array_diff(array_keys($in), $fields);

        if ($unknown) {
            throw new WorkflowRefused('This does not take '.implode(', ', array_map(fn ($key) => '"'.$key.'"', $unknown)).'. Nothing was changed.');
        }
    }

    /**
     * @param  array<string, mixed>  $in
     */
    private static function text(array $in, string $key, int $max): ?string
    {
        if (! array_key_exists($key, $in) || $in[$key] === null) {
            return null;
        }
        if (! is_string($in[$key])) {
            throw new WorkflowRefused($key.' must be text.');
        }

        $text = trim(preg_replace('/\s+/u', ' ', $in[$key]) ?? '');
        if (mb_strlen($text) > $max) {
            throw new WorkflowRefused($key.' can be up to '.$max.' characters.');
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $in
     */
    private static function whole(array $in, string $key, int $min, int $max): ?int
    {
        if (! array_key_exists($key, $in) || $in[$key] === null) {
            return null;
        }

        $value = $in[$key];
        if (is_string($value) && preg_match('/^\d{1,9}$/', $value)) {
            $value = (int) $value;
        }
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        if (! is_int($value) || $value < $min || $value > $max) {
            throw new WorkflowRefused($key.' must be a whole number'.($max < PHP_INT_MAX ? ' from '.$min.' to '.$max : '').'.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $in
     */
    private static function flag(array $in, string $key): ?bool
    {
        if (! array_key_exists($key, $in) || $in[$key] === null) {
            return null;
        }
        if (! is_bool($in[$key])) {
            throw new WorkflowRefused($key.' must be true or false.');
        }

        return $in[$key];
    }
}
