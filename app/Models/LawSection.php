<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One provision of a law: a section, an Article, a rule, a schedule or part of one, a form.
 */
#[Fillable(['law_id', 'position', 'number', 'heading', 'part', 'page', 'body'])]
class LawSection extends Model
{
    public $timestamps = false;

    public function law(): BelongsTo
    {
        return $this->belongsTo(Law::class);
    }

    /**
     * The provision as it is cited: "s 74", "Article 5", "O. 18 r. 19", "First Schedule".
     */
    public function cite(?Law $law = null): string
    {
        $law ??= $this->law;

        if (! preg_match('/^\d/', $this->number)) {
            return $this->number;
        }

        return match ($law->unit) {
            'Article' => 'Article '.$this->number,
            'section' => 's '.$this->number,
            default => $this->number,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(?Law $law = null): array
    {
        $law ??= $this->law;

        return [
            'law' => $law->slug,
            'title' => $law->label(),
            'asAt' => $law->as_at?->toDateString(),
            'asAtText' => $law->as_at_text,
            'number' => $this->number,
            'cite' => $this->cite($law),
            'heading' => $this->heading,
            'part' => $this->part,
            'page' => $this->page,
        ];
    }
}
