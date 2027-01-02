<?php

namespace App\Assistant;

/**
 * Several sets of tools offered together. Each set has a name (workflow, bundles, notes, files, library, guides, bank, templates),
 * which the chat screen uses to say what the assistant is doing.
 */
class ToolBox implements Tools
{
    /** @var array<string, string> Tool name to the name of its set. */
    private array $owner = [];

    /**
     * @param  array<string, Tools>  $sets
     */
    public function __construct(private array $sets)
    {
        foreach ($sets as $channel => $set) {
            foreach ($set->definitions() as $tool) {
                $this->owner[$tool['name']] = $channel;
            }
        }
    }

    public function any(): bool
    {
        return $this->owner !== [];
    }

    public function has(string $tool): bool
    {
        return isset($this->owner[$tool]);
    }

    /**
     * Hears what each set reports as it works, with the name of the set.
     *
     * @param  callable(string, array<string, mixed>): void  $listener
     */
    public function listen(callable $listener): void
    {
        foreach ($this->sets as $channel => $set) {
            if (method_exists($set, 'listen')) {
                $set->listen(fn (array $event) => $listener($channel, $event));
            }
        }
    }

    public function definitions(): array
    {
        return array_merge(...array_values(array_map(fn (Tools $set) => $set->definitions(), $this->sets)), ...[[]]);
    }

    public function run(string $name, mixed $input): array
    {
        return isset($this->owner[$name])
            ? $this->sets[$this->owner[$name]]->run($name, $input)
            : ['text' => 'Not done. There is no tool named '.$name.'.', 'error' => true];
    }

    public function settled(): void
    {
        foreach ($this->sets as $set) {
            $set->settled();
        }
    }

    /**
     * What the answer changed in cases (their workflow, their bundles, their notes) and in the firm's templates, as it is kept with the answer.
     *
     * @return list<array<string, mixed>>
     */
    public function changes(): array
    {
        $all = [];
        foreach ($this->sets as $set) {
            if (method_exists($set, 'changes')) {
                $all = array_merge($all, $set->changes());
            }
        }

        return $all;
    }

    /**
     * The cases the answer read in the firm's case bank and the ones it added.
     *
     * @return array{read: list<array<string, mixed>>, added: list<array<string, mixed>>}|null
     */
    public function bank(): ?array
    {
        return isset($this->sets['bank']) && method_exists($this->sets['bank'], 'used') ? $this->sets['bank']->used() : null;
    }

    /**
     * The provisions the answer read in the law library.
     *
     * @return list<array<string, mixed>>
     */
    public function reads(): array
    {
        return isset($this->sets['library']) && method_exists($this->sets['library'], 'reads') ? $this->sets['library']->reads() : [];
    }
}
