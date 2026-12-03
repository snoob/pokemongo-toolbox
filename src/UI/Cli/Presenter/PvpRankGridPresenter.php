<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Inventory\FindUnbeaten\UnbeatenEntry;
use App\Application\Pvp\RankPokemon\BestForms;
use App\Application\Pvp\RankPokemon\EvolutionRanking;
use App\Application\Pvp\RankPokemon\RankPokemonResult;
use App\Application\Pvp\RankPokemon\RefusedSpread;
use App\Domain\Pvp\Model\League;
use App\Domain\Pvp\Model\PokemonLevel;
use App\Infrastructure\Naming\SpeciesNameResolver;
use Symfony\Component\Console\Helper\TableCell;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Several IVs of one species, weighed side by side: one row per spread in the order
 * typed, one column per league, titled with the form that answers for it — the one the
 * league ranks best, as the inventory does. A spread typed with its CP shows that CP and
 * the level it gives, so a misread shows; one the CP did not settle keeps its row, in red.
 */
final readonly class PvpRankGridPresenter
{
    public function __construct(
        private SpeciesNameResolver $names,
        private AlreadyKeptFormatter $kept,
    ) {}

    /**
     * @param non-empty-list<RankPokemonResult|RefusedSpread> $rows    one per spread, in the order typed
     * @param non-empty-list<RankPokemonResult>               $results  the rows that were ranked
     * @param list<UnbeatenEntry>                            $unbeaten the kept Pokémon nothing above the floor
     *                                                                 beats: a "kept" row under the spreads
     */
    public function present(
        SymfonyStyle $io,
        array $rows,
        array $results,
        ?string $locale = null,
        array $unbeaten = [],
    ): void {
        $first = $results[0];

        // Said before the table: a wrong guess must show before it is read as an answer.
        if (null !== $first->guessedFrom) {
            $io->text(\sprintf(
                '<comment>Interpreted "%s" as %s.</comment>',
                $first->guessedFrom,
                $this->names->name($first->asked, $locale),
            ));
        }

        $forms = BestForms::of($first);
        $headers = ['IVs'];

        foreach ($forms as $id => $ranking) {
            $league = League::from($id);
            $headers[] = $league->label() . "\n" . $this->form($ranking, $league, $locale);
        }

        $columns = array_map(
            /** @return non-empty-list<string> */
            static fn(string $id): array => GridColumn::cells($results, League::from($id)),
            array_keys($forms),
        );
        $table = [];
        $ranked = 0;
        $deduced = false;

        foreach ($rows as $row) {
            if ($row instanceof RefusedSpread) {
                $table[] = [
                    $row->typed(),
                    new TableCell(\sprintf('<fg=red>%s</>', $row->reason->getMessage()), [
                        'colspan' => \count($forms),
                    ]),
                ];

                continue;
            }

            $deduced = $deduced || ($row->cpReading?->deduction->guessed ?? false);
            $table[] = [GridRowLabel::of($row), ...array_column($columns, $ranked)];
            ++$ranked;
        }

        $table = [...$table, ...$this->kept->gridRows($unbeaten, array_keys($forms), $locale)];

        $io->newLine();
        $io->text(\sprintf(
            '<options=bold>%s</>%s',
            $this->names->name($first->asked, $locale),
            $first->floor->restricts() ? \sprintf(' — floor %s', $first->floor) : '',
        ));
        $io->table($headers, $table);
        $io->text(\sprintf('<comment>%s = best of these IVs in the league.</comment>', GridColumn::BEST_MARK));

        if ($deduced) {
            $io->text('<comment>* = IVs deduced from the CP.</comment>');
        }

        if (PastLeagues::any($results, array_keys($forms))) {
            $io->text(\sprintf(
                '<comment>%s = the CP says it went past where it had to stop for the league.</comment>',
                ucfirst(GridColumn::PAST),
            ));
        }

        if ($first->floor->restricts()) {
            $io->text(\sprintf('<comment>Green = no trade at floor %s beats it.</comment>', $first->floor));
        }

        foreach ([...AlreadyKeptFormatter::gridNotes($unbeaten, $first->floor), ...self::notes($first)] as $note) {
            $io->text(\sprintf('<comment>%s</comment>', $note));
        }
    }

    /**
     * The form that answers for the league, and how the league ranks it: the rank is why
     * that form was picked.
     */
    private function form(EvolutionRanking $ranking, League $league, ?string $locale): string
    {
        $name = $this->names->name($ranking->species(), $locale);
        $rank = $ranking->outcomeFor($league)?->speciesRank;

        return null === $rank ? \sprintf('%s <fg=gray>unranked</>', $name) : \sprintf('%s #%d', $name, $rank->position);
    }

    /**
     * What changes the figures and the table does not say: a level cap other than 50,
     * the Mega Level the megas are ranked at.
     *
     * @return list<string>
     */
    private static function notes(RankPokemonResult $result): array
    {
        $notes = [];

        if (PokemonLevel::REGULAR_CAP !== $result->levelCap->value) {
            $notes[] = \sprintf('Level cap considered: %s.', $result->levelCap);
        }

        if (null !== $result->megaLevel) {
            $notes[] = \sprintf('Megas ranked at Mega Level %d.', $result->megaLevel->value);
        }

        return $notes;
    }
}
