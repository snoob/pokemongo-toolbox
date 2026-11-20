<?php

declare(strict_types=1);

namespace App\Domain\Pvp\Model;

/**
 * Where to stop powering up the form in hand before evolving it: the CP the game will
 * show, and the level it corresponds to.
 *
 * The two travel together — a CP alone cannot be checked while powering up, and a level
 * alone is not what the game displays.
 */
final readonly class PowerUpTarget
{
    public function __construct(
        public Cp $cp,
        public PokemonLevel $level,
    ) {}
}
