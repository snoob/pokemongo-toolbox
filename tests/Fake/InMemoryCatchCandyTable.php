<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\Domain\Candy\Port\CatchCandyTable;
use App\Domain\Pokemon\Model\DexNumber;

final readonly class InMemoryCatchCandyTable implements CatchCandyTable
{
    /**
     * @param array<int, int> $guaranteed
     */
    public function __construct(
        private array $guaranteed = [],
    ) {}

    #[\Override]
    public function guaranteedXlFor(DexNumber $dex): int
    {
        return $this->guaranteed[$dex->value] ?? 0;
    }
}
