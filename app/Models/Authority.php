<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One court decision in the firm's case bank: what it decided, the point the firm uses it for, which side it
 * helps, and whether a lawyer has checked it against the law report.
 */
#[Fillable(['name', 'citation', 'mark', 'court', 'year', 'issue', 'holding', 'passages', 'notes', 'side', 'added_by', 'by_assistant', 'checked_by', 'checked_at'])]
class Authority extends Model
{
    /** The most cases the bank keeps. */
    public const MAX = 3000;

    public const SIDES = ['plaintiff', 'defendant', 'both'];

    public const TEXT_MAX = 6000;

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'by_assistant' => 'boolean', 'year' => 'integer'];
    }

    /**
     * What tells one case from another: its citation where it has one, otherwise its name and year.
     */
    public static function markOf(string $name, string $citation, ?int $year = null): string
    {
        $plain = fn (string $s) => preg_replace('/[^a-z0-9]+/', '', mb_strtolower($s));

        return mb_substr($plain($citation) !== '' ? 'c'.$plain($citation) : 'n'.$plain($name).($year ?: ''), 0, 190);
    }

    public function label(): string
    {
        return $this->name.($this->citation !== '' ? ' '.$this->citation : ($this->year ? ' ('.$this->year.')' : ''));
    }

    public function sideLabel(): string
    {
        return ['plaintiff' => 'the plaintiff or claimant', 'defendant' => 'the defendant or respondent', 'both' => 'either side'][$this->side] ?? 'either side';
    }

    /**
     * The cases that match the words asked for, best first: a word in the issue or the name counts for more than
     * one in the text, and a checked case comes before an unchecked one that matches as well.
     *
     * @return Collection<int, self>
     */
    public static function search(string $query, ?string $side = null, int $limit = 8): Collection
    {
        $stop = ['the', 'and', 'for', 'with', 'that', 'this', 'from', 'case', 'cases', 'law', 'court', 'yang', 'dan', 'untuk', 'kes', 'of', 'in', 'on', 'to', 'a', 'an', 'is', 'v', 'vs'];
        $terms = array_values(array_unique(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query)) ?: [],
            fn (string $t) => mb_strlen($t) > 1 && ! in_array($t, $stop, true),
        )));

        $found = static::query()
            ->when(in_array($side, ['plaintiff', 'defendant'], true), fn ($q) => $q->whereIn('side', [$side, 'both']))
            ->when($terms, fn ($q) => $q->where(function ($q) use ($terms) {
                foreach ($terms as $term) {
                    $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                    foreach (['name', 'citation', 'issue', 'holding', 'notes', 'passages', 'court'] as $column) {
                        $q->orWhere($column, 'like', $like);
                    }
                }
            }))
            ->limit(400)->get();

        return $found->map(function (self $a) use ($terms) {
            $score = 0;
            foreach ($terms as $term) {
                $score += (str_contains(mb_strtolower($a->issue), $term) ? 5 : 0) + (str_contains(mb_strtolower($a->name.' '.$a->citation), $term) ? 4 : 0)
                    + (str_contains(mb_strtolower($a->holding.' '.$a->notes), $term) ? 2 : 0) + (str_contains(mb_strtolower((string) $a->passages), $term) ? 1 : 0);
            }
            $a->setAttribute('score', $score * 10 + ($a->checked_by ? 5 : 0));

            return $a;
        })->sortByDesc(fn (self $a) => [$a->getAttribute('score'), $a->year ?? 0])->take($limit)->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'citation' => $this->citation,
            'court' => $this->court,
            'year' => $this->year,
            'issue' => $this->issue,
            'holding' => $this->holding,
            'passages' => (string) $this->passages,
            'notes' => (string) $this->notes,
            'side' => $this->side,
            'addedBy' => $this->added_by,
            'byAssistant' => (bool) $this->by_assistant,
            // Empty until a lawyer has read the case in the law report and confirmed what is written here.
            'checkedBy' => $this->checked_by,
            'checkedAt' => $this->checked_at?->toIso8601String(),
            'updated' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * The few details kept with an answer that read or added the case.
     *
     * @return array<string, mixed>
     */
    public function chip(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'citation' => $this->citation, 'checked' => $this->checked_by !== null];
    }
}
