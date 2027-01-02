<?php

namespace App\Assistant;

use App\Models\ActivityLog;
use App\Models\LegalCase;
use App\Models\User;
use App\Support\Bundles;
use App\Support\WorkflowRefused;
use Illuminate\Support\Str;

/**
 * Lets the assistant build the bundles of documents of the cases in a chat: add a bundle, change its cover
 * details and the documents in it, delete one.
 *
 * A bundle here is the cover and index over files of the case folder. The assistant never ticks a row as
 * checked and never marks a bundle as final: a lawyer does. Each change is saved at once, written to the log
 * under the name of the person who asked, and kept with the bundles as they were before, so it can be undone.
 */
class BundleTools implements Tools
{
    /** The most the bundles of one case may weigh as JSON, as on the Case screen. */
    private const JSON_LIMIT = 1024 * 1024;

    /** @var array<int, array{name: string, lines: list<string>, before: array<mixed>, after: string}> */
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
        $kinds = implode(', ', array_map(fn ($key, $name) => $key.' = '.$name, array_keys(Bundles::KINDS), Bundles::KINDS));

        return [
            [
                'name' => 'read_case_bundles',
                'description' => 'Reads the bundles of documents of a case in this chat: each with its bundle id, cover details, and its documents in order with their pages. Call it before you add or change a bundle.',
                'inputSchema' => ['type' => 'object', 'properties' => ['case_id' => $case], 'required' => ['case_id']],
            ],
            [
                'name' => 'save_case_bundle',
                'description' => 'Adds a bundle of documents to a case in this chat, or with bundle_id changes one. Use it when the lawyer asks you to prepare a bundle or to put one in order. A bundle is a cover and an index over files of the case folder: you choose the files, their order, and what the index says of each. Without bundle_id a new bundle is added. With bundle_id only what you send changes; when you send documents, they replace all the documents of the bundle, so send the complete list in order. The pages of the index are counted for you from the pages of each document. The change is saved at once, and the lawyer sees it listed under your answer and can undo it there. A lawyer then checks each row and marks the bundle as final; you cannot do that.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'case_id' => $case,
                    'bundle_id' => ['type' => 'integer', 'description' => 'The id of the bundle to change, from read_case_bundles. Leave it out to add a new bundle.'],
                    'kind' => ['type' => 'string', 'enum' => array_keys(Bundles::KINDS), 'description' => 'The kind of bundle: '.$kinds.'. A new bundle is idb unless you say otherwise.'],
                    'volume' => ['type' => 'string', 'description' => 'The volume, for example "Jilid 1". A case cannot have two bundles of the same kind and volume.'],
                    'court' => ['type' => 'string', 'description' => 'The court as it appears on the cover, for example "DALAM MAHKAMAH SESYEN DI KUALA LUMPUR". A new bundle starts with the court from the register.'],
                    'case_number' => ['type' => 'string', 'description' => 'The case number as it appears on the cover.'],
                    'first_party' => ['type' => 'string', 'description' => 'The first party on the cover (plaintiff, petitioner), as named in the cause papers.'],
                    'second_party' => ['type' => 'string', 'description' => 'The second party on the cover (defendant, respondent), as named in the cause papers.'],
                    'first_page' => ['type' => 'integer', 'description' => 'The page number the bundle starts at. 1 unless this volume continues the numbering of an earlier one.'],
                    'documents' => ['type' => 'array', 'description' => 'The documents of the bundle, in the order they stand in it.', 'items' => ['type' => 'object', 'properties' => [
                        'file' => ['type' => 'string', 'description' => 'The file in the case folder, by its exact file name. A file goes into a bundle once.'],
                        'description' => ['type' => 'string', 'description' => 'What the index says of the document, in the language of the court papers, for example "Surat Plaintif kepada Defendan bertarikh 3.1.2026". Without it, a document new to the bundle is described by its file name.'],
                        'date' => ['type' => 'string', 'description' => 'The date of the document itself, written YYYY-MM-DD, read from the document. An empty string when the document shows no date. Without it, a document new to the bundle gets the day it was uploaded, which is rarely right.'],
                        'part' => ['type' => 'string', 'enum' => ['', 'A', 'B', 'C'], 'description' => 'For the common bundle (idb) only: the part the document stands in. An empty string means not set.'],
                        'pages' => ['type' => 'integer', 'description' => 'How many pages the document has. Leave it out to use the page count of the file; send it only for a file whose pages the folder could not count, such as a picture or a Word file.'],
                    ], 'required' => ['file']]],
                ], 'required' => ['case_id']],
            ],
            [
                'name' => 'delete_case_bundle',
                'description' => 'Deletes one bundle of a case in this chat. The documents stay in the case folder; only the bundle and its order are removed. Use it only when the lawyer asks for that bundle to be deleted.',
                'inputSchema' => ['type' => 'object', 'properties' => ['case_id' => $case, 'bundle_id' => ['type' => 'integer', 'description' => 'The id of the bundle to delete, from read_case_bundles.']], 'required' => ['case_id', 'bundle_id']],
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
     * @return list<array<string, mixed>>
     */
    public function changes(): array
    {
        $list = [];

        foreach ($this->changed as $id => $change) {
            $list[] = ['case' => $id, 'kind' => 'bundles'] + $change + ['undone' => false];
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

        if ($name === 'read_case_bundles') {
            return Bundles::listing($case->bundles);
        }

        $result = match ($name) {
            'save_case_bundle' => Bundles::save($case->bundles, $input, $case->files()->reorder('id')->get(), $case),
            'delete_case_bundle' => Bundles::remove($case->bundles, $input),
            default => throw new WorkflowRefused('There is no tool named '.$name.'.'),
        };

        if (strlen((string) json_encode($result['bundles'])) > self::JSON_LIMIT) {
            throw new WorkflowRefused('The bundles of this case would become too large to save.');
        }

        $this->changed[$id] ??= ['name' => $case->name, 'lines' => [], 'before' => $case->bundles ?? [], 'after' => ''];

        $case->bundles = $result['bundles'];
        $case->updated_at = now();
        $case->save();

        $this->changed[$id]['lines'][] = $result['line'];
        $this->changed[$id]['after'] = Bundles::mark($case->bundles);
        $this->fresh[$id] = true;

        ActivityLog::record('Case', 'The assistant changed a bundle', Str::limit($case->name.': '.$result['line'], 250, '…'), $this->user);

        if ($this->listener) {
            ($this->listener)(['case' => $id, 'line' => $result['line']]);
        }

        return $result['line'].'.'
            .($name === 'save_case_bundle' ? ' Its bundle id is '.$result['id'].'. No row is marked as checked: a lawyer checks each row, then marks the bundle as final.' : '');
    }
}
