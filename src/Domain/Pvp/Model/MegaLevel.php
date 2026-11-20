<?php

declare(strict_types=1);

namespace App\Domain\Pvp\Model;

/**
 * How far a Mega Evolution has been levelled up. In PvP it only lifts the power of the
 * mega-exclusive Charged Attack; the CP boost of the top level never reaches a battle.
 */
final readonly class MegaLevel
{
    public const int MIN = 1;
    public const int MAX = 4;

    /** The level a PvP player realistically targets, and the one megas are ranked at by default. */
    public const int DEFAULT = 3;

    public function __construct(
        public int $value,
    ) {
        if ($value < self::MIN || $value > self::MAX) {
            throw new \InvalidArgumentException(\sprintf(
                'A Mega Level runs from %d to %d, got %d.',
                self::MIN,
                self::MAX,
                $value,
            ));
        }
    }

    public static function default(): self
    {
        return new self(self::DEFAULT);
    }
}
