<?php

namespace App\Assistant;

/**
 * A fixed sample reply that calls nobody. For tests, and for trying the chat
 * screen on a computer with no API key. Never used when APP_ENV is production.
 */
class FakeAssistant implements Assistant
{
    public const SAMPLE = <<<'TEXT'
**This is a sample reply, not legal information.** No AI is connected on this computer, so the text below only shows how an answer is laid out.

A statement of law is followed by the number of its source [1]. A second point can rely on another source [2], and the first can be used again [1].

- A list item
- Another list item, with **bold** text

When a document is asked for, it appears as a draft that can be copied or downloaded:

<draft title="Sample letter, first draft">
^ **SAMPLE LETTER**

Our ref: [reference]
Date: [date]

1. This paragraph stands in for the body of the letter.

Yours faithfully,
[Firm name]
</draft>

<source n="1" kind="Act" cite="Sample Act 0000, section 1">A sample source, to show where the Act and section are named.</source>
<source n="2" kind="Case" cite="Sample v Sample [0000] 0 MLJ 0">A second sample source.</source>

<next>
What does a real answer look like?
</next>
TEXT;

    public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?Tools $tools = null): Reply
    {
        // A few sample lines of "what it is working on", as Claude sends while it thinks.
        foreach (['Reading the question.', 'Looking at what was attached.', 'Putting the sample answer in order.'] as $line) {
            if ($onProgress) {
                $onProgress($line);
            }
            if (! app()->runningUnitTests()) {
                usleep(900000);
            }
        }

        // Names the files that arrived, so attaching can be tried without a key.
        $names = [];
        foreach ($messages as $message) {
            foreach ($message['files'] ?? [] as $file) {
                $names[] = $file->name.' ('.$file->kind.')';
            }
        }
        $told = array_filter(array_column($messages, 'context'));

        $text = $this->register($messages, $tools)
            .$this->workflow($messages, $tools)
            .$this->bundles($messages, $tools)
            .$this->filing($messages, $tools)
            .$this->folder($messages, $tools)
            .$this->templates($messages, $tools)
            .$this->memory($messages, $tools)
            .($names ? 'Files that reached the assistant in this chat: '.implode(', ', $names).".\n\n" : '')
            .($told ? "Case details that reached the assistant:\n\n".implode("\n\n", array_map(fn (string $c) => '- '.str_replace("\n", "\n- ", $c), $told))."\n\n" : '')
            .self::SAMPLE;

        foreach (mb_str_split($text, 24) as $piece) {
            $onText($piece);

            if (! app()->runningUnitTests()) {
                usleep(40000);
            }
        }

        return new Reply($text, 'end_turn', 'sample', 1200, 300);
    }

    /**
     * So that registering a case can be tried without a key. A question with the word "register" or "daftar" in it
     * registers a sample case with the first template and the files of the chat, then marks its first step done.
     *
     * @param  list<array<string, mixed>>  $messages
     */
    private function register(array $messages, ?Tools $tools): string
    {
        $last = $messages[array_key_last($messages)] ?? [];

        if (! $tools || ! in_array('register_case', array_column($tools->definitions(), 'name'), true) || ! preg_match('/\b(register|daftar|daftarkan)\b/i', (string) ($last['content'] ?? ''))) {
            return '';
        }

        $said = ['- '.mb_substr(preg_replace('/\s+/', ' ', $tools->run('list_cases', ['search' => 'Sample'])['text']), 0, 160)];
        $listed = $tools->run('list_case_templates', [])['text'];
        $files = [];
        foreach ($messages as $message) {
            foreach ($message['files'] ?? [] as $file) {
                if ($file->legal_case_id === null) {
                    $files[] = $file->name;
                }
            }
        }

        $made = $tools->run('register_case', ['name' => 'Sample case registered by the sample assistant '.now()->format('His'), 'client' => 'Sample Client Sdn Bhd', 'court' => 'Mahkamah Sesyen (sample)']
            + (preg_match('/\[template (\d+)\]/', $listed, $m) ? ['template_id' => (int) $m[1]] : []) + ($files ? ['files' => array_values(array_unique($files))] : []))['text'];
        $said[] = '- '.mb_substr(preg_replace('/\s+/', ' ', $made), 0, 260);

        // The new case can be worked on in the same answer.
        if (preg_match('/Its case id is (\d+)\./', $made, $id) && preg_match('/^\[(\d+)\] /m', $made, $step) && in_array('update_workflow_step', array_column($tools->definitions(), 'name'), true)) {
            $said[] = '- '.$tools->run('update_workflow_step', ['case_id' => (int) $id[1], 'step_id' => (int) $step[1], 'status' => 'done'])['text'];
        }
        $tools->settled();

        return "The sample assistant registered a case to show how it works:\n\n".implode("\n", $said)."\n\n";
    }

    /**
     * So that filing a document can be tried without a key. A question with the words "keep", "file this", "simpan" or
     * "masukkan" in it, in a chat with a case and an attached document, puts the documents in the folder of that case.
     *
     * @param  list<array<string, mixed>>  $messages
     */
    private function filing(array $messages, ?Tools $tools): string
    {
        $last = $messages[array_key_last($messages)] ?? [];
        $told = implode("\n", array_filter(array_column($messages, 'context')));

        if (! $tools || ! in_array('add_files_to_case', array_column($tools->definitions(), 'name'), true)
            || ! preg_match('/\b(keep|file this|simpan|masukkan)\b/i', (string) ($last['content'] ?? '')) || ! preg_match_all('/^Case id: (\d+)$/m', $told, $found)) {
            return '';
        }

        $files = [];
        foreach ($messages as $message) {
            foreach ($message['files'] ?? [] as $file) {
                if ($file->fresh()?->legal_case_id === null) {
                    $files[$file->name] = ['name' => $file->name];
                }
            }
        }
        if (! $files) {
            return '';
        }

        $said = $tools->run('add_files_to_case', ['case_id' => (int) end($found[1]), 'files' => array_values($files)])['text'];
        $tools->settled();

        return "The sample assistant put the attached documents in the case folder:\n\n- ".mb_substr(preg_replace('/\s+/', ' ', $said), 0, 300)."\n\n";
    }

    /**
     * So that tidying a case folder can be tried without a key. A question with the word "duplicate" or "pendua" in it,
     * in a chat with a case, compares the files of the folder and removes the extra copy of each identical set.
     *
     * @param  list<array<string, mixed>>  $messages
     */
    private function folder(array $messages, ?Tools $tools): string
    {
        $last = $messages[array_key_last($messages)] ?? [];
        $told = implode("\n", array_filter(array_column($messages, 'context')));

        if (! $tools || ! in_array('remove_case_files', array_column($tools->definitions(), 'name'), true)
            || ! preg_match('/\b(duplicates?|pendua)\b/i', (string) ($last['content'] ?? '')) || ! preg_match_all('/^Case id: (\d+)$/m', $told, $found)) {
            return '';
        }

        $case = (int) end($found[1]);
        $listed = $tools->run('compare_case_files', ['case_id' => $case])['text'];
        $said = ['- '.mb_substr(preg_replace('/\s+/', ' ', $listed), 0, 300)];

        // Of each identical set every file but the first goes.
        $extra = [];
        foreach (preg_match_all('/^- (\[file \d+\].+)$/m', $listed, $sets) ? $sets[1] : [] as $set) {
            preg_match_all('/\[file (\d+)\]/', $set, $ids);
            array_push($extra, ...array_map('intval', array_slice($ids[1], 1)));
        }
        if ($extra) {
            $said[] = '- '.$tools->run('remove_case_files', ['case_id' => $case, 'file_ids' => $extra])['text'];
        }
        $tools->settled();

        return "The sample assistant looked for duplicates in the case folder:\n\n".implode("\n", $said)."\n\n";
    }

    /**
     * So that the assistant's memories can be tried without a key. A question with the word "note" in it saves one
     * sample note in the case; one that names a section, an Act or an Ordinance is looked up in the law library and
     * the first provision found is read; one that asks for a draft reads the first of the firm's drafting guides.
     *
     * @param  list<array<string, mixed>>  $messages
     */
    private function memory(array $messages, ?Tools $tools): string
    {
        $asked = (string) (($messages[array_key_last($messages)] ?? [])['content'] ?? '');
        $told = implode("\n", array_filter(array_column($messages, 'context')));
        $has = $tools ? array_column($tools->definitions(), 'name') : [];
        $said = [];

        if (in_array('save_case_note', $has, true) && preg_match('/\bnot[ea]s?\b/i', $asked) && preg_match_all('/^Case id: (\d+)$/m', $told, $found)) {
            $said[] = '- '.$tools->run('save_case_note', ['case_id' => (int) end($found[1]), 'topic' => 'facts', 'text' => 'Sample note from the sample assistant, to show where a case note appears. Asked: '.mb_substr($asked, 0, 80)])['text'];
        }

        if (in_array('search_law', $has, true) && preg_match('/\b(law library|section|seksyen|article|perkara|act|akta|ordinance|ordinan|enactment|enakmen)\b/i', $asked)) {
            $found = $tools->run('search_law', ['query' => $asked])['text'];
            $said[] = '- Law library search: '.mb_substr(preg_replace('/\s+/', ' ', $found), 0, 260);

            if (preg_match('/law "([^"]+)", provision "([^"]+)"/', $found, $m)) {
                $said[] = '- Law library reading: '.mb_substr(preg_replace('/\s+/', ' ', $tools->run('read_law', ['law' => $m[1], 'provisions' => [$m[2]]])['text']), 0, 420);
            }
        }

        if (in_array('read_drafting_guide', $has, true) && preg_match('/\b(draft|deraf|drafkan)\b/i', $asked)) {
            $said[] = '- Drafting guide: '.mb_substr(preg_replace('/\s+/', ' ', $tools->run('read_drafting_guide', ['guide' => 'nod'])['text']), 0, 200);
        }

        if (in_array('search_case_bank', $has, true) && preg_match('/\b(case law|authority|authorities|autoriti|precedent|duluan|kes mahkamah)\b/i', $asked)) {
            $said[] = '- Case bank search: '.mb_substr(preg_replace('/\s+/', ' ', $tools->run('search_case_bank', ['query' => $asked])['text']), 0, 260);
            $said[] = '- Case bank: '.$tools->run('save_case_to_bank', ['name' => 'Sample Plaintiff v Sample Defendant (sample entry, not a real case)', 'issue' => 'Sample entry from the sample assistant',
                'holding' => 'This entry only shows where a case added by the assistant appears. It is not a real decision. Delete it.', 'side' => 'both'])['text'];
        }

        if ($said) {
            $tools->settled();
        }

        return $said ? "The sample assistant used its memories to show how they work:\n\n".implode("\n", $said)."\n\n" : '';
    }

    /**
     * So that building a bundle can be tried without a key: when the question has the word "bundle" in it and the chat
     * holds a case folder, the sample assistant puts every file of the folder into a sample bundle.
     *
     * @param  list<array<string, mixed>>  $messages
     */
    private function bundles(array $messages, ?Tools $tools): string
    {
        $asked = (string) (($messages[array_key_last($messages)] ?? [])['content'] ?? '');
        $told = implode("\n", array_filter(array_column($messages, 'context')));

        if (! $tools || ! in_array('save_case_bundle', array_column($tools->definitions(), 'name'), true) || ! preg_match('/\bbundle|\bikatan/i', $asked)
            || ! preg_match_all('/^Case id: (\d+)$/m', $told, $cases) || ! preg_match_all('/^Files in the case folder, by name: (.+)$/m', $told, $lists)) {
            return '';
        }

        $case = (int) end($cases[1]);
        $names = array_slice(explode('; ', end($lists[1])), 0, 9);
        $said = [];
        $said[] = '- '.mb_substr(preg_replace('/\s+/', ' ', $tools->run('read_case_bundles', ['case_id' => $case])['text']), 0, 200);
        $said[] = '- '.$tools->run('save_case_bundle', ['case_id' => $case, 'kind' => 'own', 'volume' => 'Sample', 'documents' => array_map(
            fn (string $name, int $n) => ['file' => $name, 'description' => 'Sample description of document '.($n + 1), 'date' => '2026-01-0'.($n + 1)],
            $names, array_keys($names))])['text'];
        $tools->settled();

        return "The sample assistant built a bundle to show how it works:\n\n".implode("\n", $said)."\n\n";
    }

    /**
     * So that changing the firm's templates can be tried without a key: when the question has the word "template"
     * in it, the sample assistant lists the templates and adds one sample template with three steps.
     *
     * @param  list<array<string, mixed>>  $messages
     */
    private function templates(array $messages, ?Tools $tools): string
    {
        $asked = (string) (($messages[array_key_last($messages)] ?? [])['content'] ?? '');

        if (! $tools || ! in_array('save_workflow_template', array_column($tools->definitions(), 'name'), true) || ! preg_match('/templat/i', $asked)) {
            return '';
        }

        $said = [
            '- '.mb_substr(preg_replace('/\s+/', ' ', $tools->run('list_workflow_templates', [])['text']), 0, 260),
            '- '.$tools->run('save_workflow_template', ['name' => 'Sample template from the sample assistant', 'description' => 'Shows that the assistant can add a template. Delete it.',
                'section' => 'Civil', 'side' => 'applicant', 'role' => 'Plaintif', 'active' => false, 'steps' => [
                    ['key' => 'send', 'stage' => 'Sample stage', 'name' => 'Send the sample notice', 'guide' => 'A sample step.', 'document_needed' => 'Copy of the sample notice', 'document_type' => 'Correspondence'],
                    ['key' => 'wait', 'name' => 'Wait for the sample reply', 'deadline_days' => 14, 'deadline_after' => 'send',
                        'outcomes' => [['name' => 'Sample reply received', 'skips' => ['sue']], ['name' => 'No sample reply', 'opens' => ['sue']]]],
                    ['key' => 'sue', 'stage' => 'Second sample stage', 'name' => 'File the sample claim', 'optional' => true],
                ]])['text'],
        ];
        $tools->settled();

        return "The sample assistant changed the firm's templates to show how it works:\n\n".implode("\n", $said)."\n\n";
    }

    /**
     * So that changing a workflow can be tried without a key: when the question has the word "workflow" in it,
     * the sample assistant adds one sample step to the case, links the first file of the folder to it, and marks
     * the first open step done. It says what each tool call answered.
     *
     * @param  list<array<string, mixed>>  $messages
     */
    private function workflow(array $messages, ?Tools $tools): string
    {
        $last = $messages[array_key_last($messages)] ?? [];
        $told = implode("\n", array_filter(array_column($messages, 'context')));

        if (! $tools || ! in_array('add_workflow_step', array_column($tools->definitions(), 'name'), true)
            || ! preg_match('/workflow/i', (string) ($last['content'] ?? '')) || ! preg_match_all('/^Case id: (\d+)$/m', $told, $found)) {
            return '';
        }

        $case = (int) end($found[1]);
        $file = preg_match_all('/^Files in the case folder, by name: (.+)$/m', $told, $lists) ? explode('; ', end($lists[1]))[0] : null;
        $open = preg_match_all('/^\[(\d+)\] .*?\. Open\. /m', $told, $steps) ? (int) $steps[1][0] : null;

        $calls = [['add_workflow_step', ['case_id' => $case, 'name' => 'Sample step added by the sample assistant', 'guide' => 'Shows that the assistant can change a workflow.', 'deadline_days' => 14] + ($file ? ['files' => [$file]] : []) + ($open ? ['before_step' => $open] : [])]];
        if ($open) {
            $calls[] = ['update_workflow_step', ['case_id' => $case, 'step_id' => $open, 'status' => 'done']];
        }

        $said = [];
        foreach ($calls as [$name, $input]) {
            $said[] = '- '.$tools->run($name, $input)['text'];
        }
        $tools->settled();

        return "The sample assistant changed the workflow to show how it works:\n\n".implode("\n", $said)."\n\n";
    }
}
