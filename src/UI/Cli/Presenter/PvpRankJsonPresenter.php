<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Inventory\FindUnbeaten\UnbeatenEntry;
use App\Application\Pvp\RankPokemon\BestForms;
use App\Application\Pvp\RankPokemon\EvolutionRanking;
use App\Application\Pvp\RankPokemon\LeagueOutcome;
use App\Application\Pvp\RankPokemon\RankPokemonResult;
use App\Application\Pvp\RankPokemon\RefusedSpread;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pvp\Model\IvDeduction;
use App\Domain\Pvp\Model\Moveset;
use App\Domain\Pvp\Model\PokemonLevel;
use App\Domain\Pvp\Model\PowerUpTarget;
use App\Domain\Pvp\Model\RankedSpread;
use App\Infrastructure\Naming\SpeciesNameResolver;

final readonly class PvpRankJsonPresenter
{
    public function __construct(
        private SpeciesNameResolver $names,
    ) {}

    private const int FLAGS = \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES;

    /**
     * @param list<UnbeatenEntry> $unbeaten the kept Pokémon nothing above the floor beats
     */
    public function present(RankPokemonResult $result, ?string $locale = null, array $unbeaten = []): string
    {
        return json_encode($this->result($result, $locale, $unbeaten), \JSON_THROW_ON_ERROR | self::FLAGS);
    }

    /**
     * Several IVs of one species: a list of results, each as a single one would be, and
     * in its place a refusal for a spread its CP did not settle.
     *
     * @param list<RankPokemonResult|RefusedSpread> $results
     * @param list<UnbeatenEntry>                   $unbeaten the same for every spread
     */
    public function presentAll(array $results, ?string $locale = null, array $unbeaten = []): string
    {
        return json_encode(
            array_map(
                /** @return array<string, mixed> */
                fn(RankPokemonResult|RefusedSpread $result): array => (
                    $result instanceof RefusedSpread
                        ? [
                            'iv' => (string) $result->iv,
                            'cp' => $result->cp->value,
                            'refused' => $result->reason->getMessage(),
                            'candidates' => array_map(
                                static fn(IvDeduction $candidate): string => (string) $candidate->iv,
                                $result->reason->candidates,
                            ),
                        ]
                        : $this->result($result, $locale, $unbeaten)
                ),
                $results,
            ),
            \JSON_THROW_ON_ERROR | self::FLAGS,
        );
    }

    /**
     * @param list<UnbeatenEntry> $unbeaten
     *
     * @return array<string, mixed>
     */
    private function result(RankPokemonResult $result, ?string $locale, array $unbeaten): array
    {
        return [
            'species' => $this->species($result->asked, $locale),
            'guessedFrom' => $result->guessedFrom,
            'iv' => null === $result->iv ? null : (string) $result->iv,
            'deduction' => null === $result->cpReading
                ? null
                : [
                    'cp' => $result->cpReading->deduction->cp->value,
                    'levels' => array_map(
                        static fn(PokemonLevel $level): float => $level->value,
                        $result->cpReading->deduction->levels,
                    ),
                    'guessed' => $result->cpReading->deduction->guessed,
                ],
            'ivFloor' => ['name' => $result->floor->name, 'minimum' => $result->floor->minimum],
            'levelCap' => $result->levelCap->value,
            'megaLevel' => $result->megaLevel?->value,
            'bestForms' => array_map(
                static fn(EvolutionRanking $ranking): string => $ranking->species()->id->value,
                BestForms::of($result),
            ),
            'evolutions' => array_map(
                /** @return array<string, mixed> */
                fn(EvolutionRanking $ranking): array => $this->evolution($ranking, $result, $locale),
                $result->evolutions,
            ),
            'alreadyKept' => AlreadyKeptFormatter::json($unbeaten),
        ];
    }

    /**
     * @return array{species: array<string, mixed>, path: list<string>, leagues: array<string, array<string, mixed>>}
     */
    private function evolution(EvolutionRanking $ranking, RankPokemonResult $result, ?string $locale): array
    {
        $leagues = [];

        foreach ($ranking->outcomes as $outcome) {
            $leagues[$outcome->league->value] = $this->league(
                $outcome,
                $ranking->species(),
                true === $result->cpReading?->isOutOfReach($outcome),
            );
        }

        return [
            'species' => $this->species($ranking->species(), $locale),
            'path' => array_map(static fn(Species $stage): string => $stage->id->value, $ranking->path->stages),
            'leagues' => $leagues,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function species(Species $species, ?string $locale): array
    {
        return [
            'id' => $species->id->value,
            'dex' => $species->dex->value,
            'name' => $this->names->name($species, $locale),
            'forms' => $species->forms,
            'mega' => $species->isMega(),
            'superMega' => $species->superMega,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function league(LeagueOutcome $outcome, Species $species, bool $poweredUpTooFar): array
    {
        $rank = $outcome->speciesRank;
        $spread = $outcome->spread;

        return [
            'speciesRank' => null === $rank
                ? null
                : [
                    'position' => $rank->position,
                    'total' => $rank->total,
                    'score' => $rank->score,
                    'moveset' => $this->moveset($rank->moveset, $species),
                ],
            'ineligible' => $outcome->ineligible,
            'poweredUpTooFar' => $poweredUpTooFar,
            'ivRank' => $this->spread($spread),
            'ivRankWithinFloor' => null === $outcome->tradeOdds?->position
                ? null
                : ['position' => $outcome->tradeOdds->position, 'total' => $outcome->tradeOdds->total],
            'beatenWithinFloor' => $outcome->tradeOdds?->beatenBy,
            'spreadsWithinFloor' => $outcome->tradeOdds?->total,
            'bestIv' => $this->spread($outcome->best),
            'bestIvWithoutFloor' => $this->spread($outcome->wildBest ?? $outcome->best),
            'powerUpTo' => $this->target($outcome->powerUpTo),
            'bestPowerUpTo' => $this->target($outcome->bestPowerUpTo),
        ];
    }

    /**
     * @return array{iv: string, position: int, total: int, statProduct: float, cp: int, level: float}|null
     */
    private function spread(?RankedSpread $spread): ?array
    {
        return (
            null === $spread
                ? null
                : [
                    'iv' => (string) $spread->iv,
                    'position' => $spread->position,
                    'total' => $spread->total,
                    'statProduct' => round($spread->statProduct, 4),
                    'cp' => $spread->cp->value,
                    'level' => $spread->level->value,
                ]
        );
    }

    /**
     * Each move carries whether it costs an Elite TM on this form: the machine reader
     * should not have to cross-reference a second list to find out.
     *
     * @return list<array{id: string, elite: bool}>|null
     */
    private function moveset(?Moveset $moveset, Species $species): ?array
    {
        if (null === $moveset) {
            return null;
        }

        $moves = [];

        foreach ($moveset->all() as $move) {
            $moves[] = ['id' => $move->value, 'elite' => $species->isElite($move)];
        }

        return $moves;
    }

    /**
     * @return array{cp: int, level: float}|null
     */
    private function target(?PowerUpTarget $target): ?array
    {
        return (
            null === $target
                ? null
                : [
                    'cp' => $target->cp->value,
                    'level' => $target->level->value,
                ]
        );
    }
}
