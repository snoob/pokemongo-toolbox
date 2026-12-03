<?php

declare(strict_types=1);

namespace App\Domain\Pvp\Model;

/**
 * What a trade could make of a spread: of the `total` spreads the floor leaves possible
 * under the league's cap, `beatenBy` have a strictly higher stat product. A trade rolls
 * each IV evenly from the floor to 15, so every one of them is as likely, and
 * `beatenBy / total` is the chance a trade does better. `best` is the best of them.
 *
 * `position` is where the spread stands among them — "#3 of the 1331 spreads a Best
 * Friend trade can roll" — as opposed to among all 4096; null for a spread under the
 * floor, which has no place among them but can still be weighed against them.
 *
 * Zero beaten means no trade from that source is worth making, wherever the spread came
 * from: a wild catch under the floor can be done with too.
 */
final readonly class TradeOdds
{
    public function __construct(
        public int $beatenBy,
        public int $total,
        public RankedSpread $best,
        public ?int $position = null,
    ) {}

    /**
     * Rarer than one trade in this many, a trade is seldom worth its Stardust: the entry
     * is shown in yellow, between done (green) and worth trading for (no colour).
     */
    public const int LONG_SHOT = 10;

    /**
     * Beaten by a few spreads only: a trade can still do better, but one in ten at most.
     */
    public function isLongShot(): bool
    {
        return $this->canBeBeaten() && $this->chance() < (1 / self::LONG_SHOT);
    }

    public function canBeBeaten(): bool
    {
        return $this->beatenBy > 0;
    }

    /**
     * One trade in how many beats the spread, rounded: 3 for 441 of 1331, as "1/3" reads
     * better than 33 %. Null when none can.
     */
    public function oneIn(): ?int
    {
        return $this->canBeBeaten() ? max(1, (int) round($this->total / $this->beatenBy)) : null;
    }

    /**
     * The chance one trade beats the spread, from 0 to 1.
     */
    public function chance(): float
    {
        return $this->beatenBy / $this->total;
    }
}
