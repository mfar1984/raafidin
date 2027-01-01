<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One of the firm's drafting guides: how this firm writes a kind of document (a notice of demand, a statement
 * of claim, a written submission). The assistant reads the guide before it drafts that kind of document.
 */
#[Fillable(['key', 'title', 'use_when', 'body', 'checked_by', 'checked_at'])]
class Guide extends Model
{
    /** The most guides the firm keeps, and the most text one holds. */
    public const MAX = 60;

    public const BODY_MAX = 20000;

    protected function casts(): array
    {
        return ['checked_at' => 'datetime'];
    }

    /**
     * Reads a guide as it comes with the application: "# Title", then "When: ...", then the text.
     *
     * @return array{title: string, use_when: string, body: string}|null
     */
    public static function parse(string $text): ?array
    {
        if (! preg_match('/\A# ([^\n]+)\n(?:When: ([^\n]+)\n)?\s*(.*)\z/s', str_replace("\r\n", "\n", $text), $m)) {
            return null;
        }

        return ['title' => trim($m[1]), 'use_when' => trim($m[2] ?? ''), 'body' => trim($m[3])];
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'title' => $this->title,
            'when' => $this->use_when,
            'body' => $this->body,
            // Empty until someone at the firm has read the guide and saved it: until then it is the draft that came with the application.
            'checkedBy' => $this->checked_by,
            'checkedAt' => $this->checked_at?->toIso8601String(),
            'updated' => $this->updated_at?->toIso8601String(),
        ];
    }
}
