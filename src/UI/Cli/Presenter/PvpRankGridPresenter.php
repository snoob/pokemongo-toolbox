<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Pvp\RankPokemon\BestForms;
use App\Application\Pvp\RankPokemon\EvolutionRanking;
use App\Application\Pvp\RankPokemon\RankPokemonResult;
use App\Domain\Pvp\Model\League;
use App\Domain\Pvp\Model\PokemonLevel;
use App\Infrastructure\Naming\SpeciesNameResolver;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Several IVs of one species, weighed side by side: one row per spread in the order
 * typed, one column per league, titled with the form that answers for it — the one the
 * league ranks best, as the inventory does.
 */
final readonly class PvpRankGridPresenter
{
    public function __construct(
        private SpeciesNameResolver $names,
    ) {}

    /**
     * @param non-empty-list<RankPokemonResult> $results one per spread, in the order typed
     */
    public function present(SymfonyStyle $io, array $results, ?string $locale = null): void
    {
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
        $rows = [];

        foreach ($results as $index => $result) {
            $rows[] = [(string) $result->iv, ...array_column($columns, $index)];
        }

        $io->newLine();
        $io->text(\sprintf(
            '<options=bold>%s</>%s',
            $this->names->name($first->asked, $locale),
            $first->floor->restricts() ? \sprintf(' — floor %s', $first->floor) : '',
        ));
        $io->table($headers, $rows);
        $io->text(\sprintf('<comment>%s = best of these IVs in the league.</comment>', GridColumn::BEST_MARK));

        if ($first->floor->restricts()) {
            $io->text(\sprintf('<comment>Green = no trade at floor %s beats it.</comment>', $first->floor));
        }

        foreach (self::notes($first) as $note) {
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
