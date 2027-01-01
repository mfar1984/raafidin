<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Authority;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The firm's case bank: the court decisions it relies on. Everyone who signs in reads it, adds to it and
 * corrects it; a case counts as checked once someone confirms having read it in the law report.
 */
class AuthorityController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Authority::orderBy('issue')->orderBy('name')->get()->map->summary());
    }

    public function store(Request $request): JsonResponse
    {
        if (Authority::count() >= Authority::MAX) {
            throw ValidationException::withMessages(['name' => 'The case bank keeps up to '.number_format(Authority::MAX).' cases. Delete some first.']);
        }

        $data = $this->fields($request);
        $this->notTwice($data['mark']);

        $case = Authority::create($data + ['added_by' => $request->user()->name] + $this->checked($request, null));
        ActivityLog::record('Case law', 'Added a case to the case bank', $case->label(), $request->user());

        return response()->json($case->summary(), 201);
    }

    public function update(Request $request, Authority $authority): JsonResponse
    {
        $data = $this->fields($request);
        $this->notTwice($data['mark'], $authority->id);

        $authority->update($data + $this->checked($request, $authority));
        ActivityLog::record('Case law', 'Changed a case in the case bank', $authority->label().($authority->checked_by ? ' (checked)' : ' (not checked)'), $request->user());

        return response()->json($authority->summary());
    }

    /**
     * A case nobody has checked may be deleted by anyone. A checked one is the firm's record, and goes only by
     * the hand of someone who looks after the settings.
     */
    public function destroy(Request $request, Authority $authority): JsonResponse
    {
        if ($authority->checked_by && ! $request->user()->canManage()) {
            return response()->json(['message' => 'This case has been checked. Ask someone who looks after the settings to delete it.'], 403);
        }

        $label = $authority->label();
        $authority->delete();
        ActivityLog::record('Case law', 'Deleted a case from the case bank', $label, $request->user());

        return response()->json(['deleted' => true]);
    }

    /**
     * Who checked the case. Ticking the box puts the person's name on it; a case that stays ticked keeps the
     * name already there; unticking clears it.
     *
     * @return array{checked_by: ?string, checked_at: mixed}
     */
    private function checked(Request $request, ?Authority $now): array
    {
        if (! $request->boolean('checked')) {
            return ['checked_by' => null, 'checked_at' => null];
        }

        return $now?->checked_by
            ? ['checked_by' => $now->checked_by, 'checked_at' => $now->checked_at]
            : ['checked_by' => $request->user()->name, 'checked_at' => now()];
    }

    private function notTwice(string $mark, ?int $except = null): void
    {
        $twin = Authority::where('mark', $mark)->when($except, fn ($q) => $q->where('id', '!=', $except))->first();

        if ($twin) {
            throw ValidationException::withMessages(['name' => 'This case is already in the case bank: '.$twin->label().'.']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function fields(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:300'],
            'citation' => ['nullable', 'string', 'max:200'],
            'court' => ['nullable', 'string', 'max:120'],
            'year' => ['nullable', 'integer', 'min:1800', 'max:'.(now()->year + 1)],
            'issue' => ['required', 'string', 'max:200'],
            'holding' => ['required', 'string', 'max:'.Authority::TEXT_MAX],
            'passages' => ['nullable', 'string', 'max:'.Authority::TEXT_MAX],
            'notes' => ['nullable', 'string', 'max:'.Authority::TEXT_MAX],
            'side' => ['required', Rule::in(Authority::SIDES)],
            'checked' => ['sometimes', 'boolean'],
        ], [
            'name.required' => 'Give the name of the case, for example the parties.',
            'issue.required' => 'Say what point the case is used for.',
            'holding.required' => 'Say what the court decided.',
            'year.min' => 'Give the year the case was decided.',
            'year.max' => 'Give the year the case was decided.',
            'year.integer' => 'Give the year as a number, for example 2019.',
            'holding.max' => 'This takes up to '.number_format(Authority::TEXT_MAX).' characters. Shorten it.',
            'passages.max' => 'This takes up to '.number_format(Authority::TEXT_MAX).' characters. Shorten it.',
            'notes.max' => 'This takes up to '.number_format(Authority::TEXT_MAX).' characters. Shorten it.',
        ]);

        $name = trim($data['name']);
        $citation = trim((string) ($data['citation'] ?? ''));
        $year = isset($data['year']) ? (int) $data['year'] : null;

        return [
            'name' => $name, 'citation' => $citation, 'mark' => Authority::markOf($name, $citation, $year),
            'court' => trim((string) ($data['court'] ?? '')), 'year' => $year, 'issue' => trim($data['issue']),
            'holding' => trim($data['holding']), 'passages' => trim((string) ($data['passages'] ?? '')) ?: null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null, 'side' => $data['side'],
        ];
    }
}
