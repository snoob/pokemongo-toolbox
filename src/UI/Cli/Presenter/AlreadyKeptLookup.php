<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Inventory\FindUnbeaten\FindUnbeatenHandler;
use App\Application\Inventory\FindUnbeaten\FindUnbeatenQuery;
use App\Application\Inventory\FindUnbeaten\UnbeatenEntry;
use App\Application\Pvp\RankPokemon\RankPokemonResult;
use App\Domain\Pvp\Model\League;
use App\UI\Cli\Input\AccountOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Looks for the kept Pokémon on the line that no spread above the floor beats, for `pvp`
 * to show them (`AlreadyKeptFormatter`).
 */
final readonly class AlreadyKeptLookup
{
    public function __construct(
        private FindUnbeatenHandler $handler,
    ) {}

    /**
     * Looked for in the leagues shown, in the `--account` inventory. The ranking does not
     * depend on it: an inventory that cannot be read only warns.
     *
     * @return list<UnbeatenEntry>
     */
    public function find(InputInterface $input, SymfonyStyle $io, RankPokemonResult $result): array
    {
        try {
            return ($this->handler)(
                new FindUnbeatenQuery(
                    $result->asked,
                    self::leaguesShown($result),
                    $result->floor,
                    AccountOption::parse($input),
                ),
            );
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            $io->getErrorStyle()->warning(\sprintf('Inventory not looked at: %s', $e->getMessage()));

            return [];
        }
    }

    /**
     * @return list<League> in the order of `League::cases()`
     */
    private static function leaguesShown(RankPokemonResult $result): array
    {
        $shown = [];

        foreach ($result->evolutions as $ranking) {
            foreach ($ranking->outcomes as $outcome) {
                $shown[] = $outcome->league;
            }
        }

        return array_values(array_filter(League::cases(), static fn(League $league): bool => \in_array(
            $league,
            $shown,
            true,
        )));
    }
}
