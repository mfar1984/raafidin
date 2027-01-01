<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Guide;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The firm's drafting guides: how this firm writes each kind of document. The assistant reads them before it drafts.
 */
class GuideController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Guide::orderBy('id')->get()->map->summary());
    }

    public function store(Request $request): JsonResponse
    {
        if (Guide::count() >= Guide::MAX) {
            throw ValidationException::withMessages(['title' => 'The firm keeps up to '.Guide::MAX.' drafting guides. Delete one first.']);
        }

        $data = $this->fields($request);
        $key = Str::limit(Str::slug($data['title']), 70, '') ?: 'guide';
        for ($n = 2; Guide::where('key', $key)->exists(); $n++) {
            $key = Str::limit(Str::slug($data['title']), 70, '').'-'.$n;
        }

        $guide = Guide::create($data + ['key' => $key, 'checked_by' => $request->user()->name, 'checked_at' => now()]);
        ActivityLog::record('Settings', 'Added a drafting guide', $guide->title, $request->user());

        return response()->json($guide->summary(), 201);
    }

    /**
     * Saves a guide. Saving it is also what marks it as checked by the firm, under the name of the person who saved it.
     */
    public function update(Request $request, Guide $guide): JsonResponse
    {
        $guide->update($this->fields($request) + ['checked_by' => $request->user()->name, 'checked_at' => now()]);
        ActivityLog::record('Settings', 'Changed a drafting guide', $guide->title, $request->user());

        return response()->json($guide->summary());
    }

    public function destroy(Request $request, Guide $guide): JsonResponse
    {
        $title = $guide->title;
        $guide->delete();
        ActivityLog::record('Settings', 'Deleted a drafting guide', $title, $request->user());

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array{title: string, use_when: string, body: string}
     */
    private function fields(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'when' => ['nullable', 'string', 'max:400'],
            'body' => ['required', 'string', 'max:'.Guide::BODY_MAX],
        ], [
            'title.required' => 'Give the guide a title.',
            'body.required' => 'Write the guide first.',
            'body.max' => 'A guide takes up to '.number_format(Guide::BODY_MAX).' characters. Shorten it, or split it into two guides.',
        ]);

        return ['title' => trim($data['title']), 'use_when' => trim((string) ($data['when'] ?? '')), 'body' => trim($data['body'])];
    }
}
