<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Inventory\FindUnbeaten\UnbeatenEntry;
use App\Application\Pvp\RankPokemon\LeagueOutcome;
use App\Application\Pvp\RankPokemon\RankPokemonResult;
use App\Domain\Pokemon\Model\IvFloor;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pvp\Model\League;
use App\Infrastructure\Naming\SpeciesNameResolver;
use Symfony\Component\Console\Helper\TableSeparator;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The kept Pokémon on the line that nothing above the floor beats, as `pvp` shows them:
 * in the table of the form they are weighed as, in the grid, or — when no table has
 * room for one — on a line of their own after the tables.
 */
final readonly class AlreadyKeptFormatter
{
    public function __construct(
        private SpeciesNameResolver $names,
    ) {}

    /**
     * The IVs cell of that form's row, with a line for each kept Pokémon weighed as it in
     * the league: "1/15/15  inventory (Dratini), #1 — nothing above floor 5 beats it".
     *
     * @param list<UnbeatenEntry> $unbeaten
     */
    public function withKept(
        string $ivs,
        array $unbeaten,
        Species $form,
        LeagueOutcome $outcome,
        IvFloor $floor,
        ?string $locale,
    ): string {
        $kept = $outcome->ineligible ? [] : self::in($unbeaten, $form, $outcome->league);

        return implode("\n", [
            $ivs,
            ...array_map(fn(UnbeatenEntry $u): string => \sprintf(
                '<fg=green>%s  inventory%s, #%d — %s</>',
                $u->related->entry->iv,
                $u->related->species->id->equals($form->id)
                    ? ''
                    : \sprintf(' (%s)', $this->names->name($u->related->species, $locale)),
                $u->spread->position,
                self::verdict($floor),
            ), $kept),
        ]);
    }

    /**
     * Those no table row has room for: their form is not shown, or its row for the league
     * is greyed out by the CP or ineligible.
     *
     * @param list<UnbeatenEntry> $unbeaten
     *
     * @return list<UnbeatenEntry>
     */
    private static function unplaced(array $unbeaten, RankPokemonResult $result): array
    {
        return array_values(array_filter($unbeaten, static function (UnbeatenEntry $u) use ($result): bool {
            $outcome = $result->rankingOf($u->related->form->id->value)?->outcomeFor($u->related->entry->league);

            return null === $outcome || $outcome->ineligible || true === $result->cpReading?->isOutOfReach($outcome);
        }));
    }

    /**
     * The grid's "inventory" row, under the spreads; none when nothing is kept.
     *
     * @param list<UnbeatenEntry> $unbeaten
     * @param list<string>        $leagues  the grid's columns
     *
     * @return list<TableSeparator|list<string>>
     */
    public function gridRows(array $unbeaten, array $leagues, ?string $locale): array
    {
        if ([] === $unbeaten) {
            return [];
        }

        return [
            new TableSeparator(),
            [
                '<fg=green>inventory</>',
                ...array_map(fn(string $id): string => $this->gridCell(
                    $unbeaten,
                    League::from($id),
                    $locale,
                ), $leagues),
            ],
        ];
    }

    /**
     * A grid cell: those kept for the league, "Dratini 1/15/15 #1" each.
     *
     * @param list<UnbeatenEntry> $unbeaten
     */
    private function gridCell(array $unbeaten, League $league, ?string $locale): string
    {
        $kept = array_filter($unbeaten, static fn(UnbeatenEntry $u): bool => $league === $u->related->entry->league);

        return implode("\n", array_map(fn(UnbeatenEntry $u): string => \sprintf(
            '<fg=green>%s %s #%d</>',
            $this->names->name($u->related->species, $locale),
            $u->related->entry->iv,
            $u->spread->position,
        ), $kept));
    }

    /**
     * The legend of the grid's "inventory" row; none without it.
     *
     * @param list<UnbeatenEntry> $unbeaten
     *
     * @return list<string>
     */
    public static function gridNotes(array $unbeaten, IvFloor $floor): array
    {
        return [] === $unbeaten ? [] : [\sprintf('Inventory = kept for the league, and %s.', self::verdict($floor))];
    }

    /**
     * One line each, after the tables, for those no table row has room for (`unplaced`).
     *
     * @param list<UnbeatenEntry> $unbeaten
     */
    public function showUnplaced(SymfonyStyle $io, array $unbeaten, RankPokemonResult $result, ?string $locale): void
    {
        $io->text(array_map(
            fn(UnbeatenEntry $u): string => \sprintf(
                '<fg=green>Inventory</> — %s: %s %s, IVs #%d as %s; %s.',
                $u->related->entry->league->label(),
                $this->names->name($u->related->species, $locale),
                $u->related->entry->iv,
                $u->spread->position,
                $this->names->name($u->related->form, $locale),
                self::verdict($result->floor),
            ),
            self::unplaced($unbeaten, $result),
        ));
    }

    /**
     * @param list<UnbeatenEntry> $unbeaten
     *
     * @return list<array{league: string, id: int, species: string, iv: string, form: string, position: int}>
     */
    public static function json(array $unbeaten): array
    {
        return array_map(
            /** @return array{league: string, id: int, species: string, iv: string, form: string, position: int} */
            static fn(UnbeatenEntry $u): array => [
                'league' => $u->related->entry->league->value,
                'id' => $u->related->entry->id,
                'species' => $u->related->species->id->value,
                'iv' => (string) $u->related->entry->iv,
                'form' => $u->related->form->id->value,
                'position' => $u->spread->position,
            ],
            $unbeaten,
        );
    }

    /**
     * @param list<UnbeatenEntry> $unbeaten
     *
     * @return list<UnbeatenEntry>
     */
    private static function in(array $unbeaten, Species $form, League $league): array
    {
        return array_values(array_filter(
            $unbeaten,
            static fn(UnbeatenEntry $u): bool => (
                $league === $u->related->entry->league
                && $form->id->equals($u->related->form->id)
            ),
        ));
    }

    private static function verdict(IvFloor $floor): string
    {
        return $floor->restricts() ? \sprintf('nothing above floor %d beats it', $floor->minimum) : 'nothing beats it';
    }
}
