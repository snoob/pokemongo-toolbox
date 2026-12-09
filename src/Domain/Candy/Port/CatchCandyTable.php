<?php

declare(strict_types=1);

namespace App\Domain\Candy\Port;

use App\Domain\Pokemon\Model\DexNumber;

interface CatchCandyTable
{
    public function guaranteedXlFor(DexNumber $dex): int;
}
