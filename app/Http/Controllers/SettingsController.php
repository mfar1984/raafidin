<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Support\Backup;
use App\Support\Firm;
use App\Support\Spend;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The firm's settings (General, Security, AI), the activity log and backups.
 */
class SettingsController extends Controller
{
    /**
     * What the screen may report itself, for things only the browser sees, such as a download.
     * Anything else is written by the server when it happens, so a line in the log cannot be made up from a browser.
     */
    private const FROM_SCREEN = [
        'Chat' => ['Downloaded a draft'],
        'Case' => ['Added a stage', 'Completed a step', 'Started a workflow', 'Marked a bundle as final', 'Downloaded a bundle as PDF', 'Generated a document'],
        'Settings' => ['Changed a workflow template', 'Duplicated a workflow template', 'Deleted a workflow template', 'Added a workflow step', 'Changed a workflow step', 'Deleted a workflow step'],
    ];

    /**
     * Saves one tab. The values arrive as JSON text, so that a switch that is off arrives as false.
     */
    public function save(Request $request, string $group): JsonResponse
    {
        $sent = json_decode((string) $request->input('value'), true);
        if (! is_array($sent)) {
            throw ValidationException::withMessages(['value' => 'These settings could not be read, so nothing was saved.']);
        }

        $values = Validator::make($sent, Firm::rules($group), [
            'firm.required' => 'Enter the firm name.',
            'email.email' => 'Enter an email address like name@firm.com.',
            'rate.required_unless' => 'Enter how many ringgit one US dollar costs, so the limit can be counted.',
            'rate.numeric' => 'Enter the rate as a number, for example 4.50.',
            'rate.min' => 'Enter the rate as ringgit for one US dollar, for example 4.50.',
            'rate.max' => 'Enter the rate as ringgit for one US dollar, for example 4.50.',
            'maintmsg.required' => 'Enter the notice people see during maintenance.',
        ])->validate();

        foreach ($values as $name => $value) {
            if (is_string($value)) {
                $values[$name] = trim($value);
            } elseif ($value === null) {
                $values[$name] = '';
            }
        }

        // Someone who shares the settings with the admins cannot take that away from themselves by accident.
        if ($group === 'security' && ! $request->user()->isAdmin() && $values['admin'] !== 'partners') {
            throw ValidationException::withMessages(['admin' => 'Only an admin can limit settings to admins.']);
        }

        Firm::save($group, $values);
        ActivityLog::record('Settings', 'Changed settings', Str::limit(ucfirst($group === 'ai' ? 'AI' : $group).': '.trim((string) $request->input('changed')), 300), $request->user());

        return response()->json(['saved' => true, 'settings' => Firm::everything(), 'state' => self::state()]);
    }

    /**
     * The figures the Security and AI tabs show: spending, the last backup, storage, and whether Claude is connected.
     */
    public function show(): JsonResponse
    {
        return response()->json(self::state());
    }

    /**
     * @return array<string, mixed>
     */
    public static function state(): array
    {
        return [
            'connected' => config('assistant.driver') === 'fake' && ! app()->environment('production') ? 'sample' : (config('assistant.key') ? 'yes' : 'no'),
            'model' => Firm::model(),
            'spend' => Spend::month(),
            'backup' => Backup::last(),
            'storage' => Backup::storage(),
        ];
    }

    /**
     * The newest lines of the log that match, at most 300.
     */
    public function log(Request $request): JsonResponse
    {
        $rows = $this->lines($request)->limit(301)->get();

        return response()->json([
            'rows' => $rows->take(300)->map(fn (ActivityLog $r) => [
                'at' => $r->created_at->toIso8601String(), 'who' => $r->who, 'type' => $r->type, 'action' => $r->action, 'detail' => (string) $r->detail,
            ])->values(),
            'more' => $rows->count() > 300,
        ]);
    }

    /**
     * The matching lines as a spreadsheet file.
     */
    public function logDownload(Request $request): StreamedResponse
    {
        $lines = $this->lines($request);
        ActivityLog::record('Settings', 'Downloaded the activity log', '', $request->user());

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');
            // The mark at the start makes Excel read names with accents correctly.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['When', 'Who', 'Kind', 'Action', 'Detail', 'IP address']);
            foreach ($lines->limit(50000)->cursor() as $r) {
                // A cell that starts like a formula is written as text, so a spreadsheet does not run it.
                $safe = fn (?string $v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;
                fputcsv($out, [$r->created_at->timezone(Firm::timezone())->format('Y-m-d H:i:s'), $safe($r->who), $r->type, $safe($r->action), $safe($r->detail), $r->ip_address]);
            }
            fclose($out);
        }, 'Activity log.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /**
     * Writes a line for something only the browser knows happened, such as a draft being downloaded.
     */
    public function activity(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(self::FROM_SCREEN))],
            'action' => ['required', 'string', Rule::in(self::FROM_SCREEN[$request->input('type')] ?? [])],
            'detail' => ['nullable', 'string', 'max:300'],
        ]);
        ActivityLog::record($data['type'], $data['action'], (string) ($data['detail'] ?? ''), $request->user());

        return response()->json(['recorded' => true]);
    }

    public function backup(Request $request): JsonResponse
    {
        try {
            Backup::run($request->user()->name);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        ActivityLog::record('Maintenance', 'Backup completed', 'Started by hand', $request->user());

        return response()->json(self::state());
    }

    /**
     * The newest backup, for keeping somewhere other than this server.
     */
    public function backupDownload(Request $request): BinaryFileResponse
    {
        $last = Backup::last();
        abort_unless($last, 404);
        ActivityLog::record('Maintenance', 'Downloaded a backup', $last['file'], $request->user());

        return response()->download(Backup::folder().DIRECTORY_SEPARATOR.$last['file'], $last['file'], ['Cache-Control' => 'no-store']);
    }

    private function lines(Request $request)
    {
        $type = (string) $request->query('type');
        $term = trim((string) $request->query('q'));

        return ActivityLog::query()
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('who', 'like', $like)->orWhere('action', 'like', $like)->orWhere('detail', 'like', $like));
            })
            ->orderByDesc('id');
    }
}
