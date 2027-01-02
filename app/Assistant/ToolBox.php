<?php

namespace App\Assistant;

/**
 * Several sets of tools offered together. Each set has a name (cases, workflow, bundles, folder, notes, files, library, guides, bank, templates),
 * which the chat screen uses to say what the assistant is doing.
 */
class ToolBox implements Tools
{
    /**
     * @param  array<string, Tools>  $sets
     */
    public function __construct(private array $sets) {}

    public function any(): bool
    {
        return $this->definitions() !== [];
    }

    public function has(string $tool): bool
    {
        return $this->owner($tool) !== null;
    }

    /**
     * The name of the set that offers a tool now. A set may offer more as the answer goes on:
     * the tools for a case's workflow appear once the chat holds a case.
     */
    private function owner(string $tool): ?string
    {
        foreach ($this->sets as $channel => $set) {
            if (in_array($tool, array_column($set->definitions(), 'name'), true)) {
                return $channel;
            }
        }

        return null;
    }

    /**
     * A case the assistant registered while writing this answer joins the cases of the chat.
     */
    public function admit(\App\Models\LegalCase $case): void
    {
        foreach ($this->sets as $set) {
            if (method_exists($set, 'admit')) {
                $set->admit($case);
            }
        }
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
        $owner = $this->owner($name);

        return $owner !== null
            ? $this->sets[$owner]->run($name, $input)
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
