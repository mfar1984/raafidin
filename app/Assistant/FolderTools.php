<?php

namespace App\Assistant;

use App\Models\ActivityLog;
use App\Models\ChatFile;
use App\Models\LegalCase;
use App\Models\User;
use App\Support\Firm;
use App\Support\WorkflowRefused;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Lets the assistant tidy the folder of a case in a chat: see which files are the same document twice,
 * and take the extra copies out.
 *
 * A file it takes out is not deleted at once. It is kept for a while, and listed with the answer,
 * so the person can see what was removed and put it back.
 */
class FolderTools implements Tools
{
    /** The most files one call takes out. */
    private const MAX = 50;

    /** @var array<int, array{name: string, lines: list<string>, files: list<int>}> What was taken out, case by case. */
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
     * Hears of each file as it is taken out (case, line), and of the changed cases once a set of changes is complete (cases).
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

        return [
            [
                'name' => 'compare_case_files',
                'description' => 'Lists every file in the folder of a case in this chat with its file id, size, pages and the day it was added, and says which files are identical in content, byte for byte. Call it before you say that two files are the same, and before you remove a file: a file is named for removal by its file id, because two files in a folder can carry the same name. Files that are not identical byte for byte may still be the same document, for example a Word file and its PDF, a scan and a sealed copy, or two drafts; for those you only have the names, the sizes, the pages and what you have read of them.',
                'inputSchema' => ['type' => 'object', 'properties' => ['case_id' => $case], 'required' => ['case_id']],
            ],
            [
                'name' => 'remove_case_files',
                'description' => 'Takes files out of the folder of a case in this chat. Use it when the lawyer asks you to remove duplicates or to remove a file. A file that has a byte-for-byte identical copy staying in the folder can be removed on that request alone. Any other file, such as a Word version, an earlier draft or a look-alike, is removed only with lawyer_named_these true, which you set only when the lawyer has named those files, or agreed to your list of them, in their own words in this chat. Of identical copies keep the one with the clearer name, or the one a workflow step or a bundle uses. A removed file is kept for '.ChatFile::KEEP_DAYS.' days, during which the lawyer can put it back with Undo under your answer; a chat that already used the file keeps its copy.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'case_id' => $case,
                    'file_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'The file ids to remove, from compare_case_files.'],
                    'lawyer_named_these' => ['type' => 'boolean', 'description' => 'True only when the lawyer has named these very files for removal, or agreed to your list of them, in this chat. Needed for a file that has no identical copy staying in the folder.'],
                ], 'required' => ['case_id', 'file_ids']],
            ],
        ];
    }

    public function run(string $name, mixed $input): array
    {
        try {
            if (! is_array($input)) {
                throw new WorkflowRefused('The tool was called without its fields.');
            }

            $id = $input['case_id'] ?? null;
            $id = is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : 0;
            // Read again each time, so a change made on the Case screen a moment ago is not lost.
            $case = isset($this->cases[$id]) ? LegalCase::find($id) : null;

            if (! $case || ! $case->openTo($this->user)) {
                throw new WorkflowRefused('No case with that id is in this chat. '.($this->cases ? 'The case ids in this chat: '.implode(', ', array_keys($this->cases)).'.' : ''));
            }

            return ['text' => match ($name) {
                'compare_case_files' => $this->compare($case),
                'remove_case_files' => $this->remove($case, $input),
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
     * What was taken out, case by case, as it is kept with the answer.
     *
     * @return list<array<string, mixed>>
     */
    public function changes(): array
    {
        $list = [];

        foreach ($this->changed as $id => $change) {
            $list[] = ['case' => $id, 'kind' => 'files', 'name' => $change['name'], 'lines' => $change['lines'], 'before' => null, 'after' => '', 'files' => $change['files'], 'undone' => false];
        }

        return $list;
    }

    private function compare(LegalCase $case): string
    {
        $files = $case->files()->reorder('id')->get();

        if ($files->isEmpty()) {
            return 'The folder of this case holds no files.';
        }

        $lines = $files->map(fn (ChatFile $f) => '[file '.$f->id.'] '.$f->name.'. '.self::size($f->size).($f->pages ? ', '.$f->pages.' '.($f->pages === 1 ? 'page' : 'pages') : '')
            .'. Added '.$f->created_at->timezone(Firm::timezone())->format('j M Y, H:i').'.')->all();

        $same = [];
        foreach ($this->twins($files) as $group) {
            $same[] = '- '.implode(' = ', array_map(fn (ChatFile $f) => '[file '.$f->id.'] '.$f->name, $group));
        }

        return 'Files in the folder of "'.$case->name."\":\n".implode("\n", $lines)."\n\n"
            .($same
                ? "Identical in content, byte for byte. Of each line one file is enough:\n".implode("\n", $same)
                : 'No two files are identical byte for byte.')
            ."\n\nFiles not listed as identical differ in their bytes. Two of them can still be the same document in another form; that is for you to judge from what you have read, and for the lawyer to confirm.";
    }

    /**
     * @param  array<string, mixed>  $in
     */
    private function remove(LegalCase $case, array $in): string
    {
        if ($unknown = array_diff(array_keys($in), ['case_id', 'file_ids', 'lawyer_named_these'])) {
            throw new WorkflowRefused('Unknown field: '.implode(', ', $unknown).'. The fields are: case_id, file_ids, lawyer_named_these.');
        }

        $ids = $in['file_ids'] ?? null;
        if (! is_array($ids) || ! $ids || count($ids) > self::MAX || array_filter($ids, fn ($i) => ! is_int($i) && ! (is_string($i) && ctype_digit($i)))) {
            throw new WorkflowRefused('file_ids is a list of 1 to '.self::MAX.' file ids, from compare_case_files.');
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $named = ($in['lawyer_named_these'] ?? false) === true;

        $files = $case->files()->reorder('id')->get();
        $going = [];
        foreach ($ids as $id) {
            $going[] = $files->firstWhere('id', $id)
                ?? throw new WorkflowRefused('No file with the id '.$id.' is in the folder of this case. Call compare_case_files for the files and their ids.');
        }

        // Each file is judged against what stays in the folder once all of them are gone.
        $staying = $files->reject(fn (ChatFile $f) => in_array($f->id, $ids, true))->values();
        $twin = [];
        foreach ($this->twins($files) as $group) {
            $kept = collect($group)->first(fn (ChatFile $f) => $staying->contains('id', $f->id));
            foreach ($group as $file) {
                $twin[$file->id] = $kept;
            }
        }

        foreach ($going as $file) {
            if (empty($twin[$file->id]) && ! $named) {
                throw new WorkflowRefused('“'.$file->name.'” (file '.$file->id.') has no identical copy that stays in the folder, so removing it would remove the document. Nothing was removed. '
                    .'Leave one file of each identical set in place; remove a file that is not byte-for-byte identical only when the lawyer has named it or agreed to your list, then send lawyer_named_these true.');
            }

            // A bundle row points at the file itself.
            foreach ($case->bundles ?? [] as $bundle) {
                if (in_array($file->id, array_column($bundle['rows'] ?? [], 'fileId'), true)) {
                    throw new WorkflowRefused('“'.$file->name.'” (file '.$file->id.') is a document of a bundle of this case. Nothing was removed. Remove the other copy instead, or change the bundle first.');
                }
            }

            // A workflow step points at a file by its name: another file of that name must stay.
            if (! $staying->contains('name', $file->name)) {
                foreach (($case->flow['steps'] ?? []) as $step) {
                    if (in_array($file->name, array_map('trim', explode(', ', (string) ($step['file'] ?? ''))), true)) {
                        throw new WorkflowRefused('“'.$file->name.'” (file '.$file->id.') is linked to the workflow step “'.$step['name'].'”. Nothing was removed. Remove the other copy instead, or link the copy that stays to that step first.');
                    }
                }
            }
        }

        $this->changed[$case->id] ??= ['name' => $case->name, 'lines' => [], 'files' => []];
        $lines = [];

        foreach ($going as $file) {
            $file->update(['legal_case_id' => null, 'removed_from' => $case->id, 'removed_at' => now()]);
            $line = 'Removed “'.$file->name.'” ('.self::size($file->size).')'.(! empty($twin[$file->id]) ? ', identical to “'.$twin[$file->id]->name.'”, which stays' : ', at the lawyer’s request');
            $lines[] = $line;
            $this->changed[$case->id]['lines'][] = $line;
            $this->changed[$case->id]['files'][] = $file->id;

            ActivityLog::record('Files', 'The assistant removed a file from a case folder', Str::limit($case->name.': '.$file->name, 250, '…'), $this->user);

            if ($this->listener) {
                ($this->listener)(['case' => $case->id, 'line' => $line]);
            }
        }

        $case->touch();
        $this->fresh[$case->id] = true;

        return implode('. ', $lines).'. The folder now holds '.$staying->count().' '.($staying->count() === 1 ? 'file' : 'files').'. '
            .'What was removed is kept for '.ChatFile::KEEP_DAYS.' days, and the lawyer can put it back with Undo under your answer.';
    }

    /**
     * The sets of files whose bytes are the same, each in the order the files were added.
     *
     * @param  \Illuminate\Support\Collection<int, ChatFile>  $files
     * @return list<list<ChatFile>>
     */
    private function twins($files): array
    {
        $disk = Storage::disk('local');
        $sets = [];

        // Only files of the same size can be the same, so only those are read.
        foreach ($files->groupBy('size') as $sameSize) {
            if ($sameSize->count() < 2) {
                continue;
            }

            foreach ($sameSize as $file) {
                $bytes = $disk->exists($file->path) ? $disk->readStream($file->path) : null;
                if (! $bytes) {
                    continue;
                }

                $hash = hash_init('sha256');
                hash_update_stream($hash, $bytes);
                fclose($bytes);
                $sets[hash_final($hash)][] = $file;
            }
        }

        return array_values(array_filter($sets, fn (array $set) => count($set) > 1));
    }

    private static function size(int $bytes): string
    {
        return $bytes < 1048576 ? max($bytes ? 1 : 0, (int) round($bytes / 1024)).' KB' : number_format($bytes / 1048576, 1).' MB';
    }
}
