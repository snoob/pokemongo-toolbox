<?php

declare(strict_types=1);

namespace App\Domain\Candy\Model;

final readonly class Odds
{
    public function __construct(
        public int $numerator,
        public int $denominator,
    ) {
        if ($numerator < 0 || $denominator < 1 || $numerator > $denominator) {
            throw new \InvalidArgumentException(\sprintf(
                'Odds must lie between 0 and 1, got %d/%d.',
                $numerator,
                $denominator,
            ));
        }
    }

    public static function certain(): self
    {
        return new self(1, 1);
    }

    public function percent(): float
    {
        return ($this->numerator * 100) / $this->denominator;
    }

    public function beats(self $other): bool
    {
        return ($this->numerator * $other->denominator) > ($other->numerator * $this->denominator);
    }

    public function isCertain(): bool
    {
        return $this->numerator === $this->denominator;
    }
}
