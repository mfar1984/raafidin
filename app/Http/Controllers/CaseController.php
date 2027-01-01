<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ChatFile;
use App\Models\FirmSetting;
use App\Models\LegalCase;
use App\Support\CaseNoteRefused;
use App\Support\CaseNotes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The firm's cases: the register, each case's workflow and bundles, and its folder of documents.
 * Everyone who can sign in sees every case, unless the firm limits case folders to the people on each case.
 */
class CaseController extends Controller
{
    /** The most a workflow or a set of bundles may weigh as JSON. Far above what a real case needs. */
    private const JSON_LIMIT = 1024 * 1024;

    /**
     * Every case, the one changed last first, with the firm's saved settings.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'cases' => LegalCase::with('files', 'people')->openTo(request()->user())->latest('updated_at')->latest('id')->get()->map->summary(),
            'settings' => (object) FirmSetting::everything(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $case = LegalCase::create($this->fields($request, true) + ['user_id' => $request->user()->id]);
        ActivityLog::record('Case', 'Registered a case', $case->name, $request->user());

        return response()->json($case->load('files', 'people')->summary(), 201);
    }

    /**
     * Saves what changed: the details, the workflow, the bundles. Only the fields that are sent are touched.
     */
    public function update(Request $request, LegalCase $case): JsonResponse
    {
        $case->fill($this->fields($request, false));
        $case->updated_at = now();
        $case->save();

        return response()->json(['id' => $case->id, 'updated' => $case->updated_at->toIso8601String()]);
    }

    public function destroy(Request $request, LegalCase $case): JsonResponse
    {
        $name = $case->name;
        $case->deleteWithFolder();
        ActivityLog::record('Case', 'Deleted a case', $name, $request->user());

        return response()->json(['deleted' => true]);
    }

    /**
     * Sets who is on the case. Only they, the admins and the partners open it while the firm limits case folders.
     */
    public function people(Request $request, LegalCase $case): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->role === 'partner' || $case->user_id === $user->id, 403, 'Only an admin, a partner or the person who registered the case can change who is on it.');

        $data = $request->validate(['user_ids' => ['present', 'array', 'max:500'], 'user_ids.*' => ['integer', 'distinct', 'exists:users,id']]);
        $case->people()->sync($data['user_ids']);
        ActivityLog::record('Case', 'Changed who is on a case', $case->name.': '.count($data['user_ids']).' '.(count($data['user_ids']) === 1 ? 'person' : 'people'), $user);

        return response()->json(['people' => $case->people()->pluck('users.id')->all()]);
    }

    /**
     * Adds one file to the case folder.
     */
    public function storeFile(Request $request, LegalCase $case): JsonResponse
    {
        $file = ChatFileController::keep($request, $case);
        $case->touch();
        ActivityLog::record('Files', 'Added a file to a case folder', $case->name.': '.$file->name, $request->user());

        return response()->json($file->summary(), 201);
    }

    /**
     * Takes a file out of the case folder. A chat that used it keeps its copy.
     */
    public function destroyFile(Request $request, LegalCase $case, ChatFile $file): JsonResponse
    {
        abort_unless($file->legal_case_id === $case->id, 404);

        $name = $file->name;
        $file->leaveCase();
        $case->touch();
        ActivityLog::record('Files', 'Deleted a file from a case folder', $case->name.': '.$name, $request->user());

        return response()->json(['deleted' => true]);
    }

    /**
     * Adds a note to the case, or with a note in the address changes that note.
     * The notes are saved apart from the rest of the case, so that the screen and the assistant do not overwrite each other.
     */
    public function saveNote(Request $request, LegalCase $case, ?int $note = null): JsonResponse
    {
        $data = $request->validate([
            'topic' => [$note === null ? 'required' : 'sometimes', 'string', 'max:40'],
            'text' => [$note === null ? 'required' : 'sometimes', 'string', 'max:'.(CaseNotes::TEXT_MAX * 2)],
        ], ['text.required' => 'Write the note first.']);

        try {
            $result = CaseNotes::put($case->notes, $note, $data['topic'] ?? null, $data['text'] ?? null, 'person', $request->user()->name);
        } catch (CaseNoteRefused $e) {
            throw ValidationException::withMessages(['text' => $e->getMessage()]);
        }

        return $this->notesSaved($request, $case, $result, $note === null ? 'Added a case note' : 'Changed a case note');
    }

    public function destroyNote(Request $request, LegalCase $case, int $note): JsonResponse
    {
        try {
            $result = CaseNotes::drop($case->notes, $note);
        } catch (CaseNoteRefused $e) {
            throw ValidationException::withMessages(['text' => $e->getMessage()]);
        }

        return $this->notesSaved($request, $case, $result, 'Deleted a case note');
    }

    /**
     * @param  array{notes: list<array<string, mixed>>, line: string}  $result
     */
    private function notesSaved(Request $request, LegalCase $case, array $result, string $action): JsonResponse
    {
        $case->notes = $result['notes'];
        $case->updated_at = now();
        $case->save();
        ActivityLog::record('Case', $action, \Illuminate\Support\Str::limit($case->name.': '.$result['line'], 250, '…'), $request->user());

        return response()->json(['notes' => $result['notes'], 'updated' => $case->updated_at->toIso8601String()]);
    }

    /**
     * Saves one of the firm's settings: the workflow templates or the working days.
     */
    public function saveSetting(Request $request, string $key): JsonResponse
    {
        abort_unless(in_array($key, FirmSetting::KEYS, true), 404);

        $value = $this->json($request->validate(['value' => ['required', 'string']])['value'], 'value') ?? [];

        FirmSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        // Each change to a template is written to the log by the screen, with the name of the step or template.
        if ($key !== 'templates') {
            ActivityLog::record('Settings', 'Changed the working days', '', $request->user());
        }

        return response()->json(['saved' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fields(Request $request, bool $new): array
    {
        $data = $request->validate([
            'name' => [$new ? 'required' : 'sometimes', 'string', 'max:200'],
            'client' => ['sometimes', 'nullable', 'string', 'max:200'],
            'authority' => ['sometimes', 'nullable', 'string', 'max:200'],
            'number' => ['sometimes', 'nullable', 'string', 'max:100'],
            // Sent as JSON text, so that empty values inside them arrive as they were written.
            'flow' => ['sometimes', 'nullable', 'string'],
            'bundles' => ['sometimes', 'nullable', 'string'],
        ], [
            'name.required' => 'Give the case a name.',
        ]);

        foreach (['client', 'authority', 'number'] as $text) {
            if (array_key_exists($text, $data)) {
                $data[$text] = trim((string) $data[$text]);
            }
        }

        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        foreach (['flow', 'bundles'] as $json) {
            if (array_key_exists($json, $data)) {
                $data[$json] = $this->json($data[$json], $json);
            }
        }

        return $data;
    }

    /**
     * Reads JSON text sent by the screen. Nothing, or the word null, means there is none.
     *
     * @return array<mixed>|null
     */
    private function json(?string $text, string $field): ?array
    {
        if ($text === null || $text === '' || $text === 'null') {
            return null;
        }

        if (strlen($text) > self::JSON_LIMIT) {
            throw ValidationException::withMessages([$field => 'This is too large to save.']);
        }

        $value = json_decode($text, true);

        if (! is_array($value)) {
            throw ValidationException::withMessages([$field => 'This could not be read, so it was not saved.']);
        }

        return $value;
    }
}
