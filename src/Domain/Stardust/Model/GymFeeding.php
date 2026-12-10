<?php

declare(strict_types=1);

namespace App\Domain\Stardust\Model;

final readonly class GymFeeding
{
    /**
     * @param non-empty-list<FedDefender> $defenders in the order they are fed
     */
    public function __construct(
        public array $defenders,
    ) {}

    public function berries(): int
    {
        return $this->berriesUpTo(\count($this->defenders));
    }

    /**
     * Berries a gym takes when only the first defenders are there to feed.
     */
    public function berriesUpTo(int $position): int
    {
        $total = 0;

        foreach ($this->defenders as $defender) {
            if ($defender->position > $position) {
                continue;
            }

            $total += $defender->berries;
        }

        return $total;
    }

    public function stardust(): Stardust
    {
        return $this->stardustUpTo(\count($this->defenders));
    }

    /**
     * What a gym pays when only the first defenders are there to feed.
     */
    public function stardustUpTo(int $position): Stardust
    {
        $payout = Stardust::none();

        foreach ($this->defenders as $defender) {
            if ($defender->position > $position) {
                continue;
            }

            $payout = $defender->payout;
        }

        return $payout;
    }
}
