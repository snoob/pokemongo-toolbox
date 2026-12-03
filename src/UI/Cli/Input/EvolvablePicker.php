<?php

declare(strict_types=1);

namespace App\UI\Cli\Input;

use App\Application\Inventory\FindEvolvable\FindEvolvableHandler;
use App\Application\Inventory\FindEvolvable\FindEvolvableQuery;
use App\Application\Inventory\ListInventory\InventoryLine;
use App\Infrastructure\Json\JsonValue;
use App\Infrastructure\Naming\SpeciesNameResolver;
use App\UI\Cli\Presenter\InventoryOrder;
use App\UI\Cli\Presenter\KeptPokemonLabel;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The kept Pokémon `inventory:add <pokemon> -u` evolves when no IVs are typed: the only
 * one that can become the one named, or the one picked among several, as `remove` does.
 */
final readonly class EvolvablePicker
{
    public function __construct(
        private FindEvolvableHandler $finder,
        private InventoryOrder $order,
        private KeptPokemonLabel $labels,
        private SpeciesNameResolver $names,
    ) {}

    /**
     * Null, the reason shown, when there is none to take: nothing can evolve into it, or
     * several can and no one is there to pick.
     */
    public function pick(InputInterface $input, SymfonyStyle $io, FindEvolvableQuery $query): ?InventoryLine
    {
        $locale = JsonValue::asString($input->getOption('locale'));
        $found = $this->order->sorted(($this->finder)($query), $locale);
        $lines = $found->lines;
        $label = fn(InventoryLine $line): string => $this->labels->of($line, $locale);

        if ([] === $lines) {
            $io->error(\sprintf(
                'No Pokémon you keep can evolve into %s (%s); "inventory:list" shows what you keep.',
                null === $found->species ? $query->pokemon : $this->names->name($found->species, $locale),
                $query->account,
            ));

            return null;
        }

        if (\count($lines) > 1 && !$input->isInteractive()) {
            $io->error(\sprintf(
                '%d kept Pokémon can evolve into it; name one with its league and IVs:',
                \count($lines),
            ));
            $io->listing(array_map($label, $lines));

            return null;
        }

        return 1 === \count($lines)
            ? $lines[0]
            : KeptPokemonPicker::pick($input, $io, 'Which one did you evolve?', $lines, $label);
    }
}
