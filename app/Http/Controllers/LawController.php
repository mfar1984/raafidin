<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Law;
use App\Models\LawSection;
use App\Support\LawCheck;
use App\Support\LawLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The firm's law library, for the people to look through: the same texts the assistant reads.
 */
class LawController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'laws' => Law::orderBy('title')->orderBy('id')->get()->map->summary(),
            // How many law files came with the application, to show when some are not in the library yet.
            'files' => count(glob(LawLibrary::dir().'/*.json.gz') ?: []),
        ]);
    }

    /**
     * Searches the text of the library. With ?law= only that law, with ?place= only the laws of that place.
     */
    public function search(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:200'], 'law' => ['nullable', 'string', 'max:190'], 'place' => ['nullable', 'in:'.implode(',', LawLibrary::PLACES)]]);
        $law = empty($data['law']) ? null : Law::where('slug', $data['law'])->first();

        return response()->json(array_map(fn (array $hit) => $hit['section']->summary($hit['law']) + ['snippet' => $hit['snippet']],
            LawLibrary::search($data['q'], $law, 30, $data['place'] ?? null)));
    }

    /**
     * One law with the list of its provisions, without their text.
     */
    public function show(Law $law): JsonResponse
    {
        return response()->json($law->summary() + [
            'label' => $law->label(),
            'provisions' => $law->sections()->get(['number', 'heading', 'part'])->map(fn (LawSection $s) => ['number' => $s->number, 'cite' => $s->cite($law), 'heading' => $s->heading, 'part' => $s->part]),
        ]);
    }

    /**
     * The text of one provision, by ?n= its number, with the numbers before and after it.
     */
    public function provision(Request $request, Law $law): JsonResponse
    {
        $number = (string) $request->validate(['n' => ['required', 'string', 'max:80']])['n'];
        $section = $law->sections()->where('number', $number)->first() ?? LawLibrary::provisions($law, $number)->first();
        abort_unless($section, 404, 'The law library has no such provision.');

        return response()->json($section->summary($law) + [
            'text' => $section->body,
            'edition' => $law->edition,
            'source' => $law->source,
            'before' => $law->sections()->where('position', $section->position - 1)->value('number'),
            'after' => $law->sections()->where('position', $section->position + 1)->value('number'),
        ]);
    }

    /**
     * Puts the law files that came with the application into the library.
     */
    public function import(Request $request): JsonResponse
    {
        $count = LawLibrary::import();
        ActivityLog::record('Settings', 'Updated the law library', $count['added'].' added, '.$count['updated'].' updated, '.$count['removed'].' removed', $request->user());

        return response()->json(['count' => $count, 'laws' => Law::orderBy('title')->orderBy('id')->get()->map->summary()]);
    }

    /**
     * How far the check of the library against the publishers has got, and what the last one found.
     */
    public function check(): JsonResponse
    {
        return response()->json(LawCheck::progress());
    }

    /**
     * Starts a check of every law against its publisher's website. It carries on in the background.
     */
    public function checkStart(Request $request): JsonResponse
    {
        abort_unless(LawLibrary::any(), 422, 'The law library is empty. Update the library first.');

        if (! LawCheck::running()) {
            ActivityLog::record('Settings', 'Started a check of the law library against the publishers', '', $request->user());
        }
        LawCheck::start($request->user());

        return response()->json(LawCheck::step(0));
    }

    /**
     * Does the next piece of a check that is under way. The screen calls this while it is open, so the check
     * moves on even where the server's scheduler is not set up.
     */
    public function checkStep(): JsonResponse
    {
        return response()->json(LawCheck::step(0));
    }

    public function checkStop(Request $request): JsonResponse
    {
        if (LawCheck::running()) {
            ActivityLog::record('Settings', 'Stopped the check of the law library', '', $request->user());
        }

        return response()->json(LawCheck::stop());
    }

    /**
     * Clears the mark on a law the check found changed, once someone has compared its text with the publisher's.
     */
    public function checkClear(Request $request, Law $law): JsonResponse
    {
        abort_unless($law->check_state === 'changed', 422, 'This law is not marked as changed.');
        LawCheck::clear($law);
        ActivityLog::record('Settings', 'Cleared the mark on a law the check found changed', $law->label(), $request->user());

        return response()->json(LawCheck::progress());
    }
}
