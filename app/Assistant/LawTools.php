<?php

namespace App\Assistant;

use App\Models\Law;
use App\Models\LawSection;
use App\Support\LawLibrary;

/**
 * Lets the assistant search the firm's law library and read provisions in it, so that it can state
 * and quote the law from the text instead of from memory.
 */
class LawTools implements Tools
{
    /** The most text one call to read_law gives back, in characters. */
    private const READ_LIMIT = 90000;

    /** @var array<string, array<string, mixed>> The provisions read, by law and number. */
    private array $read = [];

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
        return [
            [
                'name' => 'search_law',
                'description' => 'Searches the firm\'s law library: the text of the Federal Constitution, Acts of Parliament, the Rules of Court 2012, and the Ordinances and Enactments of Sarawak and Sabah that are listed in your instructions. Use it to find which provision deals with a point before you state the law on it. The texts are in English, so search with the words the statute itself would use, a few at a time, for example "compensation breach of contract" or "limitation recover land". It returns the best matching provisions, each with the name of its law, its number, its heading and a few lines of its text. A match is only a pointer: read the provision with read_law before you rely on it.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'query' => ['type' => 'string', 'description' => 'A few English words to look for. To go to a provision by number, name it, for example "section 74" together with the law.'],
                    'law' => ['type' => 'string', 'description' => 'Search only this law, by its title as listed in your instructions. For a State law add the State, for example "Land Code, Sarawak". Leave out to search every law.'],
                    'place' => ['type' => 'string', 'enum' => LawLibrary::PLACES, 'description' => 'Search only the laws of this place. Leave out to search all of them.'],
                ], 'required' => ['query']],
            ],
            [
                'name' => 'read_law',
                'description' => 'Gives the full text of provisions of one law in the firm\'s law library, with the date the text is current to. Read a provision before you state what it provides or quote it, and read the interpretation section or a neighbouring provision when the meaning turns on it. You may quote the text it returns word for word.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'law' => ['type' => 'string', 'description' => 'The law, by its title as listed in your instructions or as a search result names it. For a State law add the State.'],
                    'provisions' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Up to 12 provisions by number, as a search result gives them: "74", "6A", "O. 18 r. 19", "First Schedule". "Order 18" gives every rule of that Order.'],
                ], 'required' => ['law', 'provisions']],
            ],
        ];
    }

    public function run(string $name, mixed $input): array
    {
        $input = is_array($input) ? $input : [];

        return match ($name) {
            'search_law' => $this->search($input),
            'read_law' => $this->read($input),
            default => ['text' => 'Not done. There is no tool named '.$name.'.', 'error' => true],
        };
    }

    public function settled(): void {}

    /**
     * The provisions read while answering, in the order they were first read.
     *
     * @return list<array<string, mixed>>
     */
    public function reads(): array
    {
        return array_values($this->read);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{text: string, error: bool}
     */
    private function search(array $input): array
    {
        $query = trim((string) ($input['query'] ?? ''));
        $named = trim((string) ($input['law'] ?? ''));
        $place = in_array($input['place'] ?? null, LawLibrary::PLACES, true) ? $input['place'] : null;

        if ($query === '') {
            return ['text' => 'Not done. Give a few words to search for.', 'error' => true];
        }

        $law = $named === '' ? null : LawLibrary::find($named);

        if ($named !== '' && ! $law) {
            return ['text' => 'Not done. The law library has no law named "'.$named.'". Use a title from the list in your instructions, or search without naming a law.', 'error' => true];
        }

        $this->say('Searching'.($law ? ' the '.$law->title : ($place ? ' the laws of '.$place : '')).' for “'.mb_substr($query, 0, 80).'”');

        $found = LawLibrary::search($query, $law, 8, $place);

        if (! $found) {
            return ['text' => 'Nothing in the law library'.($law ? ' under the '.$law->label() : '').' matches "'.$query.'". Try other words the statute would use, fewer words, or another law. If the library does not hold the law on this point, answer from your own knowledge and say that the wording was not checked.', 'error' => false];
        }

        $lines = [];
        foreach ($found as $i => $hit) {
            /** @var LawSection $s */
            $s = $hit['section'];
            /** @var Law $l */
            $l = $hit['law'];
            $lines[] = ($i + 1).'. '.$l->label().', '.$s->cite($l).($s->heading !== '' ? ' "'.$s->heading.'"' : '')
                .($s->part !== '' ? ' ['.$s->part.']' : '').'. To read it: law "'.$l->slug.'", provision "'.$s->number.'". '.$l->asAt().".\n   ".$hit['snippet'];
        }

        return ['text' => 'Law library, best match first. These lines are extracts: read a provision with read_law before relying on it.'."\n\n".implode("\n\n", $lines), 'error' => false];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{text: string, error: bool}
     */
    private function read(array $input): array
    {
        $named = trim((string) ($input['law'] ?? ''));
        $wanted = array_slice(array_values(array_filter(array_map(fn ($p) => is_scalar($p) ? trim((string) $p) : '', (array) ($input['provisions'] ?? [])))), 0, 12);
        $law = $named === '' ? null : LawLibrary::find($named);

        if (! $law) {
            return ['text' => 'Not done. The law library has no law named "'.$named.'". Use a title from the list in your instructions, or the name a search result gives.', 'error' => true];
        }
        if (! $wanted) {
            return ['text' => 'Not done. Name the provisions to read, for example ["74"].', 'error' => true];
        }

        $out = [];
        $missing = [];
        $left = [];
        $cites = [];
        $size = 0;

        foreach ($wanted as $name) {
            $sections = LawLibrary::provisions($law, $name);

            if ($sections->isEmpty()) {
                $missing[] = $name;

                continue;
            }

            foreach ($sections as $s) {
                $key = $law->slug.'#'.$s->number;

                if ($size + strlen($s->body) > self::READ_LIMIT) {
                    $left[] = $s->number;

                    continue;
                }

                $size += strlen($s->body);
                $cites[] = $s->cite($law);
                $this->read[$key] ??= $s->summary($law);
                $out[] = ($s->heading !== '' ? $s->cite($law).'. '.$s->heading : $s->cite($law))
                    .($s->part !== '' || $s->page ? "\n[".implode('; ', array_filter([$s->part, $s->page ? 'page '.$s->page.' of the source' : ''])).']' : '')
                    ."\n".$s->body;
            }
        }

        if ($cites) {
            $this->say('Reading the '.$law->title.', '.implode(', ', array_slice($cites, 0, 6)).(count($cites) > 6 ? ' and '.(count($cites) - 6).' more' : ''));
        }

        $notes = [];
        if ($missing) {
            $notes[] = 'Not found in this law: '.implode(', ', $missing).'. Use the numbers a search result gives; search_law with the law named finds them.';
        }
        if ($left) {
            $notes[] = 'Left out because this call had reached its size limit: '.implode(', ', $left).'. Ask for them in another call.';
        }

        if (! $out) {
            return ['text' => 'Not done. '.implode(' ', $notes), 'error' => true];
        }

        $head = $law->label().'. From the firm\'s law library: '.$law->asAt().($law->edition !== '' ? ' ('.rtrim($law->edition, '.').')' : '')
            .'. Amendments made after that are not in this text, so say the date when you rely on it.';

        return ['text' => $head."\n\n".implode("\n\n", $out).($notes ? "\n\n".implode(' ', $notes) : ''), 'error' => false];
    }

    private function say(string $line): void
    {
        if ($this->listener) {
            ($this->listener)(['line' => $line]);
        }
    }
}
