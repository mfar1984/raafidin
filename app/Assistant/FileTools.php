<?php

namespace App\Assistant;

use App\Models\Chat;
use App\Models\ChatFile;
use App\Models\ChatMessage;
use App\Models\LegalCase;
use Illuminate\Support\Str;

/**
 * Lets the assistant open a document of a case folder that is not open in the chat: one added to the folder after
 * the chat began, or one the lawyer did not bring in. For a firm that has the assistant open case files only when a
 * question needs them, it also writes the short description by which a document is known in later chats.
 */
class FileTools implements Tools
{
    /** The most text a description of a document may hold. */
    public const DIGEST_MAX = 700;

    /** @var (callable(array<string, mixed>): void)|null */
    private $listener = null;

    /**
     * @param  array<int, LegalCase>  $cases  The cases of the chat that the person may open, by id.
     * @param  ChatMessage  $question  The question being answered. A file that is opened is kept with it.
     * @param  bool  $lean  True where the firm has the assistant open case files only when needed: then it also describes them.
     */
    public function __construct(private array $cases, private Chat $chat, private ChatMessage $question, private bool $lean = true) {}

    /**
     * A case the assistant registered while answering joins the chat.
     */
    public function admit(LegalCase $case): void
    {
        $this->cases[$case->id] = $case;
    }

    /**
     * @param  callable(array<string, mixed>): void  $listener
     */
    public function listen(callable $listener): void
    {
        $this->listener = $listener;
    }

    public function definitions(): array
    {
        if (! $this->cases) {
            return [];
        }

        $open = [
            'name' => 'open_case_file',
            'description' => 'Opens one document of a case folder in this chat: you receive the whole document and it stays open for the later questions of the chat. The case details list the documents of the folder that are not open in this chat, each with a file id; compare_case_files gives the same file ids. You have not read a document that is not open, and its file name does not tell you what it says. Open a document when the lawyer asks you to check or read it, when the answer turns on its wording, its figures or its dates, and when you are asked to draft from it. Open only what the question needs; several documents can be opened in one turn.',
            'inputSchema' => ['type' => 'object', 'properties' => ['file_id' => ['type' => 'integer', 'description' => 'The file id, from the list of documents that are not open.']], 'required' => ['file_id']],
        ];

        if (! $this->lean) {
            return [$open];
        }

        return [
            $open,
            [
                'name' => 'describe_case_files',
                'description' => 'Saves a description of documents in a case folder that have none yet. The case details name them. The description is all that a later chat sees of the document until it opens it, so say what the document is, its date, who made it and to whom, and what it shows or requires: the sums, the dates, the deadlines, the key terms, with the page where you can tell. Three to five sentences each. Describe every document named, in one call.',
                'inputSchema' => ['type' => 'object', 'properties' => ['files' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                    'file_id' => ['type' => 'integer', 'description' => 'The file id.'],
                    'description' => ['type' => 'string', 'description' => 'What the document is and what it shows, up to '.self::DIGEST_MAX.' characters.'],
                ], 'required' => ['file_id', 'description']]]], 'required' => ['files']],
            ],
        ];
    }

    public function run(string $name, mixed $input): array
    {
        $input = is_array($input) ? $input : [];

        return match (true) {
            $name === 'open_case_file' => $this->open($input),
            $name === 'describe_case_files' && $this->lean => $this->describe($input),
            default => ['text' => 'Not done. There is no tool named '.$name.'.', 'error' => true],
        };
    }

    public function settled(): void {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{text: string, error: bool, blocks?: list<array<string, mixed>>}
     */
    private function open(array $input): array
    {
        $file = $this->file($input['file_id'] ?? null);

        if (! $file) {
            return ['text' => 'Not done. No document with that file id is in a case folder of this chat.', 'error' => true];
        }

        $held = $this->chat->partFiles();

        if ($held->contains('id', $file->id)) {
            return ['text' => '"'.$file->name.'" is already open in this chat: it came with an earlier question. Read it there.', 'error' => false];
        }

        $rules = config('assistant.files');

        if ($held->sum('sent_size') + $file->sent_size > $rules['chat_mb'] * 1024 * 1024) {
            return ['text' => 'Not done. With "'.$file->name.'" the files in this chat would add up to more than '.$rules['chat_mb'].' MB, which is the most that can be read together. Tell the lawyer, and suggest a new chat for this document.', 'error' => true];
        }
        if ($held->sum('pages') + $file->pages > $rules['pdf_pages']) {
            return ['text' => 'Not done. With "'.$file->name.'" the PDFs in this chat would add up to more than '.$rules['pdf_pages'].' pages, which is the most that can be read together. Tell the lawyer, and suggest a new chat for this document.', 'error' => true];
        }

        $this->question->files()->attach($file->id, [
            'position' => (int) $this->question->files()->max('chat_file_chat_message.position') + 1,
            'folder' => $this->cases[$file->legal_case_id]->name,
        ]);

        if ($this->listener) {
            ($this->listener)(['line' => 'Opening “'.$file->name.'”']);
        }

        return ['text' => 'Opened "'.$file->name.'". The document follows, and stays open for the rest of this chat.', 'error' => false, 'blocks' => ClaudeAssistant::fileBlocks($file)];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{text: string, error: bool}
     */
    private function describe(array $input): array
    {
        $saved = [];
        $skipped = 0;

        foreach (is_array($input['files'] ?? null) ? $input['files'] : [] as $entry) {
            $file = is_array($entry) ? $this->file($entry['file_id'] ?? null) : null;
            $text = is_array($entry) ? trim(preg_replace('/\s+/', ' ', (string) ($entry['description'] ?? ''))) : '';

            if (! $file || $text === '') {
                $skipped++;

                continue;
            }

            $file->update(['digest' => Str::limit($text, self::DIGEST_MAX, '…')]);
            $saved[] = $file->name;
        }

        if (! $saved) {
            return ['text' => 'Not done. Send a list of {file_id, description} for documents in a case folder of this chat.', 'error' => true];
        }

        if ($this->listener) {
            ($this->listener)(['line' => 'Described '.count($saved).' '.(count($saved) === 1 ? 'document' : 'documents').' for later chats']);
        }

        return ['text' => 'Saved the description of '.count($saved).' '.(count($saved) === 1 ? 'document' : 'documents').'.'.($skipped ? ' '.$skipped.' could not be saved: the file id is not in a case folder of this chat, or the description was empty.' : ''), 'error' => false];
    }

    private function file(mixed $id): ?ChatFile
    {
        $id = is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : 0;
        $file = $id ? ChatFile::find($id) : null;

        return $file && $file->legal_case_id !== null && isset($this->cases[$file->legal_case_id]) ? $file : null;
    }
}
