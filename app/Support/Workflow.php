<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A case's workflow, changed on the server: steps added, changed and deleted.
 *
 * The Case screen builds and reads the same structure (public/js/app.js, "Cases"), so every field
 * here is spelled and filled as that screen does it. Each method takes the workflow as it is,
 * and gives back the changed workflow with one line saying what was done. Nothing is saved here.
 */
class Workflow
{
    public const DOC_TYPES = ['Court document', 'Correspondence', 'Contract', 'Evidence'];

    /** The most steps one workflow may hold. Far above what a real case needs. */
    public const MAX_STEPS = 300;

    /** What the tools may send for a step, besides the ids that say which step and where. */
    private const FIELDS = [
        'name', 'stage', 'guide', 'optional', 'document_needed', 'document_type', 'files',
        'deadline_days', 'deadline_months', 'deadline_working_days', 'deadline_from_step', 'deadline_from_date',
        'status', 'done_on', 'outcome', 'after_step', 'before_step',
    ];

    /** A step as the Case screen makes it, before anything is filled in. */
    private const STEP = [
        'stage' => '', 'name' => '', 'guide' => '', 'months' => 0, 'days' => 0, 'workdays' => false, 'from' => 'start',
        'optional' => false, 'needFile' => false, 'attach' => '', 'docType' => '', 'outcomes' => [], 'judgment' => false, 'appeal' => false,
        't0' => null, 'done' => null, 'skipped' => false, 'skipBy' => 0, 'outcome' => '', 'level' => '', 'file' => '',
    ];

    /**
     * A workflow with no steps, for a case that has none yet.
     *
     * @return array<string, mixed>
     */
    public static function blank(): array
    {
        return ['tpl' => 'Custom workflow', 'role' => '', 'side' => 'any', 'started' => self::stamp(now()), 'judgment' => null, 'added' => [], 'steps' => []];
    }

    /**
     * The workflow of a new case, copied from a template as the Case screen copies it: every step open,
     * with its time counted from the day the case starts. The steps are numbered afresh, and what points
     * at a step (the step a time limit runs from, the steps an outcome opens or skips) follows its new number.
     *
     * @param  array<string, mixed>  $template
     * @return array<string, mixed>
     */
    public static function start(array $template, CarbonInterface $at, ?string $role = null): array
    {
        $at = self::stamp($at);
        $ids = [];
        foreach (array_values($template['steps'] ?? []) as $n => $step) {
            $ids[$step['id']] = $n + 1;
        }

        $steps = [];
        foreach (array_values($template['steps'] ?? []) as $n => $step) {
            $from = $step['from'] ?? 'start';
            $step['id'] = $n + 1;
            $step['from'] = $from === 'start' ? 'start' : ($ids[$from] ?? 'start');
            $step['outcomes'] = array_map(fn ($o) => [
                'name' => $o['name'],
                'opens' => array_values(array_filter(array_map(fn ($i) => $ids[$i] ?? null, $o['opens'] ?? []))),
                'skips' => array_values(array_filter(array_map(fn ($i) => $ids[$i] ?? null, $o['skips'] ?? []))),
            ], $step['outcomes'] ?? []);
            $steps[] = $step + ['t0' => $at, 'done' => null, 'skipped' => false, 'skipBy' => 0, 'outcome' => '', 'level' => '', 'file' => ''];
        }

        return ['tpl' => $template['name'], 'role' => $role ?? ($template['role'] ?? ''), 'side' => $template['side'] ?? 'any',
            'started' => $at, 'judgment' => null, 'added' => [], 'steps' => $steps];
    }

    /**
     * Stands for a workflow as it is now: two workflows with the same mark are the same.
     *
     * @param  array<string, mixed>|null  $flow
     */
    public static function mark(?array $flow): string
    {
        return sha1((string) json_encode($flow));
    }

    /**
     * The steps as lines of text, each with its id, for the assistant to read.
     *
     * @param  array<string, mixed>|null  $flow
     * @return list<string>
     */
    public static function listing(?array $flow): array
    {
        $steps = $flow['steps'] ?? [];
        $lines = [];

        foreach ($steps as $step) {
            $state = match (true) {
                ! empty($step['done']) => 'Done on '.self::show($step['done']).(($step['outcome'] ?? '') !== '' ? ', outcome: '.$step['outcome'] : ''),
                ! empty($step['skipped']) => 'Not needed',
                self::waiting($steps, $step) => 'Waiting for the outcome of an earlier step',
                default => 'Open',
            };
            $line = '['.$step['id'].'] '.(($step['stage'] ?? '') !== '' ? $step['stage'] : 'No stage').' > '.$step['name'].'. '.$state.'. '.self::allowed($step).'.';

            if (! empty($step['optional'])) {
                $line .= ' Optional.';
            }
            if (($step['file'] ?? '') !== '') {
                $line .= ' Linked file: '.$step['file'].'.';
            } elseif (! empty($step['needFile'])) {
                $line .= ' Needs a document before it can be marked done: '.$step['attach'].(($step['docType'] ?? '') !== '' ? ' ('.$step['docType'].')' : '').'.';
            }
            if (! empty($step['outcomes'])) {
                $line .= ' Outcomes to choose from when it is done: '.implode('; ', array_column($step['outcomes'], 'name')).'.';
            }
            if (! empty($step['judgment'])) {
                $line .= ' Records the judgment, so it is marked done on the Case screen only.';
            }
            if (($step['guide'] ?? '') !== '') {
                $line .= ' Guidance: '.$step['guide'];
            }

            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * Adds a step.
     *
     * @param  array<string, mixed>|null  $flow
     * @param  array<string, mixed>  $in  What the tool was sent.
     * @param  list<string>  $files  The names of the files in the case folder.
     * @return array{flow: array<string, mixed>, line: string, id: int}
     */
    public static function add(?array $flow, array $in, array $files): array
    {
        self::known($in, self::FIELDS);

        $flow ??= self::blank();
        $steps = array_values($flow['steps'] ?? []);

        if (count($steps) >= self::MAX_STEPS) {
            throw new WorkflowRefused('This workflow already has '.self::MAX_STEPS.' steps, which is the most it can hold.');
        }
        if (in_array(self::text($in, 'name', 200), [null, ''], true)) {
            throw new WorkflowRefused('Give the step a name.');
        }

        [$at, $near] = self::place($steps, $in);
        $stage = self::text($in, 'stage', 100);

        if ($at === null) {
            // No place was given: the end of its stage if the workflow has that stage, else the end of the workflow.
            $last = null;
            foreach ($steps as $i => $step) {
                if ($stage !== null && ($step['stage'] ?? '') === $stage) {
                    $last = $i;
                }
            }
            $at = $last === null ? count($steps) : $last + 1;
            $near = $last === null ? ($steps ? $steps[count($steps) - 1] : null) : $steps[$last];
        }

        $step = ['id' => self::nextId($steps)] + self::STEP;
        $step['t0'] = self::stamp(now());
        $step['stage'] = $stage ?? ($near['stage'] ?? '');
        $notes = self::fill($step, $in, $steps, $files, true);

        array_splice($steps, $at, 0, [$step]);
        $flow['steps'] = $steps;
        $notes = array_merge($notes, self::state($flow, $step['id'], $in));

        return [
            'flow' => $flow,
            'line' => 'Added the step “'.$step['name'].'”'.($step['stage'] !== '' ? ' to the stage “'.$step['stage'].'”' : '').($notes ? ': '.implode(', ', $notes) : ''),
            'id' => $step['id'],
        ];
    }

    /**
     * Changes a step: what it says, where it stands in the list, its time limit, its file, whether it is done.
     *
     * @param  array<string, mixed>|null  $flow
     * @param  array<string, mixed>  $in
     * @param  list<string>  $files
     * @return array{flow: array<string, mixed>, line: string, id: int}
     */
    public static function change(?array $flow, array $in, array $files): array
    {
        self::known($in, array_merge(self::FIELDS, ['step_id']));

        $steps = array_values($flow['steps'] ?? []);
        $id = self::whole($in, 'step_id', 1, PHP_INT_MAX) ?? throw new WorkflowRefused('Say which step with step_id.');
        $i = self::find($steps, $id);
        $step = $steps[$i];
        $was = $step['name'];
        $notes = [];

        if (array_key_exists('after_step', $in) || array_key_exists('before_step', $in)) {
            $rest = $steps;
            array_splice($rest, $i, 1);
            [$at, $near] = self::place($rest, $in);
            if (! array_key_exists('stage', $in) && ($near['stage'] ?? '') !== ($step['stage'] ?? '')) {
                $in['stage'] = $near['stage'] ?? '';
            }
            array_splice($rest, $at, 0, [$step]);
            $steps = $rest;
            $i = $at;
            $notes[] = 'moved';
        }

        $stage = self::text($in, 'stage', 100);
        if ($stage !== null && $stage !== ($step['stage'] ?? '')) {
            $step['stage'] = $stage;
            $notes[] = $stage === '' ? 'taken out of its stage' : 'now in the stage “'.$stage.'”';
        }

        $notes = array_merge($notes, self::fill($step, $in, $steps, $files, false));
        $steps[$i] = $step;
        $flow['steps'] = $steps;
        $notes = array_merge($notes, self::state($flow, $id, $in));

        if (! $notes) {
            throw new WorkflowRefused('Nothing about the step would change. It was left as it is.');
        }

        return ['flow' => $flow, 'line' => 'Changed the step “'.$was.'”: '.implode(', ', $notes), 'id' => $id];
    }

    /**
     * Deletes a step. Steps that pointed at it are set right: one whose time ran from it now counts from
     * the day it was itself added, and one it had marked "not needed" is open again.
     *
     * @param  array<string, mixed>|null  $flow
     * @param  array<string, mixed>  $in
     * @return array{flow: array<string, mixed>, line: string, id: int, note: string}
     */
    public static function remove(?array $flow, array $in): array
    {
        self::known($in, ['step_id']);

        $steps = array_values($flow['steps'] ?? []);
        $id = self::whole($in, 'step_id', 1, PHP_INT_MAX) ?? throw new WorkflowRefused('Say which step with step_id.');
        $i = self::find($steps, $id);
        $gone = $steps[$i];
        array_splice($steps, $i, 1);
        $loose = [];

        foreach ($steps as &$step) {
            if (($step['from'] ?? 'start') !== 'start' && (int) $step['from'] === $id) {
                $step['from'] = 'start';
                if (! empty($step['months']) || ! empty($step['days'])) {
                    $loose[] = '['.$step['id'].'] '.$step['name'];
                }
            }
            if ((int) ($step['skipBy'] ?? 0) === $id) {
                $step['skipped'] = false;
                $step['skipBy'] = 0;
            }
            foreach ($step['outcomes'] ?? [] as $n => $outcome) {
                $step['outcomes'][$n]['opens'] = array_values(array_filter($outcome['opens'] ?? [], fn ($x) => (int) $x !== $id));
                $step['outcomes'][$n]['skips'] = array_values(array_filter($outcome['skips'] ?? [], fn ($x) => (int) $x !== $id));
            }
        }
        unset($step);

        if ((int) ($flow['judgment']['by'] ?? 0) === $id) {
            $flow['judgment'] = null;
        }
        $flow['steps'] = $steps;

        return [
            'flow' => $flow,
            'line' => 'Deleted the step “'.$gone['name'].'”',
            'id' => $id,
            'note' => $loose ? ' The time limit of these steps ran from it and now runs from the day each was added, so set their time limit again: '.implode('; ', $loose).'.' : '',
        ];
    }

    /**
     * Sets what the tool sent on a step, and says what was set.
     *
     * @param  array<string, mixed>  $step
     * @param  array<string, mixed>  $in
     * @param  list<array<string, mixed>>  $steps  The other steps, for a time limit that runs from one of them.
     * @param  list<string>  $files
     * @return list<string>
     */
    private static function fill(array &$step, array $in, array $steps, array $files, bool $new): array
    {
        $notes = [];

        $name = self::text($in, 'name', 200);
        if ($name === '') {
            throw new WorkflowRefused('A step needs a name.');
        }
        if ($name !== null && $name !== $step['name']) {
            $step['name'] = $name;
            if (! $new) {
                $notes[] = 'renamed to “'.$name.'”';
            }
        }

        $guide = self::text($in, 'guide', 1000);
        if ($guide !== null && $guide !== ($step['guide'] ?? '')) {
            $step['guide'] = $guide;
            if (! $new) {
                $notes[] = 'guidance rewritten';
            }
        }

        $optional = self::flag($in, 'optional');
        if ($optional !== null && $optional !== ! empty($step['optional'])) {
            $step['optional'] = $optional;
            $notes[] = $optional ? 'optional' : 'no longer optional';
        }

        $needed = self::text($in, 'document_needed', 300);
        if ($needed !== null && $needed !== ($step['attach'] ?? '')) {
            $step['attach'] = $needed;
            $step['needFile'] = $needed !== '';
            $notes[] = $needed === '' ? 'no document needed' : 'needs a document';
        }

        $type = self::text($in, 'document_type', 40);
        if ($type !== null) {
            if ($type !== '' && ! in_array($type, self::DOC_TYPES, true)) {
                throw new WorkflowRefused('document_type is one of: '.implode(', ', self::DOC_TYPES).'.');
            }
            $step['docType'] = $type;
        }

        $days = self::whole($in, 'deadline_days', 0, 3650);
        $months = self::whole($in, 'deadline_months', 0, 120);
        $working = self::flag($in, 'deadline_working_days');
        $fromStep = self::whole($in, 'deadline_from_step', 1, PHP_INT_MAX);
        $fromDate = self::day($in, 'deadline_from_date');

        if ($fromStep !== null && $fromDate !== null) {
            throw new WorkflowRefused('Give deadline_from_step or deadline_from_date, not both.');
        }
        if ($days !== null || $months !== null || $working !== null || $fromStep !== null || $fromDate !== null) {
            $before = self::allowed($step);
            $step['days'] = $days ?? ($step['days'] ?? 0);
            $step['months'] = $months ?? ($step['months'] ?? 0);
            $step['workdays'] = $working ?? ! empty($step['workdays']);

            if ($fromStep !== null) {
                if ($fromStep === (int) $step['id']) {
                    throw new WorkflowRefused('A step\'s time limit cannot run from the step itself.');
                }
                self::find($steps, $fromStep);
                $step['from'] = $fromStep;
            } elseif ($fromDate !== null) {
                $step['from'] = 'start';
                $step['t0'] = self::stamp($fromDate);
            }
            if (($fromStep !== null || $fromDate !== null) && ! $step['days'] && ! $step['months']) {
                throw new WorkflowRefused('Say how long the time limit is with deadline_days or deadline_months.');
            }
            if (self::allowed($step) !== $before) {
                $notes[] = 'time limit: '.lcfirst(self::allowed($step));
            }
        }

        if (array_key_exists('files', $in)) {
            if (! is_array($in['files']) || count($in['files']) > 10) {
                throw new WorkflowRefused('files is a list of up to 10 file names from the case folder.');
            }
            $names = [];
            foreach ($in['files'] as $wanted) {
                $names[] = self::fileNamed($wanted, $files);
            }
            $names = array_values(array_unique($names));
            $linked = implode(', ', $names);
            if ($linked !== ($step['file'] ?? '')) {
                $step['file'] = $linked;
                $notes[] = $names ? 'linked '.implode(', ', array_map(fn (string $n) => '“'.$n.'”', $names)) : 'file unlinked';
            }
        }

        return $notes;
    }

    /**
     * Marks a step done, open again or not needed, the way the Case screen does it.
     *
     * @param  array<string, mixed>  $flow
     * @param  array<string, mixed>  $in
     * @return list<string>
     */
    private static function state(array &$flow, int $id, array $in): array
    {
        $status = self::text($in, 'status', 20);
        $on = self::day($in, 'done_on');
        $outcome = self::text($in, 'outcome', 200);

        if ($status !== null && ! in_array($status, ['open', 'done', 'not_needed'], true)) {
            throw new WorkflowRefused('status is one of: open, done, not_needed.');
        }
        if (in_array($status, ['open', 'not_needed'], true) && ($on !== null || ($outcome ?? '') !== '')) {
            throw new WorkflowRefused('done_on and outcome go with the status "done" only.');
        }
        if ($status === null && ($on !== null || ($outcome ?? '') !== '')) {
            $status = 'done';
        }
        if ($status === null) {
            return [];
        }

        $i = self::find($flow['steps'], $id);
        $step = $flow['steps'][$i];
        $done = ! empty($step['done']);
        $skipped = ! empty($step['skipped']);

        if ($status === 'open') {
            if (! $done && ! $skipped) {
                return [];
            }
            self::reopen($flow, $i);

            return ['open again'];
        }

        if ($status === 'not_needed') {
            if ($skipped && ! $done) {
                return [];
            }
            if (empty($step['optional'])) {
                throw new WorkflowRefused('Only an optional step can be marked not needed. Make it optional as well, or delete it if it does not apply to this case.');
            }
            self::reopen($flow, $i);
            $flow['steps'][$i]['skipped'] = true;

            return ['marked not needed'];
        }

        if (! empty($step['judgment'])) {
            throw new WorkflowRefused('This step records the judgment and the court that gave it, so it is marked done on the Case screen. Tell the lawyer to mark it there.');
        }
        if (! empty($step['needFile']) && ($step['file'] ?? '') === '') {
            throw new WorkflowRefused('This step needs its document before it can be marked done ('.$step['attach'].'). Link a file from the case folder with "files" in the same call, or leave the step open.');
        }

        $choices = array_column($step['outcomes'] ?? [], 'name');
        $chosen = '';
        if ($choices) {
            $want = ($outcome ?? '') !== '' ? $outcome : ($step['outcome'] ?? '');
            foreach ($choices as $choice) {
                if (mb_strtolower($choice) === mb_strtolower((string) $want)) {
                    $chosen = $choice;
                }
            }
            if ($chosen === '') {
                throw new WorkflowRefused('This step ends in one of these outcomes, so give "outcome" as one of them: '.implode('; ', $choices).'. If the documents do not show which, leave the step open.');
            }
        } elseif (($outcome ?? '') !== '') {
            throw new WorkflowRefused('This step has no outcomes to choose from. Leave "outcome" out.');
        }

        $now = CarbonImmutable::now();
        if ($on !== null && $on->startOfDay()->greaterThan($now)) {
            throw new WorkflowRefused('done_on cannot be a day that has not come yet. Today is '.$now->timezone(Firm::timezone())->format('Y-m-d').'.');
        }
        $when = self::stamp($on === null || $on->greaterThan($now) ? $now : $on);

        if ($done && $step['done'] === $when && ($step['outcome'] ?? '') === $chosen) {
            return [];
        }

        self::reopen($flow, $i);
        if (self::waiting($flow['steps'], $flow['steps'][$i])) {
            throw new WorkflowRefused('This step opens only when an earlier step ends in a certain outcome, and that has not happened. Mark the earlier step done with its outcome first.');
        }

        $flow['steps'][$i]['done'] = $when;
        $flow['steps'][$i]['outcome'] = $chosen;

        // An outcome can make later steps unnecessary.
        foreach ($step['outcomes'] ?? [] as $o) {
            if ($o['name'] !== $chosen) {
                continue;
            }
            foreach ($flow['steps'] as $n => $other) {
                if (in_array($other['id'], $o['skips'] ?? []) && empty($other['done']) && empty($other['skipped'])) {
                    $flow['steps'][$n]['skipped'] = true;
                    $flow['steps'][$n]['skipBy'] = $id;
                }
            }
        }

        return ['marked done on '.self::show($when).($chosen !== '' ? ' with the outcome “'.$chosen.'”' : '')];
    }

    /**
     * Makes a step open again, undoing what marking it done had set in motion.
     *
     * @param  array<string, mixed>  $flow
     */
    private static function reopen(array &$flow, int $i): void
    {
        $id = (int) $flow['steps'][$i]['id'];

        if (! empty($flow['steps'][$i]['done'])) {
            foreach ($flow['steps'] as $n => $other) {
                if ((int) ($other['skipBy'] ?? 0) === $id) {
                    $flow['steps'][$n]['skipped'] = false;
                    $flow['steps'][$n]['skipBy'] = 0;
                }
            }
            if ((int) ($flow['judgment']['by'] ?? 0) === $id) {
                $flow['judgment'] = null;
            }
        }

        $flow['steps'][$i] = array_merge($flow['steps'][$i], ['done' => null, 'skipped' => false, 'skipBy' => 0, 'outcome' => '', 'level' => '']);
    }

    /**
     * A step that an outcome opens waits until that outcome is chosen.
     *
     * @param  list<array<string, mixed>>  $steps
     * @param  array<string, mixed>  $step
     */
    private static function waiting(array $steps, array $step): bool
    {
        if (! empty($step['done']) || ! empty($step['skipped'])) {
            return false;
        }

        $gates = 0;
        foreach ($steps as $other) {
            foreach ($other['outcomes'] ?? [] as $outcome) {
                if (in_array($step['id'], $outcome['opens'] ?? [])) {
                    $gates++;
                    if (! empty($other['done']) && ($other['outcome'] ?? '') === $outcome['name']) {
                        return false;
                    }
                }
            }
        }

        return $gates > 0;
    }

    /**
     * The time a step allows, in words.
     *
     * @param  array<string, mixed>  $step
     */
    private static function allowed(array $step): string
    {
        if (! empty($step['appeal'])) {
            return 'Appeal deadline, counted from the judgment';
        }

        $months = (int) ($step['months'] ?? 0);
        $days = (int) ($step['days'] ?? 0);
        if (! $months && ! $days) {
            return 'No time limit';
        }

        $length = implode(' and ', array_filter([
            $months ? $months.' '.($months === 1 ? 'month' : 'months') : '',
            $days ? $days.' '.(empty($step['workdays']) ? '' : 'working ').($days === 1 ? 'day' : 'days') : '',
        ]));

        return ($step['from'] ?? 'start') === 'start'
            ? $length.' from '.self::show($step['t0'] ?? null)
            : $length.' after step '.$step['from'].' is done';
    }

    /**
     * Where a step goes: the place in the list, and the step beside it.
     *
     * @param  list<array<string, mixed>>  $steps
     * @param  array<string, mixed>  $in
     * @return array{0: ?int, 1: ?array<string, mixed>}
     */
    private static function place(array $steps, array $in): array
    {
        $after = self::whole($in, 'after_step', 1, PHP_INT_MAX);
        $before = self::whole($in, 'before_step', 1, PHP_INT_MAX);

        if ($after !== null && $before !== null) {
            throw new WorkflowRefused('Give after_step or before_step, not both.');
        }
        if ($after !== null) {
            $i = self::find($steps, $after);

            return [$i + 1, $steps[$i]];
        }
        if ($before !== null) {
            $i = self::find($steps, $before);

            return [$i, $steps[$i]];
        }

        return [null, null];
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     */
    private static function find(array $steps, int $id): int
    {
        foreach ($steps as $i => $step) {
            if ((int) $step['id'] === $id) {
                return $i;
            }
        }

        throw new WorkflowRefused('This workflow has no step with the id '.$id.'. Use the step ids from the case details, or the id a tool gave back for a step you added.');
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     */
    private static function nextId(array $steps): int
    {
        return $steps ? max(array_map(fn ($step) => (int) $step['id'], $steps)) + 1 : 1;
    }

    /**
     * The file in the case folder that a name means. The name must match one, whatever its capitals.
     *
     * @param  list<string>  $files
     */
    private static function fileNamed(mixed $wanted, array $files): string
    {
        if (is_string($wanted)) {
            foreach ($files as $name) {
                if ($name === trim($wanted)) {
                    return $name;
                }
            }
            foreach ($files as $name) {
                if (mb_strtolower($name) === mb_strtolower(trim($wanted))) {
                    return $name;
                }
            }
        }

        throw new WorkflowRefused('The case folder has no file named "'.(is_string($wanted) ? $wanted : '?').'". '
            .($files ? 'Its files are: '.implode('; ', $files).'.' : 'The folder is empty.'));
    }

    /**
     * @param  array<string, mixed>  $in
     * @param  list<string>  $fields
     */
    private static function known(array $in, array $fields): void
    {
        $unknown = array_diff(array_keys($in), $fields);

        if ($unknown) {
            throw new WorkflowRefused('This tool does not take '.implode(', ', array_map(fn ($key) => '"'.$key.'"', $unknown)).'. Nothing was changed.');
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

    /**
     * A day given as 2026-12-31, as noon of that day where the firm is, so it stays that day on every screen.
     *
     * @param  array<string, mixed>  $in
     */
    private static function day(array $in, string $key): ?CarbonImmutable
    {
        if (! array_key_exists($key, $in) || $in[$key] === null || $in[$key] === '') {
            return null;
        }

        $value = $in[$key];
        $day = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
            ? CarbonImmutable::createFromFormat('!Y-m-d', $value, Firm::timezone())
            : null;

        if (! $day || $day->format('Y-m-d') !== $value || $day->year < 1990 || $day->year > 2100) {
            throw new WorkflowRefused($key.' must be a real date written as YYYY-MM-DD, for example 2026-12-31.');
        }

        return $day->setTime(12, 0);
    }

    /**
     * A moment as the Case screen stores it.
     */
    private static function stamp(CarbonInterface $at): string
    {
        return $at->copy()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }

    private static function show(?string $stamp): string
    {
        return $stamp ? CarbonImmutable::parse($stamp)->timezone(Firm::timezone())->format('j M Y') : 'an unknown day';
    }
}
