<?php

declare(strict_types=1);

namespace App\Domain\Candy\Model;

final readonly class CpSwitch
{
    public function __construct(
        public ?int $tradeAtMost,
        public int $transferAtLeast,
    ) {}
}
