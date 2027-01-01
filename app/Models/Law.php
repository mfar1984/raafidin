<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One law in the firm's law library: an Act, an Ordinance, an Enactment, the Constitution, rules of court.
 */
#[Fillable(['slug', 'title', 'number', 'kind', 'place', 'unit', 'as_at', 'as_at_text', 'edition', 'source', 'source_file', 'fetched_on', 'pieces', 'mark'])]
class Law extends Model
{
    protected function casts(): array
    {
        return ['as_at' => 'date', 'fetched_on' => 'date'];
    }

    public function sections(): HasMany
    {
        return $this->hasMany(LawSection::class)->orderBy('position');
    }

    /**
     * The law as it is named in a sentence: "Contracts Act 1950 (Act 136)", "Land Code (Sarawak Cap. 81)".
     */
    public function label(): string
    {
        $state = $this->place === 'Federal' ? '' : $this->place;
        $inside = trim($state.' '.$this->number);

        return $this->title.($inside === '' ? '' : ' ('.$inside.')');
    }

    /**
     * How current the text is, in words.
     */
    public function asAt(): string
    {
        return $this->as_at ? 'text as at '.$this->day() : 'the source gives no date for the text';
    }

    /**
     * The date the text is current to, as exact as the source gives it: a day, or only a month.
     */
    public function day(string $format = 'j F Y'): ?string
    {
        return $this->as_at_text ?: $this->as_at?->format($format);
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'slug' => $this->slug,
            'title' => $this->title,
            'number' => $this->number,
            'kind' => $this->kind,
            'place' => $this->place,
            'unit' => $this->unit,
            'asAt' => $this->as_at?->toDateString(),
            'asAtText' => $this->as_at_text,
            'edition' => $this->edition,
            'source' => $this->source,
            'fetched' => $this->fetched_on?->toDateString(),
            'pieces' => $this->pieces,
        ];
    }
}
