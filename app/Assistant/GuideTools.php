<?php

namespace App\Assistant;

use App\Models\Guide;

/**
 * Lets the assistant read the firm's drafting guides: how this firm writes each kind of document.
 */
class GuideTools implements Tools
{
    /** @var (callable(array<string, mixed>): void)|null */
    private $listener = null;

    /**
     * @param  callable(array<string, mixed>): void  $listener
     */
    public function listen(callable $listener): void
    {
        $this->listener = $listener;
    }

    public function definitions(): array
    {
        return [[
            'name' => 'read_drafting_guide',
            'description' => 'Gives the firm\'s own guide for one kind of document: what to check before drafting it, its structure, the firm\'s style and the mistakes to avoid. The guides are listed in your instructions. Read the guide before you draft a document of its kind, and the guides it points to, then follow them. You may read more than one in an answer.',
            'inputSchema' => ['type' => 'object', 'properties' => [
                'guide' => ['type' => 'string', 'description' => 'The guide, by the short name given in your instructions, for example "soc".'],
            ], 'required' => ['guide']],
        ]];
    }

    public function run(string $name, mixed $input): array
    {
        $asked = is_array($input) ? trim((string) ($input['guide'] ?? '')) : '';
        $guide = $asked === '' ? null : (Guide::where('key', strtolower($asked))->first() ?? Guide::whereRaw('lower(title) = ?', [mb_strtolower($asked)])->first()
            ?? Guide::where('title', 'like', '%'.str_replace(['%', '_'], ' ', $asked).'%')->orderBy('id')->first());

        if ($name !== 'read_drafting_guide' || ! $guide) {
            return ['text' => 'Not done. The firm has no drafting guide named "'.$asked.'". The guides: '.Guide::orderBy('id')->pluck('key')->implode(', ').'.', 'error' => true];
        }

        if ($this->listener) {
            ($this->listener)(['line' => 'Reading the firm’s guide: '.$guide->title]);
        }

        return ['text' => 'The firm\'s drafting guide "'.$guide->title.'"'
            .($guide->checked_by ? ', checked by '.$guide->checked_by.'.' : '. It is the first draft that came with the application and nobody at the firm has checked it yet, so say once in your answer that the draft follows an unchecked guide.')
            ."\n\n".$guide->body, 'error' => false];
    }

    public function settled(): void {}
}
