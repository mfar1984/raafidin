<?php

namespace App\Assistant;

use App\Models\ActivityLog;
use App\Models\Authority;
use App\Models\User;

/**
 * Lets the assistant search the firm's case bank, and add a court decision to it. What the assistant adds is
 * marked as not checked until a lawyer has read the case in the law report.
 */
class AuthorityTools implements Tools
{
    /** The most cases one answer may add. */
    private const ADD_LIMIT = 6;

    /** @var array<int, array<string, mixed>> */
    private array $read = [];

    /** @var array<int, array<string, mixed>> */
    private array $added = [];

    /** @var (callable(array<string, mixed>): void)|null */
    private $listener = null;

    public function __construct(private User $user) {}

    /**
     * @param  callable(array<string, mixed>): void  $listener
     */
    public function listen(callable $listener): void
    {
        $this->listener = $listener;
    }

    public function definitions(): array
    {
        return [
            [
                'name' => 'search_case_bank',
                'description' => 'Searches the firm\'s case bank: the court decisions the firm relies on, each with the point it is used for, what the court decided, passages a lawyer copied from the report, the firm\'s notes on using it, which side it helps, and whether a lawyer has checked it against the law report. Search it before you cite case law in an opinion, a pleading or a submission. Gives up to 8 cases, best match first.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'query' => ['type' => 'string', 'description' => 'A few words for the point of law or the case, for example "penalty clause liquidated damages" or the name of a party.'],
                    'side' => ['type' => 'string', 'enum' => ['plaintiff', 'defendant'], 'description' => 'Only cases that help this side (and those that help either). Leave out to get cases for both sides, which is how to find what the other side will cite.'],
                ], 'required' => ['query']],
            ],
            [
                'name' => 'save_case_to_bank',
                'description' => 'Adds a court decision to the firm\'s case bank, marked as not checked, so that a lawyer can check it against the law report and the firm can use it again. Use it for a Malaysian decision that matters to the question, that you are confident exists and decided what you say, and that the bank does not hold yet. Never save a case you are unsure exists. Leave the citation empty unless you are sure of it: a wrong citation is worse than none. Up to '.self::ADD_LIMIT.' cases in one answer.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'name' => ['type' => 'string', 'description' => 'The name of the case: the parties, as reported.'],
                    'citation' => ['type' => 'string', 'description' => 'The law report citation, only if you are sure of it. Otherwise leave out.'],
                    'court' => ['type' => 'string', 'description' => 'The court that decided it, for example "Federal Court".'],
                    'year' => ['type' => 'integer', 'description' => 'The year it was decided, if you are sure of it.'],
                    'issue' => ['type' => 'string', 'description' => 'The point of law it is used for, in a few words, for example "Limitation: when time starts to run for a contract claim".'],
                    'holding' => ['type' => 'string', 'description' => 'What the court decided on that point, in your own words, in two to six sentences. No quotations: you have not read the report.'],
                    'side' => ['type' => 'string', 'enum' => Authority::SIDES, 'description' => 'Whom the case usually helps on this point: the plaintiff or claimant, the defendant or respondent, or both.'],
                    'notes' => ['type' => 'string', 'description' => 'How to use the case, and how the other side may answer or distinguish it. Optional.'],
                ], 'required' => ['name', 'issue', 'holding', 'side']],
            ],
        ];
    }

    public function run(string $name, mixed $input): array
    {
        $input = is_array($input) ? $input : [];

        return match ($name) {
            'search_case_bank' => $this->search($input),
            'save_case_to_bank' => $this->save($input),
            default => ['text' => 'Not done. There is no tool named '.$name.'.', 'error' => true],
        };
    }

    public function settled(): void {}

    /**
     * What the answer read in the case bank and what it added, as kept with the answer.
     *
     * @return array{read: list<array<string, mixed>>, added: list<array<string, mixed>>}|null
     */
    public function used(): ?array
    {
        return $this->read || $this->added ? ['read' => array_values($this->read), 'added' => array_values($this->added)] : null;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{text: string, error: bool}
     */
    private function search(array $input): array
    {
        $query = trim((string) ($input['query'] ?? ''));
        $side = in_array($input['side'] ?? null, ['plaintiff', 'defendant'], true) ? $input['side'] : null;

        if ($query === '') {
            return ['text' => 'Not done. Give a few words to search for.', 'error' => true];
        }

        $this->say('Searching the case bank for “'.mb_substr($query, 0, 80).'”');

        if (! Authority::query()->exists()) {
            return ['text' => 'The case bank is empty: the firm has not added any case yet. Answer from your own knowledge under the rules on accuracy, and say that the cases you name are not from the firm\'s bank and must be checked.', 'error' => false];
        }

        $found = Authority::search($query, $side);

        if ($found->isEmpty() || $found->first()->getAttribute('score') < 10) {
            return ['text' => 'No case in the bank matches "'.$query.'"'.($side ? ' for the '.$side : '').'. Try other words for the point of law, or answer from your own knowledge and say the cases you name are not from the firm\'s bank.', 'error' => false];
        }

        $out = [];
        foreach ($found->filter(fn (Authority $a) => $a->getAttribute('score') >= 10) as $a) {
            $this->read[$a->id] = $a->chip();
            $out[] = 'Case bank entry '.$a->id.': '.$a->label().($a->court !== '' ? ', '.$a->court : '')."\n"
                .'Status: '.($a->checked_by ? 'checked against the law report by '.$a->checked_by.'.' : 'NOT CHECKED. '.($a->by_assistant ? 'An assistant added it from its own knowledge' : $a->added_by.' added it').' and no lawyer has confirmed it yet.')."\n"
                .'Point: '.$a->issue."\n".'Helps: '.$a->sideLabel().".\n"
                .'Decided: '.mb_substr($a->holding, 0, 2500)
                .($a->passages ? "\nPassages copied from the report by the firm:\n".mb_substr($a->passages, 0, 3500) : '')
                .($a->notes ? "\nThe firm's notes on using it: ".mb_substr($a->notes, 0, 1500) : '');
        }

        return ['text' => implode("\n\n", $out), 'error' => false];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{text: string, error: bool}
     */
    private function save(array $input): array
    {
        $name = trim(preg_replace('/\s+/', ' ', (string) ($input['name'] ?? '')));
        $citation = trim(preg_replace('/\s+/', ' ', (string) ($input['citation'] ?? '')));
        $issue = trim((string) ($input['issue'] ?? ''));
        $holding = trim((string) ($input['holding'] ?? ''));
        $year = is_numeric($input['year'] ?? null) && (int) $input['year'] >= 1800 && (int) $input['year'] <= now()->year + 1 ? (int) $input['year'] : null;

        if ($name === '' || $issue === '' || $holding === '' || ! in_array($input['side'] ?? null, Authority::SIDES, true)) {
            return ['text' => 'Not done. A case needs its name, the point it is used for, what the court decided, and the side it helps (plaintiff, defendant or both).', 'error' => true];
        }
        if (mb_strlen($name) > 300 || mb_strlen($citation) > 200 || mb_strlen($issue) > 200 || mb_strlen($holding) > Authority::TEXT_MAX) {
            return ['text' => 'Not done. Keep the name under 300 characters, the citation and the point under 200 each, and what the court decided under '.Authority::TEXT_MAX.'.', 'error' => true];
        }
        if (count($this->added) >= self::ADD_LIMIT) {
            return ['text' => 'Not done. One answer adds up to '.self::ADD_LIMIT.' cases to the bank. Name the others in your answer for the lawyer to add.', 'error' => true];
        }
        if (Authority::count() >= Authority::MAX) {
            return ['text' => 'Not done. The case bank is full.', 'error' => true];
        }

        $mark = Authority::markOf($name, $citation, $year);
        $twin = Authority::where('mark', $mark)->first() ?? Authority::whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($twin) {
            $this->read[$twin->id] = $twin->chip();

            return ['text' => 'Not added: the bank already holds this case as entry '.$twin->id.' ('.$twin->label().', '.($twin->checked_by ? 'checked' : 'not checked').'). Search the bank to read it.', 'error' => false];
        }

        $case = Authority::create([
            'name' => $name, 'citation' => $citation, 'mark' => $mark, 'court' => mb_substr(trim((string) ($input['court'] ?? '')), 0, 120), 'year' => $year,
            'issue' => $issue, 'holding' => $holding, 'notes' => mb_substr(trim((string) ($input['notes'] ?? '')), 0, Authority::TEXT_MAX) ?: null,
            'side' => $input['side'], 'added_by' => $this->user->name, 'by_assistant' => true,
        ]);
        ActivityLog::record('Case law', 'The assistant added a case to the case bank', $case->label().' (not checked)', $this->user);

        $this->added[$case->id] = $case->chip();
        $this->say('Saved to the case bank, not checked: '.mb_substr($case->name, 0, 120));

        return ['text' => 'Added to the case bank as entry '.$case->id.', marked not checked. In your answer, say that you added it and that a lawyer must check it against the law report before it is relied on.', 'error' => false];
    }

    private function say(string $line): void
    {
        if ($this->listener) {
            ($this->listener)(['line' => $line]);
        }
    }
}
