<?php

declare(strict_types=1);

namespace App\Domain\Candy\Service;

use App\Domain\Candy\Model\LevelBand;
use App\Domain\Candy\Model\Odds;
use App\Domain\Pvp\Model\PokemonLevel;

final readonly class CatchCandyXl
{
    public const int ROLLS = 3;

    private const float HIGHEST_WILD_LEVEL = 35.0;

    /** @var non-empty-list<array{float, int, int}> */
    private const array BANDS = [
        [1.0, 1, 100],
        [15.0, 1, 20],
        [20.0, 1, 10],
        [23.0, 3, 20],
        [26.0, 1, 5],
        [31.0, 3, 10],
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
                new PokemonLevel(null === $next ? self::HIGHEST_WILD_LEVEL : $next - 0.5),
                new Odds($numerator, $denominator),
            );
        }

        return $bands;
    }

    public function rollPercent(LevelBand $band, int $megaPercent = 0): float
    {
        return min(100.0, $band->odds->percent() + $megaPercent);
    }
}
