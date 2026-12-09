<?php

declare(strict_types=1);

namespace App\Domain\Candy\Service;

use App\Domain\Candy\Model\LevelBand;
use App\Domain\Candy\Model\Odds;
use App\Domain\Pvp\Model\PokemonLevel;

final readonly class TransferCandyXl
{
    /** @var non-empty-list<array{float, int, int}> */
    private const array BANDS = [
        [1.0, 1, 40],
        [15.0, 1, 8],
        [20.0, 1, 4],
        [23.0, 3, 8],
        [26.0, 1, 2],
        [31.0, 3, 4],
    ];

    /**
     * @return non-empty-list<LevelBand>
     */
    public function bands(): array
    {
        $bands = [];

        foreach (self::BANDS as $index => [$from, $numerator, $denominator]) {
            $next = self::BANDS[$index + 1][0] ?? null;

            $bands[] = new LevelBand(
                new PokemonLevel($from),
                null === $next ? PokemonLevel::bestBuddyCap() : new PokemonLevel($next - 0.5),
                new Odds($numerator, $denominator),
            );
        }

        return $bands;
    }

    public function bandAt(PokemonLevel $level): LevelBand
    {
        $bands = $this->bands();

        foreach ($bands as $band) {
            if ($level->value <= $band->to->value) {
                return $band;
            }
        }

        return $bands[\count($bands) - 1] ?? throw new \LogicException('No transfer band.');
    }
}
