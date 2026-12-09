<?php

declare(strict_types=1);

namespace App\Domain\Candy\Model;

final readonly class CpRange
{
    public function __construct(
        public int $min,
        public int $max,
    ) {}
}
