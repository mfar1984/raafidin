<?php

namespace App\Assistant;

use App\Models\ActivityLog;
use App\Models\Chat;
use App\Models\ChatFile;
use App\Models\ChatMessage;
use App\Models\LegalCase;
use App\Models\User;
use App\Support\Firm;
use App\Support\Templates;
use App\Support\Workflow;
use App\Support\WorkflowRefused;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Lets the assistant register a case in the firm's register: the client, the court, the workflow the case follows,
 * and the documents of the chat that belong in its folder. It can also put documents of the chat into the folder
 * of a case that is already in the register.
 *
 * The case is registered under the name of the person who asked, joins the cases of the chat at once, and is kept
 * in a list with the answer, so the person can see what was registered, or put in a folder, and undo it.
 */
class CaseTools implements Tools
{
    /** The most cases one answer may register. */
    public const MAX = 5;

    /** The most cases a listing shows. */
    private const LISTED = 150;

    /** @var array<int, array{name: string, lines: list<string>, files: list<int>}> The cases registered, by id. */
    private array $made = [];

    /** The most documents one call puts in a folder. */
    private const FILED = 30;

    /** @var array<int, array{name: string, lines: list<string>, files: list<int>, names: array<int, string>}> The documents put in the folders of cases that were already in the register, by case id. names: what each was called before. */
    private array $filed = [];

    /** @var array<int, true> The cases registered, or given documents, since the last call to settled(). */
    private array $fresh = [];

    /** @var (callable(array<string, mixed>): void)|null */
    private $listener = null;

    /** @var (callable(LegalCase): void)|null */
    private $registered = null;

    public function __construct(private User $user, private Chat $chat, private ChatMessage $question) {}

    /**
     * Hears of each registration as it is made (case, line), and of the new cases once they are complete (cases).
     *
     * @param  callable(array<string, mixed>): void  $listener
     */
    public function listen(callable $listener): void
    {
        $this->listener = $listener;
    }

    /**
     * Is told of each case as it is registered, so the other tools can work on it in the same answer.
     *
     * @param  callable(LegalCase): void  $then
     */
    public function onRegistered(callable $then): void
    {
        $this->registered = $then;
    }

    public function definitions(): array
    {
        return [
            [
                'name' => 'list_cases',
                'description' => 'Lists the cases in the firm\'s register that this person may open: each with its case id, name, client, court, case number and workflow. Call it before you register a case, to see whether the matter is already there. With search, only the cases whose name, client or case number holds those words.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'search' => ['type' => 'string', 'description' => 'A name or a case number to look for, for example the client\'s name.'],
                ]],
            ],
            [
                'name' => 'list_case_templates',
                'description' => 'Lists the firm\'s workflow templates that a new case can follow: each with its template id, the type of matter, the side it is for and its stages. Call it before you register a case, and choose the template by the type of matter and by the side the firm acts for. With template_id, shows every step of that one template.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'template_id' => ['type' => 'integer', 'description' => 'Show every step of this template.'],
                ]],
            ],
            [
                'name' => 'register_case',
                'description' => 'Registers a new case in the firm\'s register, starts its workflow from a template, and puts documents of this chat in its case folder. Use it only when the lawyer asks you to register or open a case. Call list_cases first, so that a matter is not registered twice, and list_case_templates to choose the template. Take the client and the side the firm acts for from what the lawyer says; a pleading names both parties and does not say which of them is the firm\'s client. Leave out what neither the lawyer nor a document states: a court or a case number can be added later. The result gives the case id and the steps of the workflow, and from then on the tools for the workflow, the bundles and the notes of that case can be used in this answer.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'name' => ['type' => 'string', 'description' => 'The name of the case as the firm would file it, for example the parties as the cause papers name them ("Syarikat Contoh Sdn Bhd v. Ali bin Abu"), or the client and the matter where there is no other party yet.'],
                    'client' => ['type' => 'string', 'description' => 'The client the firm acts for, in full, as the documents spell the name.'],
                    'court' => ['type' => 'string', 'description' => 'The court or authority, as the document names it, for example "Mahkamah Sesyen di Kuala Lumpur".'],
                    'case_number' => ['type' => 'string', 'description' => 'The case number exactly as it is written on the document.'],
                    'template_id' => ['type' => 'integer', 'description' => 'The workflow template the case follows, from list_case_templates. Without it the case is registered with no workflow, and one can be chosen on the Case screen.'],
                    'client_role' => ['type' => 'string', 'description' => 'The client\'s role where it is more exact than the template\'s, for example "Defendan Kedua". Without it the template\'s role is used.'],
                    'started_on' => ['type' => 'string', 'description' => 'The day the time limits of the workflow are counted from, written YYYY-MM-DD: for example the day the firm was instructed, or the day the cause papers were served on the client where the template counts from service. Without it, today.'],
                    'files' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The documents the lawyer attached in this chat that belong to this matter, by their exact file names. They are put in the case folder. Leave out a document that is about something else.'],
                ], 'required' => ['name']],
            ],
            [
                'name' => 'add_files_to_case',
                'description' => 'Puts documents the lawyer attached in this chat into the folder of a case that is already in the firm\'s register, so that they are kept with the case and can be linked to a workflow step or put in a bundle. Use it when the lawyer asks you to file, save or keep an attached document with a case, and when the lawyer asks you to link an attached document to a step of a case: it must be in the folder first. The case can be one of this chat or any case from list_cases. A document can be given a clearer name as it goes in. A document that is already in that folder, byte for byte, is refused. What you put in is listed under your answer, where the lawyer can take it out again.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'case_id' => ['type' => 'integer', 'description' => 'The case id, from the case details or from list_cases.'],
                    'files' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'name' => ['type' => 'string', 'description' => 'The exact file name of a document attached in this chat that is not in a case folder yet.'],
                        'save_as' => ['type' => 'string', 'description' => 'A new file name for it in the folder, where the present one says too little, in the way the folder already names its files. Keep the file extension. Leave out to keep the name.'],
                    ], 'required' => ['name']], 'description' => 'The documents to put in the folder.'],
                ], 'required' => ['case_id', 'files']],
            ],
        ];
    }

    public function run(string $name, mixed $input): array
    {
        try {
            if (! is_array($input)) {
                throw new WorkflowRefused('The tool was called without its fields.');
            }

            return ['text' => match ($name) {
                'list_cases' => $this->listing($input),
                'list_case_templates' => $this->templates($input),
                'register_case' => $this->register($input),
                'add_files_to_case' => $this->file($input),
                default => throw new WorkflowRefused('There is no tool named '.$name.'.'),
            }, 'error' => false];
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
     * The cases registered, as they are kept with the answer.
     *
     * @return list<array<string, mixed>>
     */
    public function changes(): array
    {
        $list = [];

        foreach ($this->made as $id => $made) {
            $list[] = ['case' => $id, 'kind' => 'case', 'name' => $made['name'], 'lines' => $made['lines'], 'before' => null, 'after' => '', 'files' => $made['files'], 'undone' => false];
        }
        foreach ($this->filed as $id => $filed) {
            $list[] = ['case' => $id, 'kind' => 'filed', 'name' => $filed['name'], 'lines' => $filed['lines'], 'before' => null, 'after' => '', 'files' => $filed['files'], 'names' => $filed['names'], 'undone' => false];
        }

        return $list;
    }

    /**
     * @param  array<string, mixed>  $in
     */
    private function listing(array $in): string
    {
        $this->known($in, ['search']);
        $words = $this->text($in, 'search', 200) ?? '';

        $cases = LegalCase::query()->openTo($this->user)->latest('updated_at')->get()
            ->filter(fn (LegalCase $c) => $words === '' || collect(preg_split('/\s+/u', mb_strtolower($words)))
                ->every(fn (string $w) => str_contains(mb_strtolower($c->name.' '.$c->client.' '.$c->number), $w)))
            ->values();

        if ($cases->isEmpty()) {
            return $words === '' ? 'The register holds no case that this person may open.' : 'No case in the register matches "'.$words.'". Names can be spelt differently: search again with one distinctive word before you register the matter as new.';
        }

        $lines = $cases->take(self::LISTED)->map(function (LegalCase $c) {
            $flow = $c->flow ?? [];

            return '[case '.$c->id.'] '.$c->name
                .($c->client !== '' ? '. Client: '.$c->client : '')
                .($c->authority !== '' ? '. Court: '.$c->authority : '')
                .($c->number !== '' ? '. Case number: '.$c->number : '')
                .'. '.(! empty($flow['tpl']) ? 'Workflow: '.$flow['tpl'].(($flow['role'] ?? '') !== '' ? ' ('.$flow['role'].')' : '') : 'No workflow yet').'.';
        })->all();

        return 'Cases in the register'.($words !== '' ? ' that match "'.$words.'"' : '').":\n".implode("\n", $lines)
            .($cases->count() > self::LISTED ? "\n".($cases->count() - self::LISTED).' more are not shown. Search by a name or a case number.' : '');
    }

    /**
     * @param  array<string, mixed>  $in
     */
    private function templates(array $in): string
    {
        $this->known($in, ['template_id']);
        $list = $this->active();

        if (! $list) {
            return 'No workflow template can be chosen yet. A case can still be registered without one, and the workflow chosen on the Case screen.';
        }

        return isset($in['template_id']) ? Templates::detail($list, $in) : Templates::listing($list);
    }

    /**
     * The templates a new case may follow.
     *
     * @return list<array<string, mixed>>
     */
    private function active(): array
    {
        return array_values(array_filter(Templates::all() ?? [], fn ($t) => ! empty($t['active'])));
    }

    /**
     * @param  array<string, mixed>  $in
     */
    private function register(array $in): string
    {
        $this->known($in, ['name', 'client', 'court', 'case_number', 'template_id', 'client_role', 'started_on', 'files']);

        if (count($this->made) >= self::MAX) {
            throw new WorkflowRefused('One answer registers up to '.self::MAX.' cases. Tell the lawyer which are registered, and carry on with the rest in the next question.');
        }

        $name = $this->text($in, 'name', 200) ?? '';
        if ($name === '') {
            throw new WorkflowRefused('Give the case a name.');
        }

        $same = LegalCase::query()->openTo($this->user)->get()->first(fn (LegalCase $c) => mb_strtolower(trim($c->name)) === mb_strtolower($name));
        if ($same) {
            throw new WorkflowRefused('A case named "'.$same->name.'" is already in the register, with the case id '.$same->id.'. Tell the lawyer, and register it again only under a name that tells the two apart.');
        }

        $client = $this->text($in, 'client', 200) ?? '';
        $court = $this->text($in, 'court', 200) ?? '';
        $number = $this->text($in, 'case_number', 100) ?? '';
        $role = $this->text($in, 'client_role', 80);

        // The day the workflow counts from: today, or a day the lawyer or a document gives.
        $at = CarbonImmutable::now();
        if (($in['started_on'] ?? '') !== '' && ($in['started_on'] ?? null) !== null) {
            $value = $in['started_on'];
            $day = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('!Y-m-d', $value, Firm::timezone()) : null;

            if (! $day || $day->format('Y-m-d') !== $value || $day->year < 1990) {
                throw new WorkflowRefused('started_on must be a real date written as YYYY-MM-DD, for example 2026-12-31.');
            }
            if ($day->isAfter(CarbonImmutable::now(Firm::timezone())->endOfDay())) {
                throw new WorkflowRefused('started_on cannot be a day that has not come yet.');
            }

            $at = $day->setTime(12, 0);
        }

        $flow = null;
        $template = null;
        if (isset($in['template_id'])) {
            $id = $in['template_id'];
            $id = is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : 0;
            $template = collect($this->active())->firstWhere('id', $id);

            if (! $template) {
                throw new WorkflowRefused('No template with that id can be chosen. Call list_case_templates for the templates and their ids.');
            }

            $flow = Workflow::start($template, $at, $role !== null && $role !== '' ? $role : null);
        } elseif ($role !== null && $role !== '') {
            throw new WorkflowRefused('client_role goes with a template. Choose a template_id, or leave client_role out.');
        }

        $files = $this->files($in['files'] ?? []);

        $case = LegalCase::create(['user_id' => $this->user->id, 'name' => $name, 'client' => $client, 'authority' => $court, 'number' => $number, 'flow' => $flow, 'bundles' => []]);
        foreach ($files as $file) {
            $file->update(['legal_case_id' => $case->id]);
        }

        // The chat is about this case from now on, as if its folder had been brought into it.
        $this->question->update(['case_ids' => array_values(array_unique(array_merge($this->question->case_ids ?? [], [$case->id])))]);

        $lines = ['Registered the case “'.$name.'”'.($client !== '' ? ' for '.$client : '')];
        if ($court !== '' || $number !== '') {
            $lines[] = implode(', ', array_filter([$court !== '' ? 'Court: '.$court : '', $number !== '' ? 'Case number: '.$number : '']));
        }
        $lines[] = $flow
            ? 'Workflow: '.$flow['tpl'].($flow['role'] !== '' ? ' ('.$flow['role'].')' : '').', '.count($flow['steps']).' '.(count($flow['steps']) === 1 ? 'step' : 'steps').', counted from '.$at->timezone(Firm::timezone())->format('j M Y')
            : 'No workflow yet';
        if ($files) {
            $lines[] = 'Put in the case folder: '.implode('; ', array_map(fn (ChatFile $f) => $f->name, $files));
        }

        $this->made[$case->id] = ['name' => $name, 'lines' => $lines, 'files' => array_map(fn (ChatFile $f) => $f->id, $files)];
        $this->fresh[$case->id] = true;

        ActivityLog::record('Case', 'The assistant registered a case', Str::limit($name.($flow ? ': '.$flow['tpl'] : ''), 250, '…'), $this->user);

        if ($this->registered) {
            ($this->registered)($case);
        }
        if ($this->listener) {
            foreach ($lines as $line) {
                ($this->listener)(['case' => $case->id, 'line' => $line]);
            }
        }

        return implode('. ', $lines).'. Its case id is '.$case->id.'.'
            .($flow ? '' : ' No workflow was started: '.($template === null && ! $this->active() ? 'no template can be chosen yet.' : 'no template_id was given.').' The lawyer can choose one on the Case screen.')
            ."\n\nFrom now on the tools for the workflow, the bundles and the notes of this case can be used, with this case id.\n\n".$case->fresh()->brief();
    }

    /**
     * Puts documents of the chat into the folder of a case that is already in the register.
     *
     * @param  array<string, mixed>  $in
     */
    private function file(array $in): string
    {
        $this->known($in, ['case_id', 'files']);

        $id = $in['case_id'] ?? null;
        $id = is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : 0;
        $case = $id ? LegalCase::find($id) : null;

        if (! $case || ! $case->openTo($this->user)) {
            throw new WorkflowRefused('No case with that id is in the register. Call list_cases for the cases and their ids.');
        }

        $wanted = $in['files'] ?? null;
        if (! is_array($wanted) || ! $wanted || count($wanted) > self::FILED) {
            throw new WorkflowRefused('files is a list of 1 to '.self::FILED.' documents, each as {name, save_as}.');
        }

        // Each document with the name it will carry in the folder.
        $going = [];
        foreach ($wanted as $entry) {
            if (! is_array($entry) || array_diff(array_keys($entry), ['name', 'save_as'])) {
                throw new WorkflowRefused('Each entry of files is {name, save_as}: the file name as it was attached, and optionally a new name.');
            }

            foreach ($this->files([$entry['name'] ?? null]) as $file) {
                $going[$file->id] = [$file, self::savedAs($file, $this->text($entry, 'save_as', 180))];
            }
        }

        $inFolder = $case->files()->reorder('id')->get();
        $disk = Storage::disk('local');
        $hash = fn (ChatFile $f): ?string => $disk->exists($f->path) ? hash('sha256', (string) $disk->get($f->path)) : null;
        $taken = $inFolder->pluck('name')->map(fn (string $n) => mb_strtolower($n))->all();

        foreach ($going as [$file, $name]) {
            // The same document twice in a folder helps nobody.
            $twin = $inFolder->first(fn (ChatFile $f) => $f->size === $file->size && $hash($f) !== null && $hash($f) === $hash($file));
            if ($twin) {
                throw new WorkflowRefused('“'.$file->name.'” is already in the folder of this case, byte for byte, as “'.$twin->name.'” (file '.$twin->id.'). Nothing was added. Leave it out, and use the copy that is in the folder.');
            }
            // A workflow step knows a document by its name, so two documents of one name cannot be told apart.
            if (in_array(mb_strtolower($name), $taken, true)) {
                throw new WorkflowRefused('The folder of this case already holds another document named “'.$name.'”, or two of these documents would carry that name. Nothing was added. Give this one a name of its own with save_as.');
            }
            $taken[] = mb_strtolower($name);
        }

        $known = $this->chat->caseIds();
        // A case registered in this answer keeps one list: its registration, with everything put in its folder.
        $list = isset($this->made[$case->id]) ? 'made' : 'filed';
        if ($list === 'filed') {
            $this->filed[$case->id] ??= ['name' => $case->name, 'lines' => [], 'files' => [], 'names' => []];
        }

        $lines = [];
        foreach ($going as [$file, $name]) {
            $line = 'Put “'.$name.'” in the case folder'.($name !== $file->name ? ', renamed from “'.$file->name.'”' : '');
            $lines[] = $line;
            $this->{$list}[$case->id]['lines'][] = $line;
            $this->{$list}[$case->id]['files'][] = $file->id;
            if ($list === 'filed') {
                $this->filed[$case->id]['names'][$file->id] = $file->name;
            }

            $file->update(['legal_case_id' => $case->id, 'name' => $name, 'removed_from' => null, 'removed_at' => null]);
            ActivityLog::record('Files', 'The assistant put a file in a case folder', Str::limit($case->name.': '.$name, 250, '…'), $this->user);

            if ($this->listener) {
                ($this->listener)(['case' => $case->id, 'line' => $line]);
            }
        }

        $case->touch();
        $this->fresh[$case->id] = true;

        // The chat is about this case from now on, as if its folder had been brought into it.
        $new = ! in_array($case->id, $known, true) && ! in_array($case->id, $this->question->case_ids ?? [], true);
        $this->question->update(['case_ids' => array_values(array_unique(array_merge($this->question->case_ids ?? [], [$case->id])))]);
        if ($this->registered) {
            ($this->registered)($case);
        }

        return implode('. ', $lines).'. The folder of “'.$case->name.'” now holds '.($inFolder->count() + count($going)).' '.($inFolder->count() + count($going) === 1 ? 'file' : 'files').'. '
            .'To link a document to a workflow step, give the step its file name as it now is in the folder.'
            .($new ? "

This chat is now about the case, and the tools for its workflow, bundles, notes and folder can be used with this case id. Its other documents are not open in this chat: compare_case_files lists them with their file ids, and open_case_file opens one.

".$case->fresh()->brief() : '');
    }

    /**
     * The name a document carries in the folder: its own, or the new one asked for, which keeps the kind of file.
     */
    private static function savedAs(ChatFile $file, ?string $asked): string
    {
        if ($asked === null || $asked === '') {
            return $file->name;
        }

        $name = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/', ' ', $asked));
        $ext = strtolower(pathinfo($file->name, PATHINFO_EXTENSION));
        $given = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if ($ext !== '' && $given !== $ext) {
            // "Grounds of judgment" becomes "Grounds of judgment.pdf"; "Grounds.docx" for a PDF is refused.
            if ($given !== '' && in_array($given, config('assistant.files.types'), true)) {
                throw new WorkflowRefused('save_as for “'.$file->name.'” must keep the file extension .'.$ext.': the file itself does not change.');
            }
            $name .= '.'.$ext;
        }
        if (trim(pathinfo($name, PATHINFO_FILENAME)) === '' || mb_strlen($name) > 180) {
            throw new WorkflowRefused('save_as must be a file name of up to 180 characters.');
        }

        return $name;
    }

    /**
     * The person's own documents in this chat that are not in a case folder yet, found by the names given.
     *
     * @return list<ChatFile>
     */
    private function files(mixed $wanted): array
    {
        if ($wanted === null || $wanted === []) {
            return [];
        }
        if (! is_array($wanted)) {
            throw new WorkflowRefused('files must be a list of file names.');
        }

        $own = $this->chat->partFiles()->filter(fn (ChatFile $f) => $f->user_id === $this->user->id && $f->legal_case_id === null)->unique('id')->values();
        $found = [];

        foreach ($wanted as $name) {
            if (! is_string($name) || trim($name) === '') {
                throw new WorkflowRefused('Each entry of files must be a file name.');
            }

            $name = trim($name);
            $match = $own->filter(fn (ChatFile $f) => $f->name === $name);
            if ($match->isEmpty()) {
                $match = $own->filter(fn (ChatFile $f) => mb_strtolower($f->name) === mb_strtolower($name));
            }

            if ($match->isEmpty()) {
                throw new WorkflowRefused('No document named "'.$name.'" was attached in this chat, or it is already in a case folder. '
                    .($own->isNotEmpty() ? 'The documents that can be put in the folder: '.$own->pluck('name')->implode('; ').'.' : 'This chat holds no attached document that can be put in a case folder.'));
            }

            foreach ($match as $file) {
                $found[$file->id] = $file;
            }
        }

        return array_values($found);
    }

    /**
     * @param  array<string, mixed>  $in
     * @param  list<string>  $fields
     */
    private function known(array $in, array $fields): void
    {
        if ($unknown = array_diff(array_keys($in), $fields)) {
            throw new WorkflowRefused('Unknown field: '.implode(', ', $unknown).'. The fields are: '.implode(', ', $fields).'.');
        }
    }

    /**
     * @param  array<string, mixed>  $in
     */
    private function text(array $in, string $key, int $max): ?string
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
}
