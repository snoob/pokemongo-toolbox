<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Pvp\RankPokemon\EvolutionRanking;
use App\Application\Pvp\RankPokemon\RankPokemonResult;
use App\Domain\Pvp\Model\MegaLevel;
use App\Domain\Pvp\Model\MegaLevelEffects;
use App\Infrastructure\Naming\MoveNameResolver;
use App\Infrastructure\Naming\SpeciesNameResolver;

/**
 * The notes only a mega brings: what the chosen Mega Level grants, and the extra move of
 * each Super Mega in the family.
 */
final readonly class MegaFooterNotes
{
    public function __construct(
        private MoveNameResolver $moveNames,
        private SpeciesNameResolver $names,
    ) {}

    /**
     * @return list<string>
     */
    public function of(RankPokemonResult $result, ?string $locale = null): array
    {
        $notes = [];

        if (null !== $result->megaLevel && null !== $result->megaLevelEffects) {
            $notes[] = $this->megaLevel($result->megaLevel, $result->megaLevelEffects);
        }

        foreach ($result->evolutions as $ranking) {
            if (!$ranking->species()->superMega) {
                continue;
            }

            $notes[] = $this->superMega($ranking, $result->megaLevelEffects, $locale);
        }

        return $notes;
    }

    /**
     * The Mega Level no longer touches the CP in a battle; what is left of it is how
     * often the mega can be used.
     */
    private function megaLevel(MegaLevel $level, MegaLevelEffects $effects): string
    {
        return \sprintf('Mega level %d: %d-day cooldown.', $level->value, $effects->cooldownDays);
    }

    /**
     * The exclusive move's base power is lifted by the Mega Level — the only per-level
     * effect that shows up in a battle. A family can hold two Super Megas (Gardevoir and
     * Gallade), so each note names its own.
     */
    private function superMega(EvolutionRanking $ranking, ?MegaLevelEffects $effects, ?string $locale): string
    {
        $note = \sprintf('%s is a Super Mega, with an extra Charged Attack', $this->names->name(
            $ranking->species(),
            $locale,
        ));
        $move = $ranking->exclusiveMove;

        if (null === $move) {
            return $note . '.';
        }

        // The Mega Level lifts the move's base power; showing the bonus separately makes
        // the level's worth readable without doing the multiplication in your head.
        $power = null !== $effects && $effects->boostsTheExclusiveMove()
            ? \sprintf('%d + %d', $move->power, (int) round($move->power * ($effects->movePowerMultiplier - 1.0)))
            : (string) $move->power;

        return \sprintf('%s: %s (power: %s)', $note, $this->moveNames->name($move->id, $locale), $power);
    }
}
