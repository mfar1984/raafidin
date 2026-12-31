<?php

namespace App\Http\Controllers;

use App\Files\FileReader;
use App\Files\FileRefused;
use App\Models\ActivityLog;
use App\Models\ChatFile;
use App\Models\LegalCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ChatFileController extends Controller
{
    /**
     * Takes one file for the next question: checks it, keeps it in private storage and gets it ready for Claude.
     */
    public function store(Request $request): JsonResponse
    {
        $file = self::keep($request);
        ActivityLog::record('Files', 'Uploaded a file', $file->name, $request->user());

        return response()->json($file->summary(), 201);
    }

    /**
     * Checks the uploaded file, keeps it and gets it ready for Claude. With a case, it goes into that case's folder.
     */
    public static function keep(Request $request, ?LegalCase $case = null): ChatFile
    {
        $rules = config('assistant.files');
        $upload = $request->file('file');

        if (! $upload || ! $upload->isValid()) {
            throw ValidationException::withMessages(['file' => 'The file did not arrive. It may be larger than the server accepts. Try again, or attach a smaller file.']);
        }

        $name = Str::limit(trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/', ' ', $upload->getClientOriginalName())), 180, '') ?: 'File';
        $ext = strtolower($upload->getClientOriginalExtension());

        if (! in_array($ext, $rules['types'], true)) {
            throw ValidationException::withMessages(['file' => '“'.$name.'” was not added. Attach PDF, Word (.docx), Excel (.xlsx), PowerPoint (.pptx), CSV, TXT, MD, PNG or JPG files.']);
        }

        $limit = $ext === 'pdf' ? $rules['pdf_mb'] : $rules['other_mb'];
        if ($upload->getSize() > $limit * 1024 * 1024) {
            throw ValidationException::withMessages(['file' => '“'.$name.'” was not added. A PDF can be up to '.$rules['pdf_mb'].' MB, other files up to '.$rules['other_mb'].' MB.']);
        }

        $user = $request->user();
        $path = $upload->storeAs($case ? 'case-files/'.$case->id : 'chat-files/'.$user->id, Str::ulid().'.'.$ext, 'local');

        try {
            $ready = FileReader::prepare($path, $ext);
        } catch (FileRefused $e) {
            Storage::disk('local')->delete($path);

            throw ValidationException::withMessages(['file' => '“'.$name.'” was not added: it '.$e->getMessage()]);
        }

        return ChatFile::create([
            'user_id' => $user->id,
            'name' => $name,
            'kind' => $ready['kind'],
            'size' => $upload->getSize(),
            'path' => $path,
            'sent_path' => $ready['sent_path'],
            'sent_mime' => $ready['sent_mime'],
            'sent_size' => Storage::disk('local')->size($ready['sent_path']),
            'pages' => $ready['pages'],
            'legal_case_id' => $case?->id,
        ]);
    }

    /**
     * Opens a file: a PDF or picture in the browser, anything else as a download.
     */
    public function show(Request $request, ChatFile $file): Response
    {
        $this->mine($request, $file);
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        $inline = in_array($file->kind, ['pdf', 'image'], true);

        return Storage::disk('local')->response($file->path, $file->name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], $inline ? 'inline' : 'attachment');
    }

    /**
     * Takes back an upload that was not sent with a question yet.
     */
    public function destroy(Request $request, ChatFile $file): JsonResponse
    {
        abort_unless(($file->legal_case_id && $file->legalCase?->openTo($request->user())) || $file->user_id === $request->user()->id, 404);

        if ($file->legal_case_id) {
            return response()->json(['message' => 'This file is in a case folder. Delete it from the folder.'], 409);
        }

        if ($file->messages()->exists()) {
            return response()->json(['message' => 'This file is part of a chat and stays with it.'], 409);
        }

        $file->deleteWithContents();

        return response()->json(['deleted' => true]);
    }

    private function mine(Request $request, ChatFile $file): void
    {
        // A file in a case folder belongs to the firm. Any other file belongs to the person who uploaded it,
        // and to a person whose own chat used it while it was in a case folder.
        $user = $request->user();

        abort_unless(
            ($file->legal_case_id && $file->legalCase?->openTo($user))
            || $file->user_id === $user->id
            || $file->messages()->whereHas('chat', fn ($q) => $q->where('user_id', $user->id))->exists(),
            404
        );
    }
}
